<?php

namespace App\Http\Controllers\Expenses;

use App\Analytics\AnalyticsPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ProfitLossRequest;
use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Reports\ReportFilters;
use App\Services\ExpenseMetrics;
use App\Services\ProfitLossService;
use App\Support\CurrentBranch;
use Illuminate\View\View;

class ProfitLossController extends Controller
{
    public function index(ProfitLossRequest $request, ProfitLossService $pnl, ExpenseMetrics $metrics): View
    {
        $period = $request->period();
        $f = new ReportFilters($period->from, $period->to);
        $current = app(CurrentBranch::class);
        $categories = $metrics->byCategory($f);
        $names = ExpenseCategory::query()->whereIn('id', array_keys($categories))->pluck('name', 'id');
        $branches = $metrics->byBranch($f);
        $branchNames = Branch::query()->whereIn('id', array_keys($branches))->pluck('name', 'id');
        arsort($categories);

        return view('expenses.pnl', [
            'period' => $period,
            'presets' => AnalyticsPeriod::PRESETS,
            'group' => $request->group(),
            'statement' => $pnl->statement($f),
            'trend' => $pnl->trend($f, $request->group()),
            'categories' => collect($categories)->sortByDesc('paise')->map(fn ($r, $id) => $r + ['name' => $names[$id] ?? 'Category #'.$id])->values(),
            'branchRows' => collect($branches)->sortByDesc('paise')->map(fn ($r, $id) => $r + ['name' => $branchNames[$id] ?? 'Branch #'.$id])->values(),
            'branchChoice' => $current->isAll() ? 'all' : (string) $current->filterId(),
            'query' => $request->query(),
        ]);
    }
}
