<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * A fresh install gets only what the system itself needs: roles and permissions, and a clinic admin if (and only if)
     * ADMIN_EMAIL is set. There is NO demo clinic, no sample team and no default login.
     *
     * Demo data stays available for demos and tests, on purpose and never by default:
     *   php artisan db:seed --class=DemoDataSeeder --force
     * (HaryaTeamSeeder likewise: `--class=HaryaTeamSeeder`.)
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
