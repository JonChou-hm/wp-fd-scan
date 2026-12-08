<?php
/**
 * Frontend RSVP form shortcode and AJAX handler.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_RSVP_Form' ) ) {

	/**
	 * Public RSVP form: [zozo_event_rsvp_form] / [zozo_event_rsvp_form event_id="123"].
	 */
	class Zeventra_EB_RSVP_Form {

		/**
		 * Event IDs already rendered in this request (prevents duplicate forms).
		 *
		 * @var array<int,bool>
		 */
		private static $rendered_events = array();

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_shortcode( 'zozo_event_rsvp_form', array( $this, 'render_form' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
			add_action( 'wp_ajax_zozo_submit_rsvp', array( $this, 'ajax_submit' ) );
			add_action( 'wp_ajax_nopriv_zozo_submit_rsvp', array( $this, 'ajax_submit' ) );
		}

		/**
		 * Shared form HTML for shortcode and single-event layout (no shortcode recursion).
		 *
		 * @param int  $event_id        Event ID.
		 * @param bool $require_enabled Kept for callers; enablement is always required.
		 * @return string
		 */
		public static function get_form_html( $event_id, $require_enabled = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			$event_id = absint( $event_id );
			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return '';
			}

			// Master switch: only `_zozo_enable_rsvp` = 1 may render (layout, shortcode, any path).
			if (
				! class_exists( 'Zeventra_EB_RSVP_Admin' ) ||
				! Zeventra_EB_RSVP_Admin::is_rsvp_enabled( $event_id )
			) {
				return '';
			}

			if ( ! empty( self::$rendered_events[ $event_id ] ) ) {
				return '';
			}

			$html = self::build_form_markup( $event_id );
			if ( '' !== $html ) {
				self::$rendered_events[ $event_id ] = true;
			}
			return $html;
		}

		/**
		 * Register CSS/JS (enqueued when shortcode renders).
		 *
		 * @return void
		 */
		public function register_assets() {
			wp_register_style(
				'zeventra-rsvp-frontend',
				ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-frontend.css',
				array(),
				defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0'
			);
			wp_register_script(
				'zeventra-rsvp-frontend',
				ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-frontend.js',
				array( 'jquery' ),
				defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0',
				true
			);
		}

		/**
		 * Resolve event ID from shortcode attr or singular event context.
		 *
		 * @param array $atts Shortcode attributes.
		 * @return int
		 */
		private function resolve_event_id( $atts ) {
			$atts = shortcode_atts(
				array(
					'event_id' => 0,
				),
				$atts,
				'zozo_event_rsvp_form'
			);

			$event_id = absint( $atts['event_id'] );

			// Explicit event_id: validate strictly; do not fall back to the current page.
			if ( $event_id > 0 ) {
				return ( 'zozo_event' === get_post_type( $event_id ) ) ? $event_id : 0;
			}

			if ( is_singular( 'zozo_event' ) ) {
				return absint( get_queried_object_id() );
			}

			return 0;
		}

		/**
		 * Render the RSVP form (shortcode).
		 *
		 * @param array $atts Attributes.
		 * @return string
		 */
		public function render_form( $atts ) {
			$event_id = $this->resolve_event_id( $atts );
			if ( ! $event_id ) {
				if ( current_user_can( 'edit_events' ) || current_user_can( 'manage_options' ) ) {
					return '<p class="zeventra-rsvp-notice zeventra-rsvp-notice--error">' .
						esc_html__( 'RSVP form: no event found. Place this shortcode on an event page or pass event_id.', 'zeventra' ) .
						'</p>';
				}
				return '';
			}

			return self::get_form_html( $event_id, true );
		}

		/**
		 * Build form markup and enqueue assets.
		 *
		 * @param int $event_id Event ID.
		 * @return string
		 */
		private static function build_form_markup( $event_id ) {
			$event_id = absint( $event_id );
			if ( ! $event_id ) {
				return '';
			}

			// Ensure assets are registered even if wp_enqueue_scripts already fired.
			if ( ! wp_style_is( 'zeventra-rsvp-frontend', 'registered' ) ) {
				wp_register_style(
					'zeventra-rsvp-frontend',
					ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-frontend.css',
					array(),
					defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0'
				);
			}
			if ( ! wp_script_is( 'zeventra-rsvp-frontend', 'registered' ) ) {
				wp_register_script(
					'zeventra-rsvp-frontend',
					ZEVENTRA_PLUGIN_URL . 'rsvp/assets/rsvp-frontend.js',
					array( 'jquery' ),
					defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0',
					true
				);
			}

			wp_enqueue_style( 'zeventra-rsvp-frontend' );
			wp_enqueue_script( 'zeventra-rsvp-frontend' );
			wp_localize_script(
				'zeventra-rsvp-frontend',
				'zeventraRsvp',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'zozo_rsvp_submit' ),
					'i18n'    => array(
						'sending' => __( 'Sending…', 'zeventra' ),
						'error'   => __( 'Something went wrong. Please try again.', 'zeventra' ),
					),
				)
			);

			$labels      = Zeventra_EB_RSVP_CPT::get_event_option_labels( $event_id );
			$event_title = get_the_title( $event_id );
			$form_id     = 'zeventra-rsvp-' . $event_id;

			if ( empty( $labels ) ) {
				return '';
			}

			ob_start();
			?>
			<div class="zeventra-rsvp" id="<?php echo esc_attr( $form_id ); ?>" data-event-id="<?php echo esc_attr( (string) $event_id ); ?>">
				<div class="zeventra-rsvp__inner">
					<h3 class="zeventra-rsvp__title"><?php echo esc_html__( 'RSVP', 'zeventra' ); ?></h3>
					<p class="zeventra-rsvp__intro">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: event title */
								__( 'Let us know if you plan to attend “%s”.', 'zeventra' ),
								$event_title
							)
						);
						?>
					</p>
					<form class="zeventra-rsvp__form" method="post" action="" novalidate>
						<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event_id ); ?>" />
						<p class="zeventra-rsvp__field">
							<label for="<?php echo esc_attr( $form_id ); ?>-name"><?php echo esc_html__( 'Name', 'zeventra' ); ?> <span class="required">*</span></label>
							<input type="text" id="<?php echo esc_attr( $form_id ); ?>-name" name="rsvp_name" required maxlength="120" autocomplete="name" />
						</p>
						<p class="zeventra-rsvp__field">
							<label for="<?php echo esc_attr( $form_id ); ?>-email"><?php echo esc_html__( 'Email', 'zeventra' ); ?> <span class="required">*</span></label>
							<input type="email" id="<?php echo esc_attr( $form_id ); ?>-email" name="rsvp_email" required maxlength="200" autocomplete="email" />
						</p>
						<fieldset class="zeventra-rsvp__field zeventra-rsvp__response">
							<legend><?php echo esc_html__( 'Your response', 'zeventra' ); ?> <span class="required">*</span></legend>
							<?php foreach ( $labels as $value => $label ) : ?>
								<label class="zeventra-rsvp__choice">
									<input type="radio" name="rsvp_response" value="<?php echo esc_attr( $value ); ?>" required />
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="zeventra-rsvp__actions">
							<button type="submit" class="zeventra-rsvp__submit button"><?php echo esc_html__( 'Submit', 'zeventra' ); ?></button>
						</p>
						<p class="zeventra-rsvp__notice"><i class="fa-solid fa-circle-exclamation me-1"></i><?php echo esc_html__( 'This is an RSVP only — not a ticket purchase.', 'zeventra' ); ?></p>
						<div class="zeventra-rsvp__feedback" role="status" aria-live="polite" hidden></div>
					</form>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		/**
		 * Client IP for throttling (not shown publicly).
		 *
		 * @return string
		 */
		private function get_client_ip() {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			return $ip;
		}

		/**
		 * Throttle transient key for event + IP.
		 *
		 * @param int    $event_id Event ID.
		 * @param string $ip IP.
		 * @return string
		 */
		private function throttle_key( $event_id, $ip ) {
			return 'zozo_rsvp_throttle_' . md5( absint( $event_id ) . '|' . (string) $ip );
		}

		/**
		 * Whether this IP recently submitted successfully for the event.
		 *
		 * @param int    $event_id Event ID.
		 * @param string $ip IP.
		 * @return bool True if blocked.
		 */
		private function is_throttled( $event_id, $ip ) {
			return (bool) get_transient( $this->throttle_key( $event_id, $ip ) );
		}

		/**
		 * Mark a successful submit for throttle window (30 seconds).
		 *
		 * @param int    $event_id Event ID.
		 * @param string $ip IP.
		 * @return void
		 */
		private function mark_throttled( $event_id, $ip ) {
			set_transient( $this->throttle_key( $event_id, $ip ), 1, 30 );
		}

		/**
		 * AJAX submit handler.
		 *
		 * @return void
		 */
		public function ajax_submit() {
			check_ajax_referer( 'zozo_rsvp_submit', 'nonce' );

			$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
			$name     = isset( $_POST['rsvp_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rsvp_name'] ) ) : '';
			$email    = isset( $_POST['rsvp_email'] ) ? sanitize_email( wp_unslash( $_POST['rsvp_email'] ) ) : '';
			$response = isset( $_POST['rsvp_response'] ) ? sanitize_key( wp_unslash( $_POST['rsvp_response'] ) ) : '';
			$ip       = $this->get_client_ip();

			// Master switch: require `_zozo_enable_rsvp` = 1 (blocks stale forms after disable).
			if (
				! $event_id ||
				! class_exists( 'Zeventra_EB_RSVP_Admin' ) ||
				! Zeventra_EB_RSVP_Admin::is_rsvp_enabled( $event_id )
			) {
				wp_send_json_error(
					array(
						'message' => __( 'RSVP is not available for this event.', 'zeventra' ),
					),
					403
				);
			}

			/*
			 * Throttle new RSVPs from the same IP/event. Allow updates / identical
			 * resubmits for an existing event+email so duplicate policy can respond.
			 */
			$existing_id = ( $event_id && $email )
				? Zeventra_EB_RSVP_CPT::find_by_event_email( $event_id, $email )
				: 0;
			if ( ! $existing_id && $this->is_throttled( $event_id, $ip ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Please wait a moment before submitting again.', 'zeventra' ),
					),
					429
				);
			}

			$result = Zeventra_EB_RSVP_CPT::save_response(
				array(
					'event_id' => $event_id,
					'name'     => $name,
					'email'    => $email,
					'response' => $response,
					'ip'       => $ip,
				)
			);

			if ( empty( $result['ok'] ) ) {
				wp_send_json_error(
					array(
						'message' => $result['message'],
					)
				);
			}

			if ( 'created' === $result['action'] ) {
				$this->mark_throttled( $event_id, $ip );
			}

			$email_note = '';

			if ( in_array( $result['action'], array( 'created', 'updated' ), true ) ) {
				/**
				 * Confirmation email. Delivery failure must not delete the saved RSVP.
				 *
				 * @param int    $rsvp_id RSVP post ID.
				 * @param string $action  created|updated.
				 */
				do_action( 'zozo_rsvp_send_confirmation', $result['rsvp_id'], $result['action'] );

				$status = (string) get_post_meta( $result['rsvp_id'], Zeventra_EB_RSVP_CPT::META_EMAIL_STATUS, true );
				if ( 'failed' === $status ) {
					$email_note = __( ' Your RSVP was saved, but the confirmation email could not be sent.', 'zeventra' );
				}
			}

			$email_status = (string) get_post_meta( $result['rsvp_id'], Zeventra_EB_RSVP_CPT::META_EMAIL_STATUS, true );

			wp_send_json_success(
				array(
					'message'    => $result['message'] . $email_note,
					'action'     => $result['action'],
					'rsvp_id'    => $result['rsvp_id'],
					'email_sent' => ( 'sent' === $email_status ),
				)
			);
		}
	}

	new Zeventra_EB_RSVP_Form();
}
