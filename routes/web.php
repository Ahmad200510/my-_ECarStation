<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\FcmController;
use App\Http\Controllers\StationStaffController;
use App\Http\Controllers\SupportTicketManagementController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\dashboard\Analytics;
use Illuminate\Support\Facades\Route;

Route::get('/', [AdminController::class, 'showLoginForm']);
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:20,1')->name('locale.update');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [AdminController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AdminController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
        Route::get('/forgot-password', [AdminController::class, 'showForgotPasswordForm'])->name('password.request');
        Route::post('/forgot-password', [AdminController::class, 'sendResetLinkEmail'])->name('password.email');
        Route::get('/reset-password/{token}', [AdminController::class, 'showResetPasswordForm'])->name('password.reset');
        Route::post('/reset-password', [AdminController::class, 'resetPassword'])->name('password.update');
    });

    Route::middleware(['auth:admin', 'admin.access'])->group(function () {
        Route::post('/logout', [AdminController::class, 'logout'])->name('logout');
        Route::get('/dashboard', [Analytics::class, 'index'])->name('dashboard');

        Route::middleware('role:Administrator|Station Manager|Support Staff|super-admin|superadmin|support-staff|station-manager')->group(function () {
            Route::get('/staff', [StationStaffController::class, 'index'])
                ->middleware('permission:sessions.view')->name('staff.index');
            Route::post('/staff/reservations/{reservation}/start', [StationStaffController::class, 'startSession'])
                ->middleware(['permission:reservations.update', 'throttle:20,1'])->name('staff.reservations.start');
            Route::post('/staff/sessions/{session}/stop', [StationStaffController::class, 'stopCharging'])
                ->middleware(['permission:sessions.update', 'throttle:20,1'])->name('staff.sessions.stop');
            Route::post('/staff/sessions/{session}/depart', [StationStaffController::class, 'confirmDeparture'])
                ->middleware(['permission:sessions.update', 'throttle:20,1'])->name('staff.sessions.depart');

            Route::get('/support-tickets', [SupportTicketManagementController::class, 'index'])
                ->middleware('permission:tickets.view')->name('support-tickets.index');
            Route::get('/support-tickets/{ticket}', [SupportTicketManagementController::class, 'show'])
                ->middleware('permission:tickets.view')->name('support-tickets.show');
            Route::post('/support-tickets/{ticket}/replies', [SupportTicketManagementController::class, 'reply'])
                ->middleware(['permission:tickets.update', 'throttle:20,1'])->name('support-tickets.reply');
            Route::patch('/support-tickets/{ticket}', [SupportTicketManagementController::class, 'update'])
                ->middleware(['permission:tickets.update', 'throttle:20,1'])->name('support-tickets.update');
        });

        Route::middleware('role:Administrator|super-admin|superadmin')->group(function () {
            Route::get('/team', [AdminUserController::class, 'dashboardIndex'])->name('team.index');
            Route::post('/team', [AdminUserController::class, 'dashboardStore'])->middleware('throttle:10,1')->name('team.store');

            Route::get('/stations', [StationController::class, 'index'])->name('stations.index');
            Route::get('/stations/create', [StationController::class, 'create'])->name('stations.create');
            Route::post('/stations', [StationController::class, 'store'])->middleware('throttle:10,1')->name('stations.store');
            Route::get('/stations/{station}/edit', [StationController::class, 'edit'])->name('stations.edit');
            Route::put('/stations/{station}', [StationController::class, 'update'])->middleware('throttle:20,1')->name('stations.update');
            Route::get('/stations/{station}/support-staff', [StationController::class, 'editSupportStaff'])
                ->name('stations.support-staff.edit');
            Route::put('/stations/{station}/support-staff', [StationController::class, 'updateSupportStaff'])
                ->middleware('throttle:20,1')->name('stations.support-staff.update');
        });
    });
});

Route::middleware(['auth:admin', 'throttle:30,1'])
    ->post('/fcm/register-token', [FcmController::class, 'storeToken'])
    ->name('fcm.store');
Route::middleware(['auth:admin', 'throttle:30,1'])
    ->delete('/fcm/register-token', [FcmController::class, 'destroyToken'])
    ->name('fcm.destroy');
Route::middleware(['auth:admin', 'throttle:30,1'])
    ->post('/admin/save-fcm-token', [FcmController::class, 'storeToken'])
    ->name('admin.fcm.save');
