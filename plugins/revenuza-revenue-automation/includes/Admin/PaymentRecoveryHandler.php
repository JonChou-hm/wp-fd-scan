<?php
/**
 * Admin handler for Payment Recovery management UI & settings.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Support\Helpers;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class PaymentRecoveryHandler
 */
class PaymentRecoveryHandler {

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Template repository.
	 *
	 * @var TemplateRepository
	 */
	private TemplateRepository $templates;

	/**
	 * Constructor.
	 *
	 * @param MessageRepository|null  $messages  Message repository.
	 * @param TemplateRepository|null $templates Template repository.
	 */
	public function __construct( ?MessageRepository $messages = null, ?TemplateRepository $templates = null ) {
		$this->messages  = $messages ?? new MessageRepository();
		$this->templates = $templates ?? new TemplateRepository();
	}

	/**
	 * Register admin post hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_save_payment_recovery_settings', array( $this, 'handle_save_payment_recovery_settings' ) );
	}

	/**
	 * Handle saving Payment Recovery settings.
	 *
	 * @return void
	 */
	public function handle_save_payment_recovery_settings(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_payment_recovery_settings', '_revenuza_payment_recovery_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$enabled = isset( $_POST['revenuza_payment_recovery_enabled'] ) && 'yes' === $_POST['revenuza_payment_recovery_enabled'] ? 'yes' : 'no';
		update_option( 'revenuza_payment_recovery_enabled', $enabled, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$max_attempts = isset( $_POST['revenuza_payment_recovery_max_attempts'] ) ? absint( wp_unslash( $_POST['revenuza_payment_recovery_max_attempts'] ) ) : 3;
		update_option( 'revenuza_payment_recovery_max_attempts', min( 3, max( 1, $max_attempts ) ), false );

		$max_save_steps = (int) apply_filters(
			'revenuza_payment_recovery_max_steps',
			10
		);

		for ( $step = 1; $step <= $max_save_steps; ++$step ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$step_enabled = isset( $_POST[ 'revenuza_payment_recovery_step_' . $step . '_enabled' ] ) && 'yes' === $_POST[ 'revenuza_payment_recovery_step_' . $step . '_enabled' ] ? 'yes' : 'no';
			update_option( 'revenuza_payment_recovery_step_' . $step . '_enabled', $step_enabled, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$step_delay = isset( $_POST[ 'revenuza_payment_recovery_step_' . $step . '_delay' ] ) ? absint( wp_unslash( $_POST[ 'revenuza_payment_recovery_step_' . $step . '_delay' ] ) ) : 30;
			update_option( 'revenuza_payment_recovery_step_' . $step . '_delay', max( 5, $step_delay ), false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$step_template = isset( $_POST[ 'revenuza_payment_recovery_step_' . $step . '_template_id' ] ) ? absint( wp_unslash( $_POST[ 'revenuza_payment_recovery_step_' . $step . '_template_id' ] ) ) : 0;
			update_option( 'revenuza_payment_recovery_step_' . $step . '_template_id', $step_template, false );
		}


		$redirect_url = add_query_arg(
			array(
				'page'       => 'revenuza-payment-recovery',
				'revenuza_notice' => 'payment_recovery_settings_saved',
			),
			admin_url( 'admin.php' )
		);

		Helpers::redirect_and_exit( $redirect_url );
	}

	/**
	 * Render Payment Recovery admin view.
	 *
	 * @return void
	 */
	public function render(): void {
		$templates = $this->templates->query( array( 'per_page' => 100 ) );

		$page     = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status   = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 20;

		$query_args = array(
			'page'     => $page,
			'per_page' => $per_page,
			'search'   => $search,
		);

		if ( ! empty( $status ) ) {
			$query_args['status'] = $status;
		}

		$messages     = $this->messages->query( $query_args );
		$payment_msgs = array_filter(
			$messages,
			static function ( $msg ) {
				return str_starts_with( (string) ( $msg['message_type'] ?? '' ), 'payment_recovery' );
			}
		);

		$total_messages = count( $payment_msgs );
		$total_pages    = max( 1, (int) ceil( $total_messages / $per_page ) );

		$view_path = REVENUZA_RA_PLUGIN_DIR . 'admin/views/payment-recovery.php';

		if ( file_exists( $view_path ) ) {
			include $view_path;
		}
	}
}
