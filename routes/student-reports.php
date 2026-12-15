<?php

use App\Http\Controllers\StudentReportController;
use Illuminate\Support\Facades\Route;

Route::get('resources/reports', [StudentReportController::class, 'index']);
Route::get('resources/reports/candidates', [StudentReportController::class, 'candidates']);
Route::post('resources/reports', [StudentReportController::class, 'store'])->middleware('throttle:20,1');
Route::get('resources/reports/{reportId}/download', [StudentReportController::class, 'download'])->whereNumber('reportId');
Route::post('resources/reports/{reportId}/archive', [StudentReportController::class, 'archive'])->whereNumber('reportId')->middleware('throttle:30,1');
