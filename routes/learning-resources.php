<?php

require __DIR__.'/student-reports.php';

use App\Http\Controllers\LearningResourceController;
use Illuminate\Support\Facades\Route;

Route::get('resources', [LearningResourceController::class, 'index']);
Route::post('resources', [LearningResourceController::class, 'store'])->middleware('throttle:10,1');
Route::get('resources/{resourceId}/download', [LearningResourceController::class, 'download'])->whereNumber('resourceId')->middleware('throttle:60,1');
Route::post('resources/{resourceId}/archive', [LearningResourceController::class, 'archive'])->whereNumber('resourceId')->middleware('throttle:30,1');
Route::delete('resources/{resourceId}', [LearningResourceController::class, 'destroy'])->whereNumber('resourceId')->middleware('throttle:30,1');
