<?php

use App\Http\Controllers\SalaryController;
use Illuminate\Support\Facades\Route;

Route::get('teachers/payroll', [SalaryController::class, 'index'])->name('payroll.index');
Route::post('teachers/payroll/{salaryOperation}', [SalaryController::class, 'mutate'])->where('salaryOperation', 'plan|pay')->name('payroll.mutate')->middleware('throttle:20,1');
