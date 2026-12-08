<?php defined( 'WPINC' ) || exit;

/**
 * The class return the Debug page of the plugin Envelope Go.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.7.1 (25-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/admin
 */

/**
 * The class return the Debug page of the plugin Envelope Go.
 *
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Debug_Page {

	/**
	 * The name of the current tab.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $current_tab = 'debug_options';

	/**
	 * Simulation user ID.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $simulation_user_id = '';

	/**
	 * Simulation template ID.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $simulation_email_template_id = '';

	/**
	 * Simulation results.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $simulation_result = '';

	/**
	 * Report on the results of the query simulation.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $simulation_report = '';

	/**
	 * Constructor.
	 */
	public function __construct() {

		if ( isset( $_GET['tab'] ) ) {
			$this->current_tab = sanitize_text_field( $_GET['tab'] );
		}

		// симуляция запроса
		if ( isset( $_REQUEST['engo_submit_action_simulation'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {
				if ( isset( $_POST['engo_simulation_user_id'] ) ) {
					$simulation_user_id = (int) sanitize_text_field( $_POST['engo_simulation_user_id'] );
				} else {
					$simulation_user_id = 0;
				}
				if ( isset( $_POST['engo_simulation_email_template_id'] ) ) {
					$simulation_email_template_id = (int) sanitize_text_field( $_POST['engo_simulation_email_template_id'] );
				} else {
					$simulation_email_template_id = 0;
				}
				$this->simulation_user_id = $simulation_user_id;
				$this->simulation_email_template_id = $simulation_email_template_id;
				$user = get_userdata( $simulation_user_id );

				if ( ! $user ) {
					$this->simulation_result = __( 'There is no user with this ID', 'envelope-go' );
					return;
				}
				$result = ENGO_Mailer::send_to_user( [
					'user_id' => $simulation_user_id,
					'mailing_id' => 999999,
					'email_template_id' => $simulation_email_template_id
				] );

				if ( true === $result ) {
					$this->simulation_result = __( 'The email has been sent', 'envelope-go' );
				} else {
					$this->simulation_result = sprintf( '%s: %s',
						__( 'Sending error', 'envelope-go' ),
						$result
					);
				}
				$this->simulation_report = "User ID: $simulation_user_id, Template: $simulation_email_template_id";
			}
		}

	}

	/**
	 * Render the settings page.
	 * 
	 * @return void
	 */
	public function render() {

		$view_arr = [
			'tab_name' => $this->get_current_tab_name(),
			'tabs_arr' => $this->get_tabs_arr(),
			'simulation_user_id' => $this->get_simulation_user_id(),
			'simulation_email_template_id' => $this->get_simulation_email_template_id(),
			'simulation_result' => $this->get_simulation_result(),
			'simulation_result_report' => $this->get_simulation_report()
		];

		if ( $this->get_current_tab_name() === 'debug_options' ) {
			$view_arr['keeplogs'] = ENGO_Options::get( 'engo_keeplogs', 'disabled' );
			$view_arr['plugin_notifications'] = ENGO_Options::get( 'engo_plugin_notifications', 'disabled' );
			$view_arr['plugin_virtual_mode'] = ENGO_Options::get( 'engo_plugin_virtual_mode', 'disabled' );
		}

		include_once __DIR__ . '/views/html-admin-debug-page.php';
	}

	/**
	 * Get the current `tab`.
	 * 
	 * @return string
	 */
	private function get_current_tab_name() {
		return $this->current_tab;
	}

	/**
	 * Get tabs array.
	 * 
	 * @return array `['debug_options' => 'Admin settings', TAB_NAME => TAB_LABEL...]`
	 */
	private function get_tabs_arr() {

		$tabs_arr = [
			'debug_options' => sprintf( '%s',
				__( 'Debug settings', 'envelope-go' )
			),
			'simulation' => sprintf( '%s',
				__( 'Request simulation', 'envelope-go' )
			),
			'sandbox' => sprintf( '%s',
				__( 'Sandbox', 'envelope-go' )
			),
			'premium' => sprintf( '%s',
				__( 'Premium', 'envelope-go' )
			) // ,
			// 'status' => sprintf( '%s',
			//			__( 'Status', 'envelope-go' )
			// )
		];
		$tabs_arr = apply_filters(
			'engo_f_debug_tabs_arr',
			$tabs_arr
		);
		return $tabs_arr;

	}

	/**
	 * Get simulation user ID.
	 * 
	 * @return string
	 */
	public function get_simulation_user_id() {
		return $this->simulation_user_id;
	}

	/**
	 * Get simulation template ID.
	 * 
	 * @return string
	 */
	public function get_simulation_email_template_id() {
		return $this->simulation_email_template_id;
	}

	/**
	 * Get simulation results.
	 * 
	 * @return string
	 */
	public function get_simulation_result() {
		return $this->simulation_result;
	}

	/**
	 * Get simulation report.
	 * 
	 * @return string
	 */
	public function get_simulation_report() {
		return $this->simulation_report;
	}

}