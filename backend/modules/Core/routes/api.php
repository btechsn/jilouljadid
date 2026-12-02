<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\Api\V1\AssistantController;
use Modules\Core\Http\Controllers\Api\V1\AuthController;
use Modules\Core\Http\Controllers\Api\V1\MediaController;
use Modules\Core\Http\Controllers\Api\V1\MembershipCardOrderController;
use Modules\Core\Http\Controllers\Api\V1\NotificationController;
use Modules\Core\Http\Controllers\Api\V1\NotificationPreferenceController;
use Modules\Core\Http\Controllers\Api\V1\OrganizationController;
use Modules\Core\Http\Controllers\Api\V1\PaymentWebhookController;
use Modules\Core\Http\Controllers\Api\V1\PublicSettingController;
use Modules\Core\Http\Controllers\Api\V1\PublicStatsController;
use Modules\Core\Http\Controllers\Api\V1\SearchController;
use Modules\Core\Http\Controllers\Api\V1\PushSubscriptionController;
use Modules\Core\Http\Controllers\Api\V1\UserController;

/*
|--------------------------------------------------------------------------
| Core API Routes
|--------------------------------------------------------------------------
*/

// Authentification (publiques)
Route::prefix('api/v1/auth')->name('auth.')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->name('register');
    Route::post('login', [AuthController::class, 'login'])->name('login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('reset');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum')->name('logout');
    Route::get('user', [AuthController::class, 'user'])->middleware('auth:sanctum')->name('user');
    Route::put('profile', [AuthController::class, 'updateProfile'])->middleware('auth:sanctum')->name('profile');
    Route::post('avatar', [AuthController::class, 'updateAvatar'])->middleware('auth:sanctum')->name('avatar');
    Route::put('password', [AuthController::class, 'changePassword'])->middleware('auth:sanctum')->name('password');
    Route::delete('account', [AuthController::class, 'deleteAccount'])->middleware(['auth:sanctum', 'throttle:5,1'])->name('account.delete');
});

Route::prefix('api/v1')->group(function () {
    Route::get('settings/public', PublicSettingController::class);
    Route::get('stats/public', PublicStatsController::class)->middleware('throttle:60,1');
    Route::get('search', SearchController::class)->middleware('throttle:30,1');
    Route::post('assistant/chat', AssistantController::class)->middleware('throttle:20,1');
    Route::post('payments/wave/webhook', [PaymentWebhookController::class, 'wave']);
    Route::post('payments/orange-money/webhook', [PaymentWebhookController::class, 'orangeMoney']);
    Route::post('payments/paytech/webhook', [PaymentWebhookController::class, 'paytech']);
    Route::post('payments/stripe/webhook', [PaymentWebhookController::class, 'stripe']);
    Route::post('payments/paypal/webhook', [PaymentWebhookController::class, 'paypal']);
    Route::get('payments/paypal/return', [PaymentWebhookController::class, 'paypalReturn'])->middleware('throttle:30,1');
    Route::get('membership-card/offer', [MembershipCardOrderController::class, 'offer']);
});

Route::prefix('api/v1')->middleware('auth:sanctum')->group(function () {
    // Utilisateurs
    Route::apiResource('users', UserController::class);
    
    // Organizations
    Route::apiResource('organizations', OrganizationController::class);
    
    // Notifications
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
        Route::get('preferences', [NotificationPreferenceController::class, 'index'])->name('preferences');
        Route::put('preferences', [NotificationPreferenceController::class, 'update'])->name('preferences.update');
    });

    Route::post('media', [MediaController::class, 'store']);
    Route::post('notifications/push-subscriptions', [PushSubscriptionController::class, 'store']);
    Route::delete('notifications/push-subscriptions', [PushSubscriptionController::class, 'destroy']);

    Route::get('membership-card/order', [MembershipCardOrderController::class, 'current']);
    Route::post('membership-card/order', [MembershipCardOrderController::class, 'store'])->middleware('throttle:10,1');
    Route::post('membership-card/order/pay', [MembershipCardOrderController::class, 'pay'])->middleware('throttle:10,1');
});
