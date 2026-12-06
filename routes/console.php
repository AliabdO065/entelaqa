<?php

use App\Actions\AccrueStudentFees;
use App\Actions\TakeAssessment;
use App\Models\Assessment;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('assessments:expire', function (): void {
    $count = 0;
    Assessment::whereHas('attempts', fn ($q) => $q->where('status', 'in_progress')->where('deadline_at', '<=', now()))->orderBy('id')->chunkById(100, function ($rows) use (&$count): void {
        foreach ($rows as $exam) {
            DB::transaction(function () use ($exam): void {
                Tenant::withTrashed()->whereKey($exam->tenant_id)->lockForUpdate()->firstOrFail();
                $locked = Assessment::forTenant($exam->tenant_id)->whereKey($exam->id)->lockForUpdate()->firstOrFail();
                app(TakeAssessment::class)->expire($locked);
            });
            $count++;
        }
    });
    $this->info('Finalized expired attempts for '.$count.' assessments.');
})->purpose('Finalize expired exams from previously saved answers, without accepting late edits.');
Schedule::command('assessments:expire')->everyMinute()->withoutOverlapping();

Artisan::command('finance:accrue', function (): void {
    Tenant::where('status', 'active')->orderBy('id')->chunkById(50, function ($tenants): void {
        foreach ($tenants as $tenant) {
            $after = 0;
            do {
                $result = app(AccrueStudentFees::class)->batch($tenant, $after);
                $after = $result['after'];
            } while ($result['more']);
        }
    });
    $this->info('Calculated due fees without recording payments.');
})->purpose('Idempotently accrue monthly/course and confirmed present/late lesson fees.');
Schedule::command('finance:accrue')->hourly()->withoutOverlapping();
