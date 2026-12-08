<?php

namespace CbMeasurement\WooCommerce;

use CbMeasurement\Config;
use CbMeasurement\EventQueue;
use CbMeasurement\Events;
use CbMeasurement\Item;
use CbMeasurement\TagRenderer;
use CbMeasurement\TagSeen;
use CbMeasurement\UserData;

/**
 * Wires measurement into WordPress/WooCommerce.
 *
 * Event sources:
 * - page render (wp_footer): view_item, view_item_list, view_cart, begin_checkout, purchase
 * - classic/AJAX cart changes: queued server-side, flushed via cart fragment or next page
 * - block cart/checkout (Store API): assets/js/cb-measurement.js via wp.hooks
 */
final class Plugin
{
    public const VERSION = '1.0.0';
    private const ORDER_META = '_cb_measurement_purchase_reported';
    private const SESSION_KEY = 'cb_measurement_queue';

    /** @var Item[] */
    private array $listItems = [];
    private ?bool $tracking = null;
    /** Order whose purchase this page reports; its thank-you page pings back once the tag loaded. */
    private ?\WC_Order $pingOrder = null;

    public function __construct(private readonly Config $config, private readonly string $pluginFile)
    {
    }

    public static function boot(string $pluginFile): void
    {
        if (!class_exists('WooCommerce')) {
            return;
        }
        add_filter('woocommerce_integrations', static fn(array $integrations) => [...$integrations, Integration::class]);

        (new self(Config::fromArray((array) get_option(Integration::OPTION, [])), $pluginFile))->register();
    }

    public function register(): void
    {
        if ($this->config->mode === Config::MODE_OFF) {
            return;
        }
        add_action('wp_head', [$this, 'renderHead'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueueScript']);
        add_action('woocommerce_after_shop_loop_item', [$this, 'collectListItem']);
        add_action('wp_footer', [$this, 'renderFooter'], 20);
        add_action('woocommerce_add_to_cart', [$this, 'queueAddToCart'], 10, 4);
        add_action('woocommerce_remove_cart_item', [$this, 'queueRemoveFromCart'], 10, 2);
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'addQueueFragment']);
        // Server-side conversion backup (OrderConversions, bin/server-conversions.php).
        add_action('woocommerce_checkout_order_created', [$this, 'recordConsent']);
        add_action('wp_ajax_cb_measurement_tag_seen', [$this, 'handleTagSeen']);
        add_action('wp_ajax_nopriv_cb_measurement_tag_seen', [$this, 'handleTagSeen']);
    }

    public function renderHead(): void
    {
        if ($this->tracking()) {
            echo TagRenderer::head($this->config, $this->config->mode === Config::MODE_PREVIEW);
        }
    }

    public function enqueueScript(): void
    {
        if (!$this->tracking()) {
            return;
        }
        $deps = ['jquery'];
        if (is_cart() || is_checkout()) {
            $deps[] = 'wp-hooks';
        }
        wp_enqueue_script(
            'cb-measurement',
            plugins_url('assets/js/cb-measurement.js', $this->pluginFile),
            $deps,
            self::VERSION,
            ['in_footer' => true]
        );
    }

    public function collectListItem(): void
    {
        global $product;
        if ($this->tracking() && $product instanceof \WC_Product) {
            $this->listItems[$product->get_id()] = ItemFactory::fromProduct($product);
        }
    }

    public function renderFooter(): void
    {
        if (!$this->tracking()) {
            return;
        }
        $currency = get_woocommerce_currency();
        $commands = $this->queue()?->drain() ?? [];
        if ($commands !== []) {
            PageCache::exclude();
        }

        if (is_product() && ($product = wc_get_product(get_queried_object_id()))) {
            $commands[] = Events::viewItem(ItemFactory::fromProduct($product), $currency);
        }
        if ($this->listItems !== []) {
            $commands[] = Events::viewItemList($this->listName(), $this->listItems);
        }

        $orderReceived = is_wc_endpoint_url('order-received');
        if ((is_cart() || (is_checkout() && !$orderReceived)) && WC()->cart) {
            $items = ItemFactory::fromCart(WC()->cart);
            $commands[] = is_cart() ? Events::viewCart($items, $currency) : Events::beginCheckout($items, $currency);
            echo TagRenderer::data($this->checkoutData($items, $currency));
        }
        if ($orderReceived) {
            array_push($commands, ...$this->purchaseCommands());
        }

        echo TagRenderer::commands($commands);
        if ($this->pingOrder !== null) {
            echo TagRenderer::tagSeenPing(admin_url('admin-ajax.php'), $this->pingOrder->get_id(), $this->pingOrder->get_order_key());
        }
    }

    /** Customer checkouts only (like the tag): store whether the buyer accepted marketing cookies. */
    public function recordConsent($order): void
    {
        if ($order instanceof \WC_Order && $this->tracking()) {
            OrderConversions::recordConsent($order, OrderConversions::marketingConsentGiven());
        }
    }

    /** AJAX cb_measurement_tag_seen, contract in openapi.yaml: 204 stored, 400 malformed, 404 unknown order/key. */
    public function handleTagSeen(): void
    {
        $request = TagSeen::parse(wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification -- the order key authorises it; pages may be cached, so no nonce
        $status = $request === null ? 400 : (OrderConversions::markTagSeen($request['orderId'], $request['key']) ? 204 : 404);
        status_header($status);
        exit;
    }

    public function queueAddToCart($cartItemKey, $productId, $quantity, $variationId): void
    {
        if (!$this->queueable()) {
            return;
        }
        $product = wc_get_product($variationId ?: $productId);
        if ($product instanceof \WC_Product) {
            $this->queue()?->push(Events::addToCart(ItemFactory::fromProduct($product, (int) $quantity), get_woocommerce_currency()));
        }
    }

    public function queueRemoveFromCart($cartItemKey, $cart): void
    {
        if (!$this->queueable() || !$cart instanceof \WC_Cart) {
            return;
        }
        $item = ItemFactory::fromCartItem($cart->get_cart_item($cartItemKey));
        if ($item !== null) {
            $this->queue()?->push(Events::removeFromCart($item, get_woocommerce_currency()));
        }
    }

    public function addQueueFragment($fragments): array
    {
        $fragments = (array) $fragments;
        // The page-load fragment refresh has no listener; leave its events for the next page render.
        $action = isset($_REQUEST['wc-ajax']) ? sanitize_key(wp_unslash($_REQUEST['wc-ajax'])) : '';
        if ($action !== 'get_refreshed_fragments' && $this->tracking()) {
            $commands = $this->queue()?->drain() ?? [];
            if ($commands !== []) {
                $fragments['div.cb-measurement-queue'] = TagRenderer::queueFragment($commands);
            }
        }

        return $fragments;
    }

    private function purchaseCommands(): array
    {
        $order = wc_get_order(absint(get_query_var('order-received')));
        $key = isset($_GET['key']) ? wc_clean(wp_unslash($_GET['key'])) : '';
        if (!$order instanceof \WC_Order || !hash_equals($order->get_order_key(), (string) $key)) {
            return [];
        }
        if (!Events::shouldReportPurchase($order->get_status(), (bool) $order->get_meta(self::ORDER_META))) {
            return [];
        }

        $purchase = ItemFactory::purchase($order);
        $commands = [];
        $adsSendTo = $this->config->adsPurchaseSendTo();
        if ($adsSendTo !== null) {
            $userData = UserData::command(
                $order->get_billing_email(),
                $order->get_billing_phone(),
                (string) WC()->countries->get_country_calling_code($order->get_billing_country() ?: 'NL')
            );
            if ($userData !== null) {
                $commands[] = $userData;
            }
            $commands[] = Events::adsPurchase($purchase, $adsSendTo, $this->config->merchantId, Config::FEED_COUNTRY, Config::FEED_LANGUAGE);
        }
        if ($this->config->ga4Id !== '') {
            $commands[] = Events::purchase($purchase, $this->config->ga4Id);
        }

        // Preview views by staff must not consume the one-time report of a real order.
        if ($commands !== [] && $this->config->mode === Config::MODE_LIVE) {
            $order->update_meta_data(self::ORDER_META, gmdate('c'));
            $order->save_meta_data();
            $this->pingOrder = $order;
        }

        return $commands;
    }

    /** @param Item[] $items */
    private function checkoutData(array $items, string $currency): array
    {
        $byId = [];
        $value = 0.0;
        foreach ($items as $item) {
            $byId[$item->id] = $item->toGa4();
            $value += $item->lineValue();
        }

        return [
            'currency' => $currency,
            'items' => $byId,
            'value' => round($value, 2),
        ];
    }

    private function listName(): string
    {
        if (is_product_category() || is_product_tag()) {
            return single_term_title('', false) ?: 'Category';
        }
        if (is_search()) {
            return 'Search';
        }
        if (is_product()) {
            return 'Related products';
        }
        if (is_cart()) {
            return 'Cross-sells';
        }

        return is_shop() ? 'Shop' : 'Other';
    }

    /** Store API (block cart/checkout) changes are reported by the browser script instead. */
    private function queueable(): bool
    {
        return !(defined('REST_REQUEST') && REST_REQUEST) && $this->tracking();
    }

    private function queue(): ?EventQueue
    {
        $session = WC()->session;
        if (!$session) {
            return null;
        }

        return new EventQueue(
            static fn() => $session->get(self::SESSION_KEY),
            static function (?array $commands) use ($session): void {
                $session->set(self::SESSION_KEY, $commands);
            }
        );
    }

    private function tracking(): bool
    {
        return $this->tracking ??= $this->config->shouldTrack(current_user_can('manage_woocommerce'));
    }
}
