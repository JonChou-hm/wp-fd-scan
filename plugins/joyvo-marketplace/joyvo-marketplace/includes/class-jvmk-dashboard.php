<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with JVMK_Dashboard::guard(), which calls check_admin_referer() before any posted value is read.
/**
 * The seller dashboard: [jvmk_seller_dashboard] - overview, products, orders, earnings, store settings.
 * Every form posts to admin-post.php with a nonce and redirects back.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seller dashboard.
 */
class JVMK_Dashboard {

	const TABS = array( 'overview', 'products', 'designs', 'orders', 'earnings', 'reports', 'coupons', 'reviews', 'questions', 'returns', 'team', 'store' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'jvmk_seller_dashboard', array( __CLASS__, 'render' ) );
		foreach ( array( 'become', 'product', 'product_delete', 'ship', 'withdraw', 'store' ) as $a ) {
			add_action( 'admin_post_jvmk_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	/**
	 * Dashboard URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'overview', $args = array() ) {
		$page = (int) get_option( 'jvmk_dashboard_page' );
		$base = $page ? get_permalink( $page ) : home_url( '/' );
		return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), $base );
	}

	/**
	 * Back to the dashboard with a message.
	 *
	 * @param string $tab  Tab.
	 * @param string $msg  Message key.
	 * @param string $err  Error text.
	 */
	public static function back( $tab, $msg = '', $err = '' ) {
		$args = array();
		if ( $msg ) {
			$args['jvmk_msg'] = $msg;
		}
		if ( $err ) {
			$args['jvmk_err'] = rawurlencode( $err );
		}
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	/**
	 * Gate for every handler: signed in, a seller, valid nonce.
	 *
	 * @param string $action Nonce action.
	 * @return int Seller id.
	 */
	public static function guard( $action ) {
		$uid = get_current_user_id();
		if ( ! $uid || ! check_admin_referer( 'jvmk_' . $action ) ) {
			wp_die( esc_html__( 'Please sign in again.', 'joyvo-marketplace' ) );
		}
		if ( 'become' === $action ) {
			return $uid;
		}
		// Staff act for the store they work on, within their role (JVMK_More::can); money and settings stay with the owner.
		$vid = JVMK_More::acting_vendor( $uid );
		if ( ! $vid ) {
			wp_die( esc_html__( 'Only sellers can do that.', 'joyvo-marketplace' ) );
		}
		if ( ! JVMK_More::can( $uid, $action ) ) {
			wp_die( esc_html__( 'Your role in this store cannot do that - ask the store owner.', 'joyvo-marketplace' ) );
		}
		// A store the marketplace switched off publishes nothing new; it can still ship orders that were already paid for.
		if ( 'disabled' === JVMK_Vendor::status( $vid ) && in_array( $action, array( 'product', 'answer', 'reply', 'store' ), true ) ) {
			wp_die( esc_html__( 'Your store is switched off - contact the marketplace to turn it back on.', 'joyvo-marketplace' ) );
		}
		return $vid;
	}

	/**
	 * The only markup a tab icon may hold (the icons can be changed by the jvmk_dashboard_tab_icons filter): plain SVG
	 * shapes with their geometry - no scripts, links, styles or event attributes.
	 *
	 * @return array
	 */
	public static function icon_tags() {
		$geo = array(
			'd'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'ry'              => true,
			'x'               => true,
			'y'               => true,
			'x1'              => true,
			'y1'              => true,
			'x2'              => true,
			'y2'              => true,
			'width'           => true,
			'height'          => true,
			'points'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
		);
		$tags = array();
		foreach ( array( 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon' ) as $t ) {
			$tags[ $t ] = $geo;
		}
		$tags['g'] = $geo;
		return $tags;
	}

	/**
	 * What the marketplace's own built markup may hold when it is printed: the post HTML WordPress allows, plus the
	 * pieces this plugin builds itself - SVG icons, the small follow / save / report forms (with their nonce) and the
	 * image attributes WordPress adds. Used with wp_kses() on every block of built markup.
	 *
	 * @return array
	 */
	public static function kses_ui() {
		$tags = wp_kses_allowed_html( 'post' );
		$base = array(
			'class'       => true,
			'id'          => true,
			'aria-hidden' => true,
			'aria-label'  => true,
		);
		$tags['svg'] = $base + array(
			'viewbox'         => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'role'            => true,
			'focusable'       => true,
			'xmlns'           => true,
		);
		foreach ( self::icon_tags() as $t => $attrs ) {
			$tags[ $t ] = $attrs + $base;
		}
		$tags['form']     = $base + array(
			'method' => true,
			'action' => true,
		);
		$tags['input']    = $base + array(
			'type'  => true,
			'name'  => true,
			'value' => true,
		);
		$tags['button']   = $base + array(
			'type'  => true,
			'name'  => true,
			'value' => true,
		);
		$tags['select']   = $base + array( 'name' => true );
		$tags['option']   = array(
			'value'    => true,
			'selected' => true,
		);
		$tags['textarea'] = $base + array(
			'name'        => true,
			'rows'        => true,
			'maxlength'   => true,
			'placeholder' => true,
		);
		$tags['details']  = $base + array( 'open' => true );
		$tags['summary']  = $base;
		$tags['img']      = ( $tags['img'] ?? array() ) + array(
			'srcset'   => true,
			'sizes'    => true,
			'loading'  => true,
			'decoding' => true,
		);
		return $tags;
	}

	/**
	 * The page.
	 *
	 * @return string
	 */
	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<div class="jvmk-card"><p>' . esc_html__( 'Sign in to open your seller dashboard.', 'joyvo-marketplace' ) . '</p><p><a class="jvmk-btn" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Sign in or register', 'joyvo-marketplace' ) . '</a></p></div>';
		}
		$me  = get_current_user_id();
		$uid = JVMK_More::acting_vendor( $me ) ? JVMK_More::acting_vendor( $me ) : $me;
		ob_start();
		self::notices();
		if ( ! JVMK_Vendor::is_vendor( $uid ) ) {
			self::become_form();
			return ob_get_clean();
		}
		$status = JVMK_Vendor::status( $uid );
		if ( 'pending' === $status ) {
			echo '<div class="jvmk-banner-note">' . esc_html__( 'Your store is waiting for approval. You can set it up now - it goes live once it is approved.', 'joyvo-marketplace' ) . '</div>';
		} elseif ( 'disabled' === $status ) {
			echo '<div class="jvmk-banner-note jvmk-bad">' . esc_html__( 'Your store is switched off. Contact the marketplace to switch it back on.', 'joyvo-marketplace' ) . '</div>';
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$labels = array(
			'overview' => __( 'Overview', 'joyvo-marketplace' ),
			'products' => __( 'Products', 'joyvo-marketplace' ),
			'orders'   => __( 'Orders', 'joyvo-marketplace' ),
			'earnings' => __( 'Earnings', 'joyvo-marketplace' ),
			'reports'  => __( 'Reports', 'joyvo-marketplace' ),
			'reviews'  => __( 'Reviews', 'joyvo-marketplace' ),
			'questions' => __( 'Questions', 'joyvo-marketplace' ),
			'store'    => __( 'Store settings', 'joyvo-marketplace' ),
		);
		$icons     = array(
			'overview' => '<path d="M3 13h8V3H3zm0 8h8v-6H3zm10 0h8V11h-8zm0-18v6h8V3z"/>',
			'products' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>',
			'orders'   => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0"/>',
			'earnings' => '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
			'store'    => '<path d="M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6"/>',
			'reports'  => '<path d="M3 3v18h18M7 15l4-4 3 3 5-6"/>',
			'reviews'  => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
			'questions' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		);
		$labels = (array) apply_filters( 'jvmk_dashboard_tabs', $labels );   // Pro adds Sell a design, Coupons, Returns, Team
		$icons  = (array) apply_filters( 'jvmk_dashboard_tab_icons', $icons );
		$tab    = isset( $labels[ $tab ] ) && JVMK_More::can( $me, $tab ) ? $tab : 'overview';
		$store     = JVMK_Vendor::store( $uid );
		$store_url = JVMK_Vendor::store_url( $uid );
		$badges    = array(
			'active'   => __( 'Live', 'joyvo-marketplace' ),
			'pending'  => __( 'Waiting for approval', 'joyvo-marketplace' ),
			'disabled' => __( 'Switched off', 'joyvo-marketplace' ),
		);
		echo '<div class="jvmk-dash"><header class="jvmk-dash-head">';
		echo wp_kses( $store['logo'] ? wp_get_attachment_image( $store['logo'], 'thumbnail', false, array( 'class' => 'jvmk-store-logo' ) ) : '<span class="jvmk-store-logo jvmk-initial">' . esc_html( mb_substr( JVMK_Vendor::store_name( $uid ), 0, 1 ) ) . '</span>', JVMK_Dashboard::kses_ui() );
		echo '<div class="jvmk-dash-title"><span class="jvmk-eyebrow">' . esc_html__( 'Seller dashboard', 'joyvo-marketplace' ) . '</span><strong>' . esc_html( JVMK_Vendor::store_name( $uid ) ) . '</strong><span class="jvmk-badge jvmk-badge-' . esc_attr( $status ) . '">' . esc_html( $badges[ $status ] ) . '</span></div>';
		if ( $store_url ) {
			printf( '<a class="jvmk-btn jvmk-btn-ghost" href="%s">%s</a>', esc_url( $store_url ), esc_html__( 'View my store', 'joyvo-marketplace' ) );
		}
		echo '</header>';
		do_action( 'jvmk_dashboard_top', $uid );
		echo '<div class="jvmk-dash-body"><nav class="jvmk-tabs" aria-label="' . esc_attr__( 'Seller dashboard', 'joyvo-marketplace' ) . '">';
		foreach ( $labels as $k => $label ) {
			if ( ! JVMK_More::can( $me, $k ) ) {
				continue;
			}
			printf(
				'<a class="%s" href="%s"%s><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>%s</a>',
				esc_attr( $k === $tab ? 'is-on' : '' ),
				esc_url( self::url( $k ) ),
				$k === $tab ? ' aria-current="page"' : '',
				wp_kses( (string) ( $icons[ $k ] ?? '' ), self::icon_tags() ),
				esc_html( $label )
			);
		}
		echo '</nav><div class="jvmk-panel">';
		if ( method_exists( __CLASS__, 'tab_' . $tab ) ) {
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $uid );
		} else {
			$owners = (array) apply_filters( 'jvmk_dashboard_tab_owners', array( 'reports' => 'JVMK_Pro' ) );
			$cb     = array( $owners[ $tab ] ?? 'JVMK_More', 'tab_' . $tab );
			if ( is_callable( $cb ) ) {
				call_user_func( $cb, $uid );
			}
		}
		echo '</div></div></div>';
		return ob_get_clean();
	}

	/**
	 * Success / error messages.
	 */
	private static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msgs = array(
			'saved'     => __( 'Saved.', 'joyvo-marketplace' ),
			'deleted'   => __( 'Product removed.', 'joyvo-marketplace' ),
			'shipped'   => __( 'Marked as shipped - the buyer has been told.', 'joyvo-marketplace' ),
			'requested' => __( 'Withdrawal requested. You will be told when it is paid.', 'joyvo-marketplace' ),
			'welcome'   => __( 'Welcome! Set up your store below.', 'joyvo-marketplace' ),
		);
		if ( ! empty( $_GET['jvmk_msg'] ) ) {
			$k = sanitize_key( wp_unslash( $_GET['jvmk_msg'] ) );
			if ( isset( $msgs[ $k ] ) ) {
				echo '<div class="jvmk-ok">' . esc_html( $msgs[ $k ] ) . '</div>';
			}
		}
		if ( ! empty( $_GET['jvmk_err'] ) ) {
			echo '<div class="jvmk-err">' . esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['jvmk_err'] ) ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- our own redirect's message: unslashed, url-decoded, then sanitize_text_field() and escaped
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * A signed-in customer can become a seller.
	 */
	private static function become_form() {
		?>
		<div class="jvmk-card">
			<h2><?php esc_html_e( 'Start selling', 'joyvo-marketplace' ); ?></h2>
			<p><?php esc_html_e( 'Open your own store on this marketplace. You list products, we handle checkout, and you get paid out from your earnings.', 'joyvo-marketplace' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jvmk_become' ); ?>
				<input type="hidden" name="action" value="jvmk_become" />
				<label><?php esc_html_e( 'Store name', 'joyvo-marketplace' ); ?><input type="text" name="store_name" required maxlength="80" /></label>
				<button class="jvmk-btn" type="submit"><?php esc_html_e( 'Open my store', 'joyvo-marketplace' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Overview: money, orders, products.
	 *
	 * @param int $uid Seller.
	 */
	private static function tab_overview( $uid ) {
		$b      = JVMK_Ledger::balance( $uid );
		$rows   = JVMK_Ledger::rows( $uid, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) );
		$sales  = 0.0;
		$orders = array();
		foreach ( $rows as $r ) {
			$sales                       += (float) $r['gross'];
			$orders[ (int) $r['order_id'] ] = 1;
		}
		$count = (int) ( new WP_Query(
			array(
				'post_type'      => 'product',
				'author'         => $uid,
				'post_status'    => array( 'publish', 'pending', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		) )->found_posts;
		// 2026-10-06 - coloured cards with icons (owner: "my plug-in looks a little bland. Not like dokan").
		$cards = array(
			array( __( 'Sales, last 30 days', 'joyvo-marketplace' ), wc_price( $sales ), 'a', '<path d="M3 3v18h18M7 15l4-4 3 3 5-6"/>' ),
			array( __( 'Orders, last 30 days', 'joyvo-marketplace' ), esc_html( (string) count( $orders ) ), 'b', '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0"/>' ),
			array( __( 'Ready to withdraw', 'joyvo-marketplace' ), wc_price( $b['withdrawable'] ), 'g', '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>' ),
			array( __( 'Clearing', 'joyvo-marketplace' ), wc_price( $b['pending'] + $b['clearing'] ), 'o', '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>' ),
			array( __( 'Products', 'joyvo-marketplace' ), esc_html( (string) $count ), 'p', '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>' ),
			array( __( 'Paid out', 'joyvo-marketplace' ), wc_price( $b['paid'] ), 't', '<path d="M20 6 9 17l-5-5"/>' ),
		);
		echo '<div class="jvmk-cards">';
		foreach ( $cards as $c ) {
			echo wp_kses( '<div class="jvmk-stat jvmk-tone-' . esc_attr( $c[2] ) . '"><i><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $c[3] . '</svg></i><span>' . esc_html( $c[0] ) . '</span><strong>' . wp_kses_post( $c[1] ) . '</strong></div>', JVMK_Dashboard::kses_ui() );
		}
		echo '</div>';
		do_action( 'jvmk_dashboard_overview', $uid );
		/* translators: %s: commission percent */
		echo '<p class="jvmk-muted">' . esc_html( sprintf( __( 'The marketplace keeps %s%% of each sale. Money becomes available to withdraw after the order is completed and the clearing period passes.', 'joyvo-marketplace' ), wc_format_decimal( JVMK_Vendor::rate( $uid ), 1 ) ) ) . '</p>';
	}

	/**
	 * Products: list + add/edit form.
	 *
	 * @param int $uid Seller.
	 */
	private static function tab_products( $uid ) {
		// Which of the seller's own products to open in the form (read only; saving it is nonce-checked).
		$edit = absint( filter_input( INPUT_GET, 'edit', FILTER_SANITIZE_NUMBER_INT ) );
		$p    = $edit ? wc_get_product( $edit ) : null;
		if ( $p && (int) get_post_field( 'post_author', $edit ) !== $uid ) {
			$p = null;
		}
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'author'         => $uid,
				'post_status'    => array( 'publish', 'pending', 'draft' ),
				'posts_per_page' => 100,
			)
		);
		?>
		<h3><?php echo $p ? esc_html__( 'Edit product', 'joyvo-marketplace' ) : esc_html__( 'Add a product', 'joyvo-marketplace' ); ?></h3>
		<form class="jvmk-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'jvmk_product' ); ?>
			<input type="hidden" name="action" value="jvmk_product" />
			<input type="hidden" name="product_id" value="<?php echo esc_attr( $p ? $p->get_id() : 0 ); ?>" />
			<label><?php esc_html_e( 'Name', 'joyvo-marketplace' ); ?><input type="text" name="name" required maxlength="200" value="<?php echo esc_attr( $p ? $p->get_name() : '' ); ?>" /></label>
			<div class="jvmk-row">
				<label><?php esc_html_e( 'Price', 'joyvo-marketplace' ); ?><input type="number" name="price" step="0.01" min="0" required value="<?php echo esc_attr( $p ? $p->get_regular_price() : '' ); ?>" /></label>
				<label><?php esc_html_e( 'Sale price (optional)', 'joyvo-marketplace' ); ?><input type="number" name="sale_price" step="0.01" min="0" value="<?php echo esc_attr( $p ? $p->get_sale_price() : '' ); ?>" /></label>
				<label><?php esc_html_e( 'Stock (blank = unlimited)', 'joyvo-marketplace' ); ?><input type="number" name="stock" min="0" value="<?php echo esc_attr( $p && $p->get_manage_stock() ? (string) $p->get_stock_quantity() : '' ); ?>" /></label>
			</div>
			<label><?php esc_html_e( 'Description', 'joyvo-marketplace' ); ?><textarea name="description" rows="5"><?php echo esc_textarea( $p ? $p->get_description() : '' ); ?></textarea></label>
			<label><?php esc_html_e( 'Photo', 'joyvo-marketplace' ); ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp" /></label>
			<label class="jvmk-check"><input type="checkbox" name="virtual" value="1" <?php checked( $p && $p->is_virtual() ); ?> /> <?php esc_html_e( 'Nothing to ship (a service or a download)', 'joyvo-marketplace' ); ?></label>
			<label><?php esc_html_e( 'Options (optional) - one per line: name | price | stock', 'joyvo-marketplace' ); ?><textarea name="options" rows="3" placeholder="<?php esc_attr_e( "Large / Black | 25 | 10\nSmall / Black | 22", 'joyvo-marketplace' ); ?>"><?php echo esc_textarea( $p ? (string) get_post_meta( $p->get_id(), '_jvmk_options', true ) : '' ); ?></textarea></label>
			<button class="jvmk-btn" type="submit"><?php echo $p ? esc_html__( 'Save changes', 'joyvo-marketplace' ) : esc_html__( 'Add product', 'joyvo-marketplace' ); ?></button>
			<?php if ( $p ) : ?>
				<a class="jvmk-link" href="<?php echo esc_url( self::url( 'products' ) ); ?>"><?php esc_html_e( 'Cancel', 'joyvo-marketplace' ); ?></a>
			<?php endif; ?>
		</form>
		<h3><?php esc_html_e( 'Your products', 'joyvo-marketplace' ); ?></h3>
		<?php
		do_action( 'jvmk_products_tools', $uid );   // Pro: spreadsheet import / export
		if ( ! $q->have_posts() ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'No products yet - add your first one above.', 'joyvo-marketplace' ) . '</p>';
			return;
		}
		echo '<table class="jvmk-table"><thead><tr><th>' . esc_html__( 'Product', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Price', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $q->posts as $post ) {
			$prod = wc_get_product( $post->ID );
			if ( ! $prod ) {
				continue;
			}
			$status = 'publish' === $post->post_status ? __( 'Live', 'joyvo-marketplace' ) : ( 'pending' === $post->post_status ? __( 'Waiting for review', 'joyvo-marketplace' ) : __( 'Draft', 'joyvo-marketplace' ) );
			echo '<tr><td><a href="' . esc_url( get_permalink( $post->ID ) ) . '">' . esc_html( $prod->get_name() ) . '</a></td><td>' . wp_kses_post( $prod->get_price_html() ) . '</td><td>' . esc_html( $status ) . '</td><td class="jvmk-actions">';
			echo '<a href="' . esc_url( self::url( 'products', array( 'edit' => $post->ID ) ) ) . '">' . esc_html__( 'Edit', 'joyvo-marketplace' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( __( 'Remove this product?', 'joyvo-marketplace' ) ) . '\');">';
			wp_nonce_field( 'jvmk_product_delete' );
			echo '<input type="hidden" name="action" value="jvmk_product_delete" /><input type="hidden" name="product_id" value="' . esc_attr( (string) $post->ID ) . '" /><button class="jvmk-link" type="submit">' . esc_html__( 'Remove', 'joyvo-marketplace' ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Orders with this seller's lines.
	 *
	 * @param int $uid Seller.
	 */
	private static function tab_orders( $uid ) {
		$list = JVMK_Orders::for_vendor( $uid );
		if ( ! $list ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'No orders yet. They show up here the moment someone buys from you.', 'joyvo-marketplace' ) . '</p>';
			return;
		}
		foreach ( $list as $row ) {
			$order    = $row['order'];
			$shipped  = $order->get_meta( '_jvmk_shipped_' . $uid );
			$needs    = false;
			echo '<div class="jvmk-order"><div class="jvmk-order-head"><strong>#' . esc_html( $order->get_order_number() ) . '</strong> <span>' . esc_html( wc_format_datetime( $order->get_date_created() ) ) . '</span> <span class="jvmk-pill">' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</span> <strong class="jvmk-right">' . wp_kses_post( wc_price( $row['total'], array( 'currency' => $order->get_currency() ) ) ) . '</strong></div><ul>';
			foreach ( $row['items'] as $item ) {
				$product = $item->get_product();
				$needs   = $needs || ( $product && ! $product->is_virtual() );
				echo '<li>' . esc_html( $item->get_name() ) . ' &times; ' . esc_html( (string) $item->get_quantity() ) . '</li>';
			}
			echo '</ul>';
			if ( $needs ) {
				$addr = $order->get_formatted_shipping_address() ? $order->get_formatted_shipping_address() : $order->get_formatted_billing_address();
				echo '<div class="jvmk-ship-to"><span>' . esc_html__( 'Ship to', 'joyvo-marketplace' ) . '</span>' . wp_kses_post( $addr ) . '</div>';
				if ( $shipped ) {
					/* translators: %s: tracking */
					echo '<p class="jvmk-muted">' . esc_html( sprintf( __( 'Shipped - tracking: %s', 'joyvo-marketplace' ), $shipped ) ) . '</p>';
				} elseif ( in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
					echo '<form class="jvmk-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'jvmk_ship' );
					echo '<input type="hidden" name="action" value="jvmk_ship" /><input type="hidden" name="order_id" value="' . esc_attr( (string) $order->get_id() ) . '" />';
					echo '<input type="text" name="tracking" placeholder="' . esc_attr__( 'Carrier and tracking number', 'joyvo-marketplace' ) . '" required maxlength="120" /> <button class="jvmk-btn" type="submit">' . esc_html__( 'Mark shipped', 'joyvo-marketplace' ) . '</button></form>';
				}
			}
			echo '</div>';
		}
	}

	/**
	 * Earnings: balance, withdraw, history.
	 *
	 * @param int $uid Seller.
	 */
	private static function tab_earnings( $uid ) {
		$b     = JVMK_Ledger::balance( $uid );
		$store = JVMK_Vendor::store( $uid );
		echo '<div class="jvmk-cards">';
		foreach ( array(
			array( __( 'Ready to withdraw', 'joyvo-marketplace' ), $b['withdrawable'] ),
			array( __( 'Clearing', 'joyvo-marketplace' ), $b['pending'] + $b['clearing'] ),
			array( __( 'Requested', 'joyvo-marketplace' ), $b['requested'] ),
			array( __( 'Paid out', 'joyvo-marketplace' ), $b['paid'] ),
		) as $c ) {
			echo '<div class="jvmk-stat"><span>' . esc_html( $c[0] ) . '</span><strong>' . wp_kses_post( wc_price( $c[1] ) ) . '</strong></div>';
		}
		echo '</div>';
		if ( '' === trim( (string) $store['payout']['details'] ) ) {
			echo '<p class="jvmk-banner-note">' . esc_html__( 'Add how you want to be paid in Store settings before you request a withdrawal.', 'joyvo-marketplace' ) . '</p>';
		} elseif ( $b['withdrawable'] >= (float) JVMK_Settings::get( 'min_withdraw' ) && JVMK_Vendor::is_active( $uid ) ) {
			?>
			<form class="jvmk-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jvmk_withdraw' ); ?>
				<input type="hidden" name="action" value="jvmk_withdraw" />
				<input type="number" name="amount" step="0.01" min="<?php echo esc_attr( (string) JVMK_Settings::get( 'min_withdraw' ) ); ?>" max="<?php echo esc_attr( (string) $b['withdrawable'] ); ?>" value="<?php echo esc_attr( (string) $b['withdrawable'] ); ?>" required />
				<button class="jvmk-btn" type="submit"><?php esc_html_e( 'Request withdrawal', 'joyvo-marketplace' ); ?></button>
			</form>
			<?php
		}
		$ws = JVMK_Ledger::withdrawals( $uid );
		if ( $ws ) {
			echo '<h3>' . esc_html__( 'Withdrawals', 'joyvo-marketplace' ) . '</h3><table class="jvmk-table"><thead><tr><th>' . esc_html__( 'Date', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Amount', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Note', 'joyvo-marketplace' ) . '</th></tr></thead><tbody>';
			foreach ( $ws as $w ) {
				echo '<tr><td>' . esc_html( mysql2date( get_option( 'date_format' ), $w['created_at'] ) ) . '</td><td>' . wp_kses_post( wc_price( $w['amount'] ) ) . '</td><td>' . esc_html( ucfirst( $w['status'] ) ) . '</td><td>' . esc_html( (string) $w['note'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Store settings.
	 *
	 * @param int $uid Seller.
	 */
	private static function tab_store( $uid ) {
		$s       = JVMK_Vendor::store( $uid );
		$methods = (array) JVMK_Settings::get( 'methods' );
		$labels  = array(
			'paypal' => __( 'PayPal', 'joyvo-marketplace' ),
			'bank'   => __( 'Bank transfer', 'joyvo-marketplace' ),
		);
		?>
		<form class="jvmk-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'jvmk_store' ); ?>
			<input type="hidden" name="action" value="jvmk_store" />
			<div class="jvmk-row">
				<label><?php esc_html_e( 'Store name', 'joyvo-marketplace' ); ?><input type="text" name="name" required maxlength="80" value="<?php echo esc_attr( $s['name'] ); ?>" /></label>
				<label><?php esc_html_e( 'Store address', 'joyvo-marketplace' ); ?><input type="text" name="slug" maxlength="60" value="<?php echo esc_attr( $s['slug'] ); ?>" /></label>
				<label><?php esc_html_e( 'Phone (optional)', 'joyvo-marketplace' ); ?><input type="text" name="phone" maxlength="40" value="<?php echo esc_attr( $s['phone'] ); ?>" /></label>
			</div>
			<label><?php esc_html_e( 'About your store', 'joyvo-marketplace' ); ?><textarea name="about" rows="4"><?php echo esc_textarea( $s['about'] ); ?></textarea></label>
			<div class="jvmk-row">
				<label><?php esc_html_e( 'Logo', 'joyvo-marketplace' ); ?><input type="file" name="logo_file" accept="image/jpeg,image/png,image/webp" /></label>
				<label><?php esc_html_e( 'Banner', 'joyvo-marketplace' ); ?><input type="file" name="banner_file" accept="image/jpeg,image/png,image/webp" /></label>
			</div>
			<label><?php esc_html_e( 'Shipping and return policies', 'joyvo-marketplace' ); ?><textarea name="policies" rows="4"><?php echo esc_textarea( $s['policies'] ); ?></textarea></label>
			<?php do_action( 'jvmk_store_vacation_field', $s );   // Pro: vacation mode ?>
			<h3><?php esc_html_e( 'Shipping', 'joyvo-marketplace' ); ?></h3>
			<div class="jvmk-row">
				<?php do_action( 'jvmk_store_shipping_fields', $s );   // Pro: the seller's own shipping rates ?>
				<label><?php esc_html_e( 'Ships within (days)', 'joyvo-marketplace' ); ?><input type="number" min="0" max="60" name="processing_days" value="<?php echo esc_attr( (string) $s['processing_days'] ); ?>" /></label>
			</div>
			<label><?php esc_html_e( 'How your store shows in search (one sentence)', 'joyvo-marketplace' ); ?><input type="text" name="seo_description" maxlength="170" value="<?php echo esc_attr( (string) $s['seo_description'] ); ?>" /></label>
			<?php do_action( 'jvmk_store_form_extra', $uid ); ?>
			<h3><?php esc_html_e( 'How you get paid', 'joyvo-marketplace' ); ?></h3>
			<div class="jvmk-row">
				<label><?php esc_html_e( 'Method', 'joyvo-marketplace' ); ?>
					<select name="payout_method">
						<?php foreach ( $methods as $m ) : ?>
							<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $s['payout']['method'], $m ); ?>><?php echo esc_html( $labels[ $m ] ?? $m ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'PayPal email or bank details', 'joyvo-marketplace' ); ?><textarea name="payout_details" rows="2"><?php echo esc_textarea( $s['payout']['details'] ); ?></textarea></label>
			</div>
			<button class="jvmk-btn" type="submit"><?php esc_html_e( 'Save store', 'joyvo-marketplace' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Upload an image the seller sent (images only), owned by the seller.
	 *
	 * @param string $field   File field.
	 * @param int    $post_id Attach to.
	 * @return int Attachment id, 0 when nothing was sent.
	 */
	private static function upload_image( $field, $post_id = 0 ) {
		if ( empty( $_FILES[ $field ]['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$check = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		if ( ! in_array( $check['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return 0;
		}
		$id = media_handle_upload( $field, $post_id );
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Become a seller.
	 */
	public static function handle_become() {
		check_admin_referer( 'jvmk_become' );
		$uid = self::guard( 'become' );
		if ( JVMK_Vendor::is_vendor( $uid ) ) {
			// Already a seller (pending, active or disabled): the form never changes an existing store's status.
			self::back( 'store', '', __( 'You already have a store.', 'joyvo-marketplace' ) );
		}
		$name = sanitize_text_field( wp_unslash( $_POST['store_name'] ?? '' ) );
		if ( '' === $name ) {
			self::back( 'overview', '', __( 'Give your store a name.', 'joyvo-marketplace' ) );
		}
		JVMK_Vendor::make_vendor( $uid, $name );
		self::back( 'store', 'welcome' );
	}

	/**
	 * Add / edit a product.
	 */
	public static function handle_product() {
		check_admin_referer( 'jvmk_product' );
		$uid = self::guard( 'product' );
		$id  = absint( $_POST['product_id'] ?? 0 );
		if ( $id && ( 'product' !== get_post_type( $id ) || (int) get_post_field( 'post_author', $id ) !== $uid ) ) {
			wp_die( esc_html__( 'That product is not yours.', 'joyvo-marketplace' ) );
		}
		$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$price = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ) );
		if ( '' === $name || '' === $price ) {
			self::back( 'products', '', __( 'A product needs a name and a price.', 'joyvo-marketplace' ) );
		}
		$product = $id ? wc_get_product( $id ) : new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$sale = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['sale_price'] ?? '' ) ) );
		$product->set_sale_price( '' !== $sale && (float) $sale < (float) $price ? $sale : '' );
		$product->set_description( wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) ) );
		$stock = isset( $_POST['stock'] ) ? sanitize_text_field( wp_unslash( $_POST['stock'] ) ) : '';
		$product->set_manage_stock( '' !== $stock );
		if ( '' !== $stock ) {
			$product->set_stock_quantity( max( 0, (int) $stock ) );
		}
		$product->set_virtual( ! empty( $_POST['virtual'] ) );
		if ( ! $id ) {
			$product->set_status( JVMK_Settings::get( 'review_products' ) || ! JVMK_Vendor::is_active( $uid ) ? 'pending' : 'publish' );
		}
		$id = $product->save();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_author' => $uid,
			)
		);
		$img = self::upload_image( 'image', $id );
		if ( $img ) {
			set_post_thumbnail( $id, $img );
		}
		JVMK_More::apply_options( $id, wp_unslash( $_POST['options'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per line
		self::back( 'products', 'saved' );
	}

	/**
	 * Remove a product (to the bin, recoverable by the admin).
	 */
	public static function handle_product_delete() {
		check_admin_referer( 'jvmk_product_delete' );
		$uid = self::guard( 'product_delete' );
		$id  = absint( $_POST['product_id'] ?? 0 );
		if ( ! $id || 'product' !== get_post_type( $id ) || (int) get_post_field( 'post_author', $id ) !== $uid ) {
			wp_die( esc_html__( 'That product is not yours.', 'joyvo-marketplace' ) );
		}
		wp_trash_post( $id );
		self::back( 'products', 'deleted' );
	}

	/**
	 * Mark a seller's part of an order shipped.
	 */
	public static function handle_ship() {
		check_admin_referer( 'jvmk_ship' );
		$uid      = self::guard( 'ship' );
		$order    = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
		$tracking = sanitize_text_field( wp_unslash( $_POST['tracking'] ?? '' ) );
		if ( ! $order || '' === $tracking ) {
			self::back( 'orders', '', __( 'Add the carrier and tracking number.', 'joyvo-marketplace' ) );
		}
		// Only an order being fulfilled can be shipped - never a cancelled, refunded, failed, unpaid or already completed one.
		if ( ! $order->has_status( array( 'processing', 'on-hold' ) ) ) {
			self::back( 'orders', '', __( 'Only paid orders that are waiting to ship can be marked shipped.', 'joyvo-marketplace' ) );
		}
		$mine = false;
		$all  = true;
		foreach ( $order->get_items() as $item ) {
			if ( (int) $item->get_meta( '_jvmk_vendor' ) === $uid ) {
				$mine = true;
			} else {
				$all = false;
			}
		}
		if ( ! $mine ) {
			wp_die( esc_html__( 'That order has nothing from your store.', 'joyvo-marketplace' ) );
		}
		$order->update_meta_data( '_jvmk_shipped_' . $uid, $tracking );
		/* translators: 1: store name, 2: tracking */
		$order->add_order_note( sprintf( __( '%1$s shipped their items. Tracking: %2$s', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $uid ), $tracking ), true );
		$order->save();
		if ( $all ) {
			$order->update_status( 'completed', __( 'Shipped by the seller.', 'joyvo-marketplace' ) );
		}
		self::back( 'orders', 'shipped' );
	}

	/**
	 * Request a withdrawal.
	 */
	public static function handle_withdraw() {
		check_admin_referer( 'jvmk_withdraw' );
		$uid = self::guard( 'withdraw' );
		if ( ! JVMK_Vendor::is_active( $uid ) ) {
			self::back( 'earnings', '', __( 'Your store needs to be approved first.', 'joyvo-marketplace' ) );
		}
		$res = JVMK_Ledger::request_withdrawal( $uid, (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '0' ) ) ) );
		if ( is_wp_error( $res ) ) {
			self::back( 'earnings', '', $res->get_error_message() );
		}
		self::back( 'earnings', 'requested' );
	}

	/**
	 * Save store settings.
	 */
	public static function handle_store() {
		check_admin_referer( 'jvmk_store' );
		$uid = self::guard( 'store' );
		$in  = array(
			'name'           => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'slug'           => sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ),
			'about'          => wp_kses_post( wp_unslash( $_POST['about'] ?? '' ) ),
			'phone'          => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
			'policies'       => wp_kses_post( wp_unslash( $_POST['policies'] ?? '' ) ),
			'seo_description' => sanitize_text_field( wp_unslash( $_POST['seo_description'] ?? '' ) ),
			'processing_days' => absint( $_POST['processing_days'] ?? 0 ),
			'payout_method'  => sanitize_key( wp_unslash( $_POST['payout_method'] ?? '' ) ),
			'payout_details' => sanitize_textarea_field( wp_unslash( $_POST['payout_details'] ?? '' ) ),
		);
		$logo   = self::upload_image( 'logo_file' );
		$banner = self::upload_image( 'banner_file' );
		if ( $logo ) {
			$in['logo'] = $logo;
		}
		if ( $banner ) {
			$in['banner'] = $banner;
		}
		$res = JVMK_Vendor::save_store( $uid, $in );
		if ( is_wp_error( $res ) ) {
			self::back( 'store', '', $res->get_error_message() );
		}
		do_action( 'jvmk_store_saved', $uid );
		self::back( 'store', 'saved' );
	}
}
