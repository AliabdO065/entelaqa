<?php

use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('tasks', [TaskController::class, 'index']);
Route::get('tasks/create', [TaskController::class, 'editor']);
Route::post('tasks', [TaskController::class, 'mutate'])->defaults('taskOperation', 'store')->middleware('throttle:30,1');
Route::get('tasks/{managedTask}', [TaskController::class, 'show'])->whereNumber('managedTask');
Route::get('tasks/{managedTask}/edit', [TaskController::class, 'editor'])->whereNumber('managedTask');
Route::post('tasks/{managedTask}/{taskOperation}', [TaskController::class, 'mutate'])->whereNumber('managedTask')->where('taskOperation', 'update|publish|archive')->middleware('throttle:60,1');
Route::post('tasks/{managedTask}/assignments/{taskAssignment}/progress', [TaskController::class, 'mutate'])->whereNumber(['managedTask', 'taskAssignment'])->defaults('taskOperation', 'progress')->middleware('throttle:60,1');
Route::get('tasks/{managedTask}/assignments/{taskAssignment}/history', [TaskController::class, 'history'])->whereNumber(['managedTask', 'taskAssignment']);
