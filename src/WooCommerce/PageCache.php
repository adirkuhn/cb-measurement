<?php

namespace CbMeasurement\WooCommerce;

/**
 * Keeps one-off, visitor-specific events out of full-page caches.
 * A cached page would replay them to every later visitor.
 */
final class PageCache
{
    public static function exclude(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // Honoured by AKantio Cache and most page cache plugins.
        }
    }
}
