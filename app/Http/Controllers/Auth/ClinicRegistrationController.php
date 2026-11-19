<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** A clinic signs itself up: it gets its own organization, a first branch and an admin login. */
class ClinicRegistrationController extends Controller
{
    public function create(): View
    {
        abort_unless(config('clinic.allow_signup'), 404);

        return view('auth.register-clinic');
    }

    public function store(Request $request, OrganizationService $organizations): RedirectResponse
    {
        abort_unless(config('clinic.allow_signup'), 404);

        $data = $request->validate([
            'clinic_name' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'lowercase', 'unique:users,email'],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'email.unique' => 'This e-mail already has an account. Sign in instead.',
            'phone.regex' => 'Enter a valid 10-digit mobile number.',
            'clinic_name.required' => 'Please enter your clinic or hospital name.',
        ]);

        $created = $organizations->create(
            ['clinic_name' => $data['clinic_name'], 'admin_name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password']],
            config('clinic.default_branch_limit'), config('clinic.trial_days') ?: null, null, ! config('clinic.require_email_verification'),
        );
        $admin = $created['admin'];

        if (config('clinic.require_email_verification')) {
            try {
                $admin->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);   // they can ask for the link again from the next page
            }
        }

        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route(config('clinic.require_email_verification') ? 'verification.notice' : 'dashboard')->with('success', "Welcome, {$admin->name}! Your clinic is ready. Start by adding your doctors and services under Setup.");
    }
}
