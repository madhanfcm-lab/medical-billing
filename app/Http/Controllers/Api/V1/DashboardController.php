<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\DashboardSummaryRequest;
use App\Services\FinancialAnalyticsService;
use Illuminate\Http\JsonResponse;

class DashboardController extends ApiController
{
    /**
     * The Phase 3 headline numbers (admin only: reports.view). Figures come from FinancialAnalyticsService, the same owner
     * the web dashboard uses, for the branch you work in. Money values are rupee strings ("1250.00"). Charts are not part of the API.
     */
    public function summary(DashboardSummaryRequest $request, FinancialAnalyticsService $analytics): JsonResponse
    {
        $d = $analytics->dashboard($request->period(), $request->doctorId());
        $card = fn (array $c) => ['key' => $c['key'], 'label' => $c['label'], 'type' => $c['type'], 'value' => $c['value'], 'hint' => $c['hint']];

        return response()->json(['data' => [
            'period' => $d['period'],
            'doctor_id' => $d['doctor_id'],
            'collections' => array_map($card, $d['snapshot']),
            'cards' => array_map($card, $d['cards']),
            'payment_methods' => $d['methods'],
        ]]);
    }
}
