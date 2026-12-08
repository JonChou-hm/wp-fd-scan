<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Free plan = 1 active funnel. Pro = unlimited. Every gate in the plugin
 * that needs to know "are we allowed to do this" goes through here so the
 * limit is defined in exactly one place.
 */
class Quickout_Limits {

	const FREE_FUNNEL_LIMIT = 1;

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_limit_notice' ) );
	}

	/**
	 * All features are free indefinitely for the launch period (business
	 * decision, 2026-08-14 — no fixed end date). When gating eventually
	 * returns it will be usage/count-based (e.g. landing page count, product
	 * limits), not a time-boxed trial, and will be decided later — don't
	 * pre-build an expiry mechanism speculatively.
	 */
	public static function is_pro() {
		return true;
	}

	/**
	 * Whether $funnel_id is allowed to receive a new page assignment right
	 * now. On the free plan, only the single oldest funnel (by post date)
	 * qualifies — this keeps behaviour predictable if a merchant creates
	 * several funnel containers before assigning pages to them.
	 */
	public static function can_use_funnel( $funnel_id ) {
		if ( self::is_pro() ) {
			return true;
		}

		$funnels = get_posts(
			array(
				'post_type'      => Quickout_Funnel_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => self::FREE_FUNNEL_LIMIT,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);

		return in_array( (int) $funnel_id, array_map( 'intval', $funnels ), true );
	}

	public static function maybe_show_limit_notice() {
		if ( self::is_pro() ) {
			return;
		}
		if ( Quickout_Funnel_CPT::count_funnels() <= self::FREE_FUNNEL_LIMIT ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'edit-quickout_funnel' !== $screen->id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<?php
				printf(
					/* translators: %d: allowed funnel count on the free plan */
					esc_html__( 'Quickout Free is limited to %d active funnel. Extra funnels stay in your list but pages can\'t be assigned to them until you upgrade.', 'quickout' ),
					self::FREE_FUNNEL_LIMIT
				);
				?>
			</p>
		</div>
		<?php
	}
}
