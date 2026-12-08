<?php

namespace CbMeasurement;

/**
 * One product line. The ID must equal the Merchant Center feed item ID
 * (WooCommerce product/variation ID, see bacola-child functions.php feed filter)
 * so Ads can join conversions and remarketing to feed products.
 * Prices are per unit, excluding VAT, after discounts.
 */
final class Item
{
    public readonly int $quantity;

    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly float $price,
        int $quantity = 1,
        public readonly string $category = '',
    ) {
        $this->quantity = max(1, $quantity);
    }

    public function toGa4(?int $index = null): array
    {
        $item = [
            'item_id' => $this->id,
            'item_name' => $this->name,
            'price' => round($this->price, 2),
            'quantity' => $this->quantity,
            'google_business_vertical' => 'retail',
        ];
        if ($this->category !== '') {
            $item['item_category'] = $this->category;
        }
        if ($index !== null) {
            $item['index'] = $index;
        }

        return $item;
    }

    public function toAdsCartItem(): array
    {
        return ['id' => $this->id, 'quantity' => $this->quantity, 'price' => round($this->price, 2)];
    }

    public function lineValue(): float
    {
        return round(round($this->price, 2) * $this->quantity, 2);
    }
}
