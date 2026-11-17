<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Services\WebsiteAnalytics;
use App\Support\CurrentBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/** Website → Visitors: who looked at the public website, when, from where. */
class VisitorController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $org = (int) app(CurrentBranch::class)->filterOrganizationId();
        $range = in_array($request->input('range'), ['today', '7', '30', '90', 'custom'], true) ? $request->input('range') : '7';
        $stats = WebsiteAnalytics::forRange($org, $range, $request->input('from'), $request->input('to'));

        if ($request->ajax()) {
            $query = $stats->visits($request->boolean('bots'), $request->boolean('staff'))->select('website_visits.*')->orderByDesc('visited_at')
                ->when($request->filled('source'), fn ($q) => $q->where('source', $request->input('source')))
                ->when($request->filled('device'), fn ($q) => $q->where('device', $request->input('device')));

            return DataTables::eloquent($query)
                ->editColumn('visited_at', fn ($v) => '<span class="text-nowrap">'.format_datetime($v->visited_at).'</span>')
                ->editColumn('path', fn ($v) => '<a href="'.e(url($v->path)).'" target="_blank" rel="noopener">'.e($v->path).'</a>')
                ->addColumn('from', fn ($v) => '<span class="badge bg-light text-dark border">'.e(ucfirst($v->source)).'</span>'.($v->referrer_host ? '<div class="small text-muted">'.e($v->referrer_host).'</div>' : '').($v->utm_campaign ? '<div class="small text-muted">campaign: '.e($v->utm_campaign).'</div>' : ''))
                ->addColumn('using', fn ($v) => $v->is_bot ? '<span class="badge bg-secondary">'.e($v->bot_name).'</span>' : ($v->is_staff ? '<span class="badge bg-info text-dark mb-1">Staff</span><div></div>' : '').e(ucfirst($v->device)).'<div class="small text-muted">'.e(trim($v->browser.' · '.$v->os, ' ·')).'</div>')
                ->addColumn('visitor', fn ($v) => '<span class="font-monospace small">'.e($v->ip_masked ?? '—').'</span><div class="small text-muted">'.e(substr((string) $v->visitor_hash, 0, 6)).'</div>')
                ->filterColumn('path', fn ($q, $kw) => $q->where('path', 'like', "%{$kw}%"))
                ->filterColumn('from', fn ($q, $kw) => $q->where(fn ($w) => $w->where('source', 'like', "%{$kw}%")->orWhere('referrer_host', 'like', "%{$kw}%")->orWhere('utm_campaign', 'like', "%{$kw}%")))
                ->orderColumn('from', fn ($q, $dir) => $q->orderBy('source', $dir))
                ->orderColumn('using', fn ($q, $dir) => $q->orderBy('device', $dir))
                ->orderColumn('visitor', fn ($q, $dir) => $q->orderBy('ip_masked', $dir))
                ->rawColumns(['visited_at', 'path', 'from', 'using', 'visitor'])
                ->toJson();
        }

        return view('website-admin.visitors', [
            'range' => $range, 'from' => $stats->from()->toDateString(), 'to' => $stats->to()->toDateString(), 'summary' => $stats->summary(), 'daily' => $stats->daily(),
            'pages' => $stats->topPages(), 'sources' => $stats->sources(), 'devices' => $stats->devices(), 'crawlers' => $stats->crawlers(),
        ]);
    }
}
