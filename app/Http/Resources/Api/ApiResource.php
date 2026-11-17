<?php

namespace App\Http\Resources\Api;

use BackedEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base of every API resource. Resources list their fields explicitly (never the whole model), so a new column
 * such as organization_id, created_by or a password hash can never leak by accident.
 */
abstract class ApiResource extends JsonResource
{
    /** @return array{value: string, label: string}|null */
    protected static function enum(?BackedEnum $enum): ?array
    {
        return $enum === null ? null : ['value' => $enum->value, 'label' => method_exists($enum, 'label') ? $enum->label() : (string) $enum->value];
    }
}
