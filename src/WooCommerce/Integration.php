<?php

namespace CbMeasurement\WooCommerce;

use CbMeasurement\Config;

/**
 * Settings screen: WooCommerce → Settings → Integration → Google Measurement.
 * Only public tag IDs live here; API secrets never go in the database.
 */
final class Integration extends \WC_Integration
{
    public const OPTION = 'woocommerce_cb_measurement_settings';

    public function __construct()
    {
        $this->id = 'cb_measurement';
        $this->method_title = 'Google Measurement';
        $this->method_description = 'GA4 ecommerce events, Google Ads purchase conversions and Consent Mode v2. '
            . 'Preview = only shop staff get the tags (for testing). Live = customers only. '
            . 'Purge the page cache after changing the mode.';

        $this->init_form_fields();
        $this->init_settings();

        add_action('woocommerce_update_options_integration_' . $this->id, [$this, 'process_admin_options']);
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'mode' => [
                'title' => 'Mode',
                'type' => 'select',
                'default' => Config::MODE_OFF,
                'options' => [
                    Config::MODE_OFF => 'Off',
                    Config::MODE_PREVIEW => 'Preview (shop staff only)',
                    Config::MODE_LIVE => 'Live (customers only)',
                ],
            ],
            'ga4_id' => ['title' => 'GA4 Measurement ID', 'type' => 'text', 'placeholder' => 'G-XXXXXXXXXX'],
            'ads_id' => ['title' => 'Google Ads tag ID', 'type' => 'text', 'placeholder' => 'AW-123456789'],
            'ads_purchase_label' => ['title' => 'Google Ads purchase conversion label', 'type' => 'text'],
            'merchant_id' => ['title' => 'Merchant Center ID', 'type' => 'text', 'description' => 'Enables product-level conversion data (cart data).'],
        ];
    }

    public function validate_ga4_id_field($key, $value): string
    {
        return $this->validated($key, $value, Config::fromArray([$key => $value])->ga4Id);
    }

    public function validate_ads_id_field($key, $value): string
    {
        return $this->validated($key, $value, Config::fromArray([$key => $value])->adsId);
    }

    public function validate_ads_purchase_label_field($key, $value): string
    {
        return $this->validated($key, $value, Config::fromArray([$key => $value])->adsPurchaseLabel);
    }

    public function validate_merchant_id_field($key, $value): string
    {
        return $this->validated($key, $value, Config::fromArray([$key => $value])->merchantId);
    }

    private function validated(string $key, $raw, string $clean): string
    {
        if (trim((string) $raw) !== '' && $clean === '') {
            \WC_Admin_Settings::add_error(sprintf('%s: invalid value, field cleared.', $this->form_fields[$key]['title']));
        }

        return $clean;
    }
}
