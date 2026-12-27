<?php

namespace App\Models;

use App\Actions\AccessMatrix;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    public function accessRole(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'role', 'key');
    }

    public function workflowRole(): string
    {
        return $this->accessRole?->profile ?? 'none';
    }

    public function canViewLeadFollowUps(): bool
    {
        return in_array($this->workflowRole(), ['rep', 'manager', 'gm', 'ceo'], true)
            && $this->can('trips.leads.view')
            && $this->can('trips.file.view');
    }

    public function usesB2bStaffPortal(): bool
    {
        return in_array($this->workflowRole(), AccessRole::B2B_STAFF_PROFILES, true);
    }

    public function accessPermissions(): array
    {
        $role = $this->accessRole;
        if (! $this->active || ! $role) {
            return [];
        }

        $grants = AccessMatrix::grants($role);

        return [...$grants, ...($role->matrix_permissions === null
            ? ($role->read_only ? array_values(array_intersect($role->permissions, ['seeCost', 'seePlan', 'seeAcc'])) : $role->permissions)
            : AccessMatrix::legacyAliases($grants))];
    }

    protected $attributes = ['role' => 'rep', 'active' => true];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
