<?php

use CbMeasurement\ClickId;
use PHPUnit\Framework\TestCase;

final class ClickIdTest extends TestCase
{
    public function test_reads_the_gclid_from_the_landing_url(): void
    {
        $id = ClickId::fromLandingUrl('https://cantinhobrasileiro.nl/finalizar-compra/?_gl=1*abc&gclid=Cj0KCQiA_abc-123XYZ');

        $this->assertSame('gclid', $id?->type);
        $this->assertSame('Cj0KCQiA_abc-123XYZ', $id?->value);
    }

    public function test_falls_back_to_ios_click_ids(): void
    {
        $this->assertSame('gbraid', ClickId::fromLandingUrl('https://x.nl/?gbraid=0AAAAAoabcDEF123')?->type);
        $this->assertSame('wbraid', ClickId::fromLandingUrl('https://x.nl/?wbraid=CjkKCQiAabcdef12')?->type);
    }

    public function test_prefers_gclid_when_several_are_present(): void
    {
        $this->assertSame('gclid', ClickId::fromLandingUrl('https://x.nl/?gbraid=0AAAAAoabcDEF123&gclid=Cj0KCQiAabcdef')?->type);
    }

    public function test_no_or_malformed_click_id_gives_null(): void
    {
        $this->assertNull(ClickId::fromLandingUrl('https://x.nl/?utm_source=google'));
        $this->assertNull(ClickId::fromLandingUrl('https://x.nl/?gclid=<script>'));
        $this->assertNull(ClickId::fromLandingUrl('https://x.nl/?gclid=short'));
        $this->assertNull(ClickId::fromLandingUrl(''));
    }
}
