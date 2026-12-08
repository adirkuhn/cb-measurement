<?php

namespace CbMeasurement;

/**
 * Google Ads click identifier from an ad landing URL: gclid, or on iOS gbraid/wbraid.
 */
final class ClickId
{
    /** Order of preference when a URL carries several. */
    public const TYPES = ['gclid', 'gbraid', 'wbraid'];

    public function __construct(public readonly string $type, public readonly string $value)
    {
    }

    public static function fromLandingUrl(string $url): ?self
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        foreach (self::TYPES as $type) {
            $value = $query[$type] ?? null;
            if (is_string($value) && preg_match('/^[A-Za-z0-9_-]{10,200}$/', $value) === 1) {
                return new self($type, $value);
            }
        }

        return null;
    }
}
