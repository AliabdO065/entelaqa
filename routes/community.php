<?php

use App\Http\Controllers\CommunityController;
use App\Http\Controllers\CommunityEngagementController;
use Illuminate\Support\Facades\Route;

Route::get('community', [CommunityController::class, 'index']);
Route::post('community/{communityPost}/vote', [CommunityEngagementController::class, 'mutate'])->defaults('engagementOperation', 'vote')->whereNumber('communityPost')->middleware('throttle:30,1');
Route::post('community/{communityPost}/submit-challenge', [CommunityEngagementController::class, 'mutate'])->defaults('engagementOperation', 'submit')->whereNumber('communityPost')->middleware('throttle:30,1');
Route::get('community/{communityPost}/answer', [CommunityEngagementController::class, 'answer'])->whereNumber('communityPost');
Route::get('community/{communityPost}/submissions', [CommunityEngagementController::class, 'submissions'])->whereNumber('communityPost');
Route::post('community/{communityPost}/submissions/{engagementSubmission}/review', [CommunityEngagementController::class, 'mutate'])->defaults('engagementOperation', 'review')->whereNumber(['communityPost', 'engagementSubmission'])->middleware('throttle:30,1');
Route::post('community', [CommunityController::class, 'mutate'])->defaults('communityOperation', 'store')->middleware('throttle:30,1');
Route::get('community/{communityPost}/participants', [CommunityController::class, 'participants'])->whereNumber('communityPost');
Route::post('community/{communityPost}/{communityOperation}', [CommunityController::class, 'mutate'])->whereNumber('communityPost')->where('communityOperation', 'update|archive|respond')->middleware('throttle:30,1');
