<?php

use App\Http\Controllers\V1\AdminUserController;
use App\Http\Controllers\V1\AttendanceBadgeController;
use App\Http\Controllers\V1\AttendanceController;
use App\Http\Controllers\V1\AttendanceKioskController;
use App\Http\Controllers\V1\AttendanceReportController;
use App\Http\Controllers\V1\DepartmentController;
use App\Http\Controllers\V1\EmployeeWorkspaceController;
use App\Http\Controllers\V1\LeaveRequestController;
use App\Http\Controllers\V1\PayrollController;
use App\Http\Controllers\V1\UserPhotoController;
use App\Http\Controllers\V1\WorkScheduleController;
use App\Http\Controllers\V1\WorkScheduleTemplateController;
use App\Http\Controllers\V1\WorkSiteController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:api', 'active'])->group(function () {
    Route::get('/work-schedules/mine', [WorkScheduleController::class, 'mine']);
    Route::get('/users/{user}/photo', [UserPhotoController::class, 'show']);
    Route::get('/leave-requests', [LeaveRequestController::class, 'mine']);
    Route::post('/leave-requests', [LeaveRequestController::class, 'store']);

    Route::middleware('admin')->group(function () {
        Route::apiResource('/admin/departments', DepartmentController::class);
        Route::get('/admin/work-schedule-plans', [WorkScheduleController::class, 'plans']);
        Route::put('/admin/users/{user}/work-schedule-plan', [WorkScheduleController::class, 'updatePlan']);
        Route::post('/admin/schedule-templates/{scheduleTemplate}/apply', [WorkScheduleTemplateController::class, 'apply']);
        Route::apiResource('/admin/schedule-templates', WorkScheduleTemplateController::class);
        Route::get('/admin/assigned-tasks', [EmployeeWorkspaceController::class, 'adminTasks']);
        Route::post('/admin/assigned-tasks', [EmployeeWorkspaceController::class, 'assignTask']);
        Route::post('/admin/employee-messages', [EmployeeWorkspaceController::class, 'sendMessage']);
        Route::get('/admin/users', [AdminUserController::class, 'index']);
        Route::get('/admin/users/{user}', [AdminUserController::class, 'show']);
        Route::post('/admin/users', [AdminUserController::class, 'store']);
        Route::patch('/admin/users/{user}', [AdminUserController::class, 'update']);
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy']);
        Route::patch('/admin/users/{user}/activate', [AdminUserController::class, 'activate']);
        Route::get('/admin/attendances', [AttendanceController::class, 'adminIndex']);
        Route::get('/admin/leave-requests', [LeaveRequestController::class, 'adminIndex']);
        Route::patch('/admin/leave-requests/{leaveRequest}', [LeaveRequestController::class, 'review']);
        Route::get('/admin/reports/attendance', AttendanceReportController::class);
        Route::get('/admin/reports/attendance/export', [AttendanceReportController::class, 'export']);
        Route::get('/admin/payroll/estimate', [PayrollController::class, 'estimate']);
        Route::get('/admin/payroll/estimate/export', [PayrollController::class, 'exportEstimate']);
        Route::get('/admin/users/{user}/compensation', [PayrollController::class, 'compensationHistory']);
        Route::post('/admin/users/{user}/compensation', [PayrollController::class, 'setCompensation']);
        Route::get('/admin/reports/filters', [AttendanceReportController::class, 'filters']);
        Route::post('/admin/users/{user}/attendance-badge', [AttendanceBadgeController::class, 'issue']);
        Route::delete('/admin/users/{user}/attendance-badge', [AttendanceBadgeController::class, 'revoke']);
        Route::post('/admin/work-sites/{workSite}/attendance-kiosk', [AttendanceKioskController::class, 'issue']);
        Route::delete('/admin/work-sites/{workSite}/attendance-kiosk', [AttendanceKioskController::class, 'revoke']);
        Route::apiResource('/admin/work-sites', WorkSiteController::class);
        Route::apiResource('/admin/work-schedules', WorkScheduleController::class);
    });
});
