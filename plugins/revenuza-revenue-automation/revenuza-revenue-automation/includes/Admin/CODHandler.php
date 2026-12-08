<?php
/**
 * Admin handler for COD Verification management UI & settings.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\COD\CODRepository;
use Revenuza\RevenueAutomation\Support\Helpers;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class CODHandler
 */
class CODHandler {

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $repository;

	/**
	 * Template repository.
	 *
	 * @var TemplateRepository
	 */
	private TemplateRepository $templates;

	/**
	 * Constructor.
	 *
	 * @param CODRepository|null      $repository Repository.
	 * @param TemplateRepository|null $templates  Template repository.
	 */
	public function __construct( ?CODRepository $repository = null, ?TemplateRepository $templates = null ) {
		$this->repository = $repository ?? new CODRepository();
		$this->templates  = $templates ?? new TemplateRepository();
	}

	/**
	 * Register admin post hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_save_cod_settings', array( $this, 'handle_save_cod_settings' ) );
	}

	/**
	 * Handle saving COD Verification settings.
	 *
	 * @return void
	 */
	public function handle_save_cod_settings(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_cod_settings', '_revenuza_cod_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$enabled = isset( $_POST['revenuza_cod_verification_enabled'] ) && 'yes' === $_POST['revenuza_cod_verification_enabled'] ? 'yes' : 'no';
		update_option( 'revenuza_cod_verification_enabled', $enabled, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$template_id = isset( $_POST['revenuza_cod_verification_template_id'] ) ? absint( wp_unslash( $_POST['revenuza_cod_verification_template_id'] ) ) : 0;
		update_option( 'revenuza_cod_verification_template_id', $template_id, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$expiration_hours = isset( $_POST['revenuza_cod_expiration_hours'] ) ? absint( wp_unslash( $_POST['revenuza_cod_expiration_hours'] ) ) : 24;
		update_option( 'revenuza_cod_expiration_hours', max( 1, $expiration_hours ), false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$reminder_enabled = isset( $_POST['revenuza_cod_reminder_enabled'] ) && 'yes' === $_POST['revenuza_cod_reminder_enabled'] ? 'yes' : 'no';
		update_option( 'revenuza_cod_reminder_enabled', $reminder_enabled, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$reminder_delay = isset( $_POST['revenuza_cod_reminder_delay'] ) ? absint( wp_unslash( $_POST['revenuza_cod_reminder_delay'] ) ) : 12;
		update_option( 'revenuza_cod_reminder_delay', max( 1, $reminder_delay ), false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$confirm_action = isset( $_POST['revenuza_cod_on_confirm_action'] ) ? sanitize_key( wp_unslash( $_POST['revenuza_cod_on_confirm_action'] ) ) : 'no_change';
		update_option( 'revenuza_cod_on_confirm_action', $confirm_action, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$decline_action = isset( $_POST['revenuza_cod_on_decline_action'] ) ? sanitize_key( wp_unslash( $_POST['revenuza_cod_on_decline_action'] ) ) : 'no_change';
		update_option( 'revenuza_cod_on_decline_action', $decline_action, false );

		$redirect_url = add_query_arg(
			array(
				'page'       => 'revenuza-cod-orders',
				'revenuza_notice' => 'cod_settings_saved',
			),
			admin_url( 'admin.php' )
		);

		Helpers::redirect_and_exit( $redirect_url );
	}

	/**
	 * Render COD Orders admin view.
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

		$cod_records = $this->repository->query( $query_args );
		$total_count = $this->repository->count( $query_args );
		$total_pages = max( 1, (int) ceil( $total_count / $per_page ) );

		$view_path = REVENUZA_RA_PLUGIN_DIR . 'admin/views/cod-orders.php';

		if ( file_exists( $view_path ) ) {
			include $view_path;
		}
	}
}
