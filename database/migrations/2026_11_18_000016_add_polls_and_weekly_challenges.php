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
        DB::statement('ALTER TABLE community_posts DROP CHECK community_posts_kind_ck, DROP CHECK community_shape_ck');
        Schema::table('community_posts', function (Blueprint $t): void {
            $t->dateTime('closes_at')->nullable();
            $t->unique(['tenant_id', 'id', 'kind'], 'community_kind_identity_uq');
        });
        T::values('community_posts', 'kind', ['announcement', 'activity', 'poll', 'challenge']);
        T::check('community_posts', 'community_shape_ck', "(kind = 'activity' AND starts_at IS NOT NULL AND closes_at IS NULL AND (capacity IS NULL OR capacity > 0)) OR (kind = 'announcement' AND starts_at IS NULL AND closes_at IS NULL AND capacity IS NULL) OR (kind IN ('poll','challenge') AND capacity IS NULL AND starts_at IS NOT NULL AND closes_at IS NOT NULL AND closes_at > starts_at)");
        T::create('community_poll_options', function (Blueprint $t): void {
            $t->unsignedBigInteger('community_post_id');
            $t->string('post_kind', 16)->default('poll');
            $t->foreign(['tenant_id', 'community_post_id', 'post_kind'], 'poll_option_post_fk')->references(['tenant_id', 'id', 'kind'])->on('community_posts')->restrictOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('label_ar', 200);
            $t->string('label_en', 200);
            $t->unique(['tenant_id', 'community_post_id', 'id'], 'poll_option_identity_uq');
            $t->unique(['tenant_id', 'community_post_id', 'position'], 'poll_option_position_uq');
        });
        T::values('community_poll_options', 'post_kind', ['poll']);
        T::create('community_poll_votes', function (Blueprint $t): void {
            $t->unsignedBigInteger('community_post_id');
            $t->unsignedBigInteger('poll_option_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->foreign(['tenant_id', 'community_post_id', 'poll_option_id'], 'poll_vote_option_fk')->references(['tenant_id', 'community_post_id', 'id'])->on('community_poll_options')->restrictOnDelete();
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unsignedInteger('revision')->default(1);
            $t->unique(['tenant_id', 'community_post_id', 'student_profile_id'], 'poll_student_vote_uq');
            $t->index(['poll_option_id', 'tenant_id'], 'poll_option_count_ix');
        });
        T::create('community_challenge_submissions', function (Blueprint $t): void {
            $t->unsignedBigInteger('community_post_id');
            $t->string('post_kind', 16)->default('challenge');
            $t->foreign(['tenant_id', 'community_post_id', 'post_kind'], 'challenge_submission_post_fk')->references(['tenant_id', 'id', 'kind'])->on('community_posts')->restrictOnDelete();
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->text('answer_text');
            $t->string('status', 16)->default('submitted');
            $t->text('feedback')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unique(['tenant_id', 'community_post_id', 'student_profile_id'], 'challenge_student_submission_uq');
            $t->index(['tenant_id', 'community_post_id', 'status', 'id'], 'challenge_review_ix');
        });
        T::values('community_challenge_submissions', 'post_kind', ['challenge']);
        T::values('community_challenge_submissions', 'status', ['submitted', 'completed', 'needs_work']);
        T::check('community_challenge_submissions', 'challenge_review_shape_ck', "(status = 'submitted' AND reviewed_at IS NULL AND feedback IS NULL) OR (status IN ('completed','needs_work') AND reviewed_at IS NOT NULL)");
    }

    public function down(): void
    {
        if (DB::table('community_posts')->whereIn('kind', ['poll', 'challenge'])->exists()) {
            throw new RuntimeException('Interactive community history exists; archive instead of rolling it back.');
        }
        Schema::dropIfExists('community_challenge_submissions');
        Schema::dropIfExists('community_poll_votes');
        Schema::dropIfExists('community_poll_options');
        DB::statement('ALTER TABLE community_posts DROP CHECK community_posts_kind_ck, DROP CHECK community_shape_ck');
        Schema::table('community_posts', function (Blueprint $t): void {
            $t->dropUnique('community_kind_identity_uq');
            $t->dropColumn('closes_at');
        });
        T::values('community_posts', 'kind', ['announcement', 'activity']);
        T::check('community_posts', 'community_shape_ck', "(kind = 'activity' AND starts_at IS NOT NULL AND (capacity IS NULL OR capacity > 0)) OR (kind = 'announcement' AND starts_at IS NULL AND capacity IS NULL)");
    }
};
