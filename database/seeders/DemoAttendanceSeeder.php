<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoAttendanceSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo attendance data cannot be seeded in production.');
        }

        $settings = config('attendance.seeding');
        $adminEmail = $settings['admin_email'];
        $employeeEmails = [
            $settings['employee_email'],
            'employee.demo.2@example.test',
            'employee.demo.3@example.test',
            'employee.demo.4@example.test',
            'employee.demo.5@example.test',
        ];

        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Set a valid ADMIN_SEED_EMAIL before running the demo seeder.');
        }

        $normalizedEmails = array_map('strtolower', $employeeEmails);
        $validEmployeeEmails = array_filter(
            $employeeEmails,
            fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
        );

        if (count(array_unique($normalizedEmails)) !== count($employeeEmails)
            || in_array(strtolower($adminEmail), $normalizedEmails, true)
            || count($validEmployeeEmails) !== count($employeeEmails)) {
            throw new RuntimeException('Configure distinct, valid email addresses for the demo administrator and employees.');
        }

        $latitude = $settings['site_latitude'];
        $longitude = $settings['site_longitude'];

        if (! is_numeric($latitude) || $latitude < -90 || $latitude > 90
            || ! is_numeric($longitude) || $longitude < -180 || $longitude > 180) {
            throw new RuntimeException('The demo site coordinates must be valid latitude and longitude values.');
        }

        DB::transaction(function () use ($settings, $adminEmail, $employeeEmails, $latitude, $longitude): void {
            $admin = User::query()->firstOrNew(['email' => $adminEmail]);
            $this->prepareUser($admin, 'admin', $settings['admin_password'], [
                'name' => 'Demo Administrator',
                'last_name' => 'Gestion',
            ]);

            $workSite = WorkSite::query()->updateOrCreate(
                ['name' => $settings['site_name']],
                [
                    'address' => 'Dédokpo, Cotonou, Bénin',
                    'latitude' => (float) $latitude,
                    'longitude' => (float) $longitude,
                    'radius_meters' => 200,
                    'timezone' => 'Africa/Porto-Novo',
                    'is_active' => true,
                ],
            );

            foreach ($employeeEmails as $index => $employeeEmail) {
                $number = $index + 1;
                $employee = User::query()->firstOrNew(['email' => $employeeEmail]);
                $this->prepareUser($employee, 'employee', $settings['employee_password'], [
                    'name' => "Demo Employee {$number}",
                    'last_name' => 'Presence',
                ]);

                foreach (range(1, 5) as $weekday) {
                    WorkSchedule::query()->updateOrCreate(
                        [
                            'user_id' => $employee->uuid,
                            'work_site_id' => $workSite->uuid,
                            'weekday' => $weekday,
                        ],
                        [
                            'start_time' => '08:30:00',
                            'end_time' => '18:00:00',
                            'grace_period_minutes' => 15,
                            'is_active' => true,
                        ],
                    );
                }
            }
        });
    }

    private function prepareUser(User $user, string $role, ?string $password, array $profile): void
    {
        if ($user->exists && $user->role !== $role) {
            throw new RuntimeException("The configured seed email is already assigned to a non-{$role} account.");
        }

        if (! $user->exists) {
            if (! is_string($password) || strlen($password) < 8) {
                $variable = $role === 'admin' ? 'ADMIN_SEED_PASSWORD' : 'DEMO_EMPLOYEE_PASSWORD';
                throw new RuntimeException("Set {$variable} to a password of at least 8 characters.");
            }

            $user->fill([
                ...$profile,
                'email' => $user->email,
                'password' => $password,
                'role' => $role,
            ])->save();
        }
    }
}
