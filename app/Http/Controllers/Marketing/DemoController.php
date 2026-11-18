<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\DemoRequestRequest;
use App\Services\DemoRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class DemoController extends Controller
{
    public function create(): View
    {
        return view('marketing.book-demo', ['specialties' => (array) config('specialties.registry')]);
    }

    public function store(DemoRequestRequest $request, DemoRequestService $demos): RedirectResponse
    {
        // A robot filled the hidden field: answer as if it worked, store nothing.
        if ($request->isRobot()) {
            return redirect()->route('marketing.demo')->with('demo_sent', true);
        }

        try {
            $demos->submit($request->validated());
        } catch (Throwable $e) {
            Log::error('Demo request could not be saved', ['error' => $e->getMessage()]);

            return back()->withInput()->with('demo_failed', true);
        }

        return redirect()->route('marketing.demo')->with('demo_sent', true);
    }
}
