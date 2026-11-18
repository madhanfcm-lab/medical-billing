<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first clinic admin, but ONLY when ADMIN_EMAIL is set (config/clinic.php). A fresh install has no default login:
 * nobody can sign in with a well-known address or password. The password is ADMIN_PASSWORD, or, when that is blank, a random one
 * that is printed once (in every environment) and never stored anywhere else.
 * The platform owner is separate: SUPER_ADMIN_EMAIL here, or `php artisan clinic:make-owner`.
 */
class AdminUserSeeder extends Seeder
{
    /** The password of the demo logins. Only DemoDataSeeder uses it (an explicit demo), never a normal install. */
    public const DEMO_PASSWORD = 'Admin@12345';

    public function run(): void
    {
        $this->superAdmin();

        $email = config('clinic.admin.email');
        if (blank($email)) {
            $this->command?->info('No clinic admin created: set ADMIN_EMAIL (and optionally ADMIN_PASSWORD) in .env to create one, or create the first clinic from the platform owner screen.');

            return;
        }

        $this->createAdmin((string) $email, config('clinic.admin.password') ?: null);
    }

    /**
     * Creates (or re-roles) the clinic admin with this e-mail. Never touches an existing user's password.
     * With no password a random one is generated and printed once.
     */
    public function createAdmin(string $email, ?string $password): void
    {
        $existing = User::withTrashed()->where('email', $email)->first();

        if ($existing) {
            $existing->syncRoles([Role::Admin->value]);   // never touches an existing password

            return;
        }

        $generated = blank($password);
        $password = $generated ? Str::password(16, symbols: false) : $password;

        $admin = User::create([
            'name' => config('clinic.admin.name'),
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);
        $admin->syncRoles([Role::Admin->value]);

        if ($generated) {
            $this->command?->warn("Admin created: {$email} / {$password}  (shown once. Log in and change it.)");
        }
    }

    /** The platform owner: only when SUPER_ADMIN_EMAIL is set. Never a known password in production. */
    private function superAdmin(): void
    {
        $email = config('clinic.super_admin.email');
        if (! $email || User::withoutGlobalScopes()->where('email', $email)->exists()) {
            return;
        }

        $password = config('clinic.super_admin.password') ?: (app()->isProduction() ? Str::password(16, symbols: false) : self::DEMO_PASSWORD);

        $owner = new User(['name' => config('clinic.super_admin.name'), 'email' => $email, 'password' => $password, 'is_active' => true]);
        $owner->is_super_admin = true;
        $owner->save();

        if (app()->isProduction() && ! config('clinic.super_admin.password')) {
            $this->command?->warn("Platform owner created: {$email} / {$password}  (shown once. Log in and change it.)");
        }
    }
}
