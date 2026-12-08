<?php

namespace CbMeasurement;

/**
 * Builds gtag() command argument lists (GA4 recommended ecommerce events).
 * Each command is an array passed verbatim to gtag.apply().
 */
final class Events
{
    public const MAX_LIST_ITEMS = 30;

    private const REPORTABLE_STATUSES = ['processing', 'completed', 'on-hold'];

    public static function viewItem(Item $item, string $currency): array
    {
        return self::itemsEvent('view_item', [$item], $currency);
    }

    /** @param Item[] $items */
    public static function viewItemList(string $listName, array $items): array
    {
        $ga4 = [];
        foreach (array_slice(array_values($items), 0, self::MAX_LIST_ITEMS) as $index => $item) {
            $ga4[] = $item->toGa4($index) + ['item_list_name' => $listName];
        }

        return ['event', 'view_item_list', ['item_list_name' => $listName, 'items' => $ga4]];
    }

    public static function addToCart(Item $item, string $currency): array
    {
        return self::itemsEvent('add_to_cart', [$item], $currency);
    }

    public static function removeFromCart(Item $item, string $currency): array
    {
        return self::itemsEvent('remove_from_cart', [$item], $currency);
    }

    /** @param Item[] $items */
    public static function viewCart(array $items, string $currency): array
    {
        return self::itemsEvent('view_cart', $items, $currency);
    }

    /** @param Item[] $items */
    public static function beginCheckout(array $items, string $currency): array
    {
        return self::itemsEvent('begin_checkout', $items, $currency);
    }

    public static function purchase(Purchase $purchase, string $ga4Id): array
    {
        $params = [
            'send_to' => $ga4Id,
            'transaction_id' => $purchase->transactionId,
            'value' => round($purchase->value, 2),
            'tax' => round($purchase->tax, 2),
            'shipping' => round($purchase->shipping, 2),
            'currency' => $purchase->currency,
        ];
        if ($purchase->coupons !== []) {
            $params['coupon'] = implode(',', $purchase->coupons);
        }
        $params['items'] = array_map(fn(Item $item) => $item->toGa4(), $purchase->items);

        return ['event', 'purchase', $params];
    }

    /** Google Ads purchase conversion; with a Merchant ID it carries cart data for product-level ROAS. */
    public static function adsPurchase(
        Purchase $purchase,
        string $sendTo,
        string $merchantId,
        string $feedCountry,
        string $feedLanguage,
    ): array {
        $params = [
            'send_to' => $sendTo,
            'transaction_id' => $purchase->transactionId,
            'value' => round($purchase->value, 2),
            'currency' => $purchase->currency,
        ];
        if ($merchantId !== '') {
            $params += [
                'discount' => round($purchase->discount, 2),
                'aw_merchant_id' => $merchantId,
                'aw_feed_country' => $feedCountry,
                'aw_feed_language' => $feedLanguage,
                'items' => array_map(fn(Item $item) => $item->toAdsCartItem(), $purchase->items),
            ];
        }

        return ['event', 'purchase', $params];
    }

    /** Report only orders that are paid or awaiting manual payment, and only once. */
    public static function shouldReportPurchase(string $status, bool $alreadyReported): bool
    {
        return !$alreadyReported && in_array($status, self::REPORTABLE_STATUSES, true);
    }

    /** @param Item[] $items */
    private static function itemsEvent(string $name, array $items, string $currency): array
    {
        $value = 0.0;
        foreach ($items as $item) {
            $value += $item->lineValue();
        }

        return ['event', $name, [
            'currency' => $currency,
            'value' => round($value, 2),
            'items' => array_map(fn(Item $item) => $item->toGa4(), array_values($items)),
        ]];
    }
}
