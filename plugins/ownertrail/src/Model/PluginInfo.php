<?php
namespace OwnerTrail\Model;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class PluginInfo
{
    /** @var bool */
    public $found = true;
    /** @var string */
    public $slug;
    /** @var string|null */
    public $name;
    /** @var string|null */
    public $version;
    /** @var string|null */
    public $author;
    /** @var string[] */
    public $contributors = array();
    /** @var string|null UTC, Y-m-d H:i:s */
    public $lastUpdated;
    /** @var string|null Y-m-d */
    public $added;
    /** @var int|null */
    public $activeInstalls;
    /** @var string|null */
    public $testedUpTo;
    /** @var int|null */
    public $supportThreads;
    /** @var int|null */
    public $supportThreadsResolved;
    /** @var bool wordpress.org closed it (it still answers 404, with the closure). */
    public $closed = false;
    /** @var string|null Y-m-d */
    public $closedDate;
    /** @var string|null wordpress.org's own words, e.g. "Security Issue". */
    public $closedReason;

    public function __construct(string $slug)
    {
        $this->slug = $slug;
    }

    public static function notFound(string $slug): self
    {
        $info = new self($slug);
        $info->found = false;

        return $info;
    }
}
