<?php
/**
 * Explicitly confirmed DükkanKit data cleanup settings tool.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

use Throwable;
use WC_Admin_Settings;

final class DataCleanupSettings {
	private function confirmation_phrase(): string {
		/* translators: Exact phrase merchants must type to confirm permanent data deletion. Keep DükkanKit unchanged. */
		return __( 'DELETE DükkanKit DATA', 'dukkankit' );
	}

	private function confirmation_matches( string $confirmation ): bool {
		return hash_equals( $this->confirmation_phrase(), $confirmation );
	}

	public function register(): void {
		add_action( 'woocommerce_settings_tabs_dukkankit', array( $this, 'render' ), 40 );
		add_action( 'admin_post_dukkankit_cleanup_data', array( $this, 'handle' ) );
		add_action( 'woocommerce_settings_start', array( $this, 'add_result_notice' ) );
	}

	public function render(): void {
		if ( SettingsPage::is_standalone() && ! SettingsPage::is_current( 'data-cleanup' ) ) {
			return;
		}
		SettingsPage::open_panel( SettingsPage::DATA_CLEANUP );
		?>
		<h2><?php echo esc_html__( 'Delete DükkanKit data', 'dukkankit' ); ?></h2>
		<div class="notice notice-error inline dukkankit-cleanup-warning">
			<p><strong><?php echo esc_html__( 'This action is permanent and cannot be undone.', 'dukkankit' ); ?></strong></p>
			<p><?php echo esc_html__( 'It deletes all DükkanKit settings, DükkanKit-managed KDV rates, and DükkanKit invoice identity and custom field data from every order. Orders, products, customers, merchant-created tax rates, and WooCommerce settings are preserved.', 'dukkankit' ); ?></p>
		</div>
		<table class="form-table" role="presentation"><tbody><tr>
			<th scope="row"><label for="dukkankit_cleanup_confirmation"><?php echo esc_html__( 'Confirmation', 'dukkankit' ); ?></label></th>
			<td>
				<p class="description"><?php echo wp_kses_post( sprintf( /* translators: %s: exact confirmation phrase. */ __( 'Type %s to confirm.', 'dukkankit' ), '<code>' . esc_html( $this->confirmation_phrase() ) . '</code>' ) ); ?></p>
				<input id="dukkankit_cleanup_confirmation" name="dukkankit_cleanup_confirmation" type="text" class="regular-text" autocomplete="off" spellcheck="false" />
				<?php wp_nonce_field( 'dukkankit_cleanup_data', 'dukkankit_cleanup_nonce' ); ?>
				<p><button type="submit" class="button button-secondary" name="action" value="dukkankit_cleanup_data" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" formmethod="post"><?php echo esc_html__( 'Permanently delete DükkanKit data', 'dukkankit' ); ?></button></p>
			</td>
		</tr></tbody></table>
		<?php
		SettingsPage::close_panel();
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to delete DükkanKit data.', 'dukkankit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'dukkankit_cleanup_data', 'dukkankit_cleanup_nonce' );
		$confirmation = isset( $_POST['dukkankit_cleanup_confirmation'] ) ? sanitize_text_field( wp_unslash( $_POST['dukkankit_cleanup_confirmation'] ) ) : '';
		if ( ! $this->confirmation_matches( $confirmation ) ) {
			$this->redirect( 'confirmation' );
		}

		try {
			( new DataCleanupService( new WordPressDataCleanupRepository() ) )->cleanup();
			$this->log( 'data_cleanup.completed', 'notice' );
			$this->redirect( 'success' );
		} catch ( Throwable $exception ) {
			$this->log( 'data_cleanup.failed', 'error' );
			$this->redirect( 'error' );
		}
	}

	public function add_result_notice(): void {
		if ( ! SettingsPage::is_current( 'data-cleanup' ) ) {
			return;
		}
		$result = isset( $_GET['dukkankit_cleanup_result'] ) ? sanitize_key( wp_unslash( $_GET['dukkankit_cleanup_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'success' === $result ) {
			WC_Admin_Settings::add_message( __( 'DükkanKit data was deleted successfully.', 'dukkankit' ) );
		} elseif ( 'confirmation' === $result ) {
			WC_Admin_Settings::add_error( __( 'The confirmation phrase did not match. No data was deleted.', 'dukkankit' ) );
		} elseif ( 'error' === $result ) {
			WC_Admin_Settings::add_error( __( 'Cleanup could not be completed. Some data may already have been deleted. Review the WooCommerce logs and try again.', 'dukkankit' ) );
		}
	}

	private function redirect( string $result ): never {
		$url = add_query_arg(
			array(
				'page'                     => SettingsPage::slug( SettingsPage::DATA_CLEANUP ),
				'dukkankit_cleanup_result' => $result,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	private function log( string $event, string $level ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log(
				$level,
				$event,
				array(
					'source'    => 'dukkankit',
					'component' => 'data_cleanup',
				)
			);
		}
	}
}
