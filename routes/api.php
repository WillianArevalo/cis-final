<?php

use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\GradeReportController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ScholarProjectController;
use App\Http\Controllers\Api\ScholarReportController;
use App\Http\Controllers\Api\ScholarshipController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('public/meta', [AuthController::class, 'publicMeta']);
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::put('auth/email', [AuthController::class, 'updateEmail'])->middleware('api.auth:update-email');

    Route::middleware('api.auth')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('meta/bootstrap', [MetaController::class, 'bootstrap'])
            ->middleware('api.role:admin');

        Route::get('profile', [ProfileController::class, 'show']);
        Route::put('profile', [ProfileController::class, 'update']);

        Route::middleware('api.scholar')->group(function () {
            Route::get('scholar/meta', [MetaController::class, 'scholar']);
            Route::get('scholar/project', [ScholarProjectController::class, 'show']);
            Route::post('scholar/project', [ScholarProjectController::class, 'save']);
            Route::get('scholar/reports', [ScholarReportController::class, 'index']);
            Route::get('scholar/reports/{report}', [ScholarReportController::class, 'show']);
            Route::post('scholar/reports', [ScholarReportController::class, 'store']);
            Route::post('scholar/reports/{report}', [ScholarReportController::class, 'update']);
            Route::get('scholar/grade-reports', [GradeReportController::class, 'scholarIndex']);
            Route::post('scholar/grade-reports', [GradeReportController::class, 'store']);
            Route::post('scholar/grade-reports/{gradeReport}', [GradeReportController::class, 'update']);
            Route::delete('scholar/grade-reports/{gradeReport}', [GradeReportController::class, 'destroy']);
        });

        Route::prefix('admin')->middleware('api.role:admin')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);

            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
            Route::post('users/{user}/impersonate', [UserController::class, 'impersonate']);
            Route::put('password', [UserController::class, 'updatePassword']);

            Route::get('communities', [CommunityController::class, 'index']);
            Route::post('communities', [CommunityController::class, 'store']);
            Route::put('communities/{community}', [CommunityController::class, 'update']);
            Route::delete('communities/{community}', [CommunityController::class, 'destroy']);

            Route::delete('scholarships/bulk', [ScholarshipController::class, 'bulkDestroy']);
            Route::get('scholarships', [ScholarshipController::class, 'index']);
            Route::post('scholarships', [ScholarshipController::class, 'store']);
            Route::get('scholarships/{scholarship}', [ScholarshipController::class, 'show']);
            Route::post('scholarships/{scholarship}', [ScholarshipController::class, 'update']);
            Route::delete('scholarships/{scholarship}', [ScholarshipController::class, 'destroy']);

            Route::get('projects', [ProjectController::class, 'index']);
            Route::post('projects', [ProjectController::class, 'store']);
            Route::get('projects/{project}', [ProjectController::class, 'show']);
            Route::post('projects/{project}', [ProjectController::class, 'update']);
            Route::delete('projects/{project}', [ProjectController::class, 'destroy']);
            Route::post('projects/{project}/accept', [ProjectController::class, 'accept']);
            Route::post('projects/{project}/scholars', [ProjectController::class, 'assignScholars']);
            Route::get('projects/{project}/reports', [AdminReportController::class, 'index']);
            Route::post('projects/{project}/non-required-months', [ProjectController::class, 'updateNonRequiredMonths']);

            Route::get('grade-reports', [GradeReportController::class, 'adminIndex']);
            Route::post('grade-reports', [GradeReportController::class, 'adminStore']);
            Route::post('grade-reports/{gradeReport}', [GradeReportController::class, 'adminUpdate']);
            Route::post('grade-reports/{gradeReport}/editable', [GradeReportController::class, 'toggleEditable']);

            Route::get('reports/{report}', [AdminReportController::class, 'show']);
            Route::post('reports/{report}/editable', [AdminReportController::class, 'toggleEditable']);
            Route::delete('reports/{report}', [AdminReportController::class, 'destroy']);

            Route::get('settings', fn () => response()->json([
                'data' => [
                    'app_name' => config('app.name'),
                    'version' => '1.0.0',
                    'maintenance' => app()->isDownForMaintenance(),
                    'server_time' => now()->toIso8601String(),
                ],
            ]));
        });
    });
});
