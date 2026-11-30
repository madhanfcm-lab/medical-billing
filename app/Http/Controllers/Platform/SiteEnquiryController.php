<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformActivity;
use App\Models\SiteEnquiry;
use App\Services\SiteEnquiryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The platform owner's inbox for everything sent through the company website (contact, demo, pricing and product enquiries). */
class SiteEnquiryController extends Controller
{
    public function __construct(private readonly SiteEnquiryService $enquiries) {}

    public function index(Request $request): View
    {
        $this->authorizePlatform($request);

        $query = $this->filtered($request);

        return view('platform.website.enquiries', [
            'rows' => $query->latest('id')->paginate(20)->withQueryString(),
            'counts' => SiteEnquiry::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'filters' => $request->only(['q', 'status', 'type', 'followup']),
        ]);
    }

    /** The filtered list as a CSV file. Cells that could be read as a spreadsheet formula are neutralised. */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizePlatform($request);
        $query = $this->filtered($request)->latest('id');
        PlatformActivity::record('website.enquiries.exported', 'Exported website enquiries to CSV');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Received', 'Type', 'Status', 'Contact person', 'Email', 'Phone', 'Clinic', 'Clinic type', 'Doctors', 'Branches', 'Plan', 'Subject', 'Message', 'Follow-up on', 'Source']);
            $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
            foreach ($query->cursor() as $e) {
                fputcsv($out, array_map($safe, [$e->id, $e->created_at?->format('Y-m-d H:i'), $e->typeLabel(), $e->statusLabel(), $e->name, $e->email, $e->phone, $e->organization, $e->clinic_type, $e->doctors, $e->branches, $e->plan, $e->subject, $e->message, $e->follow_up_on?->format('Y-m-d'), $e->source]));
            }
            fclose($out);
        }, 'website-enquiries-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, SiteEnquiry $enquiry): View
    {
        $this->authorizePlatform($request);

        return view('platform.website.enquiry', ['enquiry' => $enquiry->load('events.user')]);
    }

    public function status(Request $request, SiteEnquiry $enquiry): RedirectResponse
    {
        $this->authorizePlatform($request);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(SiteEnquiry::STATUSES))]]);
        $this->enquiries->changeStatus($enquiry, $data['status'], $request->user()->id);

        return back()->with('success', __('Status updated.'));
    }

    public function note(Request $request, SiteEnquiry $enquiry): RedirectResponse
    {
        $this->authorizePlatform($request);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->enquiries->addNote($enquiry, $data['note'], $request->user()->id);

        return back()->with('success', __('Note added.'));
    }

    public function followUp(Request $request, SiteEnquiry $enquiry): RedirectResponse
    {
        $this->authorizePlatform($request);
        $data = $request->validate(['follow_up_on' => ['nullable', 'date']]);
        $this->enquiries->setFollowUp($enquiry, $data['follow_up_on'] ?? null, $request->user()->id);

        return back()->with('success', __('Follow-up saved.'));
    }

    private function filtered(Request $request)
    {
        $query = SiteEnquiry::query();
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($request->query('followup') === 'due') {
            $query->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today())->whereNotIn('status', ['converted', 'closed']);
        }
        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhere('organization', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('message', 'like', $like)->orWhere('product', 'like', $like));
        }

        return $query;
    }

    private function authorizePlatform(Request $request): void
    {
        abort_unless($request->user()->can('platform'), 403);
    }
}
