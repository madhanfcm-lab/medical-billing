<?php

namespace App\Http\Controllers\Analytics;

use App\Analytics\AnalyticsPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Models\Doctor;
use App\Services\FinancialAnalyticsService;
use App\Support\CurrentBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class FinancialDashboardController extends Controller
{
    public function index(AnalyticsFilterRequest $request, FinancialAnalyticsService $analytics): View
    {
        $current = app(CurrentBranch::class);

        return view('analytics.financial', [
            'data' => $analytics->dashboard($request->period(), $request->doctorId()),
            'presets' => AnalyticsPeriod::PRESETS,
            'doctors' => Doctor::withTrashed()->orderBy('name')->get(['id', 'name']),
            'branchChoice' => $current->isAll() ? 'all' : (string) $current->filterId(),
            'query' => $request->query(),
        ]);
    }

    /** The same figures as JSON (for the page's own refresh and for integrations inside the clinic). */
    public function data(AnalyticsFilterRequest $request, FinancialAnalyticsService $analytics): JsonResponse
    {
        return response()->json($analytics->dashboard($request->period(), $request->doctorId()));
    }
}
