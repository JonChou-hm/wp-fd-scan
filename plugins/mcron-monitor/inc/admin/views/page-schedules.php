<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Markup for the Schedules screen.
 *
 * CRONMON_Admin::render_schedules_page() has already built $aRows - one entry per schedule
 * registered on the site, core's, another plugin's and this plugin's own, keyed by schedule key -
 * and $aNotice. Every value printed here is escaped where it is printed rather than beforehand.
 *
 * The Delete button on this plugin's own rows carries the "cronmon-confirm" class already used
 * for every other destructive action on these screens: admin.js gates it behind a native
 * confirm() before the form submits. The real guard is server side - CRONMON_Admin::
 * handle_delete_schedule() refuses to delete a schedule any event still uses, no matter what the
 * dialog was answered - this is only the "not a one-click action" half of that requirement.
 *
 * The .wrap div this sits inside was opened by CRONMON_Functions::print_settings_navigation()
 * and is closed at the bottom of this file.
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
?>
<div class="cronmon-admin-page">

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

	<p class="description">
		<?php esc_html_e('Every schedule registered on this site - core\'s, another plugin\'s, and this plugin\'s own. Only schedules this plugin created can be deleted.', 'mcron-monitor'); ?>
	</p>

	<div class="cronmon-columns">

	<div class="cronmon-columns-main">

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e('Name', 'mcron-monitor'); ?></th>
				<th scope="col"><?php esc_html_e('Interval (seconds)', 'mcron-monitor'); ?></th>
				<th scope="col"><?php esc_html_e('Display name', 'mcron-monitor'); ?></th>
				<th scope="col"><?php esc_html_e('Events using it', 'mcron-monitor'); ?></th>
				<th scope="col"><?php esc_html_e('Source', 'mcron-monitor'); ?></th>
				<th scope="col"><?php esc_html_e('Actions', 'mcron-monitor'); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if(!$aRows): ?>
				<tr>
					<td colspan="6"><?php esc_html_e('No schedules are registered on this site.', 'mcron-monitor'); ?></td>
				</tr>
			<?php endif; ?>
			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_schedules_page(), so the loop variable is method-scoped.
			foreach($aRows as $aRow): ?>
				<tr>
					<td><code><?php echo esc_html($aRow['key']); ?></code></td>
					<td><?php echo esc_html($aRow['interval']); ?></td>
					<td><?php echo esc_html($aRow['display']); ?></td>
					<td>
						<?php if($aRow['users']): ?>
							<?php echo esc_html(number_format_i18n(count($aRow['users']))); ?>
							<span class="description">(<?php echo esc_html(implode(', ', $aRow['users'])); ?>)</span>
						<?php else: ?>
							0
						<?php endif; ?>
					</td>
					<td><?php echo esc_html($aRow['ours'] ? __('Cron Monitor', 'mcron-monitor') : __('Not created by this plugin', 'mcron-monitor')); ?></td>
					<td>
						<?php if($aRow['ours']): ?>
							<form method="post" action="<?php echo esc_url(admin_url('tools.php?page=cronmon_schedules')); ?>">
								<?php wp_nonce_field('cronmon_delete_schedule_'.$aRow['key']); ?>
								<input type="hidden" name="cronmon_action" value="delete_schedule" />
								<input type="hidden" name="cronmon_schedule_key" value="<?php echo esc_attr($aRow['key']); ?>" />
								<button
									type="submit"
									class="button-link-delete cronmon-confirm"
									data-confirm="<?php
										echo esc_attr($aRow['users']
											? sprintf(
												/* translators: %s: comma-separated list of hook names still using this schedule. */
												__('%s still use this schedule. Deleting it will be refused until those events are removed or rescheduled - continue anyway?', 'mcron-monitor'),
												implode(', ', $aRow['users'])
											)
											: __('Delete this schedule? This cannot be undone.', 'mcron-monitor'));
									?>"
								><?php esc_html_e('Delete', 'mcron-monitor'); ?></button>
							</form>
						<?php else: ?>
							&#8212;
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	</div><!-- .cronmon-columns-main -->

	<aside class="cronmon-aside">

	<div class="cronmon-panel">

		<h2><?php esc_html_e('Add a custom schedule', 'mcron-monitor'); ?></h2>
		<p class="description">
			<?php
			echo esc_html(sprintf(
				/* translators: %s: minimum interval in seconds. */
				__('Minimum interval: %s seconds. A schedule shorter than that cannot fire at its stated interval - WP-Cron only runs on a real page request, and nothing on this site can trigger one faster.', 'mcron-monitor'),
				number_format_i18n(CRONMON_Schedules::MIN_INTERVAL)
			));
			?>
		</p>

		<form method="post" action="<?php echo esc_url(admin_url('tools.php?page=cronmon_schedules')); ?>">
			<?php wp_nonce_field('cronmon_add_schedule'); ?>
			<input type="hidden" name="cronmon_action" value="add_schedule" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cronmon-schedule-name"><?php esc_html_e('Name', 'mcron-monitor'); ?></label></th>
					<td>
						<input type="text" id="cronmon-schedule-name" name="cronmon_schedule_name" class="regular-text" required />
						<p class="description"><?php esc_html_e('A unique key for this schedule, for example "every_five_minutes". Must not be digits alone, and must not match a schedule already registered on this site.', 'mcron-monitor'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cronmon-schedule-interval"><?php esc_html_e('Interval (seconds)', 'mcron-monitor'); ?></label></th>
					<td>
						<input type="number" id="cronmon-schedule-interval" name="cronmon_schedule_interval" min="<?php echo esc_attr((string) CRONMON_Schedules::MIN_INTERVAL); ?>" max="<?php echo esc_attr((string) CRONMON_Schedules::MAX_INTERVAL); ?>" step="1" required />
						<p class="description">
							<?php
							echo esc_html(sprintf(
								/* translators: 1: minimum interval in seconds, 2: maximum interval in seconds. */
								__('From %1$s to %2$s seconds (366 days) - see above.', 'mcron-monitor'),
								number_format_i18n(CRONMON_Schedules::MIN_INTERVAL),
								number_format_i18n(CRONMON_Schedules::MAX_INTERVAL)
							));
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cronmon-schedule-display"><?php esc_html_e('Display name', 'mcron-monitor'); ?></label></th>
					<td>
						<input type="text" id="cronmon-schedule-display" name="cronmon_schedule_display" class="regular-text" maxlength="<?php echo esc_attr((string) CRONMON_Schedules::MAX_DISPLAY_LENGTH); ?>" />
						<p class="description"><?php esc_html_e('Shown in the recurrence list wherever an event is scheduled. Left empty, the name above is used.', 'mcron-monitor'); ?></p>
					</td>
				</tr>
			</table>

			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e('Add schedule', 'mcron-monitor'); ?></button>
			</p>
		</form>

	</div>

	</aside>

	</div><!-- .cronmon-columns -->

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
