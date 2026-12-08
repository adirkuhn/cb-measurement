/**
 * CB Measurement browser events.
 * - Classic AJAX add/remove: server-built gtag commands arrive as a cart fragment.
 * - Block cart/checkout: WooCommerce wp.hooks store events.
 * gtag() and Consent Mode are set up in <head> by the plugin.
 */
(function () {
	'use strict';

	var FRAGMENT = 'div.cb-measurement-queue';
	var NS = 'cb-measurement';

	function run(commands) {
		if (typeof window.gtag !== 'function' || !Array.isArray(commands)) {
			return;
		}
		commands.forEach(function (args) {
			window.gtag.apply(null, args);
		});
	}

	function pageData() {
		return window.cbMeasurement || { currency: 'EUR', items: {}, value: 0 };
	}

	if (window.jQuery) {
		window.jQuery(document.body).on('added_to_cart removed_from_cart', function (event, fragments) {
			var html = fragments && fragments[FRAGMENT];
			if (!html) {
				return;
			}
			var holder = document.createElement('div');
			holder.innerHTML = html;
			try {
				run(JSON.parse(holder.firstChild.getAttribute('data-commands')));
			} catch (e) {
				// Malformed fragment: skip, never break the cart.
			}
		});
	}

	var hooks = window.wp && window.wp.hooks;
	if (!hooks) {
		return;
	}

	function toItem(product, quantity) {
		var known = pageData().items[String(product.id)];
		if (known) {
			return Object.assign({}, known, { quantity: quantity });
		}
		var prices = product.prices || {};
		return {
			item_id: String(product.id),
			item_name: product.name,
			price: Number(prices.price || 0) / Math.pow(10, prices.currency_minor_unit || 0),
			quantity: quantity,
			google_business_vertical: 'retail'
		};
	}

	function cartEvent(name, product, quantity) {
		if (!product) {
			return;
		}
		var item = toItem(product, quantity || 1);
		run([['event', name, {
			currency: pageData().currency,
			value: Math.round(item.price * item.quantity * 100) / 100,
			items: [item]
		}]]);
	}

	hooks.addAction('experimental__woocommerce_blocks-cart-add-item', NS, function (args) {
		cartEvent('add_to_cart', args.product, args.quantity);
	});
	hooks.addAction('experimental__woocommerce_blocks-cart-remove-item', NS, function (args) {
		cartEvent('remove_from_cart', args.product, args.quantity);
	});

	// Shipping/payment selections fire on load with defaults; report them once, when the order is placed.
	var shippingTier = '';
	var paymentType = '';
	var submitted = false;

	hooks.addAction('experimental__woocommerce_blocks-checkout-set-selected-shipping-rate', NS, function (args) {
		shippingTier = args.shippingRateId || '';
	});
	hooks.addAction('experimental__woocommerce_blocks-checkout-set-active-payment-method', NS, function (args) {
		paymentType = args.paymentMethodSlug || '';
	});
	hooks.addAction('experimental__woocommerce_blocks-checkout-submit', NS, function () {
		var data = pageData();
		if (submitted || !data.items) {
			return;
		}
		submitted = true;
		var base = {
			currency: data.currency,
			value: data.value,
			items: Object.keys(data.items).map(function (id) { return data.items[id]; })
		};
		run([
			['event', 'add_shipping_info', Object.assign({ shipping_tier: shippingTier }, base)],
			['event', 'add_payment_info', Object.assign({ payment_type: paymentType }, base)]
		]);
	});
})();
