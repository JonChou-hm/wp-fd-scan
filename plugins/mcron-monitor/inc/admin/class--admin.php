<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * The six screens under Tools, their assets, and every action they offer.
 *
 * This class routes and renders; it computes nothing. The numbers come from CRONMON_Inspector,
 * the rows from CRONMON_Store, and the ownership strings from CRONMON_Attribution. The only SQL
 * in the admin layer lives in CRONMON_Runs_Table, and only because paging, sorting and filtering
 * a list table is the list table's job.
 *
 * Everything is under Tools rather than a top-level menu. A diagnostic tool integrates with
 * wp-admin; it does not compete with the site's own content for the sidebar.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Admin
{
	/**
	 * Page slug => the hook suffix add_management_page()/add_submenu_page() returned.
	 *
	 * Static because CRONMON_Functions and CRONMON_Settings both ask is_our_screen() from their
	 * own admin_enqueue_scripts callbacks and neither holds a reference to this object. Filled at
	 * registration time and never from $_GET: the hook suffix is the value WordPress hands the
	 * enqueue hook, so it is not input at all.
	 *
	 * @var array<string,string|false>
	 */
	protected static $aScreens = array();

	/**
	 * Hook suffix => page title, for the screens whose Tools menu entry is removed.
	 *
	 * @var array<string,string>
	 */
	protected static $aTitles = array();

	/** Scheduled events shown per page. Enough to see a small site whole, short enough to render fast. */
	const EVENTS_PER_PAGE = 20;

	/**
	 * Hard cap on rows in one CSV export.
	 *
	 * The export streams inside an ordinary admin request with an ordinary memory limit and an
	 * ordinary max_execution_time. A site at the 50,000-row default would otherwise be offered a
	 * download that dies half-written, which is worse than a download that says where it stopped.
	 */
	const EXPORT_MAX_ROWS = 5000;

	/**
	 * Where render_health_page() caches the count of critical findings, for the sidebar badge.
	 *
	 * @since 1.1.0
	 */
	const FINDINGS_TRANSIENT = 'cronmon_critical_findings';

	/**
	 * Seconds a rejected event-form submission's values survive the redirect back to the form.
	 *
	 * @since 1.1.0
	 */
	const EVENT_FORM_STATE_TTL = 120;

	/**
	 * Seconds a failure message survives the redirect that is on its way to show it.
	 *
	 * Shorter than EVENT_FORM_STATE_TTL: this one has to outlive a single wp_safe_redirect() and
	 * nothing more, and a message that missed its redirect is better gone than shown later on a
	 * screen the user reached for an unrelated reason.
	 *
	 * @since 1.5.1
	 */
	const REQUEST_ERROR_TTL = 60;

	/**
	 * filter_var() options refusing anything but an event key's shape, for a query-string key.
	 *
	 * Untrusted: the request value. Stopped by: filter_var() runs in the statement that reads it,
	 * before sanitize_event_key(), so the read goes through a validating filter phpcs recognises
	 * and needs no phpcs:ignore. A value of any other shape, or an array, becomes false and then
	 * '' - refused, never corrected. sanitize_event_key() still decides the exact key; /D stops $
	 * accepting a final newline.
	 *
	 * @since 2.0.0
	 */
	const QUERY_KEY_FILTER = array('options' => array('regexp' => '/^[0-9]+\|[a-f0-9]{32}\|[^\x00-\x1F\x7F]+$/Du'));

	/**
	 * filter_var() options for an event key a form field carries rawurlencode()d.
	 *
	 * The same rule as QUERY_KEY_FILTER, in rawurlencode()'s alphabet: '|' arrives as %7C.
	 *
	 * @since 2.0.0
	 */
	const FORM_KEY_FILTER = array('options' => array('regexp' => '/^[0-9]+%7C[a-f0-9]{32}%7C[A-Za-z0-9%._~-]+$/D'));

	/**
	 * Most event keys one bulk action accepts. A larger batch is refused whole, never truncated:
	 * acting on the first 200 of 300 ticked rows would leave the user guessing which 100 were left.
	 *
	 * @since 2.0.0
	 */
	const BULK_MAX_KEYS = 200;

	/**
	 * Bulk-action dropdown value => the single-row action it runs per key. The literal safelist
	 * every posted bulk action is looked up in.
	 *
	 * @since 2.0.0
	 */
	const BULK_ACTIONS = array(
		'cronmon_pause'  => 'pause',
		'cronmon_resume' => 'resume',
		'cronmon_delete' => 'delete',
	);

	/** @var CRONMON_Store Answers for both custom tables. */
	protected $oStore;

	/** @var CRONMON_Inspector Everything derived from the cron option. */
	protected $oInspector;

	/** @var CRONMON_Attribution Resolves callbacks to the plugin, theme or core that owns them. */
	protected $oAttribution;

	/** @var CRONMON_Functions Shared helper: tab bar, capability check, ajax nonces. */
	protected $oFunctions;

	/** @var CRONMON_Settings Owns the Settings screen's markup and its save handler. */
	protected $oSettings;

	/** @var CRONMON_Schedule Pins recurring events to a wall-clock time. */
	protected $oSchedule;

	/** @var CRONMON_Control The write path: validating and executing changes to the cron option. */
	protected $oControl;

	/**
	 * The write path for the Schedules screen's add and delete forms.
	 *
	 * @since 1.1.0
	 *
	 * @var CRONMON_Schedules
	 */
	protected $oSchedules;

	/**
	 * The write path for the pause/resume row action.
	 *
	 * @since 1.1.0
	 *
	 * @var CRONMON_Pauser
	 */
	protected $oPauser;

	/**
	 * Stores every subsystem the admin screens delegate to, then registers their hooks.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store       $oStore       The one instance that answers for both tables.
	 * @param CRONMON_Inspector   $oInspector   Cron option analysis.
	 * @param CRONMON_Attribution $oAttribution Callback ownership resolver.
	 * @param CRONMON_Functions   $oFunctions   Shared helper instance.
	 * @param CRONMON_Settings    $oSettings    Settings screen renderer.
	 * @param CRONMON_Schedule    $oSchedule    Time-of-day pinning.
	 * @param CRONMON_Control     $oControl     The write path for the add/edit event form.
	 * @param CRONMON_Pauser      $oPauser      The write path for the pause/resume row action.
	 * @param CRONMON_Schedules   $oSchedules   The write path for the Schedules screen's add/delete forms.
	 * @return void
	 */
	public function __construct($oStore, $oInspector, $oAttribution, $oFunctions, $oSettings, $oSchedule, $oControl, $oPauser, $oSchedules)
	{
		$this->oStore       = $oStore;
		$this->oInspector   = $oInspector;
		$this->oAttribution = $oAttribution;
		$this->oFunctions   = $oFunctions;
		$this->oSettings    = $oSettings;
		$this->oSchedule    = $oSchedule;
		$this->oControl     = $oControl;
		$this->oPauser      = $oPauser;
		$this->oSchedules   = $oSchedules;
		$this->run();
	}

	/**
	 * Registers the menu, the assets, the request router and the one AJAX endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run()
	{
		add_action('admin_menu', array($this, 'register_menu'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

		// admin_init, not the render callback: every action here either redirects or streams a
		// file, and both need to happen before a byte of the page has been sent.
		add_action('admin_init', array($this, 'maybe_handle_request'));
		add_action('admin_init', array($this, 'add_privacy_policy_content'));

		add_action('wp_ajax_cronmon_remove_duplicates', array($this, 'ajax_remove_duplicates'));

		// Clears the findings badge's cache whenever the Settings save writes cronmon_settings.
		// update_option_* fires on every save after the first; add_option_* covers the very first
		// one, before the option row exists for update_option_* to fire against. Both call the same
		// method, and delete_transient() on an already-empty transient is a no-op either way.
		add_action('update_option_'.CRONMON_Settings::OPTION, array($this, 'clear_findings_badge'));
		add_action('add_option_'.CRONMON_Settings::OPTION, array($this, 'clear_findings_badge'));
	}

	/**
	 * Appends core's update-count badge to a menu title when the cached critical-findings count
	 * is above zero.
	 *
	 * Reads the FINDINGS_TRANSIENT transient and nothing else - no cron option, no database query,
	 * no CRONMON_Inspector call. That is the whole point: this runs on every admin_menu load, and
	 * CRONMON_Inspector::health_findings() needs the facts array render_health_page() assembles,
	 * which calls CRONMON_Inspector::spawn_status() - an outbound HTTP loopback request. Computing
	 * findings here would fire that request on any admin page the user happened to open, which is a
	 * breach of standing rule 1 (nothing outbound on a request the user did not initiate) - exactly
	 * what Task 2.2 closed. So a site that has never opened Cron Health shows no badge, even with
	 * findings that would be critical: Site Health already covers first-run discovery, and that gap
	 * is the accepted cost of not probing uninvited.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sTitle The plain menu title.
	 * @return string $sTitle, with core's badge markup appended when the cached count is above zero.
	 */
	protected static function menu_title_with_badge($sTitle)
	{
		$iCount = (int) get_transient(self::FINDINGS_TRANSIENT);

		if($iCount <= 0)
		{
			return $sTitle;
		}

		return $sTitle.' <span class="update-plugins count-'.(int) $iCount.'"><span class="update-count">'.number_format_i18n($iCount).'</span></span>';
	}

	/**
	 * Clears the findings badge's cache.
	 *
	 * Called whenever something is written that could change a finding: a Settings save (hooked in
	 * run()), and pause, resume and delete (called directly from their handlers below). An hour-
	 * stale badge costs nothing on its own, but a badge that stays lit after the site owner has
	 * just fixed the thing it pointed at would read as this plugin not having noticed.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function clear_findings_badge()
	{
		delete_transient(self::FINDINGS_TRANSIENT);
	}

	/**
	 * Suggests this plugin's paragraphs for the site's privacy policy, under Settings - Privacy.
	 *
	 * Every sentence states what the code does, checked against it: the cronmon_runs columns, the
	 * retention defaults in CRONMON_Settings::defaults(), the alert email body, the webhook body
	 * CRONMON_Alerts::post() sends, the loopback in CRONMON_Inspector::spawn_status() and what
	 * uninstall.php deletes. A change to any of those changes this text too.
	 *
	 * Untrusted here: the translations. A .mo file can put markup into any of these strings, so
	 * the assembled HTML goes through wp_kses_post() before core stores it. Nothing else is input:
	 * no request value and no stored value is read.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function add_privacy_policy_content()
	{
		// Core's privacy policy guide arrived in 4.9.6; without it there is nowhere to suggest to.
		if(!function_exists('wp_add_privacy_policy_content'))
		{
			return;
		}

		$sContent = '<p class="privacy-policy-tutorial">'.__('Cron Monitor records what this site\'s scheduled tasks (WP-Cron) do. It sets no cookies and stores nothing about visitors: no IP addresses, user names or visitor data. Remove the webhook paragraph below if no alert webhook URL is saved.', 'mcron-monitor').'</p>'
			.'<p><strong class="privacy-policy-tutorial">'.__('Suggested text:', 'mcron-monitor').' </strong>'
			.__('This site uses the Cron Monitor plugin to record when its scheduled background tasks run, how long they take and whether they fail. Each record holds the task\'s name, an md5 hash of its arguments (never the arguments themselves), its timings, memory use and database query count, its outcome, the first error message of a failure, and any notes this site\'s own code adds. Cron Monitor itself adds no information about visitors to these records. By default successful runs are kept for 7 days and failed runs for 14 days, with at most 50,000 runs kept in all; the site administrator can change these limits.', 'mcron-monitor').'</p>'
			.'<p>'.__('If alerts are switched on, a message is sent when a task crashes, runs late or stops running, or when an administrator sends a test alert. Alert emails are sent through this site\'s own mail setup to the one address entered in the plugin\'s settings. They contain this site\'s address, the task\'s name, its timings, the error message of a crash and a link to the run history in this site\'s admin area.', 'mcron-monitor').'</p>'
			.'<p>'.__('If an alert webhook URL is saved, for example for a Slack or Discord channel, the same alerts are also sent to that address. The request contains this site\'s home address, a link to the run history in this site\'s admin area, the task\'s name, an md5 hash of its arguments, its start time and duration, a one-sentence summary and, depending on the alert, the error message of a crash, the number of overdue tasks and how late a task is. The service that receives it handles this data under its own terms and privacy policy. An alert that cannot be delivered is kept in this site\'s database and retried for up to 24 hours. This is the only request Cron Monitor sends to another server.', 'mcron-monitor').'</p>'
			.'<p>'.__('The Cron Health screen, the Site Health test and the REST health check can send one request to this site\'s own wp-cron.php to check that it answers. Cron Monitor sends no cookies or personal data with it, and the result is cached for an hour.', 'mcron-monitor').'</p>'
			.'<p>'.__('The only user information Cron Monitor stores is the alert email address entered in its settings and, for at most two minutes, an administrator\'s user ID in the name of a temporary entry holding a refused form or an error message. Deleting the plugin removes its tables and its settings, including the alert email address and webhook URL.', 'mcron-monitor').'</p>';

		wp_add_privacy_policy_content(__('Cron Monitor', 'mcron-monitor'), wp_kses_post($sContent));
	}

	/**
	 * Registers all six pages under Tools and remembers their hook suffixes.
	 *
	 * Also hooks cronmon_schedule_pruner() to each screen's load-{hook} action, so the pruner
	 * self-heals when one of these screens loads. cronmon_activate_plugin() and
	 * cronmon_maybe_upgrade() both schedule it already, but neither retries once that
	 * wp_schedule_event() call has failed - the db_version option that gates the latter already
	 * matches, so it never runs again. Only here, not on every admin request: wp_next_scheduled()
	 * walks the whole cron array, a failing schedule rewrites the cron option each time, and
	 * admin-ajax and heartbeat requests would race each other into a duplicate event.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_menu()
	{
		self::$aScreens['cronmon_events'] = add_management_page(
			__('Cron Monitor', 'mcron-monitor'),
			self::menu_title_with_badge(__('Cron Monitor', 'mcron-monitor')),
			'manage_options',
			'cronmon_events',
			array($this, 'render_events_page')
		);

		$aPages = array(
			'cronmon_runs'     => array(__('Cron Monitor: Run History', 'mcron-monitor'), array($this, 'render_runs_page')),
			'cronmon_health'   => array(__('Cron Monitor: Cron Health', 'mcron-monitor'), array($this, 'render_health_page')),
			'cronmon_settings' => array(__('Cron Monitor: Settings', 'mcron-monitor'), array($this, 'render_settings_page')),
			'cronmon_event'     => array(__('Cron Monitor: Add Event', 'mcron-monitor'), array($this, 'render_event_form')),
			'cronmon_schedules' => array(__('Cron Monitor: Schedules', 'mcron-monitor'), array($this, 'render_schedules_page')),
		);

		foreach($aPages as $sSlug => $aPage)
		{
			self::$aScreens[$sSlug] = add_submenu_page('tools.php', $aPage[0], $aPage[0], 'manage_options', $sSlug, $aPage[1]);

			// Registered, then hidden from the Tools menu itself. Six entries for one tool is
			// menu clutter, and the tab bar on the screens is already the navigation; the Events
			// screen registered above keeps the one entry, and this loop hides the other five.
			// remove_submenu_page() only unsets the menu entry - the page stays in
			// $_registered_pages and its callback stays hooked, so all five remain reachable.
			remove_submenu_page('tools.php', $sSlug);

			// The cost of hiding the entry: get_admin_page_title() finds page titles by walking
			// $submenu, so a removed entry has no title, $title stays null, and admin-header.php
			// hands that null to strip_tags() - a deprecation notice on every hidden screen and an
			// empty <title>. get_admin_page_title() returns a preset $title untouched, and the
			// load-{hook} action fires before admin-header.php runs, so it is set there.
			self::$aTitles[self::$aScreens[$sSlug]] = $aPage[0];
			add_action('load-'.self::$aScreens[$sSlug], array($this, 'restore_page_title'));
		}

		foreach(self::$aScreens as $sHook)
		{
			add_action('load-'.$sHook, 'cronmon_schedule_pruner');
		}
	}

	/**
	 * Supplies the <title> for a screen whose menu entry was removed.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function restore_page_title()
	{
		$sHook = (string) substr((string) current_action(), strlen('load-'));

		if(isset(self::$aTitles[$sHook]) && empty($GLOBALS['title']))
		{
			$GLOBALS['title'] = self::$aTitles[$sHook];
		}
	}

	/**
	 * Whether a hook suffix belongs to one of this plugin's screens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHookSuffix The value admin_enqueue_scripts passes.
	 * @param string $sPage       Optional page slug to match exactly, ie 'cronmon_settings'.
	 * @return bool True when the suffix is one of this plugin's screens - and only that one, when
	 *              $sPage is given. Gates asset enqueueing, so a false positive loads our CSS
	 *              onto somebody else's screen.
	 */
	public static function is_our_screen($sHookSuffix, $sPage = '')
	{
		if(!is_string($sHookSuffix) || '' === $sHookSuffix)
		{
			return false;
		}

		if('' !== (string) $sPage)
		{
			return isset(self::$aScreens[$sPage]) && self::$aScreens[$sPage] === $sHookSuffix;
		}

		return in_array($sHookSuffix, self::$aScreens, true);
	}

	/**
	 * Loads this plugin's admin stylesheet and script, on this plugin's screens only.
	 *
	 * CRONMON_VERSION and not filemtime(): a version constant is a string already in memory,
	 * where filemtime() is a stat call on every single admin request for a file that only ever
	 * changes when the plugin is updated.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHookSuffix The current admin page's hook suffix.
	 * @return void
	 */
	public function enqueue_assets($sHookSuffix)
	{
		if(!self::is_our_screen($sHookSuffix))
		{
			return;
		}

		wp_enqueue_style('cronmon-admin', plugins_url('css/admin.css', __FILE__), array(), CRONMON_VERSION);
		wp_enqueue_script('cronmon-admin', plugins_url('js/admin.js', __FILE__), array('jquery'), CRONMON_VERSION, true);

		// wp_localize_script() rather than an inline <script> block: the directory forbids inline
		// script tags, and this prints through WordPress's own escaping and JSON encoding.
		wp_localize_script('cronmon-admin', 'aParamsCronmonAdmin', array(
			'sAjaxUrl'     => admin_url('admin-ajax.php'),
			'aNonces'      => $this->oFunctions->get_ajax_nonces(array('remove_duplicates')),
			'translations' => array(
				'sScanning'  => __('Scanning...', 'mcron-monitor'),
				'sWorking'   => __('Removing...', 'mcron-monitor'),
				'sFailed'    => __('The request failed. Reload the screen and try again.', 'mcron-monitor'),
				'sNoneFound' => __('No duplicates found: no two scheduled events share a hook, arguments and schedule.', 'mcron-monitor'),
				'sKept'      => __('Kept (earliest occurrence)', 'mcron-monitor'),
				'sRemoving'  => __('Would be removed', 'mcron-monitor'),
				'sConfirm'   => __('Remove these events? This cannot be undone.', 'mcron-monitor'),
				'sBulkDel'   => __('Delete the selected scheduled events? Nothing will re-create them unless the plugin that scheduled them does so itself.', 'mcron-monitor'),
				'sRemoveAll' => __('Remove the events listed above', 'mcron-monitor'),
				'sDone'      => __('Done.', 'mcron-monitor'),
				'sMore'      => __('This batch is done. Scan again to review the remaining duplicates.', 'mcron-monitor'),
				'sMorePlan'  => __('Showing the first batch. After removal, scan again to review the remaining duplicates.', 'mcron-monitor'),
				'sCopied'    => __('Copied', 'mcron-monitor'),
				'sCopyError' => __('Could not copy - select the text and copy it manually.', 'mcron-monitor'),
			),
		));
	}

	/**
	 * Routes a screen action, if this request carries one.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function maybe_handle_request()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the action name only selects which nonce is verified; every branch below checks one before doing anything.
		$sAction = isset($_GET['cronmon_action']) ? sanitize_key(wp_unslash($_GET['cronmon_action'])) : '';

		if('' !== $sAction)
		{
			$this->handle_get_action($sAction);

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only detects which form was posted; handle_pin() verifies the nonce before reading anything else.
		if(isset($_POST['cronmon_pin_submit']))
		{
			$this->handle_pin();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only selects which handler runs; check_admin_referer() verifies the nonce before handle_save_event() reads anything else.
		if(isset($_POST['cronmon_action']) && 'save_event' === sanitize_key(wp_unslash($_POST['cronmon_action'])))
		{
			// Keyed to the event being edited, so a nonce leaked from one event's edit form cannot
			// save over another. The add form posts an empty original, which makes its action the
			// fixed "cronmon_save_event_" - never an edit key, since a parseable key is never empty.
			// The key is read before the check for the same reason as delete_schedule below: it is
			// part of the action, so a swapped key fails on the very next line. Sanitised by
			// sanitize_event_key() as it is read (S-01); handle_save_event() re-reads it and proves
			// it by exact lookup before storing or acting on it.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- builds the nonce action verified on the next line.
			$sOriginal = isset($_POST['cronmon_original']) ? self::sanitize_event_key(filter_var(wp_unslash($_POST['cronmon_original']), FILTER_VALIDATE_REGEXP, self::FORM_KEY_FILTER), true) : '';

			check_admin_referer('cronmon_save_event_'.$sOriginal);
			$this->require_capability();
			$this->handle_save_event();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only selects which handler runs; check_admin_referer() verifies the nonce before handle_toggle_recording() reads anything else.
		if(isset($_POST['cronmon_action']) && 'toggle_recording' === sanitize_key(wp_unslash($_POST['cronmon_action'])))
		{
			check_admin_referer('cronmon_toggle_recording');
			$this->require_capability();
			$this->handle_toggle_recording();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only selects which handler runs; check_admin_referer() verifies the nonce before handle_add_schedule() reads anything else.
		if(isset($_POST['cronmon_action']) && 'add_schedule' === sanitize_key(wp_unslash($_POST['cronmon_action'])))
		{
			check_admin_referer('cronmon_add_schedule');
			$this->require_capability();
			$this->handle_add_schedule();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only selects which handler runs; check_admin_referer() verifies the nonce before handle_delete_schedule() reads anything else.
		if(isset($_POST['cronmon_action']) && 'delete_schedule' === sanitize_key(wp_unslash($_POST['cronmon_action'])))
		{
			// Keyed to the schedule being deleted, like every other keyed action in this plugin.
			// Reading the key before the nonce check is safe and is the only order that works: a
			// forged or swapped key produces a nonce action that check_admin_referer() then
			// refuses on the very next line, and handle_delete_schedule() re-reads and re-proves
			// the key itself before anything is removed.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- builds the nonce action verified on the next line; nothing acts on this value.
			$sScheduleKey = isset($_POST['cronmon_schedule_key']) ? sanitize_key(wp_unslash($_POST['cronmon_schedule_key'])) : '';

			check_admin_referer('cronmon_delete_schedule_'.$sScheduleKey);
			$this->require_capability();
			$this->handle_delete_schedule();

			return;
		}

		$this->maybe_handle_bulk_action();
	}

	/**
	 * Pins a recurring event to a time of day, or removes the pin.
	 *
	 * A POST form rather than a nonced link like the other row actions, because it carries a
	 * value the user typed. The time is validated to an exact "HH:MM" shape and refused
	 * otherwise - a malformed time has no nearest legal value that would not run somebody's job
	 * at the wrong hour.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	protected function handle_pin()
	{
		// Untrusted: every POST field. The event key is part of the nonce action, the same way the
		// per-event row actions key theirs, so a nonce minted for one event's form is refused for
		// another. The key is read on the line before the check and acted on only after it passes;
		// a tampered key simply fails verification. The capability check follows.
		//
		// The key is sanitised by sanitize_event_key() as it is read, not by sanitize_text_field():
		// pin_target() minted this nonce from the exact key, and a text sanitiser rewrites hook names
		// holding <...>, %xx or doubled whitespace into a different string - a nonce that never
		// matches and an event that is never found. It is a well-formed key or '', then proven by an
		// exact lookup in the cron option below; it reaches no storage or output before that.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- builds the nonce action verified on the next line.
		$sKey = isset($_POST['cronmon_pin_event']) ? self::sanitize_event_key(filter_var(wp_unslash($_POST['cronmon_pin_event']), FILTER_VALIDATE_REGEXP, self::FORM_KEY_FILTER), true) : '';

		check_admin_referer('cronmon_pin_'.$sKey, 'cronmon_pin_nonce');
		$this->require_capability();

		$sSubmit = sanitize_key(wp_unslash($_POST['cronmon_pin_submit'] ?? ''));
		$aKey    = self::parse_event_key($sKey);

		if(null === $aKey || !in_array($sSubmit, array('pin', 'unpin'), true))
		{
			$this->redirect_back('cronmon_events', '', 0, __('That event reference was malformed.', 'mcron-monitor'));

			return;
		}

		// Same existence check the row actions use. pin() finds the event itself and returns a
		// WP_Error when it cannot; unpin() writes the column directly, so the check has to be
		// here or a fabricated reference would create a hooks row for a phantom event.
		if(null === $this->find_event($aKey['timestamp'], $aKey['hook'], $aKey['args_hash']))
		{
			$this->redirect_back('cronmon_events', 'not_found');

			return;
		}

		if('unpin' === $sSubmit)
		{
			if(false === $this->oSchedule->unpin($aKey['hook'], $aKey['args_hash']))
			{
				$this->redirect_back('cronmon_events', '', 0, __('The pin could not be removed. Try again.', 'mcron-monitor'));

				return;
			}

			$this->clear_findings_badge();
			$this->redirect_back('cronmon_events', 'unpinned');

			return;
		}

		$sTime = CRONMON_Schedule::parse_time(sanitize_text_field(wp_unslash($_POST['cronmon_pin_time'] ?? '')));

		if('' === $sTime)
		{
			$this->redirect_back('cronmon_events', '', 0, __('Enter the time as HH:MM, 24-hour, in the site timezone.', 'mcron-monitor'));

			return;
		}

		$mResult = $this->oSchedule->pin($aKey['hook'], $aKey['args_hash'], $sTime, $aKey['timestamp']);

		if(is_wp_error($mResult))
		{
			$this->redirect_back('cronmon_events', '', 0, $mResult->get_error_message());

			return;
		}

		$this->clear_findings_badge();
		$this->redirect_back('cronmon_events', 'pinned');
	}

	/**
	 * Validates and applies an add or an edit from the event form.
	 *
	 * Each field is validated separately so the message names the field that is wrong. A single
	 * "invalid input" for a five-field form is a support ticket waiting to happen.
	 *
	 * A rejected submission returns to the form itself, not to Events - see redirect_to_form().
	 * Retyping one bad field is one thing; retyping all five, including hand-written JSON, is the
	 * kind of friction this plugin exists to be better than.
	 *
	 * @since 1.1.0
	 * @since 2.0.0 An edit whose original could not be restored returns to Events, not the form.
	 *
	 * @return void
	 */
	protected function handle_save_event()
	{
		// Every field is read on its own, sanitised, and then VALIDATED by the CRONMON_Control
		// parser it is handed to; the parsers are what decide whether a value is usable. The
		// arguments field is JSON: the text is sanitised with sanitize_textarea_field() so the form
		// can be redisplayed from it, and parse_args_json() refuses any decoded key or value
		// the sanitiser would change, because a JSON escape such as \u003c survives any text sanitiser.
		// Only values that passed their parser ever reach redirect_to_form().
		//
		// The one exception is cronmon_original, the key of the event being edited. It is sanitised by
		// sanitize_event_key() rather than a text sanitiser, which would rewrite some real hook names
		// into a key that finds nothing. It is then VALIDATED by an exact lookup in the cron option
		// right here, before any field is read or anything is stored: an edit of an event that is
		// not there ends now, so only a key naming a live event reaches the form state below.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer('cronmon_save_event_...') already ran in the dispatcher before this handler was called.
		$sOriginal = isset($_POST['cronmon_original']) ? self::sanitize_event_key(filter_var(wp_unslash($_POST['cronmon_original']), FILTER_VALIDATE_REGEXP, self::FORM_KEY_FILTER), true) : '';
		$aKey      = '' === $sOriginal ? null : self::parse_event_key($sOriginal);
		$aLeaf     = null === $aKey ? null : $this->find_event($aKey['timestamp'], $aKey['hook'], $aKey['args_hash']);

		if('' !== $sOriginal && null === $aLeaf)
		{
			$this->redirect_back('cronmon_events', 'not_found');

			return;
		}

		// N-03: an event render_event_form() shows read-only is refused here as well, before any
		// field is read or stored - the disabled form is only the browser's side of that rule, and a
		// crafted POST would otherwise replace the stored event with a sanitised look-alike. Same
		// test, same pre-fill as that screen.
		$aStoredArgs = null !== $aLeaf && isset($aLeaf['args']) && is_array($aLeaf['args']) ? $aLeaf['args'] : array();

		if(null !== $aLeaf && !self::form_round_trips($aKey['hook'], $aStoredArgs, $aStoredArgs ? wp_json_encode($aStoredArgs) : ''))
		{
			$this->redirect_back('cronmon_events', '', 0, __('This event cannot be edited here. Its hook name or arguments would not come back through the edit form unchanged, so saving it would schedule a different event from the one stored. Nothing was changed; delete it and add it again if you need it changed.', 'mcron-monitor'));

			return;
		}

		$aForm = array(
			'cronmon_original'   => $sOriginal,
			'cronmon_hook'       => isset($_POST['cronmon_hook']) ? sanitize_text_field(wp_unslash($_POST['cronmon_hook'])) : '',
			'cronmon_args'       => isset($_POST['cronmon_args']) ? sanitize_textarea_field(wp_unslash($_POST['cronmon_args'])) : '',
			'cronmon_when'       => isset($_POST['cronmon_when']) ? sanitize_text_field(wp_unslash($_POST['cronmon_when'])) : '',
			'cronmon_recurrence' => isset($_POST['cronmon_recurrence']) ? sanitize_text_field(wp_unslash($_POST['cronmon_recurrence'])) : '',
		);

		// S-02: a hook or arguments text the sanitiser changed is refused, never used changed - an
		// edit would otherwise unschedule the original and schedule a different (hook, args_hash)
		// while reporting "Event updated". The raw value is only compared here, never kept: equal to
		// wp_slash() of the sanitised value means the unslashed input was already clean.
		$bHookExact = !isset($_POST['cronmon_hook']) || $_POST['cronmon_hook'] === wp_slash($aForm['cronmon_hook']);
		$bArgsExact = !isset($_POST['cronmon_args']) || $_POST['cronmon_args'] === wp_slash($aForm['cronmon_args']);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// B-04: every parser runs before anything is stored. A field that failed is blanked, so the
		// form-state transient only ever holds values that passed validation; the messages for all
		// failed fields are shown together.
		$aErrors = array();

		$sHook = $bHookExact ? CRONMON_Control::parse_hook($aForm['cronmon_hook']) : '';

		if('' === $sHook)
		{
			$aErrors[]             = __('That hook name cannot be used: it must not be empty, must not contain spaces, HTML tags or percent-encoded characters such as %20, and must be 191 characters or fewer.', 'mcron-monitor');
			$aForm['cronmon_hook'] = '';
		}
		else
		{
			$aForm['cronmon_hook'] = $sHook;
		}

		$aArgs = $bArgsExact ? CRONMON_Control::parse_args_json($aForm['cronmon_args']) : null;

		if(null === $aArgs)
		{
			$aErrors[]             = __('The arguments must be a JSON array, for example ["one", 2]. WordPress passes a list to a cron callback, so a bare object or a single value cannot be used. No key or value may contain HTML tags, percent-encoded characters such as %20, line breaks, tabs or repeated spaces, and there must be no blank space before or after the JSON.', 'mcron-monitor');
			$aForm['cronmon_args'] = '';
		}

		$iWhen = CRONMON_Control::parse_local_datetime($aForm['cronmon_when'], wp_timezone_string(), null === $aKey ? 0 : $aKey['timestamp']);

		if(null === $iWhen)
		{
			$aErrors[]             = __('That time does not exist on that date: the clocks go forward then and skip it. Choose a time outside the skipped hour.', 'mcron-monitor');
			$aForm['cronmon_when'] = '';
		}
		elseif(0 === $iWhen)
		{
			$aErrors[]             = __('That date and time could not be read.', 'mcron-monitor');
			$aForm['cronmon_when'] = '';
		}

		$mRecurrence = CRONMON_Control::parse_recurrence($aForm['cronmon_recurrence'], wp_get_schedules());

		if(null === $mRecurrence)
		{
			$aErrors[] = __('That schedule is not registered on this site.', 'mcron-monitor');

			// N-06: the edited event's own schedule, no longer registered (S-03), is kept so the form
			// comes back with it selected as "(not registered)" again rather than One time, where a
			// second Save would turn the event into a single run. Untrusted: the posted key. Kept
			// only when it is exactly the schedule of the event re-read from the cron option above,
			// so the transient holds the stored value; any other refused key is blanked (B-04).
			$mLiveSchedule = null !== $aLeaf && isset($aLeaf['schedule']) ? $aLeaf['schedule'] : false;

			if(!is_string($mLiveSchedule) || '' === $mLiveSchedule || $aForm['cronmon_recurrence'] !== $mLiveSchedule)
			{
				$aForm['cronmon_recurrence'] = '';
			}
		}

		if(array() !== $aErrors)
		{
			$this->redirect_to_form($aForm, $sOriginal, implode(' ', $aErrors));

			return;
		}

		if('' === $sOriginal)
		{
			$mResult = $this->oControl->add_event($sHook, $aArgs, $iWhen, $mRecurrence);
			$sNotice = 'added';
		}
		else
		{
			// $aKey and $aLeaf were proven against the cron option at the top of this handler.
			$mResult = $this->oControl->edit_event(
				array(
					'hook'      => $aKey['hook'],
					'args'      => $aStoredArgs,
					'args_hash' => $aKey['args_hash'],
					'timestamp' => $aKey['timestamp'],
					'schedule'  => isset($aLeaf['schedule']) ? $aLeaf['schedule'] : false,
				),
				$sHook,
				$aArgs,
				$iWhen,
				$mRecurrence
			);
			$sNotice = 'edited';
		}

		// The edit itself stood, or (N-16) the edit failed and the original could not be put back, so
		// either way the original key names nothing any more: back to Events with the error, as the
		// pin and guard failures do, not to an edit form for a vanished event.
		if(is_wp_error($mResult) && in_array($mResult->get_error_code(), array('cronmon_edit_meta_failed', 'cronmon_edit_restore_failed'), true))
		{
			$this->clear_findings_badge();
			$this->redirect_back('cronmon_events', '', 0, $mResult->get_error_message());

			return;
		}

		if(is_wp_error($mResult))
		{
			$this->redirect_to_form($aForm, $sOriginal, $mResult->get_error_message());

			return;
		}

		$this->clear_findings_badge();
		$this->redirect_back('cronmon_events', $sNotice);
	}

	/**
	 * Switches run recording on or off from the Run History screen.
	 *
	 * A form post rather than an AJAX call, because the answer changes what the whole screen means
	 * and the reader should see it reload saying so. What it switches is described on the screen
	 * and in CRONMON_Boot::recording(): with recording off no bracket is attached, so the
	 * failure alerts that are raised from inside one stop with it.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	protected function handle_toggle_recording()
	{
		// Read back through all() and written whole, rather than through CRONMON_Settings::sanitize()
		// and its form: this switch is not part of that form, and every other key has to survive
		// untouched. The value itself is a checkbox - present or absent, nothing to sanitise beyond
		// the cast.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer('cronmon_toggle_recording') already ran in the dispatcher before this handler was called.
		$bOn = !empty($_POST['cronmon_recording_enabled']);

		update_option(CRONMON_Settings::RECORDING_OPTION, $bOn ? '1' : '0', true);

		$this->redirect_back('cronmon_runs', $bOn ? 'recording_on' : 'recording_off');
	}

	/**
	 * Adds a custom schedule.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	protected function handle_add_schedule()
	{
		// Sanitised here, validated by the CRONMON_Schedules parsers each value is handed to: the
		// name is normalised with sanitize_key() and refused when digits alone or on collision, the interval is refused
		// unless numeric and between the floor and the ceiling, the display name when over its length cap.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer('cronmon_add_schedule') already ran in the dispatcher before this handler was called.
		$sName     = isset($_POST['cronmon_schedule_name']) ? sanitize_text_field(wp_unslash($_POST['cronmon_schedule_name'])) : '';
		$sInterval = isset($_POST['cronmon_schedule_interval']) ? sanitize_text_field(wp_unslash($_POST['cronmon_schedule_interval'])) : '';
		$sDisplay  = isset($_POST['cronmon_schedule_display']) ? sanitize_text_field(wp_unslash($_POST['cronmon_schedule_display'])) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$sKey = CRONMON_Schedules::parse_name($sName, wp_get_schedules());

		if('' === $sKey)
		{
			$this->redirect_back('cronmon_schedules', '', 0, __('That name cannot be used: it must not be empty, it must not be digits alone (use a name such as "every_300s"), and it must not collide with a schedule already registered on this site.', 'mcron-monitor'));

			return;
		}

		$iInterval = CRONMON_Schedules::parse_interval($sInterval);

		if(0 === $iInterval)
		{
			$this->redirect_back('cronmon_schedules', '', 0, sprintf(
				/* translators: 1: minimum interval in seconds, 2: maximum interval in seconds. */
				__('The interval must be a whole number of seconds, from %1$d to %2$d (366 days). WP-Cron cannot fire faster than the minimum.', 'mcron-monitor'),
				CRONMON_Schedules::MIN_INTERVAL,
				CRONMON_Schedules::MAX_INTERVAL
			));

			return;
		}

		$mDisplay = CRONMON_Schedules::parse_display($sDisplay);

		if(null === $mDisplay)
		{
			$this->redirect_back('cronmon_schedules', '', 0, sprintf(
				/* translators: %d: maximum length of a display name in characters. */
				__('The display name must be %d characters or fewer.', 'mcron-monitor'),
				CRONMON_Schedules::MAX_DISPLAY_LENGTH
			));

			return;
		}

		$this->oSchedules->add($sKey, $iInterval, '' === $mDisplay ? $sKey : $mDisplay);

		$this->redirect_back('cronmon_schedules', 'schedule_added');
	}

	/**
	 * Removes a custom schedule, if nothing still depends on it.
	 *
	 * Before removing, in_use() is checked against the live cron option. An event left on a
	 * deleted schedule stops rescheduling with no error anywhere - far too quiet a consequence for
	 * a one-click action - so deletion is refused outright while any event still uses the
	 * schedule, and the notice names every one of them.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	protected function handle_delete_schedule()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer('cronmon_delete_schedule_...') already ran in the dispatcher before this handler was called.
		$sKey    = isset($_POST['cronmon_schedule_key']) ? sanitize_key(wp_unslash($_POST['cronmon_schedule_key'])) : '';
		$aStored = CRONMON_Schedules::stored();

		// Only schedules this plugin created may be deleted - core's and other plugins' schedules
		// are shown on this screen for a complete picture, never with a Delete action reaching them.
		if('' === $sKey || !isset($aStored[$sKey]))
		{
			$this->redirect_back('cronmon_schedules', '', 0, __('That schedule was not created by this plugin, or no longer exists.', 'mcron-monitor'));

			return;
		}

		$aHooks = CRONMON_Schedules::in_use($sKey, _get_cron_array());

		if($aHooks)
		{
			$this->redirect_back('cronmon_schedules', '', 0, sprintf(
				/* translators: %s: comma-separated list of hook names still scheduled on the schedule being deleted. */
				__('This schedule is still used by: %s. Deleting it now would leave those events unable to reschedule, with no error anywhere. Remove or reschedule them first, then delete the schedule.', 'mcron-monitor'),
				implode(', ', $aHooks)
			));

			return;
		}

		$this->oSchedules->remove($sKey);

		$this->redirect_back('cronmon_schedules', 'schedule_deleted');
	}

	/**
	 * Performs one link-triggered action: run now, delete, guard toggle, pause/resume, export,
	 * export_events, clear the blocked-request log, spawn check.
	 *
	 * Nonce and capability on every branch. They defend against different things - the nonce
	 * proves the request came from our own screen, the capability proves this user may act.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sAction Sanitised action key from the query string.
	 * @return void
	 */
	protected function handle_get_action($sAction)
	{
		if('export' === $sAction)
		{
			check_admin_referer('cronmon_export_runs');
			$this->require_capability();
			$this->export_runs_csv();

			return;
		}

		if('export_events' === $sAction)
		{
			check_admin_referer('cronmon_export_events');
			$this->require_capability();
			$this->export_events_csv();

			return;
		}

		if('clear_blocked' === $sAction)
		{
			check_admin_referer('cronmon_clear_blocked');
			$this->require_capability();
			delete_option(CRONMON_Inspector::BLOCKED_OPTION);
			$this->redirect_back('cronmon_events', 'blocked_cleared');

			return;
		}

		if('spawn_check' === $sAction)
		{
			check_admin_referer('cronmon_spawn_check');
			$this->require_capability();

			// The one outbound request on this path, and the user asked for it by clicking the
			// button. Forced, so a firewall rule fixed a minute ago is not hidden behind the hour
			// of cache. The redirect then renders the fresh answer, which is the whole feedback -
			// a "checked" notice on top of a changed reading would say nothing the reading does not.
			$this->oInspector->spawn_status(true);
			$this->redirect_back('cronmon_health', '');

			return;
		}

		if(!in_array($sAction, array('run', 'delete', 'guard_on', 'guard_off', 'pause', 'resume'), true))
		{
			return;
		}

		// Untrusted: the event key. Sanitised by sanitize_event_key() as it is read, not by
		// sanitize_text_field() - event_action_url() minted the nonce from the exact key, and a text
		// sanitiser rewrites hook names holding <...>, %xx or doubled whitespace into a string that
		// neither matches that nonce nor finds the event. A well-formed key or '', part of the nonce
		// action verified next, then proven by find_event()'s exact lookup below.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the key is part of the nonce action verified on the next line.
		$sKey = isset($_GET['event']) ? self::sanitize_event_key(filter_var(wp_unslash($_GET['event']), FILTER_VALIDATE_REGEXP, self::QUERY_KEY_FILTER)) : '';

		check_admin_referer('cronmon_'.$sAction.'_'.$sKey);
		$this->require_capability();

		// Untrusted: the page the action came from, read only after the nonce and capability have
		// passed. sanitize_key() on read, then run_redirect() maps it to one of two literal screens.
		// Only run-now is offered from Run History (Retry); every other action returns to Events.
		$sPage = 'run' === $sAction && isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

		$aKey = self::parse_event_key($sKey);

		if(null === $aKey)
		{
			$this->redirect_back('cronmon_events', '', 0, __('That event reference was malformed.', 'mcron-monitor'));

			return;
		}

		// Every branch below this line proves the reference names an event that is really in the
		// cron option, not only that it parses. Without it, guard_on/guard_off would happily
		// create cronmon_hooks rows for events that do not exist - rows that then show up on no
		// screen and, before the hooks pass in prune(), were never removed either.
		$aLeaf = $this->find_event($aKey['timestamp'], $aKey['hook'], $aKey['args_hash']);

		if(null === $aLeaf)
		{
			$aGone = self::run_redirect($sPage, false);
			$this->redirect_back($aGone['page'], $aGone['code']);

			return;
		}

		if('guard_on' === $sAction || 'guard_off' === $sAction)
		{
			if(false === $this->oStore->set_dedupe_guard($aKey['hook'], $aKey['args_hash'], 'guard_on' === $sAction))
			{
				$this->redirect_back('cronmon_events', '', 0, __('The duplicate guard setting could not be saved. Try again.', 'mcron-monitor'));

				return;
			}

			$this->redirect_back('cronmon_events', 'guard_on' === $sAction ? 'guard_on' : 'guard_off');

			return;
		}

		if('pause' === $sAction || 'resume' === $sAction || 'delete' === $sAction)
		{
			$sError = $this->apply_event_action($sAction, $aKey, $aLeaf);

			if('' !== $sError)
			{
				$this->redirect_back('cronmon_events', '', 0, $sError);

				return;
			}

			$this->clear_findings_badge();
			$this->redirect_back('cronmon_events', array('pause' => 'paused', 'resume' => 'resumed', 'delete' => 'deleted')[$sAction], 'delete' === $sAction ? 1 : 0);

			return;
		}

		$this->run_one_event($aKey, $aLeaf, $sPage);
	}

	/**
	 * Moves one event to the front of the queue and asks WordPress to spawn cron.
	 *
	 * Deliberately NOT do_action() on the hook inside this request. A cron callback run from an
	 * admin request gets a different user, a different memory limit and a different time limit
	 * from the ones it fails under, which is exactly the difference a diagnostic tool exists to
	 * preserve.
	 *
	 * The existing occurrence is removed before the new one is scheduled, in that order: the
	 * opt-in duplicate guard would otherwise see the event it is about to replace and reject it.
	 *
	 * @since 1.5.1
	 *
	 * @since 2.0.0 $sPage, for Run History's Retry.
	 *
	 * @param array  $aKey  Output of parse_event_key().
	 * @param array  $aLeaf The cron option leaf: args, schedule, interval.
	 * @param string $sPage The page the action was sent from; run_redirect() safelists it.
	 * @return void
	 */
	protected function run_one_event($aKey, $aLeaf, $sPage = '')
	{
		$aArgs     = is_array($aLeaf['args'] ?? null) ? $aLeaf['args'] : array();
		// N-33: a schedule that is not a name (array or object, from a corrupt cron option) cannot be
		// cast or passed to core, so the event runs as a single event, as edit_event() restores it.
		$mSchedule = CRONMON_Schedule::is_schedule_name($aLeaf['schedule'] ?? false) ? (string) $aLeaf['schedule'] : false;
		$aTo       = self::run_redirect($sPage, true);

		$mRemoved = wp_unschedule_event($aKey['timestamp'], $aKey['hook'], $aArgs, true);

		if(is_wp_error($mRemoved))
		{
			$this->redirect_back($aTo['page'], '', 0, $mRemoved->get_error_message());

			return;
		}

		$mScheduled = empty($mSchedule)
			? wp_schedule_single_event(time() - 1, $aKey['hook'], $aArgs, true)
			: wp_schedule_event(time() - 1, (string) $mSchedule, $aKey['hook'], $aArgs, true);

		if(is_wp_error($mScheduled))
		{
			// Put the original occurrence back, as CRONMON_Control::edit_event() does. The
			// unschedule above already succeeded, so returning here without a restore would leave a
			// recurring event stopped for good. Every value comes from the cron option leaf that
			// handle_get_action() looked up, not from the request.
			$mRestored = empty($mSchedule)
				? wp_schedule_single_event((int) $aKey['timestamp'], $aKey['hook'], $aArgs, true)
				: wp_schedule_event((int) $aKey['timestamp'], (string) $mSchedule, $aKey['hook'], $aArgs, true);

			if(is_wp_error($mRestored) || false === $mRestored)
			{
				$this->redirect_back($aTo['page'], '', 0, sprintf(
					/* translators: 1: reason the run was refused, 2: hook name that could not be restored. */
					__('Run now failed (%1$s) and the original event for "%2$s" could not be restored either. Reschedule it manually.', 'mcron-monitor'),
					$mScheduled->get_error_message(),
					$aKey['hook']
				));

				return;
			}

			$this->redirect_back($aTo['page'], '', 0, $mScheduled->get_error_message());

			return;
		}

		// The doing_cron transient is left alone on purpose. Deleting it would let this spawn jump
		// a cron process that is running right now, which is the one thing a monitoring plugin
		// must not do to the thing it monitors. If the lock is held, the event runs on the next
		// spawn instead, and the notice says so.
		spawn_cron();

		$this->clear_findings_badge();
		$this->redirect_back($aTo['page'], $aTo['code']);
	}

	/**
	 * Pauses, resumes or unschedules one event that the caller has already proven exists.
	 *
	 * The one code path for these three actions, shared by the row links and the bulk dropdown, so
	 * a bulk action cannot drift from what the same click on a single row does. It neither
	 * redirects nor clears the badge: the row handler does both once, the bulk handler once per batch.
	 *
	 * Untrusted: nothing reaches here from the request directly. $sAction is one of the literals
	 * the callers check against a safelist, and $aKey/$aLeaf come from parse_event_key() of a
	 * sanitised key plus find_event()'s exact lookup in the cron option, which every caller runs
	 * first. An action outside the three is refused, not defaulted to one of them.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sAction 'pause', 'resume' or 'delete'.
	 * @param array  $aKey    Output of parse_event_key().
	 * @param array  $aLeaf   The cron option leaf, for its args array.
	 * @return string '' on success, otherwise an already-translated failure message.
	 */
	protected function apply_event_action($sAction, $aKey, $aLeaf)
	{
		// Per hook, like the pauser itself - never per event. The cron option can hold the same
		// hook at several timestamps, and pausing one occurrence but not the others would
		// contradict the "its callbacks are suppressed everywhere" claim the verdict makes.
		if('pause' === $sAction)
		{
			$this->oPauser->pause($aKey['hook']);

			return '';
		}

		if('resume' === $sAction)
		{
			$this->oPauser->resume($aKey['hook']);

			return '';
		}

		if('delete' !== $sAction)
		{
			return __('That action is not available.', 'mcron-monitor');
		}

		// The args ARRAY, never args_hash: wp_unschedule_event() recomputes md5(serialize($args))
		// itself, so handing it the hash unsets a key that does not exist and returns true having
		// deleted nothing at all.
		$mRemoved = wp_unschedule_event($aKey['timestamp'], $aKey['hook'], is_array($aLeaf['args'] ?? null) ? $aLeaf['args'] : array(), true);

		if(is_wp_error($mRemoved))
		{
			return $mRemoved->get_error_message();
		}

		if(false === $mRemoved)
		{
			/* translators: %s: cron hook name. */
			return sprintf(__('%s could not be unscheduled.', 'mcron-monitor'), $aKey['hook']);
		}

		return '';
	}

	/**
	 * Handles the Events screen's bulk pause, resume and delete.
	 *
	 * Untrusted: every POST field - the page, both dropdowns and every checkbox value. Stopped by:
	 * the dropdowns are sanitize_key()d and looked up in the literal BULK_ACTIONS safelist; nothing
	 * else is read until check_admin_referer() on the list table's own bulk nonce and the
	 * manage_options check have both passed; each key is sanitised as it is read (below), the batch
	 * is capped by parse_bulk_keys(), and every key is then proven by exact lookup in the cron
	 * option before apply_event_action() - the row links' own code path - acts on it.
	 *
	 * @since 1.5.1
	 * @since 2.0.0 Pause and resume, through the single-row code path; batch capped.
	 *
	 * @return void
	 */
	protected function maybe_handle_bulk_action()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- this only decides whether the request is ours at all; check_admin_referer() runs before anything is acted on.
		if('cronmon_events' !== (isset($_POST['page']) ? sanitize_key(wp_unslash($_POST['page'])) : ''))
		{
			return;
		}

		// filter_var() first so a look-alike ("CRONMON_DELETE", a padded value) is refused rather
		// than lowercased and trimmed into a real action by sanitize_key(); core's "-1" becomes ''.
		$sTop    = self::BULK_ACTIONS[isset($_POST['action']) ? sanitize_key(filter_var(wp_unslash($_POST['action']), FILTER_VALIDATE_REGEXP, array('options' => array('regexp' => '/^[a-z_]+$/D')))) : ''] ?? '';
		$sBottom = self::BULK_ACTIONS[isset($_POST['action2']) ? sanitize_key(filter_var(wp_unslash($_POST['action2']), FILTER_VALIDATE_REGEXP, array('options' => array('regexp' => '/^[a-z_]+$/D')))) : ''] ?? '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if('' === $sTop && '' === $sBottom)
		{
			return;
		}

		// The nonce WP_List_Table::display() prints for us, named after the table's plural.
		check_admin_referer('bulk-cronmon-events');
		$this->require_capability();

		// The top and bottom dropdowns are two fields of one form. When both name an action and
		// they differ, there is no telling which Apply was clicked - guessing could delete what
		// the user meant to pause, so nothing is done.
		if('' !== $sTop && '' !== $sBottom && $sTop !== $sBottom)
		{
			$this->redirect_back('cronmon_events', '', 0, __('The two bulk action menus name different actions. Choose one action and try again; nothing was changed.', 'mcron-monitor'));

			return;
		}

		$sAction = '' !== $sTop ? $sTop : $sBottom;

		// Untrusted: every checkbox value. Each is sanitised by sanitize_event_key() as it is read,
		// not by sanitize_text_field() - a text-sanitised key is a different string for some real
		// hook names and finds nothing, which used to be skipped in silence. A malformed value
		// becomes '' and fails to parse, find_event() then requires an exact match in the cron
		// option, and every value failing either is counted and reported rather than dropped.
		// FILTER_FORCE_ARRAY keeps the old (array) cast's handling of a single posted value; an item of
		// the wrong shape becomes false and a nested array stays an array, and sanitize_event_key()
		// turns both into ''.
		$aBatch = self::parse_bulk_keys(isset($_POST['cronmon_event']) ? array_map(static function($mKey) { return self::sanitize_event_key($mKey, true); }, (array) filter_var(wp_unslash($_POST['cronmon_event']), FILTER_VALIDATE_REGEXP, self::FORM_KEY_FILTER + array('flags' => FILTER_FORCE_ARRAY))) : array());

		if(null === $aBatch)
		{
			/* translators: %s: the most events one bulk action accepts. */
			$this->redirect_back('cronmon_events', '', 0, sprintf(__('Select at most %s events at a time; nothing was changed.', 'mcron-monitor'), number_format_i18n(self::BULK_MAX_KEYS)));

			return;
		}

		if(array() === $aBatch['keys'] && 0 === $aBatch['skipped'])
		{
			$this->redirect_back('cronmon_events', '', 0, __('No events were selected.', 'mcron-monitor'));

			return;
		}

		$iSkipped = $aBatch['skipped'];
		$iDone    = 0;
		$aHooks   = array();
		$aErrors  = array();

		// Read once, before anything changes: a hook counts as paused or resumed only when this
		// batch flipped it, so resuming hooks that were never paused does not report "3 hooks resumed".
		// Delete counts events, not hooks, so it needs no map.
		$aWasPaused = 'delete' === $sAction ? array() : $this->oPauser->paused_hooks();

		foreach($aBatch['keys'] as $sKey)
		{
			$aKey  = self::parse_event_key($sKey);
			$aLeaf = null === $aKey ? null : $this->find_event($aKey['timestamp'], $aKey['hook'], $aKey['args_hash']);

			// Gone since the screen rendered (it ran, or something else removed it): skipped and
			// counted, never fatal to the rest of the batch.
			if(null === $aLeaf)
			{
				$iSkipped++;
				continue;
			}

			$sError = $this->apply_event_action($sAction, $aKey, $aLeaf);

			if('' !== $sError)
			{
				$aErrors[] = $sError;
				continue;
			}

			$iDone++;

			// Exact key lookup on a map this plugin wrote; an unchanged hook is left out of the
			// count, not reported as skipped - it was found, and the skipped notice says it was not.
			if(('pause' === $sAction) !== isset($aWasPaused[$aKey['hook']]))
			{
				$aHooks[$aKey['hook']] = true;
			}
		}

		// Pause and resume act per hook, so three ticked events on one hook are one hook paused.
		$iDone = 'delete' === $sAction ? $iDone : count($aHooks);

		if($iDone > 0)
		{
			$this->clear_findings_badge();
		}

		$sCode = array('pause' => 'bulk_paused', 'resume' => 'bulk_resumed', 'delete' => 'bulk_deleted')[$sAction];

		// Every key was found and acted on without error, yet no hook flipped: each was already in
		// the state asked for. Said so, rather than a redirect with no notice at all.
		if('delete' !== $sAction && 0 === $iDone && 0 === $iSkipped && array() === $aErrors)
		{
			$sCode = 'pause' === $sAction ? 'bulk_paused_none' : 'bulk_resumed_none';
		}

		// Counts only, never keys: the keys are request text and have no business in a notice.
		$this->redirect_back('cronmon_events', $sCode, $iDone, $aErrors ? implode(' ', $aErrors) : '', $iSkipped);
	}

	/**
	 * Turns the sanitised checkbox values of one bulk action into the batch to act on.
	 *
	 * Pure: no WordPress calls, so tests/run.php exercises it directly.
	 *
	 * Untrusted: every item, which the caller has passed through sanitize_event_key() on read - so a
	 * malformed value arrives here as '' (or as anything else, if a caller forgets). Stopped by:
	 * the batch is refused whole above BULK_MAX_KEYS, counted before any de-duplication so padding
	 * cannot slip past it; only non-empty strings are kept; repeats of a key are acted on once.
	 * This proves shape only - the caller still proves every key names a live event.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mKeys Sanitised keys, '' for each value that was refused.
	 * @return array|null array('keys' => string[] unique in posted order, 'skipped' => int count of
	 *                    refused items), or null when the batch is over the cap or not an array.
	 */
	public static function parse_bulk_keys($mKeys)
	{
		if(!is_array($mKeys) || count($mKeys) > self::BULK_MAX_KEYS)
		{
			return null;
		}

		$aKeys    = array();
		$iSkipped = 0;

		foreach($mKeys as $mKey)
		{
			if(!is_string($mKey) || '' === $mKey)
			{
				$iSkipped++;
				continue;
			}

			$aKeys[$mKey] = true;
		}

		// Keys of a PHP array: a numeric-looking string comes back as int, so cast every one back.
		return array(
			'keys'    => array_map('strval', array_keys($aKeys)),
			'skipped' => $iSkipped,
		);
	}

	/**
	 * Streams the current filtered Run History view as CSV.
	 *
	 * @since 1.5.1
	 *
	 * @return void Sends the file and exits.
	 */
	protected function export_runs_csv()
	{
		require_once dirname(__FILE__).'/class--runs-table.php';

		$oTable = new CRONMON_Runs_Table($this->oStore);

		// One row more than the cap, purely to find out whether there WAS a row beyond it. The
		// default retention is 50,000 rows against a 5,000-row export cap, so truncation is the
		// ordinary case rather than the edge case - and a spreadsheet that silently stops at
		// 5,000 looks exactly like a site that only ever ran 5,000 cron events. Whoever opens the
		// file is not looking at this screen any more, so the file itself has to say so.
		$aRows       = $oTable->fetch_rows(self::EXPORT_MAX_ROWS + 1, 0);
		$bTruncated  = count($aRows) > self::EXPORT_MAX_ROWS;
		$aRows       = array_slice($aRows, 0, self::EXPORT_MAX_ROWS);

		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=cronmon-runs-'.gmdate('Ymd-His').'.csv');

		$oOutput = fopen('php://output', 'w');

		// The empty $escape at every call site is not decoration: PHP 8.4 deprecates calling
		// fputcsv() without it, and the stream here is php://output - so on a site with
		// WP_DEBUG_DISPLAY on, exactly the site that installs a cron diagnostic plugin, the
		// deprecation text is written into the CSV body. '' is valid from 7.4 and is the value
		// the parameter is due to default to in PHP 9.
		fputcsv($oOutput, array('id', 'hook', 'status', 'started_at_utc', 'duration_seconds', 'memory_peak_bytes', 'queries', 'callbacks', 'error'), ',', '"', '');

		foreach($aRows as $aRow)
		{
			fputcsv($oOutput, array(
				self::csv_cell($aRow['id'] ?? ''),
				self::csv_cell($aRow['hook'] ?? ''),
				self::csv_cell(CRONMON_Runs_Table::status_label((int) ($aRow['status'] ?? 0))),
				// UTC in the export, not site time: an exported file is read somewhere else, and
				// gmdate() plus the column name is unambiguous where a local time is not.
				self::csv_cell(gmdate('Y-m-d H:i:s', (int) ($aRow['started_at'] ?? 0))),
				self::csv_cell($aRow['duration'] ?? ''),
				self::csv_cell($aRow['memory_peak'] ?? ''),
				self::csv_cell($aRow['queries'] ?? ''),
				self::csv_cell($aRow['callback_count'] ?? ''),
				self::csv_cell($aRow['error_message'] ?? ''),
			), ',', '"', '');
		}

		if($bTruncated)
		{
			fputcsv($oOutput, array(
				self::csv_cell(sprintf(
					/* translators: %d: the maximum number of rows a single export contains. */
					__('-- truncated: this export stops at the newest %d rows. Narrow the filters on the Run History screen and export again to reach older runs. --', 'mcron-monitor'),
					self::EXPORT_MAX_ROWS
				)),
			), ',', '"', '');
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- $oOutput is php://output, the HTTP response body, not a file. WP_Filesystem is an abstraction over a filesystem and has no way to address a PHP output stream, so there is no alternative to close this handle with.
		fclose($oOutput);

		exit;
	}

	/**
	 * Streams the current scheduled events list as CSV.
	 *
	 * Mirrors export_runs_csv() throughout, including the explicit empty $escape argument on every
	 * fputcsv() call: PHP 8.4+ deprecates calling it without that argument, and the stream here is
	 * php://output, so on a site with WP_DEBUG_DISPLAY on the deprecation text would otherwise be
	 * written straight into the CSV body.
	 *
	 * Unlike the run history, get_events() already reads the whole cron option into memory before
	 * this method is called - there is no query to LIMIT - so the truncation check is a plain
	 * count() against the full array rather than the "one row over the cap" trick the run history
	 * export needs for its paged query.
	 *
	 * @since 1.1.0
	 *
	 * @return void Sends the file and exits.
	 */
	protected function export_events_csv()
	{
		$aRows      = $this->oInspector->get_events();
		$bTruncated = count($aRows) > self::EXPORT_MAX_ROWS;
		$aRows      = array_slice($aRows, 0, self::EXPORT_MAX_ROWS);

		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=cronmon-events-'.gmdate('Ymd-His').'.csv');

		$oOutput = fopen('php://output', 'w');

		// The empty $escape at every call site is not decoration - see export_runs_csv() above for
		// why it is required.
		fputcsv($oOutput, array('hook', 'args_preview', 'args_hash', 'next_run_utc', 'next_run_site_time', 'schedule', 'interval_seconds', 'owner', 'verdict', 'paused'), ',', '"', '');

		foreach($aRows as $aRow)
		{
			$iTimestamp = (int) ($aRow['timestamp'] ?? 0);
			$aArgs      = is_array($aRow['args'] ?? null) ? $aRow['args'] : array();
			$aOwner     = is_array($aRow['components'] ?? null) ? $aRow['components'] : array();
			$aVerdict   = is_array($aRow['verdict'] ?? null) ? $aRow['verdict'] : array();

			fputcsv($oOutput, array(
				self::csv_cell($aRow['hook'] ?? ''),
				self::csv_cell(CRONMON_Functions::args_preview($aArgs)),
				self::csv_cell($aRow['args_hash'] ?? ''),
				// UTC alongside the site time, for the same reason as the run history export: the
				// file is read somewhere other than this screen, and gmdate() plus the column name
				// is unambiguous where a bare local time is not.
				self::csv_cell(gmdate('Y-m-d H:i:s', $iTimestamp)),
				self::csv_cell(wp_date('Y-m-d H:i:s', $iTimestamp)),
				self::csv_cell($aRow['schedule'] ?? ''),
				self::csv_cell($aRow['interval'] ?? ''),
				self::csv_cell(implode(', ', $aOwner)),
				self::csv_cell($aVerdict['verdict'] ?? ''),
				// get_events() already merged both pause sources - this plugin's own CRONMON_Pauser
				// and WP Crontrol's paused-hooks option - into this one boolean, the same way it
				// feeds the paused verdict and the Events screen's Pause/Resume link. Re-deriving it
				// here from either source alone would risk a CSV that disagrees with the screen.
				self::csv_cell(!empty($aRow['paused']) ? __('yes', 'mcron-monitor') : __('no', 'mcron-monitor')),
			), ',', '"', '');
		}

		if($bTruncated)
		{
			fputcsv($oOutput, array(
				self::csv_cell(sprintf(
					/* translators: %d: the maximum number of rows a single export contains. */
					__('-- truncated: this export stops at the first %d scheduled events. --', 'mcron-monitor'),
					self::EXPORT_MAX_ROWS
				)),
			), ',', '"', '');
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- $oOutput is php://output, the HTTP response body, not a file. WP_Filesystem is an abstraction over a filesystem and has no way to address a PHP output stream, so there is no alternative to close this handle with.
		fclose($oOutput);

		exit;
	}

	/**
	 * Neutralises a value that a spreadsheet would otherwise treat as a formula.
	 *
	 * Excel, LibreOffice and Sheets all evaluate a cell beginning =, +, - or @, and a leading tab
	 * or carriage return slides a payload past a naive check. Hook names and error messages are
	 * written by whatever plugin scheduled or crashed, so they are attacker-influenced text.
	 * Pure and static so that a reader can see this was done on purpose.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mValue Whatever is going into the cell.
	 * @return string Safe to write. Arrays and objects become an empty cell rather than "Array".
	 */
	public static function csv_cell($mValue)
	{
		if(is_array($mValue) || is_object($mValue) || null === $mValue)
		{
			return '';
		}

		$sValue = (string) $mValue;

		if('' === $sValue)
		{
			return '';
		}

		// A spreadsheet whose list separator is ";", or one importing tab-separated text, splits the
		// cell there, so each ";" or tab starts a cell too. A leading tab is left to the check below.
		$sValue = preg_replace('/(;|(?!^)\t)(?=[=+\-@\t\r])/', "\$1'", $sValue);

		if(in_array(substr($sValue, 0, 1), array('=', '+', '-', '@', "\t", "\r"), true))
		{
			return "'".$sValue;
		}

		return $sValue;
	}

	/**
	 * Splits a checkbox/link value back into its three parts.
	 *
	 * Ordered timestamp|args_hash|hook, not hook last by accident: a hook name is arbitrary text
	 * and may itself contain a pipe, so the variable-length part has to be the tail.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $sKey The composed key.
	 * @return array|null timestamp int, args_hash string, hook string. Null when unparsable.
	 */
	public static function parse_event_key($sKey)
	{
		if(!is_string($sKey))
		{
			return null;
		}

		$aParts = explode('|', $sKey, 3);

		if(3 !== count($aParts) || '' === $aParts[2] || !ctype_digit($aParts[0]))
		{
			return null;
		}

		return array(
			'timestamp' => (int) $aParts[0],
			'args_hash' => $aParts[1],
			'hook'      => $aParts[2],
		);
	}

	/**
	 * Sanitises an event key read from the request, on the line it is read.
	 *
	 * The key is an identifier, not text, so it is validated to the exact shape event_key()
	 * produces instead of passing through a text sanitiser: sanitize_text_field() rewrites hook
	 * names holding <...>, %xx or doubled whitespace, and the rewritten key would neither match the
	 * nonce minted for it nor find the event. A digits-only timestamp, core's md5 args hash, and a
	 * non-empty hook of valid UTF-8 with no control characters - anything else is refused whole,
	 * never trimmed into a near match. Callers still prove the key names a live event by exact
	 * lookup in the cron option before acting on it.
	 *
	 * Form fields carry the key rawurlencode()d, so esc_attr() prints it unchanged: an encoded key
	 * holds only [A-Za-z0-9%._~-], none of which esc_attr() touches, where the raw key would lose
	 * a literal "&amp;" in a hook name to esc_attr()'s no-double-encode rule. Query-string keys
	 * are not flagged - PHP has already decoded those, and decoding twice would turn a hook's
	 * own "%41" into "A".
	 *
	 * @since 1.5.5
	 *
	 * @param mixed $mRaw        The unslashed request value.
	 * @param bool  $bUrlEncoded True for a form field printed with esc_attr(rawurlencode($sKey)).
	 * @return string The well-formed, decoded key, or '' when the value is not one.
	 */
	public static function sanitize_event_key($mRaw, $bUrlEncoded = false)
	{
		if($bUrlEncoded)
		{
			// Only exact rawurlencode() output is decoded; a raw or double-encoded value is refused.
			$mRaw = is_string($mRaw) && rawurlencode(rawurldecode($mRaw)) === $mRaw ? rawurldecode($mRaw) : null;
		}

		$aKey = self::parse_event_key($mRaw);

		// The /u modifier makes preg_match() fail outright on invalid UTF-8; /D stops $ accepting a
		// final newline, the same hook rule as QUERY_KEY_FILTER and CRONMON_Runs_Table::retry_event().
		if(null === $aKey || 1 !== preg_match('/^[a-f0-9]{32}$/D', $aKey['args_hash']) || 1 !== preg_match('/^[^\x00-\x1F\x7F]+$/Du', $aKey['hook']))
		{
			return '';
		}

		// Rebuilt and compared, so a padded or overflowing timestamp is refused, not normalised.
		$sKey = self::event_key($aKey);

		return $sKey === $mRaw ? $sKey : '';
	}

	/**
	 * The key an Events row hands to its links and its checkbox.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aEvent One CRONMON_Inspector::get_events() row.
	 * @return string "timestamp|args_hash|hook". The hook goes last because it is the only part
	 *                that can itself contain a '|', so parse_event_key() splits on the first two
	 *                and keeps the remainder whole.
	 */
	public static function event_key($aEvent)
	{
		return ((int) $aEvent['timestamp']).'|'.((string) $aEvent['args_hash']).'|'.((string) $aEvent['hook']);
	}

	/**
	 * A nonced URL for one of the Events screen's row actions.
	 *
	 * @since 1.0.0
	 *
	 * @since 2.0.0 $sPage, so Run History's Retry returns to Run History.
	 *
	 * @param string $sAction One of run, delete, guard_on, guard_off, pause, resume.
	 * @param array  $aEvent  One CRONMON_Inspector::get_events() row.
	 * @param string $sPage   Screen the action returns to: 'cronmon_runs', anything else is Events.
	 *                        Only honoured for 'run'; every other action returns to Events.
	 * @return string Unescaped URL; escape it with esc_url() where it is printed.
	 */
	public static function event_action_url($sAction, $aEvent, $sPage = 'cronmon_events')
	{
		$sKey = self::event_key($aEvent);

		// rawurlencode() because add_query_arg() does not: core's build_query() passes false for
		// $urlencode, so only pre-existing query-string values are re-encoded and the ones added
		// here are concatenated raw. A hook name containing '+' would come back as a space and
		// the rebuilt key would no longer match the nonce this line mints for it; one containing
		// '&' would inject a parameter into the plugin's own URL.
		//
		// The nonce action keeps the DECODED key, on both sides: handle_get_action() computes it
		// from $_GET, which PHP has already decoded.
		$sUrl = add_query_arg(
			array(
				'page'           => self::run_redirect($sPage, true)['page'],
				'cronmon_action' => $sAction,
				'event'          => rawurlencode($sKey),
			),
			admin_url('tools.php')
		);

		return wp_nonce_url($sUrl, 'cronmon_'.$sAction.'_'.$sKey);
	}

	/**
	 * Where a row action returns, and which notice it shows there.
	 *
	 * Untrusted: $sPage is the request's page parameter. Stopped by: an exact comparison with one
	 * literal; every other value, including non-strings, is the Events screen. The result is two
	 * literals of ours, never the request's text.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $sPage  The page the action was sent from.
	 * @param bool  $bFound Whether the event was still in the cron option at click time.
	 * @return array page string, code string (a notice_text() code).
	 */
	public static function run_redirect($sPage, $bFound)
	{
		if('cronmon_runs' === $sPage)
		{
			return array('page' => 'cronmon_runs', 'code' => $bFound ? 'retried' : 'retry_gone');
		}

		return array('page' => 'cronmon_events', 'code' => $bFound ? 'ran' : 'not_found');
	}

	/**
	 * The URL of the add/edit event form.
	 *
	 * No nonce, unlike event_action_url(): this URL only chooses which form to display, it changes
	 * nothing, and render_event_form() re-reads the cron option and proves the reference names a
	 * real event before pre-filling anything from it - the same discipline pin_target() uses for
	 * the read-only pin form link.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aItem One CRONMON_Inspector::get_events() row, or empty for the blank add form.
	 * @return string Unescaped URL; escape it with esc_url() where it is printed.
	 */
	public static function event_form_url($aItem = array())
	{
		$aArgs = array('page' => 'cronmon_event');

		if(!empty($aItem))
		{
			// rawurlencode() for the same reason as event_action_url(): add_query_arg() does not
			// encode values it is handed, so a hook name containing '+' or '&' would otherwise come
			// back mangled or split into an extra parameter of this plugin's own URL.
			$aArgs['event'] = rawurlencode(self::event_key($aItem));
		}

		return add_query_arg($aArgs, admin_url('tools.php'));
	}

	/**
	 * The interval column text for a stored schedule that is registered nowhere.
	 *
	 * A digit string of at most 15 digits goes through number_format_i18n(), like the registered
	 * rows. A longer one stays as stored: number_format_i18n() formats through a float, which is
	 * exact only below 2^53, so 9223372036854775807 would print as ...808.
	 *
	 * Untrusted: the stored entry, which any code can write to the option. Stopped by:
	 * ctype_digit() plus the 15-digit bound; the caller escapes the returned text.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mSchedule The stored entry.
	 * @return string Formatted when it is a whole number of at most 15 digits, else as stored_interval_text() returns it.
	 */
	public static function stored_interval_display($mSchedule)
	{
		$sText = CRONMON_Schedules::stored_interval_text($mSchedule);

		if(ctype_digit($sText) && strlen($sText) <= 15)
		{
			return number_format_i18n((int) $sText);
		}

		return $sText;
	}

	/**
	 * The success text for a redirect's message code.
	 *
	 * Failures do not come through here: they travel as their own already-translated message so
	 * that a WP_Error from core reaches the screen intact rather than being flattened to "failed".
	 *
	 * Untrusted: $sCode comes off the query string. A strict key lookup in a literal safelist (not a
	 * loose switch) is what stops it: anything but an exact string key yields ''.
	 *
	 * @since 1.0.0
	 *
	 * @since 2.0.0 The bulk_* codes and $iSkipped.
	 *
	 * @param mixed  $sCode    Message code from the query string; any type, non-strings yield ''.
	 * @param int    $iCount   Affected rows, where the message needs one.
	 * @param int    $iSkipped Items a bulk action skipped; read only by the bulk_* codes.
	 * @return string Empty for an unknown code, or a bulk_deleted/paused/resumed code with nothing done or skipped.
	 */
	public static function notice_text($sCode, $iCount = 0, $iSkipped = 0)
	{
		if(!is_string($sCode))
		{
			return '';
		}

		$iCount   = max(0, (int) $iCount);
		$iSkipped = max(0, (int) $iSkipped);

		if('bulk_deleted' === $sCode || 'bulk_paused' === $sCode || 'bulk_resumed' === $sCode)
		{
			// Each counted sentence is built whole, plural and all, before the sentence that joins
			// them, so no _n() result is ever spliced into another translatable string's middle.
			$sDone = '';

			if('bulk_deleted' === $sCode && $iCount > 0)
			{
				/* translators: %s: number of scheduled events deleted. */
				$sDone = sprintf(_n('%s event deleted.', '%s events deleted.', $iCount, 'mcron-monitor'), number_format_i18n($iCount));
			}
			elseif('bulk_paused' === $sCode && $iCount > 0)
			{
				/* translators: %s: number of hooks paused. */
				$sDone = sprintf(_n('%s hook paused. Its callbacks are suppressed when it fires; its events stay scheduled.', '%s hooks paused. Their callbacks are suppressed when they fire; their events stay scheduled.', $iCount, 'mcron-monitor'), number_format_i18n($iCount));
			}
			elseif('bulk_resumed' === $sCode && $iCount > 0)
			{
				/* translators: %s: number of hooks resumed. */
				$sDone = sprintf(_n('%s hook resumed.', '%s hooks resumed.', $iCount, 'mcron-monitor'), number_format_i18n($iCount));
			}

			if(0 === $iSkipped)
			{
				return $sDone;
			}

			if('' === $sDone)
			{
				/* translators: %s: number of selected events that were skipped. */
				return sprintf(_n('%s selected event was skipped: it is no longer scheduled, or its reference was malformed.', '%s selected events were skipped: they are no longer scheduled, or their references were malformed.', $iSkipped, 'mcron-monitor'), number_format_i18n($iSkipped));
			}

			/* translators: 1: a complete sentence saying how many events or hooks were changed, 2: number of selected events that were skipped. */
			return sprintf(_n('%1$s %2$s selected event was skipped: it is no longer scheduled, or its reference was malformed.', '%1$s %2$s selected events were skipped: they are no longer scheduled, or their references were malformed.', $iSkipped, 'mcron-monitor'), $sDone, number_format_i18n($iSkipped));
		}

		/* translators: %s: number of scheduled events deleted. */
		$sDeleted = sprintf(_n('%s event deleted.', '%s events deleted.', $iCount, 'mcron-monitor'), number_format_i18n($iCount));

		$aTexts = array(
			'ran'              => __('Event moved to the front of the queue. It runs on the next cron spawn, in its own request - check Run History in a minute.', 'mcron-monitor'),
			'deleted'          => $sDeleted,
			'not_found'        => __('That event is no longer in the cron option - it has already run or been removed.', 'mcron-monitor'),
			'retried'          => __('Retry queued. The event was moved to the front of the queue and runs on the next cron spawn, in its own request; its new run appears at the top of this list once it has fired.', 'mcron-monitor'),
			'retry_gone'       => __('Nothing was retried: that event is no longer scheduled with the same arguments - it has already run, been rescheduled or been removed.', 'mcron-monitor'),
			'guard_on'         => __('Duplicate guard enabled for this event. Attempts to schedule an identical recurring copy will be rejected and listed on this screen.', 'mcron-monitor'),
			'guard_off'        => __('Duplicate guard disabled for this event.', 'mcron-monitor'),
			'paused'           => __('Hook paused. Cron Monitor suppresses its callbacks when it fires; the event stays scheduled and keeps firing on time, and every firing is still recorded.', 'mcron-monitor'),
			'resumed'          => __('Hook resumed. Its callbacks run normally again.', 'mcron-monitor'),
			'bulk_paused_none' => __('Nothing changed: every selected hook was already paused.', 'mcron-monitor'),
			'bulk_resumed_none' => __('Nothing changed: none of the selected hooks was paused.', 'mcron-monitor'),
			'blocked_cleared'  => __('Blocked scheduling attempts cleared.', 'mcron-monitor'),
			'pinned'           => __('Event pinned. Its next run has been moved to that time, and every later run stays at it through daylight-saving changes.', 'mcron-monitor'),
			'unpinned'         => __('Pin removed. The event keeps its current next run and returns to the interval-based cadence.', 'mcron-monitor'),
			'added'            => __('Event scheduled.', 'mcron-monitor'),
			'edited'           => __('Event updated.', 'mcron-monitor'),
			'schedule_added'   => __('Schedule added. It is available in the recurrence list wherever an event is scheduled.', 'mcron-monitor'),
			'schedule_deleted' => __('Schedule deleted.', 'mcron-monitor'),
			'recording_on'     => __('Run recording is on. The next cron request will start writing rows again.', 'mcron-monitor'),
			'recording_off'    => __('Run recording is off. Nothing new will be recorded, and the fatal, killed, drift and starvation alerts stop with it - they are all raised from inside a recorded run. The overdue alert and every screen that reads the schedule keep working. Rows already recorded are kept until retention removes them.', 'mcron-monitor'),
		);

		return $aTexts[$sCode] ?? '';
	}

	/**
	 * Renders the Scheduled Events screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_events_page()
	{
		$this->require_capability();

		require_once dirname(__FILE__).'/class--events-table.php';

		$oTable = new CRONMON_Events_Table($this->oInspector);
		$oTable->prepare_items();

		$aBlocked      = get_option(CRONMON_Inspector::BLOCKED_OPTION, array());
		$aBlocked      = is_array($aBlocked) ? $aBlocked : array();
		$bTablesExist  = $this->oStore->tables_exist();
		$aNotice       = $this->request_notice();
		$sClearBlocked = wp_nonce_url(add_query_arg(array('page' => 'cronmon_events', 'cronmon_action' => 'clear_blocked'), admin_url('tools.php')), 'cronmon_clear_blocked');
		$aPinTarget    = $this->pin_target($oTable->items);

		// Its own nonce action, cronmon_export_events, distinct from the Run History export - the
		// two stream different data and must not accept each other's nonce.
		$oTable->sExportUrl = wp_nonce_url(add_query_arg(array('page' => 'cronmon_events', 'cronmon_action' => 'export_events'), admin_url('tools.php')), 'cronmon_export_events');

		// Built from all_items() rather than from ->items: the pile-up the timeline exists to show
		// is a fact about the whole schedule, and paging it would hide the half of it on page 2.
		$aTimeline = CRONMON_Inspector::timeline($oTable->all_items(), time());

		$this->oFunctions->print_settings_navigation('events');

		include dirname(__FILE__).'/views/page-events.php';
	}

	/**
	 * The event the pin form should be shown for, when the query string names one.
	 *
	 * Read-only: choosing which form to display changes nothing, so there is no nonce. The
	 * reference is validated by parsing it and then matching it against the events actually on
	 * screen, so a fabricated one produces no form rather than a form for a phantom event.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aItems The decorated events the table is about to render.
	 * @return array|null key, hook, schedule_label, pinned_time - or null for no form.
	 */
	protected function pin_target($aItems)
	{
		// Untrusted: the query-string key. Sanitised by sanitize_event_key() as it is read, for the
		// same reason as handle_get_action(): a text-sanitised key is a different string for some
		// real hook names. It is a well-formed key or '', parsed, and matched exactly against the
		// table's own rows; the key handed to the form is then rebuilt from the matched row.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only selection of which event's form to render.
		$sKey = isset($_GET['cronmon_pin']) ? self::sanitize_event_key(filter_var(wp_unslash($_GET['cronmon_pin']), FILTER_VALIDATE_REGEXP, self::QUERY_KEY_FILTER)) : '';
		$aKey = '' === $sKey ? null : self::parse_event_key($sKey);

		if(null === $aKey)
		{
			return null;
		}

		foreach((array) $aItems as $aItem)
		{
			if($aItem['hook'] !== $aKey['hook'] || $aItem['args_hash'] !== $aKey['args_hash'] || (int) $aItem['timestamp'] !== $aKey['timestamp'])
			{
				continue;
			}

			if(!CRONMON_Schedule::is_pinnable_event($aItem))
			{
				return null;
			}

			$aSchedules = wp_get_schedules();

			return array(
				'key'            => self::event_key($aItem),
				'hook'           => (string) $aItem['hook'],
				'schedule_label' => CRONMON_Schedules::label($aSchedules[$aItem['schedule']] ?? null, (string) $aItem['schedule']),
				'pinned_time'    => (string) ($aItem['pinned_time'] ?? ''),
			);
		}

		return null;
	}

	/**
	 * Renders the add/edit event form.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function render_event_form()
	{
		$this->require_capability();

		$aState = $this->take_event_form_state();

		if(null !== $aState)
		{
			// A rejected resubmission: the fields show exactly what the user typed, not what is in
			// the cron option, and the arguments preview is skipped - the JSON that failed to parse
			// has no preview to show.
			$bEditing     = '' !== $aState['original'];
			$sOriginal    = $aState['original'];
			$sHookValue   = $aState['values']['cronmon_hook'];
			$sArgsValue   = $aState['values']['cronmon_args'];
			$sWhenValue   = $aState['values']['cronmon_when'];
			$mScheduleV   = $aState['values']['cronmon_recurrence'];
			$aArgsPreview = array();
			$sFormError   = $aState['error'];

			// Never on this path: a resubmission only exists because a POST was refused, and an
			// event whose arguments cannot be typed back in never reaches a POST at all.
			$bReadOnly = false;
		}
		else
		{
			$aItem        = $this->event_form_target();
			$bEditing     = null !== $aItem;
			$sOriginal    = $bEditing ? self::event_key($aItem) : '';
			$sHookValue   = $bEditing ? (string) $aItem['hook'] : '';
			$sArgsValue   = ($bEditing && $aItem['args']) ? wp_json_encode($aItem['args']) : '';
			$sWhenValue   = $bEditing ? wp_date('Y-m-d\TH:i', (int) $aItem['timestamp']) : '';
			$mScheduleV   = $bEditing ? ($aItem['schedule'] ?: CRONMON_Control::ONCE) : CRONMON_Control::ONCE;
			$aArgsPreview = $bEditing ? $aItem['args'] : array();
			$sFormError   = '';

			// WordPress passes a cron callback a plain list, so CRONMON_Control::parse_args_json()
			// refuses anything else - correctly. But wp_json_encode() renders array('key' => 'val')
			// as {"key":"val"}, which is precisely what that validator rejects, so an event carrying
			// map arguments could be opened, could not be saved under any change at all, not even to
			// its time, and was told its own JSON was wrong. The form is shown read-only instead,
			// with the reason on it. Not by hiding the Edit action: this URL is reachable directly,
			// and a missing action explains nothing.
			//
			// S-02: the same holds for any event whose hook or arguments would not come back through
			// the form unchanged - see form_round_trips().
			$bReadOnly = $bEditing && !self::form_round_trips($sHookValue, $aItem['args'], $sArgsValue);
		}

		$aRecurrence = self::recurrence_options(wp_get_schedules(), $mScheduleV);

		$this->oFunctions->print_settings_navigation('events');

		include dirname(__FILE__).'/views/page-event-form.php';
	}

	/**
	 * Whether an event's hook and arguments come back through the edit form exactly as stored.
	 *
	 * The test is the round trip itself: what the fields are pre-filled with, put through the same
	 * parsers handle_save_event() uses, must give back the stored hook and arguments. A %xx, a tag
	 * or a doubled space the parsers refuse, a named set, or an object JSON flattens all fail it,
	 * and saving such an event would otherwise schedule a different (hook, args_hash).
	 *
	 * Untrusted: the hook and arguments, third-party values from the cron option. Stopped by: they
	 * only decide read-only here, through the parsers; the view escapes them where it prints them.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sHook     Stored hook name.
	 * @param mixed  $mArgs     Stored arguments.
	 * @param mixed  $mArgsJson What the arguments field is pre-filled with.
	 * @return bool True when saving the form unchanged would schedule the same event.
	 */
	protected static function form_round_trips($sHook, $mArgs, $mArgsJson)
	{
		return CRONMON_Control::parse_hook($sHook) === $sHook && CRONMON_Control::parse_args_json($mArgsJson) === $mArgs;
	}

	/**
	 * The recurrence choices for the event form, one-time excluded.
	 *
	 * S-04: another plugin's cron_schedules entry may not be an array or may lack a string
	 * display; its key stands in as the label rather than the form failing to render.
	 * S-03: a current schedule that is no longer registered is kept as a choice marked as such,
	 * so the browser does not fall back to One time and saving does not turn the event into a
	 * single run. parse_recurrence() refuses that key on save, so the user has to pick one.
	 *
	 * Untrusted: schedule keys and labels from cron_schedules, the current schedule from the cron
	 * option or a resubmission. Stopped by: the view escapes both where it prints them.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $aSchedules Output of wp_get_schedules().
	 * @param mixed $mCurrent   The schedule the form is pre-filled with.
	 * @return array Schedule key => array{display:string, registered:bool}.
	 */
	protected static function recurrence_options($aSchedules, $mCurrent)
	{
		$aOptions = array();

		foreach((array) $aSchedules as $sKey => $aSchedule)
		{
			$aOptions[(string) $sKey] = array(
				'display'    => CRONMON_Schedules::label($aSchedule, (string) $sKey),
				'registered' => true,
			);
		}

		if(is_string($mCurrent) && '' !== $mCurrent && CRONMON_Control::ONCE !== $mCurrent && !isset($aOptions[$mCurrent]))
		{
			$aOptions[$mCurrent] = array(
				'display'    => $mCurrent,
				'registered' => false,
			);
		}

		return $aOptions;
	}

	/**
	 * The event the form should be pre-filled for, when the query string names one.
	 *
	 * Read-only, like pin_target(): choosing which event to pre-fill changes nothing, so there is
	 * no nonce. The reference is parsed and then matched against the cron option itself, so a
	 * fabricated one produces a blank add form rather than a form pre-filled from thin air.
	 *
	 * @since 1.1.0
	 *
	 * @return array|null hook, args, args_hash, timestamp, schedule - or null for the blank add form.
	 */
	protected function event_form_target()
	{
		// Untrusted: the query-string key. Sanitised by sanitize_event_key() as it is read, for the
		// same reason as handle_get_action(); a well-formed key or '', then matched exactly against
		// the cron option. render_event_form() rebuilds the key it prints from the returned row.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only selection of which event to pre-fill.
		$sKey = isset($_GET['event']) ? self::sanitize_event_key(filter_var(wp_unslash($_GET['event']), FILTER_VALIDATE_REGEXP, self::QUERY_KEY_FILTER)) : '';

		if('' === $sKey)
		{
			return null;
		}

		$aKey = self::parse_event_key($sKey);

		if(null === $aKey)
		{
			return null;
		}

		$aLeaf = $this->find_event($aKey['timestamp'], $aKey['hook'], $aKey['args_hash']);

		if(null === $aLeaf)
		{
			return null;
		}

		return array(
			'hook'      => $aKey['hook'],
			'args_hash' => $aKey['args_hash'],
			'timestamp' => $aKey['timestamp'],
			'args'      => isset($aLeaf['args']) && is_array($aLeaf['args']) ? $aLeaf['args'] : array(),
			'schedule'  => isset($aLeaf['schedule']) ? $aLeaf['schedule'] : false,
		);
	}

	/**
	 * Renders the Schedules screen.
	 *
	 * Lists every schedule from wp_get_schedules() - core's, another plugin's and this plugin's
	 * own - so the screen is a complete picture rather than a partial one. Only rows this plugin
	 * created carry a Delete action; the rest are marked as not ours.
	 *
	 * @since 1.1.0
	 * @since 2.0.0 Also lists this plugin's stored entries that filter_schedules() does not register.
	 *
	 * @return void
	 */
	public function render_schedules_page()
	{
		$this->require_capability();

		$aStored    = CRONMON_Schedules::stored();
		$aCronArray = _get_cron_array();
		$aCronArray = is_array($aCronArray) ? $aCronArray : array();

		$aRows = array();

		foreach(wp_get_schedules() as $sKey => $aSchedule)
		{
			$aRows[$sKey] = array(
				'key'      => (string) $sKey,
				'interval' => number_format_i18n((int) ($aSchedule['interval'] ?? 0)),
				'display'  => CRONMON_Schedules::label($aSchedule, (string) $sKey),
				'users'    => CRONMON_Schedules::in_use((string) $sKey, $aCronArray),
				'ours'     => isset($aStored[$sKey]),
			);
		}

		// N-15: an entry filter_schedules() skips is registered nowhere, so the loop above never
		// lists it and nothing could delete it. Three cases: a non-array entry, a digits-only name
		// stored before parse_name() refused them, and an interval outside MIN_INTERVAL..MAX_INTERVAL
		// (e.g. 63072000 from 1.x). Listed as ours so its Delete action reaches it.
		foreach($aStored as $sKey => $mSchedule)
		{
			if(!isset($aRows[$sKey]))
			{
				$aRows[$sKey] = array(
					'key'      => (string) $sKey,
					'interval' => self::stored_interval_display($mSchedule),
					'display'  => CRONMON_Schedules::label($mSchedule, (string) $sKey),
					'users'    => CRONMON_Schedules::in_use((string) $sKey, $aCronArray),
					'ours'     => true,
				);
			}
		}

		ksort($aRows);

		$aNotice = $this->request_notice();

		$this->oFunctions->print_settings_navigation('schedules');

		include dirname(__FILE__).'/views/page-schedules.php';
	}

	/**
	 * Renders the Run History screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_runs_page()
	{
		$this->require_capability();

		require_once dirname(__FILE__).'/class--runs-table.php';

		$bTablesExist = $this->oStore->tables_exist();
		$oTable       = new CRONMON_Runs_Table($this->oStore);

		if($bTablesExist)
		{
			$oTable->prepare_items();
		}

		$aNotice = $this->request_notice();

		// The export carries the current filters, so it is built from the query string this
		// request already carries rather than from a fresh, unfiltered URL.
		$oTable->sExportUrl = wp_nonce_url(add_query_arg(array('cronmon_action' => 'export')), 'cronmon_export_runs');

		$this->oFunctions->print_settings_navigation('runs');

		include dirname(__FILE__).'/views/page-runs.php';
	}

	/**
	 * Renders the Cron Health screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_health_page()
	{
		$this->require_capability();

		// Every reading and the ranking, from the one assembly `wp cronmon health` also uses. The
		// loopback probe happens inside it, and it happens here because a user chose to open the
		// Cron Health screen - see CRONMON_Inspector::health_report().
		$aBundle      = $this->oInspector->health_report();
		$aReport      = $aBundle['report'];
		$aHealth      = $aBundle['health'];
		$aStarvation  = $aBundle['starvation'];
		$aSpawn       = $aBundle['spawn'];
		$aSettings    = $aBundle['settings'];
		$aRemoved     = $aBundle['removed'];
		$aCommands    = $aBundle['commands'];
		$iRuns        = $aBundle['runs'];
		$iLockTimeout = $aBundle['lock_timeout'];
		$bDisableCron = $aBundle['disable_cron'];
		$bAlternate   = $aBundle['alternate'];
		$bTablesExist = $aBundle['tables_exist'];
		$iNow         = time();

		$sRunner     = CRONMON_Recorder::runner();
		$sConfigPath = self::config_path();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- display only. The Health screen prints "writable - edit it yourself; this plugin never writes to it" next to the wp-config.php path. Not writing to that file is a deliberate scope decision, so there is no filesystem write here for WP_Filesystem to abstract.
		$bConfigWrite = '' !== $sConfigPath && is_writable($sConfigPath);
		$sSpawnCheck  = wp_nonce_url(add_query_arg(array('page' => 'cronmon_health', 'cronmon_action' => 'spawn_check'), admin_url('tools.php')), 'cronmon_spawn_check');

		// Who is using the cron budget, over the last 7 days. Sourced from get_all_hook_states()
		// rather than get_events(): blame answers "where did cron time go", and a hook that ran
		// all week and was unscheduled yesterday still spent that time - get_events() only covers
		// what is currently in the cron option and would silently drop exactly that history.
		$aBlameTotals  = $bTablesExist ? $this->oStore->hook_totals($iNow - (7 * DAY_IN_SECONDS)) : array();
		$aComponentMap = array();

		foreach($bTablesExist ? $this->oStore->get_all_hook_states() : array() as $sHookKey => $aState)
		{
			$aComponents = array();
			$mStored     = $aState['components'] ?? '';

			if(is_string($mStored) && '' !== $mStored)
			{
				$mDecoded    = json_decode($mStored, true);
				$aComponents = is_array($mDecoded) ? $mDecoded : array();
			}

			// A hook can carry callbacks from several plugins (components is a string[]), but a
			// single duration measurement cannot be honestly split between them - so, as with
			// CRONMON_Inspector::timeline()'s lanes, the whole of it is charged to the first.
			$sOwner = reset($aComponents);

			if(false !== $sOwner && '' !== $sOwner)
			{
				$aComponentMap[$sHookKey] = (string) $sOwner;
			}
		}

		$aBlame        = CRONMON_Inspector::blame_rollup($aBlameTotals, $aComponentMap);
		$iBlameVisible = 5;
		$aBlameCards   = array();

		// One decimal, not zero. Each owner's percentage is rounded on its own, so at zero decimals
		// a five-row card visibly summed to 99, 101 or 102 - and any owner under half a percent
		// printed "0% of cron time" next to a row that plainly exists. The raw counts travel
		// alongside the formatted ones because the view needs an integer to choose a plural with
		// and a localised string to print; number_format_i18n() cannot serve both.
		foreach(array_slice($aBlame, 0, $iBlameVisible) as $aOwner)
		{
			$aBlameCards[] = array(
				'owner'      => (string) $aOwner['owner'],
				'percent'    => number_format_i18n($aOwner['percent'], 1),
				'runs'       => number_format_i18n((int) $aOwner['runs']),
				'fatals'     => number_format_i18n((int) $aOwner['fatals']),
				'runs_raw'   => (int) $aOwner['runs'],
				'fatals_raw' => (int) $aOwner['fatals'],
			);
		}

		// The remainder folded into one row, so the card stays a card rather than a table long
		// enough to need its own scrollbar.
		//
		// $iRestRuns and not $iRuns: $iRuns is the site's total stored run count, read from
		// count_runs() above, already handed to health_findings() and printed by the view as
		// "%s run rows stored". Reusing it as this fold's accumulator silently rewrote that
		// readout to the run count of the sixth-and-below owners on every site with more than
		// $iBlameVisible of them.
		if(count($aBlame) > $iBlameVisible)
		{
			$aRest        = array_slice($aBlame, $iBlameVisible);
			$fRestPercent = 0.0;
			$iRestRuns    = 0;
			$iRestFatals  = 0;

			foreach($aRest as $aOwner)
			{
				$fRestPercent += (float) $aOwner['percent'];
				$iRestRuns    += (int) $aOwner['runs'];
				$iRestFatals  += (int) $aOwner['fatals'];
			}

			$aBlameCards[] = array(
				'owner'      => __('Everything else', 'mcron-monitor'),
				'percent'    => number_format_i18n($fRestPercent, 1),
				'runs'       => number_format_i18n($iRestRuns),
				'fatals'     => number_format_i18n($iRestFatals),
				'runs_raw'   => $iRestRuns,
				'fatals_raw' => $iRestFatals,
			);
		}

		// Refreshes the sidebar badge's cache for an hour. This is the only place that ever writes
		// FINDINGS_TRANSIENT with a real count - see menu_title_with_badge() for why the badge
		// itself must never compute this: $aReport above already exists, so counting it costs
		// nothing further and reaches no database or network call that render_health_page() had
		// not already made for the screen itself.
		set_transient(self::FINDINGS_TRANSIENT, CRONMON_Inspector::count_critical_findings($aReport['findings']), HOUR_IN_SECONDS);

		$this->oFunctions->print_settings_navigation('health');

		include dirname(__FILE__).'/views/page-health.php';
	}

	/**
	 * Renders the Settings screen. The markup and the saving belong to CRONMON_Settings.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_settings_page()
	{
		$this->require_capability();

		$this->oSettings->render_page($this->settings_observations());
	}

	/**
	 * What the last week actually did, for the Settings screen's estimate panel.
	 *
	 * A retention box asking for a number of hours is a question nobody can answer without knowing
	 * how many rows an hour costs on THIS site. These three readings are that answer, and they are
	 * measured rather than assumed.
	 *
	 * @since 1.5.1
	 *
	 * @return array runs int, failures array (hook, started_at), days int, tables_exist bool.
	 */
	protected function settings_observations()
	{
		if(!$this->oStore->tables_exist())
		{
			return array('runs' => 0, 'failures' => array(), 'days' => 7, 'tables_exist' => false);
		}

		$fSince = (float) (time() - (7 * DAY_IN_SECONDS));

		return array(
			'runs'         => $this->oStore->count_since($fSince),
			'failures'     => $this->oStore->get_failures_since($fSince),
			'days'         => 7,
			'tables_exist' => true,
		);
	}

	/**
	 * Where wp-config.php actually is, found the way core finds it.
	 *
	 * ABSPATH first, then one directory up - that second location is a supported layout and a
	 * common one, because a config file outside the web root cannot be served as text.
	 *
	 * @since 1.0.0
	 *
	 * @return string Absolute path, or '' when neither location holds one.
	 */
	public static function config_path()
	{
		if(file_exists(ABSPATH.'wp-config.php'))
		{
			return ABSPATH.'wp-config.php';
		}

		if(file_exists(dirname(ABSPATH).'/wp-config.php'))
		{
			return dirname(ABSPATH).'/wp-config.php';
		}

		return '';
	}

	/**
	 * The notice this request should show: the success code off the redirect, the failure text off
	 * this user's own transient.
	 *
	 * The two halves arrive by different routes on purpose. A success code is one of a closed set
	 * that notice_text() turns into a literal of ours, so the query string can carry it and a
	 * forged one can only say something this plugin was willing to say anyway. A failure is a
	 * WP_Error's own words, which is free text - taken off the query string it would let anyone
	 * with a link put 300 characters of their prose inside a real wp-admin error notice, so it
	 * comes from take_request_error() instead, where only our own redirect could have put it.
	 *
	 * @since 1.5.1
	 *
	 * @return array text string, error string. Both already sanitised; the view escapes them at
	 *               the point of output.
	 */
	protected function request_notice()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: these come from our own redirect, are printed escaped, and change nothing.
		$sCode  = isset($_GET['cronmon_msg']) ? sanitize_key(wp_unslash($_GET['cronmon_msg'])) : '';
		$iCount   = isset($_GET['cronmon_count']) ? absint($_GET['cronmon_count']) : 0;
		$iSkipped = isset($_GET['cronmon_skipped']) ? absint($_GET['cronmon_skipped']) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$sError = sanitize_text_field($this->take_request_error());

		// Still capped, even now that only we can write it: a WP_Error message forwarded from
		// another plugin can run to kilobytes, and a wall of text is a bad notice whoever wrote it.
		// mbstring is not guaranteed to be present, so this falls back to substr() when it is not.
		$sError = function_exists('mb_substr') ? mb_substr($sError, 0, 300) : substr($sError, 0, 300);

		return array(
			'text'  => self::notice_text($sCode, $iCount, $iSkipped),
			'error' => $sError,
		);
	}

	/**
	 * One scheduled event's leaf out of the cron option.
	 *
	 * @since 1.5.1
	 *
	 * @param int    $iTimestamp Unix timestamp the event is scheduled at.
	 * @param string $sHook      Hook name.
	 * @param string $sArgsHash  md5(serialize($args)), core's own key.
	 * @return array|null The leaf (args, schedule, interval), or null when it is gone.
	 */
	protected function find_event($iTimestamp, $sHook, $sArgsHash)
	{
		$aCron = _get_cron_array();

		if(!isset($aCron[$iTimestamp][$sHook][$sArgsHash]) || !is_array($aCron[$iTimestamp][$sHook][$sArgsHash]))
		{
			return null;
		}

		return $aCron[$iTimestamp][$sHook][$sArgsHash];
	}

	/**
	 * Stops the request unless the current user may manage this plugin.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	protected function require_capability()
	{
		if(!current_user_can('manage_options'))
		{
			wp_die(esc_html__('You do not have permission to do that.', 'mcron-monitor'), 403);
		}
	}

	/**
	 * Sends the browser back to one of our screens with a message code attached.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sPage  Page slug to return to.
	 * @param string $sCode  notice_text() code, or '' for none.
	 * @param int    $iCount Affected rows, where the message needs one.
	 * @param string $sError   Already-translated failure text to show as an error.
	 * @param int    $iSkipped Items a bulk action skipped, where the message reports them.
	 * @return void Redirects and exits.
	 */
	protected function redirect_back($sPage, $sCode, $iCount = 0, $sError = '', $iSkipped = 0)
	{
		$aArgs = array('page' => $sPage);

		if('' !== $sCode)
		{
			$aArgs['cronmon_msg'] = $sCode;
		}

		if($iCount > 0)
		{
			$aArgs['cronmon_count'] = (int) $iCount;
		}

		if($iSkipped > 0)
		{
			$aArgs['cronmon_skipped'] = (int) $iSkipped;
		}

		if('' !== $sError)
		{
			// Carried in a per-user transient, never in the URL: the success codes above are a
			// closed set this file maps through notice_text(), but a failure carries a WP_Error's
			// own free text, and free text on the query string is free text anyone can supply.
			$this->remember_request_error($sError);
		}

		wp_safe_redirect(add_query_arg($aArgs, admin_url('tools.php')));

		exit;
	}

	/**
	 * Remembers a rejected submission's validated values so the form can be redisplayed filled in.
	 *
	 * Keyed per user rather than per request: the redirect this feeds is a plain GET with no
	 * request id to key on, and a transient is exactly the "carry this to the very next page load"
	 * primitive WordPress already has. Form values only, never the query string - the arguments
	 * field can hold a long JSON string, and a URL is both a length limit and a reflection risk
	 * this does not need to take on.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $aForm     The submission's values, sanitised and validated by handle_save_event(); a field that failed is ''.
	 * @param string $sOriginal The event key being edited, or '' when adding.
	 * @param string $sError    Already-translated message naming what was wrong.
	 * @return void
	 */
	protected function remember_event_form_state($aForm, $sOriginal, $sError)
	{
		set_transient(
			'cronmon_event_form_'.get_current_user_id(),
			array(
				'values' => array(
					'cronmon_hook'       => isset($aForm['cronmon_hook']) ? (string) $aForm['cronmon_hook'] : '',
					'cronmon_args'       => isset($aForm['cronmon_args']) ? (string) $aForm['cronmon_args'] : '',
					'cronmon_when'       => isset($aForm['cronmon_when']) ? (string) $aForm['cronmon_when'] : '',
					'cronmon_recurrence' => isset($aForm['cronmon_recurrence']) ? (string) $aForm['cronmon_recurrence'] : '',
				),
				'original' => (string) $sOriginal,
				'error'    => (string) $sError,
			),
			self::EVENT_FORM_STATE_TTL
		);
	}

	/**
	 * Reads and clears this user's remembered form state, if any.
	 *
	 * Deleted on read, not left to expire: without that, a later and entirely unrelated visit to
	 * the form would show the same stale error until the two minutes ran out on their own.
	 *
	 * @since 1.1.0
	 *
	 * @return array|null 'values' (the four field names => raw string), 'original', 'error' - or
	 *                     null when there is nothing to restore.
	 */
	protected function take_event_form_state()
	{
		$sTransientKey = 'cronmon_event_form_'.get_current_user_id();
		$mState        = get_transient($sTransientKey);

		if(!is_array($mState) || !isset($mState['values'], $mState['original'], $mState['error']))
		{
			return null;
		}

		delete_transient($sTransientKey);

		return $mState;
	}

	/**
	 * Remembers the failure message a redirect is about to land on, for this user only.
	 *
	 * Its own transient, deliberately not the event-form one: that key repopulates the add/edit
	 * form and take_event_form_state() consumes it, so putting a bulk-delete failure in there would
	 * refill an unrelated form. Server-side rather than on the query string because a message in
	 * the URL is a message anybody can write - an admin notice is trusted first-party furniture,
	 * and a link that puts a stranger's words inside one is a phishing page wearing our chrome.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sError Already-translated message naming what failed.
	 * @return void
	 */
	protected function remember_request_error($sError)
	{
		set_transient('cronmon_request_error_'.get_current_user_id(), (string) $sError, self::REQUEST_ERROR_TTL);
	}

	/**
	 * Reads and clears this user's pending failure message, if any.
	 *
	 * Deleted on read for the same reason take_event_form_state() deletes: a notice that outlived
	 * the redirect it belonged to would reappear on the next screen the user opened, with no action
	 * of theirs to explain it.
	 *
	 * @since 1.5.1
	 *
	 * @return string The message, or '' when there is none.
	 */
	protected function take_request_error()
	{
		$sTransientKey = 'cronmon_request_error_'.get_current_user_id();
		$mError        = get_transient($sTransientKey);

		if(!is_string($mError) || '' === $mError)
		{
			return '';
		}

		delete_transient($sTransientKey);

		return $mError;
	}

	/**
	 * Sends the browser back to the add/edit form after a rejected submission.
	 *
	 * Back to the SAME form - the add form on a failed add, the same event's edit form on a failed
	 * edit - rather than to Events, and with the submitted values still in the fields via
	 * remember_event_form_state(). Losing everything the user typed over one bad field is the kind
	 * of friction a diagnostic tool has no excuse for.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $aForm     The submission's values, sanitised and validated by handle_save_event(); a field that failed is ''.
	 * @param string $sOriginal The event key being edited, or '' when adding.
	 * @param string $sError    Already-translated message naming what was wrong.
	 * @return void Redirects and exits.
	 */
	protected function redirect_to_form($aForm, $sOriginal, $sError)
	{
		$this->remember_event_form_state($aForm, $sOriginal, $sError);

		$aArgs = array('page' => 'cronmon_event');

		if('' !== $sOriginal)
		{
			// The event's own identity, not user input - the same value event_form_url() already
			// puts here, so this redirect lands on the same edit form the submission came from.
			$aArgs['event'] = rawurlencode($sOriginal);
		}

		wp_safe_redirect(add_query_arg($aArgs, admin_url('tools.php')));

		exit;
	}

	/**
	 * Removes every duplicate group's later occurrences, or reports what it would remove.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON and exits.
	 */
	public function ajax_remove_duplicates()
	{
		check_ajax_referer('cronmon_remove_duplicates', 'nonce');

		if(!current_user_can('manage_options'))
		{
			wp_send_json_error(array('message' => __('Insufficient permissions.', 'mcron-monitor')), 403);
		}

		// An ABSENT dry_run means dry run, and only an explicit value other than '1' deletes.
		// Fail-safe defaults: a replayed request, a truncated body, a proxy that drops a field or
		// a change in admin.js that stops sending the parameter must not silently unschedule
		// every duplicate event on the site without the list having been shown first. The
		// client-side flow is not a constraint the server can rely on.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by check_ajax_referer() above.
		$bDryRun = !isset($_POST['dry_run']) || '1' === sanitize_text_field(wp_unslash($_POST['dry_run']));

		$aEvents = CRONMON_Inspector::group_events(_get_cron_array());
		$aGroups = CRONMON_Inspector::find_duplicates($aEvents);
		$aPlan   = $this->oInspector->remove_duplicates($aGroups, true);

		// The confirm click carries a token of the batch the dry run showed. Removal only runs
		// when the batch recomputed now is that same list, so a cron option that changed in
		// between can never delete events the administrator did not see.
		$sPlanToken = hash('sha256', serialize($aPlan['planned']));

		if(!$bDryRun)
		{
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by check_ajax_referer() above.
			$sPostedToken = isset($_POST['plan_token']) ? sanitize_text_field(wp_unslash($_POST['plan_token'])) : '';

			if(!hash_equals($sPlanToken, $sPostedToken))
			{
				wp_send_json_error(array('message' => __('The cron schedule changed. Scan again before removing duplicates.', 'mcron-monitor')), 409);
			}
		}

		$aResult               = $bDryRun ? $aPlan : $this->oInspector->remove_duplicates($aGroups, false);
		$aResult['plan_token'] = $sPlanToken;

		$sFormat = get_option('date_format').' '.get_option('time_format');

		// The plan carries site-time strings as well as the raw timestamps: a screen that asks
		// someone to approve deletions has to show them times they recognise.
		foreach($aResult['planned'] as $iIndex => $aPlanned)
		{
			$aResult['planned'][$iIndex]['when'] = wp_date($sFormat, (int) $aPlanned['timestamp']);
		}

		// The survivors travel with the plan. A list of deletions with nothing kept beside it
		// reads like "everything goes", which is the one thing this screen must never imply.
		$aResult['kept'] = array();

		foreach($aGroups as $aGroup)
		{
			$aResult['kept'][] = array(
				'hook'      => (string) $aGroup['keep']['hook'],
				'timestamp' => (int) $aGroup['keep']['timestamp'],
				'when'      => wp_date($sFormat, (int) $aGroup['keep']['timestamp']),
			);
		}

		if(!$bDryRun && !empty($aResult['removed']))
		{
			$this->clear_findings_badge();
		}

		wp_send_json_success($aResult);
	}
}
