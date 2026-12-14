<?php

namespace App\Http\Controllers;

use App\Http\Requests\InquiryRequest;
use App\Mail\InquiryReceived;
use App\Models\ActivityLog;
use App\Models\ContactLead;
use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformContactLead;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Support\DirectoryOrder;
use App\Support\DirectorySearch;
use App\Support\InquiryTokens;
use App\Support\TenantContext;
use App\Support\WorkspaceSlugs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class InquiryController
{
    public function store(InquiryRequest $r, InquiryTokens $tokens)
    {
        $slug = $r->route('teacherSlug');
        $tenant = $slug ? app(WorkspaceSlugs::class)->resolve($slug) : null;
        if ($slug) {
            abort_unless($tenant && $tenant->slug === $slug && $tenant->status->value === 'active' && $tenant->published_at?->lte(now()), 404);
        }
        $ready = $tokens->validate($r->validated('form_token'), $tenant?->id);
        // Honeypot bots receive the same generic response without creating a lead or notification.
        if ($r->filled('website')) {
            return response()->json(['received' => true], 202)->header('Cache-Control', 'private, no-store');
        }
        if (! $ready) {
            throw ValidationException::withMessages(['form_token' => __('inquiries.wait')]);
        }
        $lead = DB::transaction(function () use ($r, $tenant) {
            if ($tenant) {
                $target = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                abort_unless($target->status->value === 'active' && $target->published_at?->lte(now()), 404);
            }
            $lead = $tenant ? new ContactLead : new PlatformContactLead;
            $lead->forceFill(['name' => $r->validated('name'), 'mobile' => $r->validated('mobile'), 'email' => $r->validated('email'),
                'inquiry_type' => $r->validated('type'), 'message' => $r->validated('message'), 'status' => 'new', 'locale' => app()->getLocale(), ...($tenant ? ['tenant_id' => $tenant->id] : [])])->save();

            return $lead;
        });
        $this->notify($tenant, $lead->id, $lead->locale);

        return response()->json(['received' => true], 201)->header('Cache-Control', 'private, no-store');
    }

    private function target(Request $r): ?Tenant
    {
        return $r->route('adminTenant') ?? ($r->routeIs('admin.*') ? null : app(TenantContext::class)->get());
    }

    public function index(Request $r)
    {
        $tenant = $this->target($r);
        $class = $tenant ? ContactLead::class : PlatformContactLead::class;
        Gate::authorize('viewAny', [$class, $tenant]);
        $f = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:new,contacted,converted,closed'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $tenant ? ContactLead::forTenant($tenant) : PlatformContactLead::query();
        if ($f['status'] ?? null) {
            $query->where('status', $f['status']);
        }
        if ($f['search'] ?? null) {
            $query->where(fn ($q) => DirectorySearch::text($q, $f['search'], ['name', 'email', 'message', 'inquiry_type'], ['mobile']));
        }
        $base = $r->routeIs('admin.*') ? ($tenant ? '/admin/tenants/'.$tenant->id : '/admin') : '/'.$tenant->slug;

        return Inertia::render('Inquiries', ['leads' => DirectoryOrder::apply($query, $r, ['name' => 'name', 'status' => 'status', 'created_at' => 'created_at', 'type' => 'inquiry_type'])->paginate(20)->withQueryString()->through(fn ($l) => $l->only(['id', 'name', 'mobile', 'email', 'inquiry_type', 'message', 'status', 'private_notes', 'revision', 'created_at'])),
            'filters' => $f, 'base' => $base, 'canManage' => $tenant ? Gate::allows('manage', [AcademicPolicy::class, $tenant]) : true,
            'management' => ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug,
                'name' => $tenant ? ['ar' => $tenant->name_ar, 'en' => $tenant->name_en] : ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']]]);
    }

    public function update(Request $r)
    {
        $lead = $r->route('inquiry');
        Gate::authorize('update', $lead);
        $data = $r->validate(['status' => ['required', 'in:new,contacted,converted,closed'], 'private_notes' => ['nullable', 'string', 'max:5000'], 'revision' => ['required', 'integer', 'min:1'], 'tenant_id' => ['prohibited'], 'mobile' => ['prohibited'], 'role' => ['prohibited']]);
        DB::transaction(function () use ($lead, $data, $r): void {
            if ($lead instanceof ContactLead) {
                Tenant::withTrashed()->whereKey($lead->tenant_id)->lockForUpdate()->firstOrFail();
            }
            $locked = $lead->newQuery()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($r->user()->fresh())->authorize('update', $locked);
            abort_if($locked->revision !== (int) $data['revision'], 409, __('inquiries.conflict'));
            $locked->forceFill(['status' => $data['status'], 'private_notes' => array_key_exists('private_notes', $data) ? $data['private_notes'] : $locked->private_notes, 'revision' => $locked->revision + 1, 'closed_at' => $data['status'] === 'closed' ? now() : null])->save();
            $admin = $r->user() instanceof PlatformAdmin;
            $log = $locked instanceof ContactLead ? new ActivityLog : new PlatformActivityLog;
            $log->forceFill(['actor_admin_id' => $admin ? $r->user()->id : null, ...($locked instanceof ContactLead ? ['tenant_id' => $locked->tenant_id, 'actor_user_id' => $admin ? null : $r->user()->id] : []),
                'action' => 'inquiry.updated', 'subject_type' => 'contact_lead', 'subject_id' => $locked->id, 'occurred_at' => now()])->save();
        });

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    private function notify(?Tenant $tenant, int $id, string $locale): void
    {
        $recipient = $tenant ? $tenant->owner?->email : config('inquiries.platform_recipient');
        if (! config('inquiries.notifications') || config('mail.default') !== 'smtp' || ! config('mail.mailers.smtp.host')
            || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            return;
        }
        try {
            Mail::to($recipient)->send(new InquiryReceived(rtrim(config('app.url'), '/').($tenant ? '/'.$tenant->slug : '/admin').'/contact', $locale));
        } catch (\Throwable) {
            Log::warning('Inquiry notification delivery failed.', ['scope' => $tenant ? 'tenant' : 'platform', 'inquiry_id' => $id]);
        }
    }
}
