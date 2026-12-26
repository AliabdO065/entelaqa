<?php

use App\Http\Controllers\AcademicController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:progress')->group(function (): void {
    require __DIR__.'/attendance.php';
    require __DIR__.'/tasks.php';
});
Route::middleware('module:assessments')->group(fn () => require __DIR__.'/assessments.php');

// Loaded inside each authenticated teacher/admin tenant prefix, ahead of dynamic student routes.
Route::get('academics', [AcademicController::class, 'index'])->defaults('academicSection', 'catalog');
Route::get('academics/builder', [AcademicController::class, 'index'])->defaults('academicSection', 'builder');
Route::post('academics/timezone', [AcademicController::class, 'mutate'])->defaults('academicOperation', 'timezone');
Route::post('academics/structure', [AcademicController::class, 'mutate'])->defaults('academicOperation', 'structure');
Route::post('academics/{definitionType}', [AcademicController::class, 'mutate'])->where('definitionType', 'school_years|terms|grade_levels|subjects');
Route::patch('academics/{definitionType}/{academicDefinition}', [AcademicController::class, 'mutate'])->where('definitionType', 'school_years|terms|grade_levels|subjects')->whereNumber('academicDefinition');
Route::post('academics/{definitionType}/{academicDefinition}/{academicOperation}', [AcademicController::class, 'mutate'])->where('definitionType', 'school_years|terms|grade_levels|subjects')->whereNumber('academicDefinition')->where('academicOperation', 'archive|restore|delete');
Route::get('groups', [AcademicController::class, 'index'])->defaults('academicSection', 'groups');
Route::post('groups', [AcademicController::class, 'mutate'])->defaults('academicOperation', 'group');
Route::post('groups/private', [AcademicController::class, 'mutate'])->defaults('academicOperation', 'private');
Route::get('groups/{academicGroup}', [AcademicController::class, 'show'])->whereNumber('academicGroup');
Route::patch('groups/{academicGroup}', [AcademicController::class, 'mutate'])->whereNumber('academicGroup')->defaults('academicOperation', 'group');
Route::post('groups/{academicGroup}/{academicOperation}', [AcademicController::class, 'mutate'])->whereNumber('academicGroup')->where('academicOperation', 'archive|restore|enrollments');
Route::delete('groups/{academicGroup}', [AcademicController::class, 'mutate'])->whereNumber('academicGroup')->defaults('academicOperation', 'delete');
Route::post('groups/{academicGroup}/schedules', [AcademicController::class, 'mutate'])->whereNumber('academicGroup')->defaults('academicOperation', 'schedule');
Route::post('groups/{academicGroup}/schedules/{academicSchedule}/{academicOperation}', [AcademicController::class, 'mutate'])->whereNumber(['academicGroup', 'academicSchedule'])->where('academicOperation', 'generate|archive');
Route::get('sessions', [AcademicController::class, 'index'])->defaults('academicSection', 'sessions');
Route::post('sessions', [AcademicController::class, 'mutate'])->defaults('academicOperation', 'session');
Route::patch('sessions/{academicSession}', [AcademicController::class, 'mutate'])->whereNumber('academicSession')->defaults('academicOperation', 'session');

Route::delete('sessions/{academicSession}', [AcademicController::class, 'mutate'])->whereNumber('academicSession')->defaults('academicOperation', 'delete');
Route::get('sessions/{meetingSession}/join', [AcademicController::class, 'join'])->whereNumber('meetingSession');
