<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Markup for the Run History screen.
 *
 * CRONMON_Admin::render_runs_page() has already prepared $oTable and built $aNotice and
 * $bTablesExist. The whole table is wrapped in a GET form so that the search box, the status
 * filter and the date range travel in the query string - which is also what makes the export
 * link "the current filtered view" rather than "everything". The export link itself is printed
 * by CRONMON_Runs_Table::extra_tablenav(), beside the filters it inherits.
 *
 * The .wrap div was opened by CRONMON_Functions::print_settings_navigation().
 *
 * @package Cron_Monitor
 */
?>
<div class="cronmon-admin-page">

	<?php if(!$bTablesExist): ?>
		<div class="notice notice-error">
			<p><?php esc_html_e('Cron Monitor cannot find its own tables, so there is no run history to show. Deactivate and reactivate the plugin; if they still do not appear, the database user is not allowed to create tables.', 'mcron-monitor'); ?></p>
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

	<?php if($bTablesExist && '' !== $oTable->filter_notice()): ?>
		<div class="notice notice-warning">
			<p><?php echo esc_html($oTable->filter_notice()); ?></p>
		</div>
	<?php endif; ?>

	<?php if($bTablesExist && $oTable->has_fatal()): ?>
		<div class="notice notice-warning">
			<p><?php esc_html_e('WordPress does not notify anyone when a cron callback fatals - Recovery Mode only covers admin and login requests. Nothing on this page was emailed to anyone; the webhook on the Settings screen is the only way to hear about these as they happen.', 'mcron-monitor'); ?></p>
		</div>
	<?php endif; ?>

	<?php
	// The switch sits above the pills because it decides whether the numbers in them can grow at
	// all: reading "Fatal 0" means one thing while recording is on and nothing at all while it is
	// off. Auto-submitted by admin.js on change, with the button as the no-JS path.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- not a global: this file is included from inside CRONMON_Admin::render_runs_page(), so the variable is method-scoped.
	$bRecording = !empty(CRONMON_Settings::get('recording_enabled'));
	?>
	<form method="post" class="cronmon-recording" action="<?php echo esc_url(admin_url('tools.php?page=cronmon_runs')); ?>">
		<?php wp_nonce_field('cronmon_toggle_recording'); ?>
		<input type="hidden" name="cronmon_action" value="toggle_recording" />

		<label class="cronmon-switch">
			<input type="checkbox" name="cronmon_recording_enabled" value="1" <?php checked($bRecording); ?> />
			<span class="cronmon-switch-track" aria-hidden="true"><span class="cronmon-switch-knob"></span></span>
			<span class="cronmon-switch-label"><?php esc_html_e('Record run history', 'mcron-monitor'); ?></span>
		</label>

		<button type="submit" class="button cronmon-switch-submit"><?php esc_html_e('Apply', 'mcron-monitor'); ?></button>

		<p class="description">
			<?php if($bRecording): ?>
				<?php esc_html_e('Every cron callback runs inside a bracket that times it and writes one row. Switching this off removes the bracket, so nothing is measured or stored - and the fatal, killed, drift and starvation alerts stop with it, because all four are raised from inside that bracket. The overdue alert, the Scheduled Events screen and Cron Health read the schedule instead and keep working.', 'mcron-monitor'); ?>
			<?php else: ?>
				<?php esc_html_e('Recording is off: no new runs are being measured or stored, and the fatal, killed, drift and starvation alerts are off with it. Rows already recorded stay until retention removes them. The overdue alert, the Scheduled Events screen and Cron Health read the schedule instead and are unaffected.', 'mcron-monitor'); ?>
			<?php endif; ?>
		</p>
	</form>

	<?php if($bTablesExist): ?>
		<?php $oTable->print_status_pills(); ?>
		<?php $oTable->print_range_links(); ?>

		<form method="get">
			<input type="hidden" name="page" value="cronmon_runs" />
			<?php
			$oTable->search_box(__('Search hooks', 'mcron-monitor'), 'cronmon-runs-search');
			$oTable->display();
			?>
		</form>
	<?php endif; ?>

</div>
</div><!-- .wrap opened by print_settings_navigation() -->
