<?php

namespace App\Actions;

use App\Models\Portfolio;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PortfolioWorkspaceSettings;
use App\Support\ReservedSlugs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SavePortfolio
{
    public function run(User $actor, Tenant $tenant, array $data, ?UploadedFile $image = null, array $teamImages = []): Portfolio
    {
        $path = null;
        $old = null;
        $newTeamPaths = [];
        $retiredTeamPaths = [];
        try {
            if ($image) {
                $path = $image->store('portfolio/'.$tenant->id, 'local');
            }
            $row = DB::transaction(function () use ($actor, $tenant, $data, $path, $teamImages, &$old, &$newTeamPaths, &$retiredTeamPaths) {
                $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $version = $actor->auth_version;
                $actor = User::whereKey($actor->id)->firstOrFail();
                abort_unless($actor->auth_version === $version, 403);
                $row = Portfolio::forTenant($tenant)->where('user_id', $actor->portfolioUserId())->lockForUpdate()->firstOrNew(['user_id' => $actor->portfolioUserId()]);
                $row->tenant_id = $tenant->id;
                Gate::forUser($actor)->authorize('update', $row);
                abort_if((int) $data['expected_revision'] !== ($row->exists ? $row->revision : 0), 409, __('community.conflict'));
                $reserved = DB::table('portfolio_handles')->where('handle', $data['handle'])->first();
                $workspaceSlug = DB::table('tenant_slugs')->where('slug', $data['handle'])->first();
                if (! ReservedSlugs::valid($data['handle']) || ($workspaceSlug && ! ($workspaceSlug->tenant_id === $tenant->id && $actor->role->value === 'owner'))) {
                    throw ValidationException::withMessages(['handle' => __('portfolio.handle_taken')]);
                }
                if ($reserved && (! $row->exists || $reserved->portfolio_id !== $row->id)) {
                    throw ValidationException::withMessages(['handle' => __('portfolio.handle_taken')]);
                }
                $old = $row->image_path;
                if (isset($data['workspace_settings'])) {
                    Gate::forUser($actor)->authorize('update', $tenant);
                    $settings = $data['workspace_settings'];
                    abort_unless(hash_equals(PortfolioWorkspaceSettings::fingerprint($tenant), $settings['expected_fingerprint']), 409, __('community.conflict'));
                    if ((bool) $settings['public_enabled'] !== (bool) $data['published']) {
                        throw ValidationException::withMessages(['published' => __('portfolio.invalid')]);
                    }
                    $tenant->forceFill(collect($settings)->only(PortfolioWorkspaceSettings::FIELDS)->all());
                    if ($data['published']) {
                        foreach (['ar', 'en'] as $language) {
                            foreach (['name', 'headline', 'bio'] as $field) {
                                $tenant->{$field.'_'.$language} = $data[$field.'_'.$language];
                            }
                            $tenant->{'introduction_'.$language} = $data['bio_'.$language];
                        }
                    }
                    $tenant->published_at = $settings['public_enabled'] ? ($tenant->published_at ?? now()) : null;
                    $tenant->save();
                }
                if (array_key_exists('team', $data)) {
                    abort_if($actor->role->value !== 'owner' && count($data['team']) > 0, 403);
                    $previous = collect($row->team ?? [])->keyBy('id');
                    $team = [];
                    abort_unless(count($teamImages) === count(array_intersect_key($teamImages, $data['team'])), 422);
                    foreach ($data['team'] as $i => $member) {
                        $oldPath = $previous->get($member['id'])['image_path'] ?? null;
                        $memberPath = ! empty($member['remove_image']) ? null : $oldPath;
                        if (isset($teamImages[$i])) {
                            $memberPath = $teamImages[$i]->store('portfolio/'.$tenant->id.'/team', 'local');
                            abort_unless($memberPath, 503);
                            $newTeamPaths[] = $memberPath;
                        }
                        $team[] = ['id' => $member['id'], 'name' => $member['name'], 'role' => $member['role'], 'image_path' => $memberPath];
                    }
                    $retiredTeamPaths = array_values(array_diff($previous->pluck('image_path')->filter()->all(), array_filter(array_column($team, 'image_path'))));
                    $row->team = $team;
                } else {
                    abort_if(count($teamImages) > 0, 422);
                }
                $row->forceFill(collect($data)->only(['handle', 'name_ar', 'name_en', 'headline_ar', 'headline_en', 'bio_ar', 'bio_en', 'brand_mode', 'brand_label', 'published'])->all());
                $row->skills = array_map(fn ($s) => ['ar' => $s['ar'], 'en' => $s['en']], $data['skills']);
                if (array_key_exists('interests', $data)) {
                    $row->interests = array_map(fn ($interest) => ['category' => $interest['category'], 'name' => ['ar' => $interest['name']['ar'], 'en' => filled($interest['name']['en'] ?? null) ? $interest['name']['en'] : $interest['name']['ar']]], $data['interests']);
                }
                $row->services = array_map(fn ($s) => ['title' => ['ar' => $s['title']['ar'], 'en' => $s['title']['en']], 'description' => ['ar' => $s['description']['ar'], 'en' => $s['description']['en']]], $data['services']);
                $row->image_path = $path ?: (! empty($data['remove_image']) ? null : $old);
                $row->revision = $row->exists ? $row->revision + 1 : 1;
                $row->save();
                if (! $reserved) {
                    DB::table('portfolio_handles')->insert(['tenant_id' => $tenant->id, 'portfolio_id' => $row->id, 'handle' => $row->handle, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('activity_logs')->insert(['tenant_id' => $tenant->id, 'actor_user_id' => $actor->id, 'action' => 'portfolio.update', 'subject_type' => 'portfolio', 'subject_id' => $row->id, 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

                return $row;
            });
        } catch (\Throwable $e) {
            foreach ($newTeamPaths as $teamPath) {
                Storage::disk('local')->delete($teamPath);
            }
            if ($path) {
                Storage::disk('local')->delete($path);
            }throw $e;
        }
        if ($old && $old !== $row->image_path) {
            Storage::disk('local')->delete($old);
        }

        foreach ($retiredTeamPaths as $teamPath) {
            if (str_starts_with($teamPath, 'portfolio/'.$tenant->id.'/team/')) {
                Storage::disk('local')->delete($teamPath);
            }
        }

        return $row;
    }
}
