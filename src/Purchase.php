<?php

namespace CbMeasurement;

/**
 * A completed order as reported to Google.
 * value = product revenue excl. VAT and shipping (after discounts), so ROAS
 * compares ad cost against what the products earned, not VAT or delivery fees.
 */
final class Purchase
{
    /**
     * @param string[] $coupons
     * @param Item[]   $items
     */
    public function __construct(
        public readonly string $transactionId,
        public readonly float $value,
        public readonly float $tax,
        public readonly float $shipping,
        public readonly string $currency,
        public readonly array $coupons,
        public readonly float $discount,
        public readonly array $items,
    ) {
    }
}
