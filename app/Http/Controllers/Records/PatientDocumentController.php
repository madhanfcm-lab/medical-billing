<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\DocumentRequest;
use App\Models\Patient;
use App\Models\PatientDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PatientDocumentController extends RecordsController
{
    public function store(DocumentRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('viewDocuments', $patient);
        $this->records->storeDocument($patient, $request->file('file'), $request->safe()->except('file'));

        return $this->back($patient, 'documents', 'Document attached.');
    }

    /** The only way a file leaves the private disk: signed-in, permitted, same clinic and branch, and logged. */
    public function show(Request $request, Patient $patient, PatientDocument $document): Response
    {
        $this->authorize('viewDocuments', $patient);
        $this->owned($document, $patient);

        $disk = Storage::disk(config('records.disk'));
        abort_unless($disk->exists($document->path), 404);

        $download = $request->boolean('download');
        $this->records->logAccess($document, $download);

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $download ? 'attachment' : 'inline');
    }

    public function destroy(Patient $patient, PatientDocument $document): RedirectResponse
    {
        $this->authorize('viewDocuments', $patient);
        $this->owned($document, $patient);
        $this->authorize('modifyRecord', [$patient, $document]);
        $this->records->deleteDocument($document);

        return $this->back($patient, 'documents', 'Document removed.');
    }
}
