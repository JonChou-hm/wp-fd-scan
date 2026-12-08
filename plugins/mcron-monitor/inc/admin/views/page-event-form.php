<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Markup for the add/edit event form.
 *
 * CRONMON_Admin::render_event_form() has already required the capability and built the fields
 * below: $bEditing, $sOriginal, $sHookValue, $sArgsValue, $sWhenValue, $mScheduleV, $aArgsPreview,
 * $sFormError, $bReadOnly and $aRecurrence. Their source differs by path but never their shape - a rejected
 * resubmission shows exactly what the user typed (via a short-lived transient, never the query
 * string), while a plain visit shows what is in the cron option (found and proven to still exist
 * first, in either case).
 *
 * $bReadOnly is true for an event whose hook or arguments would not round-trip through this form
 * unchanged (arguments that are not a JSON list, or a hook or value the parsers refuse). Saving
 * such an event would fail or schedule a different one, so the fields are disabled and the reason
 * is printed above them rather than handing over a form that always fails.
 * Every value printed here is escaped where it is printed rather than beforehand, so the escaping
 * is visible next to the output it protects - that discipline does not change just because a value
 * may now come from a resubmission rather than from the cron option.
 *
 * The datetime field is pre-filled and read back in SITE-LOCAL time throughout, never UTC: that
 * is what a "datetime-local" input means to a browser, and CRONMON_Control::parse_local_datetime()
 * converts the submitted value back to UTC the same way, using the same wp_timezone_string().
 *
 * The .wrap div this sits inside was opened by CRONMON_Functions::print_settings_navigation() and
 * is closed at the bottom of this file.
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
?>
<div class="cronmon-admin-page">

	<h2><?php echo esc_html($bEditing ? __('Edit event', 'mcron-monitor') : __('Add event', 'mcron-monitor')); ?></h2>

	<?php if('' !== $sFormError): ?>
		<div class="notice notice-error inline">
			<p><?php echo esc_html($sFormError); ?></p>
		</div>
	<?php endif; ?>

	<?php if($bReadOnly): ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e('This event cannot be edited here. Its hook name or arguments would not come back through this form unchanged - for example percent-encoded characters, HTML tags or repeated spaces, or arguments that are a named set or objects rather than a plain list - so saving it would schedule a different event from the one stored. The event is shown below as it is stored; delete it and add it again if you need it changed.', 'mcron-monitor'); ?></p>
		</div>
	<?php endif; ?>

	<?php if(!$bReadOnly): ?>
		<p class="description"><?php esc_html_e('Saving redirects to Scheduled Events, where the result is shown as a notice.', 'mcron-monitor'); ?></p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url(admin_url('tools.php?page=cronmon_event')); ?>">
		<?php wp_nonce_field('cronmon_save_event_'.$sOriginal); ?>
		<input type="hidden" name="cronmon_action" value="save_event" />
		<?php // rawurlencode()d so esc_attr() prints the key unchanged; see CRONMON_Admin::sanitize_event_key(), which decodes it (S-01). ?>
		<input type="hidden" name="cronmon_original" value="<?php echo esc_attr(rawurlencode($sOriginal)); ?>" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cronmon-hook"><?php esc_html_e('Hook', 'mcron-monitor'); ?></label></th>
				<td>
					<input type="text" id="cronmon-hook" name="cronmon_hook" value="<?php echo esc_attr($sHookValue); ?>" class="regular-text" maxlength="191" required<?php disabled($bReadOnly); ?> />
					<p class="description"><?php esc_html_e('The action hook WordPress fires at the scheduled time. No spaces, 191 characters or fewer.', 'mcron-monitor'); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cronmon-args"><?php esc_html_e('Arguments', 'mcron-monitor'); ?></label></th>
				<td>
					<textarea id="cronmon-args" name="cronmon_args" class="large-text code" rows="3"<?php disabled($bReadOnly); ?>><?php echo esc_textarea($sArgsValue); ?></textarea>
					<p class="description">
						<?php esc_html_e('A JSON array, for example ["one", 2]. Leave empty for no arguments.', 'mcron-monitor'); ?>
						<?php if($aArgsPreview): ?>
							<br />
							<?php
							echo esc_html(sprintf(
								/* translators: %s: a preview of the arguments currently stored for this event. */
								__('Currently: %s', 'mcron-monitor'),
								CRONMON_Functions::args_preview($aArgsPreview)
							));
							?>
						<?php endif; ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cronmon-when"><?php esc_html_e('Date and time', 'mcron-monitor'); ?></label></th>
				<td>
					<input type="datetime-local" id="cronmon-when" name="cronmon_when" value="<?php echo esc_attr($sWhenValue); ?>" required<?php disabled($bReadOnly); ?> />
					<p class="description">
						<?php echo esc_html(sprintf(
							/* translators: %s: the site timezone, e.g. Europe/Copenhagen. */
							__('site time, %s. A time in the past is allowed - the event runs at the next cron spawn.', 'mcron-monitor'),
							wp_timezone_string()
						)); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cronmon-recurrence"><?php esc_html_e('Recurrence', 'mcron-monitor'); ?></label></th>
				<td>
					<select id="cronmon-recurrence" name="cronmon_recurrence"<?php disabled($bReadOnly); ?>>
						<option value="<?php echo esc_attr(CRONMON_Control::ONCE); ?>" <?php selected($mScheduleV, CRONMON_Control::ONCE); ?>><?php esc_html_e('One time', 'mcron-monitor'); ?></option>
						<?php
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_event_form(), so the loop variable is method-scoped.
						foreach($aRecurrence as $sScheduleKey => $aSchedule): ?>
							<option value="<?php echo esc_attr($sScheduleKey); ?>" <?php selected($mScheduleV, $sScheduleKey); ?>><?php echo esc_html($aSchedule['registered'] ? $aSchedule['display'] : sprintf(
								/* translators: %s: a schedule key that is no longer registered on this site. */
								__('%s (not registered)', 'mcron-monitor'),
								$aSchedule['display']
							)); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
		</table>

		<p>
			<?php if(!$bReadOnly): ?>
				<button type="submit" class="button button-primary"><?php echo esc_html($bEditing ? __('Save changes', 'mcron-monitor') : __('Add event', 'mcron-monitor')); ?></button>
			<?php endif; ?>
			<a class="button-link" href="<?php echo esc_url(admin_url('tools.php?page=cronmon_events')); ?>"><?php echo esc_html($bReadOnly ? __('Back to Scheduled Events', 'mcron-monitor') : __('Cancel', 'mcron-monitor')); ?></a>
		</p>
	</form>

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
