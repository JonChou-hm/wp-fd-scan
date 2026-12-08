<?php
/**
 * Admin request handler for Automations management.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Automation\AutomationRepository;
use Revenuza\RevenueAutomation\Automation\AutomationRuleLimitService;
use Revenuza\RevenueAutomation\Core\EntitlementManager;
use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutomationHandler
 */
class AutomationHandler {

	/**
	 * Repository.
	 *
	 * @var AutomationRepository
	 */
	private AutomationRepository $repository;

	/**
	 * Rule limit service.
	 *
	 * @var AutomationRuleLimitService
	 */
	private AutomationRuleLimitService $limit_service;

	/**
	 * Constructor.
	 *
	 * @param AutomationRepository|null       $repository    Repository.
	 * @param AutomationRuleLimitService|null $limit_service Limit service.
	 */
	public function __construct(
		?AutomationRepository $repository = null,
		?AutomationRuleLimitService $limit_service = null
	) {
		$this->repository    = $repository ?? new AutomationRepository();
		$this->limit_service = $limit_service ?? new AutomationRuleLimitService( $this->repository );
	}

	/**
	 * Register admin-post action hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_revenuza_save_automation', array( $this, 'handle_save' ) );
		add_action( 'admin_post_revenuza_delete_automation', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_revenuza_toggle_automation_status', array( $this, 'handle_toggle_status' ) );
	}

	/**
	 * Handle saving an automation rule.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized user.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_automation', '_revenuza_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_id = absint( $_POST['automation_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$trigger_type = sanitize_key( wp_unslash( $_POST['trigger_type'] ?? 'order_created' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? 'draft' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$template_id = absint( $_POST['template_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$template_name = sanitize_text_field( wp_unslash( $_POST['template_name'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$template_lang = sanitize_text_field( wp_unslash( $_POST['template_language'] ?? 'en_US' ) );

		// Parse condition rules.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_cond_fields = isset( $_POST['cond_field'] ) && is_array( $_POST['cond_field'] ) ? wp_unslash( $_POST['cond_field'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_cond_ops = isset( $_POST['cond_operator'] ) && is_array( $_POST['cond_operator'] ) ? wp_unslash( $_POST['cond_operator'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_cond_vals = isset( $_POST['cond_value'] ) && is_array( $_POST['cond_value'] ) ? wp_unslash( $_POST['cond_value'] ) : array();

		$conditions = array();
		foreach ( $raw_cond_fields as $idx => $field ) {
			$clean_field = sanitize_key( (string) $field );
			if ( '' === $clean_field ) {
				continue;
			}

			$conditions[] = array(
				'field'    => $clean_field,
				'operator' => sanitize_text_field( (string) ( $raw_cond_ops[ $idx ] ?? '==' ) ),
				'value'    => sanitize_text_field( (string) ( $raw_cond_vals[ $idx ] ?? '' ) ),
			);
		}

		$notice_code = 'automation_saved';

		// Enforce active rule limit.
		if ( 'active' === $status && ! $this->limit_service->can_activate_rule( $raw_id ) ) {
			$status      = 'draft';
			$notice_code = 'rule_limit_reached';
		}

		// Parse custom variable mapping.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_mapping   = isset( $_POST['variable_mapping'] ) && is_array( $_POST['variable_mapping'] ) ? wp_unslash( $_POST['variable_mapping'] ) : array();
		$clean_mapping = array();
		foreach ( $raw_mapping as $var_pos => $var_token ) {
			$clean_mapping[ sanitize_key( (string) $var_pos ) ] = sanitize_key( (string) $var_token );
		}

		$actions = array(
			array(
				'type'              => 'send_whatsapp_message',
				'template_id'       => $template_id,
				'template_name'     => $template_name,
				'template_language' => $template_lang,
				'variable_mapping'  => $clean_mapping,
			),
		);

		$data = array(
			'id'           => $raw_id,
			'name'         => ! empty( $name ) ? $name : __( 'Untitled Automation', 'revenuza-revenue-automation' ),
			'trigger_type' => $trigger_type,
			'conditions'   => $conditions,
			'actions'      => $actions,
			'status'       => $status,
		);

		$id = $this->repository->upsert( $data );

		Helpers::redirect_and_exit(
			add_query_arg(
				array(
					'page'       => 'revenuza-automations',
					'revenuza_notice' => $notice_code,
					'id'         => $id,
				),
				admin_url( 'admin.php' )
			)
		);
	}

	/**
	 * Handle toggling automation status (active / draft).
	 *
	 * @return void
	 */
	public function handle_toggle_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized user.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_toggle_automation_status', '_revenuza_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$id   = absint( $_GET['id'] ?? 0 );
		$rule = $this->repository->find( $id );

		if ( $rule ) {
			$current_status = $rule['status'] ?? 'draft';
			$target_status  = 'active' === $current_status ? 'draft' : 'active';
			$notice_code    = 'status_updated';

			if ( 'active' === $target_status && ! $this->limit_service->can_activate_rule( $id ) ) {
				$target_status = 'draft';
				$notice_code   = 'rule_limit_reached';
			}

			$this->repository->upsert(
				array(
					'id'           => $id,
					'name'         => $rule['name'],
					'trigger_type' => $rule['trigger_type'],
					'conditions'   => $rule['conditions'],
					'actions'      => $rule['actions'],
					'status'       => $target_status,
				)
			);
		} else {
			$notice_code = 'status_updated';
		}

		Helpers::redirect_and_exit(
			add_query_arg(
				array(
					'page'       => 'revenuza-automations',
					'revenuza_notice' => $notice_code,
				),
				admin_url( 'admin.php' )
			)
		);
	}

	/**
	 * Handle deleting an automation.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized user.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_delete_automation', '_revenuza_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$id = absint( $_GET['id'] ?? 0 );
		if ( $id > 0 ) {
			$this->repository->delete( $id );
		}

		Helpers::redirect_and_exit(
			add_query_arg(
				array(
					'page'       => 'revenuza-automations',
					'revenuza_notice' => 'automation_deleted',
				),
				admin_url( 'admin.php' )
			)
		);
	}
}
