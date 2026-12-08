<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * The plugin's settings: their defaults, their sanitiser, their form and their save handler.
 *
 * Owns exactly one option, cronmon_settings, and nothing else. It does not register a menu -
 * CRONMON_Admin owns every menu entry, including this screen's, so that "where do the pages
 * come from" has one answer. This class is handed a render callback to fill.
 *
 * Two save paths reach one sanitiser. register_setting() is here because Plugin Check flags a
 * missing sanitize_callback and because a site owner may reach options.php directly; the AJAX
 * handler is here because that is how every settings screen in this author's plugins saves. Both
 * go through validate(), so there is one place where a value is decided to be acceptable, not two.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Settings
{
	/** @var CRONMON_Functions Shared helper; supplies the nonces and the capability check. */
	protected $oFunctions;

	/** @var array|null What ajax_save() validated, while its update_option() call runs; see sanitize(). */
	protected $aValidated = null;

	/** @var object|null sanitize_webhook_url()'s over-length refusal; see url_too_long(). */
	private static $oUrlTooLong = null;

	/** Settings shared by the Settings screen. */
	const OPTION = 'cronmon_settings';

	/** Run History's independent switch; separated to avoid overwriting concurrent settings saves. */
	const RECORDING_OPTION = 'cronmon_recording_enabled';

	/**
	 * Stores the shared helper this class renders the Settings screen with.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 The four identity-string parameters, which nothing read, removed.
	 *
	 * @param CRONMON_Functions $oFunctions Shared helper instance.
	 * @return void
	 */
	public function __construct($oFunctions)
	{
		$this->oFunctions = $oFunctions;
		$this->run();
	}

	/**
	 * Registers the setting, its assets and its save handler.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run()
	{
		add_action('admin_init', array($this, 'register'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
		add_action('wp_ajax_cronmon_save_settings', array($this, 'ajax_save'));
		add_action('wp_ajax_cronmon_send_test_alert', array($this, 'ajax_send_test_alert'));
		add_action('update_option_'.self::OPTION, array($this, 'clear_webhook_rest'), 10, 2);
	}

	/**
	 * Lets a changed webhook URL be tried on the next shutdown instead of waiting out a rest the
	 * old URL earned. Hooked to update_option_cronmon_settings, so both save paths reach it.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mOld The stored value before the save.
	 * @param mixed $mNew The value just stored.
	 * @return void
	 */
	public function clear_webhook_rest($mOld, $mNew)
	{
		$sOld = is_array($mOld) && is_string($mOld['webhook_url'] ?? null) ? $mOld['webhook_url'] : '';
		$sNew = is_array($mNew) && is_string($mNew['webhook_url'] ?? null) ? $mNew['webhook_url'] : '';

		if($sOld !== $sNew)
		{
			delete_option(CRONMON_Alerts::WEBHOOK_RETRY_OPTION);
		}
	}

	/**
	 * Registers cronmon_settings with its sanitiser.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register()
	{
		register_setting(
			'cronmon_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array($this, 'sanitize'),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * The shipped defaults, and the complete list of keys this plugin understands.
	 *
	 * Retention is seven days of successes rather than the 24 hours an earlier draft used. The
	 * per-hook counters and the open-time drift check no longer depend on retained rows, so
	 * retention is purely about what the Runs screen can show - and a week of history is what
	 * makes that screen worth opening. The row cap is what bounds the pathological case.
	 *
	 * @since 1.0.0
	 *
	 * @return array All eleven keys with their shipped values. The one place a default is written
	 *               down; every other class reads them through all() or get().
	 */
	public static function defaults()
	{
		return array(
			// On by default: a monitor that records nothing is not what anybody installs. This is
			// the master switch the Run History screen owns - see CRONMON_Boot::recording().
			'recording_enabled' => true,
			'success_hours'     => 168,
			'failure_days'      => 14,
			'max_rows'          => 50000,
			'alerts_enabled'    => false,
			// Both channels ship on, and alerts_enabled above is what keeps a fresh install
			// silent. On by default is also what an upgrade needs: a site that saved a webhook
			// URL before 1.5.0 has neither key stored, and a default of false would switch off
			// a channel that has been working for months without anybody touching the screen.
			'webhook_enabled'   => true,
			'webhook_url'       => '',
			'email_enabled'     => true,
			'alert_email'       => '',
			'throttle_hours'    => 6,
			'as_mode'           => 'failures',
		);
	}

	/**
	 * The stored settings, with defaults filled in for anything missing.
	 *
	 * @since 1.0.0
	 *
	 * @return array Every key, always. A corrupt or non-array option degrades to the defaults
	 *               rather than to a partial array the callers would have to guard.
	 */
	public static function all()
	{
		$aStored = get_option(self::OPTION, array());

		if(!is_array($aStored))
		{
			$aStored = array();
		}

		$aAll = array_merge(self::defaults(), $aStored);
		// Migrate the old value once. Core add_option() uses ON DUPLICATE KEY UPDATE and
		// could overwrite a simultaneous toggle; INSERT IGNORE leaves the winning row intact.
		// 'yes', not 6.6's 'on': the floor is 6.5, which autoloads only 'yes', and 6.6+ accepts both.
		$mRecording = get_option(self::RECORDING_OPTION, null);
		if(null === $mRecording)
		{
			global $wpdb;
			$sValue = !empty($aAll['recording_enabled']) ? '1' : '0';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- add_option() overwrites a concurrent row on duplicate key; INSERT IGNORE is required for this migration.
			$wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, self::RECORDING_OPTION, $sValue, 'yes'));
			wp_cache_delete('notoptions', 'options');
			wp_cache_delete('alloptions', 'options');
			wp_cache_delete(self::RECORDING_OPTION, 'options');
			$mRecording = get_option(self::RECORDING_OPTION, null);
		}
		if(null !== $mRecording)
		{
			$aAll['recording_enabled'] = '1' === (string) $mRecording;
		}

		return $aAll;
	}

	/**
	 * One setting, with its default applied.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sKey Setting key.
	 * @return mixed The stored value, or the default, or null for a key that does not exist.
	 */
	public static function get($sKey)
	{
		$aAll = self::all();

		return isset($aAll[$sKey]) ? $aAll[$sKey] : null;
	}

	/**
	 * register_setting()'s sanitize_callback: the options.php path.
	 *
	 * Untrusted: $mRaw is whatever options.php or update_option() was handed. validate() decides
	 * every key; a field it rejects keeps its stored value here, and the reason is reported with
	 * add_settings_error(), because this callback cannot refuse the whole save.
	 *
	 * ajax_save() validates before it stores, and core's update_option() then runs this callback
	 * on the same array. The exact array ajax_save() just validated is returned as is, so a save
	 * costs one host lookup, not two, and a second lookup that fails cannot keep the old URL
	 * while the response says "Settings saved." Anything else, even one key different, is
	 * validated in full.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Returns the array ajax_save() validated without validating it again.
	 *
	 * @param mixed $mRaw Whatever was submitted.
	 * @return array A complete, safe settings array.
	 */
	public function sanitize($mRaw)
	{
		if(null !== $this->aValidated && $mRaw === $this->aValidated)
		{
			return $mRaw;
		}

		$aChecked = $this->validate($mRaw);

		foreach($aChecked['aErrors'] as $sKey => $sMessage)
		{
			add_settings_error(self::OPTION, 'cronmon_'.$sKey, $sMessage);
		}

		return $aChecked['aValues'];
	}

	/**
	 * The webhook URL sanitizer, called on read on both save paths.
	 *
	 * Untrusted: $mUrl, any type, straight from the request or options.php. Stopped by: anything
	 * but a string is refused, and a URL esc_url_raw() would change is refused, not repaired:
	 * "hooks.slack.com/x" would otherwise become plain-http "http://hooks...", and "?q=a<b" would
	 * lose its "<". Surrounding whitespace is trimmed first; '' stays '' and clears the channel.
	 * The URL already saved is returned as is when it is re-posted byte for byte (I-26): the form
	 * re-posts it on every save, and a saved value esc_url_raw() would now change (a 1.x value with
	 * a space, or any URL once another plugin filters clean_url) must not refuse every other field.
	 * Accepting it stores nothing new; dispatch() and the test button still validate it before
	 * each send. A new URL over 2,048 characters is refused with url_too_long(), not null, so
	 * validate() can name the length (I-30). That object is returned as is: ajax_save() reads the
	 * value through this sanitizer and validate() reads it again, and the second read must keep
	 * the reason. Only this class can hold the object, so no submitted or update_option() value
	 * can pose as it; every other non-string, bool false included, is null.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mUrl The unslashed submitted value.
	 * @return string|object|null The trimmed URL when it equals the saved one or esc_url_raw()
	 *                            leaves it unchanged, or '', url_too_long() when a new URL is
	 *                            over 2,048 characters, else null.
	 */
	protected static function sanitize_webhook_url($mUrl)
	{
		if(self::url_too_long() === $mUrl)
		{
			return $mUrl;
		}

		if(!is_string($mUrl))
		{
			return null;
		}

		$sUrl    = trim($mUrl);
		$aStored = get_option(self::OPTION, array());

		if('' !== $sUrl && is_array($aStored) && isset($aStored['webhook_url']) && $sUrl === $aStored['webhook_url'])
		{
			return $sUrl;
		}

		// I-27: the value lands in an autoloaded option read on every request, and no webhook
		// endpoint needs more than the 2,048 characters browsers have long capped a URL at.
		if(mb_strlen($sUrl) > 2048)
		{
			return self::url_too_long();
		}

		return esc_url_raw($sUrl) === $sUrl ? $sUrl : null;
	}

	/**
	 * The one object sanitize_webhook_url() returns for a new URL over 2,048 characters (I-30).
	 *
	 * Untrusted: nothing; it takes no input. Stopped by: it is private, so request and
	 * update_option() values cannot be this instance, and === compares identity.
	 *
	 * @since 2.0.0
	 *
	 * @return object
	 */
	private static function url_too_long()
	{
		if(null === self::$oUrlTooLong)
		{
			self::$oUrlTooLong = new stdClass();
		}

		return self::$oUrlTooLong;
	}

	/**
	 * The alert email sanitizer, called on read on both save paths.
	 *
	 * Untrusted: $mEmail, any type, straight from the request or options.php. Stopped by: anything
	 * but a string is refused, and an address sanitize_email() would change or is_email() rejects
	 * is refused, not repaired: an alert to a guessed mailbox is worse than no alert. ajax_save()
	 * reads the address through this, not map_deep()'s sanitize_text_field(), which strips %xx
	 * octets and tags and would turn "first%41last@" into another valid mailbox (S-39). A new
	 * address over 254 characters, RFC 5321's limit, is refused (I-27): the option is autoloaded.
	 * Surrounding whitespace is trimmed first; '' stays '' and clears the channel. The address
	 * already saved is returned as is when it is re-posted byte for byte (I-26), as the saved URL
	 * is: a value saved before the rule tightened, or one another plugin's sanitize_email filter
	 * now changes, must not refuse every other field.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mEmail The unslashed submitted value.
	 * @return string|null The trimmed address when it equals the saved one or passes, or '', else
	 *                     null.
	 */
	protected static function sanitize_alert_email($mEmail)
	{
		if(!is_string($mEmail))
		{
			return null;
		}

		$sEmail  = trim($mEmail);
		$aStored = get_option(self::OPTION, array());

		if('' === $sEmail || (is_array($aStored) && isset($aStored['alert_email']) && $sEmail === $aStored['alert_email']))
		{
			return $sEmail;
		}

		if(mb_strlen($sEmail) > 254 || sanitize_email($sEmail) !== $sEmail || !is_email($sEmail))
		{
			return null;
		}

		return $sEmail;
	}

	/**
	 * Decides every submitted value. The only place that decision is made.
	 *
	 * The three retention numbers, the alert throttle, the webhook URL, the email address and the
	 * Action Scheduler mode are rejected, not corrected: an empty retention box read as 1 hour would let the next prune
	 * delete history, an empty throttle box read as 0 would shorten the alert window, and a
	 * mistyped URL stored as '' would silently switch a working channel off. A rejected
	 * field keeps its stored value and gets an error naming it. An intentionally empty URL or
	 * address is not an error: it clears the channel.
	 *
	 * Only a submitted key changes its setting: every absent key keeps the stored value (N-27), so
	 * a partial POST cannot clear the webhook URL or reset a number to its default. recording_enabled
	 * is never taken from $mRaw, because the screen that owns it is Run History, not this one.
	 * as_mode is absent whenever the form does not render it (recording off, AS inactive).
	 *
	 * Untrusted: every value in $mRaw, of any type. Stopped by: ctype_digit() plus a range for the
	 * numbers, sanitize_webhook_url() for the URL plus wp_http_validate_url() for a changed one,
	 * sanitize_alert_email() for the address, and a strict safelist for as_mode. Both sanitizers
	 * refuse a new value over its cap, 2,048 characters for the URL and 254 for the address
	 * (I-27), and keep the saved value when it is re-posted byte for byte without testing it
	 * again (I-26): it was tested when it was saved, and dispatch() and the test button still
	 * validate the URL before each send.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mRaw Whatever was submitted.
	 * @return array aValues: a complete, safe settings array. aErrors: field key => message.
	 */
	protected function validate($mRaw)
	{
		$aRaw    = is_array($mRaw) ? $mRaw : array();
		$aOut    = self::defaults();
		$aErrors = array();

		// Run History owns the recording switch. Preserve the legacy setting for compatibility;
		// all() overlays the independent option, so this save cannot undo a concurrent toggle.
		$aStored = self::all();
		$aOut['recording_enabled'] = !empty($aStored['recording_enabled']);

		// One whole sentence per field, named after its row heading on the screen: the label inside
		// the row is split around the number box, so a fragment of it cannot be reused here.
		$aNumbers = array(
			/* translators: 1: lowest allowed number of hours, 2: highest allowed number of hours. */
			'success_hours'  => array(1, 8760, __('Successful runs must be kept for a whole number of hours from %1$s to %2$s.', 'mcron-monitor')),
			/* translators: 1: lowest allowed number of days, 2: highest allowed number of days. */
			'failure_days'   => array(1, 365, __('Failed runs must be kept for a whole number of days from %1$s to %2$s.', 'mcron-monitor')),
			/* translators: 1: lowest allowed number of runs, 2: highest allowed number of runs. */
			'max_rows'       => array(1000, 5000000, __('Maximum stored runs must be a whole number from %1$s to %2$s.', 'mcron-monitor')),
			/* translators: 1: lowest allowed number of hours, 2: highest allowed number of hours. */
			'throttle_hours' => array(1, 168, __('The alert throttle must be a whole number of hours from %1$s to %2$s.', 'mcron-monitor')),
		);

		foreach($aNumbers as $sKey => $aRange)
		{
			// Absent keeps the stored value (N-27): the form always posts all four, so a save
			// without one is not a request to reset it to the shipped default.
			if(!isset($aRaw[$sKey]))
			{
				$aOut[$sKey] = $aStored[$sKey];
				continue;
			}

			$sValue = is_int($aRaw[$sKey]) ? (string) $aRaw[$sKey] : (is_string($aRaw[$sKey]) ? trim($aRaw[$sKey]) : '');

			if(!ctype_digit($sValue) || (int) $sValue < $aRange[0] || (int) $sValue > $aRange[1])
			{
				$aErrors[$sKey] = sprintf($aRange[2], number_format_i18n($aRange[0]), number_format_i18n($aRange[1]));
				$aOut[$sKey]    = $aStored[$sKey];
				continue;
			}

			$aOut[$sKey] = (int) $sValue;
		}

		// The master switch and the two per-channel switches. The form posts all three on every
		// save - the JS sends '' for an unticked box rather than omitting it - so a present key
		// decides with !empty(), and an absent one keeps the stored switch (N-27).
		foreach(array('alerts_enabled', 'webhook_enabled', 'email_enabled') as $sKey)
		{
			$aOut[$sKey] = !empty(array_key_exists($sKey, $aRaw) ? $aRaw[$sKey] : $aStored[$sKey]);
		}

		// sanitize_webhook_url() refuses (null) a URL esc_url_raw() would change, and (url_too_long()) a new
		// one over 2,048 characters, on both paths, unless it is the saved URL re-posted unchanged
		// (I-26).
		// array_key_exists(), not ??: a null from ajax_save()'s read must stay a refusal, not
		// become '' and clear the channel. An absent key keeps the stored URL (N-27); only a
		// submitted '' clears it.
		$bUrlSent = array_key_exists('webhook_url', $aRaw);
		$mUrl     = self::sanitize_webhook_url($bUrlSent ? $aRaw['webhook_url'] : '');

		// wp_http_validate_url() rejects anything wp_remote_post() would refuse anyway - a
		// non-http scheme, a malformed host, a port outside the allowed set - so a URL that
		// survives this is one the HTTP API will actually accept. Only a changed URL is checked:
		// the form re-posts the saved one on every save, even from a hidden or disabled field, and
		// a saved URL that has since stopped validating (its host no longer resolves, a port
		// filter was removed) must not refuse every other field. dispatch() and the test button
		// still validate it before each send.
		if(!$bUrlSent)
		{
			$aOut['webhook_url'] = $aStored['webhook_url'];
		}
		elseif(self::url_too_long() === $mUrl)
		{
			/* translators: %s: the highest allowed number of characters. */
			$aErrors['webhook_url'] = sprintf(__('Webhook URL was not accepted: it is longer than %s characters. The saved URL was kept.', 'mcron-monitor'), number_format_i18n(2048));
			$aOut['webhook_url']    = $aStored['webhook_url'];
		}
		elseif(null === $mUrl || ('' !== $mUrl && $mUrl !== $aStored['webhook_url'] && false === wp_http_validate_url($mUrl)))
		{
			$aErrors['webhook_url'] = __('Webhook URL was not accepted: enter the full address, starting with https:// or http://. WordPress only sends to a public host on port 80, 443 or 8080 (the http_allowed_safe_ports filter allows other ports). The saved URL was kept.', 'mcron-monitor');
			$aOut['webhook_url']    = $aStored['webhook_url'];
		}
		else
		{
			$aOut['webhook_url'] = $mUrl;
		}

		// Valid or empty. sanitize_alert_email() refuses (null) an address it would have to repair,
		// one is_email() rejects and a new one over 254 characters, on both paths, unless it is the
		// saved address re-posted unchanged (I-26). Absent keeps the stored address (N-27); only a
		// submitted '' clears it. On the ajax path the value is already this sanitizer's output,
		// and a second pass returns it unchanged.
		$bEmailSent = array_key_exists('alert_email', $aRaw);
		$mEmail     = self::sanitize_alert_email($bEmailSent ? $aRaw['alert_email'] : '');

		if(!$bEmailSent)
		{
			$aOut['alert_email'] = $aStored['alert_email'];
		}
		elseif(null === $mEmail)
		{
			$aErrors['alert_email'] = __('Email address is not a valid address. The saved address was kept.', 'mcron-monitor');
			$aOut['alert_email']    = $aStored['alert_email'];
		}
		else
		{
			$aOut['alert_email'] = $mEmail;
		}

		// A safelist with strict comparison, never a blocklist. A submitted mode outside it is
		// refused and the stored mode kept, like every field above. Absent keeps the stored mode:
		// the select is not rendered while recording is off or AS is inactive. A stored mode that
		// is itself outside the safelist falls back to the shipped default.
		$aModes = array('off', 'failures', 'all');
		$mMode  = isset($aRaw['as_mode']) ? $aRaw['as_mode'] : $aStored['as_mode'];
		$sMode  = is_string($mMode) ? sanitize_key($mMode) : '';

		if(in_array($sMode, $aModes, true))
		{
			$aOut['as_mode'] = $sMode;
		}
		else
		{
			if(isset($aRaw['as_mode']))
			{
				$aErrors['as_mode'] = __('Action Scheduler recording mode is not one of the offered choices. The saved mode was kept.', 'mcron-monitor');
			}
			$aOut['as_mode'] = in_array($aStored['as_mode'], $aModes, true) ? $aStored['as_mode'] : $aOut['as_mode'];
		}

		return array('aValues' => $aOut, 'aErrors' => $aErrors);
	}

	/**
	 * Loads this screen's stylesheet and script, and only on this screen.
	 *
	 * Guards on the $sHookSuffix admin_enqueue_scripts passes, not on $pagenow. The pages live
	 * under Tools, so $pagenow is 'tools.php' here - a $pagenow == 'admin.php' check, which is
	 * what a top-level menu needs, would never match and the screen would silently lose its
	 * assets.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHookSuffix The current admin page's hook suffix.
	 * @return void
	 */
	public function enqueue_assets($sHookSuffix)
	{
		if(!CRONMON_Admin::is_our_screen($sHookSuffix, 'cronmon_settings'))
		{
			return;
		}

		wp_enqueue_style('cronmon-settings', plugins_url('css/settings.css', __FILE__), array(), CRONMON_VERSION);

		wp_enqueue_script('cronmon-settings-admin', plugins_url('js/settings-admin.js', __FILE__), array('jquery'), CRONMON_VERSION, true);

		// The JS global carries the plugin prefix like every other global name here: a bare
		// "aParamsSettingsAdmin" is exactly the name another plugin built from the same template
		// would use, and the last one to load would win.
		wp_localize_script('cronmon-settings-admin', 'aParamsCronmonSettings', array(
			'aNonces'      => $this->oFunctions->get_ajax_nonces(array('save_settings', 'send_test_alert')),
			'sAjaxUrl'     => admin_url('admin-ajax.php'),
			'translations' => array(
				'sSaveFailed' => __('Failed to save settings.', 'mcron-monitor'),
				'sSaving'     => __('Saving...', 'mcron-monitor'),
				'sTesting'    => __('Sending...', 'mcron-monitor'),
				'sTestFailed' => __('The test alert request failed. Reload the page and try again.', 'mcron-monitor'),
			),
		));
	}

	/**
	 * Renders the settings screen. Called by CRONMON_Admin, which owns the menu entry.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aObserved What the last week actually did, used to turn the retention estimate
	 *                         into a projection of this site's own behaviour: runs int, failures
	 *                         array of hook/started_at, days int, tables_exist bool.
	 * @return void
	 */
	public function render_page($aObserved = array())
	{
		if(!$this->oFunctions->user_can_manage())
		{
			wp_die(esc_html__('You do not have permission to view this page.', 'mcron-monitor'));
		}

		$aSettings = self::all();
		$aEstimate = self::estimate($aSettings, $aObserved);
		$aSample   = self::sample_payload();

		$this->oFunctions->print_settings_navigation('settings');

		include dirname(__FILE__).'/setting-pages/page-content.php';
	}

	/**
	 * What the settings on screen would mean, measured against what this site actually does.
	 *
	 * "Keep successful runs for 168 hours" is not a decision anybody can make in the abstract: the
	 * same number is 4,000 rows on one site and 400,000 on another, and only the site knows which.
	 * Every figure here is derived from rows this plugin already recorded, so the panel is a
	 * projection of observed behaviour rather than an assumption about it.
	 *
	 * Pure: takes the readings, returns the arithmetic. Nothing here touches the database.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aSettings The settings as they are on screen.
	 * @param array $aObserved runs int, failures array of hook/started_at, days int, tables_exist.
	 * @return array known bool, per_day float, rows int, capped bool, percent int, bytes int,
	 *               failures int, alerts int, throttled int.
	 */
	public static function estimate($aSettings, $aObserved)
	{
		$iDays     = max(1, (int) ($aObserved['days'] ?? 7));
		$iRuns     = (int) ($aObserved['runs'] ?? 0);
		$aFailures = is_array($aObserved['failures'] ?? null) ? $aObserved['failures'] : array();
		$bKnown    = !empty($aObserved['tables_exist']) && $iRuns > 0;
		$fPerDay   = $iRuns / $iDays;

		// Successes age out in hours and failures in days, so the steady state is the two windows
		// added, not the longer of them. The failure rate is taken from the failures actually seen
		// rather than assumed, which on a healthy site correctly contributes almost nothing.
		$fFailPerDay = count($aFailures) / $iDays;
		$fOkPerDay   = max(0, $fPerDay - $fFailPerDay);
		$iMaxRows    = max(1, (int) ($aSettings['max_rows'] ?? 1));

		$iRowsSteady = (int) round(
			($fOkPerDay * (max(1, (int) ($aSettings['success_hours'] ?? 1)) / 24))
			+ ($fFailPerDay * max(1, (int) ($aSettings['failure_days'] ?? 1)))
		);

		$bCapped = $iRowsSteady > $iMaxRows;

		// ~520 bytes a row: the fixed columns plus a typical hook name, measured against a real
		// table rather than computed from the schema, which would ignore index overhead entirely.
		// A figure this rough is labelled "about" on screen for exactly that reason.
		$iBytes = min($iRowsSteady, $iMaxRows) * 520;

		return array(
			'known'     => $bKnown,
			'per_day'   => round($fPerDay, 1),
			'rows'      => $iRowsSteady,
			'capped'    => $bCapped,
			'percent'   => min(100, (int) round((min($iRowsSteady, $iMaxRows) / $iMaxRows) * 100)),
			'bytes'     => $iBytes,
			'failures'  => count($aFailures),
			'alerts'    => self::throttled_count($aFailures, (int) ($aSettings['throttle_hours'] ?? 0)),
			'days'      => $iDays,
		);
	}

	/**
	 * How many of these failures would have become messages at a given throttle.
	 *
	 * Replays CRONMON_Alerts' throttle over the failures that were actually recorded: one window
	 * per hook, opened by the first failure and closed to everything until it expires. The point
	 * is to answer "would this setting have flooded me" with the site's own history rather than
	 * with a worked example from the documentation.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aFailures      Rows carrying hook and started_at, oldest first.
	 * @param int   $iThrottleHours The setting on screen. Below 1 counts as 1, the floor every save
	 *                              path and CRONMON_Alerts::settings() apply (N-12).
	 * @return int Messages that would have left the site.
	 */
	public static function throttled_count($aFailures, $iThrottleHours)
	{
		// The same floor CRONMON_Alerts::settings() applies: zero would mean no throttle at all,
		// which is how one incident becomes a thousand identical messages, so one hour is the
		// least the alerter will ever use whatever this box says.
		$iWindow = max(1, (int) $iThrottleHours) * HOUR_IN_SECONDS;
		$aOpen   = array();
		$iSent   = 0;

		foreach((array) $aFailures as $aFailure)
		{
			// Keyed on the hook alone, exactly as enqueue_alert() keys its transient: an event
			// scheduled with a hundred argument sets that starts fataling is one incident.
			$sHook    = (string) ($aFailure['hook'] ?? '');
			$fStarted = (float) ($aFailure['started_at'] ?? 0);

			if(isset($aOpen[$sHook]) && $fStarted < $aOpen[$sHook])
			{
				continue;
			}

			$aOpen[$sHook] = $fStarted + $iWindow;
			$iSent++;
		}

		return $iSent;
	}

	/**
	 * One alert body, built by the code that builds the real ones.
	 *
	 * Shown on the Settings screen so that "POST a JSON payload to the webhook below" is a claim
	 * the reader can check before turning it on. Assembled through CRONMON_Alerts::summarise()
	 * rather than written out by hand here, so the sample cannot drift away from the real thing.
	 *
	 * Until 1.4.0 this returned '' when CRONMON_Alerts happened not to be loaded. From 1.4.0 the
	 * autoloader loads it on the summarise() call below, which is what has to happen: this method
	 * only ever runs on the Settings screen, and after 1.4.0 nothing else on that screen builds
	 * Alerts, so a class_exists() guard here would quietly render the panel empty.
	 *
	 * @since 1.0.0
	 *
	 * @return string Pretty-printed JSON.
	 */
	public static function sample_payload()
	{
		$aPayload = array(
			'event' => 'fatal',
			'hook'  => 'example_sync_inventory',
			// md5('a:0:{}') is md5(serialize(array())) - core's own key for an event with no
			// arguments. Written as the serialised literal because serialize() is on the
			// WordPress standard's discouraged list, and this is the one value where the
			// hashing is the point: the payload never carries the arguments themselves.
			'args_hash'  => md5('a:0:{}'),
			'site'       => home_url(),
			'started_at' => time(),
			// 3.5 rather than a more typical 3.4 on purpose: it is exactly representable in
			// binary, so it survives json_encode() as "3.5" on a server running
			// serialize_precision=17, where 3.4 comes out as forty digits. A real duration is
			// whatever the recorder measured and gets no such courtesy, but the shape of the
			// payload is the only thing this sample is here to teach.
			'duration'   => 3.5,
			// Only a fatal carries this, and only since 1.2.0 - it is the error text the callback
			// died with, which enqueue_alert() lifts out before the summary takes over 'message'.
			'error'      => 'Call to a member function get() on null',
		);

		$sSummary = CRONMON_Alerts::summarise($aPayload);

		$aPayload['url']       = admin_url('tools.php?page=cronmon_runs&s=example_sync_inventory');
		$aPayload['message']   = $sSummary;
		$aPayload['text']      = $sSummary;
		$aPayload['content']   = $sSummary;

		return (string) wp_json_encode($aPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
	}

	/**
	 * Saves the screen over admin-ajax.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function ajax_save()
	{
		check_ajax_referer('cronmon_save_settings', 'security');

		if(!$this->oFunctions->user_can_manage())
		{
			wp_send_json_error(array('sMessage' => __('Current user does not have admin privileges', 'mcron-monitor')), 403);
		}

		// Unslashed before sanitising, not after: WordPress adds slashes to everything in
		// $_POST, and sanitising first would preserve them into the stored value. Every value is
		// text-sanitised here; $this->validate() then checks each known key and drops the rest.
		// Untrusted: every posted value. The URL gets sanitize_webhook_url() instead, because
		// sanitize_text_field() would strip its percent-encoding. It returns the saved URL re-posted
		// byte for byte as is (I-26), url_too_long() for a new URL over 2,048 characters (I-27, I-30), the
		// URL when esc_url_raw() leaves it unchanged, and null otherwise, so validate() refuses a
		// URL that would need repairing (a missing scheme, a bare "<") instead of storing a
		// corrected one.
		// The address gets sanitize_alert_email() for the same reason (S-39): sanitize_text_field()
		// would strip "%41" from "first%41last@example.com" and save another valid mailbox. It
		// also keeps the saved address re-posted byte for byte (I-26) and refuses a new one over
		// 254 characters (I-27).
		// validate() runs the same sanitizers on the raw options.php value, so both paths agree.
		// Each is called through filter_var(FILTER_CALLBACK) so the read is one core sanitizer call
		// around wp_unslash(); FILTER_CALLBACK maps an array element by element, and validate()
		// then refuses the resulting array because it is not a string.
		// A missing or non-array aSettings is refused, not cast: (array) 'x' has none of the keys,
		// and a save with no keys is not a request to change anything (N-27).
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by check_ajax_referer() at the top of this method.
		if(!isset($_POST['aSettings']) || !is_array($_POST['aSettings']))
		{
			wp_send_json_error(array('sMessage' => __('Failed to save settings.', 'mcron-monitor')), 400);
		}

		$aRaw = map_deep(wp_unslash($_POST['aSettings']), 'sanitize_text_field');

		if(isset($_POST['aSettings']['webhook_url']))
		{
			$aRaw['webhook_url'] = filter_var(wp_unslash($_POST['aSettings']['webhook_url']), FILTER_CALLBACK, array('options' => array(__CLASS__, 'sanitize_webhook_url')));
		}

		if(isset($_POST['aSettings']['alert_email']))
		{
			$aRaw['alert_email'] = filter_var(wp_unslash($_POST['aSettings']['alert_email']), FILTER_CALLBACK, array('options' => array(__CLASS__, 'sanitize_alert_email')));
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Validated before anything is stored: one bad field refuses the whole save and the
		// option is left exactly as it was.
		$aChecked = $this->validate($aRaw);

		if(!empty($aChecked['aErrors']))
		{
			wp_send_json_error(array('sMessage' => implode(' ', $aChecked['aErrors']).' '.__('Nothing was saved.', 'mcron-monitor')));
		}

		// Autoloaded on purpose. Three subsystems that run outside wp-admin read this option: the
		// alert dispatcher decides on every request whether it has anywhere to deliver,
		// CRONMON_Boot::init() reads the Action Scheduler mode in whatever request the queue runs
		// in, and the pruner reads retention inside a cron request. Non-autoloaded, that is a
		// query per request. update_option() runs sanitize() on this array; $aValidated lets it
		// pass without a second validate() and host lookup.
		$this->aValidated = $aChecked['aValues'];
		update_option(self::OPTION, $aChecked['aValues'], true);
		$this->aValidated = null;

		wp_send_json_success(array('sMessage' => __('Settings saved.', 'mcron-monitor')));
	}

	/**
	 * Sends one sample alert to the configured webhook so the user can prove it works.
	 *
	 * A webhook nobody has tested is a webhook nobody should rely on, and the failure mode -
	 * silence - is indistinguishable from "nothing has gone wrong yet".
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function ajax_send_test_alert()
	{
		check_ajax_referer('cronmon_send_test_alert', 'security');

		if(!$this->oFunctions->user_can_manage())
		{
			wp_send_json_error(array('sMessage' => __('Current user does not have admin privileges', 'mcron-monitor')), 403);
		}

		// Through $GLOBALS['oCRONMONMain'] until 1.4.0, which needed a guard because Main might
		// not have built an alerter. cronmon_alerts() builds one on demand, so the "unavailable"
		// branch that used to sit here could only ever have fired on a bug.
		$aResult = cronmon_alerts()->send_test();

		if(empty($aResult['ok']))
		{
			wp_send_json_error(array('sMessage' => $aResult['message']));
		}

		wp_send_json_success(array('sMessage' => $aResult['message']));
	}
}
