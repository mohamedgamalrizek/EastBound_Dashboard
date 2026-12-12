<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use HasFactory;

    protected $hidden = ['lead_api_key', 'lead_api_key_hash', 'mail_settings'];

    protected function casts(): array
    {
        return ['values' => 'array', 'mail_settings' => 'encrypted:array', 'lead_api_key' => 'encrypted', 'lead_api_rotated_at' => 'datetime'];
    }

    public static function mailDefaults(): array
    {
        return ['enabled' => false, 'host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'from_address' => '', 'from_name' => ''];
    }

    public function publicMailSettings(): array
    {
        return [...static::mailDefaults(), ...array_map(fn (mixed $value): mixed => $value ?? '', array_intersect_key($this->mail_settings ?? [], static::mailDefaults())), 'has_password' => ! empty($this->mail_settings['password']), 'version' => $this->mail_settings_version];
    }

    public static function defaults(): array
    {
        return [
            'system_name' => 'FLOW', 'app_title' => 'FLOW Travel & Tours', 'tagline' => 'Travel & Tours',
            'company_name' => 'FLOW Travel & Tours', 'company_email' => '', 'company_phone' => '', 'company_website' => '', 'company_address' => '', 'tax_number' => '',
            'document_footer' => '', 'login_heading' => 'Every journey. One connected team.', 'login_description' => 'Sales · Reservations · Accounting · Partners',
            'login_help' => 'Need an account? Contact your administrator.', 'support_email' => '', 'announcement' => '',
            'booking_notice_days' => 7, 'sla_minutes' => 45,
        ];
    }

    public static function current(): self
    {
        return static::findOrFail(1);
    }

    public function resolved(): array
    {
        return array_map(fn (mixed $value): mixed => $value ?? '', [...static::defaults(), ...($this->values ?? [])]);
    }

    public function shared(bool $authenticated): array
    {
        $values = $this->resolved();
        if (! $authenticated) {
            $values = array_intersect_key($values, array_flip(['system_name', 'app_title', 'tagline', 'login_heading', 'login_description', 'login_help', 'support_email']));
        }

        return [...$values, 'logo_url' => $this->logo_path ? route('system-settings.asset', ['asset' => 'logo', 'v' => $this->version], false) : null, 'favicon_url' => $this->favicon_path ? route('system-settings.asset', ['asset' => 'favicon', 'v' => $this->version], false) : null];
    }
}
