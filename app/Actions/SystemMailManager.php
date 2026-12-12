<?php

namespace App\Actions;

use App\Models\SystemSetting;
use Illuminate\Contracts\Mail\Mailer as MailerContract;
use Illuminate\Mail\MailManager;

class SystemMailManager extends MailManager
{
    public function mailer(mixed $name = null): MailerContract
    {
        if ($name !== null && $name !== 'system') {
            return parent::mailer($name);
        }

        $settings = SystemSetting::current()->mail_settings;
        if (! ($settings['enabled'] ?? false)) {
            return parent::mailer();
        }

        $mailer = $this->build([
            'name' => 'system',
            'transport' => 'smtp',
            'scheme' => $settings['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $settings['host'],
            'port' => $settings['port'],
            'username' => $settings['username'] ?: null,
            'password' => $settings['password'] ?: null,
            'auto_tls' => $settings['encryption'] !== 'none',
            'require_tls' => $settings['encryption'] === 'tls',
            'timeout' => 15,
        ]);
        $mailer->alwaysFrom($settings['from_address'], $settings['from_name']);

        return $mailer;
    }
}
