<?php
namespace OwnerTrail\Scan;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\DirectoryClient;
use OwnerTrail\Api\SvnLogClient;
use OwnerTrail\Detect\EventDeduplicator;
use OwnerTrail\Detect\RuleEngine;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Score\TrustScore;
use OwnerTrail\Storage\EventRepositoryInterface;
use OwnerTrail\Storage\StateRecord;
use OwnerTrail\Storage\StateRepositoryInterface;
use OwnerTrail\Support\ClockInterface;
use OwnerTrail\Support\HooksInterface;
use OwnerTrail\Support\NullHooks;

final class ScanRunner
{
    const BACKFILL_LIMIT = 200;
    const INCREMENTAL_LIMIT = 100;
    const RECENT_WINDOW_DAYS = 90;
    const SCORING_WINDOW_DAYS = 180;
    const DAY = 86400;

    /** @var DirectoryClient */
    private $directory;
    /** @var SvnLogClient */
    private $svn;
    /** @var StateRepositoryInterface */
    private $state;
    /** @var EventRepositoryInterface */
    private $events;
    /** @var RuleEngine */
    private $rules;
    /** @var ClockInterface */
    private $clock;
    /** @var string|null */
    private $wpVersion;
    /** @var HooksInterface */
    private $hooks;

    public function __construct(
        DirectoryClient $directory,
        SvnLogClient $svn,
        StateRepositoryInterface $state,
        EventRepositoryInterface $events,
        RuleEngine $rules,
        ClockInterface $clock,
        ?string $wpVersion = null,
        ?HooksInterface $hooks = null
    ) {
        $this->directory = $directory;
        $this->svn = $svn;
        $this->state = $state;
        $this->events = $events;
        $this->rules = $rules;
        $this->clock = $clock;
        $this->wpVersion = $wpVersion;
        $this->hooks = $hooks === null ? new NullHooks() : $hooks;
    }

    /** @param array{file:string, name:string, version:string, origin_hint:string|null} $entry */
    public function scanSlug(string $slug, array $entry): StateRecord
    {
        $now = $this->clock->now();
        $previous = $this->state->find($slug);

        if (!\OwnerTrail\Scan\InventoryCollector::isLocalSlug($slug)) {
            return $this->fail($previous, $slug, $now, 'Unsupported plugin slug');
        }

        // A folder name wordpress.org could never use (capitals, underscores)
        // is a plugin from elsewhere: not in the directory, nothing to ask.
        $info = SvnLogClient::isValidSlug($slug) ? $this->directory->fetch($slug) : \OwnerTrail\Model\PluginInfo::notFound($slug);
        if ($info === null) {
            // Transport failure. Keep everything we already know; a network
            // blip must never look like a plugin disappearing.
            return $this->fail($previous, $slug, $now, 'Could not reach api.wordpress.org');
        }

        $current = $this->buildSnapshot($slug, $entry, $info, $previous);
        $this->attachCommitHistory($current, $previous);

        // The rule engine (and its dedupe window) must see only the recent
        // 90-day history; DormantRevivalRule's escalation check depends on
        // exactly that window. Scoring needs a wider 180-day window so the
        // half-weight decay band (90-180 days) can apply.
        $recent = $this->events->forSlugSince($slug, $now - (self::RECENT_WINDOW_DAYS * self::DAY));
        $scoringWindow = $this->events->forSlugSince($slug, $now - (self::SCORING_WINDOW_DAYS * self::DAY));
        $previousSnapshot = $previous === null ? null : $previous->snapshot;

        $candidates = $this->rules->run($current, $previousSnapshot, $recent, $this->clock);
        $kept = EventDeduplicator::filter($candidates, $recent, $now);

        foreach ($kept as $event) {
            $this->applyEventSeverityFilter($event);
            $insertedId = $this->events->insert($event);

            if ($insertedId <= 0) {
                // insert() deliberately returns 0 (and leaves $event->id at
                // 0) on a $wpdb write failure -- see EventRepository::insert()'s
                // own comment. ownertrail_event_detected promises "once per newly
                // PERSISTED finding", with an id already set; firing it here
                // would hand a webhook add-on a finding that is not actually
                // in the database, with id = 0.
                continue;
            }

            // Fired after the event is persisted, so a handler that queries
            // the database (a webhook, a ticketing add-on) sees it.
            //
            // @since 1.0.0
            $this->hooks->doAction('ownertrail_event_detected', array('event' => $event, 'snapshot' => $current));
        }

        $scoringEvents = array_merge($scoringWindow, $kept);
        $score = TrustScore::calculate($current, $scoringEvents, $now, $this->wpVersion);
        $score = $this->applyTrustScoreFilter($score, $current, $scoringEvents);

        $record = new StateRecord(
            $current,
            $score,
            $previous === null ? false : $previous->muted,
            $now,
            null
        );

        $this->state->save($record);

        // Once per plugin scanned, after persistence. Does not fire from
        // fail() below: a transport failure or an invalid slug never
        // completed a scan in the sense an add-on would expect.
        //
        // @since 1.0.0
        $this->hooks->doAction('ownertrail_scan_complete', array('record' => $record, 'events' => $kept));

        return $record;
    }

    /**
     * Reclassifies $event->severity via ownertrail_event_severity, in place.
     *
     * @since 1.0.0
     */
    private function applyEventSeverityFilter(Event $event): void
    {
        $severity = $this->hooks->applyFilters('ownertrail_event_severity', $event->severity, array('event' => $event));

        // Allow-list against the severities the plugin already defines;
        // anything unrecognised (including a non-string) keeps the original
        // rather than persisting a value nothing else in the plugin knows
        // how to rank or label.
        if (is_string($severity) && in_array($severity, self::knownSeverities(), true)) {
            $event->severity = $severity;
        }
    }

    /**
     * Fires ownertrail_trust_score.
     *
     * @param Event[] $events The events the score was computed from.
     *
     * @since 1.0.0
     */
    private function applyTrustScoreFilter(?int $score, Snapshot $snapshot, array $events): ?int
    {
        $filtered = $this->hooks->applyFilters('ownertrail_trust_score', $score, array('snapshot' => $snapshot, 'events' => $events));

        if ($filtered === null) {
            return null;
        }

        if (is_int($filtered)) {
            return max(0, min(100, $filtered));
        }

        // Anything else (a string, a float, an array...) is nonsense: keep
        // the score this scan actually computed.
        return $score;
    }

    /** @return string[] */
    private static function knownSeverities(): array
    {
        return array(Event::SEVERITY_INFO, Event::SEVERITY_LOW, Event::SEVERITY_MEDIUM, Event::SEVERITY_HIGH);
    }

    private function buildSnapshot(string $slug, array $entry, \OwnerTrail\Model\PluginInfo $info, ?StateRecord $previous): Snapshot
    {
        $snapshot = new Snapshot($slug);
        $snapshot->isFirstScan = ($previous === null);
        $snapshot->pluginFile = isset($entry['file']) ? (string) $entry['file'] : null;
        $snapshot->installedVersion = isset($entry['version']) ? (string) $entry['version'] : null;
        $snapshot->foundInDirectory = $info->found;

        if (!$info->found) {
            // Distinguish "was in the directory and is now gone" (still
            // scoreable, and not a contradictory R5) from "never listed".
            // A closed plugin was listed, even if this is the first scan.
            $wasInDirectory = $info->closed || ($previous !== null && $previous->snapshot->foundInDirectory);
            $snapshot->closedOnDirectory = $info->closed;
            $snapshot->closedDate = $info->closedDate;
            $snapshot->closedReason = $info->closedReason;

            if ($wasInDirectory) {
                $snapshot->origin = Snapshot::ORIGIN_DIRECTORY;
            } else {
                $hint = isset($entry['origin_hint']) ? $entry['origin_hint'] : null;
                $snapshot->origin = $hint === Snapshot::ORIGIN_PREMIUM ? Snapshot::ORIGIN_PREMIUM : Snapshot::ORIGIN_UNKNOWN;
            }
            $snapshot->name = isset($entry['name']) ? (string) $entry['name'] : $info->name;

            if ($previous !== null) {
                $snapshot->committers = $previous->snapshot->committers;
                $snapshot->lastCommitRev = $previous->snapshot->lastCommitRev;
                $snapshot->lastCommitDate = $previous->snapshot->lastCommitDate;
                $snapshot->directoryVersion = $previous->snapshot->directoryVersion;
            }

            return $snapshot;
        }

        $snapshot->origin = Snapshot::ORIGIN_DIRECTORY;
        $snapshot->name = $info->name !== null ? $info->name : (isset($entry['name']) ? (string) $entry['name'] : null);
        $snapshot->directoryVersion = $info->version;
        $snapshot->author = $info->author;
        $snapshot->contributors = $info->contributors;
        $snapshot->lastUpdated = $info->lastUpdated;
        $snapshot->added = $info->added;
        $snapshot->activeInstalls = $info->activeInstalls;
        $snapshot->testedUpTo = $info->testedUpTo;
        $snapshot->supportThreads = $info->supportThreads;
        $snapshot->supportThreadsResolved = $info->supportThreadsResolved;

        return $snapshot;
    }

    private function attachCommitHistory(Snapshot $current, ?StateRecord $previous): void
    {
        $knownCommitters = $previous === null ? array() : $previous->snapshot->committers;
        $knownRevision = $previous === null ? null : $previous->snapshot->lastCommitRev;
        $knownDate = $previous === null ? null : $previous->snapshot->lastCommitDate;

        $current->committers = $knownCommitters;
        $current->lastCommitRev = $knownRevision;
        $current->lastCommitDate = $knownDate;

        if ($current->origin !== Snapshot::ORIGIN_DIRECTORY) {
            return;
        }

        $head = $this->svn->headRevision($current->slug);
        if ($head === null) {
            $current->svnAvailable = false;

            return;
        }

        $endRevision = $knownRevision === null ? 1 : ($knownRevision + 1);
        // A state record can exist while lastCommitRev is still null (a
        // plugin with no commits yet, or a record written before SVN ever
        // succeeded). That next scan is still a backfill and must be
        // allowed BACKFILL_LIMIT revisions, not the narrower incremental one.
        $limit = $knownRevision === null ? self::BACKFILL_LIMIT : self::INCREMENTAL_LIMIT;

        $commits = $this->svn->fetchLog($current->slug, $head, $endRevision, $limit);
        if ($commits === null) {
            $current->svnAvailable = false;

            return;
        }
        // A full page means older revisions in the range were left out:
        // page back to the known revision, so no committer is skipped.
        $page = $commits;
        for ($pages = 0; $knownRevision !== null && count($page) === $limit && $pages < 10; $pages++) {
            $oldest = min(array_map(static function ($commit) {
                return (int) $commit->revision;
            }, $page));
            if ($oldest - 1 < $endRevision) {
                break;
            }
            $page = $this->svn->fetchLog($current->slug, $oldest - 1, $endRevision, $limit);
            if ($page === null) {
                $current->svnAvailable = false;

                return;
            }
            $commits = array_merge($commits, $page);
        }

        $current->committers = CommitterTimeline::merge($knownCommitters, $commits);

        foreach ($commits as $commit) {
            if ($current->lastCommitRev === null || $commit->revision > $current->lastCommitRev) {
                $current->lastCommitRev = $commit->revision;
                $current->lastCommitDate = $commit->date;
            }
        }
    }

    private function fail(?StateRecord $previous, string $slug, int $now, string $message): StateRecord
    {
        $snapshot = $previous === null ? new Snapshot($slug) : $previous->snapshot;

        $record = new StateRecord(
            $snapshot,
            $previous === null ? null : $previous->trustScore,
            $previous === null ? false : $previous->muted,
            $now,
            $message
        );

        // Never persist a baseline built from nothing: a plugin that has
        // never scanned successfully must retry clean on the next tick
        // rather than have this bare, guessed snapshot poison every scan
        // that follows it. A missing row is far better than that.
        if ($previous !== null) {
            $this->state->save($record);
        }

        return $record;
    }
}
