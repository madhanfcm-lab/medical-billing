<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListPaymentsRequest;
use App\Http\Resources\Api\PaymentResource;
use App\Models\Patient;
use App\Models\Payment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends ApiController
{
    private const WITH = ['patient:id,uhid,name,phone', 'invoice:id,invoice_number'];

    /**
     * Receipts of the branch you work in. People who collect money see all of them; anyone else with invoices.view
     * (a doctor) sees only the payments of patients they may see (PaymentPolicy::view). Read-only: money is taken on the web.
     */
    public function index(ListPaymentsRequest $request): AnonymousResourceCollection
    {
        $v = $request->validated();
        $user = $request->user();
        $dir = $request->direction();

        $payments = Payment::query()->with(self::WITH)
            ->unless($user->can('payments.collect'), fn ($q) => $q->whereIn('patient_id', Patient::query()->visibleTo($user)->select('patients.id')))
            ->when($v['patient_id'] ?? null, fn ($q, $id) => $q->where('patient_id', $id))
            ->when($v['invoice_id'] ?? null, fn ($q, $id) => $q->where('invoice_id', $id))
            ->when($v['mode'] ?? null, fn ($q, $m) => $q->where('mode', $m))
            ->when($v['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))
            ->orderBy('payment_date', $dir)->orderBy('id', $dir)
            ->paginate($request->perPage())->withQueryString();

        return PaymentResource::collection($payments);
    }

    public function show(string $id): PaymentResource
    {
        $payment = $this->find(Payment::class, $id, self::WITH);
        $this->authorize('view', $payment);

        return new PaymentResource($payment);
    }
}
