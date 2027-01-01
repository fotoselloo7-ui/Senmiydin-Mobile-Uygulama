<?php

namespace App\Administration;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Outgoing mail (SMTP) settings managed in the admin panel. The whole record is stored encrypted under one key that
 * Settings::all() never returns, so the password cannot reach a public page, the app config or the audit log.
 * Until an administrator saves something, the values of the server's .env keep working.
 */
final class MailSettings
{
    public const KEY = 'smtp';

    /** ssl = implicit TLS (465), tls = STARTTLS that must succeed (587). Plain text is not offered. */
    public const ENCRYPTION = ['ssl' => 'SSL/TLS (465)', 'tls' => 'STARTTLS (587)'];

    /** Everything the form shows; the password is only reported as present or absent. */
    public function visible(): array
    {
        $values = $this->values();
        $values['has_password'] = filled($values['password']);
        unset($values['password']);

        return $values;
    }

    public function save(array $values): void
    {
        if (blank($values['password'] ?? null)) {
            $values['password'] = $this->values()['password'];
        }
        DB::table('system_settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode(Crypt::encryptString(json_encode($values, JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    /** Puts the saved values into Laravel's mail configuration; called whenever the mailer is resolved. */
    public function apply(): void
    {
        if (! $stored = $this->stored()) {
            return;
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp', 'url' => null,
                'scheme' => $stored['encryption'] === 'ssl' ? 'smtps' : 'smtp',
                'require_tls' => $stored['encryption'] === 'tls',
                'host' => $stored['host'], 'port' => $stored['port'],
                'username' => $stored['username'], 'password' => $stored['password'],
                'timeout' => 15, 'local_domain' => config('mail.mailers.smtp.local_domain'),
            ],
            'mail.from' => ['address' => $stored['from_address'], 'name' => $stored['from_name']],
        ]);
    }

    /** Error text for the administrator with the password (plain or base64) blanked out. */
    public function sanitize(string $message): string
    {
        $values = $this->values();
        $secrets = array_filter([$values['password'], base64_encode((string) $values['password']),
            base64_encode("\0".$values['username']."\0".$values['password'])]);

        return \Illuminate\Support\Str::limit(trim(str_replace($secrets, '•••', $message)), 400);
    }

    private function values(): array
    {
        $smtp = config('mail.mailers.smtp');
        $port = (int) ($smtp['port'] ?? 465);

        return $this->stored() ?? [
            'host' => $smtp['host'] ?? '', 'port' => $port,
            'encryption' => ($smtp['scheme'] ?? null) === 'smtps' || $port === 465 ? 'ssl' : 'tls',
            'username' => $smtp['username'] ?? '', 'password' => $smtp['password'] ?? null,
            'from_address' => config('mail.from.address'), 'from_name' => config('mail.from.name'),
        ];
    }

    private function stored(): ?array
    {
        try {
            $value = DB::table('system_settings')->where('key', self::KEY)->value('value');

            return $value === null ? null
                : json_decode(Crypt::decryptString(json_decode($value, true)), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            // No table yet (first migration) or a changed APP_KEY: fall back to the .env values instead of failing.
            logger()->warning('Saved SMTP settings could not be read.', ['error' => $error::class]);

            return null;
        }
    }
}
