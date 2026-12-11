<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Rechaza correos temporales o desechables, que suelen usarse para crear cuentas basura.
 * La lista es local (no consulta servicios externos) y cubre los proveedores más comunes.
 */
class NotDisposableEmail implements ValidationRule
{
    /** @var list<string> */
    public const DOMAINS = [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me',
        'burnermail.io', 'byom.de', 'discard.email', 'dispostable.com', 'dropmail.me',
        'emailondeck.com', 'fakeinbox.com', 'fakemail.net', 'getairmail.com', 'getnada.com',
        'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net',
        'guerrillamail.org', 'guerrillamailblock.com', 'harakirimail.com', 'inboxbear.com', 'incognitomail.org',
        'jetable.org', 'mail.tm', 'mail-temp.com', 'mailcatch.com', 'maildrop.cc',
        'mailinator.com', 'mailinator.net', 'mailnesia.com', 'mailpoof.com', 'mintemail.com',
        'mohmal.com', 'moakt.com', 'mytemp.email', 'nada.email', 'sharklasers.com',
        'spam4.me', 'spambox.us', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org',
        'tempail.com', 'tempinbox.com', 'tempmail.com', 'tempmail.dev', 'tempmail.net',
        'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'tmail.ws', 'tmpmail.net',
        'tmpmail.org', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'yopmail.com',
        'yopmail.fr', 'yopmail.net', 'emailfake.com', 'fexbox.org', 'grr.la',
        'mailsac.com', 'luxusmail.org', 'minuteinbox.com', 'emltmp.com', 'tmpbox.net',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = Str::lower(Str::afterLast((string) $value, '@'));

        if (in_array($domain, self::DOMAINS, true)) {
            $fail('No se permiten correos temporales. Usa tu correo personal o el de tu empresa.');
        }
    }
}
