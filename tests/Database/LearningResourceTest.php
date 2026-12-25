<?php

namespace Tests\Database;

use App\Models\LearningResource;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LearningResourceTest extends TestCase
{
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        Storage::fake('local');
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->login($this->tenant->owner);
    }

    private function login(User|PlatformAdmin $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
        $guard = $user instanceof PlatformAdmin ? 'admin' : 'web';
        $this->actingAs($user, $guard)->withSession(['identity.'.$guard.'.version' => $user->auth_version]);
    }

    private function upload(): LearningResource
    {
        $this->post('/sample-alpha/resources', ['title' => 'تقرير مراجعة الدرس', 'description' => '<script>alert(1)</script>', 'file' => $this->image('lesson.png')])->assertRedirect();

        return LearningResource::forTenant($this->tenant)->latest('id')->firstOrFail();
    }

    private function image(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
    }

    public function test_upload_is_private_scoped_and_readable_by_own_students(): void
    {
        $row = $this->upload();
        Storage::disk('local')->assertExists($row->path);
        $this->assertStringStartsWith('tenants/'.$this->tenant->id.'/resources/', $row->path);
        $this->login(User::forTenant($this->tenant)->whereRole('student')->firstOrFail());
        $this->get('/sample-alpha/resources')->assertOk()->assertInertia(fn (Assert $p) => $p->component('LearningResources')->where('canManage', false)->where('resources.data.0.id', $row->id)->missing('resources.data.0.path')->missing('resources.data.0.uploaded_by_user_id'));
        $this->get('/sample-alpha/resources/'.$row->id.'/download')->assertOk()->assertDownload('lesson.png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_student_cannot_upload_or_archive(): void
    {
        $row = $this->upload();
        $this->login(User::forTenant($this->tenant)->whereRole('student')->firstOrFail());
        $this->post('/sample-alpha/resources', ['title' => 'forbidden', 'file' => $this->image('x.png')])->assertForbidden();
        $this->post('/sample-alpha/resources/'.$row->id.'/archive', ['confirmed' => true, 'restore' => false])->assertForbidden();
        $this->assertFalse($row->fresh()->trashed());
    }

    public function test_permanent_delete_requires_confirmation_removes_file_and_frees_quota(): void
    {
        $row = $this->upload();
        $this->assertTrue(Storage::disk('local')->exists($row->path));
        $this->deleteJson('/sample-alpha/resources/'.$row->id, [])->assertUnprocessable();
        $this->login(User::forTenant($this->tenant)->whereRole('student')->firstOrFail());
        $this->delete('/sample-alpha/resources/'.$row->id, ['confirmed' => true])->assertForbidden();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->login($beta->owner);
        $this->delete('/sample-beta/resources/'.$row->id, ['confirmed' => true])->assertNotFound();
        $this->login($this->tenant->owner);
        $this->delete('/sample-alpha/resources/'.$row->id, ['confirmed' => true])->assertRedirect();
        $this->assertNull(LearningResource::withTrashed()->find($row->id));
        $this->assertFalse(Storage::disk('local')->exists($row->path));
        $this->assertSame(0, (int) LearningResource::withTrashed()->forTenant($this->tenant)->sum('size'));
        $this->assertTrue(DB::table('activity_logs')->where('action', 'resources.delete')->where('subject_id', $row->id)->exists());
    }

    public function test_cross_tenant_ids_and_routes_fail_closed(): void
    {
        $row = $this->upload();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->login($beta->owner);
        $this->get('/sample-beta/resources/'.$row->id.'/download')->assertNotFound();
        $this->post('/sample-beta/resources/'.$row->id.'/archive', ['confirmed' => true, 'restore' => false])->assertNotFound();
        $this->get('/sample-alpha/resources')->assertNotFound();
    }

    public function test_archive_hides_download_and_restore_preserves_file(): void
    {
        $row = $this->upload();
        $url = '/sample-alpha/resources/'.$row->id;
        $this->post($url.'/archive', ['confirmed' => true, 'restore' => false])->assertRedirect();
        $this->get($url.'/download')->assertNotFound();
        Storage::disk('local')->assertExists($row->path);
        $this->get('/sample-alpha/resources?archived=1')->assertInertia(fn (Assert $p) => $p->where('resources.data.0.archived', true));
        $this->post($url.'/archive', ['confirmed' => true, 'restore' => true])->assertRedirect();
        $this->get($url.'/download')->assertOk();
    }

    public function test_invalid_uploads_and_identity_fields_are_rejected_without_files(): void
    {
        $html = UploadedFile::fake()->createWithContent('fake.pdf', '<html>not a pdf</html>');
        $spoof = new UploadedFile($html->getPathname(), 'fake.pdf', null, null, true);
        foreach ([UploadedFile::fake()->createWithContent('payload.php', '<?php echo 1;'), $this->image('huge.png')->size(10241), $spoof] as $file) {
            $this->postJson('/sample-alpha/resources', ['title' => 'Invalid', 'file' => $file])->assertUnprocessable();
        }
        $this->postJson('/sample-alpha/resources', ['title' => 'Invalid', 'tenant_id' => 99, 'file' => $this->image('ok.png')])->assertUnprocessable();
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $this->assertSame(0, LearningResource::forTenant($this->tenant)->count());
    }

    public function test_storage_quota_and_archive_confirmation_are_enforced(): void
    {
        config(['uploads.workspace_quota_mb' => 200]);
        $row = $this->upload();
        $row->forceFill(['size' => 5242880])->save();
        for ($i = 0; $i < 39; $i++) {
            $copy = $row->replicate();
            $copy->path = 'tenants/'.$this->tenant->id.'/resources/quota'.$i.'.png';
            $copy->save();
        }
        $this->postJson('/sample-alpha/resources', ['title' => 'No room', 'file' => $this->image('ok.png')])->assertUnprocessable();
        $this->postJson('/sample-alpha/resources/'.$row->id.'/archive', ['restore' => false])->assertUnprocessable();
        $this->assertSame(40, LearningResource::forTenant($this->tenant)->count());
    }

    public function test_admin_requires_explicit_tenant_context_and_guest_cannot_download(): void
    {
        $row = $this->upload();
        $this->login(PlatformAdmin::firstOrFail());
        $this->get('/admin/tenants/'.$this->tenant->id.'/resources')->assertOk();
        $this->get('/admin/tenants/'.$this->tenant->id.'/resources/'.$row->id.'/download')->assertOk();
        auth('web')->logout();
        $this->get('/sample-alpha/resources/'.$row->id.'/download')->assertRedirect('/sample-alpha/login');
    }

    public function test_failed_database_save_removes_the_new_private_file(): void
    {
        LearningResource::creating(function () {
            throw new \RuntimeException('Synthetic QA save failure');
        });
        $this->post('/sample-alpha/resources', ['title' => 'No orphan', 'file' => $this->image('ok.png')])->assertServerError();
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $this->assertSame(0, LearningResource::forTenant($this->tenant)->count());
    }

    public function test_corrupt_paths_cannot_serve_another_tenants_private_storage(): void
    {
        $row = $this->upload();
        $row->forceFill(['path' => 'tenants/999/resources/private.png'])->save();
        $this->get('/sample-alpha/resources/'.$row->id.'/download')->assertNotFound();
    }
}
