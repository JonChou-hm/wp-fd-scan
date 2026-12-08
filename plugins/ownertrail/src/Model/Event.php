<?php
namespace OwnerTrail\Model;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Event
{
    /** Malware: a shape no genuine file has (1.3.1). */
    const SEVERITY_CRITICAL = 'critical';
    const SEVERITY_HIGH = 'high';
    const SEVERITY_MEDIUM = 'medium';
    const SEVERITY_LOW = 'low';
    const SEVERITY_INFO = 'info';

    /** @var int|null */
    public $id;
    /** @var string */
    public $slug;
    /** @var string */
    public $ruleId;
    /** @var string */
    public $severity;
    /** @var string */
    public $summary;
    /** @var array */
    public $detail;
    /** @var int UTC unix seconds */
    public $detectedAt;
    /** @var int|null */
    public $acknowledgedAt;
    /** @var int|null */
    public $acknowledgedBy;
    /** @var int|null when the same finding was last seen again (1.3.1) */
    public $lastSeen;
    /** @var int how many checks have seen it (1.3.1) */
    public $seenCount = 1;
    /** @var string|null the note left when it was acknowledged (1.3.1) */
    public $ackNote;

    public function __construct(
        string $slug,
        string $ruleId,
        string $severity,
        string $summary,
        array $detail,
        int $detectedAt,
        ?int $id = null,
        ?int $acknowledgedAt = null,
        ?int $acknowledgedBy = null,
        ?int $lastSeen = null,
        int $seenCount = 1,
        ?string $ackNote = null
    ) {
        $this->slug = $slug;
        $this->ruleId = $ruleId;
        $this->severity = $severity;
        $this->summary = $summary;
        $this->detail = $detail;
        $this->detectedAt = $detectedAt;
        $this->id = $id;
        $this->acknowledgedAt = $acknowledgedAt;
        $this->acknowledgedBy = $acknowledgedBy;
        $this->lastSeen = $lastSeen;
        $this->seenCount = max(1, $seenCount);
        $this->ackNote = $ackNote;
    }

    /** Serious enough for the alert email, the admin notice and the "may be compromised" banner. */
    public static function serious(string $severity): bool
    {
        return self::severityRank($severity) >= self::severityRank(self::SEVERITY_HIGH);
    }

    public static function severityRank(string $severity): int
    {
        $ranks = array(
            self::SEVERITY_INFO => 1,
            self::SEVERITY_LOW => 2,
            self::SEVERITY_MEDIUM => 3,
            self::SEVERITY_HIGH => 4,
            self::SEVERITY_CRITICAL => 5,
        );

        return isset($ranks[$severity]) ? $ranks[$severity] : 0;
    }
}
