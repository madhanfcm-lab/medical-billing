<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dental\StoreAttachmentRequest;
use App\Models\DentalAttachment;
use App\Models\DentalPlan;
use App\Models\Patient;
use App\Services\DentalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** X-rays, photos and consents. Files are private: the only way to read one is this authorized route. */
class DentalAttachmentController extends Controller
{
    public function __construct(private readonly DentalAttachmentService $files) {}

    public function store(StoreAttachmentRequest $request, Patient $patient): RedirectResponse
    {
        $this->files->store($patient, $request->safe()->except('file'), $request->file('file'));

        return redirect()->to(route('dental.show', $patient).'#files')->with('success', __('Saved to the patient\'s dental file.'));
    }

    public function show(Request $request, Patient $patient, DentalAttachment $attachment): StreamedResponse
    {
        $this->authorize('files', [DentalPlan::class, $patient]);
        abort_unless($attachment->patient_id === $patient->id, 404);

        return $this->files->respond($attachment, ! $request->boolean('download'));
    }

    public function destroy(Patient $patient, DentalAttachment $attachment): RedirectResponse
    {
        $this->authorize('files', [DentalPlan::class, $patient]);
        $this->authorize('manage', [DentalPlan::class, $patient]);
        abort_unless($attachment->patient_id === $patient->id, 404);
        $this->files->archive($attachment);

        return redirect()->to(route('dental.show', $patient).'#files')->with('success', __('Archived. The file is kept on record.'));
    }
}
