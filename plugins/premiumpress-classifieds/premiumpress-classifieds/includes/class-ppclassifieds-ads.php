<?php
/**
 * Classified-ad rules: ad type (for sale / for rent / swap / free), the rent
 * period, and "Mark as sold".
 *
 * Everything is stored the way the PremiumPress Classifieds theme stores it, so
 * a site that upgrades keeps its ads exactly as they are:
 * - ad type   = a term of the `ct_listing_type` taxonomy (slugs sale, rent, swap, free)
 * - rent      = post meta `ct_price_period` (month, week or day)
 * - sold      = post meta `ppt_sold` = '1' and `ppt_sold_at` (plus the shared `_ppt_sold`)
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPClassifieds_Ads {

	const TAX         = 'ct_listing_type';
	const PERIOD_META = 'ct_price_period';
	const SOLD        = 'ppt_sold';
	const SOLD_AT     = 'ppt_sold_at';
	const SOLD_SHARED = '_ppt_sold';
	/** The theme's "Ad types & prices" option; switched on so upgraded sites keep showing ad types. */
	const THEME_OPTION = 'ppt_ct_ad_types';

	public function register(): void {
		add_action( 'init', array( __CLASS__, 'taxonomy' ), 5 );
		add_action( 'init', array( __CLASS__, 'ensure_terms' ), 20 );
		add_action( 'ppclassifieds_field_saved', array( $this, 'apply_rules' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'after_terms' ), 10, 4 );
		add_filter( 'ppclassifieds_display_field', array( $this, 'display' ), 10, 3 );
		add_filter( 'ppclassifieds_card_badge', array( $this, 'badge' ), 10, 2 );
		add_filter( 'ppclassifieds_show_contact', array( $this, 'show_contact' ), 10, 2 );
		add_filter( 'ppclassifieds_account_state', array( $this, 'account_state' ), 10, 2 );
		add_action( 'ppclassifieds_account_item_actions', array( $this, 'account_actions' ), 10, 2 );
		add_filter( 'ppclassifieds_item_action', array( $this, 'item_action' ), 10, 3 );
		add_filter( 'ppclassifieds_flash_messages', array( $this, 'messages' ) );
		add_action( 'ppclassifieds_single_after_content', array( $this, 'sold_notice' ) );
		add_action( 'add_meta_boxes_' . PPClassifieds_Post_Types::TYPE, array( $this, 'sold_box' ) );
		add_action( 'save_post_' . PPClassifieds_Post_Types::TYPE, array( $this, 'save_sold_box' ), 30, 2 );
	}

	/** @return array<string, string> slug => label */
	public static function type_labels(): array {
		return array(
			'sale' => __( 'For sale', 'premiumpress-classifieds' ),
			'rent' => __( 'For rent', 'premiumpress-classifieds' ),
			'swap' => __( 'For swap', 'premiumpress-classifieds' ),
			'free' => __( 'For free', 'premiumpress-classifieds' ),
		);
	}

	/** @return array<string, string> stored value => label */
	public static function period_labels(): array {
		return array(
			'month' => __( 'Per month', 'premiumpress-classifieds' ),
			'week'  => __( 'Per week', 'premiumpress-classifieds' ),
			'day'   => __( 'Per day', 'premiumpress-classifieds' ),
		);
	}

	/** Same settings as the theme's taxonomy: private, no URLs of its own. */
	public static function taxonomy(): void {
		register_taxonomy(
			self::TAX,
			PPClassifieds_Post_Types::TYPE,
			array(
				'labels'             => array(
					'name'          => __( 'Ad types', 'premiumpress-classifieds' ),
					'singular_name' => __( 'Ad type', 'premiumpress-classifieds' ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => false,
				'show_in_rest'       => false,
				'hierarchical'       => false,
				'query_var'          => false,
				'rewrite'            => false,
			)
		);
	}

	/** Create the four type terms once (the theme looks them up by slug). */
	public static function ensure_terms(): void {
		if ( '1' === get_option( 'ppclassifieds_types_seeded' ) ) {
			return;
		}
		foreach ( self::type_labels() as $slug => $label ) {
			if ( ! term_exists( $slug, self::TAX ) ) {
				wp_insert_term( $label, self::TAX, array( 'slug' => $slug ) );
			}
		}
		update_option( 'ppclassifieds_types_seeded', '1', false );
	}

	/** On activation: turn ad types on in the theme's own setting if the site has none yet. */
	public static function activate(): void {
		if ( false === get_option( self::THEME_OPTION, false ) ) {
			add_option(
				self::THEME_OPTION,
				array(
					'types_on'   => 1,
					'periods_on' => 1,
				),
				'',
				false
			);
		}
	}

	public static function type( int $post_id ): string {
		$terms = get_the_terms( $post_id, self::TAX );
		return is_array( $terms ) && $terms ? (string) $terms[0]->slug : '';
	}

	public static function is_sold( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, self::SOLD, true ) || '1' === (string) get_post_meta( $post_id, self::SOLD_SHARED, true );
	}

	public static function set_sold( int $post_id, bool $sold ): void {
		if ( $sold ) {
			update_post_meta( $post_id, self::SOLD, '1' );
			update_post_meta( $post_id, self::SOLD_AT, time() );
			update_post_meta( $post_id, self::SOLD_SHARED, '1' );
		} else {
			delete_post_meta( $post_id, self::SOLD );
			delete_post_meta( $post_id, self::SOLD_AT );
			delete_post_meta( $post_id, self::SOLD_SHARED );
		}
	}

	/* ===== Rules (same as the theme): free = price 0, only rentals keep a period ===== */

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @param string $value
	 */
	public function apply_rules( $post_id, $key, $value ): void {
		if ( self::PERIOD_META === $key || 'price' === $key ) {
			self::normalise( (int) $post_id );
		}
	}

	/**
	 * @param int    $object_id
	 * @param array  $terms
	 * @param array  $tt_ids
	 * @param string $taxonomy
	 */
	public function after_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::TAX === $taxonomy ) {
			self::normalise( (int) $object_id );
		}
	}

	private static function normalise( int $post_id ): void {
		static $busy = false;
		if ( $busy ) {
			return;
		}
		$busy = true;
		$type = self::type( $post_id );
		if ( 'free' === $type ) {
			update_post_meta( $post_id, 'price', '0' );
		}
		if ( '' !== $type && 'rent' !== $type ) {
			delete_post_meta( $post_id, self::PERIOD_META );
		} elseif ( 'rent' === $type && '' === (string) get_post_meta( $post_id, self::PERIOD_META, true ) ) {
			update_post_meta( $post_id, self::PERIOD_META, 'month' );
		}
		$busy = false;
	}

	/* ===== Display ===== */

	/**
	 * Price reads "Free", "Swap" or "£40 / month" as the ad type needs.
	 *
	 * @param string $text
	 * @param string $key
	 * @param int    $post_id
	 */
	public function display( $text, $key, $post_id ): string {
		if ( 'price' !== $key ) {
			return (string) $text;
		}
		$type = self::type( (int) $post_id );
		if ( 'free' === $type ) {
			return __( 'Free', 'premiumpress-classifieds' );
		}
		if ( 'swap' === $type && ( '' === (string) $text || '0' === (string) get_post_meta( (int) $post_id, 'price', true ) ) ) {
			return __( 'Swap', 'premiumpress-classifieds' );
		}
		$period = (string) get_post_meta( (int) $post_id, self::PERIOD_META, true );
		if ( '' !== (string) $text && 'rent' === $type && '' !== $period ) {
			$short = array(
				'month' => __( 'month', 'premiumpress-classifieds' ),
				'week'  => __( 'week', 'premiumpress-classifieds' ),
				'day'   => __( 'day', 'premiumpress-classifieds' ),
			);
			/* translators: 1: price, 2: period, e.g. "month" */
			return sprintf( __( '%1$s / %2$s', 'premiumpress-classifieds' ), $text, $short[ $period ] ?? $period );
		}
		return (string) $text;
	}

	/**
	 * @param string $badge
	 * @param int    $post_id
	 */
	public function badge( $badge, $post_id ): string {
		return self::is_sold( (int) $post_id ) ? __( 'Sold', 'premiumpress-classifieds' ) : (string) $badge;
	}

	/**
	 * Nobody needs to message the seller about a sold item.
	 *
	 * @param bool $show
	 * @param int  $post_id
	 */
	public function show_contact( $show, $post_id ): bool {
		return $show && ! self::is_sold( (int) $post_id );
	}

	/** @param int $post_id */
	public function sold_notice( $post_id ): void {
		if ( self::is_sold( (int) $post_id ) ) {
			echo '<p class="ppd-notice">' . esc_html__( 'This item has been sold.', 'premiumpress-classifieds' ) . '</p>';
		}
	}

	/* ===== My listings: Mark as sold / available again ===== */

	/**
	 * @param array $state
	 * @param int   $post_id
	 */
	public function account_state( $state, $post_id ): array {
		return self::is_sold( (int) $post_id ) ? array( 'sold', __( 'Sold', 'premiumpress-classifieds' ) ) : (array) $state;
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $item
	 */
	public function account_actions( $post_id, $item ): void {
		if ( 'publish' !== $item->post_status ) {
			return;
		}
		if ( self::is_sold( (int) $post_id ) ) {
			printf( '<a href="%s">%s</a>', esc_url( PPClassifieds_Submit::item_url( (int) $post_id, 'unsold' ) ), esc_html__( 'Available again', 'premiumpress-classifieds' ) );
		} else {
			printf( '<a href="%s">%s</a>', esc_url( PPClassifieds_Submit::item_url( (int) $post_id, 'sold' ) ), esc_html__( 'Mark as sold', 'premiumpress-classifieds' ) );
		}
	}

	/**
	 * The owner's check (can_edit) and the nonce have already passed.
	 *
	 * @param string $code
	 * @param string $do
	 * @param int    $post_id
	 */
	public function item_action( $code, $do, $post_id ): string {
		if ( 'sold' === $do ) {
			self::set_sold( (int) $post_id, true );
			return 'marked_sold';
		}
		if ( 'unsold' === $do ) {
			self::set_sold( (int) $post_id, false );
			return 'marked_available';
		}
		return (string) $code;
	}

	/** @param array $map */
	public function messages( $map ): array {
		$map['marked_sold']      = array( 'success', __( 'Marked as sold. Buyers can still see it, with a Sold badge.', 'premiumpress-classifieds' ) );
		$map['marked_available'] = array( 'success', __( 'The item is available again.', 'premiumpress-classifieds' ) );
		return (array) $map;
	}

	/* ===== Admin: a Sold tick box ===== */

	public function sold_box(): void {
		add_meta_box( 'ppclassifieds-sold', __( 'Sold', 'premiumpress-classifieds' ), array( $this, 'render_sold_box' ), PPClassifieds_Post_Types::TYPE, 'side' );
	}

	/** @param WP_Post $post */
	public function render_sold_box( $post ): void {
		wp_nonce_field( 'ppclassifieds_sold_box', 'ppclassifieds_sold_nonce' );
		printf(
			'<label><input type="checkbox" name="ppclassifieds_sold" value="1" %s> %s</label>',
			checked( self::is_sold( (int) $post->ID ), true, false ),
			esc_html__( 'This item has been sold', 'premiumpress-classifieds' )
		);
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public function save_sold_box( $post_id, $post ): void {
		if ( ! isset( $_POST['ppclassifieds_sold_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['ppclassifieds_sold_nonce'] ) ), 'ppclassifieds_sold_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$want = ! empty( $_POST['ppclassifieds_sold'] );
		if ( $want !== self::is_sold( (int) $post_id ) ) {
			self::set_sold( (int) $post_id, $want );
		}
	}
}
