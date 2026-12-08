<?php
/**
 * AJAX Handler
 *
 * Handles form submission via AJAX.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Classes;

use MobiusStudio\SweipeWidgets\Forms\Module;

/**
 * Class AjaxHandler
 *
 * Handles AJAX form submissions.
 */
class AjaxHandler {

	/**
	 * Elementor widget type of the form widget. Must match FormWidget::get_name(); a string
	 * rather than the class constant so this handler never loads an Elementor class.
	 *
	 * @var string
	 */
	public const FORM_WIDGET_TYPE = 'sweipe-form';

	/**
	 * Forms module instance.
	 *
	 * @var Module
	 */
	private Module $module;

	/**
	 * Whether the submission is successful.
	 *
	 * @var bool
	 */
	private bool $is_success = true;

	/**
	 * Error messages.
	 *
	 * @var array<string, string>
	 */
	private array $errors = array();

	/**
	 * Success messages.
	 *
	 * @var array<string>
	 */
	private array $success_messages = array();

	/**
	 * The form's own settings for this submission.
	 *
	 * #412, found by #411's DEAD sweep. `success_message` was read; `error_message` and
	 * `required_message` were registered, defaulted, written by `el_form()` on every shipped
	 * demo and read by NOTHING — the form answered with a hard-coded English string, so a
	 * buyer filling in either field, or a translated site, got the library's words back. The
	 * settings were a local variable that never reached the two places that needed them.
	 *
	 * @var array<string, mixed>
	 */
	private array $form_settings = array();

	/**
	 * Admin error messages (not shown to users).
	 *
	 * @var array<string>
	 */
	private array $admin_errors = array();

	/**
	 * Response data.
	 *
	 * @var array<string, mixed>
	 */
	private array $response_data = array();

	/**
	 * Current form record.
	 *
	 * @var FormRecord|null
	 */
	private ?FormRecord $record = null;

	/**
	 * Constructor.
	 *
	 * @param Module $module Forms module instance.
	 */
	public function __construct( Module $module ) {
		$this->module = $module;

		add_action( 'wp_ajax_sweipe_form_submit', array( $this, 'handle_submit' ) );
		add_action( 'wp_ajax_nopriv_sweipe_form_submit', array( $this, 'handle_submit' ) );
	}

	/**
	 * Handle form submission.
	 *
	 * @return void
	 */
	public function handle_submit(): void {
		// Reset state.
		$this->reset();

		// Verify nonce.
		if ( ! $this->verify_nonce() ) {
			$this->add_error( 'security', __( 'Security check failed. Please refresh the page and try again.', 'sweipe-widgets-for-elementor' ) );
			$this->send_response();
			return;
		}

		// Check honeypot.
		if ( $this->is_spam() ) {
			// Silently fail for bots.
			$this->add_success_message( __( 'Thank you for your submission.', 'sweipe-widgets-for-elementor' ) );
			$this->send_response();
			return;
		}

		// Get form data.
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_nonce() above.
		$form_id = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_nonce() above.

		if ( ! $post_id || ! $form_id ) {
			$this->add_error( 'form', __( 'Invalid form submission.', 'sweipe-widgets-for-elementor' ) );
			$this->send_response();
			return;
		}

		// Get form settings from Elementor.
		$form_settings = $this->get_form_settings( $post_id, $form_id );

		if ( ! $form_settings ) {
			$this->add_error( 'form', __( 'Form not found.', 'sweipe-widgets-for-elementor' ) );
			$this->send_response();
			return;
		}

		// Create form record.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$sent_data    = $this->get_sent_data();
		$this->form_settings = $form_settings;
		$this->record        = new FormRecord( $sent_data, $form_settings );

		/**
		 * Fires before form validation.
		 *
		 * @param FormRecord  $record  Form record.
		 * @param AjaxHandler $handler AJAX handler.
		 */
		do_action( 'sweipe_forms/pre_validation', $this->record, $this );

		// Validate fields.
		$this->validate_fields();

		if ( ! $this->is_success ) {
			$this->send_response();
			return;
		}

		// Sanitize and process fields.
		$this->process_fields();

		/**
		 * Fires after field processing, before actions.
		 *
		 * @param FormRecord  $record  Form record.
		 * @param AjaxHandler $handler AJAX handler.
		 */
		do_action( 'sweipe_forms/after_processing', $this->record, $this );

		// Save to database if enabled.
		if ( $this->should_store_submission( $form_settings ) ) {
			$this->store_submission();
		}

		// Run form actions.
		$this->run_actions( $form_settings );

		// Set success message.
		$success_message = $form_settings['success_message'] ?? __( 'Your form was submitted successfully.', 'sweipe-widgets-for-elementor' );
		$this->add_success_message( $success_message );

		/**
		 * Fires after form submission is complete.
		 *
		 * @param FormRecord  $record  Form record.
		 * @param AjaxHandler $handler AJAX handler.
		 */
		do_action( 'sweipe_forms/form_submitted', $this->record, $this );

		$this->send_response();
	}

	/**
	 * Reset handler state.
	 *
	 * @return void
	 */
	private function reset(): void {
		$this->is_success        = true;
		$this->errors            = array();
		$this->success_messages  = array();
		$this->form_settings     = array();
		$this->admin_errors      = array();
		$this->response_data     = array();
		$this->record            = null;
	}

	/**
	 * Verify nonce.
	 *
	 * @return bool
	 */
	private function verify_nonce(): bool {
		// Check for nonce in either 'nonce' (from JS) or '_wpnonce' (from HTML form) field.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- We are about to verify the nonce.
		if ( isset( $_POST['nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
			// JS-passed nonce uses 'sweipe_form_nonce' action.
			return wp_verify_nonce( $nonce, 'sweipe_form_nonce' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- We are about to verify the nonce.
		if ( isset( $_POST['_wpnonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
			// HTML form nonce uses 'sweipe_form_submit' action.
			return wp_verify_nonce( $nonce, 'sweipe_form_submit' );
		}

		return false;
	}

	/**
	 * Check if submission is spam (honeypot).
	 *
	 * @return bool
	 */
	private function is_spam(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_submit.
		if ( isset( $_POST['sweipe_hp_field'] ) && '' !== $_POST['sweipe_hp_field'] ) {
			return true;
		}

		return false;
	}

	/**
	 * Get sanitized sent data.
	 *
	 * @return array
	 */
	private function get_sent_data(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_submit.
		$data = array(
			'form_id'     => isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '',
			'post_id'     => isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0,
			'form_fields' => array(),
		);

		if ( isset( $_POST['form_fields'] ) && is_array( $_POST['form_fields'] ) ) {
			$data['form_fields'] = map_deep( wp_unslash( $_POST['form_fields'] ), 'sanitize_text_field' );
		}
		// phpcs:enable

		return $data;
	}

	/**
	 * Get form settings from Elementor document.
	 *
	 * The endpoint is open to guests and both IDs come from the request, so the post has to
	 * be one the visitor could have seen the form on, and the element has to be a form. The
	 * document of a draft, private or password-protected page used to be read for anyone,
	 * and an element that was not a form ran the default email action with its settings.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $form_id Form widget ID.
	 * @return array|null
	 */
	private function get_form_settings( int $post_id, string $form_id ): ?array {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return null;
		}

		$post = get_post( $post_id );

		if ( ! $post || ! $this->can_submit_to( $post ) ) {
			return null;
		}

		$document = \Elementor\Plugin::$instance->documents->get( $post_id );

		if ( ! $document ) {
			return null;
		}

		$elements = $document->get_elements_data();

		if ( ! is_array( $elements ) ) {
			return null;
		}

		return $this->find_form_element( $elements, $form_id );
	}

	/**
	 * Whether this request may submit a form that lives on the post: it is published and
	 * publicly viewable (and its password, if any, has been entered), or the current user can
	 * edit it — which keeps the editor's own preview of a draft working.
	 *
	 * @param \WP_Post $post Post the form was rendered on.
	 * @return bool
	 */
	private function can_submit_to( \WP_Post $post ): bool {
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}

		return 'publish' === get_post_status( $post )
			&& is_post_publicly_viewable( $post )
			&& ! post_password_required( $post );
	}

	/**
	 * Recursively find form element in Elementor data.
	 *
	 * Only a form widget counts: an ID that belongs to any other element is not a form.
	 *
	 * @param array  $elements Elements data.
	 * @param string $form_id  Form widget ID.
	 * @return array|null
	 */
	private function find_form_element( array $elements, string $form_id ): ?array {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['id'] ) && $element['id'] === $form_id ) {
				$is_form = 'widget' === ( $element['elType'] ?? '' )
					&& self::FORM_WIDGET_TYPE === ( $element['widgetType'] ?? '' );

				return $is_form && isset( $element['settings'] ) && is_array( $element['settings'] )
					? $element['settings']
					: null;
			}

			if ( ! empty( $element['elements'] ) ) {
				$found = $this->find_form_element( $element['elements'], $form_id );
				if ( $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Validate all fields.
	 *
	 * @return void
	 */
	private function validate_fields(): void {
		$fields = $this->record->get_fields();

		foreach ( $fields as $field_id => $field ) {
			// Files arrive in $_FILES, not among the posted values, so an upload field's value
			// is empty here whatever was sent. UploadField::validation() does its own required
			// check; the two below failed every required upload and skipped every optional one.
			$is_upload = 'upload' === $field['type'];

			// Required check.
			if ( ! $is_upload && $field['required'] && '' === $field['value'] ) {
				$this->add_error( $field_id, $this->required_message( $field ) );
				continue;
			}

			// Skip empty non-required fields.
			if ( ! $is_upload && '' === $field['value'] ) {
				continue;
			}

			/**
			 * Fires for field-specific validation.
			 *
			 * @param array       $field   Field data.
			 * @param FormRecord  $record  Form record.
			 * @param AjaxHandler $handler AJAX handler.
			 */
			do_action( "sweipe_forms/validation/{$field['type']}", $field, $this->record, $this );
		}

		/**
		 * Fires for global form validation.
		 *
		 * @param FormRecord  $record  Form record.
		 * @param AjaxHandler $handler AJAX handler.
		 */
		do_action( 'sweipe_forms/validation', $this->record, $this );
	}

	/**
	 * The error for a required field left empty.
	 *
	 * #412: the widget's own `required_message` if the buyer set one. It carries no `%s`, so a
	 * filled-in message is used verbatim and the labelled default is the fallback rather than a
	 * format string forced onto someone else's words.
	 *
	 * @param array $field Field data.
	 * @return string
	 */
	public function required_message( array $field ): string {
		$custom = trim( (string) ( $this->form_settings['required_message'] ?? '' ) );

		return '' !== $custom ? $custom : sprintf(
			/* translators: %s: field label */
			__( '%s is required.', 'sweipe-widgets-for-elementor' ),
			$field['label'] ?: __( 'This field', 'sweipe-widgets-for-elementor' )
		);
	}

	/**
	 * Process all fields (sanitize and transform).
	 *
	 * @return void
	 */
	private function process_fields(): void {
		$fields = $this->record->get_fields();

		foreach ( $fields as $field_id => $field ) {
			// Apply field-specific sanitization.
			$sanitized_value = apply_filters(
				"sweipe_forms/sanitize/{$field['type']}",
				$field['value'],
				$field
			);

			$this->record->set_field_value( $field_id, $sanitized_value );

			/**
			 * Fires for field-specific processing.
			 *
			 * @param array       $field   Field data.
			 * @param FormRecord  $record  Form record.
			 * @param AjaxHandler $handler AJAX handler.
			 */
			do_action( "sweipe_forms/process/{$field['type']}", $field, $this->record, $this );
		}
	}

	/**
	 * Check if submissions should be stored.
	 *
	 * @param array $form_settings Form settings.
	 * @return bool
	 */
	private function should_store_submission( array $form_settings ): bool {
		// Always store by default, can be disabled via filter.
		$store = true;

		/**
		 * Filter whether to store the submission.
		 *
		 * @param bool       $store         Whether to store.
		 * @param array      $form_settings Form settings.
		 * @param FormRecord $record        Form record.
		 */
		return apply_filters( 'sweipe_forms/store_submission', $store, $form_settings, $this->record );
	}

	/**
	 * Store submission in database.
	 *
	 * @return void
	 */
	private function store_submission(): void {
		$submissions_manager = $this->module->get_submissions_manager();
		$submission_id       = $submissions_manager->save( $this->record );

		if ( $submission_id ) {
			$this->add_response_data( 'submission_id', $submission_id );
		}
	}

	/**
	 * Run form actions.
	 *
	 * @param array $form_settings Form settings.
	 * @return void
	 */
	private function run_actions( array $form_settings ): void {
		$actions = $form_settings['submit_actions'] ?? array( 'email' );

		if ( ! is_array( $actions ) ) {
			$actions = array( $actions );
		}

		foreach ( $actions as $action_name ) {
			$action = $this->module->get_action( $action_name );

			if ( ! $action ) {
				continue;
			}

			try {
				$action->run( $this->record, $this );

				/**
				 * Fires after an action runs.
				 *
				 * @param string                                              $action_name Action name.
				 * @param \MobiusStudio\SweipeWidgets\Forms\Actions\AbstractAction $action      Action instance.
				 * @param FormRecord                                          $record      Form record.
				 * @param AjaxHandler                                         $handler     AJAX handler.
				 */
				do_action( 'sweipe_forms/action/after_run', $action_name, $action, $this->record, $this );
			} catch ( \Exception $e ) {
				$this->add_admin_error(
					sprintf(
						/* translators: 1: action name, 2: error message */
						__( 'Action "%1$s" failed: %2$s', 'sweipe-widgets-for-elementor' ),
						$action_name,
						$e->getMessage()
					)
				);
			}
		}
	}

	/**
	 * Add an error for a specific field.
	 *
	 * @param string $field_id Field ID or error key.
	 * @param string $message  Error message.
	 * @return void
	 */
	public function add_error( string $field_id, string $message ): void {
		$this->is_success           = false;
		$this->errors[ $field_id ] = $message;
	}

	/**
	 * Add a success message.
	 *
	 * @param string $message Success message.
	 * @return void
	 */
	public function add_success_message( string $message ): void {
		$this->success_messages[] = $message;
	}

	/**
	 * Add an admin error (not shown to users).
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	public function add_admin_error( string $message ): void {
		$this->admin_errors[] = $message;
	}

	/**
	 * Add response data.
	 *
	 * @param string $key   Data key.
	 * @param mixed  $value Data value.
	 * @return void
	 */
	public function add_response_data( string $key, $value ): void {
		$this->response_data[ $key ] = $value;
	}

	/**
	 * Get current form record.
	 *
	 * @return FormRecord|null
	 */
	public function get_record(): ?FormRecord {
		return $this->record;
	}

	/**
	 * Check if there are errors.
	 *
	 * @return bool
	 */
	public function has_errors(): bool {
		return ! $this->is_success || ! empty( $this->errors );
	}

	/**
	 * Send JSON response.
	 *
	 * @return void
	 */
	private function send_response(): void {
		if ( $this->is_success && empty( $this->errors ) ) {
			$message = ! empty( $this->success_messages )
				? implode( ' ', $this->success_messages )
				: __( 'Your form was submitted successfully.', 'sweipe-widgets-for-elementor' );

			$data = array_merge(
				array( 'message' => $message ),
				$this->response_data
			);

			wp_send_json_success( $data );
		} else {
			// #412: the widget's `error_message`, which was registered and read by nothing.
			$custom  = trim( (string) ( $this->form_settings['error_message'] ?? '' ) );
			$message = '' !== $custom ? $custom : __( 'There was an error with your submission.', 'sweipe-widgets-for-elementor' );

			$data = array(
				'message' => $message,
				'errors'  => $this->errors,
			);

			// Surface internal action names / exception messages only to administrators when
			// debug mode is on. Exposing them to anonymous form submitters (the previous
			// behaviour whenever WP_DEBUG was true — common on staging that gets accidentally
			// promoted to production) leaks internal structure to attackers.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && current_user_can( 'manage_options' ) && ! empty( $this->admin_errors ) ) {
				$data['admin_errors'] = $this->admin_errors;
			}

			wp_send_json_error( $data );
		}
	}
}
