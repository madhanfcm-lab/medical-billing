<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the audit trail. Used by the Auditable trait, so every save of an audited model is recorded
 * in the same transaction as the change itself: no change without a log line, no log line without a change.
 */
class ActivityLogger
{
    /** Housekeeping columns that are not worth a log line. */
    private const IGNORED = ['created_at', 'updated_at', 'created_by', 'updated_by', 'deleted_at', 'branch_id'];

    public function created(Model $model): void
    {
        $values = array_filter(
            array_diff_key($model->getAttributes(), array_flip(self::IGNORED)),
            fn ($v) => $v !== null,
        );
        $this->write($model, 'created', null, $this->safe($model, $values));
    }

    public function updated(Model $model): void
    {
        $changes = array_diff_key($model->getChanges(), array_flip(self::IGNORED), array_flip($this->ignoredBy($model)));
        if ($changes === []) {
            return;
        }

        $old = [];
        foreach (array_keys($changes) as $key) {
            $old[$key] = $model->getRawOriginal($key);
        }
        $this->write($model, $model->auditEvent($changes), $this->safe($model, $old), $this->safe($model, $changes));
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', null, null);
    }

    /** @return list<string> */
    private function ignoredBy(Model $model): array
    {
        return method_exists($model, 'auditIgnored') ? $model->auditIgnored() : [];
    }

    /** Secrets and long clinical text are recorded by field name only. @param  array<string, mixed>  $values @return array<string, mixed> */
    private function safe(Model $model, array $values): array
    {
        $values = array_diff_key($values, array_flip($this->ignoredBy($model)));
        foreach (method_exists($model, 'auditMasked') ? $model->auditMasked() : [] as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = '[not recorded]';
            }
        }

        return $values;
    }

    /** Also used directly by services for events that are not a plain model save (e.g. a salary structure's components changing). */
    public function write(Model $model, string $event, ?array $old, ?array $new): void
    {
        // A write with no signed-in context (a new clinic registering, the platform owner creating a customer) is stamped with the
        // first clinic: never put another clinic's record in that clinic's trail.
        $org = $model->getAttribute('organization_id');
        if ($org !== null && (int) $org !== (int) app(CurrentBranch::class)->organizationWriteId()) {
            return;
        }

        $alias = $model->getMorphClass();
        $label = $model->auditLabel();
        $type = ActivityLog::types()[$alias] ?? $alias;

        ActivityLog::create([
            'user_id' => Auth::id(),
            'event' => $event,
            'subject_type' => $alias,
            'subject_id' => $model->getKey(),
            'subject_label' => mb_substr($label, 0, 150),
            'description' => "{$type} {$label} {$event}",
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'impersonated_by' => request()->hasSession() ? request()->session()->get('impersonator_id') : null,
            'created_at' => now(),
        ]);
    }
}
