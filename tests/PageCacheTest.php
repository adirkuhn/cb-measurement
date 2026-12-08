<?php

use CbMeasurement\WooCommerce\PageCache;
use PHPUnit\Framework\TestCase;

final class PageCacheTest extends TestCase
{
    public function test_exclude_marks_page_uncacheable_for_page_caches(): void
    {
        PageCache::exclude();

        $this->assertTrue(defined('DONOTCACHEPAGE') && DONOTCACHEPAGE);
    }
}
