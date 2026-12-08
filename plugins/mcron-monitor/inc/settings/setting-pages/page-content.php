<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Markup for the Settings screen.
 *
 * $aSettings, $aEstimate and $aSample are already prepared by CRONMON_Settings::render_page()
 * before this file is included. Every value printed here goes through esc_attr() or esc_html() at
 * the point of output rather than being pre-escaped, so a reader can see the escaping next to the
 * value.
 *
 * The panel down the right-hand side is the point of this layout. "Keep successful runs for 168
 * hours" is not a decision anybody can make in the abstract - the same number is four thousand
 * rows on one site and four hundred thousand on another - so the consequences are printed beside
 * the boxes, measured from what this site actually recorded in the last week.
 *
 * @package Cron_Monitor
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$aSettings = isset($aSettings) ? $aSettings : CRONMON_Settings::defaults();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$aEstimate = isset($aEstimate) ? $aEstimate : array();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$aSample = isset($aSample) ? (string) $aSample : '';

// The three switches in the Alerts section decide what starts hidden, so a screen that loads with
// a channel off never flashes the fields it is about to hide. settings-admin.js recomputes exactly
// these four expressions on every change - the rule is written twice on purpose, once for the
// first paint and once for the clicks, and nowhere else.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$bAlerts = !empty($aSettings['alerts_enabled']);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$bWebhook = $bAlerts && !empty($aSettings['webhook_enabled']);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$bEmail = $bAlerts && !empty($aSettings['email_enabled']);

// The throttle and the test button belong to whichever channels are on, so with both off they
// have nothing to throttle and nowhere to send.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$bAnyChannel = $bWebhook || $bEmail;

// The three number boxes sit inside their sentence so a translator can move them; this is the one
// tag and the attributes wp_kses() lets through around them.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
$aNumberInput = array(
	'input' => array(
		'type'     => true,
		'min'      => true,
		'max'      => true,
		'step'     => true,
		'id'       => true,
		'class'    => true,
		'data-key' => true,
		'value'    => true,
		'disabled' => true,
	),
);
?>
<div class="cronmon-columns">

<div class="cronmon-settings-page">

	<h2><?php esc_html_e('Retention', 'mcron-monitor'); ?></h2>
	<p class="description">
		<?php esc_html_e('Successful runs are cheap and numerous; failures are the reason this plugin exists. They are kept for different lengths of time, and a hard row cap bounds the worst case on a busy site.', 'mcron-monitor'); ?>
	</p>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e('Successful runs', 'mcron-monitor'); ?></th>
			<td>
				<label for="cronmon-success-hours">
					<?php
					echo wp_kses(sprintf(
						/* translators: %s: the number box for the hours. */
						esc_html__('Keep successful runs for %s hours', 'mcron-monitor'),
						'<input type="number" min="1" max="8760" step="1" id="cronmon-success-hours" class="cronmon-setting small-text" data-key="success_hours" value="'.esc_attr($aSettings['success_hours']).'" />'
					), $aNumberInput);
					?>
				</label>
				<p class="description"><?php esc_html_e('Default 168 (seven days). Per-event counters survive pruning, so shortening this only shortens the Run History screen.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e('Failed runs', 'mcron-monitor'); ?></th>
			<td>
				<label for="cronmon-failure-days">
					<?php
					echo wp_kses(sprintf(
						/* translators: %s: the number box for the days. */
						esc_html__('Keep failed runs for %s days', 'mcron-monitor'),
						'<input type="number" min="1" max="365" step="1" id="cronmon-failure-days" class="cronmon-setting small-text" data-key="failure_days" value="'.esc_attr($aSettings['failure_days']).'" />'
					), $aNumberInput);
					?>
				</label>
				<p class="description"><?php esc_html_e('Fatals, interrupted runs, starved events and runs that were killed outright. Default 14.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="cronmon-max-rows"><?php esc_html_e('Maximum stored runs', 'mcron-monitor'); ?></label></th>
			<td>
				<input type="number" min="1000" max="5000000" step="1000" id="cronmon-max-rows" class="cronmon-setting regular-text" data-key="max_rows" value="<?php echo esc_attr($aSettings['max_rows']); ?>" />
				<p class="description"><?php esc_html_e('Oldest rows are removed first once this is exceeded. Default 50,000.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e('Alerts', 'mcron-monitor'); ?></h2>
	<p class="description">
		<?php esc_html_e('WordPress does not notify anyone when a cron callback fatals, and nothing at all notices when a scheduled event simply stops running - Recovery Mode only covers admin and login requests. An alert is the only way to hear about either.', 'mcron-monitor'); ?>
	</p>
	<p class="description">
		<?php esc_html_e('This is the only request this plugin ever makes to anyone but your own site. It is off by default, the address is one you supply, and nothing is sent anywhere else, ever. The Cron Health screen and the Site Health test also ask your own wp-cron.php whether it answers - that request goes to your own site address and to no third party. Alert emails go through wp_mail(), which is your site\'s own mail path - this plugin makes no request of its own to send them.', 'mcron-monitor'); ?>
	</p>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e('Send alerts', 'mcron-monitor'); ?></th>
			<td>
				<label class="cronmon-switch">
					<input type="checkbox" id="cronmon-alerts-enabled" class="cronmon-setting" data-key="alerts_enabled" value="1" <?php checked($bAlerts); ?> />
					<span class="cronmon-switch-track" aria-hidden="true"><span class="cronmon-switch-knob"></span></span>
					<span class="cronmon-switch-label"><?php esc_html_e('Alert me when something goes wrong', 'mcron-monitor'); ?></span>
				</label>
				<p class="description"><?php esc_html_e('An alert is sent when a cron event fatals, is killed, drifts badly, starves the events behind it, or when scheduled events have stopped running altogether.', 'mcron-monitor'); ?></p>
				<p class="description"><?php esc_html_e('Warnings and notices are deliberately not alerted on - they are far too frequent, and a channel that cries wolf gets muted.', 'mcron-monitor'); ?></p>
				<p class="description"><?php esc_html_e('The stopped-running check runs from ordinary page requests, because a dead cron runs nothing else. A site that receives no requests at all cannot notice anything; external uptime monitoring, or something polling the REST health route, covers that case.', 'mcron-monitor'); ?></p>

				<?php
				// Said here rather than left for the reader to discover from an alert that never
				// arrives: four of the five events in the label above are raised from inside a
				// recorded run, so the switch on the Run History screen decides whether they can
				// happen at all. The fifth reads the schedule and is unaffected.
				if(!CRONMON_Boot::recording()): ?>
					<p class="description"><strong><?php esc_html_e('Run recording is off, so only the stopped-running alert can fire.', 'mcron-monitor'); ?></strong> <?php esc_html_e('Fatals, killed runs, drift and starvation are all detected inside a recorded run. Switch recording back on from the Run History screen to get those back.', 'mcron-monitor'); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr class="cronmon-alerts-row"<?php echo $bAlerts ? '' : ' hidden'; ?>>
			<th scope="row"><?php esc_html_e('Slack notifications', 'mcron-monitor'); ?></th>
			<td>
				<label class="cronmon-switch">
					<input type="checkbox" id="cronmon-webhook-enabled" class="cronmon-setting" data-key="webhook_enabled" value="1" <?php checked(!empty($aSettings['webhook_enabled'])); ?><?php disabled($bAlerts, false); ?> />
					<span class="cronmon-switch-track" aria-hidden="true"><span class="cronmon-switch-knob"></span></span>
					<span class="cronmon-switch-label"><?php esc_html_e('Send alerts to a webhook', 'mcron-monitor'); ?></span>
				</label>
				<p class="description"><?php esc_html_e('Switched off, nothing is POSTed anywhere whatever the URL below says. The address is kept, so switching this back on restores it.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr class="cronmon-webhook-row"<?php echo $bWebhook ? '' : ' hidden'; ?>>
			<th scope="row"><label for="cronmon-webhook-url"><?php esc_html_e('Webhook URL', 'mcron-monitor'); ?></label></th>
			<td>
				<input type="url" id="cronmon-webhook-url" class="cronmon-setting large-text code" data-key="webhook_url" placeholder="https://hooks.slack.com/services/..." value="<?php echo esc_attr($aSettings['webhook_url']); ?>"<?php disabled($bWebhook, false); ?> />
				<p class="description"><?php esc_html_e('The payload carries both a "text" and a "content" key, so Slack and Discord incoming webhooks both work with no intermediary. n8n, Zapier and Make accept it as-is.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr class="cronmon-alerts-row"<?php echo $bAlerts ? '' : ' hidden'; ?>>
			<th scope="row"><?php esc_html_e('Email notifications', 'mcron-monitor'); ?></th>
			<td>
				<label class="cronmon-switch">
					<input type="checkbox" id="cronmon-email-enabled" class="cronmon-setting" data-key="email_enabled" value="1" <?php checked(!empty($aSettings['email_enabled'])); ?><?php disabled($bAlerts, false); ?> />
					<span class="cronmon-switch-track" aria-hidden="true"><span class="cronmon-switch-knob"></span></span>
					<span class="cronmon-switch-label"><?php esc_html_e('Send alerts by email', 'mcron-monitor'); ?></span>
				</label>
				<p class="description"><?php esc_html_e('Switched off, no alert reaches wp_mail() whatever the address below says. The address is kept, so switching this back on restores it.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr class="cronmon-email-row"<?php echo $bEmail ? '' : ' hidden'; ?>>
			<th scope="row"><label for="cronmon-alert-email"><?php esc_html_e('Email address', 'mcron-monitor'); ?></label></th>
			<td>
				<input type="email" id="cronmon-alert-email" class="cronmon-setting regular-text" data-key="alert_email" value="<?php echo esc_attr($aSettings['alert_email']); ?>"<?php disabled($bEmail, false); ?> />
				<p class="description"><?php esc_html_e('One address, sent through wp_mail() - whatever delivers this site\'s other mail delivers these. Every alert goes to each channel that is switched on and filled in, so either channel can be used alone or both together.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr class="cronmon-channel-row"<?php echo $bAnyChannel ? '' : ' hidden'; ?>>
			<th scope="row"><?php esc_html_e('Test', 'mcron-monitor'); ?></th>
			<td>
				<button type="button" class="button cronmon-send-test-alert"<?php disabled($bAnyChannel, false); ?>><?php esc_html_e('Send test alert', 'mcron-monitor'); ?></button>
				<span class="cronmon-test-result" role="status" aria-live="polite"></span>
				<p class="description"><?php esc_html_e('Sends one sample alert to every saved destination and reports what each one said. It uses the saved values, not what is in the boxes - save first.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
		<tr class="cronmon-channel-row"<?php echo $bAnyChannel ? '' : ' hidden'; ?>>
			<th scope="row"><?php esc_html_e('Throttle', 'mcron-monitor'); ?></th>
			<td>
				<label for="cronmon-throttle-hours">
					<?php
					echo wp_kses(sprintf(
						/* translators: %s: the number box for the hours. */
						esc_html__('At most one alert per hook every %s hours', 'mcron-monitor'),
						'<input type="number" min="1" max="168" step="1" id="cronmon-throttle-hours" class="cronmon-setting small-text" data-key="throttle_hours" value="'.esc_attr($aSettings['throttle_hours']).'"'.disabled($bAnyChannel, false, false).' />'
					), $aNumberInput);
					?>
				</label>
				<p class="description"><?php esc_html_e('An event failing every five minutes should produce one message, not 288. One hour is the shortest window there is, so one incident cannot become a thousand identical messages.', 'mcron-monitor'); ?></p>
			</td>
		</tr>
	</table>

	<?php
	// Hidden rather than disabled while recording is off, because it is not a setting that would
	// take effect later: the Action Scheduler queue writes into the same run history, and the
	// master switch on the Run History screen stops both writers. A dropdown offering to log
	// "every action" into a history that is switched off is an offer this plugin cannot keep.
	if(class_exists('ActionScheduler') && CRONMON_Boot::recording()): ?>
		<h2><?php esc_html_e('Action Scheduler', 'mcron-monitor'); ?></h2>
		<p class="description">
			<?php esc_html_e('Action Scheduler is installed on this site. It runs its own queue alongside WP-Cron, and its failures are invisible to everything above.', 'mcron-monitor'); ?>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cronmon-as-mode"><?php esc_html_e('Record', 'mcron-monitor'); ?></label></th>
				<td>
					<select id="cronmon-as-mode" class="cronmon-setting" data-key="as_mode">
						<option value="off" <?php selected($aSettings['as_mode'], 'off'); ?>><?php esc_html_e('Nothing', 'mcron-monitor'); ?></option>
						<option value="failures" <?php selected($aSettings['as_mode'], 'failures'); ?>><?php esc_html_e('Failures only (recommended)', 'mcron-monitor'); ?></option>
						<option value="all" <?php selected($aSettings['as_mode'], 'all'); ?>><?php esc_html_e('Every action', 'mcron-monitor'); ?></option>
					</select>
					<p class="description"><?php esc_html_e('Failures only writes a row when an action throws or dies, which on a busy store is a handful of rows a day. "Every action" logs every action Action Scheduler runs; a busy store can generate over 100,000 rows per day.', 'mcron-monitor'); ?></p>
				</td>
			</tr>
		</table>
	<?php endif; ?>

	<p class="submit">
		<button type="button" class="button button-primary cronmon-save-settings"><?php esc_html_e('Save Settings', 'mcron-monitor'); ?></button>
		<span class="cronmon-save-result" role="status" aria-live="polite"></span>
	</p>

</div>

<aside class="cronmon-aside">

	<div class="cronmon-panel">
		<h3><?php esc_html_e('At these settings', 'mcron-monitor'); ?></h3>

		<?php if(!CRONMON_Boot::recording()): ?>
			<p class="description"><?php esc_html_e('Run recording is off, so there is nothing arriving to project from. These retention numbers still apply to the rows already stored - they decide when those are removed - but nothing new is being written. The switch is on the Run History screen.', 'mcron-monitor'); ?></p>
		<?php elseif(empty($aEstimate['known'])): ?>
			<p class="description"><?php esc_html_e('Nothing has been recorded yet, so there is nothing to project from. Come back once a few cron events have run and this panel will say what these numbers cost on this site.', 'mcron-monitor'); ?></p>
		<?php else: ?>
			<p class="description">
				<?php
				// Three independent counts cannot share one _n(), so each is its own phrase, as on
				// the Health screen's blame list. The per-day figure can have a decimal, which gettext
				// cannot choose a plural for: a whole figure prints without the ".0" and is counted as
				// itself, and a figure with a decimal is never "1", so it is counted as 2 (the plural,
				// or the form languages with a "few" form use for fractions).
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
				$fPerDay = (float) $aEstimate['per_day'];
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Settings::render_page(), so the variable is method-scoped.
				$bPerDayWhole = floor($fPerDay) === $fPerDay;
				echo esc_html(sprintf(
					/* translators: 1: day count phrase, e.g. "7 days", 2: run count phrase, e.g. "40.5 runs", 3: failure count phrase, e.g. "3 of them failures". */
					__('Measured over the last %1$s: %2$s a day, %3$s.', 'mcron-monitor'),
					/* translators: %s: number of days. */
					sprintf(_n('%s day', '%s days', (int) $aEstimate['days'], 'mcron-monitor'), number_format_i18n((int) $aEstimate['days'])),
					/* translators: %s: average number of runs a day, with one decimal unless it is a whole number. */
					sprintf(_n('%s run', '%s runs', $bPerDayWhole ? (int) $fPerDay : 2, 'mcron-monitor'), number_format_i18n($fPerDay, $bPerDayWhole ? 0 : 1)),
					/* translators: %s: number of failed runs. */
					sprintf(_n('%s of them a failure', '%s of them failures', (int) $aEstimate['failures'], 'mcron-monitor'), number_format_i18n((int) $aEstimate['failures']))
				));
				?>
			</p>

			<div class="cronmon-meter" role="presentation">
				<i style="width:<?php echo esc_attr((string) (int) $aEstimate['percent']); ?>%"></i>
			</div>

			<p>
				<strong>
					<?php
					echo esc_html(sprintf(
						/* translators: %s: projected number of stored rows. */
						_n('About %s row, held steady.', 'About %s rows, held steady.', (int) $aEstimate['rows'], 'mcron-monitor'),
						number_format_i18n((int) $aEstimate['rows'])
					));
					?>
				</strong>
				<span class="description">
					<?php
					echo esc_html(sprintf(
						/* translators: 1: percentage of the row cap, 2: approximate size on disk. */
						__('%1$s%% of the cap, about %2$s on disk.', 'mcron-monitor'),
						number_format_i18n((int) $aEstimate['percent']),
						size_format((int) $aEstimate['bytes'])
					));
					?>
				</span>
			</p>

			<?php if(!empty($aEstimate['capped'])): ?>
				<p class="cronmon-panel-warn">
					<?php esc_html_e('These retention windows want more rows than the cap allows, so the oldest rows will be deleted continuously and the Run History screen will not reach back as far as the settings say. Raise the cap or shorten the windows.', 'mcron-monitor'); ?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<?php // Carries the same class as the URL field, so the sample payload goes and comes back with
	// the switch rather than sitting there describing a POST that cannot happen.
	if('' !== $aSample): ?>
		<div class="cronmon-panel cronmon-webhook-row"<?php echo $bWebhook ? '' : ' hidden'; ?>>
			<h3><?php esc_html_e('What gets POSTed', 'mcron-monitor'); ?></h3>
			<pre class="cronmon-sample"><?php echo esc_html($aSample); ?></pre>
			<p class="description"><?php esc_html_e('One real payload, built by the same code that builds the ones that get sent. The arguments an event carries are never in it - only the md5 core keys them by.', 'mcron-monitor'); ?></p>
		</div>
	<?php endif; ?>

	<?php // Follows the throttle box it explains, so a screen with no channel on shows neither.
	if(!empty($aEstimate['known']) && (int) $aEstimate['failures'] > 0): ?>
		<div class="cronmon-panel cronmon-channel-row"<?php echo $bAnyChannel ? '' : ' hidden'; ?>>
			<h3><?php esc_html_e('What the throttle would have done', 'mcron-monitor'); ?></h3>
			<p>
				<?php
				echo esc_html(sprintf(
					/* translators: 1: failure count phrase, e.g. "The 3 failures", 2: day count phrase, e.g. "7 days", 3: message count phrase, e.g. "2 messages". */
					__('%1$s of the last %2$s would have sent %3$s.', 'mcron-monitor'),
					/* translators: %s: number of failures recorded. */
					sprintf(_n('The %s failure', 'The %s failures', (int) $aEstimate['failures'], 'mcron-monitor'), number_format_i18n((int) $aEstimate['failures'])),
					/* translators: %s: number of days. */
					sprintf(_n('%s day', '%s days', (int) $aEstimate['days'], 'mcron-monitor'), number_format_i18n((int) $aEstimate['days'])),
					/* translators: %s: number of alert messages. */
					sprintf(_n('%s message', '%s messages', (int) $aEstimate['alerts'], 'mcron-monitor'), number_format_i18n((int) $aEstimate['alerts']))
				));
				?>
			</p>
			<p class="description"><?php esc_html_e('Replayed against the failures actually recorded, one window per hook. Saved values below one hour are treated as one hour, because that is the floor the alerter itself applies.', 'mcron-monitor'); ?></p>
		</div>
	<?php endif; ?>

</aside>

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
