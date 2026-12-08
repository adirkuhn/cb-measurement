<?php

namespace CbMeasurement;

/**
 * Contract of the thank-you page ping "the Google tag loaded for this order"
 * (see openapi.yaml, action cb_measurement_tag_seen). The order key proves the
 * sender saw that order's thank-you page.
 */
final class TagSeen
{
    /** @return array{orderId:int,key:string}|null */
    public static function parse(array $input): ?array
    {
        $orderId = $input['order_id'] ?? null;
        $key = $input['key'] ?? null;
        if (!is_string($orderId) || preg_match('/^[1-9]\d{0,9}$/', $orderId) !== 1) {
            return null;
        }
        if (!is_string($key) || preg_match('/^wc_order_[A-Za-z0-9]{1,32}$/', $key) !== 1) {
            return null;
        }

        return ['orderId' => (int) $orderId, 'key' => $key];
    }
}
