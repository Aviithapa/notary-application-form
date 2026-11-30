<?php

//Route Dashboard

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Account\ApplicationController as AccountApplicationController;
use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\Admin\ApplicationStatusController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\PasswordResetController;
 
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

// Staff change their own password
Route::middleware(['auth', 'role:admin,super_admin,account'])->group(function () {
    Route::get('change-password', [PasswordResetController::class, 'showChangePassword'])->name('change.password');
    Route::post('change-password', [PasswordResetController::class, 'updatePassword'])->name('password.update');
});

// Account section: payment check of approved applications
Route::middleware(['auth', 'role:account'])->prefix('dashboard/account/applications')->name('account.applications.')->group(function () {
    Route::get('/', [AccountApplicationController::class, 'index'])->name('index');
    Route::get('{application}', [AccountApplicationController::class, 'show'])->name('show');
    Route::patch('{application}', [AccountApplicationController::class, 'decide'])->name('decide');
});

// CMS 
Route::middleware(['auth', 'admin:admin,super_admin'])->group(function () {

    // User management (admins only: it can change anyone's role)
    Route::resource('dashboard/user', UserController::class);

    // Service management
    Route::resource('dashboard/services', ServiceController::class)->except('show')->names('services');
    Route::resource('dashboard/exams', ExamController::class)->except('show')->names('exams');
    Route::get('dashboard/exams/{exam}/applications', [ExamController::class, 'applications'])->name('exams.applications');
    Route::get('dashboard/exams/{exam}/applications/{application}', [ExamController::class, 'showApplication'])->name('exams.applications.show');
    Route::patch('dashboard/exams/{exam}/applications/{application}/status', [ApplicationStatusController::class, 'update'])->name('exams.applications.status');
    Route::get('dashboard/applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::patch('dashboard/applications/status', [ApplicationStatusController::class, 'bulk'])->name('applications.bulk-status');
    Route::get('dashboard/exams/{exam}/applications/{application}/admit-card', [ApplicationStatusController::class, 'admitCard'])->name('exams.applications.admit-card');

});
