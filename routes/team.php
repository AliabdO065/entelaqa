<?php

use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('teachers', [TeamController::class, 'index']);
Route::post('teachers/settings', [TeamController::class, 'mutate'])->defaults('teamOperation', 'settings')->middleware('throttle:20,1');
Route::post('teachers/assign', [TeamController::class, 'mutate'])->defaults('teamOperation', 'assign')->middleware('throttle:30,1');
Route::post('teachers', [TeamController::class, 'mutate'])->defaults('teamOperation', 'store')->middleware('throttle:20,1');
Route::post('teachers/{teamMember}/{teamOperation}', [TeamController::class, 'mutate'])->whereNumber('teamMember')->where('teamOperation', 'update|suspend|reactivate|archive|restore|reset')->middleware('throttle:20,1');
