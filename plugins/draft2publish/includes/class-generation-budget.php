<?php
/**
 * Wall-clock budgets for scheduled runs.
 *
 * The budget only bounds D2P's own transports (provider calls and source
 * fetches). It never intercepts WordPress HTTP globally, never changes
 * verification policy, and never changes the publish status.
 */
if (!defined('ABSPATH')) exit;

class D2P_Generation_Budget {
    // Scheduled cron sets set_time_limit(PHP_LIMIT_SECONDS); the run budget leaves 120s of slack under it.
    const PHP_LIMIT_SECONDS = 1200;
    const RUN_SECONDS = 1080;
    const DISCOVERY_SECONDS = 480;
    const DISCOVERY_PRIMARY_SECONDS = 300;
    const DISCOVERY_BACKUP_SECONDS = 180;
    const FINALIZE_RESERVE = 30;
    // A Scout fallback topic needs at least this much discovery time left.
    const DISCOVERY_FALLBACK_MIN = 60;
    const CHECKPOINT_INTERVAL = 30;
    // A run that wrote nothing for this long is dead (checkpoint reconcile and status UI).
    const STALE_RUN_SECONDS = 1500;

    // Seconds held back for the featured image. Gemini: 2 x 60s + ~1s + ~30s download.
    const IMAGE_RESERVE_GEMINI = 150;
    // Other providers allow 120s per attempt (2 attempts + download).
    const IMAGE_RESERVE_OTHER = 270;
    // Per in-content image (one attempt + download), used to decide before they start.
    const IMAGE_EACH_GEMINI = 75;
    const IMAGE_EACH_OTHER = 135;

    // Time each optional step needs before it may start.
    const STEP_TAGS = 45;
    const STEP_FINAL_REVIEW = 150;
    const STEP_REPAIR = 90;
    const STEP_SOURCE_FETCH = 105;
    const STEP_WRITER_EXPANSION = 180;
    const STEP_OFFICIAL_PASS = 90;

    private $deadline;
    private $discovery_deadline = null;
    private $topic_deadline = null;
    private $backup_used = false;
    private $log;
    private $checkpoint;
    private $notices = array();
    private $image_reserve = 0;
    private $skipped = array();
    private $last_write = 0;
    private $last_stage = null;
    private $last_status = null;

    /**
     * @param int|float $image_reserve Seconds held back for the mandatory featured image.
     * @param float|null $started Process/cron start time; the run deadline is anchored to it.
     */
    public function __construct($log, $checkpoint = null, $image_reserve = self::IMAGE_RESERVE_GEMINI, $started = null) {
        $this->deadline = ($started === null ? $this->now() : min($started, $this->now())) + self::RUN_SECONDS;
        $this->log = $log;
        $this->checkpoint = $checkpoint;
        $this->image_reserve = max(0, (float) $image_reserve);
    }

    protected function now() { return microtime(true); }

    public static function image_reserve_for($is_gemini) {
        return $is_gemini ? self::IMAGE_RESERVE_GEMINI : self::IMAGE_RESERVE_OTHER;
    }

    /** One-line description of the configured budgets, for the run log. */
    public function describe() {
        return sprintf('Scheduled budgets: run=%ds discovery=%ds finalization_reserve=%ds image_reserve=%ds',
            self::RUN_SECONDS, self::DISCOVERY_SECONDS, self::FINALIZE_RESERVE, (int) $this->image_reserve);
    }

    /** Time needed for $count in-content images plus the final save. */
    public static function in_content_images_need($count, $is_gemini) {
        return self::FINALIZE_RESERVE + max(0, (int) $count) * ($is_gemini ? self::IMAGE_EACH_GEMINI : self::IMAGE_EACH_OTHER);
    }

    public function remaining() { return max(0, $this->deadline - $this->now()); }

    /** Time left for optional steps: the image reserve stays intact until released. */
    private function usable_remaining() { return max(0, $this->remaining() - $this->image_reserve); }

    /** Release the image reserve; called right before the featured image step. */
    public function release_image_reserve() { $this->image_reserve = 0; }

    /**
     * The single discovery deadline (absolute time). The first call starts the clock;
     * every later discovery, rescue, relax and Scout pass shares it.
     */
    public function discovery_deadline() {
        if ($this->discovery_deadline === null) $this->discovery_deadline = $this->now() + self::DISCOVERY_SECONDS;
        return $this->discovery_deadline;
    }

    /** First topic, including every rescue/relax pass, gets at most five minutes. */
    public function discovery_topic_deadline() {
        if ($this->topic_deadline === null) {
            $this->topic_deadline = min($this->now() + self::DISCOVERY_PRIMARY_SECONDS,
                $this->discovery_deadline() - self::DISCOVERY_BACKUP_SECONDS);
        }
        return $this->topic_deadline;
    }

    /** Switch once to one backup topic; never reset the overall discovery clock. */
    public function begin_backup_topic() {
        if ($this->backup_used || $this->http_remaining($this->discovery_deadline()) < 1) return false;
        $this->backup_used = true;
        $this->topic_deadline = min($this->discovery_deadline(), $this->now() + self::DISCOVERY_BACKUP_SECONDS);
        call_user_func($this->log, 'info', 'Discovery backup topic: reserving up to 180s within the shared 480s budget.');
        return true;
    }

    /** Seconds a provider call or source fetch may still use (optionally bounded by a deadline). */
    public function http_remaining($deadline = null) {
        $remaining = max(0, $this->usable_remaining() - self::FINALIZE_RESERVE);
        if ($deadline !== null) $remaining = min($remaining, max(0, (float) $deadline - $this->now()));
        return $remaining;
    }

    /** True when the optional step has enough time left; otherwise records and logs the skip. */
    public function allow($step, $reserve, $required_for_review = false) {
        if ($this->usable_remaining() >= $reserve) return true;
        $this->skipped[] = array('step' => (string) $step, 'required' => (bool) $required_for_review);
        $this->notice('Skipping ' . $step . ': scheduled time budget reserved for final save and publishing.');
        return false;
    }

        /** Labels of skipped steps that leave the article review incomplete. Informational only. */
    public function skipped_required() {
        $labels = array();
        foreach ($this->skipped as $skip) if ($skip['required']) $labels[] = $skip['step'];
        return array_values(array_unique($labels));
    }

    private function notice($message) {
        if (isset($this->notices[$message])) return;
        $this->notices[$message] = true;
        call_user_func($this->log, 'warn', $message);
    }

    /** Log once that the budget refused a D2P request. */
    public function note_exhausted($message) { $this->notice($message); }

    public function attach() { $this->write_checkpoint('running', '', '', true); }

    /** Throttled progress record: on stage/status change, otherwise at most every 30 seconds. */
    public function touch($stage = '', $status = 'running') { $this->write_checkpoint($status, '', $stage, false); }

    public function finish($success, $reason) {
        $this->write_checkpoint($success ? 'completed' : 'failed', $reason, '', true);
    }

    private function write_checkpoint($status, $reason, $stage, $force) {
        if (!$this->checkpoint) return;
        $now = $this->now();
        if (!$force && $stage === $this->last_stage && $status === $this->last_status && $now - $this->last_write < self::CHECKPOINT_INTERVAL) return;
        $this->last_write = $now;
        $this->last_stage = $stage;
        $this->last_status = $status;
        call_user_func($this->checkpoint, $status, $reason);
    }
}
