<?php
/** Settings page. @package USERLOGS */
?>
<div class="wrap" id="userlogs-settings-wrap">
	<h1>User Logs Settings</h1>
	<h2 class="nav-tab-wrapper">
		<a class="nav-tab nav-tab-active" href="<?php echo esc_url( admin_url( 'admin.php?page=userlogs_settings' ) ); ?>">Settings</a>
		<a class="nav-tab" href="<?php echo esc_url( admin_url( 'admin.php?page=userlogs_settings&about=1' ) ); ?>">About</a>
	</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=userlogs_settings' ) ); ?>" class="userlogs-options-form">
		<?php wp_nonce_field( 'userlogs_save_settings' ); ?>
		<table class="form-table"><tbody>
			<tr><th><label for="userlogs_retain_days">Automatic retention</label></th><td><input type="number" min="0" max="36500" id="userlogs_retain_days" name="userlogs_retain_days" value="<?php echo absint( get_option( 'userlogs_retain_days', 30 ) ); ?>"> days <p class="description">Set to 0 to keep logs until manually deleted. The default is 30 days.</p></td></tr>
			<tr><th>IP address collection</th><td><label><input type="checkbox" name="userlogs_store_ip" value="1" <?php checked( get_option( 'userlogs_store_ip', 1 ), 1 ); ?>> Store IP addresses with new events</label></td></tr>
		</tbody></table>
		<p><button class="button button-primary" type="submit" name="userlogs_save_settings" value="1">Save Settings</button></p>
	</form>
	<p><?php echo absint( $expired_count ); ?> existing log records are currently older than the retention period and will be removed during the next daily cleanup.</p>
	<hr>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=userlogs_settings' ) ); ?>" onsubmit="return confirm('Delete all stored logs? This cannot be undone.');">
		<?php wp_nonce_field( 'userlogs_purge_logs' ); ?>
		<button class="button button-secondary" type="submit" name="userlogs_purge_logs" value="1">Delete All Logs</button>
	</form>
</div>
