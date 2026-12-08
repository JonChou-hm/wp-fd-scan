<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Shared helpers used by every other part of the plugin.
 *
 * One instance is built in the bootstrap and handed to each feature class, so anything more
 * than one of them needs lives here rather than being duplicated per module: the settings tab
 * bar, ajax nonce minting, and the permission check.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Functions
{
	/**
	 * Returns the tab bar shared by every one of this plugin's screens.
	 *
	 * NOTE: this opens the `.wrap` div. Each template included after this call must close it.
	 *
	 * The tabs are real links, not buttons with a data attribute: a list table's sorting,
	 * paging and filtering all work by URL, so the navigation has to be part of the same
	 * mechanism. Slugs are prefixed because submenu page slugs are registered globally, not
	 * scoped to their parent - a bare 'settings' would collide with any other active plugin.
	 *
	 * The Health tab also carries the cached critical-findings count, read from the same
	 * CRONMON_Admin::FINDINGS_TRANSIENT the sidebar badge in menu_title_with_badge() reads, and
	 * nothing else - see the inline comment below for why this must never compute the count
	 * itself. Since 1.4.0 this class is built only by CRONMON_Main, which only exists under
	 * is_admin(), so CRONMON_Admin is always constructed alongside it; the constant is still read
	 * behind a class_exists() check so a caller without the admin class loaded gets no badge
	 * rather than a fatal.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Added the Health tab's findings count.
	 *
	 * @param string $sTab Active tab key.
	 * @return void Prints the heading and tab row.
	 */
	public function print_settings_navigation($sTab)
	{
		$aTabs = array(
			'events'    => array('cronmon_events', __('Scheduled Events', 'mcron-monitor')),
			'runs'      => array('cronmon_runs', __('Run History', 'mcron-monitor')),
			'health'    => array('cronmon_health', __('Cron Health', 'mcron-monitor')),
			'schedules' => array('cronmon_schedules', __('Schedules', 'mcron-monitor')),
			'settings'  => array('cronmon_settings', __('Settings', 'mcron-monitor')),
		);

		// Same cached count the sidebar badge reads (CRONMON_Admin::FINDINGS_TRANSIENT) and
		// nothing else - no CRONMON_Inspector call, no facts assembly, no spawn_status(). This
		// runs on every one of this plugin's screens, so anything heavier would repeat the
		// outbound-request breach Task 2.2 closed. See menu_title_with_badge() for the full
		// reasoning.
		// The second argument is load-bearing from 1.4.0: without it class_exists() runs the
		// autoloader and answers "does the file exist", which is always yes. The question being
		// asked is "is the admin side of this plugin present in this request", and the answer has
		// to stay no on a front end that should never parse class--admin.php at all.
		$iFindingsCount = class_exists('CRONMON_Admin', false) ? (int) get_transient(CRONMON_Admin::FINDINGS_TRANSIENT) : 0;
		?>
		<div class="wrap cronmon-settings-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e('Cron Monitor', 'mcron-monitor'); ?></h1>
			<hr class="wp-header-end">
			<h2 class="nav-tab-wrapper cronmon-nav-tab-wrapper">
				<?php foreach($aTabs as $sTabKey => $aTab): ?>
					<a href="<?php echo esc_url(admin_url('tools.php?page='.$aTab[0])); ?>" class="<?php echo esc_attr(($sTab === $sTabKey) ? 'nav-tab nav-tab-active' : 'nav-tab'); ?>">
						<?php echo esc_html($aTab[1]); ?>
						<?php if('health' === $sTabKey && $iFindingsCount > 0): ?>
							<span class="update-plugins count-<?php echo (int) $iFindingsCount; ?>"><span class="update-count"><?php echo esc_html(number_format_i18n($iFindingsCount)); ?></span></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</h2>
		<?php
	}

	/**
	 * The capability check shared by every one of this plugin's admin screens and AJAX handlers.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the current user may view/save this plugin's admin screens.
	 */
	public function user_can_manage()
	{
		return current_user_can('manage_options');
	}

	/**
	 * Mints one nonce per admin-ajax action, keyed by action name.
	 *
	 * WordPress asks for the nonce action to be "as specific as possible", so each endpoint
	 * verifies "cronmon_" . its own action name and the enqueueing class asks for only the
	 * actions its own script actually posts.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $aActions admin-ajax action names, without the "cronmon_" prefix.
	 * @return array<string,string> action name => nonce, ready for wp_localize_script().
	 */
	public function get_ajax_nonces($aActions)
	{
		$aNonces = array();

		foreach($aActions as $sAction)
		{
			$aNonces[$sAction] = wp_create_nonce('cronmon_'.$sAction);
		}

		return $aNonces;
	}

	/**
	 * The three copy-ready lines for moving cron onto the system scheduler.
	 *
	 * One source for the Health screen, its finding text and `wp cronmon health`, so the three
	 * cannot drift apart: a crontab line the screen shows and the CLI contradicts is a support
	 * thread. They are strings about this site rather than findings about it, which is why they
	 * live here rather than in CRONMON_Inspector, whose statics never call WordPress.
	 *
	 * @since 1.1.0
	 * @since 2.0.0 A % in either crontab line is written \%.
	 *
	 * @return string[] The wp-config.php define, the wget crontab line, the WP-CLI crontab line.
	 */
	public static function scheduler_commands()
	{
		// N-17: cron turns every unescaped % in a command into a newline, inside quotes or not, so a
		// %-encoded URL or a path with a % in it would cut the line short. Only the crontab lines.
		return array_merge(array("define('DISABLE_WP_CRON', true);"), str_replace('%', '\\%', array(
			'*/5 * * * * wget -q -O - '.self::shell_quote(site_url('wp-cron.php?doing_wp_cron')).' >/dev/null 2>&1',
			'*/5 * * * * cd '.self::shell_quote(untrailingslashit(ABSPATH)).' && wp cron event run --due-now >/dev/null 2>&1',
		)));
	}

	/**
	 * Quotes one word for a POSIX shell line, the way escapeshellarg() does on Linux.
	 *
	 * escapeshellarg() itself follows the shell PHP runs under, and on Windows it double-quotes and
	 * blanks out %, ! and ", which is wrong for a crontab line. I-09: a path with a space split the
	 * line in two.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sValue The word.
	 * @return string The word in single quotes, each ' inside written as '\''.
	 */
	public static function shell_quote($sValue)
	{
		return "'".str_replace("'", "'\\''", (string) $sValue)."'";
	}

	/**
	 * Renders a cron event's arguments as one readable line.
	 *
	 * Four events on one hook are indistinguishable by md5 alone, and telling them apart is
	 * exactly what the user needs at the moment they are looking. Types are preserved in the
	 * rendering because "1" and 1 hash differently and behave differently, and a preview that
	 * hid the difference would be worse than no preview.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aArgs The event's arguments, as stored in the cron option.
	 * @param int   $iMax  Longest string rendered before truncation.
	 * @return string Comma-separated preview, or '' for an event with no arguments.
	 */
	public static function args_preview($aArgs, $iMax = 40)
	{
		if(!is_array($aArgs) || empty($aArgs))
		{
			return '';
		}

		$aParts = array();

		foreach($aArgs as $mValue)
		{
			$aParts[] = self::preview_value($mValue, (int) $iMax);
		}

		return implode(', ', $aParts);
	}

	/**
	 * Renders one argument value.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mValue The value to render.
	 * @param int   $iMax   Longest string rendered before truncation.
	 * @return string Never empty: every branch produces something the user can read.
	 */
	protected static function preview_value($mValue, $iMax)
	{
		if(is_bool($mValue))
		{
			return $mValue ? 'true' : 'false';
		}

		if(null === $mValue)
		{
			return 'null';
		}

		if(is_int($mValue) || is_float($mValue))
		{
			return (string) $mValue;
		}

		if(is_string($mValue))
		{
			$sOut = $mValue;

			if(function_exists('mb_strlen') ? mb_strlen($sOut) > $iMax : strlen($sOut) > $iMax)
			{
				$sOut = (function_exists('mb_substr') ? mb_substr($sOut, 0, $iMax) : substr($sOut, 0, $iMax)).'…';
			}

			return '"'.$sOut.'"';
		}

		if(is_array($mValue))
		{
			return 'array('.count($mValue).')';
		}

		if(is_object($mValue))
		{
			return 'Object('.get_class($mValue).')';
		}

		return gettype($mValue);
	}

	/**
	 * Clamps a requested list-table page to the last page that has rows.
	 *
	 * WP_List_Table::get_pagenum() clamps only once set_pagination_args() has run, and both tables
	 * need the page number before that to know which rows to fetch.
	 *
	 * @since 2.0.0
	 *
	 * @param int $iPage    Requested page, from get_pagenum().
	 * @param int $iTotal   Total rows.
	 * @param int $iPerPage Rows per page.
	 * @return int 1 to ceil(total / per_page), and 1 when there are no rows.
	 */
	public static function clamp_page($iPage, $iTotal, $iPerPage)
	{
		return max(1, min((int) $iPage, (int) ceil($iTotal / max(1, $iPerPage))));
	}
}
