<?php

use App\Http\Controllers\AssessmentController;
use Illuminate\Support\Facades\Route;

Route::get('exams', [AssessmentController::class, 'index']);
Route::get('grades', [AssessmentController::class, 'index'])->defaults('gradeDirectory', true);
Route::get('exams/create', [AssessmentController::class, 'editor']);
Route::get('exams/candidates', [AssessmentController::class, 'candidates']);
Route::post('exams', [AssessmentController::class, 'mutate'])->defaults('examOperation', 'store')->middleware('throttle:30,1');
Route::get('exams/{assessment}', [AssessmentController::class, 'show'])->whereNumber('assessment');
Route::get('exams/{assessment}/edit', [AssessmentController::class, 'editor'])->whereNumber('assessment');
Route::get('exams/{assessment}/export', [AssessmentController::class, 'export'])->whereNumber('assessment');
Route::post('exams/{assessment}/{examOperation}', [AssessmentController::class, 'mutate'])->whereNumber('assessment')->where('examOperation', 'update|publish|revise|close|archive|release|hide|manual|start')->middleware('throttle:60,1');
Route::get('exams/{assessment}/attempts/{examAttempt}', [AssessmentController::class, 'attempt'])->whereNumber(['assessment', 'examAttempt']);
Route::post('exams/{assessment}/attempts/{examAttempt}/{examOperation}', [AssessmentController::class, 'mutate'])->whereNumber(['assessment', 'examAttempt'])->where('examOperation', 'save|submit|grade')->middleware('throttle:120,1');
