# Phase 5: Inventory and Consumable Management

Supplies, dental materials and consumables for the clinic. This is **not a pharmacy** (no prescriptions, no drug schedules, no patient dispensing). It follows `docs/MODULE_CONTRACT.md`: everything plugs in through drop-in files.

## What it does

| Area | Screen (route) | Permission |
| --- | --- | --- |
| Overview with counts, low stock, expiry, latest movements | `inventory.index` (`/inventory`) | `inventory.view` |
| Items (code/SKU, unit, category, minimum level, usual cost, batch and expiry tracking) | `inventory.items.*` | view: `inventory.view`; add/edit/delete: `inventory.manage` |
| Categories | `inventory.categories.*` | `inventory.manage` |
| Suppliers | `inventory.suppliers.*` | `suppliers.manage` |
| Purchase entries and receiving | `inventory.purchases.*` | view: `inventory.view`; create/receive/cancel: `inventory.manage` |
| Stock usage (several items at once) | `inventory.usage.create/store` | `inventory.manage` |
| Adjustments: add, remove, damaged, expired, correction (+/-), always with a reason | `inventory.adjustments.create/store` | `inventory.adjust` |
| Transfers between branches | `inventory.transfers.*` | view: `inventory.view`; create: `inventory.manage` |
| Movement history (the ledger) | `inventory.movements.index` | `inventory.view` |
| Alerts: low stock, expired, expiring soon | `inventory.alerts` | `inventory.view` |
| Valuation | `inventory.valuation` | `inventory.view` |
| Stock settings (allow negative stock, expiry warning days) | `inventory.settings.*` | `inventory.adjust` |
| Reports (Excel and PDF through the Reports page) | `reports/inventory-*` | `reports.view` (admin) |

Roles: admin gets everything; receptionist gets `inventory.view` and `inventory.manage` (day-to-day purchases, usage, transfers, but no adjustments, no suppliers, no settings); doctor gets `inventory.view`. Defined in `database/seeders/permissions/inventory.php`.

## Design decisions

**Shared vs per branch.** Items, categories and suppliers belong to the *organization* (like services and doctors: one catalogue, one supplier list). **Stock is per branch**: `inventory_stocks`, `inventory_batches`, `inventory_movements` and `inventory_purchases` carry `branch_id` and use the `BelongsToBranch` scope. A transfer touches two branches, so it belongs to the organization and is visible to people who can work in either branch (`InventoryTransferPolicy`, plus an `involving()` filter on the list).

**"All branches" mode.** The branch global scope shows the whole organization in this mode, so the inventory screens add `InventoryScope::branchIds()` on top: only branches the signed-in person may use. New records made in this mode go to their home branch, as everywhere else in the app.

**Ledger, balances and locking.**
- `inventory_movements` is an append-only ledger. The model throws on `update` and `delete`; a mistake is fixed with a correction row. Each row carries signed `quantity`, `unit_cost`, signed `value_change`, `balance_after`, the type, the reason, the user, the date, and the purchase/transfer it came from.
- `inventory_stocks` caches the balance per (branch, item): `quantity` and `value`. It is only written by `InventoryStockService`, in the same transaction as the ledger row, and always equals the sum of the movements (tests assert this after mixed workloads).
- Every operation runs in `DB::transaction` and first locks the stock rows with `lockForUpdate()` (`InventoryStockService::lockStock`, `lockAll`), in a fixed order (item id, then branch id) so concurrent operations queue instead of deadlocking. The balance is read **after** the lock, never before. Lots (batches) are locked the same way.
- **Negative stock is refused** with a clear message unless the clinic switches on *Allow stock to go below zero* in Stock settings (setting `inventory_allow_negative_stock`, per organization). A refused operation records nothing, for any line (all or nothing).
- Quantities are integer thousandths in code (`App\Support\InventoryQty`) and `decimal(x,3)` in the database; money is integer paise and `decimal(x,2)`. No floats touch stock or value. Input is capped (quantity 999,999.999; cost 9,999,999.99) so quantity x cost stays inside a 64-bit integer.

**Valuation method: moving weighted average cost, per item per branch.**
- A receipt adds `quantity` and `quantity x unit cost` (before tax) to the stock's quantity and value.
- A removal takes `quantity x (value / quantity on hand)` out of the value. A removal that empties the shelf takes *all* the remaining value, so no paisa is ever left over or lost to rounding.
- If negative stock is allowed and a removal exceeds what is on hand, the part beyond the shelf is valued at the item's usual cost.
- A transfer moves the exact value out of the sending branch into the receiving branch (same paise, no re-rounding), so the organization's total value is unchanged by a transfer.
- Stock value = sum of `inventory_stocks.value`. Average cost = value / quantity. The valuation page and the *Stock and Valuation* report show both. Purchase tax is stored on the purchase but is not part of stock value.

**Batches and expiry.** Per item you can track by batch number and/or expiry date (`track_batches`, `track_expiry`). Receipts of such items require the data and open (or add to) a lot per (branch, batch no., expiry). Removals take lots earliest-expiry-first (lots with no expiry last); a specific lot can be chosen on the adjustment form. **Expired lots are never used** for usage or transfers; they can only be written off (Expired, Damaged, Stock removed, Correction -). A transfer carries batch number and expiry to the receiving branch. Once an item has any stock history its two tracking switches are fixed (so lots and ledger can never disagree).

**Transfers.** Two linked ledger rows per item and lot (`transfer_out` at the sender, `transfer_in` at the receiver, the latter pointing at the former through `related_movement_id`, both with `transfer_id`) inside one transaction. Both branches must be branches the person can work in and belong to the same organization. Arrival is immediate (no "in transit" state). If any line fails, nothing is recorded and the transfer number is not consumed.

**Purchases.** A purchase is saved as *Awaiting delivery* (no stock) or received straight away. Receiving is done once only (the purchase row is locked and re-checked), puts every line into the branch's stock and sets `received_on`/`received_by`. A purchase awaiting delivery can be cancelled with a reason; a received purchase cannot (its stock is in the ledger): correct it with an adjustment. Lines cannot be edited after saving (cancel and re-enter). Whole-purchase receiving only; no partial receipts. Purchases are kept self-contained (supplier, number, invoice no., date, subtotal, tax, total) so Phase 6 can link them to expenses by adding an `expense_id` column on `inventory_purchases`.

**Audit.** `Auditable` is on items, suppliers, purchases, transfers and every movement (types registered in `config/audit_modules/inventory.php`: `inventory_item`, `inventory_supplier`, `inventory_purchase`, `inventory_transfer`, `inventory_movement`). Movements additionally record the user on the row itself.

## Database

Migrations `2026_12_05_100001` to `100004` (additive only):

| Table | Purpose |
| --- | --- |
| `inventory_categories`, `inventory_suppliers`, `inventory_items` | Organization-wide catalogue (soft deletes, `created_by`/`updated_by`). Items: `sku` (unique per organization in the request rules), `unit`, `min_stock`, `cost_price`, `track_batches`, `track_expiry`. |
| `inventory_stocks` | Cached quantity and value per (branch, item); unique `(branch_id, item_id)`. |
| `inventory_batches` | Lots per (branch, item): `batch_no`, `expiry_date`, `quantity`. Indexed by branch/item/batch and branch/expiry. |
| `inventory_purchases`, `inventory_purchase_items` | Purchase entries; unique `(organization_id, purchase_number)` (`PUR-YYYY-NNNNN`). |
| `inventory_transfers`, `inventory_transfer_items` | Transfers; unique `(organization_id, transfer_number)` (`TRF-YYYY-NNNNN`). |
| `inventory_movements` | The ledger. Indexed by branch/item/id, branch/date, type, related movement. Foreign keys are `restrict` so history can never be orphaned or cascaded away. |

Numbers come from the existing `NumberGenerator` (gap-free, locked). The `PUR`/`TRF` prefixes can be overridden with the settings `inventory_purchase_prefix` and `inventory_transfer_prefix` (no screen for it).

## Code map

- Models: `InventoryCategory`, `InventoryItem`, `InventorySupplier`, `InventoryStock`, `InventoryBatch`, `InventoryMovement`, `InventoryPurchase`, `InventoryPurchaseItem`, `InventoryTransfer`, `InventoryTransferItem`.
- Enums: `InventoryMovementType` (receipt, usage, adjustment_in/out, damaged, expired, correction_in/out, transfer_in/out), `InventoryPurchaseStatus`.
- Services: `InventoryStockService` (the engine: usage, adjust, applyIn/applyOut, locking), `InventoryPurchaseService`, `InventoryTransferService`, `InventoryAlertService` (low stock, expiry, valuation, summary). Support: `InventoryQty`, `InventoryScope`.
- Controllers: `InventoryOverviewController`, `InventoryItemController`, `InventoryCategoryController`, `InventorySupplierController`, `InventoryPurchaseController`, `InventoryStockController` (usage, adjustments, movements), `InventoryTransferController`, `InventorySettingsController`.
- Requests (`app/Http/Requests/Inventory/`): `ItemRequest`, `CategoryRequest`, `SupplierRequest`, `PurchaseRequest`, `UsageRequest`, `AdjustmentRequest`, `TransferRequest`, `CancelPurchaseRequest`, `SettingsRequest`, trait `InventoryLineRules`.
- Policy: `InventoryTransferPolicy` (auto-discovered).
- Reports (`config/report_modules/inventory.php`): Stock and Valuation, Low Stock, Expired and Expiring Stock, Stock Movements (period + type), Purchases (period + status).
- Drop-ins: `routes/modules/inventory.php`, `config/nav/inventory.php` (an "Inventory" menu group), `database/seeders/permissions/inventory.php`, `config/audit_modules/inventory.php`, `public/css/modules/inventory.css`, `public/js/modules/inventory.js`.
- Views: `resources/views/inventory/` (overview, items, categories, suppliers, purchases, usage, adjustment, movements, transfers, alerts, valuation, settings, partials for the line editor).

## Setup

1. `php artisan migrate`
2. `php artisan db:seed --class=RolesAndPermissionsSeeder` (adds the four permissions and the role grants; safe to re-run).
3. Optional: *Inventory > Stock settings* to allow negative stock (default off) and set the expiry warning window (default 30 days).
4. Add categories and items, then record opening stock with a purchase or an *Stock added* adjustment (reason "Opening stock").

No scheduled commands are needed: alerts are computed live.

## Tests

`tests/Feature/InventoryStockTest.php` (engine: receiving, usage, valuation maths, adjustments, append-only ledger, transfers, batches and expiry, alerts, lock and guard checks) and `tests/Feature/InventoryAccessTest.php` (screens, validation, role matrix, organization isolation, branch isolation, transfer visibility, reports).

## Known limits

- **Concurrency is not proven by the PHPUnit suite.** SQLite ignores row locks (its query grammar emits no `FOR UPDATE`). The tests prove the guard logic (the balance is re-read under the lock, a stale copy cannot overdraw), that the lock calls exist on the right rows and that every writer runs in a transaction. Real mutual exclusion needs a MySQL run with two parallel requests.
- No partial receiving, no purchase editing, no purchase returns, no "in transit" transfers, no stock counts/stocktake screen (use correction adjustments), no barcode scanning.
- In the items list, "Low" in "All branches" mode compares the combined stock with the minimum; the Alerts page and reports evaluate each branch separately (the exact rule).
- Items cannot be hard-deleted once they have movements (mark inactive instead).
- Suppliers have no balances or payments (Phase 6 will link purchases to expenses).
