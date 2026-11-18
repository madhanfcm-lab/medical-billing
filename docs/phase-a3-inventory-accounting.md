# A-3: Inventory accounting (PLAN section 6)

Design and numbers: `docs/transformation/PLAN.md` section 6 (the 6.1 worked example is the test oracle: `tests/Feature/InventoryAccountingTest.php`).

## What it does
- **Valuation** stays the moving weighted average per item and branch. Every outflow (usage, write-off, adjustment out, count short, purchase return, transfer out) goes through `InventoryStockService::applyOut`; the last unit takes all remaining value.
- **Purchase returns** (`InventoryPurchaseReturnService`): goods leave at the *current average*; supplier credit = quantity x purchase line cost; price difference = credit - carrying value (stored on the document, its items and the ledger row). Limits per line: received minus already returned, and stock on hand (always, even if negative stock is allowed). The supplier credit note number is information only (no accounts payable).
- **Usage reversal** (`InventoryStockService::reverseUsage`): a new `usage_reversal` row restores the original usage value into the same lot, linked by `reversal_of_id` (UNIQUE), once only, reason required, original row untouched.
- **Profit and loss**: the cash column is unchanged. The billed (accrual) column gets the "Inventory cost" block (consumed net of reversals, write-offs, count differences, minus the purchase-return price difference) from the ledger by `occurred_on` (`InventoryCostMetrics`); billed net = billed revenue - approved expenses - inventory cost. Memo lines: stock purchased, opening and closing stock value, purchase returns credit value. Shown on the P&L screen, the P&L report (screen, Excel, PDF) and the analytics card note.
- **Reconciliation report** (`inventory-reconciliation`, needs `reports.view` and `inventory.view`): per branch and for the clinic, any period; opening + receipts + additions + counts over + usage reversals + transfers - returns - consumption - write-offs - counts short = closing, checked against the stock table (rolled back to the period end); mismatches and the items that differ are flagged.
- **Expense category**: default "Dental materials" becomes "Clinical supplies (not tracked in stock)" (migration, exact name and slug, untouched defaults only); the expense form warns when it is chosen.
- `InventoryAlertService::summary()` for the dashboard now also returns `attention` (low + expired + expiring).

## Tables
`inventory_purchase_returns`, `inventory_purchase_return_items`; `inventory_movements` gains `return_id`, `credit_value`, `price_difference`, `reversal_of_id` (unique), and index `(organization_id, occurred_on, type)`. Migrations `2027_01_05_100001` to `100003`. Rolling back drops the new tables and columns: after real use restore a backup instead (PLAN 9b).

## Screens, routes, permissions
`/inventory/returns` (list, show), `/inventory/purchases/{purchase}/returns/create|store`, `POST /inventory/movements/{movement}/reverse`. Returns need `inventory.manage` (and a branch the person can work in, `InventoryPurchaseReturnPolicy`); viewing needs `inventory.view`; reversing needs `inventory.adjust`. Audited as `inventory_purchase_return`; movements are audited as before.

## Known limits
Supplier payments are not tracked. A purchase return is not editable or cancellable (record the correction as a stock adjustment). The recurring-expense form does not show the supplies warning.
