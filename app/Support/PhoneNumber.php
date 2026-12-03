<?php

namespace App\Support;

/**
 * Myanmar phone numbers as one comparable form: digits only, with an international +95 / 95 read
 * as the leading 0 ("+95 9 400 111 222" and "09 400 111 222" are both 09400111222). Used for phone
 * logins (users.login_phone) and for matching guardians by phone.
 */
class PhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '95') && strlen($digits) >= 9) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /** Good enough to be a login: a leading 0 and 7 to 11 more digits after normalising. */
    public static function isValidLogin(?string $phone): bool
    {
        $n = self::normalize($phone);

        return $n !== null && preg_match('/^0\d{7,11}$/', $n) === 1;
    }

    /** Looks like a phone number rather than an e-mail address (the sign-in field takes either). */
    public static function looksLikePhone(string $value): bool
    {
        return ! str_contains($value, '@') && preg_match('/^\+?[\d\s\-().]{6,}$/', trim($value)) === 1;
    }
}
