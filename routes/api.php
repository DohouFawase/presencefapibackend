<?php

use App\Http\Controllers\V1\AttendanceController;
use App\Http\Controllers\V1\NotificationController;
use App\Http\Controllers\V1\WorkScheduleController;
use App\Http\Controllers\V1\WorkSiteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

