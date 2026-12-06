<?php

use App\Http\Controllers\FinanceController;
use Illuminate\Support\Facades\Route;

Route::get('finance', [FinanceController::class, 'index']);
Route::get('finance/students/{financeStudent}/charges', [FinanceController::class, 'charges'])->whereNumber('financeStudent');
Route::post('finance/sync', [FinanceController::class, 'mutate'])->defaults('financeOperation', 'sync')->middleware('throttle:120,1');
Route::post('finance/{financeOperation}', [FinanceController::class, 'mutate'])->where('financeOperation', 'plan|receipt|expense|stop')->middleware('throttle:30,1');
Route::post('finance/{financeId}/{financeOperation}', [FinanceController::class, 'mutate'])->whereNumber('financeId')->where('financeOperation', 'void|adjust')->middleware('throttle:30,1');
