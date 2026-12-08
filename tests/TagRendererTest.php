<?php

use CbMeasurement\Config;
use CbMeasurement\TagRenderer;
use PHPUnit\Framework\TestCase;

final class TagRendererTest extends TestCase
{
    private function config(array $overrides = []): Config
    {
        return Config::fromArray($overrides + [
            'ga4_id' => 'G-ABC123XYZ',
            'ads_id' => 'AW-123456789',
            'mode' => Config::MODE_LIVE,
        ]);
    }

    public function test_head_sets_consent_default_before_config(): void
    {
        $html = TagRenderer::head($this->config(), false);

        $consent = strpos($html, "gtag('consent','default'");
        $config = strpos($html, "gtag('config'");
        $this->assertNotFalse($consent);
        $this->assertLessThan($config, $consent);
        $this->assertStringContainsString('"ad_storage":"denied"', $html);
        $this->assertStringContainsString('"ad_user_data":"denied"', $html);
        $this->assertStringContainsString('"ad_personalization":"denied"', $html);
        $this->assertStringContainsString('"analytics_storage":"denied"', $html);
    }

    public function test_head_updates_consent_from_complianz_banner(): void
    {
        $html = TagRenderer::head($this->config(), false);

        $this->assertStringContainsString("addEventListener('cmplz_fire_categories'", $html);
        $this->assertStringContainsString("addEventListener('cmplz_revoke'", $html);
        $this->assertStringContainsString("'statistics'", $html);
        $this->assertStringContainsString("'marketing'", $html);
        $this->assertLessThan(strpos($html, 'cmplz_fire_categories'), strpos($html, "gtag('consent','default'"));
    }

    public function test_head_can_grant_consent_for_preview(): void
    {
        $html = TagRenderer::head($this->config(), true);

        $this->assertStringContainsString('"ad_storage":"granted"', $html);
        $this->assertStringNotContainsString('denied', $html);
    }

    public function test_head_loads_gtag_and_configures_both_ids(): void
    {
        $html = TagRenderer::head($this->config(), false);

        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ', $html);
        $this->assertStringContainsString("gtag('config',\"G-ABC123XYZ\")", $html);
        $this->assertStringContainsString("gtag('config',\"AW-123456789\",{\"allow_enhanced_conversions\":true})", $html);
        $this->assertStringContainsString("gtag('set','url_passthrough',true)", $html);
    }

    public function test_head_skips_missing_ads_id(): void
    {
        $this->assertStringNotContainsString('AW-', TagRenderer::head($this->config(['ads_id' => '']), false));
    }

    public function test_commands_escape_script_breaking_content(): void
    {
        $html = TagRenderer::commands([['event', 'view_item', ['items' => [['item_name' => '</script><script>alert(1)']]]]]);

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringContainsString('</script>', $html);
    }

    public function test_commands_empty_renders_nothing(): void
    {
        $this->assertSame('', TagRenderer::commands([]));
    }

    public function test_data_exposes_escaped_page_data(): void
    {
        $html = TagRenderer::data(['currency' => 'EUR', 'items' => ['1' => ['item_name' => '</script>']]]);

        $this->assertStringStartsWith('<script>window.cbMeasurement={"currency":"EUR"', $html);
        $this->assertSame(1, substr_count($html, '</script>'));
    }

    public function test_queue_fragment_carries_commands_as_attribute(): void
    {
        $html = TagRenderer::queueFragment([['event', 'add_to_cart', ['items' => [['item_name' => 'A "quoted" <b>']]]]]);

        $this->assertStringStartsWith('<div class="cb-measurement-queue" hidden data-commands="', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $decoded = html_entity_decode(preg_replace('/^.*data-commands="([^"]*)".*$/s', '$1', $html), ENT_QUOTES);
        $this->assertSame('A "quoted" <b>', json_decode($decoded, true)[0][2]['items'][0]['item_name']);
    }

    public function test_tag_seen_ping_reports_the_order_once_the_google_tag_has_loaded(): void
    {
        $html = TagRenderer::tagSeenPing('https://shop.nl/wp-admin/admin-ajax.php', 4321, 'wc_order_AbC123');

        $this->assertStringContainsString('navigator.sendBeacon', $html);
        $this->assertStringContainsString('google_tag_manager', $html);
        $this->assertStringContainsString('"action":"cb_measurement_tag_seen","order_id":"4321","key":"wc_order_AbC123"', $html);
        $this->assertStringContainsString('"https://shop.nl/wp-admin/admin-ajax.php"', $html);
    }

    public function test_tag_seen_ping_escapes_its_values(): void
    {
        $html = TagRenderer::tagSeenPing('https://shop.nl/x"</script>', 1, 'k');

        $this->assertStringNotContainsString('</script>"', $html);
    }
}
