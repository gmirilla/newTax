<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Production gets the plans only. The rest is demo data with known passwords.
        if (app()->environment('production')) {
            $this->call([PlanSeeder::class]);

            return;
        }

        $this->call([
            PlanSeeder::class,
            TenantSeeder::class,
            UserSeeder::class,
            AccountSeeder::class,
            CustomerVendorSeeder::class,
            SampleDataSeeder::class,
        ]);
    }
}
