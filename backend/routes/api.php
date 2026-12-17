<?php

use App\Http\Controllers\Api\Admin\ActivityLogController;
use App\Http\Controllers\Api\Admin\AdvertisementController as AdminAdvertisementController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AdImageController;
use App\Http\Controllers\Api\AdvertisementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes: three blocks, deny by default
|--------------------------------------------------------------------------
| 1. PUBLIC      anyone, including guests
| 2. LOGGED IN   needs a valid login AND an active account
| 3. ADMIN       logged in, active account AND role = admin
|
| Every route in this file automatically gets the /api prefix.
*/

// ---------------------------------------------------------------
// 1. PUBLIC
// ---------------------------------------------------------------
Route::get('/ping', function () {
    return response()->json([
        'status' => 'ok',
        'app' => 'Afghan Marketplace API',
    ]);
});

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login']);

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/locations', [LocationController::class, 'index']);

Route::get('/advertisements', [AdvertisementController::class, 'index']);
// whereNumber: /advertisements/abc never reaches the controller (404).
Route::get('/advertisements/{advertisement}', [AdvertisementController::class, 'show'])
    ->whereNumber('advertisement');

// ---------------------------------------------------------------
// Logout: any logged-in user, even a suspended one, may log out.
// ---------------------------------------------------------------
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// ---------------------------------------------------------------
// 2. LOGGED IN (authenticated + active account)
// The order matters: first "who are you?", then "is your account active?"
// ---------------------------------------------------------------
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/user', function (Request $request) {
        return new UserResource($request->user());
    });

    Route::get('/my/advertisements', [AdvertisementController::class, 'mine']);

    // My account (REQ-15, 16, 17). No id in the URL: always the logged-in user.
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:30,1');
    // Only 5 tries per minute: stops guessing the current password.
    Route::put('/profile/password', [ProfileController::class, 'changePassword'])
        ->middleware('throttle:5,1');

    // Messaging (REQ-18, 19, 20). Participants only; see ConversationController.
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])
        ->whereNumber('conversation');
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'reply'])
        ->whereNumber('conversation')
        ->middleware('throttle:30,1');
    Route::post('/advertisements/{advertisement}/messages', [ConversationController::class, 'startFromAd'])
        ->whereNumber('advertisement')
        ->middleware('throttle:30,1');

    // throttle:20,1 = at most 20 new ads per minute per user (spam protection).
    Route::post('/advertisements', [AdvertisementController::class, 'store'])
        ->middleware('throttle:20,1');

    // Ownership: 'can:update,advertisement' asks AdvertisementPolicy::update
    // BEFORE the controller runs. Not the owner = 403.
    Route::put('/advertisements/{advertisement}', [AdvertisementController::class, 'update'])
        ->whereNumber('advertisement')
        ->middleware('advertisement');

    Route::delete('/advertisements/{advertisement}', [AdvertisementController::class, 'destroy'])
        ->whereNumber('advertisement')
        ->middleware('advertisement');

    // Pictures. Same ownership check as editing the ad itself.
    Route::post('/advertisements/{advertisement}/images', [AdImageController::class, 'store'])
        ->whereNumber('advertisement')
        ->middleware(['advertisement', 'throttle:30,1']);

    Route::delete('/advertisements/{advertisement}/images/{image}', [AdImageController::class, 'destroy'])
        ->whereNumber(['advertisement', 'image'])
        ->scopeBindings()
        ->middleware('advertisement');
});

// ---------------------------------------------------------------
// 3. ADMIN (authenticated + active + role admin)
// Every route added inside this group is protected automatically.
// A test in AdminAccessTest fails if an /api/admin route is ever
// added outside it.
// ---------------------------------------------------------------
Route::middleware(['auth:sanctum', 'active'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats']);

        // Users (REQ-21, REQ-24)
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->whereNumber('user');
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->whereNumber('user');

        // Advertisements (REQ-22, REQ-23)
        Route::get('/advertisements', [AdminAdvertisementController::class, 'index']);
        Route::post('/advertisements/{advertisement}/remove', [AdminAdvertisementController::class, 'remove'])
            ->whereNumber('advertisement');
        Route::post('/advertisements/{advertisement}/restore', [AdminAdvertisementController::class, 'restore'])
            ->whereNumber('advertisement');

        // Audit trail (read only)
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    });
