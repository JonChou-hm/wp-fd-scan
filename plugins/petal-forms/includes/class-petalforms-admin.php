<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PetalForms_Admin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_petalforms_save_form', array( $this, 'ajax_save_form' ) );
		add_action( 'wp_ajax_petalforms_get_form', array( $this, 'ajax_get_form' ) );

		add_action( 'admin_post_petalforms_delete_form', array( $this, 'handle_delete_form' ) );
		add_action( 'admin_post_petalforms_delete_entry', array( $this, 'handle_delete_entry' ) );
		add_action( 'admin_post_petalforms_export_entries', array( $this, 'handle_export_entries' ) );
		add_action( 'admin_post_petalforms_save_settings', array( $this, 'handle_save_settings' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Petal Forms', 'petal-forms' ),
			__( 'Petal Forms', 'petal-forms' ),
			'manage_options',
			'petalforms',
			array( $this, 'render_forms_list_page' ),
			'dashicons-feedback',
			30
		);

		add_submenu_page( 'petalforms', __( 'All Forms', 'petal-forms' ), __( 'All Forms', 'petal-forms' ), 'manage_options', 'petalforms', array( $this, 'render_forms_list_page' ) );
		add_submenu_page( 'petalforms', __( 'Add New', 'petal-forms' ), __( 'Add New', 'petal-forms' ), 'manage_options', 'petalforms-builder', array( $this, 'render_builder_page' ) );
		add_submenu_page( 'petalforms', __( 'Entries', 'petal-forms' ), __( 'Entries', 'petal-forms' ), 'manage_options', 'petalforms-entries', array( $this, 'render_entries_page' ) );
		add_submenu_page( 'petalforms', __( 'Settings', 'petal-forms' ), __( 'Settings', 'petal-forms' ), 'manage_options', 'petalforms-settings', array( $this, 'render_settings_page' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'petalforms' ) === false ) {
			return;
		}
		wp_enqueue_style( 'petalforms-admin', PETALFORMS_PLUGIN_URL . 'assets/css/admin.css', array(), PETALFORMS_VERSION );

		if ( isset( $_GET['page'] ) && 'petalforms-builder' === $_GET['page'] ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'petalforms-builder', PETALFORMS_PLUGIN_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable' ), PETALFORMS_VERSION, true );

			$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
			$form    = $form_id ? PetalForms_DB::get_form( $form_id ) : null;

			wp_localize_script(
				'petalforms-builder',
				'PetalFormsBuilder',
				array(
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'nonce'       => wp_create_nonce( 'petalforms_builder' ),
					'fieldTypes'  => PetalForms_Fields::get_types(),
					'choiceTypes' => PetalForms_Fields::types_with_choices(),
					'form'        => $form,
					'formId'      => $form_id,
					'listUrl'     => admin_url( 'admin.php?page=petalforms' ),
					'i18n'        => array(
						'confirmDelete'  => __( 'Remove this field?', 'petal-forms' ),
						'untitledForm'   => __( 'Untitled Form', 'petal-forms' ),
						'saved'          => __( 'Form saved.', 'petal-forms' ),
						'saveError'      => __( 'Could not save the form. Please try again.', 'petal-forms' ),
						'newChoice'      => __( 'New Choice', 'petal-forms' ),
					),
				)
			);
		}
	}

	/* ---------------- Pages ---------------- */

	public function render_forms_list_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$forms = PetalForms_DB::get_forms();
		include PETALFORMS_PLUGIN_DIR . 'includes/views/forms-list.php';
	}

	public function render_builder_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include PETALFORMS_PLUGIN_DIR . 'includes/views/builder.php';
	}

	public function render_entries_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$forms   = PetalForms_DB::get_forms();
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : ( $forms[0]['id'] ?? 0 );
		$form    = $form_id ? PetalForms_DB::get_form( $form_id ) : null;
		$entry_id = isset( $_GET['entry_id'] ) ? (int) $_GET['entry_id'] : 0;
		$entry    = $entry_id ? PetalForms_DB::get_entry( $entry_id ) : null;

		include PETALFORMS_PLUGIN_DIR . 'includes/views/entries.php';
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options = get_option( 'petalforms_settings', array() );
		include PETALFORMS_PLUGIN_DIR . 'includes/views/settings.php';
	}

	/* ---------------- AJAX: builder ---------------- */

	public function ajax_save_form() {
		check_ajax_referer( 'petalforms_builder', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'petal-forms' ) ), 403 );
		}

		$form_id  = isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0;
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : __( 'Untitled Form', 'petal-forms' );
		$fields   = isset( $_POST['fields'] ) ? json_decode( wp_unslash( $_POST['fields'] ), true ) : array();
		$settings = isset( $_POST['settings'] ) ? json_decode( wp_unslash( $_POST['settings'] ), true ) : array();

		if ( ! is_array( $fields ) ) {
			$fields = array();
		}
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$fields   = $this->sanitize_fields( $fields );
		$settings = $this->sanitize_settings( $settings );

		if ( $form_id ) {
			PetalForms_DB::update_form( $form_id, $title, $fields, $settings );
		} else {
			$form_id = PetalForms_DB::insert_form( $title, $fields, $settings );
		}

		wp_send_json_success(
			array(
				'form_id'  => $form_id,
				'shortcode' => '[petal_form id="' . $form_id . '"]',
			)
		);
	}

	private function sanitize_fields( $fields ) {
		$clean = array();
		$valid_types = array_keys( PetalForms_Fields::get_types() );

		foreach ( $fields as $field ) {
			if ( empty( $field['id'] ) || empty( $field['type'] ) || ! in_array( $field['type'], $valid_types, true ) ) {
				continue;
			}
			$item = array(
				'id'          => sanitize_key( $field['id'] ),
				'type'        => sanitize_key( $field['type'] ),
				'label'       => sanitize_text_field( $field['label'] ?? '' ),
				'placeholder' => sanitize_text_field( $field['placeholder'] ?? '' ),
				'required'    => ! empty( $field['required'] ),
			);

			if ( 'html' === $item['type'] ) {
				$item['content'] = wp_kses_post( $field['content'] ?? '' );
			}
			if ( 'hidden' === $item['type'] ) {
				$item['default'] = sanitize_text_field( $field['default'] ?? '' );
			}
			if ( 'number' === $item['type'] ) {
				$item['min'] = isset( $field['min'] ) ? sanitize_text_field( $field['min'] ) : '';
				$item['max'] = isset( $field['max'] ) ? sanitize_text_field( $field['max'] ) : '';
			}
			if ( in_array( $item['type'], PetalForms_Fields::types_with_choices(), true ) ) {
				$choices = array();
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
					$choice = sanitize_text_field( $choice );
					if ( '' !== $choice ) {
						$choices[] = $choice;
					}
				}
				$item['choices'] = $choices;
			}

			$clean[] = $item;
		}

		return $clean;
	}

	private function sanitize_settings( $settings ) {
		return array(
			'submit_label'             => sanitize_text_field( $settings['submit_label'] ?? __( 'Submit', 'petal-forms' ) ),
			'success_message'          => sanitize_text_field( $settings['success_message'] ?? __( 'Thanks! Your submission was received.', 'petal-forms' ) ),
			'notify_email'             => sanitize_email( $settings['notify_email'] ?? '' ),
			'notify_subject'           => sanitize_text_field( $settings['notify_subject'] ?? '' ),
			'confirmation_enabled'     => ! empty( $settings['confirmation_enabled'] ),
			'confirmation_email_field' => sanitize_key( $settings['confirmation_email_field'] ?? '' ),
			'confirmation_subject'     => sanitize_text_field( $settings['confirmation_subject'] ?? '' ),
			'confirmation_message'     => sanitize_textarea_field( $settings['confirmation_message'] ?? '' ),
		);
	}

	public function ajax_get_form() {
		check_ajax_referer( 'petalforms_builder', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'petal-forms' ) ), 403 );
		}
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		$form    = PetalForms_DB::get_form( $form_id );
		wp_send_json_success( array( 'form' => $form ) );
	}

	/* ---------------- admin-post actions ---------------- */

	public function handle_delete_form() {
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		check_admin_referer( 'petalforms_delete_form_' . $form_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'petal-forms' ) );
		}
		PetalForms_DB::delete_form( $form_id );
		wp_safe_redirect( admin_url( 'admin.php?page=petalforms&deleted=1' ) );
		exit;
	}

	public function handle_delete_entry() {
		$entry_id = isset( $_GET['entry_id'] ) ? (int) $_GET['entry_id'] : 0;
		$form_id  = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		check_admin_referer( 'petalforms_delete_entry_' . $entry_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'petal-forms' ) );
		}
		PetalForms_DB::delete_entry( $entry_id );
		wp_safe_redirect( admin_url( 'admin.php?page=petalforms-entries&form_id=' . $form_id . '&deleted=1' ) );
		exit;
	}

	public function handle_export_entries() {
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		check_admin_referer( 'petalforms_export_entries_' . $form_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'petal-forms' ) );
		}

		$form = PetalForms_DB::get_form( $form_id );
		if ( ! $form ) {
			wp_die( esc_html__( 'Form not found.', 'petal-forms' ) );
		}

		global $wpdb;
		$all_entries = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . PetalForms_DB::entries_table() . ' WHERE form_id = %d ORDER BY created_at ASC', $form_id ),
			ARRAY_A
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $form['title'] ) . '-entries.csv' );

		$out = fopen( 'php://output', 'w' );

		$labels = array();
		foreach ( $form['fields'] as $field ) {
			if ( 'html' === $field['type'] ) {
				continue;
			}
			$labels[ $field['id'] ] = $field['label'];
		}

		fputcsv( $out, array_merge( array( 'Entry ID', 'Submitted' ), array_values( $labels ), array( 'IP Address' ) ) );

		foreach ( $all_entries as $row ) {
			$data = json_decode( $row['entry_data'], true );
			$line = array( $row['id'], $row['created_at'] );
			foreach ( array_keys( $labels ) as $key ) {
				$value  = $data[ $key ] ?? '';
				$line[] = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
			$line[] = $row['user_ip'];
			fputcsv( $out, $line );
		}

		fclose( $out );
		exit;
	}

	public function handle_save_settings() {
		check_admin_referer( 'petalforms_save_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'petal-forms' ) );
		}

		$options = array(
			'recaptcha_site_key'       => sanitize_text_field( $_POST['recaptcha_site_key'] ?? '' ),
			'recaptcha_secret_key'     => sanitize_text_field( $_POST['recaptcha_secret_key'] ?? '' ),
			'default_from_name'        => sanitize_text_field( $_POST['default_from_name'] ?? '' ),
			'default_from_email'       => sanitize_email( $_POST['default_from_email'] ?? '' ),
			'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ),
		);

		update_option( 'petalforms_settings', $options );
		wp_safe_redirect( admin_url( 'admin.php?page=petalforms-settings&saved=1' ) );
		exit;
	}
}
