<?php

namespace Builderius\Bundle\ImportExportBundle\Model;

class BatchJob
{
    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETE = 'complete';
    const STATUS_FAILED = 'failed';
    const STATUS_CANCELLED = 'cancelled';

    /**
     * The one-job-at-a-time option, as it was.
     *
     * Kept only so a job in flight when the plugin updates is not lost: it is
     * migrated to its own key the first time anything looks for jobs, and then
     * this name is never written again.
     */
    const LEGACY_OPTION_KEY = 'builderius_batch_job';

    /** Each job now lives under its own option, `<prefix><id>`. */
    const OPTION_PREFIX = 'builderius_batch_job_';

    /**
     * Which kinds of job may not run at the same time as each other.
     *
     * Jobs sharing a lock group are mutually exclusive; a kind absent from this
     * list conflicts with nothing and may always start.
     *
     * `content` is everything that rewrites the site's templates, components,
     * settings or WP data: two of those at once interleave writes to the same
     * entities, and an export running during an import packs a half-imported
     * state and calls it a release.
     *
     * Image import is deliberately not in a group. It only adds attachments -
     * nothing else reads or writes them mid-flight - so making someone wait for
     * a release export before they can paste a page would be a rule with no
     * reason behind it.
     */
    private const LOCK_GROUPS = [
        'import' => 'content',
        'starter' => 'content',
        'export' => 'content',
    ];

    /**
     * How long a job may go without advancing before the slot is taken from it.
     *
     * There is one slot for the whole site, and nothing used to expire it. A PHP
     * fatal, a timeout, or a closed tab mid-loop left `processing` behind, and
     * from then on EVERY batch job on the site refused to start with a 409 that
     * explained nothing - a starter install wedged at 28/29 made the installer
     * look permanently broken.
     *
     * Every request advances at least one item, so five minutes of silence means
     * nobody is driving it any more. Long enough that a slow download or a big
     * post batch is never mistaken for a corpse.
     */
    const STALE_AFTER_SECONDS = 300;

    /**
     * How long a finished job's record is kept before it is swept.
     *
     * Each job now has its own option, and a finished one is never stale - so
     * without this they would accumulate in `wp_options` for the life of the
     * site, one row per import anyone has ever run. An hour is long enough for
     * any screen to read the outcome and far short of forever.
     *
     * The record is removed, not the work: `cleanup()` is not called here,
     * because a completed job's artifacts are its deliverable.
     */
    const FINISHED_RETENTION_SECONDS = 3600;

    private string $id;
    private string $type;
    private string $status;
    private string $phase = '';
    private int $totalItems = 0;
    private int $processedItems = 0;
    private string $currentItem = '';
    private array $errors = [];
    private int $startedAt;
    /** Last time this job showed a sign of life, not just when it began. */
    private int $lastProgressAt;
    private ?int $completedAt = null;
    private array $data = [];

    public function __construct(string $type)
    {
        $this->id = $type . '_' . time() . '_' . wp_rand(1000, 9999);
        $this->type = $type;
        $this->status = self::STATUS_PENDING;
        $this->startedAt = time();
        $this->lastProgressAt = $this->startedAt;
    }

    /** One job by id, whoever started it. */
    public static function find(string $id): ?self
    {
        self::migrateLegacyJob();

        $data = get_option(self::OPTION_PREFIX . $id);

        return is_array($data) ? self::fromArray($data) : null;
    }

    /**
     * Every job the site is holding, newest first, with abandoned ones cleared.
     *
     * Enumerated straight from the options table by name prefix rather than kept
     * in an index. An index is a second thing to write on every start and finish,
     * and two simultaneous starts would read-modify-write it and lose one of the
     * entries - which is exactly the kind of failure this whole change exists to
     * remove. `option_name` is unique and indexed, so a prefix match is cheap.
     *
     * @return self[]
     */
    public static function all(bool $clearAbandoned = true): array
    {
        global $wpdb;

        self::migrateLegacyJob();

        $names = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like(self::OPTION_PREFIX) . '%'
            )
        );

        $jobs = [];
        foreach ((array) $names as $name) {
            $data = get_option($name);
            if (!is_array($data) || !isset($data['id'], $data['type'], $data['status'])) {
                continue;
            }
            $job = self::fromArray($data);

            if ($clearAbandoned && $job->isFinishedAndExpired()) {
                $job->delete();
                continue;
            }

            if ($clearAbandoned && $job->isStale()) {
                error_log(sprintf(
                    '[Builderius] batch job %s (%s, phase %s, %d/%d) had not advanced for %ds and '
                    . 'was cleared.',
                    $job->getId(),
                    $job->getType(),
                    $job->getPhase() ?: 'none',
                    $job->getProcessedItems(),
                    $job->getTotalItems(),
                    $job->getSecondsIdle()
                ));
                $job->cleanup();
                $job->delete();
                continue;
            }

            $jobs[] = $job;
        }

        usort($jobs, static fn (self $a, self $b): int => $b->startedAt <=> $a->startedAt);

        return $jobs;
    }

    /** Whether any job of these kinds is running right now. */
    public static function isRunning(array $types): bool
    {
        foreach (self::all() as $job) {
            if ($job->getStatus() === self::STATUS_PROCESSING && in_array($job->getType(), $types, true)) {
                return true;
            }
        }

        return false;
    }

    public function save(): void
    {
        update_option(self::OPTION_PREFIX . $this->id, $this->toArray(), false);
    }

    public function delete(): void
    {
        delete_option(self::OPTION_PREFIX . $this->id);
    }

    /**
     * Move a job written under the single old option into its own key.
     *
     * A site updating mid-import would otherwise lose track of it: the endpoints
     * would find nothing, the browser would keep asking about an id that no
     * longer exists, and the import would sit unfinished with its temporary files
     * still on disk.
     */
    private static function migrateLegacyJob(): void
    {
        $data = get_option(self::LEGACY_OPTION_KEY);
        if (!is_array($data) || !isset($data['id'])) {
            return;
        }

        if (get_option(self::OPTION_PREFIX . $data['id']) === false) {
            update_option(self::OPTION_PREFIX . $data['id'], $data, false);
        }
        delete_option(self::LEGACY_OPTION_KEY);
    }

    public static function fromArray(array $data): self
    {
        $job = new self($data['type']);
        $job->id = $data['id'];
        $job->status = $data['status'];
        $job->phase = $data['phase'] ?? '';
        $job->totalItems = $data['total_items'] ?? 0;
        $job->processedItems = $data['processed_items'] ?? 0;
        $job->currentItem = $data['current_item'] ?? '';
        $job->errors = $data['errors'] ?? [];
        $job->startedAt = $data['started_at'];
        // Jobs written before this field existed: treat the start as the last
        // sign of life, which is the most pessimistic reading and the right one.
        $job->lastProgressAt = $data['last_progress_at'] ?? $data['started_at'];
        $job->completedAt = $data['completed_at'] ?? null;
        $job->data = $data['data'] ?? [];

        return $job;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'phase' => $this->phase,
            'total_items' => $this->totalItems,
            'processed_items' => $this->processedItems,
            'current_item' => $this->currentItem,
            'errors' => $this->errors,
            'failure_detail' => $this->getDataValue('failure_detail'),
            'started_at' => $this->startedAt,
            'last_progress_at' => $this->lastProgressAt,
            'completed_at' => $this->completedAt,
            'data' => $this->data,
        ];
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'phase' => $this->phase,
            'total_items' => $this->totalItems,
            'processed_items' => $this->processedItems,
            'current_item' => $this->currentItem,
            'errors' => $this->errors,
            'started_at' => $this->startedAt,
            'last_progress_at' => $this->lastProgressAt,
            'completed_at' => $this->completedAt,
        ];
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->lastProgressAt = time();
        $this->status = $status;
    }

    public function getPhase(): string
    {
        return $this->phase;
    }

    public function setPhase(string $phase): void
    {
        $this->lastProgressAt = time();
        $this->phase = $phase;
    }

    public function getTotalItems(): int
    {
        return $this->totalItems;
    }

    public function setTotalItems(int $totalItems): void
    {
        $this->totalItems = $totalItems;
    }

    public function getProcessedItems(): int
    {
        return $this->processedItems;
    }

    public function setProcessedItems(int $processedItems): void
    {
        $this->lastProgressAt = time();
        $this->processedItems = $processedItems;
    }

    public function incrementProcessedItems(int $count = 1): void
    {
        $this->lastProgressAt = time();
        $this->processedItems += $count;
    }

    public function getCurrentItem(): string
    {
        return $this->currentItem;
    }

    public function setCurrentItem(string $currentItem): void
    {
        $this->lastProgressAt = time();
        $this->currentItem = $currentItem;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function addError(string $error): void
    {
        $this->errors[] = $error;
    }

    public function getStartedAt(): int
    {
        return $this->startedAt;
    }

    public function getCompletedAt(): ?int
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?int $completedAt): void
    {
        $this->completedAt = $completedAt;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function setData(array $data): void
    {
        $this->data = $data;
    }

    public function getDataValue(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function setDataValue(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function markComplete(): void
    {
        $this->status = self::STATUS_COMPLETE;
        $this->completedAt = time();
        $this->currentItem = '';
    }

    public function markFailed(string $error): void
    {
        $this->status = self::STATUS_FAILED;
        $this->completedAt = time();
        $this->addError($error);
    }

    public function markCancelled(): void
    {
        $this->status = self::STATUS_CANCELLED;
        $this->completedAt = time();
    }

    /**
     * Clean up temp files associated with this job.
     */
    public function cleanup(): void
    {
        $workDir = $this->getDataValue('work_dir');
        if ($workDir && is_dir($workDir)) {
            $filesystem = self::getFileSystem();
            $filesystem->rmdir($workDir, true);
        }

        $zipPath = $this->getDataValue('zip_path');
        if ($zipPath && file_exists($zipPath)) {
            @unlink($zipPath);
        }
    }

    private static function getFileSystem(): \WP_Filesystem_Base
    {
        global $wp_filesystem;

        if (!$wp_filesystem) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        return $wp_filesystem;
    }

    /**
     * Whether nothing has driven this job for long enough to call it abandoned.
     *
     * Only a job still claiming to be `processing` can be: a complete, failed or
     * cancelled one is not holding anything.
     */
    public function isStale(int $seconds = self::STALE_AFTER_SECONDS): bool
    {
        return $this->status === self::STATUS_PROCESSING
            && (time() - $this->lastProgressAt) >= $seconds;
    }

    /** A job that ended long enough ago that nothing is still reading it. */
    public function isFinishedAndExpired(int $seconds = self::FINISHED_RETENTION_SECONDS): bool
    {
        if (in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true)) {
            return false;
        }

        $ended = $this->completedAt ?? $this->lastProgressAt;

        return (time() - $ended) >= $seconds;
    }

    public function getSecondsIdle(): int
    {
        return max(0, time() - $this->lastProgressAt);
    }

    /** The lock group a kind of job belongs to, or null when it conflicts with nothing. */
    public static function lockGroup(string $type): ?string
    {
        return self::LOCK_GROUPS[$type] ?? null;
    }

    /**
     * May a job of this kind start, and if not, what is in the way?
     *
     * Two things happen here, and they used to be one. Abandoned jobs are
     * cleared - a job that died mid-flight used to keep the slot forever, and
     * every later start refused with a 409 that named nothing. And what remains
     * is checked only against jobs it actually conflicts with: a kind with no
     * lock group may always start, and one with a group waits only for its own
     * group.
     *
     * @return array|null null when the job may start; otherwise the job in the
     *                    way, as the API reports it, plus `seconds_idle`.
     */
    public static function claimSlot(string $type): ?array
    {
        $group = self::lockGroup($type);
        $running = self::all();

        if ($group === null) {
            return null;
        }

        foreach ($running as $job) {
            if ($job->getStatus() !== self::STATUS_PROCESSING) {
                continue;
            }
            if (self::lockGroup($job->getType()) !== $group) {
                continue;
            }

            return $job->toPublicArray() + ['seconds_idle' => $job->getSecondsIdle()];
        }

        return null;
    }

    /**
     * A sentence naming what is holding the slot, for the screen that was
     * refused. "Another batch job is already running" told the user nothing they
     * could act on.
     */
    public static function describeBlocking(array $job): string
    {
        $what = [
            'import' => __('A release import', 'builderius'),
            'export' => __('A release export', 'builderius'),
            'starter' => __('A starter installation', 'builderius'),
            'html_images' => __('An image import', 'builderius'),
        ][$job['type'] ?? ''] ?? __('Another batch job', 'builderius');

        if (($job['total_items'] ?? 0) > 0) {
            return sprintf(
                /* translators: 1: what kind of job, 2: items done, 3: items total */
                __('%1$s is running (%2$d of %3$d done). Wait for it to finish, or cancel it, and try again.', 'builderius'),
                $what,
                (int) $job['processed_items'],
                (int) $job['total_items']
            );
        }

        return sprintf(
            /* translators: %s: what kind of job */
            __('%s is running. Wait for it to finish, or cancel it, and try again.', 'builderius'),
            $what
        );
    }
}
