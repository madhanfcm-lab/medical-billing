<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PaymentMode;
use App\Enums\Specialty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\OrganizationRequest;
use App\Http\Requests\Platform\RecordPaymentRequest;
use App\Http\Requests\Platform\StoreOrganizationRequest;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\Patient;
use App\Models\PlatformActivity;
use App\Models\User;
use App\Services\OrganizationService;
use App\Services\PlaceholderDetector;
use App\Services\SpecialtyService;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/** The platform owner's view of every customer: what they pay for, whether they have paid, and how much they use it. */
class OrganizationController extends Controller
{
    public const FILTERS = ['all', 'due', 'trial', 'suspended'];

    private const STATES = [
        'unlimited' => ['bg-secondary', 'No limit'], 'trial' => ['bg-info text-dark', 'Trial'], 'active' => ['bg-success', 'Paid'],
        'grace' => ['bg-warning text-dark', 'Overdue'], 'readonly' => ['bg-danger', 'Read-only'], 'suspended' => ['bg-secondary', 'Suspended'],
    ];

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('platform'), 403);

        app(PlaceholderDetector::class)->reconcileAll();   // a "placeholder" that gained data becomes a normal customer (and stays one)

        if ($request->ajax()) {
            $filter = in_array($request->input('filter'), self::FILTERS, true) ? $request->input('filter') : 'all';
            $none = fn () => User::query()->withoutGlobalScopes();

            $query = Organization::query()
                ->withCount(['branches as active_branches' => fn ($q) => $q->where('is_active', true), 'users'])
                ->addSelect([
                    'admin_email' => $none()->select('email')->whereColumn('organization_id', 'organizations.id')->orderBy('id')->limit(1),
                    'last_login' => $none()->selectRaw('max(last_login_at)')->whereColumn('organization_id', 'organizations.id'),
                    'patients_total' => Patient::query()->withoutGlobalScopes()->selectRaw('count(*)')->whereColumn('organization_id', 'organizations.id'),
                    'bills_month' => Invoice::query()->withoutGlobalScopes()->selectRaw('count(*)')->whereColumn('organization_id', 'organizations.id')
                        ->where('status', '!=', 'cancelled')->whereDate('invoice_date', '>=', today()->startOfMonth()->toDateString()),
                ])
                ->when($filter === 'suspended', fn ($q) => $q->where('is_active', false))
                ->when($filter === 'trial', fn ($q) => $q->where('setup_state', '!=', 'placeholder')->where('is_active', true)->whereNull('paid_until')->whereDate('trial_ends_at', '>=', today()->toDateString()))
                ->when($filter === 'due', fn ($q) => $q->where('setup_state', '!=', 'placeholder')->where('is_active', true)->whereRaw('COALESCE(paid_until, trial_ends_at) < ?', [today()->toDateString()]));

            return DataTables::eloquent($query)
                ->editColumn('name', fn (Organization $o) => '<a href="'.route('platform.organizations.edit', $o).'" class="fw-semibold">'.e($o->name).'</a>'
                    .($o->setup_state === 'placeholder' ? ' <span class="badge bg-warning text-dark">'.e(__('Setup pending')).'</span>' : '')
                    .($o->specialty_state === 'pending_review' ? ' <span class="badge bg-info text-dark">'.e(__('Needs specialty review')).'</span>' : '')
                    .'<div class="small text-muted">'.e($o->admin_email ?? '—').($o->primary_specialty ? ' · '.e(Specialty::tryFrom($o->primary_specialty)?->label() ?? '') : '').'</div>')
                ->addColumn('branches', fn (Organization $o) => '<span class="'.($o->active_branches >= $o->max_branches ? 'text-warning-emphasis fw-semibold' : '').'">'.$o->active_branches.' of '.$o->max_branches.'</span>'
                    .'<div class="small text-muted">'.money($o->monthlyAmount()).' / month</div>')
                ->addColumn('plan', fn (Organization $o) => $this->planCell($o))
                ->addColumn('usage', fn (Organization $o) => '<div>'.number_format($o->patients_total).' patients · '.number_format($o->bills_month).' bills this month</div><div class="small text-muted">'.$o->users_count.' '.str('login')->plural($o->users_count).'</div>')
                ->addColumn('last_seen', fn (Organization $o) => $o->last_login ? $this->ago(Carbon::parse($o->last_login)) : '<span class="text-muted">Never</span>')
                ->addColumn('actions', fn (Organization $o) => ($o->setup_state === 'placeholder' ? '<a href="'.route('platform.organizations.setup', $o).'" class="btn btn-sm btn-warning me-1">'.e(__('Set up')).'</a>' : '')
                    .'<a href="'.route('platform.organizations.edit', $o).'" class="btn btn-sm btn-outline-secondary" title="Open"><i class="bi bi-pencil"></i></a>')
                ->orderColumn('branches', fn ($q, $dir) => $q->orderBy('max_branches', $dir))
                ->orderColumn('plan', fn ($q, $dir) => $q->orderByRaw('COALESCE(paid_until, trial_ends_at) '.($dir === 'desc' ? 'desc' : 'asc')))
                ->orderColumn('usage', fn ($q, $dir) => $q->orderBy('patients_total', $dir))
                ->orderColumn('last_seen', fn ($q, $dir) => $q->orderBy('last_login', $dir))
                ->rawColumns(['name', 'branches', 'plan', 'usage', 'last_seen', 'actions'])
                ->toJson();
        }

        return view('platform.index', ['summary' => $this->summary(), 'filter' => in_array($request->input('filter'), self::FILTERS, true) ? $request->input('filter') : 'all']);
    }

    public function create(): View
    {
        abort_unless(auth()->user()->can('platform'), 403);

        return view('platform.create', ['specialties' => Specialty::options(), 'defaultLimit' => max(1, (int) config('clinic.default_branch_limit')), 'defaultTrial' => (int) config('clinic.trial_days')]);
    }

    /** Create a customer by hand. The login details are shown once, ready to send to them. */
    public function store(StoreOrganizationRequest $request, OrganizationService $organizations): RedirectResponse
    {
        abort_unless($request->user()->can('platform'), 403);
        $password = $request->filled('password') ? $request->input('password') : $organizations->temporaryPassword();
        $created = $organizations->create(
            ['clinic_name' => $request->input('clinic_name'), 'admin_name' => $request->input('admin_name'), 'email' => $request->input('email'), 'phone' => $request->input('phone'), 'password' => $password],
            $request->integer('max_branches'), $request->integer('trial_days') ?: null, $request->input('subdomain') ?: null,
            specialty: Specialty::tryFrom((string) $request->input('specialty')),
        );
        PlatformActivity::record('created', "Customer {$created['organization']->name} created", $created['organization'], null, ['max_branches' => $request->integer('max_branches'), 'trial_days' => $request->integer('trial_days')]);

        return redirect()->route('platform.organizations.edit', $created['organization'])
            ->with('success', "{$created['organization']->name} created.")
            ->with('handover', ['email' => $created['admin']->email, 'password' => $password, 'clinic' => $created['organization']->name, 'name' => $created['admin']->name]);
    }

    /** The clinic's admin forgot the password: set a new one and show it once. */
    public function resetPassword(Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        abort_unless(auth()->user()->can('platform'), 403);
        $admin = $organizations->owner($organization);
        abort_unless($admin, 404, 'This clinic has no admin login.');

        $password = $organizations->temporaryPassword();
        $admin->update(['password' => $password]);
        app(\App\Services\ApiTokenService::class)->revokeAll($admin);
        PlatformActivity::record('password_reset', "Password reset for {$admin->email} ({$organization->name})", $organization);

        return redirect()->route('platform.organizations.edit', $organization)
            ->with('success', "A new password was set for {$admin->email}.")
            ->with('handover', ['email' => $admin->email, 'password' => $password, 'clinic' => $organization->name, 'name' => $admin->name]);
    }

    public function edit(Organization $organization): View
    {
        abort_unless(auth()->user()->can('platform'), 403);
        $none = fn () => User::query()->withoutGlobalScopes();

        return view('platform.form', [
            'organization' => $organization,
            'used' => $organization->activeBranchCount(),
            'admin' => app(OrganizationService::class)->owner($organization),
            'branches' => $organization->branches()->orderBy('id')->get(['id', 'name', 'code', 'is_active']),
            'payments' => $organization->payments()->with('recorder:id,name')->limit(25)->get(),
            'latestPaymentId' => (int) $organization->payments()->reorder()->max('id'),
            'activity' => PlatformActivity::query()->where('organization_id', $organization->id)->with('user:id,name')->latest('id')->limit(15)->get(),
            'usage' => [
                'patients' => Patient::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
                'bills_month' => Invoice::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('status', '!=', 'cancelled')->whereDate('invoice_date', '>=', today()->startOfMonth()->toDateString())->count(),
                'logins' => $none()->where('organization_id', $organization->id)->count(),
                'last_login' => $none()->where('organization_id', $organization->id)->max('last_login_at'),
            ],
            'modes' => PaymentMode::options(),
            'isPlaceholder' => $organization->isPlaceholder(),
            'specialtyState' => $organization->specialtyState(),
            'enabledSpecialties' => app(SpecialtyService::class)->enabledFor($organization),
            'state' => $organization->subscriptionState(),
            'states' => self::STATES,
        ]);
    }

    public function update(OrganizationRequest $request, Organization $organization): RedirectResponse
    {
        abort_unless($request->user()->can('platform'), 403);
        $data = $request->validated();
        $data['price_per_branch'] = $request->filled('price_per_branch') ? $request->input('price_per_branch') : null;
        $data['subdomain'] = $request->filled('subdomain') ? $request->input('subdomain') : null;
        $organization->fill($data);
        $changes = $organization->getDirty();
        $before = array_intersect_key($organization->getOriginal(), $changes);
        $organization->save();

        if ($changes) {
            $event = isset($changes['is_active']) ? ($organization->is_active ? 'reactivated' : 'suspended') : 'updated';
            PlatformActivity::record($event, ucfirst($event === 'updated' ? 'Changed' : $event)." {$organization->name}: ".implode(', ', array_keys($changes)), $organization, $this->plain($before), $this->plain($changes));
        }

        return redirect()->route('platform.organizations.edit', $organization)->with('success', "{$organization->name} updated.");
    }

    public function recordPayment(RecordPaymentRequest $request, Organization $organization, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless($request->user()->can('platform'), 403);
        $payment = $subscriptions->recordPayment(
            $organization, number_format((float) $request->input('amount'), 2, '.', ''), Carbon::parse($request->input('paid_on')),
            $request->input('mode'), $request->integer('months'), $request->input('reference'), $request->input('notes'),
        );

        return redirect()->route('platform.organizations.edit', $organization)->with('success', 'Payment recorded. '.$organization->name.' is covered until '.format_date($payment->new_paid_until).'.');
    }

    public function undoPayment(OrganizationPayment $payment, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless(auth()->user()->can('platform'), 403);
        $organization = $payment->organization;
        $subscriptions->undoPayment($payment);

        return redirect()->route('platform.organizations.edit', $organization)->with('success', __('The payment was undone.'));
    }

    /** Every payment received, newest first. */
    public function payments(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('platform'), 403);

        if ($request->ajax()) {
            $query = OrganizationPayment::query()->with(['organization:id,name', 'recorder:id,name'])->select('organization_payments.*')
                ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_on', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_on', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->editColumn('paid_on', fn (OrganizationPayment $p) => format_date($p->paid_on))
                ->addColumn('clinic', fn (OrganizationPayment $p) => '<a href="'.route('platform.organizations.edit', $p->organization_id).'">'.e($p->organization->name).'</a>')
                ->editColumn('amount', fn (OrganizationPayment $p) => money($p->amount))
                ->editColumn('mode', fn (OrganizationPayment $p) => e($p->mode_label.($p->reference ? ' · '.$p->reference : '')))
                ->editColumn('months', fn (OrganizationPayment $p) => $p->months.' · until '.format_date($p->new_paid_until))
                ->addColumn('by', fn (OrganizationPayment $p) => e($p->recorder?->name ?? '—'))
                ->filterColumn('clinic', fn ($q, $kw) => $q->whereHas('organization', fn ($o) => $o->where('name', 'like', "%{$kw}%")))
                ->orderColumn('clinic', fn ($q, $dir) => $q->orderBy('organization_id', $dir))
                ->rawColumns(['clinic'])
                ->toJson();
        }

        $monthStart = today()->startOfMonth()->toDateString();

        return view('platform.payments', ['month' => (float) OrganizationPayment::query()->whereDate('paid_on', '>=', $monthStart)->sum('amount'), 'total' => (float) OrganizationPayment::query()->sum('amount')]);
    }

    /** What you have done to customers: limits, suspensions, passwords, payments. */
    public function activity(Request $request): View|JsonResponse
    {
        abort_unless($request->user()->can('platform'), 403);

        if ($request->ajax()) {
            $query = PlatformActivity::query()->with(['user:id,name', 'organization:id,name'])->select('platform_activity.*')
                ->when($request->filled('organization_id'), fn ($q) => $q->where('organization_id', $request->integer('organization_id')));

            return DataTables::eloquent($query)
                ->editColumn('created_at', fn (PlatformActivity $a) => '<span class="text-nowrap">'.format_datetime($a->created_at).'</span>')
                ->addColumn('who', fn (PlatformActivity $a) => e($a->user?->name ?? 'System'))
                ->addColumn('clinic', fn (PlatformActivity $a) => $a->organization ? '<a href="'.route('platform.organizations.edit', $a->organization_id).'">'.e($a->organization->name).'</a>' : '—')
                ->editColumn('event', fn (PlatformActivity $a) => '<span class="badge bg-secondary">'.e(str_replace('_', ' ', $a->event)).'</span>')
                ->editColumn('description', fn (PlatformActivity $a) => e($a->description))
                ->filterColumn('clinic', fn ($q, $kw) => $q->whereHas('organization', fn ($o) => $o->where('name', 'like', "%{$kw}%")))
                ->orderColumn('clinic', fn ($q, $dir) => $q->orderBy('organization_id', $dir))
                ->orderColumn('who', fn ($q, $dir) => $q->orderBy('user_id', $dir))
                ->rawColumns(['created_at', 'clinic', 'event'])
                ->toJson();
        }

        return view('platform.activity');
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        $all = Organization::query()->withCount(['branches as active_branches' => fn ($q) => $q->where('is_active', true)])->get();
        // An untouched placeholder is not a customer: it is excluded from every count, revenue and overdue figure until set up.
        $detector = app(PlaceholderDetector::class);
        [$pending, $orgs] = $all->partition(fn (Organization $o) => $detector->isPlaceholder($o));
        $by = $orgs->groupBy(fn (Organization $o) => $o->subscriptionState());
        $paying = $orgs->filter(fn (Organization $o) => in_array($o->subscriptionState(), ['active', 'grace', 'readonly'], true));
        $due = $orgs->filter(fn (Organization $o) => in_array($o->subscriptionState(), ['grace', 'readonly'], true));
        $cents = fn ($set) => $set->sum(fn (Organization $o) => to_paise($o->monthlyAmount()));

        return [
            'customers' => $orgs->count(),
            'setup_pending' => $pending->count(),
            'branches' => (int) $orgs->where('is_active', true)->sum('active_branches'),
            'mrr' => from_paise($cents($paying)),
            'collected' => from_paise((int) round(OrganizationPayment::query()->whereDate('paid_on', '>=', today()->startOfMonth()->toDateString())->get()->sum(fn ($p) => to_paise($p->amount)))),
            'due_count' => $due->count(),
            'due_amount' => from_paise($cents($due)),
            'trial' => ($by['trial'] ?? collect())->count(),
            'suspended' => ($by['suspended'] ?? collect())->count(),
        ];
    }

    private function planCell(Organization $o): string
    {
        $state = $o->subscriptionState();
        [$class, $label] = self::STATES[$state];
        $days = $o->daysLeft();
        $until = $o->coveredUntil();
        $line = match ($state) {
            'active', 'trial' => ($state === 'trial' ? 'Trial ends ' : 'Paid until ').format_date($until).($days !== null && $days <= 7 ? ' ('.($days <= 0 ? 'today' : $days.' d left').')' : ''),
            'grace', 'readonly' => 'Ended '.format_date($until).' ('.abs($days).' d ago)',
            default => '',
        };

        return '<span class="badge '.$class.'">'.$label.'</span>'.($line ? '<div class="small text-muted">'.$line.'</div>' : '');
    }

    private function ago(Carbon $at): string
    {
        return '<span title="'.e(format_datetime($at)).'">'.e($at->diffForHumans()).'</span>';
    }

    /** @param  array<string, mixed>  $values @return array<string, mixed> */
    private function plain(array $values): array
    {
        return array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $values);
    }
}
