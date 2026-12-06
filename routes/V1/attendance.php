<?php

use App\Http\Controllers\V1\AttendanceController;
use App\Http\Controllers\V1\AttendanceQrController;
use App\Http\Controllers\V1\DailyTaskController;
use App\Http\Controllers\V1\EmployeeWorkspaceController;
use App\Http\Controllers\V1\EmployeeHrRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('attendance/qr')->middleware('throttle:qr-attendance')->group(function () {
        Route::post('/check-in', [AttendanceQrController::class, 'checkIn']);
        Route::post('/check-out', [AttendanceQrController::class, 'checkOut']);
    });

    Route::middleware(['auth:api', 'active'])->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])
            ->middleware('throttle:10,1');
        Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])
            ->middleware('throttle:10,1');
        Route::get('/daily-tasks', [DailyTaskController::class, 'index']);
        Route::get('/daily-tasks/range', [DailyTaskController::class, 'range']);
        Route::post('/daily-tasks', [DailyTaskController::class, 'store']);
        Route::patch('/daily-tasks/{dailyTask}', [DailyTaskController::class, 'update']);
        Route::delete('/daily-tasks/{dailyTask}', [DailyTaskController::class, 'destroy']);
        Route::get('/employee/assigned-tasks', [EmployeeWorkspaceController::class, 'myTasks']);
        Route::get('/employee/hr-requests', [EmployeeHrRequestController::class, 'mine']);
        Route::post('/employee/hr-requests', [EmployeeHrRequestController::class, 'store']);
        Route::get('/employee/payroll/payments', [\App\Http\Controllers\V1\PayrollPaymentController::class, 'mine']);
        Route::get('/employee/skills', [EmployeeWorkspaceController::class, 'mySkills']);
        Route::put('/employee/skills', [EmployeeWorkspaceController::class, 'updateMySkills']);
        Route::patch('/employee/assigned-tasks/{assignedTask}', [EmployeeWorkspaceController::class, 'updateTask']);
        Route::get('/employee/messages', [EmployeeWorkspaceController::class, 'myMessages']);
        Route::patch('/employee/messages/{employeeMessage}/read', [EmployeeWorkspaceController::class, 'readMessage']);
    });
});
