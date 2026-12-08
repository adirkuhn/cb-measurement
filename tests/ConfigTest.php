<?php

use CbMeasurement\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private function config(array $overrides = []): Config
    {
        return Config::fromArray($overrides + [
            'ga4_id' => 'G-ABC123XYZ',
            'ads_id' => 'AW-123456789',
            'ads_purchase_label' => 'AbC-dEf_123',
            'merchant_id' => '987654321',
            'mode' => Config::MODE_LIVE,
        ]);
    }

    public function test_accepts_valid_ids(): void
    {
        $config = $this->config();

        $this->assertSame('G-ABC123XYZ', $config->ga4Id);
        $this->assertSame('AW-123456789', $config->adsId);
        $this->assertSame('AbC-dEf_123', $config->adsPurchaseLabel);
        $this->assertSame('987654321', $config->merchantId);
    }

    public function test_trims_and_uppercases_tag_ids(): void
    {
        $config = $this->config(['ga4_id' => ' g-abc123xyz ', 'ads_id' => ' aw-123456789']);

        $this->assertSame('G-ABC123XYZ', $config->ga4Id);
        $this->assertSame('AW-123456789', $config->adsId);
    }

    public function test_drops_malformed_ids(): void
    {
        $config = $this->config([
            'ga4_id' => 'UA-1234-1',
            'ads_id' => 'AW-12ab',
            'ads_purchase_label' => 'bad label"',
            'merchant_id' => 'abc',
        ]);

        $this->assertSame('', $config->ga4Id);
        $this->assertSame('', $config->adsId);
        $this->assertSame('', $config->adsPurchaseLabel);
        $this->assertSame('', $config->merchantId);
    }

    public function test_unknown_mode_falls_back_to_off(): void
    {
        $this->assertSame(Config::MODE_OFF, $this->config(['mode' => 'yes'])->mode);
        $this->assertSame(Config::MODE_OFF, Config::fromArray([])->mode);
    }

    public function test_off_mode_never_tracks(): void
    {
        $config = $this->config(['mode' => Config::MODE_OFF]);

        $this->assertFalse($config->shouldTrack(false));
        $this->assertFalse($config->shouldTrack(true));
    }

    public function test_preview_mode_tracks_staff_only(): void
    {
        $config = $this->config(['mode' => Config::MODE_PREVIEW]);

        $this->assertTrue($config->shouldTrack(true));
        $this->assertFalse($config->shouldTrack(false));
    }

    public function test_live_mode_tracks_customers_but_not_staff(): void
    {
        $config = $this->config(['mode' => Config::MODE_LIVE]);

        $this->assertTrue($config->shouldTrack(false));
        $this->assertFalse($config->shouldTrack(true));
    }

    public function test_never_tracks_without_any_tag_id(): void
    {
        $config = $this->config(['ga4_id' => '', 'ads_id' => '']);

        $this->assertFalse($config->shouldTrack(false));
    }

    public function test_ads_purchase_requires_id_and_label(): void
    {
        $this->assertSame('AW-123456789/AbC-dEf_123', $this->config()->adsPurchaseSendTo());
        $this->assertNull($this->config(['ads_purchase_label' => ''])->adsPurchaseSendTo());
        $this->assertNull($this->config(['ads_id' => ''])->adsPurchaseSendTo());
    }

    public function test_loader_id_prefers_ga4(): void
    {
        $this->assertSame('G-ABC123XYZ', $this->config()->loaderId());
        $this->assertSame('AW-123456789', $this->config(['ga4_id' => ''])->loaderId());
    }
}
