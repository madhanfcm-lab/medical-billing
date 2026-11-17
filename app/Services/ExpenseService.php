<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use App\Support\CurrentBranch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * All expense business rules. Workflow: draft -> submitted -> approved | rejected; rejected goes back to editing.
 *  - Only draft and rejected entries can be edited or deleted. Submitted and approved entries are locked.
 *  - Only approved entries count in reports and the profit and loss (see ExpenseMetrics).
 *  - An approval can be reversed (back to draft, reason required); both steps are audited by the Auditable trait.
 * Every change runs in a transaction with the row locked, so two people cannot approve and edit at the same moment.
 * Who is ALLOWED to do a step is decided by ExpensePolicy; this class guards that the step is valid for the current state.
 */
class ExpenseService
{
    public const DISK = 'local';   // private disk (storage/app/private): receipts are never publicly reachable

    public const ACTION_DRAFT = 'draft';

    public const ACTION_SUBMIT = 'submit';

    public const ACTION_APPROVE = 'approve';

    /**
     * @param  array<string, mixed>  $data  validated fields (category, date, amount, method, payee, reference, description)
     */
    public function create(array $data, ?UploadedFile $receipt = null, string $action = self::ACTION_DRAFT, ?User $actor = null): Expense
    {
        $path = null;
        try {
            return DB::transaction(function () use ($data, $receipt, $action, $actor, &$path) {
                $expense = new Expense($data);
                $expense->status = ExpenseStatus::Draft;
                if ($receipt) {
                    $path = $this->storeReceipt($expense, $receipt);
                }
                $expense->save();

                return $this->applyAction($expense, $action, $actor);
            });
        } catch (\Throwable $e) {
            $this->discardFile($path);   // the row was rolled back: do not leave an orphan file behind
            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(Expense $expense, array $data, ?UploadedFile $receipt = null, bool $removeReceipt = false, string $action = self::ACTION_DRAFT, ?User $actor = null): Expense
    {
        $newPath = null;
        $oldPath = null;
        try {
            $expense = DB::transaction(function () use ($expense, $data, $receipt, $removeReceipt, $action, $actor, &$newPath, &$oldPath) {
                $expense = $this->lock($expense);
                $this->mustBeEditable($expense, 'edited');
                $expense->fill($data);
                if ($receipt) {
                    $oldPath = $expense->receipt_path;
                    $newPath = $this->storeReceipt($expense, $receipt);
                } elseif ($removeReceipt && $expense->hasReceipt()) {
                    $oldPath = $expense->receipt_path;
                    $expense->forceFill(['receipt_path' => null, 'receipt_name' => null, 'receipt_mime' => null, 'receipt_size' => null]);
                }
                $expense->save();

                return $this->applyAction($expense, $action, $actor);
            });
        } catch (\Throwable $e) {
            $this->discardFile($newPath);
            throw $e;
        }
        $this->discardFile($oldPath);   // only after the change is committed

        return $expense;
    }

    public function submit(Expense $expense, User $actor): Expense
    {
        return DB::transaction(function () use ($expense, $actor) {
            $expense = $this->lock($expense);
            $this->mustBeEditable($expense, 'submitted');

            return $this->markSubmitted($expense, $actor);
        });
    }

    public function approve(Expense $expense, User $actor): Expense
    {
        return DB::transaction(function () use ($expense, $actor) {
            $expense = $this->lock($expense);

            return $this->markApproved($expense, $actor);
        });
    }

    public function reject(Expense $expense, User $actor, string $note): Expense
    {
        return DB::transaction(function () use ($expense, $actor, $note) {
            $expense = $this->lock($expense);
            $this->mustBe($expense, ExpenseStatus::Submitted, 'rejected');
            $expense->forceFill(['status' => ExpenseStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note])->save();

            return $expense;
        });
    }

    /** Take an approved expense back to draft (it stops counting in every report until approved again). */
    public function reverseApproval(Expense $expense, User $actor, string $note): Expense
    {
        return DB::transaction(function () use ($expense, $actor, $note) {
            $expense = $this->lock($expense);
            $this->mustBe($expense, ExpenseStatus::Approved, 'reversed');
            $expense->forceFill(['status' => ExpenseStatus::Draft, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note])->save();

            return $expense;
        });
    }

    /** Soft delete, only for entries that never counted (draft or rejected). The audit log keeps the history. */
    public function delete(Expense $expense): void
    {
        DB::transaction(function () use ($expense) {
            $expense = $this->lock($expense);
            $this->mustBeEditable($expense, 'deleted');
            $expense->delete();
        });
    }

    // --- receipts ---------------------------------------------------------------------------------------------

    /** Store on the private disk under a random name and record its details on the expense (not yet saved). */
    private function storeReceipt(Expense $expense, UploadedFile $file): string
    {
        $org = $expense->organization_id ?? app(CurrentBranch::class)->organizationWriteId();
        $path = Storage::disk(self::DISK)->putFile('expense-receipts/'.$org, $file);
        if ($path === false) {
            throw ValidationException::withMessages(['receipt' => __('The receipt could not be saved. Please try again.')]);
        }
        $expense->forceFill([
            'receipt_path' => $path,
            'receipt_name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', basename((string) $file->getClientOriginalName())), 0, 150),
            'receipt_mime' => $file->getMimeType(),
            'receipt_size' => $file->getSize(),
        ]);

        return $path;
    }

    private function discardFile(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    // --- workflow helpers -------------------------------------------------------------------------------------

    private function applyAction(Expense $expense, string $action, ?User $actor): Expense
    {
        if ($action === self::ACTION_DRAFT || $actor === null) {
            return $expense;
        }
        $expense = $this->markSubmitted($expense, $actor);

        return $action === self::ACTION_APPROVE ? $this->markApproved($expense, $actor) : $expense;
    }

    private function markSubmitted(Expense $expense, User $actor): Expense
    {
        $expense->forceFill([
            'status' => ExpenseStatus::Submitted, 'submitted_by' => $actor->id, 'submitted_at' => now(),
            'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
        ])->save();

        return $expense;
    }

    private function markApproved(Expense $expense, User $actor): Expense
    {
        $this->mustBe($expense, ExpenseStatus::Submitted, 'approved');
        $expense->forceFill(['status' => ExpenseStatus::Approved, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => null])->save();

        return $expense;
    }

    private function lock(Expense $expense): Expense
    {
        return Expense::query()->lockForUpdate()->findOrFail($expense->getKey());
    }

    private function mustBeEditable(Expense $expense, string $verb): void
    {
        if (! $expense->status->isEditable()) {
            throw ValidationException::withMessages(['status' => 'A '.$expense->status->label().' expense cannot be '.$verb.'.']);
        }
    }

    private function mustBe(Expense $expense, ExpenseStatus $status, string $verb): void
    {
        if ($expense->status !== $status) {
            throw ValidationException::withMessages(['status' => 'Only a '.$status->label().' expense can be '.$verb.'; this one is '.$expense->status->label().'.']);
        }
    }
}
