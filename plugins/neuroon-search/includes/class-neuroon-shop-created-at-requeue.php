<?php

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Shop_Created_At_Requeue {

	const DONE_OPTION            = 'neuroon_shop_created_at_requeued';
	const CURSOR_OPTION          = 'neuroon_shop_created_at_requeue_cursor';
	const SCHEDULED_FOR_OPTION   = 'neuroon_shop_created_at_requeue_scheduled_for';
	const CHECKED_AT_OPTION      = 'neuroon_shop_created_at_requeue_checked_at';
	const FAILURES_OPTION        = 'neuroon_shop_created_at_requeue_failures';
	const BATCH_SIZE             = 200;
	const BACKGROUND_HOOK        = 'neuroon_shop_created_at_requeue_batch';
	const ACTION_GROUP           = 'neuroon-search';
	const PAUSE_SECONDS          = 60;
	const MAX_PAUSE_SECONDS      = 3600;
	const MAX_BACKOFF_STEPS      = 10;
	const CHECK_INTERVAL_SECONDS = 300;
	const LOCK_NAME              = 'neuroon_shop_created_at_requeue';
	const LOCK_TIMEOUT           = 120;
	const SCHEDULE_LOCK_NAME     = 'neuroon_shop_created_at_requeue_schedule';
	const SCHEDULE_LOCK_TIMEOUT  = 30;
	const OUTCOME_SKIPPED        = 0;
	const OUTCOME_SUCCEEDED      = 1;
	const OUTCOME_FAILED         = 2;

	public static function may_run_here() {
		return is_admin() && !wp_doing_ajax() && !wp_doing_cron() && current_user_can('manage_options');
	}

	public static function run_pending_batch() {
		if (!self::may_run_here()) {
			return 0;
		}

		return self::run_locked_batch();
	}

	public static function run_background_batch() {
		$outcome  = self::OUTCOME_FAILED;
		$requeued = 0;

		try {
			$requeued = self::run_locked_batch($outcome);
		} catch (\Throwable $error) {
			$outcome = self::OUTCOME_FAILED;
			neuroon_log(sprintf('Neuroon: shop created-at requeue batch failed: %s', $error->getMessage()));
		}

		if (!get_option(self::DONE_OPTION)) {
			self::record_outcome($outcome);
			self::schedule_next_pass(self::current_pause_seconds());
		}

		return $requeued;
	}

	public static function ensure_scheduled() {
		if (!self::check_is_due()) {
			return;
		}

		if (get_option(self::DONE_OPTION)) {
			self::remember_version();
			return;
		}

		self::record_check();

		try {
			self::close_for_fresh_install();

			if (!get_option(self::DONE_OPTION)) {
				self::schedule_next_pass(self::resume_delay_seconds());
			}
		} catch (\Throwable $error) {
			neuroon_log(sprintf('Neuroon: shop created-at requeue check failed: %s', $error->getMessage()));
		}
	}

	public static function register_hooks() {
		add_action('init', array(__CLASS__, 'ensure_scheduled'));
		add_action(self::BACKGROUND_HOOK, array(__CLASS__, 'run_background_batch'));
	}

	public static function unschedule_background() {
		if (function_exists('as_unschedule_all_actions')) {
			as_unschedule_all_actions(self::BACKGROUND_HOOK);
		}

		wp_clear_scheduled_hook(self::BACKGROUND_HOOK);
		delete_option(self::SCHEDULED_FOR_OPTION);
		delete_option(self::CHECKED_AT_OPTION);
		delete_option(self::FAILURES_OPTION);
	}

	private static function check_is_due() {
		if (NEUROON_VERSION !== get_option(self::SCHEDULED_FOR_OPTION)) {
			return true;
		}

		return time() - (int) get_option(self::CHECKED_AT_OPTION, 0) >= self::CHECK_INTERVAL_SECONDS;
	}

	private static function remember_version() {
		if (NEUROON_VERSION !== get_option(self::SCHEDULED_FOR_OPTION)) {
			self::record_check();
		}
	}

	private static function record_check() {
		update_option(self::CHECKED_AT_OPTION, time());
		update_option(self::SCHEDULED_FOR_OPTION, NEUROON_VERSION);
	}

	private static function record_outcome($outcome) {
		if (self::OUTCOME_SKIPPED === $outcome) {
			return;
		}

		$failures = (int) get_option(self::FAILURES_OPTION, 0);

		if (self::OUTCOME_FAILED === $outcome) {
			update_option(self::FAILURES_OPTION, min($failures + 1, self::MAX_BACKOFF_STEPS), false);
		} elseif ($failures > 0) {
			delete_option(self::FAILURES_OPTION);
		}
	}

	private static function current_pause_seconds() {
		$failures = (int) get_option(self::FAILURES_OPTION, 0);

		if ($failures < 1) {
			return self::PAUSE_SECONDS;
		}

		return (int) min(self::MAX_PAUSE_SECONDS, self::PAUSE_SECONDS * pow(2, min($failures, self::MAX_BACKOFF_STEPS) - 1));
	}

	private static function resume_delay_seconds() {
		return (int) get_option(self::FAILURES_OPTION, 0) > 0 ? self::current_pause_seconds() : 0;
	}

	private static function schedule_next_pass($delay_seconds) {
		if (!Neuroon_Process_Lock::acquire_process_lock(self::SCHEDULE_LOCK_NAME, self::SCHEDULE_LOCK_TIMEOUT)) {
			return false;
		}

		try {
			return self::has_pending_pass() || self::store_pass(time() + (int) $delay_seconds);
		} catch (\Throwable $error) {
			neuroon_log(sprintf('Neuroon: shop created-at requeue could not schedule its next batch: %s', $error->getMessage()));
			return false;
		} finally {
			Neuroon_Process_Lock::release_process_lock(self::SCHEDULE_LOCK_NAME);
		}
	}

	private static function has_pending_pass() {
		if (function_exists('as_get_scheduled_actions')) {
			return array() !== as_get_scheduled_actions(array(
				'hook'     => self::BACKGROUND_HOOK,
				'status'   => 'pending',
				'group'    => self::ACTION_GROUP,
				'per_page' => 1,
			));
		}

		return (bool) wp_next_scheduled(self::BACKGROUND_HOOK);
	}

	private static function store_pass($timestamp) {
		$stored = function_exists('as_schedule_single_action')
			? (bool) as_schedule_single_action($timestamp, self::BACKGROUND_HOOK, array(), self::ACTION_GROUP)
			: false !== wp_schedule_single_event($timestamp, self::BACKGROUND_HOOK);

		if (!$stored) {
			neuroon_log('Neuroon: shop created-at requeue could not store its next batch');
		}

		return $stored;
	}

	private static function run_locked_batch(&$outcome = null) {
		$outcome = self::OUTCOME_SKIPPED;

		if (get_option(self::DONE_OPTION)) {
			return 0;
		}

		if (!Neuroon_Process_Lock::acquire_process_lock(self::LOCK_NAME, self::LOCK_TIMEOUT)) {
			return 0;
		}

		$failed = false;

		try {
			$requeued = self::run_batch(
				function ($after_id) use (&$failed) {
					$rows = Neuroon_Product_Sync_DB::get_shop_created_at_candidates_after($after_id, self::BATCH_SIZE);
					if (false === $rows) {
						$failed = true;
					}
					return $rows;
				},
				function (array $synced_ids, array $disconnected_ids) use (&$failed) {
					$result = Neuroon_Product_Sync_DB::requeue_batch_rows($synced_ids, $disconnected_ids);
					if (false === $result) {
						$failed = true;
					}
					return $result;
				}
			);
		} finally {
			Neuroon_Process_Lock::release_process_lock(self::LOCK_NAME);
		}

		$outcome = $failed ? self::OUTCOME_FAILED : self::OUTCOME_SUCCEEDED;

		return $requeued;
	}

	public static function close_for_fresh_install() {
		if (false !== get_option('neuroon_plugin_version', false)) {
			return;
		}

		if (array() === Neuroon_Product_Sync_DB::get_shop_created_at_candidates_after(0, 1)) {
			update_option(self::DONE_OPTION, '1');
		}
	}

	public static function run_batch(callable $read_rows_after, callable $apply_batch) {
		if (get_option(self::DONE_OPTION)) {
			return 0;
		}

		$after_id = (int) get_option(self::CURSOR_OPTION, 0);
		$rows     = $read_rows_after($after_id);

		if (array() === $rows) {
			self::close();
		}

		return is_array($rows) && array() !== $rows ? self::apply_rows($rows, $after_id, $apply_batch) : 0;
	}

	private static function close() {
		update_option(self::DONE_OPTION, '1');
		delete_option(self::CURSOR_OPTION);
	}

	private static function apply_rows(array $rows, $after_id, callable $apply_batch) {
		$synced_ids       = array();
		$disconnected_ids = array();

		foreach ($rows as $row) {
			$after_id = (int) $row->product_id;

			if ('SYNCED' === $row->status) {
				$synced_ids[] = $after_id;
			} elseif ('DISCONNECTED' === $row->status && self::was_queued_before_disconnect($row->error_message)) {
				$disconnected_ids[] = $after_id;
			}
		}

		$result = $apply_batch($synced_ids, $disconnected_ids);

		if (false === $result) {
			return 0;
		}

		update_option(self::CURSOR_OPTION, $after_id, false);

		return (int) $result['requeued'] + (int) $result['rewritten'];
	}

	private static function was_queued_before_disconnect($marker) {
		return in_array(Neuroon_Product_Sync_DB::status_before_disconnect($marker), array('SYNCED', 'SYNCING'), true);
	}
}
