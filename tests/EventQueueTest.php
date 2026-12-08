<?php

use CbMeasurement\EventQueue;
use PHPUnit\Framework\TestCase;

final class EventQueueTest extends TestCase
{
    private ?array $stored = null;

    private function queue(): EventQueue
    {
        return new EventQueue(fn() => $this->stored, function (?array $value): void {
            $this->stored = $value;
        });
    }

    public function test_drain_returns_pushed_commands_once(): void
    {
        $this->queue()->push(['event', 'add_to_cart', []]);
        $this->queue()->push(['event', 'remove_from_cart', []]);

        $this->assertSame(
            [['event', 'add_to_cart', []], ['event', 'remove_from_cart', []]],
            $this->queue()->drain()
        );
        $this->assertSame([], $this->queue()->drain());
    }

    public function test_keeps_only_most_recent_commands(): void
    {
        foreach (range(1, EventQueue::MAX + 5) as $i) {
            $this->queue()->push(['event', "e$i", []]);
        }

        $drained = $this->queue()->drain();

        $this->assertCount(EventQueue::MAX, $drained);
        $this->assertSame('e' . (EventQueue::MAX + 5), end($drained)[1]);
    }

    public function test_ignores_corrupt_storage(): void
    {
        $this->stored = ['not a command', ['event', 'ok', []]];

        $this->assertSame([['event', 'ok', []]], $this->queue()->drain());
    }
}
