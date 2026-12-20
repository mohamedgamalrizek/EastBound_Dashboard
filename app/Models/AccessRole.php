<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccessRole extends Model
{
    use HasFactory;

    public const B2B_STAFF_PROFILES = ['b2bmanager', 'b2bsales'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'matrix_permissions' => 'array', 'read_only' => 'boolean', 'system' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'key');
    }

    public static function keysFor(string|array $profiles): array
    {
        return static::whereIn('profile', (array) $profiles)->pluck('key')->all();
    }

    public static function labels(): array
    {
        return static::orderBy('name')->pluck('name', 'key')->all();
    }
}
