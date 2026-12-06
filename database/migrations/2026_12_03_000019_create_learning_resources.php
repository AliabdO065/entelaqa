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
        T::create('learning_resources', function (Blueprint $t): void {
            $t->string('title', 160);
            $t->text('description')->nullable();
            $t->string('path')->unique();
            $t->string('original_name', 180);
            $t->string('mime', 80);
            $t->unsignedBigInteger('size');
            $t->unsignedBigInteger('uploaded_by_user_id')->nullable();
            T::foreign($t, 'uploaded_by_user_id', 'users');
            $t->foreignId('uploaded_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->softDeletes();
            $t->index(['tenant_id', 'deleted_at', 'id']);
        });
        T::check('learning_resources', 'learning_resources_actor_ck', '(uploaded_by_user_id IS NULL) <> (uploaded_by_admin_id IS NULL)');
        T::check('learning_resources', 'learning_resources_size_ck', 'size > 0 AND size <= 5242880');
    }

    public function down(): void
    {
        if (DB::table('learning_resources')->exists()) {
            throw new RuntimeException('Archive resources; do not discard existing file history.');
        }
        Schema::dropIfExists('learning_resources');
    }
};
