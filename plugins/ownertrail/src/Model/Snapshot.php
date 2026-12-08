<?php
namespace OwnerTrail\Model;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Snapshot
{
    const ORIGIN_DIRECTORY = 'directory';
    const ORIGIN_UNKNOWN = 'unknown';
    const ORIGIN_PREMIUM = 'premium';

    /** @var string */
    public $slug;
    /** @var string */
    public $origin = self::ORIGIN_DIRECTORY;
    /** @var string|null */
    public $name;
    /** @var string|null e.g. akismet/akismet.php */
    public $pluginFile;
    /** @var string|null */
    public $installedVersion;
    /** @var string|null */
    public $directoryVersion;
    /** @var string|null */
    public $author;
    /** @var string[] */
    public $contributors = array();
    /** @var array<string, array{first_rev:int, first_date:string, last_rev:int, last_date:string, commits:int}> */
    public $committers = array();
    /** @var int|null */
    public $lastCommitRev;
    /** @var string|null UTC Y-m-d H:i:s */
    public $lastCommitDate;
    /** @var string|null UTC Y-m-d H:i:s */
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
    /** @var bool */
    public $foundInDirectory = true;
    /** @var bool Transient: read from the directory on every scan, never persisted. */
    public $closedOnDirectory = false;
    /** @var string|null Y-m-d */
    public $closedDate;
    /** @var string|null */
    public $closedReason;
    /** @var bool */
    public $svnAvailable = true;
    /** @var bool Transient: true only on the very first scan of this slug. Never persisted. */
    public $isFirstScan = false;

    public function __construct(string $slug)
    {
        $this->slug = $slug;
    }

    /** @return string[] */
    public function committerNames(): array
    {
        return array_keys($this->committers);
    }
}
