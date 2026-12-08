<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a tool hands back: the data for the AI app, a one-line summary for the activity log, and the
 * settings history entry a change made (for Undo).
 */
final class Outcome
{
    /** @var array<string, mixed> */
    public array $data;

    public string $summary;

    public ?int $snapshotId;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data, string $summary, ?int $snapshotId = null)
    {
        $this->data       = $data;
        $this->summary    = $summary;
        $this->snapshotId = $snapshotId;
    }
}
