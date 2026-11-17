<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakePlatformOwner extends Command
{
    protected $signature = 'clinic:make-owner {email : the e-mail you will sign in with} {--name=Platform Owner} {--password= : leave out to be asked (or to generate one)}';

    protected $description = 'Create (or reset) the platform owner login that manages all customers at /platform';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid e-mail address.');

            return self::FAILURE;
        }

        $existing = User::withoutGlobalScopes()->where('email', $email)->first();
        if ($existing && ! $existing->is_super_admin) {
            $this->error("{$email} already belongs to a clinic login. Use a different e-mail for the platform owner.");

            return self::FAILURE;
        }

        $password = $this->option('password') ?: $this->secret('Password (press Enter to generate one)') ?: null;
        $generated = $password === null;
        $password ??= Str::password(14, symbols: false);
        if (strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }

        $owner = $existing ?? new User(['email' => $email]);
        $owner->forceFill(['name' => $this->option('name'), 'password' => $password, 'is_active' => true, 'is_super_admin' => true, 'organization_id' => null])->save();

        $this->info(($existing ? 'Platform owner updated: ' : 'Platform owner created: ').$email);
        if ($generated) {
            $this->warn("Password: {$password}   (shown once. Sign in and keep it safe.)");
        }
        $this->line('Sign in, and you land on Customers (/platform/organizations).');

        return self::SUCCESS;
    }
}
