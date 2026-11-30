<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ConfirmationMode;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Appointment extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $guarded = ['id', 'booking_number', 'branch_id'];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'appointment_type' => AppointmentType::class,
            'confirmed_via' => ConfirmationMode::class,
            'appointment_date' => 'date:Y-m-d',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'consultation_started_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /**
     * The doctor is required, but a reference can be unusable: the doctor belongs to another clinic (the clinic filter hides them, which is
     * correct) or the row is gone. The page must not fail and must not reveal who it was, so the relation answers a placeholder named
     * "Doctor not available" (an empty, unsaved model: it carries nothing from the hidden record). A soft-deleted doctor still resolves normally.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed()->withDefault(fn (Doctor $doctor) => $doctor->forceFill(['name' => __('Doctor not available')]));
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function getStartsAtAttribute(): Carbon
    {
        return Carbon::parse($this->appointment_date->toDateString().' '.$this->appointment_time);
    }

    public function getEndsAtAttribute(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    /** "10:30 AM" */
    public function getTimeLabelAttribute(): string
    {
        return $this->starts_at->format('h:i A');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', AppointmentStatus::openValues());
    }

    public function scopeOnDate(Builder $q, string $date): Builder
    {
        return $q->whereDate('appointment_date', $date);
    }

    /** Booked but nobody has rung the patient yet, and the day has not passed. */
    public function scopeNeedsConfirmation(Builder $q): Builder
    {
        return $q->where('status', AppointmentStatus::Scheduled->value)->whereDate('appointment_date', '>=', today()->toDateString());
    }

    /** The patient has arrived and is waiting or with the doctor. */
    public function scopeArrived(Builder $q): Builder
    {
        return $q->whereIn('status', AppointmentStatus::arrivedValues());
    }

    /** Between two dates, inclusive. */
    public function scopeBetweenDates(Builder $q, string $from, string $to): Builder
    {
        return $q->whereDate('appointment_date', '>=', $from)->whereDate('appointment_date', '<=', $to);
    }

    /** Doctors only see their own appointments. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $user->hasRole('doctor') ? $q->where('appointments.doctor_id', $user->doctorProfile?->id ?? 0) : $q;
    }

    /** Still open and its day has passed: the patient did not come. */
    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->appointment_date->lt(today());
    }

    public function isWalkIn(): bool
    {
        return $this->source === 'walk_in';
    }

    /** Minutes the patient has been waiting since arriving (null when they are not waiting). */
    public function waitingMinutes(): ?int
    {
        if ($this->status !== AppointmentStatus::CheckedIn) {
            return null;
        }

        return (int) max(0, ($this->checked_in_at ?? $this->updated_at)->diffInMinutes(now()));
    }

    public function auditLabel(): string
    {
        return $this->booking_number;
    }

    /** @param  array<string, mixed>  $changes */
    public function auditEvent(array $changes): string
    {
        return match ($changes['status'] ?? null) {
            AppointmentStatus::Confirmed->value => 'confirmed',
            AppointmentStatus::Cancelled->value => 'cancelled',
            AppointmentStatus::CheckedIn->value => 'checked in',
            AppointmentStatus::InConsultation->value => 'consultation started',
            AppointmentStatus::Completed->value => 'completed',
            AppointmentStatus::NoShow->value => 'marked no-show',
            default => 'updated',
        };
    }
}
