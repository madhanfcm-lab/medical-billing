<?php

namespace App\Services;

use App\Enums\InvestigationCategory;
use App\Enums\InvestigationStatus;
use App\Models\Investigation;
use App\Models\InvestigationItem;
use App\Models\InvestigationRequest;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal investigations: a doctor REQUESTS tests, staff move each test through its status and record the RESULT (text and/or an attached file),
 * and reception BILLS them as a separate, explicit step. There is no outside laboratory: nothing is sent anywhere and nothing comes in by itself.
 *
 *  - Requesting never creates a bill. Billing never changes a result. Both are recorded and audited on their own.
 *  - A test is billed at most once (unique key in the database). A billed test cannot be cancelled here: refunds are not part of this module.
 *  - A catalogue entry linked to a billing service gives the test its price, GST and HSN, copied onto the test when it is requested, so a later
 *    price change never alters an earlier request.
 */
class InvestigationService
{
    public function __construct(private readonly PatientRecordService $records, private readonly InvoiceService $invoices) {}

    /**
     * @param  array{visit_id?: ?int, doctor_id?: ?int, requested_on?: ?string, clinical_notes?: ?string, tests: list<array{investigation_id?: int|string|null, name?: ?string, category?: ?string, instructions?: ?string}>}  $data
     */
    public function request(Patient $patient, array $data): InvestigationRequest
    {
        $rows = [];
        $seen = [];
        foreach ($data['tests'] ?? [] as $t) {
            $catalogueId = filled($t['investigation_id'] ?? null) ? (int) $t['investigation_id'] : null;
            if ($catalogueId !== null) {
                $inv = Investigation::query()->active()->with('service')->find($catalogueId)
                    ?? throw ValidationException::withMessages(['tests' => __('That test is not in the catalogue (or is switched off).')]);
                $service = $inv->service;
                $row = [
                    'investigation_id' => $inv->id, 'name' => $inv->name, 'category' => $inv->category->value, 'instructions' => filled($t['instructions'] ?? null) ? trim((string) $t['instructions']) : $inv->preparation,
                    'service_id' => $service?->id, 'unit_price' => $service?->default_price, 'gst_percent' => $service?->gst_percent ?? 0, 'hsn_code' => $service?->hsn_sac,
                ];
                $key = 'c'.$inv->id;
            } else {
                $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($t['name'] ?? '')));
                $category = InvestigationCategory::tryFrom((string) ($t['category'] ?? ''));
                if ($name === '' || $category === null) {
                    throw ValidationException::withMessages(['tests' => __('Give each test a name and a type.')]);
                }
                $row = ['investigation_id' => null, 'name' => $name, 'category' => $category->value, 'instructions' => filled($t['instructions'] ?? null) ? trim((string) $t['instructions']) : null,
                    'service_id' => null, 'unit_price' => null, 'gst_percent' => 0, 'hsn_code' => null];
                $key = 'n'.mb_strtolower($name).'|'.$category->value;
            }
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['tests' => __(':v1 is listed twice in this request.', ['v1' => $row['name']])]);
            }
            $seen[$key] = true;
            $rows[] = $row;
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['tests' => __('Choose at least one test.')]);
        }

        return DB::transaction(function () use ($patient, $data, $rows) {
            $req = (new InvestigationRequest)->belongToPatient($patient);
            $req->fill(['visit_id' => $data['visit_id'] ?? null, 'doctor_id' => $data['doctor_id'] ?? null, 'requested_on' => $data['requested_on'] ?? today()->toDateString(),
                'clinical_notes' => filled($data['clinical_notes'] ?? null) ? trim((string) $data['clinical_notes']) : null]);
            $req->save();
            foreach ($rows as $row) {
                $req->items()->create($row + ['status' => InvestigationStatus::Requested->value]);
            }

            return $req->load('items');
        });
    }

    /** The sample was taken / the test has started. */
    public function start(InvestigationItem $item): InvestigationItem
    {
        return DB::transaction(function () use ($item) {
            $item = $this->lock($item);
            if ($item->status !== InvestigationStatus::Requested) {
                throw ValidationException::withMessages(['item' => __('Only a test that is still waiting can be started.')]);
            }
            $item->update(['status' => InvestigationStatus::InProgress]);

            return $item;
        });
    }

    /**
     * Record (or amend) the result. A result needs words, a file, or both. Amending a result is allowed and leaves the earlier text in the audit trail
     * as "changed" (the text itself is not copied there: clinical free text is masked).
     *
     * @param  array{result_summary?: ?string, result_flag?: ?string, resulted_on?: ?string}  $data
     */
    public function recordResult(InvestigationItem $item, array $data, ?UploadedFile $file = null): InvestigationItem
    {
        $summary = filled($data['result_summary'] ?? null) ? trim((string) $data['result_summary']) : null;
        $flag = filled($data['result_flag'] ?? null) ? (string) $data['result_flag'] : null;
        if ($flag !== null && ! array_key_exists($flag, InvestigationItem::FLAGS)) {
            throw ValidationException::withMessages(['result_flag' => __('Choose normal, abnormal or critical.')]);
        }

        return DB::transaction(function () use ($item, $data, $summary, $flag, $file) {
            $item = $this->lock($item);
            if ($item->status === InvestigationStatus::Cancelled) {
                throw ValidationException::withMessages(['item' => __('A cancelled test cannot be resulted.')]);
            }
            if ($summary === null && $file === null && ! $item->documents()->exists() && blank($item->result_summary)) {
                throw ValidationException::withMessages(['result_summary' => __('Enter the result, attach the report file, or both.')]);
            }

            $request = $item->request()->firstOrFail();
            if ($file !== null) {
                $this->records->storeDocument($request->patient()->firstOrFail(), $file, [
                    'category' => $item->category->documentCategory()->value, 'title' => $item->name.' – result', 'document_date' => $data['resulted_on'] ?? today()->toDateString(),
                    'visit_id' => $request->visit_id, 'investigation_item_id' => $item->id,
                ]);
            }
            $item->update([
                'status' => InvestigationStatus::Resulted, 'result_summary' => $summary ?? $item->result_summary, 'result_flag' => $flag ?? $item->result_flag,
                'resulted_on' => $data['resulted_on'] ?? $item->resulted_on?->toDateString() ?? today()->toDateString(), 'resulted_by' => Auth::id(),
            ]);

            return $item->fresh();
        });
    }

    /** Cancel a test that has not been resulted. A billed test stays: undoing a charge is a refund, which this module does not do. */
    public function cancel(InvestigationItem $item, string $reason): InvestigationItem
    {
        return DB::transaction(function () use ($item, $reason) {
            $item = $this->lock($item);
            if (! $item->status->isOpen()) {
                throw ValidationException::withMessages(['item' => $item->status === InvestigationStatus::Cancelled ? __('This test is already cancelled.') : __('A resulted test cannot be cancelled.')]);
            }
            if ($item->isBilled()) {
                throw ValidationException::withMessages(['item' => __('This test has already been billed, so it cannot be cancelled here.')]);
            }
            $item->update(['status' => InvestigationStatus::Cancelled, 'cancel_reason' => mb_substr(trim($reason), 0, 255), 'cancelled_at' => now()]);

            return $item;
        });
    }

    /**
     * Bill the chosen tests of one patient on ONE invoice (marked as an investigation bill), separate from the consultation bill and from any
     * medicine bill. Only tests that have a price, are not cancelled and have not been billed already.
     *
     * @param  list<int>  $itemIds
     * @param  array{pay_amount?: mixed, pay_mode?: ?string, pay_reference?: ?string}  $payment
     */
    public function bill(Patient $patient, array $itemIds, array $payment = []): Invoice
    {
        if ($itemIds === []) {
            throw ValidationException::withMessages(['items' => __('Choose at least one test to bill.')]);
        }

        return DB::transaction(function () use ($patient, $itemIds, $payment) {
            $items = InvestigationItem::query()->whereIn('id', $itemIds)
                ->whereHas('request', fn ($q) => $q->where('patient_id', $patient->id))->lockForUpdate()->with('request')->get();
            if ($items->count() !== count(array_unique($itemIds))) {
                throw ValidationException::withMessages(['items' => __('One of those tests is not available.')]);
            }
            foreach ($items as $item) {
                if ($item->status === InvestigationStatus::Cancelled) {
                    throw ValidationException::withMessages(['items' => __(':v1 is cancelled and cannot be billed.', ['v1' => $item->name])]);
                }
                if ($item->unit_price === null) {
                    throw ValidationException::withMessages(['items' => __(':v1 has no charge set, so it cannot be billed.', ['v1' => $item->name])]);
                }
                if ($item->isBilled()) {
                    throw ValidationException::withMessages(['items' => __(':v1 has already been billed.', ['v1' => $item->name])]);
                }
            }

            $first = $items->first()->request;
            $invoice = $this->invoices->create([
                'patient_id' => $patient->id, 'visit_id' => $items->pluck('request.visit_id')->unique()->count() === 1 ? $first->visit_id : null, 'doctor_id' => $first->doctor_id,
                'invoice_date' => today()->toDateString(), 'source' => 'investigation', 'notes' => __('Investigations: :v1.', ['v1' => $items->pluck('name')->implode(', ')]),
                'items' => $items->map(fn (InvestigationItem $i) => [
                    'service_id' => $i->service_id, 'investigation_item_id' => $i->id, 'description' => $i->name, 'quantity' => 1,
                    'unit_price' => $i->unit_price, 'discount_amount' => 0, 'gst_percent' => $i->gst_percent, 'hsn_sac' => $i->hsn_code,
                ])->all(),
                'pay_amount' => $payment['pay_amount'] ?? 0, 'pay_mode' => $payment['pay_mode'] ?? null, 'pay_reference' => $payment['pay_reference'] ?? null,
            ]);
            $this->auditBilled($first, $items->pluck('name')->all(), $invoice);

            return $invoice;
        });
    }

    private function lock(InvestigationItem $item): InvestigationItem
    {
        return InvestigationItem::query()->whereKey($item->getKey())->whereHas('request')->lockForUpdate()->firstOrFail();
    }

    private function auditBilled(InvestigationRequest $request, array $names, Invoice $invoice): void
    {
        app(ActivityLogger::class)->write($request, 'billed', null, ['invoice' => $invoice->invoice_number, 'total' => $invoice->grand_total, 'tests' => $names]);
    }
}
