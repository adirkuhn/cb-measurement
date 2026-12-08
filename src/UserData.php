<?php

namespace CbMeasurement;

/**
 * Enhanced conversions: customer email/phone normalized per Google's rules and
 * SHA-256 hashed on the server, so plain personal data never reaches the page.
 */
final class UserData
{
    public static function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return '';
        }
        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
        }

        return $local . '@' . $domain;
    }

    /** E.164 (e.g. +31612345678) or '' when the number cannot be valid. */
    public static function normalizePhone(string $phone, string $callingCode): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone);
        $country = preg_replace('/\D+/', '', $callingCode);

        if ($digits === '') {
            return '';
        }
        if (str_starts_with($phone, '+')) {
            $e164 = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $e164 = substr($digits, 2);
        } else {
            $e164 = $country . ltrim($digits, '0');
        }

        return strlen($e164) >= 8 && strlen($e164) <= 15 ? '+' . $e164 : '';
    }

    public static function command(string $email, string $phone, string $callingCode): ?array
    {
        $data = [];
        $email = self::normalizeEmail($email);
        if ($email !== '') {
            $data['sha256_email_address'] = hash('sha256', $email);
        }
        $phone = self::normalizePhone($phone, $callingCode);
        if ($phone !== '') {
            $data['sha256_phone_number'] = hash('sha256', $phone);
        }

        return $data === [] ? null : ['set', 'user_data', $data];
    }
}
