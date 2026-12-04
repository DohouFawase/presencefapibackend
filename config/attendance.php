<?php

return [
    'seeding' => [
        'admin_email' => env('ADMIN_SEED_EMAIL'),
        'admin_password' => env('ADMIN_SEED_PASSWORD'),
        'employee_email' => env('DEMO_EMPLOYEE_EMAIL', 'employee.demo@example.test'),
        'employee_password' => env('DEMO_EMPLOYEE_PASSWORD'),
        'site_name' => env('DEMO_WORK_SITE_NAME', 'Dedokpo Cotonou'),
        'site_latitude' => env('DEMO_WORK_SITE_LATITUDE', 6.368758),
        'site_longitude' => env('DEMO_WORK_SITE_LONGITUDE', 2.439743),
    ],
];
