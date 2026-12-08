<?php

namespace CbMeasurement\WooCommerce;

use CbMeasurement\Item;
use CbMeasurement\Purchase;

/**
 * Maps WooCommerce objects to measurement value objects.
 * Item ID = product/variation ID, matching the Merchant Center feed guid.
 */
final class ItemFactory
{
    public static function fromProduct(\WC_Product $product, int $quantity = 1): Item
    {
        return new Item(
            (string) $product->get_id(),
            $product->get_name('edit'), // stored name, not a translated display name
            (float) wc_get_price_excluding_tax($product),
            $quantity,
            self::category($product),
        );
    }

    public static function fromCartItem(array $cartItem): ?Item
    {
        $product = $cartItem['data'] ?? null;
        $quantity = (int) ($cartItem['quantity'] ?? 0);
        if (!$product instanceof \WC_Product || $quantity < 1) {
            return null;
        }

        return new Item(
            (string) $product->get_id(),
            $product->get_name('edit'), // stored name, not a translated display name
            (float) ($cartItem['line_total'] ?? 0) / $quantity,
            $quantity,
            self::category($product),
        );
    }

    /** @return Item[] */
    public static function fromCart(\WC_Cart $cart): array
    {
        return array_values(array_filter(array_map([self::class, 'fromCartItem'], $cart->get_cart())));
    }

    public static function purchase(\WC_Order $order): Purchase
    {
        $items = [];
        foreach ($order->get_items() as $orderItem) {
            if ($orderItem instanceof \WC_Order_Item_Product && $orderItem->get_quantity() > 0) {
                $product = $orderItem->get_product();
                $items[] = new Item(
                    (string) ($orderItem->get_variation_id() ?: $orderItem->get_product_id()),
                    $orderItem->get_name(),
                    (float) $orderItem->get_total() / $orderItem->get_quantity(),
                    (int) $orderItem->get_quantity(),
                    $product instanceof \WC_Product ? self::category($product) : '',
                );
            }
        }

        $tax = (float) $order->get_total_tax();
        $shipping = (float) $order->get_shipping_total();

        return new Purchase(
            (string) $order->get_order_number(),
            (float) $order->get_total() - $tax - $shipping,
            $tax,
            $shipping,
            $order->get_currency(),
            $order->get_coupon_codes(),
            (float) $order->get_discount_total(),
            $items,
        );
    }

    private static function category(\WC_Product $product): string
    {
        $terms = get_the_terms($product->get_parent_id() ?: $product->get_id(), 'product_cat');

        return is_array($terms) && $terms !== []
            ? html_entity_decode($terms[0]->name, ENT_QUOTES, 'UTF-8')
            : '';
    }
}
