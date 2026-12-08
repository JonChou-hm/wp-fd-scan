<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end: shortcode, block, asset loading, and the AJAX submit endpoint.
 */
class PetalForms_Public {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'petal_form', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'init', array( $this, 'register_block' ) );

		add_action( 'wp_ajax_petalforms_submit', array( $this, 'handle_submit' ) );
		add_action( 'wp_ajax_nopriv_petalforms_submit', array( $this, 'handle_submit' ) );
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'petal_form' );
		$form = PetalForms_DB::get_form( (int) $atts['id'] );

		if ( ! $form || 'publish' !== $form['status'] ) {
			return '';
		}

		$this->enqueue_assets( $form );
		return PetalForms_Render::render_form( $form );
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'petal-forms/form',
			array(
				'render_callback' => array( $this, 'render_block' ),
				'attributes'      => array(
					'formId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'editor_script'   => 'petalforms-block-editor',
			)
		);

		wp_register_script(
			'petalforms-block-editor',
			PETALFORMS_PLUGIN_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
			PETALFORMS_VERSION,
			true
		);

		$forms = PetalForms_DB::get_forms();
		wp_localize_script( 'petalforms-block-editor', 'PetalFormsBlockData', array( 'forms' => $forms ) );
	}

	public function render_block( $attributes ) {
		$form_id = isset( $attributes['formId'] ) ? (int) $attributes['formId'] : 0;
		if ( ! $form_id ) {
			return '';
		}
		return $this->shortcode( array( 'id' => $form_id ) );
	}

	public function maybe_enqueue_assets() {
		global $post;
		if ( ! ( $post instanceof WP_Post ) || ! has_shortcode( $post->post_content, 'petal_form' ) ) {
			return;
		}

		$form = null;
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'petal_form' ) ) . '/', $post->post_content, $matches ) ) {
			foreach ( $matches[3] as $atts_str ) {
				$atts = shortcode_parse_atts( $atts_str );
				if ( ! empty( $atts['id'] ) ) {
					$form = PetalForms_DB::get_form( (int) $atts['id'] );
					break;
				}
			}
		}

		$this->enqueue_assets( $form );
	}

	public function enqueue_assets( $form = null ) {
		wp_enqueue_style( 'petalforms-frontend', PETALFORMS_PLUGIN_URL . 'assets/css/frontend.css', array(), PETALFORMS_VERSION );
		wp_enqueue_script( 'petalforms-frontend', PETALFORMS_PLUGIN_URL . 'assets/js/frontend.js', array(), PETALFORMS_VERSION, true );
		wp_localize_script(
			'petalforms-frontend',
			'PetalFormsFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			)
		);

		$options = get_option( 'petalforms_settings', array() );
		if ( ! empty( $options['recaptcha_site_key'] ) ) {
			wp_enqueue_script( 'petalforms-recaptcha', 'https://www.google.com/recaptcha/api.js', array(), null, true );
		}
	}

	/**
	 * AJAX submit handler. Validates nonce, honeypot, rate limit, then the
	 * per-field rules in PetalForms_Render::validate_submission().
	 */
	public function handle_submit() {
		$form_id = isset( $_POST['petalforms_form_id'] ) ? (int) $_POST['petalforms_form_id'] : 0;

		if ( ! $form_id || ! isset( $_POST['petalforms_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['petalforms_nonce'] ) ), 'petalforms_submit_' . $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'petal-forms' ) ), 400 );
		}

		$form = PetalForms_DB::get_form( $form_id );
		if ( ! $form || 'publish' !== $form['status'] ) {
			wp_send_json_error( array( 'message' => __( 'This form is not available.', 'petal-forms' ) ), 404 );
		}

		// Honeypot: humans never fill this in.
		if ( ! empty( $_POST['petalforms_hp'] ) ) {
			wp_send_json_success( array( 'message' => $form['settings']['success_message'] ?? __( 'Thanks! Your submission was received.', 'petal-forms' ) ) );
		}

		// Basic rate limiting per IP to blunt scripted spam.
		$ip = $this->get_client_ip();
		$rl_key = 'petalforms_rl_' . md5( $ip . '_' . $form_id );
		if ( get_transient( $rl_key ) ) {
			wp_send_json_error( array( 'message' => __( 'You are submitting too quickly. Please wait a moment and try again.', 'petal-forms' ) ), 429 );
		}
		set_transient( $rl_key, 1, 15 );

		$options = get_option( 'petalforms_settings', array() );
		if ( ! empty( $options['recaptcha_secret_key'] ) ) {
			$token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';
			if ( ! $token || ! $this->verify_recaptcha( $token, $options['recaptcha_secret_key'], $ip ) ) {
				wp_send_json_error( array( 'message' => __( 'Please complete the reCAPTCHA to submit this form.', 'petal-forms' ) ), 400 );
			}
		}

		$posted = isset( $_POST['petalforms_field'] ) ? $_POST['petalforms_field'] : array(); // phpcs:ignore
		$result = PetalForms_Render::validate_submission( $form, $posted );

		if ( ! $result['valid'] ) {
			wp_send_json_error( array( 'errors' => $result['errors'] ), 422 );
		}

		$data = $result['data'];

		// Handle file uploads, if any.
		foreach ( $form['fields'] as $field ) {
			if ( 'file' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			$key = $field['id'];
			if ( empty( $_FILES['petalforms_field'] ) || empty( $_FILES['petalforms_field']['name'][ $key ] ) ) {
				continue;
			}
			$uploaded = $this->handle_file_upload( $key );
			if ( is_wp_error( $uploaded ) ) {
				wp_send_json_error( array( 'errors' => array( $key => $uploaded->get_error_message() ) ), 422 );
			}
			$data[ $key ] = $uploaded;
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$entry_id   = PetalForms_DB::insert_entry( $form_id, $data, $ip, $user_agent );

		if ( $entry_id ) {
			PetalForms_Mailer::send_notification( $form, $data );
		}

		wp_send_json_success(
			array(
				'message'  => $form['settings']['success_message'] ?? __( 'Thanks! Your submission was received.', 'petal-forms' ),
				'entry_id' => $entry_id,
			)
		);
	}

	private function handle_file_upload( $key ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$name = sanitize_file_name( $_FILES['petalforms_field']['name'][ $key ] );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, PetalForms_Fields::allowed_file_extensions(), true ) ) {
			return new WP_Error( 'invalid_type', __( 'That file type is not allowed.', 'petal-forms' ) );
		}

		// Never trust the client-supplied MIME type — derive it ourselves from the filename.
		$filetype = wp_check_filetype( $name );

		$file = array(
			'name'     => $name,
			'type'     => $filetype['type'],
			'tmp_name' => $_FILES['petalforms_field']['tmp_name'][ $key ],
			'error'    => (int) $_FILES['petalforms_field']['error'][ $key ],
			'size'     => (int) $_FILES['petalforms_field']['size'][ $key ],
		);

		if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
			return '';
		}

		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		$overrides = array( 'test_form' => false );
		$moved     = wp_handle_upload( $file, $overrides );
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		if ( isset( $moved['error'] ) ) {
			return new WP_Error( 'upload_failed', $moved['error'] );
		}

		return $moved['url'];
	}

	public function filter_upload_dir( $dirs ) {
		$dirs['subdir'] = '/petalforms-uploads' . $dirs['subdir'];
		$dirs['path']   = $dirs['basedir'] . '/petalforms-uploads' . $dirs['subdir'];
		$dirs['url']    = $dirs['baseurl'] . '/petalforms-uploads' . $dirs['subdir'];
		return $dirs;
	}

	private function verify_recaptcha( $token, $secret, $ip ) {
		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => $ip,
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return ! empty( $body['success'] );
	}

	private function get_client_ip() {
		foreach ( array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) )[0];
				return trim( $ip );
			}
		}
		return '';
	}
}
