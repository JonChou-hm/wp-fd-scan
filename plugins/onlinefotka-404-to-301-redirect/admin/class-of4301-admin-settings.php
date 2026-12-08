<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin_Settings {

	public static function render(): void {
		if ( isset( $_POST['of4301_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['of4301_settings_nonce'] ) ), 'of4301_save_settings' ) ) {
			self::save();
			echo '<div class="of4301-notice of4301-notice--success"><p>' . esc_html__( 'Settings saved successfully.', 'onlinefotka-404-to-301-redirect' ) . '</p></div>';
		}
		include OF4301_PATH . 'admin/views/settings.php';
	}

	private static function save(): void {
		$fields = [
			'of4301_redirect_enabled'    => 'checkbox',
			'of4301_redirect_type'       => 'select',
			'of4301_redirect_target'     => 'url',
			'of4301_log_enabled'         => 'checkbox',
			'of4301_log_retention_days'  => 'int',
			'of4301_log_skip_bots'       => 'checkbox',
			'of4301_email_enabled'       => 'checkbox',
			'of4301_email_address'       => 'email',
			'of4301_email_threshold'     => 'int',
			'of4301_email_cooldown'      => 'int',
			'of4301_email_digest'        => 'select',
			'of4301_wc_auto_redirect'    => 'checkbox',
			'of4301_wc_skip_ajax'        => 'checkbox',
			'of4301_wc_skip_rest'        => 'checkbox',
			'of4301_exclude_paths'       => 'textarea',
			'of4301_ignore_query'        => 'checkbox',
			'of4301_wc_variant_redirect'  => 'checkbox',
			'of4301_ip_blacklist'         => 'textarea',
			'of4301_delete_on_uninstall'  => 'checkbox',
		];

		foreach ( $fields as $key => $type ) {
			switch ( $type ) {
				case 'checkbox':
					update_option( $key, empty( $_POST[ $key ] ) ? '0' : '1' );
					break;
				case 'int':
					update_option( $key, absint( $_POST[ $key ] ?? 0 ) );
					break;
				case 'url':
					update_option( $key, esc_url_raw( wp_unslash( $_POST[ $key ] ?? '' ) ) );
					break;
				case 'email':
					update_option( $key, sanitize_email( $_POST[ $key ] ?? '' ) );
					break;
				case 'textarea':
					update_option( $key, sanitize_textarea_field( wp_unslash( $_POST[ $key ] ?? '' ) ) );
					break;
				case 'select':
					update_option( $key, sanitize_key( $_POST[ $key ] ?? '' ) );
					break;
			}
		}

		// Reschedule digest cron if needed.
		$digest = get_option( 'of4301_email_digest', 'none' );
		wp_clear_scheduled_hook( 'of4301_digest_email' );
		if ( $digest !== 'none' ) {
			$recurrence = $digest === 'weekly' ? 'weekly' : 'daily';
			wp_schedule_event( time(), $recurrence, 'of4301_digest_email' );
		}
	}
}
