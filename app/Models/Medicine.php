<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of the clinic's prescribing catalogue (organization-wide). It is used to PRESCRIBE; it works whether or not the clinic has a
 * pharmacy. `inventory_item_id` optionally links it to a stock item (used only by dispensing, never by prescribing). A medicine is never deleted:
 * prescriptions refer to it, so it is deactivated instead.
 */
class Medicine extends Model
{
    use Auditable, BelongsToOrganization, TracksUser;

    protected $fillable = ['name', 'generic_name', 'brand_name', 'strength', 'dosage_form', 'route', 'manufacturer', 'unit', 'is_active', 'pack_size', 'selling_price', 'gst_percent', 'hsn_code'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'pack_size' => 'float', 'selling_price' => 'decimal:2', 'gst_percent' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        // The duplicate key follows the identifying fields, so editing a medicine cannot turn it into a copy of another.
        static::saving(function (Medicine $m) {
            $m->dedupe_key = self::dedupeKey($m->name, $m->strength, $m->dosage_form);
        });
    }

    /** Same name + strength + form (ignoring case and spacing) is the same medicine. */
    public static function dedupeKey(?string $name, ?string $strength, ?string $form): string
    {
        $norm = fn (?string $v) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $v)));

        return sha1($norm($name).'|'.$norm($strength).'|'.$norm($form));
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Text search over the names, strength and manufacturer (wildcards in the text are searched literally). */
    public function scopeSearch(Builder $q, string $term): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term)).'%';

        return $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)->orWhere('brand_name', 'like', $like)
            ->orWhere('strength', 'like', $like)->orWhere('manufacturer', 'like', $like));
    }

    /** "Paracetamol 500 mg · Tablet": what the doctor sees and what a prescription line keeps as its medicine name. */
    public function displayName(): string
    {
        $form = $this->dosage_form ? (config('prescribing.dosage_forms.'.$this->dosage_form) ?? $this->dosage_form) : null;

        return trim($this->name.($this->strength ? ' '.$this->strength : '').($form ? ' ('.$form.')' : ''));
    }

    public function auditLabel(): string
    {
        return $this->displayName();
    }
}
