<?php

use CbMeasurement\ClickId;
use CbMeasurement\OfflineConversion;
use PHPUnit\Framework\TestCase;

final class OfflineConversionTest extends TestCase
{
    private const NOW = '2026-11-30 12:00:00';

    private function conversion(array $overrides = []): OfflineConversion
    {
        $o = $overrides + [
            'status' => 'processing',
            'created' => '2026-11-29 10:15:00',
            'clickId' => new ClickId('gclid', 'Cj0KCQiAabcdef'),
            'consent' => OfflineConversion::CONSENT_GRANTED,
            'tagSeen' => false,
            'handled' => false,
        ];

        return new OfflineConversion(
            '4321',
            $o['status'],
            new DateTimeImmutable($o['created'], new DateTimeZone('Europe/Amsterdam')),
            41.5,
            'EUR',
            $o['clickId'],
            $o['consent'],
            $o['tagSeen'],
            $o['handled'],
        );
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW, new DateTimeZone('Europe/Amsterdam'));
    }

    public function test_a_consented_ad_order_the_tag_missed_is_due(): void
    {
        $this->assertTrue($this->conversion()->isDue($this->now()));
    }

    public function test_orders_the_browser_tag_reported_are_not_uploaded_again(): void
    {
        $this->assertFalse($this->conversion(['tagSeen' => true])->isDue($this->now()));
    }

    public function test_without_marketing_consent_nothing_is_uploaded(): void
    {
        $this->assertFalse($this->conversion(['consent' => OfflineConversion::CONSENT_DENIED])->isDue($this->now()));
        $this->assertFalse($this->conversion(['consent' => ''])->isDue($this->now()), 'orders from before consent was recorded');
    }

    public function test_orders_without_an_ad_click_are_not_uploaded(): void
    {
        $this->assertFalse($this->conversion(['clickId' => null])->isDue($this->now()));
    }

    public function test_unpaid_or_cancelled_orders_are_not_uploaded(): void
    {
        foreach (['pending', 'failed', 'cancelled', 'refunded'] as $status) {
            $this->assertFalse($this->conversion(['status' => $status])->isDue($this->now()), $status);
        }
        foreach (['processing', 'completed', 'on-hold'] as $status) {
            $this->assertTrue($this->conversion(['status' => $status])->isDue($this->now()), $status);
        }
    }

    public function test_each_order_is_handled_once(): void
    {
        $this->assertFalse($this->conversion(['handled' => true])->isDue($this->now()));
    }

    public function test_waits_a_day_so_the_tag_ping_and_google_click_data_can_arrive(): void
    {
        $this->assertFalse($this->conversion(['created' => '2026-11-29 12:30:00'])->isDue($this->now()));
        $this->assertTrue($this->conversion(['created' => '2026-11-29 11:59:00'])->isDue($this->now()));
    }

    public function test_orders_older_than_60_days_are_skipped(): void
    {
        $this->assertFalse($this->conversion(['created' => '2026-09-30 11:00:00'])->isDue($this->now()));
    }

    public function test_builds_the_data_manager_event(): void
    {
        $this->assertSame([
            'adIdentifiers' => ['gclid' => 'Cj0KCQiAabcdef'],
            'eventTimestamp' => '2026-11-29T10:15:00+01:00',
            'transactionId' => '4321',
            'conversionValue' => 41.5,
            'currency' => 'EUR',
            'eventSource' => 'WEB',
            'consent' => ['adUserData' => 'CONSENT_GRANTED'],
        ], $this->conversion()->toDataManagerEvent());
    }

    public function test_ios_click_ids_use_their_own_field(): void
    {
        $event = $this->conversion(['clickId' => new ClickId('gbraid', '0AAAAAoabcDEF123')])->toDataManagerEvent();

        $this->assertSame(['gbraid' => '0AAAAAoabcDEF123'], $event['adIdentifiers']);
    }
}
