<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Snapshot;

final class StateRecord
{
    /** @var Snapshot */
    public $snapshot;
    /** @var int|null */
    public $trustScore;
    /** @var bool */
    public $muted;
    /** @var int|null UTC unix seconds */
    public $lastScanned;
    /** @var string|null */
    public $scanError;

    public function __construct(
        Snapshot $snapshot,
        ?int $trustScore = null,
        bool $muted = false,
        ?int $lastScanned = null,
        ?string $scanError = null
    ) {
        $this->snapshot = $snapshot;
        $this->trustScore = $trustScore;
        $this->muted = $muted;
        $this->lastScanned = $lastScanned;
        $this->scanError = $scanError;
    }
}
