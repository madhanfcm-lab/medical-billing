<?php

namespace App\Enums;

/** Why stock moved. The ledger row's quantity sign always matches direction(). */
enum InventoryMovementType: string
{
    case Receipt = 'receipt';              // goods received from a supplier (purchase)
    case Usage = 'usage';                  // consumed in treatment
    case AdjustmentIn = 'adjustment_in';   // stock added by hand (e.g. opening stock, a gift)
    case AdjustmentOut = 'adjustment_out'; // stock removed by hand
    case Damaged = 'damaged';
    case Expired = 'expired';
    case CorrectionIn = 'correction_in';   // a count found more than the books
    case CorrectionOut = 'correction_out'; // a count found less than the books
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case PurchaseReturn = 'purchase_return'; // goods sent back to the supplier, valued at the current moving average
    case UsageReversal = 'usage_reversal';   // a usage row undone: the stock comes back at the value it left with
    case Dispense = 'dispense';              // medicine handed to a patient against a finalized prescription (pharmacy dispensing)

    public function label(): string
    {
        return match ($this) {
            self::Receipt => __('Received'),
            self::Usage => __('Used'),
            self::AdjustmentIn => __('Stock added'),
            self::AdjustmentOut => __('Stock removed'),
            self::Damaged => __('Damaged'),
            self::Expired => __('Expired'),
            self::CorrectionIn => __('Correction (+)'),
            self::CorrectionOut => __('Correction (-)'),
            self::TransferIn => __('Transfer in'),
            self::TransferOut => __('Transfer out'),
            self::PurchaseReturn => __('Returned to supplier'),
            self::UsageReversal => __('Usage reversed'),
            self::Dispense => __('Dispensed'),
        };
    }

    /** +1 when stock comes in, -1 when it goes out. */
    public function direction(): int
    {
        return match ($this) {
            self::Receipt, self::AdjustmentIn, self::CorrectionIn, self::TransferIn, self::UsageReversal => 1,
            default => -1,
        };
    }

    public function badge(): string
    {
        return $this->direction() > 0 ? 'bg-success' : 'bg-danger';
    }

    /** Types a person can choose on the adjustment form. @return list<self> */
    public static function adjustments(): array
    {
        return [self::AdjustmentIn, self::AdjustmentOut, self::Damaged, self::Expired, self::CorrectionIn, self::CorrectionOut];
    }

    /** Damaged and expired write-offs may draw on expired lots; everything else only uses stock that is still good. */
    public function mayUseExpiredStock(): bool
    {
        return in_array($this, [self::Damaged, self::Expired, self::AdjustmentOut, self::CorrectionOut, self::PurchaseReturn], true);
    }

    /** Types that are a cost of stock used up ("Write-offs" on the profit and loss). @return list<self> */
    public static function writeOffs(): array
    {
        return [self::Damaged, self::Expired, self::AdjustmentOut];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
