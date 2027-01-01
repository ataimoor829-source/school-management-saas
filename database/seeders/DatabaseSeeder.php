<?php

namespace Database\Seeders;

use Database\Seeders\Demo\DemoFeeHistorySeeder;
use Database\Seeders\Demo\DemoOperationsSeeder;
use Database\Seeders\Demo\DemoSchoolSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Platform defaults + one fully populated demo school (/s/al-noor).
     * Logins (password "password"): admin@schoolops.test, owner@alnoor.test,
     * principal@alnoor.test, clerk@alnoor.test, saima@alnoor.test (teacher).
     */
    public function run(): void
    {
        $this->call([
            PlatformSeeder::class,
            DemoSchoolSeeder::class,
            DemoFeeHistorySeeder::class,
            DemoOperationsSeeder::class,
        ]);
    }
}
