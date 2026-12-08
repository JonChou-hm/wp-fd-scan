<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Markup for the Scheduled Events screen.
 *
 * CRONMON_Admin::render_events_page() has already built $oTable and read $aBlocked, $aNotice,
 * $bTablesExist, $sClearBlocked and $aTimeline. Every value printed here is escaped where it is
 * printed rather than beforehand, so the escaping is visible next to the output it protects.
 *
 * Add event, Scan for duplicates and Export are printed by CRONMON_Events_Table::extra_tablenav()
 * instead of here: they belong in the table's own navigation row, above and below the rows they
 * act on.
 *
 * The timeline draws positions CRONMON_Inspector::timeline() worked out; this file decides
 * nothing about where a dot goes, only what it looks like when it gets there.
 *
 * The .wrap div this sits inside was opened by CRONMON_Functions::print_settings_navigation()
 * and is closed at the bottom of this file.
 *
 * @package Cron_Monitor
 */
?>
<div class="cronmon-admin-page">

	<?php if(!$bTablesExist): ?>
		<div class="notice notice-error">
			<p><?php esc_html_e('Cron Monitor cannot find its own tables. Deactivate and reactivate the plugin; if they still do not appear, the database user is not allowed to create tables.', 'mcron-monitor'); ?></p>
		</div>
	<?php endif; ?>

	<?php if('' !== $aNotice['text']): ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html($aNotice['text']); ?></p>
		</div>
	<?php endif; ?>

	<?php if('' !== $aNotice['error']): ?>
		<div class="notice notice-error">
			<p><?php echo esc_html($aNotice['error']); ?></p>
		</div>
	<?php endif; ?>

	<?php if($aBlocked): ?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e('Scheduling attempts rejected by the duplicate guard', 'mcron-monitor'); ?></strong></p>
			<p class="description"><?php esc_html_e('These are listed rather than dropped silently. A rejection nobody can see is indistinguishable from a bug in whichever plugin was doing the scheduling.', 'mcron-monitor'); ?></p>
			<ul class="cronmon-blocked-list">
				<?php
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_events_page(), so the loop variable is method-scoped.
				foreach($aBlocked as $aEntry): ?>
					<li>
						<code><?php echo esc_html((string) ($aEntry['hook'] ?? '')); ?></code>
						<span class="cronmon-relative"><?php echo esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), (int) ($aEntry['time'] ?? 0))); ?></span>
						<span class="cronmon-evidence"><?php echo esc_html((string) ($aEntry['schedule'] ?? '')); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button" href="<?php echo esc_url($sClearBlocked); ?>"><?php esc_html_e('Clear this list', 'mcron-monitor'); ?></a></p>
		</div>
	<?php endif; ?>

	<?php if($aTimeline['lanes']): ?>
		<div class="cronmon-timeline">
			<h2><?php esc_html_e('The next 24 hours', 'mcron-monitor'); ?></h2>
			<p class="description">
				<?php
				echo esc_html(sprintf(
					/* translators: 1: events due in the next day, 2: total scheduled events, 3: the site timezone, ie Europe/Copenhagen. */
					_n('%1$s of %2$s scheduled events is due in the next day, placed at the time it fires in site time (%3$s). Anything already overdue sits on the left edge.', '%1$s of %2$s scheduled events are due in the next day, placed at the time they fire in site time (%3$s). Anything already overdue sits on the left edge.', (int) $aTimeline['shown'], 'mcron-monitor'),
					number_format_i18n((int) $aTimeline['shown']),
					number_format_i18n((int) $aTimeline['total']),
					wp_timezone_string()
				));
				?>
			</p>

			<div class="cronmon-axis">
				<?php
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_events_page(), so the loop variable is method-scoped.
				for($iTick = 0; $iTick <= 4; $iTick++): ?>
					<span style="left:<?php echo esc_attr((string) ($iTick * 25)); ?>%">
						<?php echo esc_html(wp_date(get_option('time_format'), (int) $aTimeline['now'] + (int) (($aTimeline['window'] * $iTick) / 4))); ?>
					</span>
				<?php endfor; ?>
			</div>

			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_events_page(), so the loop variable is method-scoped.
			foreach($aTimeline['lanes'] as $aLane): ?>
				<div class="cronmon-lane">
					<span class="cronmon-lane-name" title="<?php echo esc_attr($aLane['label']); ?>"><?php echo esc_html($aLane['label']); ?></span>
					<span class="cronmon-lane-count"><?php echo esc_html(number_format_i18n((int) $aLane['count'])); ?></span>
					<div class="cronmon-track">
						<?php
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: see above; this is the inner loop of a method-scoped foreach.
						foreach($aLane['events'] as $aPoint): ?>
							<i class="cronmon-dot cronmon-dot-<?php echo esc_attr($aPoint['verdict']); ?><?php echo $aPoint['overdue'] ? ' cronmon-dot-overdue' : ''; ?>"
								style="left:<?php echo esc_attr((string) $aPoint['offset']); ?>%"
								title="<?php echo esc_attr($aPoint['hook'].' - '.wp_date(get_option('date_format').' '.get_option('time_format'), (int) $aPoint['timestamp'])); ?>"></i>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>

			<p class="cronmon-legend">
				<i class="cronmon-dot cronmon-dot-active"></i> <?php esc_html_e('due', 'mcron-monitor'); ?>
				<i class="cronmon-dot cronmon-dot-orphaned"></i> <?php esc_html_e('orphaned', 'mcron-monitor'); ?>
				<i class="cronmon-dot cronmon-dot-overdue"></i> <?php esc_html_e('overdue - pinned to the left edge', 'mcron-monitor'); ?>
			</p>
		</div>

		<?php if($aTimeline['pileups']): ?>
			<div class="notice notice-warning inline">
				<p>
					<strong>
						<?php
						echo esc_html(sprintf(
							/* translators: 1: number of events firing at the same second, 2: the time of day they fire at. */
							_n('%1$s event fires at %2$s, in the same second.', '%1$s events fire at %2$s, in the same second.', (int) $aTimeline['pileups'][0]['count'], 'mcron-monitor'),
							number_format_i18n((int) $aTimeline['pileups'][0]['count']),
							/* translators: time of day with seconds, see https://www.php.net/manual/datetime.format.php */
							wp_date(__('g:i:s a', 'mcron-monitor'), (int) $aTimeline['pileups'][0]['timestamp'])
						));
						?>
					</strong>
					<?php esc_html_e('They run one after another inside a single cron request. If the total passes WP_CRON_LOCK_TIMEOUT, whatever is still queued is left for the next cron process - which on a site with no system scheduler may be a long way off.', 'mcron-monitor'); ?>
				</p>
				<?php if(count($aTimeline['pileups']) > 1): ?>
					<p class="description">
						<?php
						echo esc_html(sprintf(
							/* translators: %d: number of further moments at which three or more events share one second. */
							_n('%d other moment in the next day has three or more events sharing one second.', '%d other moments in the next day have three or more events sharing one second.', count($aTimeline['pileups']) - 1, 'mcron-monitor'),
							count($aTimeline['pileups']) - 1
						));
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<?php if(null !== $aPinTarget): ?>
		<div class="cronmon-pin-form" id="cronmon-pin-form">
			<h2><?php esc_html_e('Pin to a time of day', 'mcron-monitor'); ?></h2>
			<p class="description">
				<?php esc_html_e('WP-Cron is interval-based: a daily event runs 86,400 seconds after its last run, which is the same wall-clock time only until the clocks change. A pinned event is rescheduled in the site timezone instead, so 03:00 stays 03:00 all year.', 'mcron-monitor'); ?>
				<?php esc_html_e('One exception: a time inside the hour that does not exist on the spring-forward day runs an hour later on that day, and corrects itself after one more run.', 'mcron-monitor'); ?>
			</p>
			<form method="post" action="<?php echo esc_url(admin_url('tools.php?page=cronmon_events')); ?>">
				<?php wp_nonce_field('cronmon_pin_'.$aPinTarget['key'], 'cronmon_pin_nonce'); ?>
				<?php // rawurlencode()d so esc_attr() prints the key unchanged; see CRONMON_Admin::sanitize_event_key(), which decodes it (S-01). ?>
				<input type="hidden" name="cronmon_pin_event" value="<?php echo esc_attr(rawurlencode($aPinTarget['key'])); ?>" />
				<p>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: hook name, 2: schedule label such as "Once Daily". */
							__('Run %1$s (%2$s) at this time of day:', 'mcron-monitor'),
							'<code>'.esc_html($aPinTarget['hook']).'</code>',
							'<em>'.esc_html($aPinTarget['schedule_label']).'</em>'
						),
						array('code' => array(), 'em' => array())
					);
					?>
					<label for="cronmon-pin-time" class="screen-reader-text"><?php esc_html_e('Time of day, 24-hour, site timezone', 'mcron-monitor'); ?></label>
					<input type="time" id="cronmon-pin-time" name="cronmon_pin_time" value="<?php echo esc_attr($aPinTarget['pinned_time']); ?>" required pattern="[0-2][0-9]:[0-5][0-9]" />
					<span class="description"><?php echo esc_html(sprintf(
						/* translators: %s: the site timezone, e.g. Europe/Copenhagen. */
						__('The time is in the site timezone, %s.', 'mcron-monitor'),
						wp_timezone_string()
					)); ?></span>
				</p>
				<p>
					<button type="submit" name="cronmon_pin_submit" value="pin" class="button button-primary"><?php esc_html_e('Pin', 'mcron-monitor'); ?></button>
					<?php if('' !== $aPinTarget['pinned_time']): ?>
						<button type="submit" name="cronmon_pin_submit" value="unpin" class="button"><?php esc_html_e('Remove pin', 'mcron-monitor'); ?></button>
					<?php endif; ?>
					<a class="button-link" href="<?php echo esc_url(admin_url('tools.php?page=cronmon_events')); ?>"><?php esc_html_e('Cancel', 'mcron-monitor'); ?></a>
				</p>
			</form>
		</div>
	<?php endif; ?>

	<div class="cronmon-duplicates">
		<h2><?php esc_html_e('Duplicate events', 'mcron-monitor'); ?></h2>
		<p class="description">
			<?php esc_html_e('Recurring events count as duplicates when the hook, arguments and schedule all match. One-off events are excluded because the same callback may be scheduled intentionally at different times.', 'mcron-monitor'); ?>
		</p>
		<p>
			<span class="cronmon-duplicate-status" role="status" aria-live="polite"></span>
		</p>
		<div class="cronmon-duplicate-results"></div>
	</div>

	<form method="post" class="cronmon-events-form">
		<input type="hidden" name="page" value="cronmon_events" />
		<?php $oTable->display(); ?>
	</form>

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
