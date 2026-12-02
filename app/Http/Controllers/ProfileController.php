<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /** Save the signed-in user's visual style (a display preference only). Light and Dark stay a separate, device-level switch. */
    public function appearance(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['style' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(ui_styles()))]]);
        // A direct update on purpose: this is not a change to the person's record, so it should not appear in the audit log.
        DB::table('users')->where('id', $request->user()->id)->update(['ui_style' => $data['style']]);

        return response()->json(['ok' => true, 'style' => $data['style']]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;   // the new address is unconfirmed (enforced only where e-mail confirmation is switched on)
        }
        $user->save();

        if ($user->wasChanged('email') && config('clinic.require_email_verification') && ! $user->is_super_admin) {
            $user->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('success', __('Profile updated.'));
    }
}
