<?php
/**
 * Overview tab: welcome steps, key numbers, recent comparisons and items needing attention.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

final class Devenzi_Showroom_Overview {

	/**
	 * Renders the overview tab.
	 *
	 * @param array  $layouts Comparisons, edited last first.
	 * @param string $new_url Link that makes a new comparison.
	 */
	public static function render( $layouts, $new_url ) {
		$admin   = Devenzi_Showroom_Settings::can_manage();
		$setup   = $admin && ! Devenzi_Showroom_Settings::get( 'setupDone' );
		$pages   = Devenzi_Showroom_Store::layout_pages(); // From the index, no content scan.
		$clicks  = Devenzi_Showroom_Clicks::recent( 'layout' );
		$app     = admin_url( 'admin.php?page=' . Devenzi_Showroom_Admin::APP );
		$counted = (bool) Devenzi_Showroom_Settings::get( 'countClicks' );

		self::welcome( $layouts, $setup, $new_url );
		if ( ! $layouts ) {
			return;
		}

		$attention = array();
		if ( $setup ) {
			$attention[] = array( 'warn', __( 'Not set up yet: Amazon partner tag, look of new comparisons, ad label.', 'devenzi-product-boxes' ), $app . '&tab=setup', __( 'Set up', 'devenzi-product-boxes' ) );
		}
		foreach ( $layouts as $l ) {
			$live = Devenzi_Showroom_Store::is_live_list( $l ) ? Devenzi_Showroom_Live::status( $l['options']['amazon'] ) : null;
			if ( $live && in_array( $live['state'], array( 'error', 'stale' ), true ) ) {
				/* translators: %s: name of the comparison */
				$attention[] = array( 'warn', sprintf( __( '“%s” gets no current products from Amazon.', 'devenzi-product-boxes' ), $l['name'] ), Devenzi_Showroom_Admin::studio_url( $l['id'] ), __( 'Open', 'devenzi-product-boxes' ) );
			}
		}
		$broken = 0;
		foreach ( Devenzi_Showroom_Links::all_status() as $s ) {
			$broken += isset( $s['state'] ) && in_array( $s['state'], Devenzi_Showroom_Links::BROKEN, true ) ? 1 : 0;
		}
		if ( $broken ) {
			/* translators: %d: number of products */
			$attention[] = array( 'warn', sprintf( _n( '%d product leads to a shop page that is gone.', '%d products lead to a shop page that is gone.', $broken, 'devenzi-product-boxes' ), $broken ), $app . '&tab=products', __( 'Check', 'devenzi-product-boxes' ) );
		}
		$unused = array_filter(
			$layouts,
			static function ( $l ) use ( $pages ) {
				return empty( $pages[ $l['id'] ] );
			}
		);
		foreach ( array_slice( $unused, 0, 2 ) as $l ) {
			/* translators: %s: name of the comparison */
			$attention[] = array( 'info', sprintf( __( '“%s” is not on any page yet.', 'devenzi-product-boxes' ), $l['name'] ), admin_url( 'post-new.php' ), __( 'Add to a post', 'devenzi-product-boxes' ) );
		}
		/**
		 * Hints of the overview Pro adds (e.g. places that could link a product): [ tone, text, url, button ].
		 *
		 * @param array[] $attention The hints so far.
		 * @param string  $app       URL of the app page.
		 */
		$attention = (array) apply_filters( 'devenzi_showroom_overview_attention', $attention, $app );
		$suggest = $admin ? (int) apply_filters( 'devenzi_showroom_feed_suggestions', 0 ) : 0;
		if ( $suggest ) {
			/* translators: %d: number of suggestions */
			$attention[] = array( 'info', sprintf( _n( '%d feed suggestion is waiting for you.', '%d feed suggestions are waiting for you.', $suggest, 'devenzi-product-boxes' ), $suggest ), $app . '&tab=feeds', __( 'Show', 'devenzi-product-boxes' ) );
		}

		$on       = count( array_filter( array_intersect_key( $pages, array_column( $layouts, 'id', 'id' ) ) ) );
		$products = (int) wp_count_posts( Devenzi_Showroom_Store::PRODUCT )->publish;
		$sum      = array_sum( $clicks );
		$kpis     = array(
			/* translators: %d: number of comparisons on a page */
			array( 'table', count( $layouts ), _nx( 'Comparison', 'Comparisons', count( $layouts ), 'number on the overview', 'devenzi-product-boxes' ), sprintf( _n( '%d on a page', '%d on pages', $on, 'devenzi-product-boxes' ), $on ), $app . '&tab=comparisons' ),
			array( 'package', $products, _nx( 'Product', 'Products', $products, 'number on the overview', 'devenzi-product-boxes' ), $broken ? sprintf( /* translators: %d: number of products */ _n( '%d with a dead link', '%d with dead links', $broken, 'devenzi-product-boxes' ), $broken ) : __( 'all links work', 'devenzi-product-boxes' ), $app . '&tab=products' ),
			array( 'pointer', $counted ? $sum : '–', _nx( 'Click', 'Clicks', $counted ? $sum : 2, 'number on the overview', 'devenzi-product-boxes' ), $counted ? __( 'on partner links, last 30 days', 'devenzi-product-boxes' ) : __( 'Counting is off', 'devenzi-product-boxes' ), $app . '&tab=stats' ),
		);
		/**
		 * Figures of the overview Pro adds: [ icon, number, label, line, url ].
		 *
		 * @param array[] $kpis The figures so far.
		 * @param string  $app  URL of the app page.
		 */
		$kpis = (array) apply_filters( 'devenzi_showroom_overview_kpis', $kpis, $app );
		if ( count( $kpis ) < 4 ) {
			// The free version: the fourth place says what Pro adds there.
			$kpis[] = array( 'link', 'Pro', __( 'Link opportunities', 'devenzi-product-boxes' ), __( 'Products your posts mention but do not link yet', 'devenzi-product-boxes' ), Devenzi_Showroom_Admin::pro_url() );
		}
		echo '<div class="afs-kpis">';
		foreach ( $kpis as $k ) {
			echo '<a class="afs-kpi" href="' . esc_url( $k[4] ) . '"><span class="afs-kpi-ic">' . wp_kses( Devenzi_Showroom_Admin::icon( $k[0] ), Devenzi_Showroom_Admin::svg_kses() ) . '</span><span class="afs-kpi-text"><strong>' . esc_html( is_int( $k[1] ) ? number_format_i18n( $k[1] ) : $k[1] ) . '</strong><span>' . esc_html( $k[2] ) . '</span><small>' . esc_html( $k[3] ) . '</small></span></a>';
		}
		echo '</div>';

		$formats = array(
			'table'    => array( 'table', __( 'Table', 'devenzi-product-boxes' ) ),
			'cards'    => array( 'cards', __( 'Cards', 'devenzi-product-boxes' ) ),
			'carousel' => array( 'cards', __( 'Carousel', 'devenzi-product-boxes' ) ),
			'podium'   => array( 'podium', __( 'Podium', 'devenzi-product-boxes' ) ),
			'box'      => array( 'box', __( 'Box', 'devenzi-product-boxes' ) ),
			'shop'     => array( 'shop', __( 'Shop', 'devenzi-product-boxes' ) ),
		);
		?>
		<div class="afs-dash">
			<section class="dz-card afs-dash-card">
				<div class="afs-dash-h">
					<h2><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'clock' ), Devenzi_Showroom_Admin::svg_kses() ); ?><?php esc_html_e( 'Edited last', 'devenzi-product-boxes' ); ?></h2>
					<a href="<?php echo esc_url( $app . '&tab=comparisons' ); ?>"><?php esc_html_e( 'All comparisons', 'devenzi-product-boxes' ); ?><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'arrow-right' ), Devenzi_Showroom_Admin::svg_kses() ); ?></a>
				</div>
				<ul class="afs-recent">
					<?php foreach ( array_slice( $layouts, 0, 4 ) as $l ) : ?>
						<?php
						$f = isset( $formats[ $l['format'] ] ) ? $formats[ $l['format'] ] : $formats['table'];
						$n = isset( $pages[ $l['id'] ] ) ? count( $pages[ $l['id'] ] ) : 0;
						$c = Devenzi_Showroom_Store::shown_count( $l );
						?>
						<li>
							<a href="<?php echo esc_url( Devenzi_Showroom_Admin::studio_url( $l['id'] ) ); ?>">
								<span class="afs-recent-img" style="--afs-accent:<?php echo esc_attr( $l['style']['accent'] ); ?>"><?php echo wp_kses( Devenzi_Showroom_Admin::icon( $f[0] ), Devenzi_Showroom_Admin::svg_kses() ); ?></span>
								<span class="afs-recent-text">
									<strong><?php echo esc_html( $l['name'] ); ?></strong>
									<span>
										<?php echo esc_html( $f[1] ); ?><i></i>
										<?php /* translators: %d: number of products */ ?>
										<?php echo esc_html( sprintf( _n( '%d product', '%d products', $c, 'devenzi-product-boxes' ), $c ) ); ?><i></i>
										<?php /* translators: %d: number of pages */ ?>
										<?php echo esc_html( $n ? sprintf( _n( 'Shown on %d page', 'Shown on %d pages', $n, 'devenzi-product-boxes' ), $n ) : __( 'Not on any page yet', 'devenzi-product-boxes' ) ); ?>
										<?php if ( $counted && ! empty( $clicks[ $l['id'] ] ) ) : ?>
											<?php /* translators: %d: number of clicks */ ?>
											<i></i><?php echo esc_html( sprintf( _n( '%d click', '%d clicks', $clicks[ $l['id'] ], 'devenzi-product-boxes' ), $clicks[ $l['id'] ] ) ); ?>
										<?php endif; ?>
									</span>
								</span>
								<?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'arrow-right' ), Devenzi_Showroom_Admin::svg_kses() ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<section class="dz-card afs-dash-card">
				<div class="afs-dash-h">
					<h2><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'bell' ), Devenzi_Showroom_Admin::svg_kses() ); ?><?php esc_html_e( 'Needs attention', 'devenzi-product-boxes' ); ?></h2>
				</div>
				<?php if ( $attention ) : ?>
					<ul class="afs-attn">
						<?php foreach ( array_slice( $attention, 0, 6 ) as $a ) : ?>
							<li class="is-<?php echo esc_attr( $a[0] ); ?>">
								<span class="afs-attn-ic"><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'warn' === $a[0] ? 'warn' : 'bulb' ), Devenzi_Showroom_Admin::svg_kses() ); ?></span>
								<span><?php echo esc_html( $a[1] ); ?></span>
								<a class="dz-btn dz-btn--sm" href="<?php echo esc_url( $a[2] ); ?>"><?php echo esc_html( $a[3] ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="afs-attn-ok"><span class="afs-attn-ic"><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'check' ), Devenzi_Showroom_Admin::svg_kses() ); ?></span><?php esc_html_e( 'All is well – every comparison is on a page and every link works.', 'devenzi-product-boxes' ); ?></p>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Welcome card with the three setup steps.
	 *
	 * @param array  $layouts Comparisons.
	 * @param bool   $setup   The setup is still to do.
	 * @param string $new_url Link that makes a new comparison.
	 */
	private static function welcome( $layouts, $setup, $new_url ) {
		$app     = admin_url( 'admin.php?page=' . Devenzi_Showroom_Admin::APP );
		$example = 1 === count( $layouts ) ? Devenzi_Showroom_Admin::studio_url( $layouts[0]['id'] ) : '';
		$steps   = array(
			array( 'package', __( 'Add products', 'devenzi-product-boxes' ), __( 'By hand or by ASIN', 'devenzi-product-boxes' ), $app . '&tab=products' ),
			array( 'brush', __( 'Shape the look', 'devenzi-product-boxes' ), __( 'Table, cards, carousel or podium', 'devenzi-product-boxes' ), $example ? $example : $new_url ),
			array( 'plus-square', __( 'Add it to a page', 'devenzi-product-boxes' ), __( 'Block or shortcode', 'devenzi-product-boxes' ), admin_url( 'post-new.php' ) ),
		);
		?>
		<section class="dz-card afs-hero">
			<div class="afs-hero-text">
				<span class="dz-pill"><?php esc_html_e( 'Welcome', 'devenzi-product-boxes' ); ?></span>
				<h2><?php echo count( $layouts ) > 1 ? esc_html__( 'Your next comparison – designed, not configured.', 'devenzi-product-boxes' ) : esc_html__( 'Your first comparison – designed, not configured.', 'devenzi-product-boxes' ); ?></h2>
				<p><?php esc_html_e( 'No shortcodes to learn, no templates to edit. Click anything in the preview and change it right there.', 'devenzi-product-boxes' ); ?></p>
				<?php // The steps lead there: the products, the studio, a new post for the block. ?>
				<ol class="dz-steps">
					<?php foreach ( $steps as $i => $s ) : ?>
						<li><a class="dz-step" href="<?php echo esc_url( $s[3] ); ?>">
							<span class="dz-step-icon"><?php echo wp_kses( Devenzi_Showroom_Admin::icon( $s[0] ), Devenzi_Showroom_Admin::svg_kses() ); ?><b><?php echo (int) ( $i + 1 ); ?></b></span>
							<strong><?php echo esc_html( $s[1] ); ?></strong>
							<span><?php echo esc_html( $s[2] ); ?></span>
						</a></li>
					<?php endforeach; ?>
				</ol>
				<?php if ( $setup ) : ?>
				<a class="dz-btn dz-btn--primary" data-devenzi-helfer-ort="showroom/einrichtung" href="<?php echo esc_url( $app . '&tab=setup' ); ?>">
					<?php esc_html_e( 'Set up in one minute', 'devenzi-product-boxes' ); ?>
					<?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'arrow-right' ), Devenzi_Showroom_Admin::svg_kses() ); ?>
				</a>
				<?php endif; ?>
				<a class="dz-btn<?php echo $setup ? '' : ' dz-btn--primary'; ?>" href="<?php echo esc_url( $example ? $example : $new_url ); ?>">
					<?php echo $example ? esc_html__( 'Open the example', 'devenzi-product-boxes' ) : ( $layouts ? esc_html__( 'New comparison', 'devenzi-product-boxes' ) : esc_html__( "Let's go", 'devenzi-product-boxes' ) ); ?>
					<?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'arrow-right' ), Devenzi_Showroom_Admin::svg_kses() ); ?>
				</a>
				<ul class="dz-facts">
					<li><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'shield' ), Devenzi_Showroom_Admin::svg_kses() ); ?><?php esc_html_e( 'Follows the Amazon rules: price date and ad notice built in', 'devenzi-product-boxes' ); ?></li>
					<li><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'zap' ), Devenzi_Showroom_Admin::svg_kses() ); ?><?php esc_html_e( 'No requests to other servers when a page opens', 'devenzi-product-boxes' ); ?></li>
					<li><?php echo wp_kses( Devenzi_Showroom_Admin::icon( 'phone' ), Devenzi_Showroom_Admin::svg_kses() ); ?><?php esc_html_e( 'Tables turn into cards on phones', 'devenzi-product-boxes' ); ?></li>
				</ul>
			</div>
			<div class="afs-hero-art" aria-hidden="true">
				<div class="afs-art-table">
					<?php for ( $r = 0; $r < 4; $r++ ) : ?>
						<div class="afs-art-row<?php echo 0 === $r ? ' is-top' : ''; ?>"><i></i><span><b></b><em></em></span><u></u><s></s></div>
					<?php endfor; ?>
				</div>
				<div class="afs-art-card"><i></i><b></b><em></em><s></s></div>
			</div>
		</section>
		<?php
	}
}
