<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'last_name', 'job_title', 'hired_at', 'email', 'phone', 'address', 'birth_date', 'photo_path', 'password', 'role', 'department_id', 'skills', 'notification_preferences'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements JWTSubject
{
    public const DEFAULT_NOTIFICATION_PREFERENCES = [
        'missingAttendance' => true,
        'lateArrivals' => true,
        'leaveRequests' => true,
        'birthdayGreetings' => true,
        'salaryUpdates' => true,
        'hrRequests' => true,
    ];
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'birth_date' => 'date',
            'hired_at' => 'date',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'skills' => 'array',
            'notification_preferences' => 'array',
        ];
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function workSchedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class, 'user_id', 'uuid');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'uuid');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'user_id', 'uuid');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'user_id', 'uuid');
    }

    public function dailyTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class, 'user_id', 'uuid');
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(AssignedTask::class, 'employee_id', 'uuid');
    }

    public function employeeMessages(): HasMany
    {
        return $this->hasMany(EmployeeMessage::class, 'employee_id', 'uuid');
    }

    public function compensations(): HasMany
    {
        return $this->hasMany(EmployeeCompensation::class, 'employee_id', 'uuid');
    }

    public function payrollPayments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class, 'employee_id', 'uuid');
    }

    public function employeeHrRequests(): HasMany
    {
        return $this->hasMany(EmployeeHrRequest::class, 'employee_id', 'uuid');
    }

    public function lifecycleTasks(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleTask::class, 'employee_id', 'uuid');
    }

    public function hrAuditEntries(): HasMany
    {
        return $this->hasMany(HrAuditLog::class, 'employee_id', 'uuid');
    }

    public function hrRequests(): HasMany
    {
        return $this->hasMany(EmployeeHrRequest::class, 'employee_id', 'uuid');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isHr(): bool
    {
        return $this->role === 'hr';
    }
}
