<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Patient;
use App\Models\PatientAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Staff giving a patient access to the patient portal (where they see their own visits, treatment, bills and payments).
 * The password is generated here and shown once; the patient must choose their own at first sign-in. The clinic can reset or
 * switch the access off at any time.
 */
class PatientPortalController extends Controller
{
    public function store(Patient $patient): RedirectResponse
    {
        if ($patient->portalAccount) {
            return back()->with('error', __('This patient already has portal access.'));
        }

        $password = $this->password();
        PatientAccount::create(['patient_id' => $patient->id, 'organization_id' => $patient->organization_id, 'password' => $password, 'created_by' => Auth::id()]);
        $this->log($patient, 'portal access granted');

        return back()->with('portal_credentials', ['uhid' => $patient->uhid, 'password' => $password, 'name' => $patient->name, 'phone' => $patient->phone]);
    }

    public function reset(Patient $patient): RedirectResponse
    {
        $account = $patient->portalAccount ?? abort(404);
        $password = $this->password();
        $account->forceFill(['password' => $password, 'must_change_password' => true, 'is_active' => true])->save();
        $this->log($patient, 'portal password reset');

        return back()->with('portal_credentials', ['uhid' => $patient->uhid, 'password' => $password, 'name' => $patient->name, 'phone' => $patient->phone]);
    }

    public function toggle(Patient $patient): RedirectResponse
    {
        $account = $patient->portalAccount ?? abort(404);
        $account->forceFill(['is_active' => ! $account->is_active])->save();
        $this->log($patient, $account->is_active ? 'portal access switched on' : 'portal access switched off');

        return back()->with('success', $account->is_active ? 'Portal access switched on.' : 'Portal access switched off. The patient can no longer sign in.');
    }

    /** Staff look at the portal exactly as the patient sees it (to help them), without knowing or changing their password. */
    public function viewAs(Patient $patient): RedirectResponse
    {
        $account = $patient->portalAccount;
        if (! $account) {
            return back()->with('error', __('Give this patient portal access first, then you can view it as them.'));
        }

        Auth::guard('patient')->login($account);
        session(['portal_viewer' => Auth::id()]);
        $this->log($patient, 'portal viewed as patient');

        return redirect()->route('portal.home');
    }

    /** Easy to read out over the phone: no look-alike characters. */
    private function password(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

        return collect(range(1, 4))->map(fn () => $chars[random_int(0, strlen($chars) - 1)])->implode('').'-'.collect(range(1, 4))->map(fn () => $chars[random_int(0, strlen($chars) - 1)])->implode('').random_int(2, 9);
    }

    private function log(Patient $patient, string $event): void
    {
        ActivityLog::create([
            'user_id' => Auth::id(), 'event' => $event, 'subject_type' => $patient->getMorphClass(), 'subject_id' => $patient->id, 'subject_label' => mb_substr($patient->uhid.' '.$patient->name, 0, 150),
            'description' => "Patient {$patient->uhid} {$event}", 'ip_address' => request()->ip(), 'created_at' => now(),
        ]);
    }
}
