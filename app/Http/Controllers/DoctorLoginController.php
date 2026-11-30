<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\Doctors\DoctorLoginRequest;
use App\Models\Doctor;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Gives an existing doctor a login (so they can open their own consultations and prescribe), in one step from the doctors list.
 * The doctor record, its history and every visit stay exactly as they are; only the doctor's login link is set.
 */
class DoctorLoginController extends Controller
{
    public function store(DoctorLoginRequest $request, Doctor $doctor): RedirectResponse
    {
        DB::transaction(function () use ($request, $doctor) {
            if ($request->input('mode') === 'link') {
                $user = User::query()->findOrFail($request->integer('user_id'));
            } else {
                $user = new User(['name' => $doctor->name, 'email' => $request->input('email'), 'password' => $request->input('password'), 'phone' => $doctor->phone, 'is_active' => true]);
                $user->email_verified_at = now();   // the admin vouches for the people they add
                $user->save();
                $user->assignRole(Role::Doctor->value);
                app(ActivityLogger::class)->write($user, 'role changed', null, ['role' => Role::Doctor->value]);
                $user->branches()->sync($request->input('branches', []));
            }
            $doctor->forceFill(['user_id' => $user->id])->save();
        });

        return redirect()->route('doctors.index')->with('success', __(':v1 can now sign in and use the consultation and prescription screens.', ['v1' => $doctor->name]));
    }
}
