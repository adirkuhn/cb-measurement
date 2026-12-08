<?php

namespace CbMeasurement;

/**
 * Renders the Google tag and gtag() commands. All dynamic values go through
 * JSON encoding with HTML-sensitive characters escaped.
 */
final class TagRenderer
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * Consent Mode v2: everything denied until the cookie banner (CMP) updates
     * it. $grantConsent is only for staff preview, where no banner is needed.
     */
    public static function head(Config $config, bool $grantConsent): string
    {
        $state = $grantConsent ? 'granted' : 'denied';
        $consent = [
            'ad_storage' => $state,
            'ad_user_data' => $state,
            'ad_personalization' => $state,
            'analytics_storage' => $state,
            'wait_for_update' => 500,
        ];

        $js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
            . "gtag('consent','default'," . self::json($consent) . ');'
            . ($grantConsent ? '' : self::complianzBridge())
            . "gtag('set','ads_data_redaction',true);"
            . "gtag('set','url_passthrough',true);"
            . "gtag('js',new Date());";
        if ($config->ga4Id !== '') {
            $js .= "gtag('config'," . self::json($config->ga4Id) . ');';
        }
        if ($config->adsId !== '') {
            $js .= "gtag('config'," . self::json($config->adsId) . ',' . self::json(['allow_enhanced_conversions' => true]) . ');';
        }

        return '<script async src="https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($config->loaderId()) . '"></script>'
            . "\n<script>" . $js . "</script>\n";
    }

    /**
     * Complianz banner -> Consent Mode update. Registered in <head> so it is in place
     * before Complianz replays a returning visitor's stored choice.
     * statistics -> analytics_storage; marketing -> ad_storage, ad_user_data, ad_personalization.
     */
    private static function complianzBridge(): string
    {
        $denied = self::json([
            'ad_storage' => 'denied',
            'ad_user_data' => 'denied',
            'ad_personalization' => 'denied',
            'analytics_storage' => 'denied',
        ]);

        return "document.addEventListener('cmplz_fire_categories',function(e){"
            . "var c=(e.detail&&e.detail.categories)||[];"
            . "var s=c.indexOf('statistics')>-1?'granted':'denied',m=c.indexOf('marketing')>-1?'granted':'denied';"
            . "gtag('consent','update',{ad_storage:m,ad_user_data:m,ad_personalization:m,analytics_storage:s});});"
            . "document.addEventListener('cmplz_revoke',function(){gtag('consent','update'," . $denied . ');});';
    }

    public static function commands(array $commands): string
    {
        if ($commands === []) {
            return '';
        }

        return '<script>(function(c){if(typeof gtag==="function"){c.forEach(function(a){gtag.apply(null,a);});}})('
            . self::json(array_values($commands)) . ");</script>\n";
    }

    /** Page data read lazily by assets/js/cb-measurement.js (block cart/checkout events). */
    public static function data(array $data): string
    {
        return '<script>window.cbMeasurement=' . self::json($data) . ";</script>\n";
    }

    /** Hidden element returned as a WooCommerce cart fragment after AJAX add/remove. */
    public static function queueFragment(array $commands): string
    {
        return '<div class="cb-measurement-queue" hidden data-commands="'
            . htmlspecialchars(self::json(array_values($commands)), ENT_QUOTES, 'UTF-8') . '"></div>';
    }

    /**
     * Thank-you page: once Google's tag script (gtag.js) has loaded (so it could send the
     * purchase), tell the shop. Orders without this ping are the ones the
     * server-side backup uploads. See openapi.yaml.
     */
    public static function tagSeenPing(string $ajaxUrl, int $orderId, string $orderKey): string
    {
        $body = ['action' => 'cb_measurement_tag_seen', 'order_id' => (string) $orderId, 'key' => $orderKey];

        return '<script>(function(u,d){var sent=false;function ping(){'
            . 'if(!sent&&window.google_tag_manager&&navigator.sendBeacon){sent=true;navigator.sendBeacon(u,new URLSearchParams(d));}}'
            . "if(document.readyState==='complete'){setTimeout(ping,1500);}else{window.addEventListener('load',function(){setTimeout(ping,1500);});}})("
            . self::json($ajaxUrl) . ',' . self::json($body) . ");</script>\n";
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, self::JSON_FLAGS);
    }
}
