<?php
/**
 * Frontend registration business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Registration_Service
 */
class NXTAF_Registration_Service {


	/**
	 * Registration validator.
	 *
	 * @var NXTAF_Registration_Validator
	 */
	protected $validator;

	/**
	 * Application service.
	 *
	 * @var NXTAF_Application_Service
	 */
	protected $application_service;

	/**
	 * Application DAO.
	 *
	 * @var NXTAF_Application_DAO|null
	 */
	protected $application_dao;

	/**
	 * Affiliate identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver|null
	 */
	protected $identity_resolver;

	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service|null
	 */
	protected $affiliate_service;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Registration_Validator           $validator           Registration validator.
	 * @param NXTAF_Application_Service              $application_service Application service.
	 * @param NXTAF_Application_DAO|null             $application_dao     Application DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver|null $identity_resolver   Identity resolver.
	 * @param NXTAF_Affiliate_Service|null           $affiliate_service   Affiliate service.
	 */
	public function __construct( $validator, $application_service, $application_dao = null, $identity_resolver = null, $affiliate_service = null ) {
		$this->validator           = $validator;
		$this->application_service = $application_service;
		$this->application_dao     = $application_dao;
		$this->identity_resolver   = $identity_resolver;
		$this->affiliate_service   = $affiliate_service;
	}

	/**
	 * Get default form values.
	 *
	 * @return array<string, mixed>
	 */
	public function get_default_form_values() {
		return array(
			'full_name'               => '',
			'email'                   => '',
			'gender'                  => '',
			'phone_number'            => '',
			'whatsapp_number'         => '',
			'website_profile_url'     => '',
			'address_line_1'          => '',
			'address_line_2'          => '',
			'town_city'               => '',
			'state_county'            => '',
			'country_region'          => '',
			'postcode_zip'            => '',
			'promotion_methods'       => array(),
			'other_promotion_details' => '',
			'other_selected'          => false,
			'terms_accepted'          => false,
		);
	}

	/**
	 * Get shortcode render context.
	 *
	 * @return array<string, mixed>
	 */
	public function get_shortcode_context() {
		$values             = $this->get_prefilled_form_values();
		$registration_mode  = NXTAF_Config::get_registration_access_mode();
		$current_user_email = $this->get_current_user_email();
		$affiliate          = $this->resolve_current_affiliate();
		$application        = empty( $affiliate ) && '' !== $current_user_email ? $this->resolve_application_by_email( $current_user_email ) : null;

		$context = array(
			'render_mode'    => 'form',
			'status_title'   => '',
			'status_message' => '',
			'action_label'   => '',
			'action_url'     => '',
			'lock_email'     => is_user_logged_in() && '' !== $current_user_email,
			'values'         => $values,
		);

		if ( ! empty( $affiliate ) ) {
			return array_merge( $context, $this->build_affiliate_context( $affiliate ) );
		}

		if ( ! empty( $application ) ) {
			return array_merge( $context, $this->build_application_context( $application ) );
		}

		if ( 'disabled' === $registration_mode ) {
			$context['render_mode']    = 'disabled';
			$context['status_title']   = __( 'Registration Unavailable', 'nxt-affiliate' );
			$context['status_message'] = __( 'Affiliate registration is currently unavailable.', 'nxt-affiliate' );
			return $context;
		}

		if ( 'logged_in_only' === $registration_mode && ! is_user_logged_in() ) {
			$context['render_mode']    = 'login_required';
			$context['status_title']   = __( 'Login Required', 'nxt-affiliate' );
			$context['status_message'] = __( 'You must log in to register for the affiliate program.', 'nxt-affiliate' );
			$context['action_label']   = __( 'Log In', 'nxt-affiliate' );
			$context['action_url']     = NXTAF_Config::get_login_button_url( $this->get_current_frontend_url() );
			return $context;
		}

		return $context;
	}

	/**
	 * Process a registration submission.
	 *
	 * @param  array $raw_request Raw form data.
	 * @return array<string, mixed>
	 */
	public function process_shortcode_submission( $raw_request ) {
		$context = $this->get_shortcode_context();

		if ( 'form' !== ( isset( $context['render_mode'] ) ? $context['render_mode'] : 'form' ) ) {
			return NXTAF_Response::error(
				isset( $context['status_message'] ) && '' !== $context['status_message']
				? $context['status_message']
				: __( 'Affiliate registration is not available right now.', 'nxt-affiliate' ),
				array(
					'form' => isset( $context['status_message'] ) ? $context['status_message'] : __( 'Affiliate registration is not available right now.', 'nxt-affiliate' ),
				),
				array(
					'values' => isset( $context['values'] ) && is_array( $context['values'] ) ? $context['values'] : $this->get_default_form_values(),
				)
			);
		}

		$raw_request  = is_array( $raw_request ) ? $raw_request : array();
		$locked_email = $this->get_current_user_email();

		if ( '' !== $locked_email ) {
			$raw_request['email'] = $locked_email;
		}

		$validation = $this->validator->validate_submission( $raw_request );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			$values = isset( $validation['data']['values'] ) && is_array( $validation['data']['values'] )
			? $validation['data']['values']
			: $this->get_default_form_values();

			return NXTAF_Response::error(
				$validation['message'],
				$validation['errors'],
				array(
					'values' => $values,
				)
			);
		}

		$validated = $validation['data']['validated'];
		$payload   = $this->prepare_db_payload( $validated );
		$result    = $this->application_service->create_application( $payload );

		if ( ! NXTAF_Response::is_success( $result ) ) {
			return NXTAF_Response::error(
				$result['message'],
				$result['errors'],
				array(
					'values' => $validated,
				)
			);
		}

		return NXTAF_Response::success(
			$result['message'],
			array(
				'application' => $result['data']['application'],
				'values'      => $this->get_default_form_values(),
			)
		);
	}

	/**
	 * Prepare a database payload from validated data.
	 *
	 * @param  array $validated Validated data.
	 * @return array<string, mixed>
	 */
	public function prepare_db_payload( $validated ) {
		$promotion_data = array(
			'methods'        => isset( $validated['promotion_methods'] ) ? $validated['promotion_methods'] : array(),
			'other_selected' => ! empty( $validated['other_selected'] ),
			'other_details'  => isset( $validated['other_promotion_details'] ) ? $validated['other_promotion_details'] : '',
		);

		return array(
			'full_name'           => isset( $validated['full_name'] ) ? $validated['full_name'] : '',
			'username'            => $this->get_current_user_login(),
			'email'               => isset( $validated['email'] ) ? $validated['email'] : '',
			'gender'              => isset( $validated['gender'] ) ? $validated['gender'] : '',
			'website_profile_url' => isset( $validated['website_profile_url'] ) ? $validated['website_profile_url'] : '',
			'phone_number'        => isset( $validated['phone_number'] ) ? $validated['phone_number'] : '',
			'whatsapp_number'     => isset( $validated['whatsapp_number'] ) ? $validated['whatsapp_number'] : '',
			'address_line_1'      => isset( $validated['address_line_1'] ) ? $validated['address_line_1'] : '',
			'address_line_2'      => isset( $validated['address_line_2'] ) ? $validated['address_line_2'] : '',
			'town_city'           => isset( $validated['town_city'] ) ? $validated['town_city'] : '',
			'state_county'        => isset( $validated['state_county'] ) ? $validated['state_county'] : '',
			'country_region'      => isset( $validated['country_region'] ) ? $validated['country_region'] : '',
			'postcode_zip'        => isset( $validated['postcode_zip'] ) ? $validated['postcode_zip'] : '',
			'promotion_data_json' => NXTAF_Json_Helper::encode( $promotion_data ),
			'custom_data_json'    => NXTAF_Json_Helper::encode( array() ),
			'status'              => 'pending',
			'ip_address'          => $this->get_request_ip(),
			'user_agent'          => $this->get_request_user_agent(),
		);
	}

	/**
	 * Get the current request IP address.
	 *
	 * @return string
	 */
	protected function get_request_ip() {
		$ip_address = trim( $this->get_server_value( 'REMOTE_ADDR', FILTER_VALIDATE_IP ) );

		if ( '' === $ip_address ) {
			return '';
		}

		return $ip_address;
	}

	/**
	 * Get the current request user agent.
	 *
	 * @return string
	 */
	protected function get_request_user_agent() {
		$user_agent = sanitize_textarea_field( $this->get_server_value( 'HTTP_USER_AGENT', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( strlen( $user_agent ) > 1000 ) {
			return substr( $user_agent, 0, 1000 );
		}

		return $user_agent;
	}

	/**
	 * Get prefilled form values for the current visitor.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_prefilled_form_values() {
		$values = $this->get_default_form_values();

		if ( ! is_user_logged_in() ) {
			return $values;
		}

		$current_user = wp_get_current_user();

		if ( ! $current_user instanceof WP_User || empty( $current_user->ID ) ) {
			return $values;
		}

		$user_id    = absint( $current_user->ID );
		$first_name = sanitize_text_field( (string) get_user_meta( $user_id, 'first_name', true ) );
		$last_name  = sanitize_text_field( (string) get_user_meta( $user_id, 'last_name', true ) );
		$full_name  = trim( $first_name . ' ' . $last_name );

		if ( '' === $full_name ) {
			$full_name = sanitize_text_field( (string) $current_user->display_name );
		}

		$values['full_name']           = $full_name;
		$values['email']               = sanitize_email( (string) $current_user->user_email );
		$values['gender']              = sanitize_key( (string) get_user_meta( $user_id, 'gender', true ) );
		$values['website_profile_url'] = NXTAF_Sanitizer::clean_website_url( (string) $current_user->user_url );
		$values['phone_number']        = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_phone', 'phone_number', 'phone' ) );
		$values['whatsapp_number']     = $this->get_first_non_empty_user_meta( $user_id, array( 'whatsapp_number', 'billing_whatsapp_number' ) );
		$values['address_line_1']      = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_address_1', 'address_line_1' ) );
		$values['address_line_2']      = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_address_2', 'address_line_2' ) );
		$values['town_city']           = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_city', 'town_city' ) );
		$values['state_county']        = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_state', 'state_county' ) );
		$values['country_region']      = NXTAF_Config::normalize_country_region_value(
			$this->get_first_non_empty_user_meta( $user_id, array( 'billing_country', 'country_region' ) )
		);
		$values['postcode_zip']        = $this->get_first_non_empty_user_meta( $user_id, array( 'billing_postcode', 'postcode_zip' ) );

		return $values;
	}

	/**
	 * Get current visitor email when logged in.
	 *
	 * @return string
	 */
	protected function get_current_user_email() {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$current_user = wp_get_current_user();

		if ( ! $current_user instanceof WP_User ) {
			return '';
		}

		return sanitize_email( (string) $current_user->user_email );
	}

	/**
	 * Get current visitor login when logged in.
	 *
	 * @return string
	 */
	protected function get_current_user_login() {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$current_user = wp_get_current_user();

		if ( ! $current_user instanceof WP_User ) {
			return '';
		}

		return NXTAF_Sanitizer::clean_affiliate_username( $current_user->user_login );
	}

	/**
	 * Resolve the current visitor affiliate, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	protected function resolve_current_affiliate() {
		if ( ! is_user_logged_in() || ! $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return null;
		}

		$current_user = wp_get_current_user();
		$user_id      = $current_user instanceof WP_User ? absint( $current_user->ID ) : 0;
		$email        = $current_user instanceof WP_User ? sanitize_email( (string) $current_user->user_email ) : '';
		$affiliate    = $user_id > 0 ? $this->identity_resolver->get_affiliate_by_wp_user_id( $user_id, true ) : null;

		if ( empty( $affiliate ) && '' !== $email ) {
			$affiliate = $this->identity_resolver->get_affiliate_by_email( $email, true );

			if ( ! empty( $affiliate ) && $this->affiliate_service instanceof NXTAF_Affiliate_Service ) {
				$affiliate = $this->affiliate_service->maybe_link_affiliate_to_wp_user( $affiliate, $user_id, $email );
			}
		}

		return is_array( $affiliate ) ? $affiliate : null;
	}

	/**
	 * Resolve one application by email.
	 *
	 * @param  string $email Email address.
	 * @return array<string, mixed>|null
	 */
	protected function resolve_application_by_email( $email ) {
		if ( '' === $email || ! $this->application_dao instanceof NXTAF_Application_DAO ) {
			return null;
		}

		$application = $this->application_dao->get_application_by_email( $email );
		return is_array( $application ) ? $application : null;
	}

	/**
	 * Build shortcode context for an existing affiliate.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return array<string, mixed>
	 */
	protected function build_affiliate_context( $affiliate ) {
		$affiliate_status = isset( $affiliate['affiliate_status'] ) ? (string) $affiliate['affiliate_status'] : '';
		$portal_status    = isset( $affiliate['portal_status'] ) ? (string) $affiliate['portal_status'] : '';
		$message          = __( 'You are already registered as an affiliate.', 'nxt-affiliate' );

		if ( 'pending_setup' === $affiliate_status ) {
			$message = __( 'Your affiliate account is approved and is being prepared.', 'nxt-affiliate' );
		} elseif ( 'disabled' === $portal_status ) {
			$message = __( 'You are already registered as an affiliate, but portal access is currently disabled.', 'nxt-affiliate' );
		} elseif ( 'pending' === $portal_status ) {
			$message = __( 'You are already registered as an affiliate, and your portal access is pending.', 'nxt-affiliate' );
		} elseif ( in_array( $affiliate_status, array( 'inactive', 'suspended', 'blocked' ), true ) ) {
			/* translators: %s: affiliate status label */
			$message = sprintf( __( 'You are already registered as an affiliate. Current account status: %s.', 'nxt-affiliate' ), NXTAF_Config::get_affiliate_status_label( $affiliate_status ) );
		}

		return array(
			'render_mode'    => 'affiliate_exists',
			'status_title'   => __( 'Affiliate Account Found', 'nxt-affiliate' ),
			'status_message' => $message,
			'action_label'   => __( 'Go to Affiliate Portal', 'nxt-affiliate' ),
			'action_url'     => $this->get_affiliate_dashboard_url(),
		);
	}

	/**
	 * Build shortcode context for an existing application.
	 *
	 * @param  array $application Application row.
	 * @return array<string, mixed>
	 */
	protected function build_application_context( $application ) {
		$status  = isset( $application['status'] ) ? (string) $application['status'] : '';
		$title   = __( 'Application Found', 'nxt-affiliate' );
		$message = __( 'You have already submitted an affiliate application.', 'nxt-affiliate' );

		if ( in_array( $status, array( 'pending', 'pending_info' ), true ) ) {
			$title = __( 'Application Under Review', 'nxt-affiliate' );
			if ( 'pending_info' === $status ) {
				/* translators: %s: application status label */
				$message = sprintf( __( 'Your affiliate application is currently %s. We have sent an email to your registered email.', 'nxt-affiliate' ), NXTAF_Config::get_status_label( $status ) );
			} else {
				/* translators: %s: application status label */
				$message = sprintf( __( 'Your affiliate application is currently %s.', 'nxt-affiliate' ), NXTAF_Config::get_status_label( $status ) );
			}
		} elseif ( 'approved' === $status ) {
			$title   = __( 'Application Approved', 'nxt-affiliate' );
			$message = __( 'Your affiliate application was approved, and your affiliate account is being prepared.', 'nxt-affiliate' );
		} elseif ( in_array( $status, array( 'rejected', 'blocked' ), true ) ) {
			$title = __( 'Application Restricted', 'nxt-affiliate' );
			/* translators: %s: application status label */
			$message = sprintf( __( 'Your affiliate application status is %s.', 'nxt-affiliate' ), NXTAF_Config::get_status_label( $status ) );
		}

		return array(
			'render_mode'    => 'application_exists',
			'status_title'   => $title,
			'status_message' => $message,
			'action_label'   => '',
			'action_url'     => '',
		);
	}

	/**
	 * Get the first non-empty user-meta value from a list of keys.
	 *
	 * @param  int      $user_id User ID.
	 * @param  string[] $keys    Meta keys.
	 * @return string
	 */
	protected function get_first_non_empty_user_meta( $user_id, $keys ) {
		foreach ( (array) $keys as $key ) {
			$value = sanitize_text_field( (string) get_user_meta( $user_id, (string) $key, true ) );

			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Get the current frontend URL.
	 *
	 * @return string
	 */
	protected function get_current_frontend_url() {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = sanitize_text_field( $this->get_server_value( 'HTTP_HOST', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$uri    = (string) $this->get_server_value( 'REQUEST_URI', FILTER_SANITIZE_URL );

		if ( '' === $host ) {
			return home_url( '/' );
		}

		$uri = '/' . ltrim( $uri, '/' );

		return wp_validate_redirect( $scheme . $host . $uri, home_url( '/' ) );
	}

	/**
	 * Get one sanitized server value as a scalar string.
	 *
	 * @param  string $key       Server key.
	 * @param  int    $filter_id Filter identifier.
	 * @return string
	 */
	protected function get_server_value( $key, $filter_id ) {
		$value = filter_input( INPUT_SERVER, $key, $filter_id, FILTER_REQUIRE_SCALAR );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Resolve the affiliate dashboard URL from the published shortcode page.
	 *
	 * @return string
	 */
	protected function get_affiliate_dashboard_url() {
		static $dashboard_url = null;

		if ( null !== $dashboard_url ) {
			return $dashboard_url;
		}

		$dashboard_url = NXTAF_Config::get_affiliate_portal_page_url();

		if ( '' !== $dashboard_url ) {
			return $dashboard_url;
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				's'              => 'nxtaf_affiliate_dashboard',
			)
		);

		foreach ( $pages as $page ) {
			if ( ! $page instanceof WP_Post ) {
				continue;
			}

			if ( has_shortcode( (string) $page->post_content, 'nxtaf_affiliate_dashboard' ) ) {
				$dashboard_url = get_permalink( $page );
				break;
			}
		}

		return is_string( $dashboard_url ) ? $dashboard_url : '';
	}
}
