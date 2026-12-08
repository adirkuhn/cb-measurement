<?php
/**
 * Plugin Name: CB Measurement
 * Description: GA4 ecommerce events, Google Ads purchase conversions (enhanced conversions + Merchant cart data) and Consent Mode v2. Settings: WooCommerce → Settings → Integration → Google Measurement.
 * Version: 1.1.0
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/autoload.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static fn() => \CbMeasurement\WooCommerce\Plugin::boot(__FILE__));
