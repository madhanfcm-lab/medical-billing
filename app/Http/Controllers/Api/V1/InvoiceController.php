<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListInvoicesRequest;
use App\Http\Resources\Api\InvoiceResource;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends ApiController
{
    private const WITH = ['patient:id,uhid,name,phone', 'doctor:id,name,specialization'];

    /** A doctor sees invoices of patients they have treated (as on the web). Read-only: invoices are created and cancelled on the web. */
    public function index(ListInvoicesRequest $request): AnonymousResourceCollection
    {
        $v = $request->validated();
        $user = $request->user();
        $dir = $request->direction();

        $invoices = Invoice::query()->with(self::WITH)
            ->when($user->hasRole('doctor'), fn ($q) => $q->whereIn('patient_id', Patient::query()->visibleTo($user)->select('patients.id')))
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['patient_id'] ?? null, fn ($q, $id) => $q->where('patient_id', $id))
            ->when($v['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->when($request->boolean('due_only'), fn ($q) => $q->where('balance_amount', '>', 0))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->whereDate('invoice_date', '>=', $d))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->whereDate('invoice_date', '<=', $d))
            ->orderBy('invoice_date', $dir)->orderBy('id', $dir)
            ->paginate($request->perPage())->withQueryString();

        return InvoiceResource::collection($invoices);
    }

    /** One invoice with its lines and the payments made against it. */
    public function show(string $id): InvoiceResource
    {
        $invoice = $this->find(Invoice::class, $id, [...self::WITH, 'items', 'payments']);
        $this->authorize('view', $invoice);

        return new InvoiceResource($invoice);
    }
}
