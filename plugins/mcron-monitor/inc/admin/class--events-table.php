<?php
defined('ABSPATH') or die('No script kiddies please!');

if(!class_exists('WP_List_Table'))
{
	// Not loaded on every admin request - only on the list screens core itself uses it on.
	require_once ABSPATH.'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The Scheduled Events table: everything currently in the cron option, with a verdict.
 *
 * Rows come from CRONMON_Inspector::get_events(), which has already decided the duplicate group,
 * the owning component and the orphan verdict for each one. This class turns those arrays into
 * escaped HTML and does no analysis of its own.
 *
 * Sorting and paging happen in PHP rather than in SQL because the source is an option, not a
 * table. A site with enough events for that to hurt has a cron option large enough that the
 * Health screen is already shouting about it.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Events_Table extends WP_List_Table
{
	/** @var CRONMON_Inspector Supplies the decorated event list. */
	protected $oInspector;

	/**
	 * @var array[] Every event, before paging. The timeline above the table draws all of them -
	 *              a pile-up at midnight is not a fact about page 1 - and get_events() is far too
	 *              expensive to call a second time to get them.
	 */
	protected $aAllEvents = array();

	/** @var string Nonced CSV export URL, set by CRONMON_Admin::render_events_page(). The nonce is
	 *              minted there, next to the handler that checks it. */
	public $sExportUrl = '';

	/**
	 * Stores the Inspector this table reads its rows from.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Inspector $oInspector Cron option analysis.
	 * @return void
	 */
	public function __construct($oInspector)
	{
		parent::__construct(array(
			'singular' => 'cronmon-event',
			'plural'   => 'cronmon-events',
			'ajax'     => false,
		));

		$this->oInspector = $oInspector;
	}

	/**
	 * Declares this table's columns and their headings, in display order.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string> Column id => heading.
	 */
	public function get_columns()
	{
		return array(
			'cb'       => '<input type="checkbox" />',
			'hook'     => __('Hook', 'mcron-monitor'),
			'next_run' => __('Next run', 'mcron-monitor'),
			'schedule' => __('Schedule', 'mcron-monitor'),
			'args'     => __('Arguments', 'mcron-monitor'),
			'owner'    => __('Owner', 'mcron-monitor'),
			'verdict'  => __('Verdict', 'mcron-monitor'),
			'actions'  => __('Actions', 'mcron-monitor'),
		);
	}

	/**
	 * Declares which columns core's list table sorting UI may sort by.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array> Sortable column id => array(orderby key, is default).
	 */
	public function get_sortable_columns()
	{
		return array(
			'hook'     => array('hook', false),
			'next_run' => array('next_run', true),
		);
	}

	/**
	 * Declares the actions this table's bulk-action dropdown offers.
	 *
	 * Every value here must be a key of CRONMON_Admin::BULK_ACTIONS, the safelist the handler
	 * looks a posted action up in; anything else posted is ignored.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Pause and Resume.
	 *
	 * @return array<string,string> Bulk action value => label.
	 */
	public function get_bulk_actions()
	{
		return array(
			'cronmon_pause'  => __('Pause', 'mcron-monitor'),
			'cronmon_resume' => __('Resume', 'mcron-monitor'),
			'cronmon_delete' => __('Delete', 'mcron-monitor'),
		);
	}

	/**
	 * Loads, sorts and pages the events.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function prepare_items()
	{
		$aEvents = $this->oInspector->get_events();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting; both values are checked against a hardcoded allowlist below.
		$sOrderBy = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'next_run';
		$sOrder   = isset($_GET['order']) && 'desc' === sanitize_key(wp_unslash($_GET['order'])) ? 'desc' : 'asc';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if(!in_array($sOrderBy, array('hook', 'next_run'), true))
		{
			$sOrderBy = 'next_run';
		}

		// Ties fall back to the other column, then the args hash: PHP's sort is only stable from
		// 8.0 and the plugin supports 7.4, so equal rows must not be left for usort() to order.
		usort($aEvents, function($aLeft, $aRight) use ($sOrderBy, $sOrder)
		{
			$iHook = strcasecmp((string) $aLeft['hook'], (string) $aRight['hook']);
			$iTime = ((int) $aLeft['timestamp']) <=> ((int) $aRight['timestamp']);

			$iResult = (('hook' === $sOrderBy) ? ($iHook ?: $iTime) : ($iTime ?: $iHook))
				?: strcmp((string) $aLeft['args_hash'], (string) $aRight['args_hash']);

			return ('desc' === $sOrder) ? -$iResult : $iResult;
		});

		$this->aAllEvents = $aEvents;

		$iTotal   = count($aEvents);
		$iPerPage = CRONMON_Admin::EVENTS_PER_PAGE;
		$iPage    = CRONMON_Functions::clamp_page($this->get_pagenum(), $iTotal, $iPerPage);

		$this->items = array_slice($aEvents, ($iPage - 1) * $iPerPage, $iPerPage);

		$this->set_pagination_args(array(
			'total_items' => $iTotal,
			'per_page'    => $iPerPage,
			'total_pages' => (int) ceil($iTotal / $iPerPage),
		));

		// Set explicitly rather than left to get_column_info(): these screens are not registered
		// list-table screens, so the hidden-columns and primary-column lookup has nothing to read.
		$this->_column_headers = array($this->get_columns(), array(), $this->get_sortable_columns(), 'hook');
	}

	/**
	 * Prints the message core's list table shows in place of rows when prepare_items() found no items.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function no_items()
	{
		// No filters exist on this screen, unlike Run History - an empty table here always means
		// the cron option itself is empty, which core alone should never leave true: WP core
		// schedules its own recurring events (wp_version_check and the rest) the moment it loads.
		echo wp_kses(
			sprintf(
				/* translators: %s: a link to the Cron Health screen. */
				__('Nothing is scheduled. That is unusual: WordPress core schedules its own events. %s', 'mcron-monitor'),
				'<a href="'.esc_url(admin_url('tools.php?page=cronmon_health')).'">'.esc_html__('Check Cron Health', 'mcron-monitor').'</a>'
			),
			array('a' => array('href' => array()))
		);
	}

	/**
	 * Every event this screen knows about, not only the page being rendered.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] The decorated events prepare_items() loaded, unpaged and unsorted by page.
	 *                 Empty before prepare_items() has run.
	 */
	public function all_items()
	{
		return $this->aAllEvents;
	}

	/**
	 * Add event, the duplicate scan and the CSV export, in the table's own navigation row.
	 *
	 * Printed above and below the rows, like core's own bulk actions: on a long schedule the
	 * bottom row is where the reader already is when they decide to export or add.
	 *
	 * The scan button is a plain class hook - admin.js binds it delegated from document, so both
	 * copies work and both write into the one status region on the screen.
	 *
	 * Add event is a .button and not a .page-title-action, even though it opens a form the way the
	 * "Add New" beside a page title does: core gives .page-title-action a 32px box shifted up 3px
	 * to sit against a heading, and .button a 40px box, so the two put their top borders in
	 * different places when they stand side by side in a tablenav row. Matching the class rather
	 * than re-declaring core's metrics here means the row cannot drift apart again when core
	 * changes those numbers, which it did between 6.x and 7.0.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sWhich 'top' or 'bottom'.
	 * @return void
	 */
	public function extra_tablenav($sWhich)
	{
		?>
		<div class="alignleft actions cronmon-tablenav-actions">
			<a href="<?php echo esc_url(CRONMON_Admin::event_form_url()); ?>" class="button"><?php esc_html_e('Add event', 'mcron-monitor'); ?></a>
			<button type="button" class="button cronmon-scan-duplicates"><?php esc_html_e('Scan for duplicates', 'mcron-monitor'); ?></button>
			<?php if('' !== $this->sExportUrl): ?>
				<a class="button" href="<?php echo esc_url($this->sExportUrl); ?>"><?php esc_html_e('Export this view as CSV', 'mcron-monitor'); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The row's checkbox.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Checkbox input HTML carrying the event key as its value, attribute-escaped.
	 */
	public function column_cb($aItem)
	{
		// rawurlencode()d so esc_attr() prints the key unchanged; see CRONMON_Admin::sanitize_event_key(), which decodes it (S-01).
		return '<input type="checkbox" name="cronmon_event[]" value="'.esc_attr(rawurlencode(CRONMON_Admin::event_key($aItem))).'" />';
	}

	/**
	 * The hook name, with a duplicate badge when this event shares hook, args and schedule
	 * with another one.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: the hook name, any "duplicate", "new" and "callbacks changed"
	 *                badges, and the argument preview, all escaped.
	 */
	public function column_hook($aItem)
	{
		$sOut = '<span class="cronmon-hook">'.esc_html($aItem['hook']).'</span>';

		if('' !== (string) $aItem['duplicate_key'])
		{
			$sOut .= ' <span class="cronmon-badge cronmon-badge-duplicate" title="'.esc_attr__('Another scheduled event has the same hook, the same arguments and the same schedule.', 'mcron-monitor').'">'.esc_html__('duplicate', 'mcron-monitor').'</span>';
		}

		// "New" means first seen within the last week and not present when tracking began -
		// the signal that a plugin was just installed and quietly added a recurring job.
		if(CRONMON_Changelog::is_recent($aItem['first_seen'] ?? null, microtime(true)))
		{
			$sOut .= ' <span class="cronmon-badge cronmon-badge-new" title="'.esc_attr(sprintf(
				/* translators: %s: date and time the event was first seen. */
				__('First seen %s. This recurring event was not in the schedule before then.', 'mcron-monitor'),
				wp_date(get_option('date_format').' '.get_option('time_format'), (int) $aItem['first_seen'])
			)).'">'.esc_html__('new', 'mcron-monitor').'</span>';
		}

		$sOut .= $this->callbacks_changed_badge($aItem);
		$sOut .= $this->args_preview_line($aItem);

		return $sOut;
	}

	/**
	 * The "callbacks changed N ago" badge, when cronmon_hooks recorded a genuine signature change.
	 *
	 * The callbacks_changed_at column is stamped only when the recorder sees the registered callback set
	 * differ from what it saw last time, never on the first observation - so its mere presence is
	 * itself the evidence, and the badge exists to make that evidence visible where the orphan
	 * verdict already leans on it.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML fragment, escaped, or '' when the column is unset for this hook.
	 */
	protected function callbacks_changed_badge($aItem)
	{
		$aState = is_array($aItem['state'] ?? null) ? $aItem['state'] : array();

		if(!array_key_exists('callbacks_changed_at', $aState) || null === $aState['callbacks_changed_at'])
		{
			return '';
		}

		return ' <span class="cronmon-badge cronmon-badge-changed" title="'.esc_attr__('The set of callbacks registered on this hook has changed since Cron Monitor first started watching it.', 'mcron-monitor').'">'
			.esc_html(sprintf(
				/* translators: %s: human readable time since the callback set last changed, ie "3 days". */
				__('callbacks changed %s ago', 'mcron-monitor'),
				human_time_diff((int) $aState['callbacks_changed_at'], time())
			)).'</span>';
	}

	/**
	 * The argument preview beneath the hook name.
	 *
	 * The live cron option is right here, so unlike the Runs screen this preview is always
	 * complete - there is no hash to fall back to.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML fragment, escaped, or '' for an event with no arguments.
	 */
	protected function args_preview_line($aItem)
	{
		$sPreview = CRONMON_Functions::args_preview($aItem['args'] ?? array());

		if('' === $sPreview)
		{
			return '';
		}

		return '<br /><span class="cronmon-args-preview" title="'.esc_attr((string) ($aItem['args_hash'] ?? '')).'">'.esc_html($sPreview).'</span>';
	}

	/**
	 * When the event fires next, in site time, with the relative distance beside it.
	 *
	 * Uses wp_date() and never date(): the stored timestamp is UTC, and the reader's frame of
	 * reference is the site's timezone.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: the absolute site-local time, then the relative distance, escaped.
	 */
	public function column_next_run($aItem)
	{
		$iTimestamp = (int) $aItem['timestamp'];
		$iNow       = time();

		$sRelative = ($iTimestamp >= $iNow)
			/* translators: %s: human readable time difference, ie "5 mins". */
			? sprintf(__('in %s', 'mcron-monitor'), human_time_diff($iNow, $iTimestamp))
			/* translators: %s: human readable time difference, ie "18 mins". */
			: sprintf(__('%s ago', 'mcron-monitor'), human_time_diff($iTimestamp, $iNow));

		return '<span class="cronmon-when">'.esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), $iTimestamp)).'</span>'
			.'<br /><span class="cronmon-relative">'.esc_html($sRelative).'</span>';
	}

	/**
	 * The recurrence, or the fact that there is none.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 A schedule that is neither a string nor an int prints a fallback label.
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: the schedule label, plus the pinned time when one is set, escaped.
	 */
	public function column_schedule($aItem)
	{
		$mSchedule = $aItem['schedule'];

		if(empty($mSchedule))
		{
			return '<em>'.esc_html__('Single event', 'mcron-monitor').'</em>';
		}

		// N-15: a corrupt cron option can hold an array or object here, and either one as an array
		// offset below is a TypeError that takes the whole screen down.
		if(!is_string($mSchedule) && !is_int($mSchedule))
		{
			return '<em>'.esc_html__('Unreadable schedule', 'mcron-monitor').'</em>';
		}

		$aSchedules = wp_get_schedules();
		$sLabel     = CRONMON_Schedules::label($aSchedules[$mSchedule] ?? null, (string) $mSchedule);
		$sPinned    = (string) ($aItem['pinned_time'] ?? '');

		if('' === $sPinned)
		{
			return esc_html($sLabel);
		}

		return esc_html($sLabel).'<br /><span class="cronmon-pinned" title="'.esc_attr__('Held at this wall-clock time in the site timezone through daylight-saving changes, where the plain interval would drift by an hour.', 'mcron-monitor').'">'
			.esc_html(sprintf(
				/* translators: %s: a time of day, HH:MM. */
				__('pinned to %s', 'mcron-monitor'),
				$sPinned
			))
			.'</span>';
	}

	/**
	 * How many arguments the event carries.
	 *
	 * The count only, here: the values are previewed under the hook name by args_preview_line(),
	 * read live from the cron option, where they already live. What this plugin never does is
	 * STORE them - cronmon_runs keeps the md5, because cron arguments routinely hold order ids,
	 * user ids and email addresses.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: the argument count as a translated, pluralised phrase, escaped.
	 */
	public function column_args($aItem)
	{
		$iCount = is_array($aItem['args']) ? count($aItem['args']) : 0;

		/* translators: %d: number of arguments the scheduled event carries. */
		return esc_html(sprintf(_n('%d argument', '%d arguments', $iCount, 'mcron-monitor'), $iCount));
	}

	/**
	 * The plugin, theme or core component whose callbacks answer this hook.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: one escaped span per component, or a "not observed yet" placeholder.
	 */
	public function column_owner($aItem)
	{
		$aComponents = is_array($aItem['components']) ? $aItem['components'] : array();

		if(!$aComponents)
		{
			return '<em>'.esc_html__('Not observed yet', 'mcron-monitor').'</em>';
		}

		$aOut = array();

		foreach($aComponents as $sComponent)
		{
			$aOut[] = '<span class="cronmon-component">'.esc_html($sComponent).'</span>';
		}

		return implode(' ', $aOut);
	}

	/**
	 * The orphan verdict, with the evidence it was derived from.
	 *
	 * The label CRONMON_Inspector produces already carries its own counts, and that is the whole
	 * point: a claim a site owner can check is worth more than one they have to trust. The delete
	 * hint is attached to 'orphaned' only - an 'unknown' verdict is a guess, and this screen never
	 * recommends deleting anything on a guess.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: the verdict badge and, beneath it, the evidence label, escaped.
	 */
	public function column_verdict($aItem)
	{
		$aVerdict = is_array($aItem['verdict']) ? $aItem['verdict'] : array('verdict' => 'unknown', 'label' => '');
		$sVerdict = (string) ($aVerdict['verdict'] ?? 'unknown');

		$aLabels = array(
			'active'    => __('Active', 'mcron-monitor'),
			'cron-only' => __('Cron-only', 'mcron-monitor'),
			'orphaned'  => __('Orphaned', 'mcron-monitor'),
			'paused'    => __('Paused', 'mcron-monitor'),
			'excluded'  => __('Excluded', 'mcron-monitor'),
			'unknown'   => __('Unknown', 'mcron-monitor'),
		);

		$sOut = '<span class="cronmon-badge cronmon-verdict-'.esc_attr($sVerdict).'">'.esc_html($aLabels[$sVerdict] ?? $aLabels['unknown']).'</span>';
		$sOut .= '<br /><span class="cronmon-evidence">'.esc_html((string) ($aVerdict['label'] ?? '')).'</span>';

		return $sOut;
	}

	/**
	 * Edit, run now, delete, the per-event duplicate guard toggle, and pause/resume.
	 *
	 * Plain nonced links rather than an AJAX toggle: every one of these changes the cron option
	 * or the paused-hooks option, so the screen has to be re-read afterwards anyway, and a link
	 * that reloads is one code path instead of two. Edit carries no nonce of its own - it only
	 * opens the form, and the form's own submission is what is nonced.
	 *
	 * Ordered Edit, Run now, Delete: destructive last, matching the convention in every core list
	 * table.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One decorated event.
	 * @return string Cell HTML: pipe-separated action links, plus the pin link when the schedule
	 *                is whole-day. Every URL is esc_url()'d.
	 */
	public function column_actions($aItem)
	{
		$bGuarded    = !empty($aItem['state']['dedupe_guard']);
		$bPausedHere = CRONMON_Pauser::is_paused((string) $aItem['hook']);

		$sEdit = '<a href="'.esc_url(CRONMON_Admin::event_form_url($aItem)).'">'.esc_html__('Edit', 'mcron-monitor').'</a>';

		$sRun = '<a href="'.esc_url(CRONMON_Admin::event_action_url('run', $aItem)).'" title="'.esc_attr__('Moves this event to the front of the queue and spawns cron in its own request. For a recurring event this re-anchors the cadence to now: the next run is computed from this moment, not from the original schedule.', 'mcron-monitor').'">'.esc_html__('Run now', 'mcron-monitor').'</a>';

		$sDelete = '<a href="'.esc_url(CRONMON_Admin::event_action_url('delete', $aItem)).'" class="cronmon-confirm cronmon-delete" data-confirm="'.esc_attr__('Delete this scheduled event? Nothing will re-create it unless the plugin that scheduled it does so itself.', 'mcron-monitor').'">'.esc_html__('Delete', 'mcron-monitor').'</a>';

		// Per-event, never global. A hook legitimately scheduled at 6am, 12pm and 6pm is three
		// events with an identical hook and identical args, and a blanket guard would silently
		// drop two of them.
		$sGuard = '<a href="'.esc_url(CRONMON_Admin::event_action_url($bGuarded ? 'guard_off' : 'guard_on', $aItem)).'" title="'.esc_attr__('wp_schedule_event() has no duplicate check of any kind, so a plugin can schedule an identical recurring copy on every request. With this on, identical recurring copies are rejected and listed on this screen.', 'mcron-monitor').'">'
			.esc_html($bGuarded ? __('Allow duplicates', 'mcron-monitor') : __('Prevent duplicates', 'mcron-monitor'))
			.'</a>';

		// Per hook, unlike the actions above - CRONMON_Pauser suppresses by hook name, so every
		// event sharing this hook shows the same state and toggling it here affects all of them.
		$sPause = '<a href="'.esc_url(CRONMON_Admin::event_action_url($bPausedHere ? 'resume' : 'pause', $aItem)).'" title="'.esc_attr__('Suppresses this hook\'s callbacks when it fires. The event stays scheduled and keeps firing on time; only the callbacks are skipped, and every firing is still recorded.', 'mcron-monitor').'">'
			.esc_html($bPausedHere ? __('Resume', 'mcron-monitor') : __('Pause', 'mcron-monitor'))
			.'</a>';

		$aLinks = array($sEdit, $sRun, $sDelete, $sGuard, $sPause);

		// Only where a time of day means something: whole-day intervals. Showing the form is
		// read-only, so this link carries no nonce; the form it opens does.
		if(CRONMON_Schedule::is_pinnable_event($aItem))
		{
			// rawurlencode() because add_query_arg() adds a value it was handed raw, and a hook
			// name containing '+' would come back from $_GET as a space - so pin_target() would
			// fail to match it against the rows on screen and quietly render no form.
			$sPinUrl = add_query_arg(
				array('page' => 'cronmon_events', 'cronmon_pin' => rawurlencode(CRONMON_Admin::event_key($aItem))),
				admin_url('tools.php')
			);

			$aLinks[] = '<a href="'.esc_url($sPinUrl.'#cronmon-pin-form').'" title="'.esc_attr__('Hold this event at a wall-clock time in the site timezone. A plain interval drifts by an hour at every daylight-saving change; a pinned time does not.', 'mcron-monitor').'">'
				.esc_html('' === (string) ($aItem['pinned_time'] ?? '') ? __('Pin time', 'mcron-monitor') : __('Change pin', 'mcron-monitor'))
				.'</a>';
		}

		return '<span class="cronmon-actions">'.implode(' | ', $aLinks).'</span>';
	}

	/**
	 * Anything without its own column_*() method.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $aItem   One decorated event.
	 * @param string $sColumn Column id.
	 * @return string Escaped.
	 */
	public function column_default($aItem, $sColumn)
	{
		return esc_html((string) ($aItem[$sColumn] ?? ''));
	}
}
