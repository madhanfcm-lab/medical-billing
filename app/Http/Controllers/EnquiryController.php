<?php

namespace App\Http\Controllers;

use App\Enums\EnquiryStatus;
use App\Http\Requests\Enquiries\StoreEnquiryRequest;
use App\Models\Branch;
use App\Models\Enquiry;
use App\Services\EnquiryService;
use App\Support\CurrentBranch;
use App\Support\Whatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class EnquiryController extends Controller
{
    public const TABS = ['new', 'contacted', 'booked', 'closed', 'all'];

    public function __construct(private readonly EnquiryService $enquiries) {}

    public function index(Request $request): View|JsonResponse
    {
        $tab = in_array($request->input('tab'), self::TABS, true) ? $request->input('tab') : 'new';

        if ($request->ajax()) {
            $query = Enquiry::query()->with(['branch:id,name'])->select('enquiries.*')
                ->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
                ->when($request->filled('branch'), fn ($q) => $q->where('branch_id', $request->integer('branch')))
                ->when($request->filled('source'), fn ($q) => $q->where('source', $request->input('source')))
                ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->addColumn('received', fn (Enquiry $e) => '<a href="'.route('enquiries.show', $e).'" class="fw-semibold">'.format_date($e->created_at).'</a><div class="small text-muted">'.$e->created_at->format('h:i A').'</div>')
                ->addColumn('who', fn (Enquiry $e) => '<a href="'.route('enquiries.show', $e).'" class="fw-semibold">'.e($e->name).'</a><div class="small text-muted">'.e($e->phone).'</div>')
                ->addColumn('interest', fn (Enquiry $e) => e($e->treatment ?: '—').($e->preferred_date ? '<div class="small text-muted">wants '.format_date($e->preferred_date).($e->time_slot ? ' · '.e(preg_replace('/\s*\(.*\)/', '', $e->time_slot)) : '').'</div>' : ''))
                ->addColumn('branch', fn (Enquiry $e) => e($e->branch?->name ?? '—'))
                ->addColumn('source', fn (Enquiry $e) => '<span class="badge bg-light text-dark border">'.e($e->source_label).'</span>')
                ->editColumn('status', fn (Enquiry $e) => '<span class="badge '.$e->status->badge().'">'.e($e->status->label()).'</span>')
                ->addColumn('actions', fn (Enquiry $e) => view('enquiries._actions', ['enquiry' => $e])->render())
                ->filterColumn('who', fn ($q, $kw) => $q->where(fn ($w) => $w->where('name', 'like', "%{$kw}%")->orWhere('phone', 'like', "%{$kw}%")))
                ->filterColumn('interest', fn ($q, $kw) => $q->where('treatment', 'like', "%{$kw}%"))
                ->orderColumn('received', fn ($q, $dir) => $q->orderBy('created_at', $dir))
                ->orderColumn('who', fn ($q, $dir) => $q->orderBy('name', $dir))
                ->rawColumns(['received', 'who', 'interest', 'source', 'status', 'actions'])
                ->toJson();
        }

        return view('enquiries.index', [
            'tab' => $tab,
            'counts' => collect(EnquiryStatus::cases())->mapWithKeys(fn ($s) => [$s->value => Enquiry::query()->where('status', $s->value)->count()])->all(),
            'sources' => Enquiry::SOURCES,
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('enquiries.create', ['branches' => Branch::active()->orderBy('name')->get(['id', 'name']), 'sources' => array_diff_key(Enquiry::SOURCES, ['website' => 1]), 'currentBranch' => app(CurrentBranch::class)->writeId()]);
    }

    public function store(StoreEnquiryRequest $request): RedirectResponse|JsonResponse
    {
        $branch = Branch::active()->find($request->integer('branch_id') ?: app(CurrentBranch::class)->writeId()) ?? abort(422);
        $enquiry = $this->enquiries->capture(collect($request->validated())->except(['branch_id', 'source'])->all(), $branch, $request->input('source'));

        if ($request->expectsJson()) {
            session()->flash('success', 'Enquiry saved.');

            return response()->json(['success' => true, 'url' => route('enquiries.show', $enquiry)]);
        }

        return redirect()->route('enquiries.show', $enquiry)->with('success', __('Enquiry saved.'));
    }

    public function show(Enquiry $enquiry): View
    {
        $enquiry->load(['branch', 'patient', 'appointment', 'contactedBy']);

        return view('enquiries.show', [
            'enquiry' => $enquiry,
            'whatsapp' => Whatsapp::link($enquiry->phone, "Hello {$enquiry->name}, this is ".setting('hospital_name').'. Thank you for your enquiry'.($enquiry->treatment ? " about {$enquiry->treatment}" : '').'. When would be a good time for you to visit?'),
        ]);
    }

    public function contacted(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $this->enquiries->contacted($enquiry, $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null);

        return back()->with('success', __('Marked as contacted.'));
    }

    public function note(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $this->enquiries->addNote($enquiry, $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Type a note first.'])['note']);

        return back()->with('success', __('Note added.'));
    }

    public function close(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $this->enquiries->close($enquiry, $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Please give a reason for closing.'])['reason']);

        return back()->with('success', __('Enquiry closed.'));
    }

    public function reopen(Enquiry $enquiry): RedirectResponse
    {
        $this->enquiries->reopen($enquiry);

        return back()->with('success', __('Enquiry re-opened.'));
    }

    /** Turn the enquiry into a patient (if needed) and open the appointment form with everything filled in. */
    public function book(Request $request, Enquiry $enquiry): RedirectResponse|JsonResponse
    {
        abort_unless($enquiry->status->isOpen() || $enquiry->status === EnquiryStatus::Closed, 403);
        $patient = $this->enquiries->patientFor($enquiry);

        // The pop-up asks for what to fill in; the enquiry's own wishes carry over.
        if ($request->expectsJson()) {
            $slot = $enquiry->time_slot ? (config('clinic.enquiry_time_slots')[$enquiry->time_slot] ?? null) : null;

            return response()->json(['patientId' => $patient->id, 'patientLabel' => "{$patient->name} · {$patient->phone} · {$patient->uhid}", 'enquiryId' => $enquiry->id,
                'date' => $enquiry->preferred_date && $enquiry->preferred_date->gte(today()) ? $enquiry->preferred_date->toDateString() : today()->toDateString(), 'time' => $slot,
                'reason' => trim(($enquiry->treatment ?? '').($enquiry->message ? ' — '.$enquiry->message : ''), ' —'), 'note' => "Booking from an enquiry by {$enquiry->name}".($enquiry->treatment ? " about {$enquiry->treatment}" : '').'. The enquiry is marked as booked when you save.']);
        }

        return redirect()->route('appointments.create', ['patient' => $patient->id, 'enquiry' => $enquiry->id]);
    }
}
