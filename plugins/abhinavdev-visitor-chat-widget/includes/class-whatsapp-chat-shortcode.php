<?php
/**
 * Shortcode Handler Class.
 *
 * @package Abhinavdev_WhatsApp_Chat
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Abhinavdev_WhatsApp_Chat_Shortcode
 */
class Abhinavdev_WhatsApp_Chat_Shortcode {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'abhinavdev_whatsapp_chat', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Render [abhinavdev_whatsapp_chat] shortcode.
	 *
	 * @param array $atts User shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_shortcode( $atts ) {
		$options = Abhinavdev_WhatsApp_Chat_Core::get_settings();

		$args = shortcode_atts(
			array(
				'text'    => __( 'Chat on WhatsApp', 'abhinavdev-visitor-chat-widget' ),
				'phone'   => ! empty( $options['phone_number'] ) ? $options['phone_number'] : '',
				'message' => ! empty( $options['default_message'] ) ? $options['default_message'] : '',
				'type'    => 'button', // 'button' or 'link'.
				'class'   => '',
				'target'  => ! empty( $options['open_in_new_tab'] ) ? '_blank' : '_self',
			),
			$atts,
			'abhinavdev_whatsapp_chat'
		);

		// Clean phone number.
		$phone = Abhinavdev_WhatsApp_Chat_Core::clean_phone( $args['phone'] );
		if ( empty( $phone ) ) {
			return '';
		}

		$message = Abhinavdev_WhatsApp_Chat_Core::replace_dynamic_tags( $args['message'] );
		$wa_url  = 'https://wa.me/' . rawurlencode( $phone ) . '?text=' . rawurlencode( $message );

		// Ensure frontend stylesheet is loaded for shortcode styling.
		if ( ! wp_style_is( 'abhinavdev-wa-frontend', 'enqueued' ) ) {
			wp_enqueue_style(
				'abhinavdev-wa-frontend',
				ABHINAVDEV_C2C_URL . 'assets/css/frontend.css',
				array(),
				ABHINAVDEV_C2C_VERSION
			);
		}

		$custom_class = ! empty( $args['class'] ) ? ' ' . sanitize_html_class( $args['class'] ) : '';
		$btn_style_class = ( 'link' === $args['type'] ) ? 'abhinavdev-wa-inline-link' : 'abhinavdev-wa-inline-btn';

		ob_start();
		?>
		<a href="<?php echo esc_url( $wa_url ); ?>"
		   class="<?php echo esc_attr( $btn_style_class . $custom_class ); ?>"
		   target="<?php echo esc_attr( $args['target'] ); ?>"
		   rel="noopener noreferrer"
		   data-whatsapp-track="1">
			<span class="abhinavdev-wa-inline-icon">
				<svg viewBox="0 0 32 32" width="20" height="20" fill="currentColor">
					<path d="M16 2.667C8.636 2.667 2.667 8.636 2.667 16c0 2.52.7 4.907 2.027 7.027L2.667 29.333l6.507-1.987A13.25 13.25 0 0016 29.333c7.364 0 13.333-5.969 13.333-13.333S23.364 2.667 16 2.667zm6.733 18.84c-.28.787-1.627 1.453-2.267 1.547-.6.08-1.373.12-2.24-.16-.547-.173-1.253-.413-2.147-.8-3.773-1.627-6.227-5.453-6.413-5.707-.187-.253-1.533-2.04-1.533-3.893 0-1.853.973-2.76 1.32-3.133.347-.373.76-.467 1.013-.467.253 0 .507 0 .733.013.24.013.56-.093.88.667.333.787 1.133 2.76 1.227 2.96.107.2.173.44.04.707-.133.267-.2.427-.4.653-.2.227-.413.507-.587.68-.2.2-.413.413-.173.813.24.413 1.067 1.76 2.293 2.853 1.587 1.413 2.907 1.853 3.32 2.053.413.2.667.173.907-.107.253-.28 1.067-1.24 1.36-1.667.28-.413.573-.347.96-.2.4.133 2.533 1.2 2.973 1.413.44.227.733.333.84.52.12.2.12 1.147-.16 1.933z"/>
				</svg>
			</span>
			<span class="abhinavdev-wa-inline-text"><?php echo esc_html( $args['text'] ); ?></span>
		</a>
		<?php
		return ob_get_clean();
	}
}

