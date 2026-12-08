<?php
/**
 * Bootstraps the plugin: post types, shortcode, block, assets.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Plugin {

	/** @var Devenzi_Showroom_Plugin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		register_activation_hook( DEVENZI_SHOWROOM_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( DEVENZI_SHOWROOM_FILE, array( __CLASS__, 'deactivate' ) );
		Devenzi_Showroom_Clicks::init();
		Devenzi_Showroom_Export::init();
		Devenzi_Showroom_Privacy::init();
		Devenzi_Showroom_Links::init();
		Devenzi_Showroom_Sync::init();
		Devenzi_Showroom_Live::init();
		Devenzi_Showroom_Migrate::init();
		if ( class_exists( 'Devenzi_Showroom_Helfer' ) ) {
			Devenzi_Showroom_Helfer::init();
		}

		add_action( 'init', array( $this, 'register_types' ) );
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'rest_api_init', array( 'Devenzi_Showroom_Rest', 'register' ) );
		add_action( 'rest_api_init', array( 'Devenzi_Showroom_Settings', 'register_rest' ) );
		add_action( 'rest_api_init', array( 'Devenzi_Showroom_Amazon', 'register_rest' ) );
		add_action( 'rest_api_init', array( 'Devenzi_Showroom_Styles', 'register_rest' ) );
		// The studio layer lives in the editor's main document, not in the canvas iframe.
		add_action(
			'enqueue_block_editor_assets',
			static function () {
				wp_enqueue_style( 'devenzi-showroom-block-editor' );
			}
		);
		add_shortcode( 'devenzi_product_boxes', array( $this, 'shortcode' ) );
		add_shortcode( 'devenzi_showroom', array( $this, 'shortcode' ) ); // the first name, still read
		// Inline links have a tag of their own: with the same tag as the boxes, WordPress would take
		// everything between a box above and the link's closing tag as the box's content.
		add_shortcode( 'devenzi_product_link', array( $this, 'link_shortcode' ) );
		// Priority 11: after blocks and shortcodes, before wp_filter_content_tags().
		add_filter( 'the_content', array( $this, 'text_links' ), 11 );
		add_filter( 'widget_block_content', array( $this, 'text_links' ), 11 );
		add_action( 'save_post_' . Devenzi_Showroom_Store::LAYOUT, array( 'Devenzi_Showroom_Store', 'mark_saved' ), 1 );
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( 'Devenzi_Showroom_Store', 'index_post' ), 10, 1 );
		}

		add_action( 'shutdown', array( __CLASS__, 'nudge_cron' ) );

		if ( is_admin() ) {
			Devenzi_Showroom_Admin::instance();
		}
	}

	/**
	 * With DISABLE_WP_CRON but no server cron, our jobs would never run. Spawns wp-cron.php when one is
	 * 15 minutes overdue, at most every 5 minutes; a working server cron never triggers this.
	 */
	public static function nudge_cron() {
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || wp_doing_cron() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || get_transient( 'devenzi_showroom_cron_nudge' ) ) {
			return;
		}
		set_transient( 'devenzi_showroom_cron_nudge', 1, 5 * MINUTE_IN_SECONDS );
		foreach ( wp_get_ready_cron_jobs() as $at => $hooks ) {
			if ( $at > time() - 15 * MINUTE_IN_SECONDS ) {
				break; // Sorted by time.
			}
			foreach ( array_keys( $hooks ) as $hook ) {
				if ( 0 === strpos( $hook, 'devenzi_showroom_' ) ) {
					spawn_cron();
					return;
				}
			}
		}
	}

	/** Clears scheduled jobs and data that would outlive the plugin. */
	public static function deactivate() {
		Devenzi_Showroom_Clicks::unschedule();
		Devenzi_Showroom_Links::unschedule();
		Devenzi_Showroom_Sync::unschedule();
		if ( class_exists( 'Devenzi_Showroom_Helfer' ) ) {
			Devenzi_Showroom_Helfer::unschedule();
		}
		do_action( 'devenzi_showroom_deactivate' ); // Pro: feed jobs.
		Devenzi_Showroom_Live::drop_amazon_data(); // Nothing would expire it after 24 hours while inactive.
		delete_option( Devenzi_Showroom_Store::PAGE_INDEX ); // Edits while inactive are missed, so rebuild on activation.
	}

	public static function activate() {
		self::instance()->register_types();
		Devenzi_Showroom_Store::seed_demo();
		Devenzi_Showroom_Clicks::install();
		do_action( 'devenzi_showroom_activate' ); // Pro: the feed table.
	}

	public function register_types() {
		$args = array(
			'public'       => false,
			'show_ui'      => false,
			'show_in_rest' => false,
			'rewrite'      => false,
			'supports'     => array( 'title' ),
		);
		register_post_type( Devenzi_Showroom_Store::PRODUCT, $args + array( 'label' => __( 'Products', 'devenzi-product-boxes' ) ) );
		register_post_type( Devenzi_Showroom_Store::LAYOUT, $args + array( 'label' => __( 'Comparisons', 'devenzi-product-boxes' ) ) );
	}

	public function register_assets() {
		wp_register_style( 'devenzi-showroom-frontend', DEVENZI_SHOWROOM_URL . 'assets/css/frontend.css', array(), DEVENZI_SHOWROOM_ASSET_VER );
		wp_register_style( 'devenzi-showroom-block-editor', DEVENZI_SHOWROOM_URL . 'assets/css/block.css', array(), DEVENZI_SHOWROOM_ASSET_VER );
		wp_register_script(
			'devenzi-showroom-frontend',
			DEVENZI_SHOWROOM_URL . 'assets/js/frontend.js',
			array(),
			DEVENZI_SHOWROOM_ASSET_VER,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// Kept separate so pages with a plain table load only this small script.
		wp_register_script(
			'devenzi-showroom-clicks',
			DEVENZI_SHOWROOM_URL . 'assets/js/clicks.js',
			array(),
			DEVENZI_SHOWROOM_ASSET_VER,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/** Something was rendered: Pro adds its scripts if the output needs them (e.g. Amazon store by country). */
	private function enqueue_geo() {
		do_action( 'devenzi_showroom_rendered' );
	}

	public function register_block() {
		$asset_file = DEVENZI_SHOWROOM_DIR . 'build/block.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = include $asset_file;
		wp_register_script( 'devenzi-showroom-block', DEVENZI_SHOWROOM_URL . 'build/block.js', $asset['dependencies'], $asset['version'], true );
		wp_localize_script(
			'devenzi-showroom-block',
			'devenziShowroomBlock',
			array(
				'studioUrl'   => admin_url( 'admin.php?page=' . Devenzi_Showroom_Admin::STUDIO . '&layout=' ),
				'productsUrl' => admin_url( 'admin.php?page=' . Devenzi_Showroom_Admin::APP . '&tab=products&product=' ),
				'newUrl'    => wp_nonce_url( admin_url( 'admin-post.php?action=devenzi_showroom_new' ), 'devenzi_showroom_new' ),
			)
		);
		wp_set_script_translations( 'devenzi-showroom-block', 'devenzi-product-boxes', DEVENZI_SHOWROOM_DIR . 'languages' );

		register_block_type(
			DEVENZI_SHOWROOM_DIR . 'blocks/layout',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);
		register_block_type(
			DEVENZI_SHOWROOM_DIR . 'blocks/product',
			array(
				'render_callback' => array( $this, 'render_product_block' ),
			)
		);
	}

	public function render_product_block( $attributes ) {
		$id      = isset( $attributes['product'] ) ? (int) $attributes['product'] : 0;
		$display = isset( $attributes['display'] ) ? (string) $attributes['display'] : 'box';
		$html    = $id && Devenzi_Showroom_Store::get_product( $id ) ? $this->render( Devenzi_Showroom_Store::single_layout( $id, $display ) ) : '';
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/** Turns spans marked with the "Affiliate product" format into product links. */
	public function text_links( $content ) {
		if ( false === strpos( $content, 'afs-pl-edit' ) ) {
			return $content;
		}
		$found = false;
		// Allows one level of nested spans; the alternatives never overlap, which avoids catastrophic backtracking.
		$inner = '(?:[^<]+|<(?!\/?span\b)[^>]*>|<span\b[^>]*>(?:[^<]+|<(?!\/?span\b)[^>]*>)*<\/span>)*';
		$out   = preg_replace_callback(
			'/<span\b([^>]*\bclass="[^"]*\bafs-pl-edit\b[^"]*"[^>]*)>(' . $inner . ')<\/span>/s',
			static function ( $m ) use ( &$found ) {
				// Nested links are invalid HTML.
				$words = preg_replace( '#</?a\b[^>]*>#i', '', $m[2] );
				$p     = preg_match( '/\bdata-afs-p="(\d+)"/', $m[1], $id ) ? Devenzi_Showroom_Store::get_product( (int) $id[1] ) : null;
				if ( ! $p ) {
					return $words; // Deleted product: keep the text.
				}
				$found = true;
				return Devenzi_Showroom_Render::inline_link( Devenzi_Showroom_Render::for_visitors( $p ), $words, (bool) preg_match( '/\bdata-afs-price="1"/', $m[1] ) );
			},
			$content
		);
		if ( null === $out ) {
			return $content; // PCRE limit hit; never return an empty post.
		}
		if ( $found ) {
			$this->enqueue_text();
		}
		return $out;
	}

	private function enqueue_text() {
		wp_enqueue_style( 'devenzi-showroom-frontend' );
		$this->enqueue_geo();
		if ( Devenzi_Showroom_Render::$counting ) {
			wp_enqueue_script( 'devenzi-showroom-clicks' );
		}
	}

	public function render_block( $attributes ) {
		$id   = isset( $attributes['layout'] ) ? (int) $attributes['layout'] : 0;
		$html = $this->output( $id );
		if ( '' === $html && $id && defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) {
			// Only the editor's preview says why the block is empty; visitors see nothing.
			$text = 'trash' === get_post_status( $id )
				? __( 'This comparison is in the trash. Restore it under Product Boxes › Comparisons › Recently deleted, or choose another one with “Change”.', 'devenzi-product-boxes' )
				: __( 'This comparison no longer exists. Choose another one with “Change”.', 'devenzi-product-boxes' );
			return '<div ' . get_block_wrapper_attributes() . '><p class="afs-block-gone">' . esc_html( $text ) . '</p></div>';
		}
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * [devenzi_showroom id="12"]: a comparison.
	 * [devenzi_showroom product="34" show="box|row|button"]: one product.
	 * [devenzi_showroom product="34" show="link" price="1"]your words[/devenzi_showroom]: an inline link,
	 * still read – new texts use [devenzi_product_link].
	 */
	public function shortcode( $atts, $content = '', $tag = 'devenzi_product_boxes' ) {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'product' => 0,
				'show'    => 'box',
				'price'   => '',
			),
			$atts,
			'devenzi_showroom'
		);
		$link = $atts['product'] && 'link' === $atts['show'];
		if ( ! $link ) {
			$p    = $atts['product'] ? Devenzi_Showroom_Store::get_product( (int) $atts['product'] ) : null;
			$html = $atts['product'] ? ( $p ? $this->render( Devenzi_Showroom_Store::single_layout( $p['id'], $atts['show'] ) ) : '' ) : $this->output( (int) $atts['id'] );
			return $html . $this->swallowed( $content, $tag );
		}
		$p = Devenzi_Showroom_Store::get_product( (int) $atts['product'] );
		if ( ! $p ) {
			return '' !== (string) $content ? wp_kses_post( $content ) : '';
		}
		return $this->link_output( $p, $content, self::yes( $atts['price'] ) );
	}

	/** [devenzi_product_link product="34" price="1"]your words[/devenzi_product_link]: an inline link. */
	public function link_shortcode( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'product' => 0,
				'price'   => '',
			),
			$atts,
			'devenzi_product_link'
		);
		$p = $atts['product'] ? Devenzi_Showroom_Store::get_product( (int) $atts['product'] ) : null;
		if ( ! $p ) {
			return '' !== (string) $content ? wp_kses_post( do_shortcode( $content ) ) : '';
		}
		return $this->link_output( $p, $content, self::yes( $atts['price'] ) );
	}

	private static function yes( $v ) {
		return in_array( strtolower( (string) $v ), array( '1', 'yes', 'true', 'ja' ), true );
	}

	/**
	 * Text WordPress handed a box or comparison as its content: a box shortcode without closing tag,
	 * followed by an old-style link with the same tag – everything up to the link's closing tag. It is
	 * the page's own text, so it is shown after the box; the link inside gets its closing tag back.
	 */
	private function swallowed( $content, $tag ) {
		if ( '' === trim( (string) $content ) ) {
			return '';
		}
		if ( preg_match( '/\[' . preg_quote( $tag, '/' ) . '\b[^\]]*\]/', $content ) ) {
			$content .= '[/' . $tag . ']';
		}
		return do_shortcode( $content );
	}

	/** Inline product link, also used for migrated shortcodes. */
	public function link_output( $p, $content, $price ) {
		Devenzi_Showroom_Render::$counting = false;
		$html = Devenzi_Showroom_Render::inline_link( Devenzi_Showroom_Render::for_visitors( $p ), '' !== trim( (string) $content ) ? wp_kses_post( do_shortcode( $content ) ) : esc_html( $p['title'] ), $price );
		$this->enqueue_text();
		return $html;
	}

	/** A comparison with its assets, also used for migrated shortcodes. */
	public function layout_output( $layout ) {
		return $this->render( $layout );
	}

	private function output( $id ) {
		$layout = $id ? Devenzi_Showroom_Store::get_layout( $id ) : null;
		return $layout ? $this->render( $layout ) : '';
	}

	private function render( $layout ) {
		wp_enqueue_style( 'devenzi-showroom-frontend' );
		Devenzi_Showroom_Render::$needs_js = false;
		Devenzi_Showroom_Render::$counting = false;
		$html = Devenzi_Showroom_Render::layout( $layout );
		if ( Devenzi_Showroom_Render::$needs_js ) {
			wp_enqueue_script( 'devenzi-showroom-frontend' );
		}
		if ( Devenzi_Showroom_Render::$counting ) {
			wp_enqueue_script( 'devenzi-showroom-clicks' );
		}
		$this->enqueue_geo();
		return $html;
	}
}
