<?php

namespace App\Providers;

use App\Repositories\Contracts\Attendance\AttendanceBadgeRepositoryInterface;
use App\Repositories\Contracts\Attendance\AttendanceKioskRepositoryInterface;
use App\Repositories\Contracts\Attendance\AttendanceRepositoryInterface;
use App\Repositories\Contracts\Auth\AuthRepositoryInterface;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Repositories\Contracts\WorkSchedule\WorkScheduleRepositoryInterface;
use App\Repositories\Contracts\WorkSite\WorkSiteRepositoryInterface;
use App\Repositories\Eloquent\Attendance\AttendanceBadgeRepository;
use App\Repositories\Eloquent\Attendance\AttendanceKioskRepository;
use App\Repositories\Eloquent\Attendance\AttendanceRepository;
use App\Repositories\Eloquent\Auth\AuthRepository;
use App\Repositories\Eloquent\Notification\NotificationRepository;
use App\Repositories\Eloquent\User\UserRepository;
use App\Repositories\Eloquent\WorkSchedule\WorkScheduleRepository;
use App\Repositories\Eloquent\WorkSite\WorkSiteRepository;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AttendanceBadgeRepositoryInterface::class, AttendanceBadgeRepository::class);
        $this->app->bind(AttendanceKioskRepositoryInterface::class, AttendanceKioskRepository::class);
        $this->app->bind(AttendanceRepositoryInterface::class, AttendanceRepository::class);
        $this->app->bind(AuthRepositoryInterface::class, AuthRepository::class);
        $this->app->bind(NotificationRepositoryInterface::class, NotificationRepository::class);
        $this->app->bind(WorkScheduleRepositoryInterface::class, WorkScheduleRepository::class);
        $this->app->bind(WorkSiteRepositoryInterface::class, WorkSiteRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $identity = $request->user()?->uuid ?? $request->ip();

            return Limit::perMinute(180)->by('api:'.$identity);
        });

        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
                Limit::perMinute(8)->by('login-email:'.hash('sha256', $email)),
            ];
        });

        RateLimiter::for('password-reset-request', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(10)->by('password-reset-ip:'.$request->ip()),
                Limit::perMinute(3)->by('password-reset-email:'.hash('sha256', $email)),
            ];
        });

        RateLimiter::for('qr-attendance', function (Request $request) {
            $badgeToken = (string) $request->input('badge_token');

            return [
                Limit::perMinute(60)->by('qr-ip:'.$request->ip()),
                Limit::perMinute(10)->by('qr-badge:'.hash('sha256', $badgeToken)),
            ];
        });
    }
}
