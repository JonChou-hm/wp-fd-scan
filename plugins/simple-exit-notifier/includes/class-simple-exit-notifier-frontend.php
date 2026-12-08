<?php
/**
 * Frontend functionality class.
 *
 * @package SimpleExitNotifier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CHRSSEN_Frontend
 *
 * Handles frontend modal display and script loading.
 *
 * @since 1.0.0
 */
class CHRSSEN_Frontend {

	/**
	 * Default settings values.
	 *
	 * @since 2.0.0
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults = [
		// General.
		'enabled'               => 1,
		'trigger_class'         => '',
		'heading'               => '',
		'message'               => '',
		'proceed_text'          => '',
		'cancel_text'           => '',
		'display_external_link' => 0,
		// Custom Popup.
		'custom_popup_enabled'  => 0,
		'custom_popup_class'    => '',
		'custom_popup_heading'  => '',
		'custom_popup_message'  => '',
		'custom_popup_proceed'  => '',
		'custom_popup_cancel'   => '',
		// Appearance.
		'header_bg_color'       => '#cccccc',
		'header_text_color'     => '#000000',
		'body_bg_color'         => '#ffffff',
		'body_text_color'       => '#000000',
		'proceed_bg_color'      => '#4caf50',
		'proceed_text_color'    => '#ffffff',
		'cancel_bg_color'       => '#f44336',
		'cancel_text_color'     => '#ffffff',
		'overlay_opacity'       => '0.7',
		'modal_width'           => '600',
		'animation_style'       => 'fade',
		'custom_css'            => '',
		// Behavior.
		'delay_enabled'         => 0,
		'delay_seconds'         => 5,
		'remember_enabled'      => 0,
		'remember_duration'     => 'session',
		'link_icon_enabled'     => 0,
		'link_icon_position'    => 'after',
		// Exclusions.
		'exception_classes'     => 'noexit',
		'whitelisted_domains'   => '',
		'excluded_pages'        => [],
	];

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'chrssen_enqueue_scripts' ] );
		add_action( 'wp_footer', [ $this, 'chrssen_add_modal_html' ] );
	}

	/**
	 * Get option value with default fallback.
	 *
	 * @since 2.0.0
	 *
	 * @param string $key Option key without prefix.
	 *
	 * @return mixed Option value.
	 */
	private function get_option( string $key ) {
		$default = $this->defaults[ $key ] ?? '';
		return get_option( 'chrssen_' . $key, $default );
	}

	/**
	 * Check if the notifier should be disabled on this page.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if disabled, false otherwise.
	 */
	private function is_disabled(): bool {
		// Check global enable setting.
		// If option doesn't exist (false), treat as enabled (default behavior).
		// Only disable if explicitly set to 0.
		$enabled = get_option( 'chrssen_enabled', 1 );
		if ( 0 === (int) $enabled ) {
			return true;
		}

		// Check excluded pages.
		$excluded_pages = $this->get_option( 'excluded_pages' );
		if ( ! empty( $excluded_pages ) && is_array( $excluded_pages ) ) {
			$current_page_id = get_queried_object_id();
			if ( in_array( $current_page_id, $excluded_pages, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue frontend scripts and styles.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function chrssen_enqueue_scripts(): void {
		if ( is_admin() || $this->is_disabled() ) {
			return;
		}

		wp_enqueue_script(
			'chrssen-frontend',
			CHRSSEN_PLUGIN_URL . 'assets/js/frontend.js',
			[ 'jquery' ],
			CHRSSEN_VERSION,
			true
		);

		wp_enqueue_style(
			'chrssen-frontend',
			CHRSSEN_PLUGIN_URL . 'assets/css/frontend.css',
			[],
			CHRSSEN_VERSION
		);

		// Get exception classes - support both old and new options for backward compatibility.
		$exception_classes = $this->get_option( 'exception_classes' );
		if ( empty( $exception_classes ) ) {
			$exception_classes = get_option( 'chrssen_exception_class', 'noexit' );
		}

		// Parse exception classes (comma or newline separated).
		$classes_array = preg_split( '/[\s,]+/', $exception_classes, -1, PREG_SPLIT_NO_EMPTY );
		$classes_array = array_map( 'trim', $classes_array );
		$classes_array = array_filter( $classes_array );
		if ( empty( $classes_array ) ) {
			$classes_array = [ 'noexit' ];
		}

		// Parse whitelisted domains.
		$whitelisted_domains = $this->get_option( 'whitelisted_domains' );
		$domains_array       = preg_split( '/[\s,]+/', $whitelisted_domains, -1, PREG_SPLIT_NO_EMPTY );
		$domains_array       = array_map( 'trim', $domains_array );
		$domains_array       = array_filter( $domains_array );

		// Get trigger class for default popup.
		$trigger_class = trim( $this->get_option( 'trigger_class' ) );

		// Get custom popup settings.
		$custom_popup_enabled = (bool) $this->get_option( 'custom_popup_enabled' );
		$custom_popup_class   = trim( $this->get_option( 'custom_popup_class' ) );

		wp_localize_script(
			'chrssen-frontend',
			'simple_exit_notifier_data',
			[
				'exceptionClasses'     => $classes_array,
				'whitelistedDomains'   => $domains_array,
				'triggerClass'         => $trigger_class,
				'customPopupEnabled'   => $custom_popup_enabled,
				'customPopupClass'     => $custom_popup_class,
				'delayEnabled'         => (bool) $this->get_option( 'delay_enabled' ),
				'delaySeconds'         => (int) $this->get_option( 'delay_seconds' ),
				'rememberEnabled'      => (bool) $this->get_option( 'remember_enabled' ),
				'rememberDuration'     => $this->get_option( 'remember_duration' ),
				'linkIconEnabled'      => (bool) $this->get_option( 'link_icon_enabled' ),
				'linkIconPosition'     => $this->get_option( 'link_icon_position' ),
				'animationStyle'       => $this->get_option( 'animation_style' ),
			]
		);

		// Output custom CSS if set.
		$custom_css = $this->get_option( 'custom_css' );
		if ( ! empty( $custom_css ) ) {
			wp_add_inline_style( 'chrssen-frontend', $custom_css );
		}
	}

	/**
	 * Add modal HTML to the footer.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function chrssen_add_modal_html(): void {
		if ( $this->is_disabled() ) {
			return;
		}

		// Default popup settings.
		$heading               = $this->get_option( 'heading' );
		$message               = $this->get_option( 'message' );
		$proceed_text          = $this->get_option( 'proceed_text' );
		$cancel_text           = $this->get_option( 'cancel_text' );
		$display_external_link = $this->get_option( 'display_external_link' );
		$remember_enabled      = $this->get_option( 'remember_enabled' );

		// Custom popup settings.
		$custom_popup_enabled = (bool) $this->get_option( 'custom_popup_enabled' );
		$custom_popup_class   = trim( $this->get_option( 'custom_popup_class' ) );
		$custom_popup_heading = $this->get_option( 'custom_popup_heading' );
		$custom_popup_message = $this->get_option( 'custom_popup_message' );
		$custom_popup_proceed = $this->get_option( 'custom_popup_proceed' );
		$custom_popup_cancel  = $this->get_option( 'custom_popup_cancel' );

		// Appearance settings - use defaults if empty (shared by both popups).
		$header_bg_color    = $this->get_option( 'header_bg_color' ) ?: $this->defaults['header_bg_color'];
		$header_text_color  = $this->get_option( 'header_text_color' ) ?: $this->defaults['header_text_color'];
		$body_bg_color      = $this->get_option( 'body_bg_color' ) ?: $this->defaults['body_bg_color'];
		$body_text_color    = $this->get_option( 'body_text_color' ) ?: $this->defaults['body_text_color'];
		$proceed_bg_color   = $this->get_option( 'proceed_bg_color' ) ?: $this->defaults['proceed_bg_color'];
		$proceed_text_color = $this->get_option( 'proceed_text_color' ) ?: $this->defaults['proceed_text_color'];
		$cancel_bg_color    = $this->get_option( 'cancel_bg_color' ) ?: $this->defaults['cancel_bg_color'];
		$cancel_text_color  = $this->get_option( 'cancel_text_color' ) ?: $this->defaults['cancel_text_color'];
		$overlay_opacity    = $this->get_option( 'overlay_opacity' ) ?: $this->defaults['overlay_opacity'];
		$modal_width        = $this->get_option( 'modal_width' ) ?: $this->defaults['modal_width'];
		$animation_style    = $this->get_option( 'animation_style' ) ?: $this->defaults['animation_style'];

		// Set defaults if the options are empty.
		$heading      = ! empty( $heading ) ? $heading : __( 'Leaving Our Site', 'simple-exit-notifier' );
		$message      = ! empty( $message ) ? $message : __( 'You are about to leave our website. Do you want to proceed?', 'simple-exit-notifier' );
		$proceed_text = ! empty( $proceed_text ) ? $proceed_text : __( 'Proceed', 'simple-exit-notifier' );
		$cancel_text  = ! empty( $cancel_text ) ? $cancel_text : __( 'Cancel', 'simple-exit-notifier' );

		// Custom popup defaults.
		$custom_popup_heading = ! empty( $custom_popup_heading ) ? $custom_popup_heading : __( 'Leaving Our Site', 'simple-exit-notifier' );
		$custom_popup_message = ! empty( $custom_popup_message ) ? $custom_popup_message : __( 'You are about to leave our website. Do you want to proceed?', 'simple-exit-notifier' );
		$custom_popup_proceed = ! empty( $custom_popup_proceed ) ? $custom_popup_proceed : __( 'Proceed', 'simple-exit-notifier' );
		$custom_popup_cancel  = ! empty( $custom_popup_cancel ) ? $custom_popup_cancel : __( 'Cancel', 'simple-exit-notifier' );
		?>
		<style>
			.simple-exit-notifier-overlay {background: rgba(0, 0, 0, <?php echo esc_attr( $overlay_opacity ); ?>);}
			.simple-exit-notifier-content {background: <?php echo esc_attr( $body_bg_color ); ?>; color: <?php echo esc_attr( $body_text_color ); ?>; width: <?php echo esc_attr( $modal_width ); ?>px;}
			.simple-exit-notifier-header {background: <?php echo esc_attr( $header_bg_color ); ?>; color: <?php echo esc_attr( $header_text_color ); ?>;}
			.simple-exit-notifier-header h2 {color: <?php echo esc_attr( $header_text_color ); ?>;}
			.simple-exit-notifier-message {color: <?php echo esc_attr( $body_text_color ); ?>;}
			.simple-exit-notifier-modal .simple-exit-notifier-proceed {background: <?php echo esc_attr( $proceed_bg_color ); ?>; color: <?php echo esc_attr( $proceed_text_color ); ?>;}
			.simple-exit-notifier-modal .simple-exit-notifier-cancel {background: <?php echo esc_attr( $cancel_bg_color ); ?>; color: <?php echo esc_attr( $cancel_text_color ); ?>;}
			<?php if ( 'slide-up' === $animation_style ) : ?>
			.simple-exit-notifier-modal.chrssen-animation-slide-up .simple-exit-notifier-content {transform: translate(-50%, 100%); opacity: 0; transition: transform 0.3s ease, opacity 0.3s ease;}
			.simple-exit-notifier-modal.chrssen-animation-slide-up.chrssen-modal-visible .simple-exit-notifier-content {transform: translate(-50%, -50%); opacity: 1;}
			<?php elseif ( 'slide-down' === $animation_style ) : ?>
			.simple-exit-notifier-modal.chrssen-animation-slide-down .simple-exit-notifier-content {transform: translate(-50%, -200%); opacity: 0; transition: transform 0.3s ease, opacity 0.3s ease;}
			.simple-exit-notifier-modal.chrssen-animation-slide-down.chrssen-modal-visible .simple-exit-notifier-content {transform: translate(-50%, -50%); opacity: 1;}
			<?php elseif ( 'fade' === $animation_style ) : ?>
			.simple-exit-notifier-modal.chrssen-animation-fade .simple-exit-notifier-content {opacity: 0; transition: opacity 0.3s ease;}
			.simple-exit-notifier-modal.chrssen-animation-fade.chrssen-modal-visible .simple-exit-notifier-content {opacity: 1;}
			<?php endif; ?>
		</style>

		<!-- Default Popup Modal -->
		<div id="simple-exit-notifier-modal" class="simple-exit-notifier-modal chrssen-animation-<?php echo esc_attr( $animation_style ); ?>" style="display: none;">
			<div class="simple-exit-notifier-overlay"></div>
			<div class="simple-exit-notifier-content" role="dialog" aria-modal="true" aria-labelledby="simple-exit-notifier-title">
				<div class="simple-exit-notifier-header">
					<h2 id="simple-exit-notifier-title"><?php echo esc_html( $heading ); ?></h2>
				</div>
				<div class="simple-exit-notifier-message">
					<p><?php echo wp_kses_post( $message ); ?></p>
					<?php if ( $display_external_link ) : ?>
						<p class="simple-exit-notifier-external-link" style="text-align: center;"></p>
					<?php endif; ?>
				</div>
				<?php if ( $remember_enabled ) : ?>
					<div class="simple-exit-notifier-remember" style="padding: 0 20px 10px; text-align: center;">
						<label>
							<input type="checkbox" class="simple-exit-notifier-remember-checkbox" />
							<?php esc_html_e( "Don't show this again", 'simple-exit-notifier' ); ?>
						</label>
					</div>
				<?php endif; ?>
				<div class="simple-exit-notifier-actions">
					<a class="simple-exit-notifier-proceed" href="#" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $proceed_text ); ?></a>
					<button class="simple-exit-notifier-cancel" type="button"><?php echo esc_html( $cancel_text ); ?></button>
				</div>
			</div>
		</div>

		<?php if ( $custom_popup_enabled && ! empty( $custom_popup_class ) ) : ?>
		<!-- Custom Popup Modal -->
		<div id="simple-exit-notifier-custom-modal" class="simple-exit-notifier-modal chrssen-animation-<?php echo esc_attr( $animation_style ); ?>" style="display: none;">
			<div class="simple-exit-notifier-overlay"></div>
			<div class="simple-exit-notifier-content" role="dialog" aria-modal="true" aria-labelledby="simple-exit-notifier-custom-title">
				<div class="simple-exit-notifier-header">
					<h2 id="simple-exit-notifier-custom-title"><?php echo esc_html( $custom_popup_heading ); ?></h2>
				</div>
				<div class="simple-exit-notifier-message">
					<p><?php echo wp_kses_post( $custom_popup_message ); ?></p>
					<?php if ( $display_external_link ) : ?>
						<p class="simple-exit-notifier-external-link" style="text-align: center;"></p>
					<?php endif; ?>
				</div>
				<?php if ( $remember_enabled ) : ?>
					<div class="simple-exit-notifier-remember" style="padding: 0 20px 10px; text-align: center;">
						<label>
							<input type="checkbox" class="simple-exit-notifier-remember-checkbox" />
							<?php esc_html_e( "Don't show this again", 'simple-exit-notifier' ); ?>
						</label>
					</div>
				<?php endif; ?>
				<div class="simple-exit-notifier-actions">
					<a class="simple-exit-notifier-proceed" href="#" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $custom_popup_proceed ); ?></a>
					<button class="simple-exit-notifier-cancel" type="button"><?php echo esc_html( $custom_popup_cancel ); ?></button>
				</div>
			</div>
		</div>
		<?php endif; ?>
		<?php
	}
}
