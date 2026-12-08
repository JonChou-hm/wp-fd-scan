<?php
/**
 * Settings screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Where the failure alarm is configured.
 *
 * Deliberately small. It covers the alert and nothing else, because the alert is what
 * P1 needed and a settings screen that accumulates every option "while we are here"
 * becomes a place where dangerous ones hide among harmless ones. Retention and
 * payload logging keep their current homes until there is a reason to move them.
 *
 * This is also the first screen to use `lbsf_edit_settings`, which until now guarded
 * nothing — the capability existed ahead of the screen rather than the other way
 * round.
 */
final class SettingsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-settings';

	/**
	 * Action name used by the save handler.
	 */
	private const ACTION_SAVE = 'lbsf_save_settings';

	/**
	 * Alert service, for reading the effective state.
	 *
	 * @var DeadLetterAlert
	 */
	private $alert;

	/**
	 * Constructor.
	 *
	 * @param DeadLetterAlert $alert Alert service.
	 */
	public function __construct( DeadLetterAlert $alert ) {
		$this->alert = $alert;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
	}

	/**
	 * Add the submenu entry.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_SETTINGS ) ) {
			return;
		}

		add_submenu_page(
			DashboardPage::SLUG,
			__( 'Oddeven Lead Routing settings', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Settings', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_SETTINGS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Persist the alert settings.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to change Oddeven Lead Routing settings.', 'oddeven-lead-routing-for-salesforce' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION_SAVE );

		$recipient = isset( $_POST['alert_recipient'] ) && is_string( $_POST['alert_recipient'] )
			? sanitize_email( wp_unslash( $_POST['alert_recipient'] ) )
			: '';

		update_option( DeadLetterAlert::OPTION_ENABLED, isset( $_POST['alert_enabled'] ) ? 1 : 0 );
		update_option( DeadLetterAlert::OPTION_RECIPIENT, $recipient );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => self::SLUG,
					'lbsf_result' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to view Oddeven Lead Routing settings.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$editable  = Capabilities::current_user_can( Capabilities::EDIT_SETTINGS );
		$enabled   = (bool) get_option( DeadLetterAlert::OPTION_ENABLED, 0 );
		$recipient = (string) get_option( DeadLetterAlert::OPTION_RECIPIENT, '' );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Oddeven Lead Routing settings', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a result code to display changes nothing.
		if ( isset( $_GET['lbsf_result'] ) && 'saved' === $_GET['lbsf_result'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings saved.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Failure alerts', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'Email somebody when a submission cannot be delivered to Salesforce. A dead-letter queue only helps someone who checks it, and nobody checks a queue that is usually empty. At most one message an hour, however many fail.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		if ( $enabled && '' === $this->alert->recipient() ) {
			echo '<div class="notice notice-error inline"><p>';
			esc_html_e( 'Alerts are switched on but the address is not a valid email, so nothing is being sent.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p></div>';
		}

		if ( ! $editable ) {
			echo '<p><em>' . esc_html__( 'You can view these settings but not change them.', 'oddeven-lead-routing-for-salesforce' ) . '</em></p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Send alerts', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		printf(
			'<label><input type="checkbox" name="alert_enabled" value="1"%1$s%2$s> %3$s</label>',
			checked( $enabled, true, false ),
			$editable ? '' : ' disabled',
			esc_html__( 'Email me when a submission is dead-lettered', 'oddeven-lead-routing-for-salesforce' )
		);
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="lbsf-alert-recipient">' . esc_html__( 'Send to', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';
		printf(
			'<input type="email" class="regular-text" id="lbsf-alert-recipient" name="alert_recipient" value="%1$s"%2$s>',
			esc_attr( $recipient ),
			$editable ? '' : ' disabled'
		);
		echo '<p class="description">' . esc_html__( 'Whoever notices leads not arriving. Often not the site administrator.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '</td></tr>';

		echo '</tbody></table>';

		if ( $editable ) {
			submit_button( __( 'Save settings', 'oddeven-lead-routing-for-salesforce' ) );
		}

		echo '</form>';
		echo '</div>';
	}
}
