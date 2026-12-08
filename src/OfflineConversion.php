<?php

namespace CbMeasurement;

/**
 * Server-side backup of a Google Ads purchase conversion: an order that came
 * from an ad click, whose buyer accepted marketing cookies, but whose purchase
 * the browser tag never reported (ad blocker, page closed, payment redirect).
 * Uploaded to Google Ads as a click conversion with the same value as the tag.
 */
final class OfflineConversion
{
    public const CONSENT_GRANTED = 'granted';
    public const CONSENT_DENIED = 'denied';

    /** Same statuses the browser tag reports. */
    private const UPLOADABLE_STATUSES = ['processing', 'completed', 'on-hold'];
    /** Gives the thank-you page ping time to arrive, and Google time to know the click (it refuses clicks under 6 hours old). */
    private const MIN_AGE = 'PT24H';
    /** Google accepts clicks up to 90 days old; stay well inside that. */
    private const MAX_AGE = 'P60D';

    public function __construct(
        public readonly string $orderId,
        public readonly string $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly float $value,
        public readonly string $currency,
        public readonly ?ClickId $clickId,
        public readonly string $consent,
        public readonly bool $tagSeen,
        public readonly bool $handled,
    ) {
    }

    public function isDue(\DateTimeImmutable $now): bool
    {
        return $this->clickId !== null
            && $this->consent === self::CONSENT_GRANTED
            && !$this->tagSeen
            && !$this->handled
            && in_array($this->status, self::UPLOADABLE_STATUSES, true)
            && $this->createdAt <= $now->sub(new \DateInterval(self::MIN_AGE))
            && $this->createdAt >= $now->sub(new \DateInterval(self::MAX_AGE));
    }

    /**
     * Event for Google's Data Manager API (POST v1/events:ingest), destination = an
     * UPLOAD_CLICKS conversion action. transactionId = order ID, as in the browser tag.
     */
    public function toDataManagerEvent(): array
    {
        if ($this->clickId === null) {
            throw new \LogicException('Order ' . $this->orderId . ' has no ad click to attribute it to.');
        }

        return [
            'adIdentifiers' => [$this->clickId->type => $this->clickId->value],
            'eventTimestamp' => $this->createdAt->format(\DateTimeInterface::RFC3339),
            'transactionId' => $this->orderId,
            'conversionValue' => round($this->value, 2),
            'currency' => $this->currency,
            'eventSource' => 'WEB',
            'consent' => ['adUserData' => 'CONSENT_GRANTED'],
        ];
    }
}
