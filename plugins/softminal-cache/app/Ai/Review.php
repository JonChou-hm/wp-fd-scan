<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a call that needs the owner's approval would do, worked out before anything happens: the
 * arguments in one fixed form (the approval is bound to exactly these), one line for the owner, and
 * the details (counts from a dry run, the settings that would change).
 */
final class Review
{
    /** @var array<string, mixed> */
    public array $args;

    public string $summary;

    /** @var list<string> */
    public array $details;

    /**
     * @param array<string, mixed> $args
     * @param list<string>         $details
     */
    public function __construct(array $args, string $summary, array $details = [])
    {
        $this->args    = $args;
        $this->summary = $summary;
        $this->details = $details;
    }
}
