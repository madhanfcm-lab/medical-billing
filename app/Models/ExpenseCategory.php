<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An expense heading (Rent, Electricity ...). Shared by every branch of the clinic. Never deleted, only deactivated. */
class ExpenseCategory extends Model
{
    use Auditable, BelongsToOrganization, TracksUser;

    protected $fillable = ['name', 'slug', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function auditEvent(array $changes): string
    {
        return array_key_exists('is_active', $changes) ? ($this->is_active ? 'reactivated' : 'deactivated') : 'updated';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expense_categories.is_active', true);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
