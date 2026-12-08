<?php

namespace CbMeasurement;

/**
 * Per-visitor queue for events that happen during a request that renders no
 * page (form POST add-to-cart, AJAX add/remove). Drained into the next AJAX
 * response fragment or the next rendered page.
 */
final class EventQueue
{
    public const MAX = 20;

    /** @var callable(): ?array */
    private $load;
    /** @var callable(?array): void */
    private $save;

    public function __construct(callable $load, callable $save)
    {
        $this->load = $load;
        $this->save = $save;
    }

    public function push(array $command): void
    {
        $commands = $this->commands();
        $commands[] = $command;
        ($this->save)(array_slice($commands, -self::MAX));
    }

    public function drain(): array
    {
        $commands = $this->commands();
        if ($commands !== []) {
            ($this->save)(null);
        }

        return $commands;
    }

    private function commands(): array
    {
        $stored = ($this->load)();

        return is_array($stored)
            ? array_values(array_filter($stored, fn($command) => is_array($command) && isset($command[0], $command[1])))
            : [];
    }
}
