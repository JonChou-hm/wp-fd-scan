<?php

namespace SoftminalCache\App\Preload;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The pages still to preload: a short list of urgent addresses first, then the long list in
 * order with a position marker, so progress is one number and the long list never has to be rewritten.
 */
final class Queue
{
    /** @var list<string> */
    private array $urgent;

    /** @var list<string> */
    private array $lines;

    private int $position;

    /**
     * @param list<string> $urgent
     * @param list<string> $lines
     */
    public function __construct(array $urgent, array $lines, int $position)
    {
        $this->urgent   = $urgent;
        $this->lines    = $lines;
        $this->position = max(0, $position);
    }

    /** The next address, removing it from the queue; null when empty. */
    public function next(): ?string
    {
        if ($this->urgent !== []) {
            return (string) array_shift($this->urgent);
        }
        if ($this->position < count($this->lines)) {
            return $this->lines[$this->position++];
        }

        return null;
    }

    /** Addresses left to do. */
    public function remaining(): int
    {
        return count($this->urgent) + max(0, count($this->lines) - $this->position);
    }

    /** @return list<string> */
    public function urgent(): array
    {
        return $this->urgent;
    }

    public function position(): int
    {
        return $this->position;
    }
}
