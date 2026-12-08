<?php

namespace CbMeasurement;

/**
 * Validated tracking settings. Malformed IDs are dropped so a typo in the
 * admin can never inject markup into the page or send data to a wrong target.
 */
final class Config
{
    public const MODE_OFF = 'off';
    public const MODE_PREVIEW = 'preview';
    public const MODE_LIVE = 'live';

    /** Feed country/language of the Merchant Center feed the Ads cart data refers to. */
    public const FEED_COUNTRY = 'NL';
    public const FEED_LANGUAGE = 'pt';

    private function __construct(
        public readonly string $ga4Id,
        public readonly string $adsId,
        public readonly string $adsPurchaseLabel,
        public readonly string $merchantId,
        public readonly string $mode,
    ) {
    }

    public static function fromArray(array $settings): self
    {
        $mode = (string) ($settings['mode'] ?? '');

        return new self(
            self::match('/^G-[A-Z0-9]{4,20}$/', strtoupper(trim((string) ($settings['ga4_id'] ?? '')))),
            self::match('/^AW-\d{6,15}$/', strtoupper(trim((string) ($settings['ads_id'] ?? '')))),
            self::match('/^[A-Za-z0-9_-]{4,64}$/', trim((string) ($settings['ads_purchase_label'] ?? ''))),
            self::match('/^\d{5,15}$/', trim((string) ($settings['merchant_id'] ?? ''))),
            in_array($mode, [self::MODE_PREVIEW, self::MODE_LIVE], true) ? $mode : self::MODE_OFF,
        );
    }

    /**
     * Preview: only staff see the tags (to verify before launch).
     * Live: customers only, so staff test orders never pollute the data.
     */
    public function shouldTrack(bool $isStaff): bool
    {
        if ($this->loaderId() === '') {
            return false;
        }

        return match ($this->mode) {
            self::MODE_PREVIEW => $isStaff,
            self::MODE_LIVE => !$isStaff,
            default => false,
        };
    }

    public function loaderId(): string
    {
        return $this->ga4Id !== '' ? $this->ga4Id : $this->adsId;
    }

    public function adsPurchaseSendTo(): ?string
    {
        return $this->adsId !== '' && $this->adsPurchaseLabel !== ''
            ? $this->adsId . '/' . $this->adsPurchaseLabel
            : null;
    }

    private static function match(string $pattern, string $value): string
    {
        return preg_match($pattern, $value) === 1 ? $value : '';
    }
}
