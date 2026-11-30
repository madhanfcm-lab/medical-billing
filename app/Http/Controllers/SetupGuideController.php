<?php

namespace App\Http\Controllers;

use App\Services\SetupGuideService;
use Illuminate\Http\RedirectResponse;

/** "Not needed" on an optional set-up step, so a clinic that never uses it is not reminded again. Admin only. */
class SetupGuideController extends Controller
{
    public function skip(string $key, SetupGuideService $guide): RedirectResponse
    {
        abort_unless(in_array($key, $guide->skippableKeys(), true), 404);
        $guide->skip($key);

        return redirect()->route('dashboard')->with('success', __('Okay, we will not ask about that again.'));
    }
}
