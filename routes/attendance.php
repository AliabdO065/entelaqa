<?php

use App\Http\Controllers\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::get('attendance', [AttendanceController::class, 'index']);
Route::get('attendance/{attendanceSession}', [AttendanceController::class, 'show'])->whereNumber('attendanceSession');
Route::get('attendance/{attendanceSession}/report', [AttendanceController::class, 'show'])->whereNumber('attendanceSession')->defaults('report', true);
Route::get('attendance/{attendanceSession}/export', [AttendanceController::class, 'export'])->whereNumber('attendanceSession');
Route::post('attendance/{attendanceSession}/{attendanceOperation}', [AttendanceController::class, 'mutate'])->whereNumber('attendanceSession')->where('attendanceOperation', 'open|close|lookup|confirm')->middleware('throttle:120,1');
Route::post('attendance/{attendanceSession}/records/{attendanceRecord}/correct', [AttendanceController::class, 'mutate'])->whereNumber(['attendanceSession', 'attendanceRecord'])->defaults('attendanceOperation', 'correct')->middleware('throttle:30,1');
Route::get('attendance/{attendanceSession}/records/{attendanceRecord}/history', [AttendanceController::class, 'history'])->whereNumber(['attendanceSession', 'attendanceRecord']);
Route::get('groups/{academicGroup}/cards', [AttendanceController::class, 'groupCards'])->whereNumber('academicGroup');
Route::post('students/{managedStudent}/card/rotate', [AttendanceController::class, 'mutate'])->whereNumber('managedStudent')->defaults('attendanceOperation', 'rotate')->middleware('throttle:10,1');
