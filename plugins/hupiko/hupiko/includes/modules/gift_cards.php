<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Gift_Cards {

	const BULK_ACTION = 'hupiko_print_gift_cards';

	public static function init() {

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_post_hupiko_gift_cards', array( __CLASS__, 'handle_print' ) );

		add_action( 'admin_init', array( __CLASS__, 'maybe_print' ) );

		if ( ! hupiko_on( 'hupiko_gift_cards_enabled' ) ) {
			return;
		}

		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_action' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );
	}

	public static function bulk_action( $actions ) {
		$actions[ self::BULK_ACTION ] = __( 'Print gift cards', 'hupiko' );
		return $actions;
	}

	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::BULK_ACTION !== $action || empty( $ids ) ) {
			return $redirect;
		}
		return add_query_arg(
			array(
				'hupiko_gift_cards' => 'print',
				'ids'               => implode( ',', array_map( 'absint', (array) $ids ) ),
				'_wpnonce'          => wp_create_nonce( 'hupiko-gift-cards' ),
			),
			$redirect
		);
	}

	public static function maybe_print() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce handle_print içinde doğrulanır.
		if ( isset( $_GET['hupiko_gift_cards'] ) && 'print' === $_GET['hupiko_gift_cards'] ) {
			self::handle_print();
		}
	}

	public static function printable_note( $order ) {
		return trim( (string) $order->get_customer_note() );
	}

	public static function collect_cards( array $ids ) {
		$cards   = array();
		$skipped = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order ) {
				$skipped++;
				continue;
			}
			$note = self::printable_note( $order );
			if ( '' === $note ) {
				$skipped++;
				continue;
			}
			$cards[] = array(
				'number' => (string) $order->get_order_number(),
				'note'   => $note,
			);
		}
		return array( 'cards' => $cards, 'skipped' => $skipped );
	}

	public static function sizes() {
		return array(
			'a5_landscape' => array( 'page' => 'A5 landscape', 'w' => 210, 'h' => 148, 'label' => __( 'A5 landscape', 'hupiko' ) ),
			'a5_portrait'  => array( 'page' => 'A5 portrait',  'w' => 148, 'h' => 210, 'label' => __( 'A5 portrait', 'hupiko' ) ),
			'a4_landscape' => array( 'page' => 'A4 landscape', 'w' => 297, 'h' => 210, 'label' => __( 'A4 landscape', 'hupiko' ) ),
			'a4_portrait'  => array( 'page' => 'A4 portrait',  'w' => 210, 'h' => 297, 'label' => __( 'A4 portrait', 'hupiko' ) ),
		);
	}

	public static function fonts() {
		return array(
			'segoe'           => array( 'family' => "'Segoe UI', 'Helvetica Neue', Arial, sans-serif", 'style' => 'normal', 'label' => 'Segoe UI' ),
			'segoe_italic'    => array( 'family' => "'Segoe UI', 'Helvetica Neue', Arial, sans-serif", 'style' => 'italic', 'label' => 'Segoe UI Italic' ),
			'georgia'         => array( 'family' => "Georgia, 'Times New Roman', serif",               'style' => 'normal', 'label' => 'Georgia' ),
			'georgia_italic'  => array( 'family' => "Georgia, 'Times New Roman', serif",               'style' => 'italic', 'label' => 'Georgia Italic' ),
			'palatino'        => array( 'family' => "'Palatino Linotype', 'Book Antiqua', Palatino, serif", 'style' => 'normal', 'label' => 'Palatino' ),
			'palatino_italic' => array( 'family' => "'Palatino Linotype', 'Book Antiqua', Palatino, serif", 'style' => 'italic', 'label' => 'Palatino Italic' ),
			'arial'           => array( 'family' => 'Arial, Helvetica, sans-serif',                    'style' => 'normal', 'label' => 'Arial' ),
			'arial_italic'    => array( 'family' => 'Arial, Helvetica, sans-serif',                    'style' => 'italic', 'label' => 'Arial Italic' ),
			'courier'         => array( 'family' => "'Courier New', Courier, monospace",               'style' => 'normal', 'label' => 'Courier New' ),
		);
	}

	public static function settings() {
		$sizes = self::sizes();
		$fonts = self::fonts();
		$size  = (string) get_option( 'hupiko_gift_cards_size', 'a5_landscape' );
		$font  = (string) get_option( 'hupiko_gift_cards_font', 'segoe_italic' );
		$color = sanitize_hex_color( (string) get_option( 'hupiko_gift_cards_color', '' ) );
		$align = (string) get_option( 'hupiko_gift_cards_align', 'left' );
		return array(
			'size'          => isset( $sizes[ $size ] ) ? $size : 'a5_landscape',
			'font'          => isset( $fonts[ $font ] ) ? $font : 'segoe_italic',
			'font_size'     => max( 8, min( 72, (int) get_option( 'hupiko_gift_cards_font_size', 18 ) ) ),
			'color'         => $color ? $color : '#8a7250',
			'align'         => in_array( $align, array( 'left', 'center' ), true ) ? $align : 'left',
			'show_order_no' => 'yes' === get_option( 'hupiko_gift_cards_show_order_no', 'yes' ),
		);
	}

	public static function register_rest() {
		register_rest_route( 'hupiko/v1', '/gift-cards/settings', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_settings' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_woocommerce' );
			},
		) );
	}

	public static function rest_settings() {
		return array_merge(
			array( 'enabled' => hupiko_on( 'hupiko_gift_cards_enabled' ) ),
			self::settings()
		);
	}

	public static function handle_print() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-gift-cards' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		if ( isset( $_GET['test'] ) ) {
			$result = array(
				'cards'   => array( array(
					'number' => '1234',
					'note'   => __( "This is a sample gift card. 🎁\nThe customer's order note is printed here exactly as written - line breaks and emoji included.", 'hupiko' ),
				) ),
				'skipped' => 0,
			);
		} else {
			$ids    = isset( $_GET['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) : array();
			$result = self::collect_cards( $ids );
		}

		if ( isset( $_GET['hupiko_gift_cards'] ) ) {

			$back = remove_query_arg( array( 'hupiko_gift_cards', 'ids', '_wpnonce' ) );
		} else {
			$back = add_query_arg( 'section', 'note', Hupiko_Settings::tab_url( 'orders' ) );
		}

		self::print_document( $result['cards'], $result['skipped'], $back );
		exit;
	}

	public static function render_document( array $cards, $skipped, $back_url ) {
		ob_start();
		self::print_document( $cards, $skipped, $back_url );
		return ob_get_clean();
	}

	public static function print_document( array $cards, $skipped, $back_url ) {
		$s     = self::settings();
		$size  = self::sizes()[ $s['size'] ];
		$font  = self::fonts()[ $s['font'] ];

		$inline_vars = array(
			'__HUPIKO_CSS_0__' => esc_html( $size['page'] ),
			'__HUPIKO_CSS_1__' => (int) $size['w'],
			'__HUPIKO_CSS_2__' => (int) $size['h'],
			'__HUPIKO_CSS_3__' => (int) round( $size['w'] * 0.08 ),
			'__HUPIKO_CSS_4__' => esc_html( $s['color'] ),
			'__HUPIKO_CSS_5__' => esc_html( $font['style'] ),
			'__HUPIKO_CSS_6__' => (int) $s['font_size'],
			'__HUPIKO_CSS_7__' => esc_html( $s['align'] ),
			'__HUPIKO_CSS_8__' => (int) max( 8, round( $s['font_size'] * 0.65 ) ),
		);
		$inline_css = <<<'HUPIKOCSS'
	@page { size: __HUPIKO_CSS_0__; margin: 0; }
	* { box-sizing: border-box; }
	html, body { margin: 0; padding: 0; background: #e5e5e5; }
	.hupiko-toolbar {
		position: sticky; top: 0; z-index: 10;
		display: flex; align-items: center; gap: 14px;
		padding: 12px 18px; background: #1d2327; color: #fff;
		font: 14px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
	}
	.hupiko-toolbar button {
		font-size: 14px; padding: 8px 22px; border: 0; border-radius: 4px;
		background: #66cc00; color: #1a2e05; font-weight: 600; cursor: pointer;
	}
	.hupiko-toolbar a { color: #9ec2ff; }
	.hupiko-card {
		position: relative;
		width: __HUPIKO_CSS_1__mm;
		height: __HUPIKO_CSS_2__mm;
		margin: 16px auto;

		padding: 0 __HUPIKO_CSS_3__mm;
		background: #fff;
		display: flex;
		flex-direction: column;
		overflow: hidden;
		page-break-after: always;
		break-after: page;
		box-shadow: 0 1px 6px rgba(0,0,0,.2);
		color: __HUPIKO_CSS_4__;
		font-family: __HUPIKO_FONT_FAMILY__;
		font-style: __HUPIKO_CSS_5__;
	}

	.hupiko-card::before {
		content: '';
		flex: none;
		height: var(--hupiko-top, 24%);
	}
	.hupiko-card .hupiko-note {
		flex: none;
		max-height: var(--hupiko-note-max, 52%);
		overflow: hidden;
		font-size: __HUPIKO_CSS_6__pt;
		line-height: 1.5;
		text-align: __HUPIKO_CSS_7__;
		white-space: pre-wrap;
		overflow-wrap: break-word;
	}
	.hupiko-card .hupiko-order-no {
		position: absolute;
		right: 8%;
		bottom: 20%;
		font-size: __HUPIKO_CSS_8__pt;
		opacity: .85;
	}
	@media print {
		html, body { background: #fff; }
		.hupiko-toolbar { display: none; }
		.hupiko-card { margin: 0; box-shadow: none; }
		.hupiko-card:last-child { page-break-after: auto; break-after: auto; }
	}
HUPIKOCSS;
		$handle = 'hupiko-gift-cards-print';
		$css    = str_replace( '__HUPIKO_FONT_FAMILY__', $font['family'], strtr( $inline_css, $inline_vars ) );
		wp_register_style( $handle, false, array(), HUPIKO_VERSION );
		wp_add_inline_style( $handle, $css );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<title><?php esc_html_e( 'Gift cards', 'hupiko' ); ?></title>
<?php
wp_print_styles( $handle );

wp_styles()->done = array_diff( wp_styles()->done, array( $handle ) );
wp_deregister_style( $handle );
?>
</head>
<body>
	<div class="hupiko-toolbar">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'hupiko' ); ?></button>
		<span>
			<?php
			/* translators: %d: number of cards */
			echo esc_html( sprintf( _n( '%d card ready.', '%d cards ready.', count( $cards ), 'hupiko' ), count( $cards ) ) );
			if ( $skipped > 0 ) {
				/* translators: %d: number of skipped orders */
				echo ' ' . esc_html( sprintf( __( '%d selected orders were skipped (no order note).', 'hupiko' ), $skipped ) );
			}
			?>
		</span>
		<a href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to orders', 'hupiko' ); ?></a>
	</div>
	<?php if ( ! $cards ) : ?>
		<p style="text-align:center;font:16px sans-serif;padding:40px;"><?php esc_html_e( 'None of the selected orders have an order note - there is nothing to print.', 'hupiko' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $cards as $card ) : ?>
	<div class="hupiko-card">
		<div class="hupiko-note"><?php echo esc_html( $card['note'] ); ?></div>
		<?php if ( $s['show_order_no'] ) : ?>
			<div class="hupiko-order-no">#<?php echo esc_html( $card['number'] ); ?></div>
		<?php endif; ?>
	</div>
	<?php endforeach; ?>
	<?php
	$inline_js = <<<'HUPIKOJS'
		document.querySelectorAll( '.hupiko-card' ).forEach( function ( card ) {
			var el = card.querySelector( '.hupiko-note' );
			if ( ! el ) { return; }
			if ( el.scrollHeight > el.clientHeight ) {
				card.style.setProperty( '--hupiko-top', '10%' );
				card.style.setProperty( '--hupiko-note-max', card.querySelector( '.hupiko-order-no' ) ? '66%' : '82%' );
			}
			var size = parseFloat( getComputedStyle( el ).fontSize );
			var guard = 40;
			while ( guard-- > 0 && el.scrollHeight > el.clientHeight && size > 12 ) {
				size -= 1;
				el.style.fontSize = size + 'px';
			}
		} );
HUPIKOJS;
	wp_print_inline_script_tag( $inline_js );
	?>
</body>
</html>
		<?php
	}

	public static function settings_fields() {
		if ( 'note' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		$size_options = array();
		foreach ( self::sizes() as $key => $def ) {
			$size_options[ $key ] = $def['label'];
		}
		$font_options = array();
		foreach ( self::fonts() as $key => $def ) {
			$font_options[ $key ] = $def['label'];
		}

		return array(

			array(
				'title' => __( 'Gift Note Card', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'The note your customer writes at checkout becomes a printable gift card. Select orders on the order list and use the "Print gift cards" bulk action; orders without a note are skipped automatically and reported on the print page. The layout follows the sample card: text starts in the upper third with narrow side margins; a long note first gets more room on the card, shrinking the font is the last resort. Line breaks and emoji are printed exactly as written.', 'hupiko' ),
				'id'    => 'hupiko_gift_cards_section',
			),
			array(
				'title'    => __( 'Gift card printing', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Adds the "Print gift cards" bulk action to the order list.', 'hupiko' ),
				'hupiko_more' => __( 'Adds the "Print gift cards" bulk action to the order list (classic and HPOS screens); it opens a print page with one card per page and a Print button.', 'hupiko' ),
				'id'       => 'hupiko_gift_cards_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Card size', 'hupiko' ),
				'desc'              => __( 'One card is printed per page; choose the matching paper size on your printer.', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_gift_cards_size',
				'type'              => 'select',
				'default'           => 'a5_landscape',
				'options'           => $size_options,
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled' ),
			),
			array(
				'title'             => __( 'Font', 'hupiko' ),
				'desc'              => __( 'Printing happens in your browser, so system fonts are used.', 'hupiko' ),
				'hupiko_more'       => __( 'Printing happens in your browser, so system fonts are used; if a font is not installed its fallback is applied.', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_gift_cards_font',
				'type'              => 'select',
				'default'           => 'segoe_italic',
				'options'           => $font_options,
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled' ),
			),
			array(
				'title'             => __( 'Font size (pt)', 'hupiko' ),
				'desc'              => __( 'The upper limit for the note text.', 'hupiko' ),
				'hupiko_more'       => __( 'A long note first gets a larger area on the card; only if it still does not fit is the size reduced step by step.', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_gift_cards_font_size',
				'type'              => 'number',
				'default'           => '18',
				'css'               => 'width:90px;',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled', 'min' => '8', 'max' => '72', 'step' => '1' ),
			),
			array(
				'title'             => __( 'Text color', 'hupiko' ),
				'id'                => 'hupiko_gift_cards_color',
				'type'              => 'text',
				'class'             => 'hupiko-color-field',
				'default'           => '#8a7250',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled', 'data-default-color' => '#8a7250' ),
			),
			array(
				'title'             => __( 'Text alignment', 'hupiko' ),
				'id'                => 'hupiko_gift_cards_align',
				'type'              => 'select',
				'default'           => 'left',
				'options'           => array(
					'left'   => __( 'Left', 'hupiko' ),
					'center' => __( 'Centered', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled' ),
			),
			array(
				'title'             => __( 'Order number on the card', 'hupiko' ),
				'desc'              => __( 'Print the order number on the card', 'hupiko' ),
				'desc_tip'          => __( 'Printed as #order-number near the bottom-right corner so each card can be matched with its package.', 'hupiko' ),
				'id'                => 'hupiko_gift_cards_show_order_no',
				'type'              => 'checkbox',
				'default'           => 'yes',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_gift_cards_enabled' ),
			),
			array( 'type' => 'sectionend', 'id' => 'hupiko_gift_cards_section' ),
			array(
				'title' => __( 'Gift note field', 'hupiko' ),
				'type'  => 'title',
				'desc'  => Hupiko_Settings::flow_notice() . __( 'These settings shape the note the cards are printed from: how it is collected on the checkout page and how it appears on the order list.', 'hupiko' ),
				'id'    => 'hupiko_gift_note_section',
			),
			array(
				'title'    => __( 'Order note fields', 'hupiko' ),
				'desc'     => __( 'Split into gift note + note to store', 'hupiko' ),
				'desc_tip' => __( 'The order note becomes "Gift note" and a separate "Note to store" field is added below it.', 'hupiko' ),
				'hupiko_more' => __( 'The default order note field becomes "Gift note" (for the recipient; added to the package), and a separate "Note to store" field for the store is added below it. The note to store is for packaging or delivery requests: it is saved to the order and shown on the order edit screen and in the admin new-order email; it is not shown to the customer and is never printed on the card.', 'hupiko' ),
				'id'       => 'hupiko_checkout_store_note',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Note character limit', 'hupiko' ),
				'desc'              => __( 'Maximum character limit for the note field on the checkout page. 0 = unlimited.', 'hupiko' ),
				'hupiko_more'       => __( 'Long notes still fit on the card; the print layout adapts.', 'hupiko' ),
				'id'                => 'hupiko_orders_note_maxlength',
				'type'              => 'number',
				'default'           => '0',
				'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
			),
			array(
				'title'         => __( 'Note column on the orders page', 'hupiko' ),
				'desc'          => __( 'Show column', 'hupiko' ),
				'desc_tip'      => __( 'Adds a gift note yes/no (✓/✗) column to the order list.', 'hupiko' ),
				'hupiko_more'   => __( 'Adds a note yes/no (✓/✗) column to the order list, handy for spotting which orders will produce a card; works on both the classic and HPOS order screens. When the gift note / note-to-store split is enabled, this becomes two columns: Gift note and Note to store.', 'hupiko' ),
				'id'            => 'hupiko_orders_gift_note_column',
				'type'          => 'checkbox',
				'default'       => 'no',
				'checkboxgroup' => 'start',
			),
			array(
				'desc'              => __( 'Show the note content directly instead of a check mark', 'hupiko' ),
				'desc_tip'          => __( 'The column shows the note text instead of ✓/✗.', 'hupiko' ),
				'hupiko_more'       => __( 'If checked, the note text is shown in the column instead of ✓/✗ (long notes are shortened; the full text appears on hover).', 'hupiko' ),
				'id'                => 'hupiko_orders_note_column_content',
				'type'              => 'checkbox',
				'default'           => 'no',
				'checkboxgroup'     => 'end',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_orders_gift_note_column' ),
			),
			array( 'type' => 'sectionend', 'id' => 'hupiko_gift_note_section' ),
		);
	}

	public static function settings_extra() {
		if ( 'note' !== Hupiko_Settings::current_section() ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Tools', 'hupiko' ); ?></h2>
		<p>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hupiko_gift_cards&test=1' ), 'hupiko-gift-cards' ) ); ?>" class="button" target="_blank" rel="noopener">
				<?php esc_html_e( 'Print a test card', 'hupiko' ); ?>
			</a>
			<span class="description"><?php esc_html_e( 'Opens a sample card with the saved settings in a new tab - save your changes first.', 'hupiko' ); ?></span>
		</p>
		<?php
	}
}
