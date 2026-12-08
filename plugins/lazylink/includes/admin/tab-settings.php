<?php
/**
 * LazyLink – Settings tab.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lazylink_handle_settings_action() {
	if ( empty( $_POST['lazylink_action'] ) ) {
		return '';
	}

	$action = sanitize_key( $_POST['lazylink_action'] );

	if ( 'run_cleanup_now' === $action ) {
		if ( ! check_admin_referer( 'lazylink_run_cleanup' ) ) {
			wp_die( 'Security check failed.' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized.' );
		}
		$deleted = lazylink_run_cleanup();
		return sprintf( 'Cleanup complete: %d row(s) removed.', $deleted );
	}

	if ( 'save_settings' !== $action ) {
		return '';
	}

	if ( ! check_admin_referer( 'lazylink_save_settings' ) ) {
		wp_die( 'Security check failed.' );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized.' );
	}

	$old_prefix = lazylink_get_prefix();

	$redirect_type  = in_array( (int) ( $_POST['lazylink_redirect_type'] ?? 302 ), array( 301, 302 ), true )
		? (int) $_POST['lazylink_redirect_type']
		: 302;
	$prefix          = sanitize_key( wp_unslash( $_POST['lazylink_prefix'] ?? 'go' ) ) ?: 'go';
	$exclude_admins  = isset( $_POST['lazylink_exclude_admins'] ) ? '1' : '0';
	$default_rel     = sanitize_text_field( wp_unslash( $_POST['lazylink_default_rel'] ?? 'nofollow' ) );
	$default_target  = sanitize_text_field( wp_unslash( $_POST['lazylink_default_target'] ?? '_blank' ) );
	$retention       = max( 1, isset( $_POST['lazylink_retention_months'] ) ? absint( wp_unslash( $_POST['lazylink_retention_months'] ) ) : 3 );
	$prune_daily_too = isset( $_POST['lazylink_prune_daily_too'] ) ? '1' : '0';
	$shortcut_choice = sanitize_text_field( wp_unslash( $_POST['lazylink_shortcut'] ?? '' ) );
	$shortcut        = array_key_exists( $shortcut_choice, lazylink_get_shortcut_choices() ) ? $shortcut_choice : '';

	update_option( 'lazylink_redirect_type', $redirect_type );
	update_option( 'lazylink_prefix', $prefix );
	update_option( 'lazylink_exclude_admins', $exclude_admins );
	update_option( 'lazylink_default_rel', $default_rel );
	update_option( 'lazylink_default_target', $default_target );
	update_option( 'lazylink_retention_months', $retention );
	update_option( 'lazylink_prune_daily_too', $prune_daily_too );
	update_option( 'lazylink_shortcut', $shortcut );

	if ( $old_prefix !== $prefix ) {
		lazylink_register_rewrite_rules();
		flush_rewrite_rules();
	}

	return 'Settings saved.';
}

function lazylink_render_settings_tab() {
	$redirect_type   = get_option( 'lazylink_redirect_type', '302' );
	$prefix          = lazylink_get_prefix();
	$exclude_admins  = get_option( 'lazylink_exclude_admins', '1' );
	$default_rel     = lazylink_get_default_rel();
	$default_target  = lazylink_get_default_target();
	$retention       = lazylink_get_retention_months();
	$prune_daily_too = get_option( 'lazylink_prune_daily_too', '0' );
	$last_cleanup    = get_option( 'lazylink_last_cleanup', '' );
	$shortcut        = lazylink_get_shortcut();
	?>
	<h2 style="margin-top:0;">Settings</h2>

	<form method="post">
		<?php wp_nonce_field( 'lazylink_save_settings' ); ?>
		<input type="hidden" name="lazylink_action" value="save_settings">

		<table class="form-table" style="max-width:600px;">
			<tr>
				<th scope="row">Redirect Type</th>
				<td>
					<label>
						<input type="radio" name="lazylink_redirect_type" value="302"
							<?php checked( '302', (string) $redirect_type ); ?>>
						302 Temporary <span style="color:#888;">(default – better for affiliate links)</span>
					</label><br>
					<label>
						<input type="radio" name="lazylink_redirect_type" value="301"
							<?php checked( '301', (string) $redirect_type ); ?>>
						301 Permanent
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_prefix">Base Slug Prefix</label></th>
				<td>
					<span style="color:#888;"><?php echo esc_html( home_url( '/' ) ); ?></span><input
						type="text" id="lazylink_prefix" name="lazylink_prefix"
						value="<?php echo esc_attr( $prefix ); ?>"
						style="width:100px;"><span style="color:#888;">/{category}/{slug}/</span>
					<p class="description">Default: <code>go</code>. Change to <code>visit</code>, <code>out</code>, etc.
						Saving will automatically flush rewrite rules.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Admin Click Tracking</th>
				<td>
					<label>
						<input type="checkbox" name="lazylink_exclude_admins" value="1"
							<?php checked( '1', $exclude_admins ); ?>>
						Exclude clicks from logged-in administrators
					</label>
					<p class="description">Recommended: keeps stats clean during testing.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_shortcut">Editor Keyboard Shortcut</label></th>
				<td>
					<select id="lazylink_shortcut" name="lazylink_shortcut">
						<?php foreach ( lazylink_get_shortcut_choices() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $shortcut, $value ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">Opens "Insert Affiliate Link" while writing, from a fixed list of combos
						chosen to avoid clashing with Bold/Italic/Link or browser shortcuts.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_default_rel">Default <code>rel</code> attribute</label></th>
				<td>
					<input type="text" id="lazylink_default_rel" name="lazylink_default_rel" class="regular-text"
					       value="<?php echo esc_attr( $default_rel ); ?>">
					<p class="description">Used by the shortcode and <code>&lt;tx&gt;</code> content tag unless overridden.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_default_target">Default <code>target</code> attribute</label></th>
				<td>
					<input type="text" id="lazylink_default_target" name="lazylink_default_target"
					       value="<?php echo esc_attr( $default_target ); ?>" style="width:120px;">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_retention_months">Detailed click-data retention</label></th>
				<td>
					Keep detailed click rows for
					<input type="number" id="lazylink_retention_months" name="lazylink_retention_months" min="1" max="36"
					       value="<?php echo esc_attr( $retention ); ?>" style="width:70px;"> month(s)
					<p class="description">Applies to the raw click log only. Lifetime totals and 7/30/90-day stats are never affected — they come from permanent counters.</p>
					<label>
						<input type="checkbox" name="lazylink_prune_daily_too" value="1" <?php checked( '1', $prune_daily_too ); ?>>
						Also prune daily aggregate rows older than this window
					</label>
					<p class="description">Off by default — daily rows are small (one per link per day) and are what powers longer-range charts.</p>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary">Save Settings</button>
		</p>
	</form>

	<hr>
	<h2>Cleanup</h2>
	<p>
		A daily cron job prunes click data automatically, but you can also run it manually — useful right after
		changing the retention window, or if you suspect WP-Cron isn't firing reliably.
	</p>
	<?php if ( $last_cleanup ) : ?>
		<p style="color:#888;">Last run: <?php echo esc_html( $last_cleanup ); ?></p>
	<?php endif; ?>
	<form method="post" onsubmit="return confirm('Delete detailed click data older than the retention window now?');">
		<?php wp_nonce_field( 'lazylink_run_cleanup' ); ?>
		<input type="hidden" name="lazylink_action" value="run_cleanup_now">
		<button type="submit" class="button">Run cleanup now</button>
	</form>
	<?php
}
