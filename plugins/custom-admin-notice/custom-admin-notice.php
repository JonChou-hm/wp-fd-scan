<?php
/**
 * Plugin Name: Custom Admin Notice
 * Plugin URI: https://freelancedeveloperkent.co.uk/
 * Description: Display custom admin notices on your WordPress dashboard.
 * Version: 1.2.0
 * Author: Steve North
 * Author URI: https://freelancedeveloperkent.co.uk/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Tested up to: 6.8.3
 * Donate link: https://buymeacoffee.com/tex0gen
 *
 * @package Custom_Admin_Notice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Custom_Admin_Notice {
	private $options = array();
	private $option_name = 'custom_admin_notice';

	public function __construct() {
		$this->options = get_option( $this->option_name, array() );

		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_dismiss_custom_admin_notice', array( $this, 'dismiss_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ), 99 );

		if ( ! empty( $this->options['enabled'] ) && '1' === $this->options['enabled'] ) {
			add_action( 'admin_notices', array( $this, 'general_admin_notice' ) );
		}
	}

	public function enqueue_admin_scripts() {
		wp_enqueue_script( 
			'custom-admin-notice', 
			plugin_dir_url( __FILE__ ) . 'js/custom-admin-notice.js', 
			array( 'jquery' ), 
			'1.0.2', 
			true 
		);
		
		wp_localize_script( 
			'custom-admin-notice', 
			'customAdminNotice', 
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'dismiss_custom_admin_notice' ),
			) 
		);
	}

	public function dismiss_notice() {
		check_ajax_referer( 'dismiss_custom_admin_notice', 'nonce' );

		$user_id = get_current_user_id();
		
		if ( ! $user_id ) {
			wp_send_json_error( 'User not authenticated' );
		}

		update_user_meta( $user_id, 'custom_admin_notice_dismissed', $this->options['hash'] );
		wp_send_json_success();
	}

	public function general_admin_notice() {
		if ( empty( $this->options['message'] ) ) {
			return;
		}

		$user_id = get_current_user_id();
		$dismissed_hash = get_user_meta( $user_id, 'custom_admin_notice_dismissed', true );
		
		if ( $dismissed_hash === $this->options['hash'] ) {
			return;
		}

		$notice_type = ! empty( $this->options['type'] ) ? esc_attr( $this->options['type'] ) : 'info';
		$is_dismissible = ! empty( $this->options['dismissable'] ) && '1' === $this->options['dismissable'];
		?>
		<div class="notice notice-<?php echo esc_attr( $notice_type ); ?><?php echo $is_dismissible ? ' is-dismissible' : ''; ?>" data-notice="custom_admin_notice">
        <p><?php echo wp_kses_post( $this->options['message'] ); ?></p>
    </div>
		<?php
	}

	public function admin_menu() {
		add_submenu_page( 
			'options-general.php', 
			'Admin Notice', 
			'Admin Notice', 
			'manage_options', 
			'custom-admin-notice', 
			array( $this, 'admin_page' ) 
		);
	}

	public function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'custom-admin-notice' ) );
		}
		?>
		<div class="wrap">
				<form method="post" action="options.php">
						<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
						<?php 
						settings_fields( $this->option_name );
						do_settings_sections( $this->option_name );
						submit_button(); 
						?>
				</form>
		</div>
		<?php
	}

	public function elements_checkbox_enabled( $args ) {
		$checked = ! empty( $args['options']['enabled'] ) && '1' === $args['options']['enabled'];
		printf(
			'<input type="checkbox" name="%s[enabled]" value="1" %s />',
			esc_attr( $this->option_name ),
			checked( $checked, true, false )
		);
	}
	
	public function elements_checkbox_dismissable( $args ) {
		$checked = ! empty( $args['options']['dismissable'] ) && '1' === $args['options']['dismissable'];
		printf(
			'<input type="checkbox" name="%s[dismissable]" value="1" %s />',
			esc_attr( $this->option_name ),
			checked( $checked, true, false )
		);
	}

	public function elements_select_type( $args ) {
		$selected_type = isset( $args['options']['type'] ) ? $args['options']['type'] : 'info';
		$types = array(
			'info'    => 'Info (Blue)',
			'success' => 'Success (Green)',
			'warning' => 'Warning (Orange)',
			'error'   => 'Error (Red)',
		);
		
		printf( '<select name="%s[type]">', esc_attr( $this->option_name ) );
		foreach ( $types as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $selected_type, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	public function sanitize( $input ) {
		$new_input = array();

		$new_input['enabled']     = ! empty( $input['enabled'] ) ? '1' : '0';
		$new_input['dismissable'] = ! empty( $input['dismissable'] ) ? '1' : '0';
		$new_input['message']     = isset( $input['message'] ) ? wp_kses_post( $input['message'] ) : '';
		$new_input['type']        = isset( $input['type'] ) ? sanitize_text_field( $input['type'] ) : 'info';
		$new_input['hash']        = md5( $new_input['message'] . $new_input['type'] );

		// Reset dismissals if content changed
		if ( isset( $this->options['hash'] ) && $new_input['hash'] !== $this->options['hash'] ) {
			delete_metadata( 'user', 0, 'custom_admin_notice_dismissed', '', true );
		}

		return $new_input;
	}

	public function elements_wysiwyg_message( $args ) {
		$message = isset( $args['options']['message'] ) ? $args['options']['message'] : '';
		
		wp_editor( 
			$message, 
			'custom_admin_notice_message', 
			array(
				'textarea_name'     => $this->option_name . '[message]',
				'media_buttons'     => false,
				'drag_drop_upload'  => false,
				'teeny'             => true,
				'textarea_rows'     => 10,
				'quicktags'         => true,
			) 
		);
	}

	public function register_settings() {
		add_settings_section(
			'custom_admin_notice_settings_section',
			__( 'Settings', 'custom-admin-notice' ),
			null,
			$this->option_name
		);

		$fields = array(
			'enabled'      => array( 'label' => __( 'Enabled', 'custom-admin-notice' ), 'callback' => 'elements_checkbox_enabled' ),
			'dismissable'  => array( 'label' => __( 'Dismissable', 'custom-admin-notice' ), 'callback' => 'elements_checkbox_dismissable' ),
			'type'         => array( 'label' => __( 'Message Type', 'custom-admin-notice' ), 'callback' => 'elements_select_type' ),
			'message'      => array( 'label' => __( 'Message', 'custom-admin-notice' ), 'callback' => 'elements_wysiwyg_message' ),
    );

		foreach ( $fields as $id => $field ) {
			add_settings_field( 
				$id,
				$field['label'],
				array( $this, $field['callback'] ),
				$this->option_name,
				'custom_admin_notice_settings_section',
				array( 'options' => $this->options )
			);
		}

		register_setting( $this->option_name, $this->option_name, array( $this, 'sanitize' ) );
	}
}

if ( is_admin() ) {
	new Custom_Admin_Notice();
}