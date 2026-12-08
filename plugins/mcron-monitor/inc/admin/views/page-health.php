<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Markup for the Cron Health screen.
 *
 * CRONMON_Admin::render_health_page() has already read $aHealth, $aStarvation, $aSettings,
 * $iRuns, $iLockTimeout, $bDisableCron, $bAlternate, $sRunner, $sConfigPath, $bConfigWrite,
 * $bTablesExist, $aRemoved, $aSpawn, $sSpawnCheck, $aReport, $aCommands and $aBlameCards. This
 * file computes nothing - the three copyable command lines arrive in $aCommands from
 * CRONMON_Functions::scheduler_commands(), the spawn probe's verdict and its cause both arrive
 * already decided in $aSpawn, and every number in $aBlameCards (percent, runs, fatals) is already formatted for
 * display by CRONMON_Admin::render_health_page(). The same two counts also arrive unformatted, as
 * runs_raw and fatals_raw, because _n() needs an integer to choose a plural with and a localised
 * thousands-separated string is not one.
 *
 * The screen is a scorecard, not a report: four readings, then the findings in the order they are
 * worth acting on, then every raw number behind them folded away. The ranking is
 * CRONMON_Inspector::health_findings()'s work - a site with a starved event and a large cron
 * option has one problem for today and one for eventually, and printing both as equal headings
 * leaves the reader to work out which is which.
 *
 * wp-config.php is reported on and never written to. A plugin that edits it is a plugin that can
 * take a site down from a checkbox.
 *
 * On multisite the absolute paths are shown to network administrators only, checked with
 * is_super_admin(). manage_options is held by every subsite administrator there, and core gates
 * the equivalent disclosure behind install_plugins, which on multisite only a network
 * administrator holds - so printing the network's filesystem layout and whether the shared config
 * file is web-server-writable to a subsite admin would be more generous than core is.
 *
 * The .wrap div was opened by CRONMON_Functions::print_settings_navigation().
 *
 * @package Cron_Monitor
 */

// Every variable below looks global to PHPCS because this is the top level of a file, but the
// file is only ever reached through include from inside CRONMON_Admin::render_health_page(), so
// at runtime each one is local to that method and nothing is written to the global scope.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the variable is method-scoped.
$aRunnerLabels = array(
	'cli'       => __('WP-CLI', 'mcron-monitor'),
	'alternate' => __('Alternate cron (ALTERNATE_WP_CRON)', 'mcron-monitor'),
	'normal'    => __('Normal (spawned by site traffic)', 'mcron-monitor'),
);

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the variable is method-scoped.
$iBehind = (int) $aStarvation['deferred'] + (int) $aStarvation['unrun'];

// See the docblock: on multisite the filesystem layout is a network administrator's business.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the variable is method-scoped.
$bShowPaths = !is_multisite() || is_super_admin();

// The mark beside each finding. A tick, a bang and a cross rather than colour alone: colour is
// not information to a reader who cannot see it, and these three carry the whole ranking.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the variable is method-scoped.
$aMarks = array(
	'bad'  => array('&#10007;', __('Needs fixing', 'mcron-monitor')),
	'warn' => array('!', __('Worth fixing', 'mcron-monitor')),
	'good' => array('&#10003;', __('Fine', 'mcron-monitor')),
	'info' => array('i', __('For information', 'mcron-monitor')),
);
?>
<div class="cronmon-headline cronmon-headline-<?php echo esc_attr($aReport['severity']); ?>">
	<span class="cronmon-badge cronmon-severity-<?php echo esc_attr($aReport['severity']); ?>"><?php echo esc_html($aReport['severity']); ?></span>
	<strong><?php echo esc_html($aReport['headline']); ?></strong>
	<span class="description">
		<?php
		echo esc_html(sprintf(
			/* translators: 1: findings that need action, 2: total findings. */
			_n('%1$s of %2$s findings needs action.', '%1$s of %2$s findings need action.', (int) $aReport['failing'], 'mcron-monitor'),
			number_format_i18n((int) $aReport['failing']),
			number_format_i18n((int) $aReport['total'])
		));
		?>
	</span>
</div>

<div class="cronmon-cards">
	<?php
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the loop variable is method-scoped.
	foreach($aReport['cards'] as $aCard): ?>
		<div class="cronmon-card" id="<?php echo esc_attr($aCard['id']); ?>">
			<span class="cronmon-card-key"><?php echo esc_html($aCard['key']); ?></span>
			<span class="cronmon-card-value"><?php echo esc_html($aCard['value']); ?></span>
			<span class="cronmon-card-meta"><?php echo esc_html($aCard['meta']); ?></span>
			<span class="cronmon-badge cronmon-severity-<?php echo esc_attr($aCard['severity']); ?>"><?php echo esc_html($aCard['severity']); ?></span>
		</div>
	<?php endforeach; ?>
</div>

<div class="cronmon-admin-page">

	<h2 class="cronmon-first-heading"><?php esc_html_e('What to do, in order', 'mcron-monitor'); ?></h2>

	<ul class="cronmon-todo">
		<?php
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the loop variable is method-scoped.
		foreach($aReport['findings'] as $aFinding): ?>
			<li class="cronmon-todo-<?php echo esc_attr($aFinding['status']); ?>">
				<span class="cronmon-mark" title="<?php echo esc_attr($aMarks[$aFinding['status']][1]); ?>">
					<span class="screen-reader-text"><?php echo esc_html($aMarks[$aFinding['status']][1]); ?></span>
					<?php
					// The mark is one of four literals written in $aMarks above, two of them HTML
					// entities. Nothing from the request or the database reaches this line.
					echo wp_kses($aMarks[$aFinding['status']][0], array());
					?>
				</span>
				<span class="cronmon-todo-body">
					<strong><?php echo esc_html($aFinding['title']); ?></strong>
					<span class="cronmon-todo-why"><?php echo esc_html($aFinding['why']); ?></span>

					<?php if($bShowPaths && $aFinding['commands']): ?>
						<ul class="cronmon-copy-list">
							<?php
							// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: see above; this is the inner loop of a method-scoped foreach.
							foreach($aFinding['commands'] as $sCommand): ?>
								<li>
									<code><?php echo esc_html($sCommand); ?></code>
									<button type="button" class="button button-small cronmon-copy" data-clipboard-text="<?php echo esc_attr($sCommand); ?>"><?php esc_html_e('Copy', 'mcron-monitor'); ?></button>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<?php if($aFinding['actions']): ?>
						<span class="cronmon-todo-actions">
							<?php
							// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: see above; this is the inner loop of a method-scoped foreach.
							foreach($aFinding['actions'] as $aAction): ?>
								<a class="button button-small" href="<?php echo esc_url($aAction['url']); ?>"><?php echo esc_html($aAction['label']); ?></a>
							<?php endforeach; ?>
						</span>
					<?php endif; ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>

	<h2><?php esc_html_e('Who is using the cron budget', 'mcron-monitor'); ?></h2>

	<?php if(!CRONMON_Boot::recording()): ?>
		<p><?php esc_html_e('Run recording is off. Nothing new is being measured, so this is the history recorded up to the moment it was switched off - and it empties as those seven days pass. The switch is on the Run History screen.', 'mcron-monitor'); ?></p>
	<?php endif; ?>

	<?php if(!$aBlameCards): ?>
		<p><?php esc_html_e('Not enough recorded history yet to attribute cron time to a plugin.', 'mcron-monitor'); ?></p>
	<?php else: ?>
		<ul class="cronmon-blame">
			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the loop variable is method-scoped.
			foreach($aBlameCards as $aOwner): ?>
				<li>
					<strong><?php echo esc_html($aOwner['owner']); ?></strong>
					&mdash;
					<?php
					// _n() rather than a fixed plural: "1 runs · 1 fatals" is exactly what
					// wordpress.org's i18n check looks for. Two independent counts cannot share one
					// _n(), so each gets its own phrase and the sentence takes them as strings. The
					// plural choice needs the raw integer, which is why $aBlameCards carries
					// runs_raw and fatals_raw beside the localised strings - this file still
					// computes nothing, it only picks which translation to print.
					echo esc_html(sprintf(
						/* translators: 1: percentage of recorded cron time, 2: run count phrase, e.g. "3 runs", 3: fatal count phrase, e.g. "1 fatal". */
						__('%1$s%% of cron time · %2$s · %3$s (7 days)', 'mcron-monitor'),
						$aOwner['percent'],
						/* translators: %s: number of runs. */
						sprintf(_n('%s run', '%s runs', $aOwner['runs_raw'], 'mcron-monitor'), $aOwner['runs']),
						/* translators: %s: number of runs that ended in a fatal. */
						sprintf(_n('%s fatal', '%s fatals', $aOwner['fatals_raw'], 'mcron-monitor'), $aOwner['fatals'])
					));
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h2><?php esc_html_e('Can this site reach its own wp-cron.php?', 'mcron-monitor'); ?></h2>

	<?php if('' !== $aSpawn['note']): ?>
		<?php
		// A note means no probe applies to this site at all - a cron runner plugin owns the
		// spawning, or DISABLE_WP_CRON or ALTERNATE_WP_CRON is set. Informational, never a fault,
		// and no "Check again" button: there is nothing here to check.
		?>
		<p><?php echo esc_html($aSpawn['note']); ?></p>
	<?php else: ?>
		<?php if($aSpawn['ok']): ?>
			<p>
				<?php
				/* translators: %d: the HTTP response code wp-cron.php returned. */
				echo esc_html(sprintf(__('Yes. wp-cron.php answered %d, so cron can be spawned by site traffic.', 'mcron-monitor'), (int) $aSpawn['code']));
				?>
			</p>
		<?php else: ?>
			<div class="notice notice-error inline">
				<p><strong><?php echo esc_html($aSpawn['reason']); ?></strong></p>

				<?php if(0 !== (int) $aSpawn['code']): ?>
					<p class="description">
						<?php
						// The cause first, the code second. A status code is what the other plugins
						// in this category print instead of an answer; it is evidence here, not the
						// finding. When no response arrived there is no code, and the cause above
						// has already said the site could not reach itself.
						/* translators: %d: the HTTP response code the probe received. */
						echo esc_html(sprintf(__('The response code was %d.', 'mcron-monitor'), (int) $aSpawn['code']));
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<p>
			<a class="button" href="<?php echo esc_url($sSpawnCheck); ?>"><?php esc_html_e('Check again', 'mcron-monitor'); ?></a>
			<span class="description"><?php esc_html_e('The answer is cached for an hour. Check again after changing a firewall, a security plugin or a server rule, rather than waiting the hour out.', 'mcron-monitor'); ?></span>
		</p>
	<?php endif; ?>

	<h2><?php esc_html_e('All the readings', 'mcron-monitor'); ?></h2>
	<p class="description"><?php esc_html_e('Every number the findings above were drawn from. A ranking nobody can check is a ranking nobody should trust.', 'mcron-monitor'); ?></p>

	<details class="cronmon-readings">
		<summary><?php esc_html_e('Show the raw facts', 'mcron-monitor'); ?></summary>

		<h3><?php esc_html_e('The cron option', 'mcron-monitor'); ?></h3>

		<table class="widefat striped cronmon-facts">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e('Serialised size', 'mcron-monitor'); ?></th>
					<td>
						<strong><?php echo esc_html(size_format((int) $aHealth['bytes'])); ?></strong>
						<span class="cronmon-badge cronmon-severity-<?php echo esc_attr($aHealth['severity']); ?>"><?php echo esc_html($aHealth['severity']); ?></span>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Scheduled events', 'mcron-monitor'); ?></th>
					<td><?php echo esc_html(number_format_i18n((int) $aHealth['events'])); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Autoloaded', 'mcron-monitor'); ?></th>
					<td><?php echo esc_html($aHealth['autoloaded'] ? __('Yes - read on every single request', 'mcron-monitor') : __('No', 'mcron-monitor')); ?></td>
				</tr>
			</tbody>
		</table>

		<p class="description cronmon-argument">
			<?php esc_html_e('The cron option is autoloaded on every single request. WordPress 6.6 added a size limit for autoloaded options (wp_max_autoloaded_option_size, default 150,000 bytes) - but it can never apply to this one, because _set_cron_array() passes a literal true for the autoload argument and wp_determine_option_autoload_value() returns "on" from is_bool($autoload) before the filter that check hangs off ever runs. This is the one autoloaded option core never size-checks.', 'mcron-monitor'); ?>
		</p>

		<h3><?php esc_html_e('The configuration', 'mcron-monitor'); ?></h3>

		<table class="widefat striped cronmon-facts">
			<tbody>
				<tr>
					<th scope="row">WP_CRON_LOCK_TIMEOUT</th>
					<td>
						<?php
						/* translators: %d: the lock timeout in seconds. */
						echo esc_html(sprintf(_n('%d second', '%d seconds', $iLockTimeout, 'mcron-monitor'), $iLockTimeout));
						?>
						<?php
						// Core defines WP_CRON_LOCK_TIMEOUT itself when wp-config.php does not, so
						// defined() is always true here and says nothing. The value is what tells the
						// reader whether somebody changed it.
						?>
						<span class="description"><?php echo esc_html(60 === $iLockTimeout ? __('the core default', 'mcron-monitor') : __('changed from the core default of 60 seconds', 'mcron-monitor')); ?></span>
					</td>
				</tr>
				<tr>
					<th scope="row">DISABLE_WP_CRON</th>
					<td><?php echo esc_html($bDisableCron ? __('true - cron is not spawned by site traffic', 'mcron-monitor') : __('false', 'mcron-monitor')); ?></td>
				</tr>
				<tr>
					<th scope="row">ALTERNATE_WP_CRON</th>
					<td><?php echo esc_html($bAlternate ? __('true', 'mcron-monitor') : __('false', 'mcron-monitor')); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Last observed runner', 'mcron-monitor'); ?></th>
					<td><?php echo esc_html($aRunnerLabels[$sRunner] ?? $aRunnerLabels['normal']); ?></td>
				</tr>
				<tr>
					<th scope="row">wp-config.php</th>
					<td>
						<?php if(!$bShowPaths): ?>
							<?php esc_html_e('Shown to network administrators only.', 'mcron-monitor'); ?>
						<?php elseif('' === $sConfigPath): ?>
							<?php esc_html_e('Not found in either standard location.', 'mcron-monitor'); ?>
						<?php else: ?>
							<code><?php echo esc_html($sConfigPath); ?></code>
							<span class="description"><?php echo esc_html($bConfigWrite ? __('writable - edit it yourself; this plugin never writes to it', 'mcron-monitor') : __('not writable by the web server', 'mcron-monitor')); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>

		<h3><?php esc_html_e('Running cron from the system scheduler', 'mcron-monitor'); ?></h3>
		<p class="description">
			<?php if($bShowPaths): ?>
				<?php esc_html_e('Turning off the traffic-driven spawn and running cron from a real scheduler is the single change that makes cron timing predictable. Add the define to wp-config.php yourself, then add one of the two lines below to your crontab.', 'mcron-monitor'); ?>
			<?php else: ?>
				<?php esc_html_e('Turning off the traffic-driven spawn and running cron from a real scheduler is the single change that makes cron timing predictable. A network administrator can make it; the lines to add are shown to them here.', 'mcron-monitor'); ?>
			<?php endif; ?>
		</p>

		<?php if($bShowPaths): ?>
		<ul class="cronmon-copy-list">
			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the loop variable is method-scoped.
			foreach($aCommands as $sCommand): ?>
				<li>
					<code><?php echo esc_html($sCommand); ?></code>
					<button type="button" class="button cronmon-copy" data-clipboard-text="<?php echo esc_attr($sCommand); ?>"><?php esc_html_e('Copy', 'mcron-monitor'); ?></button>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>

		<?php
		// No id here any more. The Run History screen links a starved run to #cronmon-starvation,
		// and an anchor inside a closed <details> is an anchor the browser cannot scroll to - so
		// the id lives on the Starvation card at the top of this screen instead.
		?>
		<h3><?php esc_html_e('Starvation', 'mcron-monitor'); ?></h3>

		<?php if(null === $aStarvation['culprit']): ?>
			<p><?php esc_html_e('No recorded cron request has held the lock past WP_CRON_LOCK_TIMEOUT. Nothing has been starved.', 'mcron-monitor'); ?></p>
		<?php else: ?>
			<p class="cronmon-starvation-sentence">
				<?php
				echo esc_html(sprintf(
					/* translators: 1: hook name, 2: how long it ran, in seconds, 3: WP_CRON_LOCK_TIMEOUT in seconds. */
					__('%1$s ran %2$ss, over WP_CRON_LOCK_TIMEOUT (%3$ss).', 'mcron-monitor'),
					(string) $aStarvation['culprit']['hook'],
					number_format_i18n((float) $aStarvation['culprit']['duration'], 1),
					number_format_i18n($iLockTimeout)
				));
				?>

				<?php if($iBehind > 0): ?>
					<?php
					/* translators: %d: number of events that were still queued behind the slow one. */
					echo esc_html(sprintf(_n('%d event behind it was left for the next cron process.', '%d events behind it were left for the next cron process.', $iBehind, 'mcron-monitor'), $iBehind));
					?>
				<?php endif; ?>

				<?php if(null !== $aStarvation['handover_delay']): ?>
					<?php
					/* translators: %s: seconds between the two cron lock keys. */
					echo esc_html(sprintf(__('The next cron process took over %ss later.', 'mcron-monitor'), number_format_i18n((float) $aStarvation['handover_delay'], 1)));
					?>
				<?php else: ?>
					<?php esc_html_e('No later cron process has taken the lock yet, so how long the handover takes is not known - on a low-traffic site, or one with DISABLE_WP_CRON and no system scheduler, that delay is real and open-ended.', 'mcron-monitor'); ?>
				<?php endif; ?>

				<?php if((int) $aStarvation['unrun'] > 0): ?>
					<?php
					/* translators: %d: number of starved events with no later run recorded. */
					echo esc_html(sprintf(_n('%d has not run since.', '%d have not run since.', (int) $aStarvation['unrun'], 'mcron-monitor'), (int) $aStarvation['unrun']));
					?>
				<?php endif; ?>
			</p>
			<p class="description">
				<?php esc_html_e('Left for the next process, not lost: core unschedules one event at a time, so the events behind the slow one are still in the cron option and the process that takes over the lock normally runs them.', 'mcron-monitor'); ?>
			</p>
		<?php endif; ?>

		<h3><?php esc_html_e('Recurring events that disappeared', 'mcron-monitor'); ?></h3>

		<?php if(!$aRemoved): ?>
			<p><?php esc_html_e('None since tracking began. A recurring event that vanishes usually means the plugin that owned it was deactivated - or that it stopped rescheduling itself, which is how a job silently stops running.', 'mcron-monitor'); ?></p>
		<?php else: ?>
			<p class="description"><?php esc_html_e('Newest first. Single events are not tracked - they come and go by the hundred on a working site - so everything here was a recurring job.', 'mcron-monitor'); ?></p>
			<table class="widefat striped cronmon-facts">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e('Hook', 'mcron-monitor'); ?></th>
						<th scope="col"><?php esc_html_e('Schedule', 'mcron-monitor'); ?></th>
						<th scope="col"><?php esc_html_e('Disappeared', 'mcron-monitor'); ?></th>
						<th scope="col"><?php esc_html_e('First seen', 'mcron-monitor'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_health_page(), so the loop variable is method-scoped.
					foreach($aRemoved as $aGone): ?>
						<tr>
							<td><code><?php echo esc_html((string) ($aGone['hook'] ?? '')); ?></code></td>
							<td><?php echo esc_html((string) ($aGone['schedule'] ?? '')); ?></td>
							<td><?php echo esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), (int) ($aGone['removed_at'] ?? 0))); ?></td>
							<td><?php echo esc_html(empty($aGone['first_seen']) ? __('before tracking began', 'mcron-monitor') : wp_date(get_option('date_format').' '.get_option('time_format'), (int) $aGone['first_seen'])); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h3><?php esc_html_e('Storage', 'mcron-monitor'); ?></h3>

		<?php if(!$bTablesExist): ?>
			<div class="notice notice-error inline">
				<p><?php esc_html_e('Cron Monitor cannot find its own tables, so nothing is being recorded.', 'mcron-monitor'); ?></p>
			</div>
		<?php else: ?>
			<p>
				<?php
				/* translators: %s: number of stored run rows. */
				echo esc_html(sprintf(_n('%s run row stored.', '%s run rows stored.', (int) $iRuns, 'mcron-monitor'), number_format_i18n($iRuns)));
				?>
			</p>
			<p class="description">
				<?php
				echo esc_html(sprintf(
					/* translators: 1: hour count phrase, e.g. "168 hours", 2: day count phrase, e.g. "14 days", 3: row count phrase, e.g. "50,000 rows". */
					__('Successful runs are kept for %1$s, failures for %2$s, and the oldest rows are removed once the table passes %3$s. Change any of those on the Settings tab.', 'mcron-monitor'),
					/* translators: %s: number of hours. */
					sprintf(_n('%s hour', '%s hours', (int) $aSettings['success_hours'], 'mcron-monitor'), number_format_i18n((int) $aSettings['success_hours'])),
					/* translators: %s: number of days. */
					sprintf(_n('%s day', '%s days', (int) $aSettings['failure_days'], 'mcron-monitor'), number_format_i18n((int) $aSettings['failure_days'])),
					/* translators: %s: number of rows. */
					sprintf(_n('%s row', '%s rows', (int) $aSettings['max_rows'], 'mcron-monitor'), number_format_i18n((int) $aSettings['max_rows']))
				));
				?>
			</p>
		<?php endif; ?>
	</details>

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
