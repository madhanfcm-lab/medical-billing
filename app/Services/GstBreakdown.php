<?php

namespace App\Services;

use App\Models\Invoice;

/**
 * Splits the tax an invoice already carries into CGST + SGST (intra-state) or IGST (inter-state).
 * Pure reporting maths: it never changes a stored amount, it only reads them (so history is never rewritten).
 *
 * What is stored: every line keeps its own tax at the line's rate, computed BEFORE the bill-level discount; the invoice keeps
 * the discount and the tax after scaling (InvoiceCalculator). To report per rate we reproduce that scaling in integer paise:
 *   - the bill discount is spread over the lines in proportion to their taxable amounts,
 *   - the invoice tax is spread over the lines in proportion to their stored line tax,
 * both by the largest-remainder method, so the parts always add up to the invoice's own figures to the paisa.
 * Lines are then grouped by (HSN/SAC, rate). For an intra-state supply each group's tax is halved: CGST = floor(tax / 2),
 * SGST = the rest (an odd paisa goes to SGST). For an inter-state supply the whole tax is IGST.
 *
 * Place of supply: the clinic's state is the first two digits of the clinic GSTIN. The supply state is the one saved on the invoice
 * (copied from the patient's state when the invoice was created). Different states = inter-state (IGST); same state, or either one
 * unknown = intra-state (CGST + SGST). Invoices created before Phase 7 have no supply state, so they report as intra-state.
 */
class GstBreakdown
{
    public const INTRA = 'intra';

    public const INTER = 'inter';

    /** State code of the clinic from its GSTIN, or null when there is no (valid) GSTIN. */
    public static function stateFromGstin(?string $gstin): ?string
    {
        $code = substr((string) $gstin, 0, 2);

        return preg_match('/^\d{2}$/', $code) && isset(config('gst_states')[$code]) ? $code : null;
    }

    public static function clinicState(): ?string
    {
        return self::stateFromGstin((string) setting('hospital_gstin'));
    }

    public static function stateName(?string $code): string
    {
        return $code === null ? '—' : (config('gst_states')[$code] ?? $code);
    }

    public static function supplyType(?string $clinicState, ?string $supplyState): string
    {
        return $clinicState !== null && $supplyState !== null && $clinicState !== $supplyState ? self::INTER : self::INTRA;
    }

    /**
     * @return array{supply: string, place: ?string, place_name: string, rows: list<array<string, mixed>>, taxable: int, cgst: int, sgst: int, igst: int, tax: int, exempt: int}
     *                                                                                                                                                                           rows: one per (hsn, rate); money in integer paise
     */
    public function forInvoice(Invoice $invoice, ?string $clinicState = null): array
    {
        $clinicState ??= self::clinicState();
        $supply = self::supplyType($clinicState, $invoice->supply_state_code);
        $items = $invoice->items->map(fn ($i) => [
            'hsn' => $i->hsn_sac ?: $i->service?->hsn_sac,
            'rate' => (string) (float) $i->gst_percent,
            'taxable' => max(((int) $i->quantity) * to_paise($i->unit_price) - to_paise($i->discount_amount), 0),
            'tax' => to_paise($i->tax_amount),
        ])->all();

        $rows = $this->groups($items, to_paise($invoice->discount_amount), to_paise($invoice->tax_amount), $supply);
        $sum = fn (string $k) => array_sum(array_column($rows, $k));

        return [
            'supply' => $supply, 'place' => $invoice->supply_state_code ?? $clinicState, 'place_name' => self::stateName($invoice->supply_state_code ?? $clinicState),
            'rows' => $rows, 'taxable' => $sum('taxable'), 'cgst' => $sum('cgst'), 'sgst' => $sum('sgst'), 'igst' => $sum('igst'), 'tax' => $sum('tax'),
            'exempt' => array_sum(array_column(array_filter($rows, fn ($r) => (float) $r['rate'] === 0.0), 'taxable')),
        ];
    }

    /**
     * @param  list<array{hsn: ?string, rate: string, taxable: int, tax: int}>  $items  raw lines (paise), before the bill discount
     * @return list<array{hsn: ?string, rate: string, taxable: int, cgst: int, sgst: int, igst: int, tax: int}>
     */
    public function groups(array $items, int $discount, int $invoiceTax, string $supply): array
    {
        $rawTaxable = array_sum(array_column($items, 'taxable'));
        $net = self::allocate(max($rawTaxable - $discount, 0), array_column($items, 'taxable'));
        $tax = self::allocate($invoiceTax, array_column($items, 'tax'));

        $groups = [];
        foreach ($items as $i => $item) {
            $key = ($item['hsn'] ?? '').'|'.$item['rate'];
            $groups[$key] ??= ['hsn' => $item['hsn'] ?: null, 'rate' => $item['rate'], 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'tax' => 0];
            $groups[$key]['taxable'] += $net[$i];
            $groups[$key]['tax'] += $tax[$i];
        }
        foreach ($groups as &$g) {
            if ($supply === self::INTER) {
                $g['igst'] = $g['tax'];
            } else {
                $g['cgst'] = intdiv($g['tax'], 2);
                $g['sgst'] = $g['tax'] - $g['cgst'];
            }
        }

        return array_values($groups);
    }

    /**
     * Spread $total over the weights by the largest-remainder method (integers in, integers out, sum is exactly $total).
     * All weights zero: everything is zero.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $out = array_fill(0, count($weights), 0);
        if ($sum <= 0 || $total <= 0) {
            return $out;
        }

        $rema = [];
        foreach ($weights as $i => $w) {
            $product = bcmul((string) $total, (string) $w, 0);
            $out[$i] = (int) bcdiv($product, (string) $sum, 0);
            $rema[$i] = (int) bcmod($product, (string) $sum);
        }
        $left = $total - array_sum($out);
        arsort($rema);   // biggest remainder first; PHP's sort is stable so ties keep line order
        foreach (array_keys($rema) as $i) {
            if ($left-- <= 0) {
                break;
            }
            $out[$i]++;
        }

        return $out;
    }
}
