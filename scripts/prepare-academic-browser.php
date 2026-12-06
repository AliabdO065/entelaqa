<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

// Reuses the disposable-database guard and fictional staff setup; never targets application data.
require __DIR__.'/prepare-management-browser.php';

$studentPassword = getenv('AUTH_STUDENT_PASSWORD');
if (! is_string($studentPassword) || strlen($studentPassword) < 16 || strlen($studentPassword) > 72) {
    throw new RuntimeException('Provide a private disposable AUTH_STUDENT_PASSWORD.');
}
DB::transaction(function () use ($studentPassword): void {
    $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
    $student = $tenant->users()->where('role', 'student')->where('mobile', '+9990000000011')->where('name_en', 'Fictional Learner 1')->firstOrFail();
    $student->forceFill(['password' => $studentPassword, 'must_change_password' => false, 'auth_version' => $student->auth_version + 1, 'remember_token' => null])->save();
});
echo "Prepared the fictional academic student without displaying credentials.\n";
