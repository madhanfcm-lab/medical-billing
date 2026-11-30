<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\Masters\DoctorRequest;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class DoctorController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return DataTables::eloquent(Doctor::query()->with(['department', 'user:id,email'])->select('doctors.*'))
                ->addColumn('department', fn (Doctor $d) => e($d->department?->name ?? '—'))
                ->editColumn('consultation_fee', fn (Doctor $d) => money($d->consultation_fee))
                ->addColumn('login', fn (Doctor $d) => $d->user
                    ? '<span class="badge bg-success">'.e(__('Has login')).'</span><div class="small text-muted">'.e($d->user->email).'</div>'
                    : (auth()->user()->can('users.manage')
                        ? '<span class="badge bg-warning text-dark">'.e(__('No login')).'</span> <button type="button" class="btn btn-sm btn-outline-primary ms-1" data-doctor-login="'.$d->id.'" data-doctor-name="'.e($d->name).'">'.e(__('Give login')).'</button>'
                        : '<span class="badge bg-warning text-dark">'.e(__('No login')).'</span>'))
                ->editColumn('is_active', fn (Doctor $d) => view('partials.active-badge', ['active' => $d->is_active])->render())
                ->addColumn('actions', fn (Doctor $d) => view('partials.master-actions', [
                    'edit' => route('doctors.edit', $d), 'delete' => route('doctors.destroy', $d), 'label' => $d->name,
                    'schedule' => auth()->user()->can('schedules.manage') ? route('doctors.schedule', $d) : null,
                ])->render())
                ->rawColumns(['is_active', 'actions', 'login'])
                ->toJson();
        }

        return view('doctors.index', [
            'branches' => \App\Models\Branch::active()->orderBy('name')->get(['id', 'name']),
            'currentBranchId' => app(\App\Support\CurrentBranch::class)->writeId(),
            // doctor-role users of this clinic who are not linked to a doctor yet (they can be linked instead of creating a new login)
            'freeUsers' => User::role(Role::Doctor->value)->whereNotIn('id', Doctor::withTrashed()->whereNotNull('user_id')->select('user_id'))->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function create(): View
    {
        return view('doctors.form', $this->formData(new Doctor(['is_active' => true])));
    }

    public function store(DoctorRequest $request): RedirectResponse
    {
        $doctor = Doctor::create($this->data($request));
        $doctor->syncSpecialties((array) $request->validated('specialties', []));

        return redirect()->route('doctors.index')->with('success', __('Doctor added.'));
    }

    public function edit(Doctor $doctor): View
    {
        return view('doctors.form', $this->formData($doctor));
    }

    public function update(DoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        $doctor->update($this->data($request));
        if ($request->has('specialties_present')) {   // the form always sends this marker, so an empty list means "none" and an absent field (an API call) changes nothing
            $doctor->syncSpecialties((array) $request->validated('specialties', []));
        }

        return redirect()->route('doctors.index')->with('success', __('Doctor updated.'));
    }

    public function destroy(Doctor $doctor): RedirectResponse
    {
        $doctor->delete();

        return redirect()->route('doctors.index')->with('success', __('Doctor deleted.'));
    }

    /** The validated fields. @return array<string, mixed> */
    private function data(DoctorRequest $request): array
    {
        return $request->validated();
    }

    /** @return array<string, mixed> */
    private function formData(Doctor $doctor): array
    {
        $org = \App\Models\Organization::query()->find(app(\App\Services\SpecialtyService::class)->currentOrganizationId());

        return [
            'enabledSpecialties' => $org ? app(\App\Services\SpecialtyService::class)->enabledFor($org)->filter(fn ($s) => $s !== \App\Enums\Specialty::Custom) : collect(),
            'doctorSpecialties' => $doctor->exists ? $doctor->specialtyKeys() : [],
            'doctor' => $doctor,
            'departments' => Department::active()->orderBy('name')->get(['id', 'name']),
            'doctorUsers' => User::role(Role::Doctor->value)->orderBy('name')->get(['id', 'name', 'email']),
        ];
    }
}
