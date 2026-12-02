<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChargerController;
use App\Http\Controllers\Api\ChargingSessionController;
use App\Http\Controllers\Api\ConnectorController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\StationController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\UserNotificationController;
use App\Http\Controllers\FcmController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\StationStaffController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifySignedEmail'])
    ->middleware(['signed', 'throttle:10,1'])->name('verification.verify');

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/vehicle-types', [VehicleController::class, 'types'])->name('vehicle-types.index');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
    Route::post('/auth/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::post('/auth/otp/request', [AuthController::class, 'requestEmailOtp'])->middleware('throttle:5,1');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyEmailOtp'])->middleware('throttle:10,1');
    Route::post('/admin/auth/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/admin/auth/forgot-password', [AdminAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/admin/auth/reset-password', [AdminAuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::post('/admin/auth/email/verification-notification', [AdminAuthController::class, 'requestEmailVerification'])
        ->middleware('throttle:5,1')->name('admin.auth.verification.send');
    Route::get('/stations', [StationController::class, 'index'])->name('stations.index');
    Route::get('/stations/{station}', [StationController::class, 'show'])->name('stations.show');
    Route::get('/stations/{station}/reviews', [ReviewController::class, 'index'])->name('stations.reviews.index');
    Route::get('/chargers', [ChargerController::class, 'index'])->name('chargers.index');
    Route::get('/chargers/{charger}', [ChargerController::class, 'show'])->name('chargers.show');
    Route::get('/chargers/{charger}/connectors', [ConnectorController::class, 'index'])->name('chargers.connectors.index');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/fcm/register-token', [FcmController::class, 'storeToken'])
            ->middleware('throttle:30,1')->name('fcm.tokens.store');
        Route::delete('/fcm/register-token', [FcmController::class, 'destroyToken'])
            ->middleware('throttle:30,1')->name('fcm.tokens.destroy');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:10,1')->name('auth.refresh');
        Route::get('/profile', [AuthController::class, 'profile'])->name('profile.show');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('/auth/device-token', [AuthController::class, 'updateDeviceToken'])->name('auth.device-token.update');
        Route::patch('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
        Route::put('/auth/password', [AuthController::class, 'changePassword'])->name('auth.password.update');
        Route::post('/auth/email/verification-notification', [AuthController::class, 'resendEmailVerification'])
            ->middleware('throttle:6,1')->name('verification.send');

        Route::middleware('role:ev-user')->group(function () {
            Route::get('/my-vehicles', [VehicleController::class, 'index'])->name('my-vehicles.index');
            Route::post('/my-vehicles', [VehicleController::class, 'store'])->name('my-vehicles.store');

            Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
            Route::get('/stations/{station}/favorite', [FavoriteController::class, 'show'])->name('stations.favorite.show');
            Route::post('/stations/{station}/favorite', [FavoriteController::class, 'toggle'])->name('stations.favorite.toggle');
            Route::post('/stations/{station}/reviews', [ReviewController::class, 'store'])->name('stations.reviews.store');
            Route::get('/support-tickets', [SupportTicketController::class, 'index'])->name('support-tickets.index');
            Route::post('/support-tickets', [SupportTicketController::class, 'store'])->name('support-tickets.store');
            Route::get('/support-tickets/{ticket}', [SupportTicketController::class, 'show'])->name('support-tickets.show');

            Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
            Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
            Route::match(['put', 'patch'], '/vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
            Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');

            Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
            Route::post('/reservations/calculate', [ReservationController::class, 'calculate'])->name('reservations.calculate');
            Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
            Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
            Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');

            Route::get('/sessions', [ChargingSessionController::class, 'index'])->name('sessions.index');
            Route::get('/sessions/{session}', [ChargingSessionController::class, 'show'])->name('sessions.show');
            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
            Route::post('/sessions/{session}/payment-intent', [PaymentController::class, 'processPayment'])->name('payments.intent');
        });

        Route::get('/notifications', [UserNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/read-all', [UserNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [UserNotificationController::class, 'markAsRead'])->name('notifications.read');

        Route::post('/admin/auth/logout', [AdminAuthController::class, 'logout'])->middleware('admin.access')->name('admin.auth.logout');
        Route::get('/admin/auth/me', [AdminAuthController::class, 'me'])->middleware('admin.access')->name('admin.auth.me');
        Route::post('/admin/auth/logout-all', [AuthController::class, 'logoutAll'])->middleware('admin.access')->name('admin.auth.logout-all');
        Route::post('/admin/auth/refresh', [AuthController::class, 'refresh'])
            ->middleware(['admin.access', 'throttle:10,1'])->name('admin.auth.refresh');
        Route::prefix('/admin')->name('admin.')->middleware([
            'admin.access',
            'role:Administrator|Station Manager|Support Staff|super-admin|superadmin|station-manager|support-staff',
        ])->group(function () {
            Route::get('/stations', [StationController::class, 'adminIndex'])->middleware('admin.permission:stations.view')->name('stations.index');
            Route::post('/stations', [StationController::class, 'store'])->middleware('admin.permission:stations.create')->name('stations.store');
            Route::get('/stations/{station}', [StationController::class, 'adminShow'])->middleware('admin.permission:stations.view')->name('stations.show');
            Route::match(['put', 'patch'], '/stations/{station}', [StationController::class, 'update'])->middleware('admin.permission:stations.update')->name('stations.update');
            Route::delete('/stations/{station}', [StationController::class, 'destroy'])->middleware('admin.permission:stations.delete')->name('stations.destroy');
            Route::get('/chargers', [ChargerController::class, 'adminIndex'])->middleware('admin.permission:chargers.view')->name('chargers.index');
            Route::post('/chargers', [ChargerController::class, 'store'])->middleware('admin.permission:chargers.create')->name('chargers.store');
            Route::get('/chargers/{charger}', [ChargerController::class, 'adminShow'])->middleware('admin.permission:chargers.view')->name('chargers.show');
            Route::match(['put', 'patch'], '/chargers/{charger}', [ChargerController::class, 'update'])->middleware('admin.permission:chargers.update')->name('chargers.update');
            Route::delete('/chargers/{charger}', [ChargerController::class, 'destroy'])->middleware('admin.permission:chargers.delete')->name('chargers.destroy');

            Route::get('/chargers/{charger}/connectors', [ConnectorController::class, 'index'])->middleware('admin.permission:chargers.view')->name('connectors.index');
            Route::post('/chargers/{charger}/connectors', [ConnectorController::class, 'store'])->middleware('admin.permission:chargers.update')->name('connectors.store');
            Route::match(['put', 'patch'], '/chargers/{charger}/connectors/{connector}', [ConnectorController::class, 'update'])->middleware('admin.permission:chargers.update')->name('connectors.update');
            Route::delete('/chargers/{charger}/connectors/{connector}', [ConnectorController::class, 'destroy'])->middleware('admin.permission:chargers.update')->name('connectors.destroy');

            Route::get('/reservations', [ReservationController::class, 'adminIndex'])->middleware('admin.permission:reservations.view')->name('reservations.index');
            Route::post('/reservations/{reservation}/start', [StationStaffController::class, 'startSession'])
                ->middleware('admin.permission:reservations.update')->name('reservations.start');
            Route::get('/sessions', [ChargingSessionController::class, 'adminIndex'])->middleware('admin.permission:sessions.view')->name('sessions.index');
            Route::post('/sessions/{session}/stop', [StationStaffController::class, 'stopCharging'])
                ->middleware('admin.permission:sessions.update')->name('sessions.stop');
            Route::post('/sessions/{session}/departure', [StationStaffController::class, 'confirmDeparture'])
                ->middleware('admin.permission:sessions.update')->name('sessions.departure');
            Route::get('/payments', [PaymentController::class, 'adminIndex'])->middleware('admin.permission:payments.view')->name('payments.index');

            Route::middleware('role:Administrator|super-admin|superadmin')->group(function () {
                Route::get('/users', [AdminUserController::class, 'index'])->middleware('admin.permission:users.view')->name('users.index');
                Route::post('/users', [AdminUserController::class, 'store'])->middleware('admin.permission:users.create')->name('users.store');
                Route::patch('/users/{id}/roles', [AdminUserController::class, 'updateRoles'])->middleware('admin.permission:users.update')->name('users.roles.update');
                Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->middleware('admin.permission:users.delete')->name('users.destroy');

                Route::get('/roles', [RoleController::class, 'index'])->middleware('admin.permission:roles.view')->name('roles.index');
                Route::post('/roles', [RoleController::class, 'store'])->middleware('admin.permission:roles.create')->name('roles.store');
                Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('admin.permission:roles.view')->name('roles.show');
                Route::match(['put', 'patch'], '/roles/{role}', [RoleController::class, 'update'])->middleware('admin.permission:roles.update')->name('roles.update');
                Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('admin.permission:roles.delete')->name('roles.destroy');
            });

            Route::get('/notifications', [UserNotificationController::class, 'index'])->name('notifications.index');
            Route::patch('/notifications/read-all', [UserNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
            Route::patch('/notifications/{notification}/read', [UserNotificationController::class, 'markAsRead'])->name('notifications.read');
        });
    });
});

Route::post('/webhooks/stripe', [PaymentController::class, 'stripeWebhook'])
    ->middleware('throttle:120,1')->name('webhooks.stripe');

Route::middleware(['auth:sanctum', 'role:ev-user'])
    ->prefix('mock')
    ->name('api.mock.')
    ->group(function () {
        Route::post('/sessions/{session}/payment', [PaymentController::class, 'createMockPayment'])
            ->name('sessions.payment');
        Route::post('/payments/{payment}/success', [PaymentController::class, 'simulateMockSuccess'])
            ->name('payments.success');
        Route::post('/payments/{payment}/fail', [PaymentController::class, 'simulateMockFailure'])
            ->name('payments.fail');
    });
