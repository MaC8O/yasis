<?php

namespace App\Support;

/**
 * Is real mail set up on this server? Only then does ISMS send setup invites, reset links and
 * other e-mail that must reach a person. With the log or array mailer (this PC, staging before its
 * mailbox, tests) or an SMTP mailer missing any of its settings, nothing with a link is sent, so
 * no working link can end up in laravel.log. The settings come from .env only (config/mail.php).
 */
class MailSetup
{
    public const PLACEHOLDER_FROM = 'hello@example.com';

    public static function configured(): bool
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array', ''], true)) {
            return false;
        }

        $from = (string) config('mail.from.address');
        if ($from === '' || strcasecmp($from, self::PLACEHOLDER_FROM) === 0) {
            return false;
        }

        if (config("mail.mailers.{$mailer}.transport") === 'smtp') {
            foreach (['host', 'port', 'username', 'password'] as $key) {
                if (blank(config("mail.mailers.{$mailer}.{$key}"))) {
                    return false;
                }
            }
        }

        return true;
    }

    /** What the Admin's mail test page shows: never the user name or password. */
    public static function summary(): array
    {
        $mailer = (string) config('mail.default');
        $settings = config("mail.mailers.{$mailer}", []);

        return [
            'mailer' => $mailer,
            'transport' => $settings['transport'] ?? $mailer,
            'host' => $settings['host'] ?? null,
            'port' => $settings['port'] ?? null,
            'encryption' => ($settings['scheme'] ?? null) === 'smtps' ? 'SSL (SMTPS)' : (($settings['transport'] ?? null) === 'smtp' ? 'STARTTLS when offered' : '—'),
            'from' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'username_set' => filled($settings['username'] ?? null),
            'password_set' => filled($settings['password'] ?? null),
            'configured' => self::configured(),
        ];
    }

    /** The sentence shown wherever an invite or reset link would have been e-mailed. */
    public static function notSetUpMessage(): string
    {
        return "Email isn't set up yet, so no link was e-mailed. Issue a reset code to let them set a password.";
    }
}
