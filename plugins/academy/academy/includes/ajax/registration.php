<?php
namespace Academy\Ajax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Classes\Sanitizer;
use Academy\Classes\AbstractAjaxHandler;

class Registration extends AbstractAjaxHandler {
	public function __construct() {
		$this->actions = array(
			'register_student' => array(
				'callback' => array( $this, 'register_student' ),
				'payload'  => array(
					'first_name' => 'string',
					'last_name' => 'string',
					'username' => 'string',
					'email' => 'string',
					'password' => 'string',
				),
			),
			'register_instructor' => array(
				'callback' => array( $this, 'register_instructor' ),
				'payload'  => array(
					'first_name' => 'string',
					'last_name' => 'string',
					'username' => 'string',
					'email' => 'string',
					'password' => 'string',
				),
			),
			'save_instructor_form_settings' => array(
				'callback' => array( $this, 'save_instructor_form_settings' ),
				'payload'  => array(
					'form_fields' => 'json_string',
				),
			),
			'save_student_form_settings' => array(
				'callback' => array( $this, 'save_student_form_settings' ),
				'payload'  => array(
					'form_fields' => 'json_string',
				),
			),
		);
		add_filter( 'academy/api/auth/after_register_instructor_redirect', [ $this, 'set_redirect_url_after_register' ] );
		add_filter( 'academy/api/auth/after_register_student_redirect', [ $this, 'set_redirect_url_after_register' ] );
	}

	public function register_student( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'first_name' => 'string',
			'last_name' => 'string',
			'username' => 'string',
			'email' => 'string',
			'password' => 'string',
		], $payload_data );

		$first_name = $payload['first_name'];
		$last_name  = $payload['last_name'];
		$username   = $payload['username'];
		$email      = $payload['email'];
		$password   = $payload['password'];

		$student_id = \Academy\Helper::insert_student( $email, $first_name, $last_name, $username, $password );

		if ( is_numeric( $student_id ) ) {
			do_action( 'academy/admin/after_student_registration', $student_id );
			$user_data = get_user_by( 'ID', $student_id );
			$args = (object) [
				'ID'            => $user_data->ID,
				'display_name'  => $user_data->data->display_name,
				'user_nicename' => $user_data->data->user_nicename,
				'user_email'    => $user_data->data->user_email,
			];
			// get instructor response data
			$instructor_data = \Academy\Helper::prepare_get_all_students_response( [ $args ] );
			foreach ( $instructor_data as $data ) {
				$user_data->data = $data;
			}
			wp_send_json_success( $user_data );
		}

		wp_send_json_error( $student_id );
	}

	public function register_instructor( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'first_name' => 'string',
			'last_name' => 'string',
			'username' => 'string',
			'email' => 'string',
			'password' => 'string',
		], $payload_data );

		$first_name = $payload['first_name'];
		$last_name  = $payload['last_name'];
		$username   = $payload['username'];
		$email      = $payload['email'];
		$password   = $payload['password'];

		$instructor = \Academy\Helper::insert_instructor( $email, $first_name, $last_name, $username, $password );

		if ( is_numeric( $instructor ) ) {
			do_action( 'academy/admin/after_instructor_registration', $instructor );
			$user_data = get_user_by( 'ID', $instructor );
			$args = (object) [
				'ID'            => $user_data->ID,
				'display_name'  => $user_data->data->display_name,
				'user_nicename' => $user_data->data->user_nicename,
				'user_email'    => $user_data->data->user_email,
			];
			// get instructor response data
			$instructor_data = \Academy\Helper::prepare_all_instructors_response( [ $args ] );
			foreach ( $instructor_data as $data ) {
				$user_data->data = $data;
			}
			wp_send_json_success( $user_data );
		}
		wp_send_json_error( $instructor );
	}


	public function save_instructor_form_settings( $payload_data ) {
		$this->save_form_settings( 'instructor', $payload_data );
	}

	public function save_student_form_settings( $payload_data ) {
		$this->save_form_settings( 'student', $payload_data );
	}

	/**
	 * Save one role's registration form builder settings.
	 *
	 * Every field is rebuilt from a fixed schema, so nothing but known keys and
	 * sanitized values is stored - field options included.
	 *
	 * @param string $role         'instructor' or 'student'.
	 * @param array  $payload_data Request payload.
	 */
	private function save_form_settings( $role, $payload_data ) {
		// Decoded only; each field below is rebuilt through a typed schema.
		$json_data     = json_decode( (string) ( $payload_data['form_fields'] ?? '' ), true );
		$form_settings = json_decode( (string) get_option( 'academy_form_builder_settings' ), true );
		$form_settings = is_array( $form_settings ) ? $form_settings : array();

		if ( is_array( $json_data ) ) {
			$settings = array();
			foreach ( $json_data as $json_data_item ) {
				if ( ! is_array( $json_data_item ) ) {
					continue;
				}
				$fields = array();
				foreach ( $json_data_item as $field_item ) {
					if ( ! is_array( $field_item ) ) {
						continue;
					}
					$field = Sanitizer::sanitize_payload( array(
						'is_required' => 'boolean',
						'label'       => 'string',
						'name'        => 'key',
						'placeholder' => 'string',
						'type'        => 'key',
						'add_link'    => 'boolean',
						'link_label'  => 'string',
						'link_url'    => 'url',
					), $field_item );
					if ( ! empty( $field_item['options'] ) && is_array( $field_item['options'] ) ) {
						$options = array();
						foreach ( $field_item['options'] as $option ) {
							if ( is_array( $option ) ) {
								$options[] = Sanitizer::sanitize_payload( array(
									'label' => 'string',
									'value' => 'string',
								), $option );
							}
						}
						$field['options'] = $options;
					}
					$fields[] = $field;
				}//end foreach
				$settings[] = array( 'fields' => $fields );
			}//end foreach
			$form_settings[ $role ] = $settings;
			update_option( 'academy_form_builder_settings', wp_json_encode( $form_settings ) );
		}//end if

		wp_send_json_success( isset( $form_settings[ $role ] ) ? $form_settings[ $role ] : array() );
	}

	public function set_redirect_url_after_register( $redirect_url ) {
		$current_path = wp_parse_url( wp_get_referer(), PHP_URL_PATH );
		$redirect_path = wp_parse_url( $redirect_url, PHP_URL_PATH );

		if ( ! empty( $current_path ) && $current_path === $redirect_path ) {
			$redirect_url = \Academy\Helper::get_page_permalink( 'frontend_dashboard_page' );
		}

		return $redirect_url;
	}
}
