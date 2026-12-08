<?php
/**
 * WooCommerce > Google Sheets: setup and log. The Pro version adds its own sections.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen and handlers.
 */
class AdminPage {

	const PAGE = 'otgs-sheets';

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		foreach ( array( 'save', 'test', 'regenerate', 'clear_log' ) as $handler ) {
			add_action( 'admin_post_otgs_' . $handler, array( $this, 'handle_' . $handler ) );
		}
	}

	/**
	 * Submenu.
	 */
	public function menu() {
		add_submenu_page( 'woocommerce', __( 'Google Sheets', 'app-wizards-order-sync' ), __( 'Google Sheets', 'app-wizards-order-sync' ), 'manage_woocommerce', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Copy button script.
	 *
	 * @param string $hook Hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_script( 'otgs-setup', OTGS_URL . 'assets/js/setup.js', array(), OTGS_VERSION, true );
		wp_localize_script(
			'otgs-setup',
			'otgsSetup',
			array(
				'copied' => __( 'Copied', 'app-wizards-order-sync' ),
			)
		);
	}

	/**
	 * URL.
	 *
	 * @param array $args Args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Gate.
	 */
	public static function gate() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'app-wizards-order-sync' ) );
		}
	}

	/**
	 * Redirect with a notice stored per user.
	 *
	 * @param string $type    success|error|warning.
	 * @param string $message Text.
	 * @param string $anchor  Section anchor.
	 */
	public static function back( $type, $message, $anchor = '' ) {
		set_transient( 'otgs_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 60 );
		wp_safe_redirect( self::url() . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/**
	 * Statuses offered for triggers and backfill (everything but checkout drafts).
	 *
	 * @return array slug => label.
	 */
	public static function statuses() {
		$out = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			if ( 'wc-checkout-draft' !== $key ) {
				$out[ substr( $key, 3 ) ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Output.
	 */
	public function render() {
		echo '<div class="wrap otgs-screen"><h1 class="wp-heading-inline">' . esc_html__( 'Orders to Google Sheets', 'app-wizards-order-sync' ) . '</h1><hr class="wp-header-end">';
		$notice = get_transient( 'otgs_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'otgs_notice_' . get_current_user_id() );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}

		// Status card.
		if ( Connection::connected() ) {
			$test = wp_nonce_url( admin_url( 'admin-post.php?action=otgs_test' ), 'otgs_test' );
			$waiting = count( Sync::waiting() );
			if ( $waiting ) {
				/* translators: %d: number of orders */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%d order could not be sent to the sheet yet. It goes out with the next order that is sent, or when you click Test connection.', '%d orders could not be sent to the sheet yet. They go out with the next order that is sent, or when you click Test connection.', $waiting, 'app-wizards-order-sync' ), $waiting ) ) . '</p></div>';
			}
			/* translators: %s: sheet tab name */
			echo '<div class="otgs-card otgs-card--ok"><p><strong>' . esc_html__( 'Connected', 'app-wizards-order-sync' ) . '</strong> &middot; ' . esc_html( sprintf( __( 'Orders go to the "%s" tab.', 'app-wizards-order-sync' ), Connection::sheet() ) ) . ' <a class="button button-small" href="' . esc_url( $test ) . '">' . esc_html__( 'Test connection', 'app-wizards-order-sync' ) . '</a></p></div>';
		} else {
			echo '<div class="otgs-card"><p><strong>' . esc_html__( 'Not connected yet.', 'app-wizards-order-sync' ) . '</strong> ' . esc_html__( 'Two steps, about two minutes, no Google Cloud project needed.', 'app-wizards-order-sync' ) . '</p></div>';
		}

		// Step 1.
		echo '<h2 id="otgs-step1">' . esc_html__( 'Step 1: Add the script to your sheet', 'app-wizards-order-sync' ) . '</h2><ol class="otgs-steps">';
		echo '<li>' . esc_html__( 'Open or create a Google Sheet, then choose Extensions > Apps Script.', 'app-wizards-order-sync' ) . '</li>';
		echo '<li>' . esc_html__( 'Delete everything in the editor, paste the script below, and click Save.', 'app-wizards-order-sync' ) . '</li>';
		echo '<li>' . esc_html__( 'Click Deploy > New deployment, choose type "Web app", set "Execute as" to Me and "Who has access" to Anyone, then Deploy and allow access.', 'app-wizards-order-sync' ) . '</li>';
		echo '<li>' . esc_html__( 'Copy the Web app URL that ends in /exec.', 'app-wizards-order-sync' ) . '</li></ol>';
		echo '<p><button type="button" class="button otgs-copy" data-target="otgs-script">' . esc_html__( 'Copy script', 'app-wizards-order-sync' ) . '</button> <span class="description">' . esc_html__( 'The script contains a secret only your store knows. Do not share it.', 'app-wizards-order-sync' ) . '</span></p>';
		echo '<textarea id="otgs-script" class="large-text code otgs-script" rows="8" readonly>' . esc_textarea( Connection::script() ) . '</textarea>';

		// Step 2.
		$statuses = self::statuses();
		$triggers = Sync::trigger_statuses();
		?>
		<h2 id="otgs-step2"><?php esc_html_e( 'Step 2: Connect', 'app-wizards-order-sync' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="otgs-form">
			<input type="hidden" name="action" value="otgs_save" />
			<?php wp_nonce_field( 'otgs_save' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="otgs-url"><?php esc_html_e( 'Web app URL', 'app-wizards-order-sync' ); ?></label></th>
					<td><input type="text" id="otgs-url" name="webapp_url" class="large-text code" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( Connection::masked_url() ); ?>" placeholder="https://script.google.com/macros/s/…/exec" /></td></tr>
				<tr><th scope="row"><label for="otgs-sheet"><?php esc_html_e( 'Sheet tab', 'app-wizards-order-sync' ); ?></label></th>
					<td><input type="text" id="otgs-sheet" name="sheet_name" maxlength="90" value="<?php echo esc_attr( Connection::sheet() ); ?>" />
					<p class="description"><?php esc_html_e( 'Created automatically if it does not exist.', 'app-wizards-order-sync' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Add orders when they become', 'app-wizards-order-sync' ); ?></th>
					<td><fieldset class="otgs-statuses">
					<?php foreach ( $statuses as $slug => $label ) : ?>
						<label><input type="checkbox" name="trigger_statuses[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $triggers, true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Once an order is on the sheet, its row is updated on every later status change and refund.', 'app-wizards-order-sync' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Live sync', 'app-wizards-order-sync' ); ?></th>
					<td><label><input type="checkbox" name="enabled" value="yes" <?php checked( 'yes', otgs_get_option( 'enabled', 'yes' ) ); ?> /> <?php esc_html_e( 'Send orders to the sheet as they happen', 'app-wizards-order-sync' ); ?></label></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Uninstall', 'app-wizards-order-sync' ); ?></th>
					<td><label><input type="checkbox" name="remove_data" value="yes" <?php checked( 'yes', otgs_get_option( 'remove_data', 'no' ) ); ?> /> <?php esc_html_e( 'Delete settings and the log when the plugin is deleted. Your sheet is never touched.', 'app-wizards-order-sync' ); ?></label></td></tr>
			</table>
			<?php submit_button( __( 'Save and connect', 'app-wizards-order-sync' ), 'primary', 'save', false ); ?>
		</form>
		<?php
		/**
		 * Sections between the connection form and the log.
		 *
		 * @param array $statuses Order statuses, slug => label.
		 */
		do_action( 'otgs_screen_sections', $statuses );
		if ( ! otgs_is_pro() ) {
			$this->render_free_columns();
		}
		$this->render_log();

		$regen = wp_nonce_url( admin_url( 'admin-post.php?action=otgs_regenerate' ), 'otgs_regenerate' );
		echo '<h2>' . esc_html__( 'Security', 'app-wizards-order-sync' ) . '</h2><p><a class="button" href="' . esc_url( $regen ) . '" onclick="return confirm(\'' . esc_js( __( 'Syncing stops until you paste the new script into your sheet and deploy a new version. Continue?', 'app-wizards-order-sync' ) ) . '\')">' . esc_html__( 'Regenerate secret', 'app-wizards-order-sync' ) . '</a> <span class="description">' . esc_html__( 'Use this if the script was shared with someone it should not have been.', 'app-wizards-order-sync' ) . '</span></p>';
		echo '</div>';
	}

	/**
	 * The columns the free version sends, and what Pro adds. Shown once, in the free version only.
	 */
	private function render_free_columns() {
		echo '<h2 id="otgs-columns">' . esc_html__( 'Columns', 'app-wizards-order-sync' ) . '</h2>';
		echo '<p>' . esc_html__( 'Each order is sent with these columns:', 'app-wizards-order-sync' ) . ' ' . esc_html( implode( ', ', Rows::headers() ) ) . '.</p>';
		?>
		<div class="otgs-pro-note">
			<p><strong><?php esc_html_e( 'More in Pro', 'app-wizards-order-sync' ); ?></strong></p>
			<ul>
				<li><?php esc_html_e( 'Choose which columns are sent and in what order.', 'app-wizards-order-sync' ); ?></li>
				<li><?php esc_html_e( 'Nine more columns: company, billing and shipping address, coupons, customer ID, transaction ID, paid and completed dates, and a link to the order.', 'app-wizards-order-sync' ); ?></li>
				<li><?php esc_html_e( 'Any order meta field as a column, e.g. a delivery date or gift message from another plugin.', 'app-wizards-order-sync' ); ?></li>
				<li><?php esc_html_e( 'Send the orders you already have, for any date range and statuses, without duplicating rows.', 'app-wizards-order-sync' ); ?></li>
			</ul>
			<p><a class="button" href="<?php echo esc_url( Admin::pro_url( 'sheets-screen' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See Orders to Google Sheets Pro', 'app-wizards-order-sync' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Log.
	 */
	private function render_log() {
		$log = get_option( Sync::LOG, array() );
		echo '<h2>' . esc_html__( 'Recent activity', 'app-wizards-order-sync' ) . '</h2>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'Nothing sent yet.', 'app-wizards-order-sync' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped otgs-log"><thead><tr><th>' . esc_html__( 'When', 'app-wizards-order-sync' ) . '</th><th>' . esc_html__( 'What', 'app-wizards-order-sync' ) . '</th><th>' . esc_html__( 'Result', 'app-wizards-order-sync' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $row ) {
			if ( $row['ok'] ) {
				/* translators: 1: rows added, 2: rows updated */
				$result = '<span class="otgs-ok">' . esc_html( sprintf( __( 'OK: %1$d added, %2$d updated', 'app-wizards-order-sync' ), $row['appended'], $row['updated'] ) ) . '</span>';
			} else {
				/* translators: 1: code, 2: error */
				$result = '<span class="otgs-fail">' . esc_html( sprintf( __( 'Failed (%1$s): %2$s', 'app-wizards-order-sync' ), $row['code'] ? $row['code'] : __( 'no response', 'app-wizards-order-sync' ), $row['error'] ) ) . '</span>';
			}
			if ( $row['attempt'] > 1 ) {
				$result .= ' <span class="description">' . esc_html__( '(retry)', 'app-wizards-order-sync' ) . '</span>';
			}
			echo '<tr><td>' . esc_html( wp_date( 'M j, H:i:s', $row['time'] ) ) . '</td><td>' . esc_html( $row['what'] ) . '</td><td>' . wp_kses_post( $result ) . '</td></tr>';
		}
		echo '</tbody></table><p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=otgs_clear_log' ), 'otgs_clear_log' ) ) . '">' . esc_html__( 'Clear log', 'app-wizards-order-sync' ) . '</a></p>';
	}

	/**
	 * Save connection settings.
	 */
	public function handle_save() {
		$this->gate();
		check_admin_referer( 'otgs_save' );
		$url = isset( $_POST['webapp_url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['webapp_url'] ) ) ) : '';
		if ( false !== strpos( $url, Connection::MASK ) ) {
			$url = Connection::url();
		}
		if ( '' !== $url && ! Connection::valid_url( $url ) ) {
			$this->back( 'error', __( 'That is not an Apps Script web app URL. It should look like https://script.google.com/macros/s/…/exec.', 'app-wizards-order-sync' ), 'otgs-step2' );
		}
		$sheet = isset( $_POST['sheet_name'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['sheet_name'] ) ) ), 0, 90 ) : 'Orders';
		$valid = array_keys( self::statuses() );
		$trig  = array();
		foreach ( isset( $_POST['trigger_statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['trigger_statuses'] ) ) : array() as $slug ) {
			$slug = sanitize_key( $slug );
			if ( in_array( $slug, $valid, true ) ) {
				$trig[] = $slug;
			}
		}
		update_option( 'otgs_webapp_url', $url, false );
		update_option( 'otgs_sheet_name', '' !== $sheet ? $sheet : 'Orders' );
		update_option( 'otgs_trigger_statuses', $trig );
		update_option( OTGS_PREFIX . 'enabled', isset( $_POST['enabled'] ) ? 'yes' : 'no' );
		update_option( OTGS_PREFIX . 'remove_data', isset( $_POST['remove_data'] ) ? 'yes' : 'no' );

		if ( '' === $url ) {
			$this->back( 'success', __( 'Settings saved.', 'app-wizards-order-sync' ) );
		}
		$result = Sync::post( array() );
		Sync::log( __( 'Connection test', 'app-wizards-order-sync' ), $result );
		if ( $result['ok'] ) {
			$this->back( 'success', __( 'Connected. New orders will appear in your sheet.', 'app-wizards-order-sync' ) . self::resent_text( Sync::resend_waiting() ) );
		}
		/* translators: %s: error */
		$this->back( 'warning', sprintf( __( 'Saved, but the sheet did not answer correctly: %s', 'app-wizards-order-sync' ), $result['error'] ), 'otgs-step2' );
	}

	/**
	 * Sentence for orders sent again after a connection test worked.
	 *
	 * @param int $n Orders queued.
	 * @return string
	 */
	private static function resent_text( $n ) {
		/* translators: %d: number of orders */
		return $n ? ' ' . sprintf( _n( '%d order that could not be sent earlier is being sent now.', '%d orders that could not be sent earlier are being sent now.', $n, 'app-wizards-order-sync' ), $n ) : '';
	}

	/**
	 * Test connection.
	 */
	public function handle_test() {
		$this->gate();
		check_admin_referer( 'otgs_test' );
		$result = Sync::post( array() );
		Sync::log( __( 'Connection test', 'app-wizards-order-sync' ), $result );
		/* translators: %s: error */
		$this->back( $result['ok'] ? 'success' : 'error', $result['ok'] ? __( 'The sheet answered. Everything is working.', 'app-wizards-order-sync' ) . self::resent_text( Sync::resend_waiting() ) : sprintf( __( 'The test failed: %s', 'app-wizards-order-sync' ), $result['error'] ) );
	}

	/**
	 * Regenerate secret.
	 */
	public function handle_regenerate() {
		$this->gate();
		check_admin_referer( 'otgs_regenerate' );
		Connection::regenerate_secret();
		$this->back( 'warning', __( 'New secret created. Copy the script again into your sheet and deploy a new version to resume syncing.', 'app-wizards-order-sync' ), 'otgs-step1' );
	}

	/**
	 * Clear log.
	 */
	public function handle_clear_log() {
		$this->gate();
		check_admin_referer( 'otgs_clear_log' );
		delete_option( Sync::LOG );
		$this->back( 'success', __( 'Log cleared.', 'app-wizards-order-sync' ) );
	}
}
