<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, BelongsToOrganization, HasFactory, Notifiable, SoftDeletes;
    use HasRoles {
        hasPermissionTo as private sharedRolePermissionCheck;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /**
     * The shared role decides by default; a clinic's own adjustments to that role (Settings → Roles & access) are applied on top. Every check in the
     * application (menu, buttons, routes, policies) ends here, so one rule governs all of them.
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        $name = $permission instanceof \Spatie\Permission\Contracts\Permission ? $permission->name : (is_string($permission) ? $permission : null);
        if ($name !== null) {
            $override = app(\App\Services\RolePermissionService::class)->decide($this, $name);
            if ($override !== null) {
                return $override;
            }
        }

        return $this->sharedRolePermissionCheck($permission, $guardName);
    }

    public function auditLabel(): string
    {
        return $this->name.' <'.$this->email.'>';
    }

    /** The remember-me token changes on every sign-in/out: not worth a line, and a secret. */
    public function auditIgnored(): array
    {
        return ['remember_token', 'last_login_at'];
    }

    /** The password is never recorded: only that it changed. */
    public function auditMasked(): array
    {
        return ['password'];
    }

    public function auditEvent(array $changes): string
    {
        if (array_key_exists('is_active', $changes)) {
            return $changes['is_active'] ? 'activated' : 'deactivated';
        }

        return array_key_exists('password', $changes) && count($changes) === 1 ? 'password changed' : 'updated';
    }

    /** This login's staff record (attendance, salary), if they are on the staff list. */
    public function employee(): HasOne
    {
        // Whichever branch the staff record is in: a login is one person, however many branches are open.
        return $this->hasOne(Employee::class)->withoutGlobalScope('branch');
    }

    /** Logins that are not on the staff list in any branch yet. */
    public function scopeWithoutStaffRecord(Builder $q): Builder
    {
        return $q->whereNotIn('users.id', Employee::withoutGlobalScopes()->whereNotNull('user_id')->select('user_id'));
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    /** The platform owner's login belongs to no customer. */
    public function belongsToNoOrganization(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->orderBy('branches.name');
    }

    /** Active branches this person may work in: admins see every branch, everyone else only the ones assigned to them. */
    public function accessibleBranches(): Collection
    {
        $query = $this->hasRole(Role::Admin->value) ? Branch::query()->where('branches.organization_id', $this->organization_id) : $this->branches();

        if ($this->organization_id !== null) {
            $query->where('branches.organization_id', $this->organization_id);   // a stray branch_user row to another clinic's branch grants nothing
        }

        return $query->where('branches.is_active', true)->orderBy('branches.name')->get();
    }

    public function getRoleNameAttribute(): ?string
    {
        return $this->roles->first()?->name;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
