<?php

namespace App\Http\Controllers;

use App\Http\Requests\Branches\BranchRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Support\CurrentBranch;
use App\Support\SiteImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class BranchController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return DataTables::eloquent(Branch::query()->withCount('users'))
                ->editColumn('name', fn (Branch $b) => '<a href="'.route('branches.edit', $b).'" class="fw-semibold">'.e($b->name).'</a><div class="small text-muted">'.e($b->code).'</div>')
                ->editColumn('address', fn (Branch $b) => e($b->address ?: '—'))
                ->editColumn('phone', fn (Branch $b) => e($b->phone ?: '—'))
                ->editColumn('is_active', fn (Branch $b) => $b->is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>')
                ->addColumn('actions', fn (Branch $b) => '<a href="'.route('branches.edit', $b).'" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>')
                ->rawColumns(['name', 'is_active', 'actions'])
                ->toJson();
        }

        $org = Organization::find(app(CurrentBranch::class)->filterOrganizationId());

        return view('branches.index', ['used' => $org?->activeBranchCount(), 'limit' => $org?->max_branches, 'canAdd' => $org?->canAddBranch() ?? true]);
    }

    public function create(): View
    {
        return view('branches.form', ['branch' => new Branch(['is_active' => true])]);
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = Branch::create($this->data($request));

        return redirect()->route('branches.index')->with('success', "Branch {$branch->name} added. Give your staff access to it from Users.");
    }

    public function edit(Branch $branch): View
    {
        return view('branches.form', ['branch' => $branch]);
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->update($this->data($request, $branch));

        return redirect()->route('branches.index')->with('success', "Branch {$branch->name} updated.");
    }

    /**
     * The validated fields. Opening hours ("Monday – Saturday | 9:30 AM – 9:00 PM", one per line) and facilities (one per line)
     * are typed as plain lines and stored as lists; the photo is resized and replaces the old one.
     *
     * @return array<string, mixed>
     */
    private function data(BranchRequest $request, ?Branch $branch = null): array
    {
        $data = collect($request->validated())->except(['hours_text', 'facilities_text', 'photo', 'remove_photo'])->all();
        $data['whatsapp'] = filled($data['whatsapp'] ?? null) ? preg_replace('/\D+/', '', $data['whatsapp']) : null;

        $lines = fn (?string $text) => collect(preg_split('/\R/', (string) $text))->map(fn ($l) => trim($l))->filter()->values();
        $data['hours'] = $lines($request->input('hours_text'))->map(function ($line) {
            [$days, $time] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');

            return $time === '' ? ['days' => $line, 'time' => ''] : ['days' => $days, 'time' => $time];
        })->all() ?: null;
        $data['facilities'] = $lines($request->input('facilities_text'))->all() ?: null;

        if ($request->hasFile('photo')) {
            $data['photo_path'] = SiteImages::store($request->file('photo'), 1400, 'photo');
            SiteImages::delete($branch?->photo_path);
        } elseif ($request->boolean('remove_photo') && $branch) {
            SiteImages::delete($branch->photo_path);
            $data['photo_path'] = null;
        }

        return $data;
    }
}
