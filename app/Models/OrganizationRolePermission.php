<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One clinic's difference from a shared role's default permissions. Deliberately NOT scoped by the signed-in clinic: it is read while a person is
 * being authorized, before any clinic is "current", so every query names the organization explicitly (see RolePermissionService).
 */
class OrganizationRolePermission extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }
}
