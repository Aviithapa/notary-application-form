<?php

//Route Dashboard

use App\Enums\ReviewStage;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\Admin\ApplicationStatusController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\ExamRecordController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\PasswordResetController;
 
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

// Staff change their own password
Route::middleware(['auth', 'role:admin,super_admin,account,sachiv'])->group(function () {
    Route::get('change-password', [PasswordResetController::class, 'showChangePassword'])->name('change.password');
    Route::post('change-password', [PasswordResetController::class, 'updatePassword'])->name('password.update');
});

// Review stages after the admin's approval: account.applications.* and sachiv.applications.*
foreach (ReviewStage::cases() as $stage) {
    Route::middleware(['auth', "role:{$stage->value}"])->prefix("dashboard/{$stage->value}/applications")->name("{$stage->value}.applications.")->group(function () {
        Route::get('/', [ReviewController::class, 'index'])->name('index');
        Route::get('{application}', [ReviewController::class, 'show'])->name('show');
        Route::patch('{application}', [ReviewController::class, 'decide'])->name('decide');
    });
}

// Everyone who applied to an exam and the stage each is at
Route::get('dashboard/sachiv/exams/{exam}', [ExamRecordController::class, 'show'])->middleware(['auth', 'role:sachiv'])->name('sachiv.exams.show');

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
