<?php

namespace CbMeasurement\WooCommerce;

use CbMeasurement\ClickId;
use CbMeasurement\OfflineConversion;

/**
 * Order-side state of the server-side conversion backup, kept in order meta:
 * the buyer's marketing consent at checkout, whether the browser tag loaded on
 * the thank-you page, and the upload result.
 */
final class OrderConversions
{
    public const CONSENT_META = '_cb_ads_consent';
    public const TAG_SEEN_META = '_cb_measurement_tag_seen';
    public const UPLOAD_META = '_cb_ads_upload';

    public static function recordConsent(\WC_Order $order, bool $marketingGranted): void
    {
        $order->update_meta_data(self::CONSENT_META, $marketingGranted ? OfflineConversion::CONSENT_GRANTED : OfflineConversion::CONSENT_DENIED);
        $order->save_meta_data();
    }

    /** Complianz decides; without it there is no recorded consent. */
    public static function marketingConsentGiven(): bool
    {
        return function_exists('cmplz_has_consent') && (bool) cmplz_has_consent('marketing');
    }

    /** @return bool false when the order or key does not match */
    public static function markTagSeen(int $orderId, string $key): bool
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof \WC_Order || !hash_equals($order->get_order_key(), $key)) {
            return false;
        }
        if (!$order->get_meta(self::TAG_SEEN_META)) {
            $order->update_meta_data(self::TAG_SEEN_META, gmdate('c'));
            $order->save_meta_data();
        }

        return true;
    }

    /** @return array<int, OfflineConversion> order ID => conversion, only those due now */
    public static function due(\DateTimeImmutable $now): array
    {
        $orders = wc_get_orders([
            'limit' => -1,
            'type' => 'shop_order',
            'date_created' => '>' . $now->sub(new \DateInterval('P61D'))->getTimestamp(),
            'meta_key' => self::CONSENT_META,
            'meta_value' => OfflineConversion::CONSENT_GRANTED,
        ]);
        $due = [];
        foreach ($orders as $order) {
            $conversion = self::fromOrder($order);
            if ($conversion !== null && $conversion->isDue($now)) {
                $due[$order->get_id()] = $conversion;
            }
        }

        return $due;
    }

    public static function markHandled(int $orderId, string $result): void
    {
        $order = wc_get_order($orderId);
        if ($order instanceof \WC_Order) {
            $order->update_meta_data(self::UPLOAD_META, gmdate('c') . ' ' . $result);
            $order->save_meta_data();
        }
    }

    private static function fromOrder(\WC_Order $order): ?OfflineConversion
    {
        $created = $order->get_date_created();
        if ($created === null) {
            return null;
        }

        return new OfflineConversion(
            (string) $order->get_id(),
            $order->get_status(),
            \DateTimeImmutable::createFromInterface($created),
            ItemFactory::purchase($order)->value,
            $order->get_currency(),
            ClickId::fromLandingUrl((string) $order->get_meta('_wc_order_attribution_session_entry')),
            (string) $order->get_meta(self::CONSENT_META),
            (bool) $order->get_meta(self::TAG_SEEN_META),
            (bool) $order->get_meta(self::UPLOAD_META),
        );
    }
}
