<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('tenant_slugs')->where('slug', 'community')->exists() || DB::table('student_slugs')->where('slug', 'community')->exists()) {
            throw new RuntimeException('The community system slug conflicts with an existing reserved identity; resolve explicitly before migration.');
        }
        T::create('community_posts', function (Blueprint $t): void {
            $t->string('kind', 16);
            $t->string('status', 16)->default('draft');
            $t->string('title_ar', 160);
            $t->string('title_en', 160);
            $t->text('body_ar');
            $t->text('body_en');
            $t->string('location_ar', 200)->nullable();
            $t->string('location_en', 200)->nullable();
            $t->dateTime('starts_at')->nullable();
            $t->unsignedSmallInteger('capacity')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('created_by_user_id')->nullable();
            T::owner($t, 'created_by_user_id');
            $t->foreignId('created_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->index(['tenant_id', 'status', 'published_at', 'id'], 'community_feed_ix');
        });
        T::values('community_posts', 'kind', ['announcement', 'activity']);
        T::values('community_posts', 'status', ['draft', 'published', 'archived']);
        T::check('community_posts', 'community_author_ck', '(created_by_user_id IS NULL) <> (created_by_admin_id IS NULL)');
        T::check('community_posts', 'community_shape_ck', "(kind = 'activity' AND starts_at IS NOT NULL AND (capacity IS NULL OR capacity > 0)) OR (kind = 'announcement' AND starts_at IS NULL AND capacity IS NULL)");
        T::create('community_responses', function (Blueprint $t): void {
            $t->unsignedBigInteger('community_post_id');
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'community_post_id', 'community_posts');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->string('status', 16);
            $t->unsignedInteger('revision')->default(1);
            $t->unique(['tenant_id', 'community_post_id', 'student_profile_id'], 'community_student_response_uq');
            $t->index(['tenant_id', 'community_post_id', 'status'], 'community_response_count_ix');
        });
        T::values('community_responses', 'status', ['going', 'interested', 'declined']);
    }

    public function down(): void
    {
        if (DB::table('community_posts')->exists()) {
            throw new RuntimeException('Community history exists; archive it instead of rolling back its tables.');
        }
        Schema::dropIfExists('community_responses');
        Schema::dropIfExists('community_posts');
    }
};
