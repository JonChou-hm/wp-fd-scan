<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Whatsapp {

	const BRAND_GREEN = '#25d366';
	const BRAND_GREEN_DARK = '#1ebe5b';

	public static function init() {

		if ( ! shortcode_exists( 'hupiko-whatsappsupport' ) ) {
			add_shortcode( 'hupiko-whatsappsupport', array( __CLASS__, 'support_button_shortcode' ) );
		}

		if ( ! shortcode_exists( 'hupiko-whatsappfloat' ) ) {
			add_shortcode( 'hupiko-whatsappfloat', array( __CLASS__, 'float_shortcode' ) );
		}

		if ( hupiko_on( 'hupiko_whatsapp_support_enabled' ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'print_widget' ) );
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_preview_styles' ), 1000 );

		if ( hupiko_on( 'hupiko_general_whatsapp_product_page' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'order_button_product_page' ), 34 );
			add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'order_button_product_page' ), 4 );
		}
	}

	public static function order_button_product_page() {
		global $product;
		static $rendered = false;
		if ( $rendered || ! $product instanceof WC_Product ) {
			return;
		}

		if ( class_exists( 'Hupiko_Catalog_Mode' ) && Hupiko_Catalog_Mode::applies( $product ) ) {
			return;
		}
		$button = Hupiko_Shortcodes::render_whatsapp_button( $product->get_name() );
		if ( '' === $button ) {
			return;
		}
		$rendered = true;
		echo '<div class="hupiko-wa-order-auto" style="margin:12px 0;">' . wp_kses( $button, self::allowed_html() ) . '</div>';
	}

	public static function allowed_html() {
		return array(
			'a'    => array( 'class' => true, 'href' => true, 'target' => true, 'rel' => true, 'aria-label' => true ),
			'span' => array( 'class' => true ),
			'svg'  => array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'style' => true, 'aria-hidden' => true, 'focusable' => true ),
			'path' => array( 'fill' => true, 'd' => true ),
		);
	}

	public static function icon_svg( $size = 18, $style = '' ) {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '"'
			. ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' )
			. ' aria-hidden="true" focusable="false">'
			. '<path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
	}

	public static function support_phone() {
		$phone = preg_replace( '/[^0-9]/', '', (string) get_option( 'hupiko_whatsapp_support_phone', '' ) );
		if ( '' === $phone ) {
			$phone = preg_replace( '/[^0-9]/', '', (string) get_option( 'hupiko_general_whatsapp_phone', '' ) );
		}
		return $phone;
	}

	public static function wa_url( $phone, $message = '' ) {
		$url = 'https://wa.me/' . $phone;
		if ( '' !== trim( (string) $message ) ) {
			$url .= '?text=' . rawurlencode( $message );
		}
		return $url;
	}

	public static function support_label() {
		$label = trim( (string) get_option( 'hupiko_whatsapp_support_label', 'Bize Ulaşın' ) );
		return '' !== $label ? $label : 'Bize Ulaşın';
	}

	public static function current_page_title() {
		$title = '';
		if ( is_front_page() ) {

			$title = '';
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$title = get_the_title( wc_get_page_id( 'shop' ) );
		} elseif ( is_singular() ) {
			$title = get_the_title( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$title = single_term_title( '', false );
		}
		$title = trim( (string) $title );
		return '' !== $title ? $title : get_bloginfo( 'name' );
	}

	public static function support_message( $page_title = null ) {
		$template = (string) get_option( 'hupiko_whatsapp_support_msg', 'Merhaba, {sayfa} hakkında bir sorum olacaktı.' );
		if ( false === strpos( $template, '{sayfa}' ) ) {
			return $template;
		}
		return str_replace( '{sayfa}', null === $page_title ? self::current_page_title() : $page_title, $template );
	}

	private static function scope_matches() {
		$scope = get_option( 'hupiko_whatsapp_support_pages', 'all' );
		if ( 'manual' === $scope ) {
			return false;
		}
		if ( 'product' === $scope ) {
			return function_exists( 'is_product' ) && is_product();
		}
		if ( 'cart_checkout' === $scope ) {
			return ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() );
		}
		if ( 'product_cart_checkout' === $scope ) {
			return ( function_exists( 'is_product' ) && is_product() )
				|| ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() );
		}
		return true;
	}

	public static function float_corner() {
		if ( '' === self::support_phone() ) {
			return '';
		}
		$post = is_singular() ? get_post() : null;
		$on   = ( hupiko_on( 'hupiko_whatsapp_support_enabled' ) && self::scope_matches() )
			|| ( $post && has_shortcode( (string) $post->post_content, 'hupiko-whatsappfloat' ) );
		if ( ! $on ) {
			return '';
		}
		return 'right' === get_option( 'hupiko_whatsapp_support_position', 'left' ) ? 'right' : 'left';
	}

	public static function print_widget() {
		if ( ! self::scope_matches() ) {
			return;
		}
		echo wp_kses( self::widget_html(), self::allowed_html() );
	}

	public static function float_shortcode() {
		return self::widget_html();
	}

	private static function widget_html() {
		static $printed = false;
		if ( $printed ) {
			return '';
		}
		$phone = self::support_phone();
		if ( '' === $phone ) {
			return '';
		}
		$printed = true;

		$label   = self::support_label();
		$url     = self::wa_url( $phone, self::support_message() );
		$classes = 'hupiko-wa-float';
		$classes .= 'right' === get_option( 'hupiko_whatsapp_support_position', 'left' ) ? ' hupiko-wa-float--right' : ' hupiko-wa-float--left';
		if ( 'yes' === get_option( 'hupiko_whatsapp_support_animation', 'yes' ) ) {
			$classes .= ' hupiko-wa-float--pulse';
		}

		$caption = trim( (string) get_option( 'hupiko_whatsapp_support_caption', 'Yardım mı lazım?' ) );
		$card    = ( '' !== $caption ? '<span class="hupiko-wa-float-caption">' . esc_html( $caption ) . '</span>' : '' )
			. '<span class="hupiko-wa-float-title">' . esc_html( $label ) . '</span>';

		self::register_float_style();
		wp_enqueue_style( 'hupiko-whatsapp-float' );

		return sprintf(
			'<a class="%s" href="%s" target="_blank" rel="noopener noreferrer nofollow" aria-label="%s"><span class="hupiko-wa-float-icon">%s</span><span class="hupiko-wa-float-label">%s</span></a>',
			esc_attr( $classes ),
			esc_url( $url ),
			esc_attr( $label . ' (WhatsApp)' ),
			wp_kses( self::icon_svg( 32 ), self::allowed_html() ),
			$card
		);
	}

	private static function register_float_style() {
		if ( ! wp_style_is( 'hupiko-whatsapp-float', 'registered' ) ) {
			wp_register_style( 'hupiko-whatsapp-float', HUPIKO_URL . 'assets/whatsapp-float.css', array(), HUPIKO_VERSION );
		}
	}

	public static function enqueue_assets() {
		if ( '' === self::support_phone() ) {
			return;
		}
		$post = is_singular() ? get_post() : null;
		if ( ( hupiko_on( 'hupiko_whatsapp_support_enabled' ) && self::scope_matches() )
			|| ( $post && has_shortcode( (string) $post->post_content, 'hupiko-whatsappfloat' ) ) ) {
			self::register_float_style();
			wp_enqueue_style( 'hupiko-whatsapp-float' );
		}
	}

	public static function render_support_button( $label = '' ) {
		$phone = self::support_phone();
		if ( '' === $phone ) {
			return '';
		}

		$label = '' !== trim( (string) $label ) ? $label : self::support_label();
		$url   = self::wa_url( $phone, self::support_message() );

		$classes = apply_filters( 'hupiko_whatsapp_support_button_class', 'button hupiko-whatsapp-btn hupiko-wa-support-btn' );

		return sprintf(
			'<a class="%s" href="%s" target="_blank" rel="noopener noreferrer nofollow">%s%s</a>',
			esc_attr( $classes ),
			esc_url( $url ),
			wp_kses( self::icon_svg( 18, 'fill:currentColor;vertical-align:-4px;margin-right:8px;' ), self::allowed_html() ),
			esc_html( $label )
		);
	}

	public static function support_button_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'text' => '' ), $atts, 'hupiko-whatsappsupport' );
		return self::render_support_button( $atts['text'] );
	}

	public static function settings_fields() {
		if ( 'whatsapp' !== Hupiko_Settings::current_tab() ) {
			return array();
		}
		return 'order' === Hupiko_Settings::current_section()
			? self::order_settings_fields()
			: self::support_settings_fields();
	}

	private static function support_settings_fields() {
		return array(
			array(
				'title' => __( 'Customer Service', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Shows a floating WhatsApp button in the corner of your site; clicking it opens a chat with your customer service number. On desktop the button shows the icon and the text side by side, on mobile only the icon. You can also place the same button inside any page content with the <code>[hupiko-whatsappsupport]</code> shortcode (it works even while the floating button is turned off).', 'hupiko' ),
				'id'    => 'hupiko_whatsapp_support_section',
			),
			array(
				'title'    => __( 'Floating WhatsApp button', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'The button stays fixed in the corner as the visitor scrolls. Which pages it appears on is chosen with the "Visible pages" setting.', 'hupiko' ),
				'id'       => 'hupiko_whatsapp_support_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'   => __( 'Customer service number', 'hupiko' ),
				'desc'    => __( 'With country code, e.g. <code>905051234567</code>.', 'hupiko' ),
				'hupiko_more' => __( 'If empty, the Order via WhatsApp number is used; if both are empty the button is not shown.', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_phone',
				'type'    => 'text',
				'default' => '',
			),
			array(
				'title'   => __( 'Caption text', 'hupiko' ),
				'desc'    => __( 'The thin first line of the white card next to the icon, e.g. "Yardım mı lazım?".', 'hupiko' ),
				'hupiko_more' => __( 'Leave empty to show only the button text.', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_caption',
				'type'    => 'text',
				'default' => 'Yardım mı lazım?',
				'css'     => 'min-width:300px;',
			),
			array(
				'title'   => __( 'Button text', 'hupiko' ),
				'desc'    => __( 'Shown next to the icon on desktop; on mobile only the icon is displayed.', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_label',
				'type'    => 'text',
				'default' => 'Bize Ulaşın',
				'css'     => 'min-width:300px;',
			),
			array(
				'title'   => __( 'Prefilled message', 'hupiko' ),
				'desc'    => __( 'The chat opens with this message already typed in the visitor\'s message box - they just press send.', 'hupiko' ),
				'hupiko_more' => __( 'The <code>{sayfa}</code> tag is replaced with the title of the page the visitor is on. Leave empty to open a blank chat.', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_msg',
				'type'    => 'text',
				'default' => 'Merhaba, {sayfa} hakkında bir sorum olacaktı.',
				'css'     => 'min-width:400px;',
			),
			array(
				'title'   => __( 'Position', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_position',
				'type'    => 'radio',
				'default' => 'left',
				'options' => array(
					'left'  => __( 'Bottom left corner', 'hupiko' ),
					'right' => __( 'Bottom right corner', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_whatsapp_support_enabled' ),
			),
			array(
				'title'    => __( 'Pulse animation', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'The button gently pulses to catch the visitor\'s eye; turn it off for a completely still button.', 'hupiko' ),
				'hupiko_more' => __( 'Visitors whose device asks for reduced motion never see the animation.', 'hupiko' ),
				'id'       => 'hupiko_whatsapp_support_animation',
				'type'     => 'checkbox',
				'default'  => 'yes',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_whatsapp_support_enabled' ),
			),
			array(
				'title'   => __( 'Visible pages', 'hupiko' ),
				'desc'    => __( 'With "Manual", the button only appears where you add the [hupiko-whatsappfloat] shortcode.', 'hupiko' ),
				'hupiko_more' => __( 'With "Manual" the button does not appear anywhere by itself; you place it yourself by adding the <code>[hupiko-whatsappfloat]</code> shortcode to the content of the pages you want.', 'hupiko' ),
				'id'      => 'hupiko_whatsapp_support_pages',
				'type'    => 'select',
				'default' => 'all',
				'options' => array(
					'all'                   => __( 'All pages', 'hupiko' ),
					'product'               => __( 'Only product pages', 'hupiko' ),
					'cart_checkout'         => __( 'Only cart and checkout pages', 'hupiko' ),
					'product_cart_checkout' => __( 'Only product, cart and checkout pages', 'hupiko' ),
					'manual'                => __( 'Manual (with shortcode)', 'hupiko' ),
				),
				'css'               => 'min-width:280px;',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_whatsapp_support_enabled' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_whatsapp_support_section',
			),
		);
	}

	private static function order_settings_fields() {
		return array(
			array(
				'title' => __( 'Order via WhatsApp', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Order via WhatsApp button settings. Have the button added to product pages automatically with the "Show on product page" setting, or place it in any content yourself with the <code>[hupiko-whatsapporder]</code> shortcode.', 'hupiko' ),
				'id'    => 'hupiko_whatsapp_section',
				'hupiko_preview' => 'whatsapp-order.webp',
			),
			array(
				'title'   => __( 'WhatsApp phone number', 'hupiko' ),
				'desc'    => __( 'With country code, e.g. <code>905051234567</code>. If empty, <code>[hupiko-whatsapporder]</code> prints nothing.', 'hupiko' ),
				'id'      => 'hupiko_general_whatsapp_phone',
				'type'    => 'text',
				'default' => '',
			),
			array(
				'title'   => __( 'WhatsApp button text', 'hupiko' ),
				'id'      => 'hupiko_general_whatsapp_label',
				'type'    => 'text',
				'default' => 'WhatsApp ile Sipariş Ver',
				'css'     => 'min-width:300px;',
			),
			array(
				'title'   => __( 'WhatsApp message template', 'hupiko' ),
				'desc'    => __( 'The <code>{urun}</code> tag is replaced with the product name.', 'hupiko' ),
				'id'      => 'hupiko_general_whatsapp_msg',
				'type'    => 'text',
				'default' => 'Merhaba, *{urun}* sipariş vermek istiyorum.',
				'css'     => 'min-width:400px;',
			),
			array(
				'title'    => __( 'Show on product page', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Adds the button automatically below the add to cart button on product pages - no shortcode needed.', 'hupiko' ),
				'hupiko_more' => __( 'Products in catalog mode are skipped (catalog mode prints its own button).', 'hupiko' ),
				'id'       => 'hupiko_general_whatsapp_product_page',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_whatsapp_section',
			),
		);
	}

	public static function settings_extra() {
		if ( 'whatsapp' !== Hupiko_Settings::current_tab() ) {
			return;
		}
		if ( 'order' === Hupiko_Settings::current_section() ) {
			self::order_preview();
		} else {
			self::support_preview();
		}
	}

	public static function admin_preview_styles( $hook ) {
		if ( Hupiko_Settings::screen_hook() !== $hook ) {
			return;
		}

		Hupiko_Shortcodes::register_styles();
		wp_enqueue_style( 'hupiko-whatsapp-button' );
		$green = self::BRAND_GREEN;
		$dark  = self::BRAND_GREEN_DARK;
		wp_add_inline_style(
			'hupiko-admin-settings',
			'.hupiko-wa-support-preview .hupiko-wa-prev-icon{background:' . $green . ';}'
			. '.hupiko-wa-support-preview a:hover .hupiko-wa-prev-icon{background:' . $dark . ';}'
			. '.hupiko-whatsapp-preview a.hupiko-whatsapp-btn{background:' . $green . ';border-color:' . $green . ';color:#fff;}'
			. '.hupiko-whatsapp-preview a.hupiko-whatsapp-btn:hover{background:' . $dark . ';border-color:' . $dark . ';color:#fff;}'
		);
	}

	private static function support_preview() {
		$phone = self::support_phone();
		?>
		<h2><?php echo esc_html__( 'Preview', 'hupiko' ); ?></h2>
		<?php if ( '' !== $phone ) : ?>
			<p class="hupiko-wa-support-preview">
				<a href="<?php echo esc_url( self::wa_url( $phone, self::support_message( __( 'Sample Page', 'hupiko' ) ) ) ); ?>" target="_blank" rel="noopener noreferrer">
					<span class="hupiko-wa-prev-icon"><?php echo wp_kses( self::icon_svg( 32 ), self::allowed_html() ); ?></span>
					<span class="hupiko-wa-prev-label">
						<?php $caption = trim( (string) get_option( 'hupiko_whatsapp_support_caption', 'Yardım mı lazım?' ) ); ?>
						<?php if ( '' !== $caption ) : ?>
							<span class="hupiko-wa-prev-caption"><?php echo esc_html( $caption ); ?></span>
						<?php endif; ?>
						<span class="hupiko-wa-prev-title"><?php echo esc_html( self::support_label() ); ?></span>
					</span>
				</a>
			</p>
			<p class="description">
				<?php echo esc_html__( 'The floating button generated with the saved settings - click it to test the number and the message. On the site it stays fixed in the chosen corner; on mobile only the icon circle is shown.', 'hupiko' ); ?>
			</p>
		<?php else : ?>
			<p class="description"><?php echo esc_html__( 'Enter and save a number in the "WhatsApp phone number" field for the preview - the shortcode prints nothing while the number is empty.', 'hupiko' ); ?></p>
		<?php endif; ?>
		<?php
	}

	private static function order_preview() {
		$button = Hupiko_Shortcodes::render_whatsapp_button( __( 'Sample Product', 'hupiko' ) );
		?>
		<h2><code>[hupiko-whatsapporder]</code> <?php echo esc_html__( 'Preview', 'hupiko' ); ?></h2>
		<?php if ( $button ) : ?>
			<p class="hupiko-whatsapp-preview"><?php echo wp_kses( $button, self::allowed_html() ); ?></p>
			<p class="description">
				<?php echo wp_kses_post( __( 'The button generated with the saved settings - click it to test the number and the message (the sample "Sample Product" was used in place of <code>{urun}</code> in the message; the real product name is used on the product page). The final look of the button on the site depends on your theme\'s button style.', 'hupiko' ) ); ?>
			</p>
		<?php else : ?>
			<p class="description"><?php echo esc_html__( 'Enter and save a number in the "WhatsApp phone number" field for the preview - the shortcode prints nothing while the number is empty.', 'hupiko' ); ?></p>
		<?php endif; ?>
		<?php
	}
}
