<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Services\WebsiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** The patient portal's own sign-in: UHID (printed on their bills) and the password the clinic gave them. */
class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('patient')->check()) {
            return redirect()->route('portal.home');
        }

        return view('portal.login', ['site' => new WebsiteContent]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['uhid' => ['required', 'string', 'max:40'], 'password' => ['required', 'string', 'max:100']]);
        $uhid = mb_strtolower(trim($data['uhid']));
        $key = 'portal-login|'.$uhid.'|'.$request->ip();

        $ipKey = 'portal-login-ip|'.$request->ip();   // across every UHID: UHIDs are easy to guess

        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            return $this->backOr($request, 'portal.login')->withInput($request->only('uhid'))->withErrors(['uhid' => 'Too many attempts. Please wait a few minutes and try again.']);
        }

        $patient = Patient::query()->withoutGlobalScope('organization')->withoutGlobalScope('branch')
            ->where('organization_id', (new WebsiteContent)->organizationId())->whereRaw('lower(uhid) = ?', [$uhid])->first();
        $account = $patient?->portalAccount;

        // The same work whether or not the UHID exists, so the answer does not reveal which UHIDs are real.
        $ok = Hash::check($data['password'], $account?->password ?? self::dummyHash());

        if (! $account || ! $ok || ! $account->is_active) {
            RateLimiter::hit($key, 600);
            RateLimiter::hit($ipKey, 60);

            return $this->backOr($request, 'portal.login')->withInput($request->only('uhid'))->withErrors(['uhid' => 'The UHID or password is not right. If you have not been given a password, please ask the clinic.']);
        }

        RateLimiter::clear($key);
        Auth::guard('patient')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('portal.home'));
    }

    /** A real hash of a random string, so checking a password for an unknown UHID costs the same as for a real one. */
    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(8)));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget('portal_viewer');
        Auth::guard('patient')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login')->with('info', __('You have been signed out.'));
    }

    /** Staff finishing "view as patient": back to the patient's page in the staff system. */
    public function exitView(Request $request): RedirectResponse
    {
        $patientId = Auth::guard('patient')->user()?->patient_id;
        Auth::guard('patient')->logout();
        $request->session()->forget('portal_viewer');

        return $patientId && Auth::guard('web')->check() ? redirect()->route('patients.show', $patientId) : redirect()->route('portal.login');
    }

    public function password(): View
    {
        return view('portal.password', ['account' => Auth::guard('patient')->user()]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        abort_if($request->session()->has('portal_viewer'), 403, 'The password cannot be changed while viewing as the patient.');

        /** @var PatientAccount $account */
        $account = Auth::guard('patient')->user();
        $request->validate([
            'current_password' => ['required', 'current_password:patient'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ], ['current_password.current_password' => 'That is not your current password.', 'password.different' => 'Choose a password different from the current one.']);

        $account->forceFill(['password' => $request->input('password'), 'must_change_password' => false])->save();

        return redirect()->route('portal.home')->with('success', __('Your password has been changed.'));
    }
}
