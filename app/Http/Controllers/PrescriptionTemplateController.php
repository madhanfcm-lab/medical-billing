<?php

namespace App\Http\Controllers;

use App\Models\PrescriptionTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The doctor's saved prescriptions: see them, share them with the clinic, delete them. Templates are created from the prescription form. */
class PrescriptionTemplateController extends Controller
{
    public function index(Request $request): View
    {
        return view('prescription-templates.index', [
            'templates' => PrescriptionTemplate::query()->visibleTo($request->user())->with('owner:id,name')->orderBy('name')->get(),
        ]);
    }

    public function toggleShare(Request $request, PrescriptionTemplate $template): RedirectResponse
    {
        $this->authorizeOwner($request, $template);
        $template->update(['shared' => ! $template->shared]);

        return back()->with('success', $template->shared ? __(':v1 is now shared with the whole clinic.', ['v1' => $template->name]) : __(':v1 is private to you again.', ['v1' => $template->name]));
    }

    public function destroy(Request $request, PrescriptionTemplate $template): RedirectResponse
    {
        $this->authorizeOwner($request, $template);
        $template->delete();

        return back()->with('success', __('Template deleted. Prescriptions already written from it are not affected.'));
    }

    /** Only the owner (or the clinic admin) may change or remove a template. */
    private function authorizeOwner(Request $request, PrescriptionTemplate $template): void
    {
        abort_unless($request->user()->hasRole('admin') || (int) $template->user_id === (int) $request->user()->id, 403);
    }
}
