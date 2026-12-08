<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-way migration from an active/installed CartFlows install on the same
 * site: reads CartFlows' own post types/meta directly (cartflows_flow,
 * cartflows_step, wcf-steps, wcf-step-type, wcf-checkout-products/
 * wcf-optin-product) and creates equivalent Quickout funnels. CartFlows
 * itself is never modified — this only reads its data.
 *
 * Model mismatch, by design: CartFlows supports multi-step funnels (landing,
 * checkout, upsell, downsell, thank you as separate steps/pages). Quickout
 * uses a flatter landing+checkout-in-one-page + thank-you model. So only the
 * product attachment (from the checkout/optin step) and the funnel title are
 * migrated automatically; upsell/downsell steps are reported as skipped
 * rather than silently dropped, since they have no direct Quickout
 * equivalent to auto-convert into.
 */
class Quickout_CartFlows_Import {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
		add_action( 'admin_post_quickout_import_cartflows', array( __CLASS__, 'handle_import' ) );
	}

	public static function is_cartflows_active() {
		return post_type_exists( 'cartflows_flow' );
	}

	public static function register_menu() {
		if ( ! self::is_cartflows_active() ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Import from CartFlows', 'quickout' ),
			__( 'Import from CartFlows', 'quickout' ),
			'manage_woocommerce',
			'quickout-import-cartflows',
			array( __CLASS__, 'render_page' )
		);
	}

	private static function get_cartflows_flows() {
		return get_posts( array(
			'post_type'      => 'cartflows_flow',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
	}

	/**
	 * Reads a CartFlows flow's steps and pulls out everything Quickout can
	 * actually use: the attached products (from whichever step carries them)
	 * and a list of step types that have no Quickout equivalent.
	 */
	private static function read_flow( $flow_id ) {
		$step_ids   = get_post_meta( $flow_id, 'wcf-steps', true );
		$step_ids   = is_array( $step_ids ) ? $step_ids : array();
		$products   = array();
		$unsupported = array();

		foreach ( $step_ids as $step_id ) {
			$step_type = get_post_meta( $step_id, 'wcf-step-type', true );

			if ( in_array( $step_type, array( 'checkout', 'landing' ), true ) ) {
				$raw = get_post_meta( $step_id, 'wcf-checkout-products', true );
				if ( is_array( $raw ) ) {
					foreach ( $raw as $i => $entry ) {
						$pid = isset( $entry['product'] ) ? absint( $entry['product'] ) : 0;
						if ( $pid && get_post( $pid ) ) {
							$products[ $pid ] = array(
								'enabled'   => true,
								'highlight' => 0 === $i, // CartFlows' first attached product is the default/primary one.
								'qty'       => isset( $entry['qty'] ) ? max( 1, absint( $entry['qty'] ) ) : 1,
							);
						}
					}
				}
			} elseif ( 'optin' === $step_type ) {
				$raw = get_post_meta( $step_id, 'wcf-optin-product', true );
				if ( is_array( $raw ) ) {
					foreach ( $raw as $i => $entry ) {
						$pid = isset( $entry['product'] ) ? absint( $entry['product'] ) : ( isset( $entry[0] ) ? absint( $entry[0] ) : 0 );
						if ( $pid && get_post( $pid ) && ! isset( $products[ $pid ] ) ) {
							$products[ $pid ] = array( 'enabled' => true, 'highlight' => 0 === $i, 'qty' => 1 );
						}
					}
				}
			} elseif ( in_array( $step_type, array( 'upsell', 'downsell' ), true ) ) {
				$unsupported[] = ucfirst( $step_type );
			}
		}

		return array( 'products' => $products, 'unsupported' => $unsupported );
	}

	public static function handle_import() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['quickout_import_cartflows_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_import_cartflows_nonce'] ) ), 'quickout_import_cartflows' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'quickout' ) );
		}

		$flow_ids = isset( $_POST['flow_ids'] ) ? array_map( 'absint', (array) $_POST['flow_ids'] ) : array();
		$results  = array();

		foreach ( $flow_ids as $flow_id ) {
			$flow = get_post( $flow_id );
			if ( ! $flow || 'cartflows_flow' !== $flow->post_type ) {
				continue;
			}

			$data = self::read_flow( $flow_id );

			// Creating the funnel triggers Quickout_Step_CPT's own
			// save_post hook, which auto-creates the Landing + Thank You
			// steps exactly as if a merchant clicked "Add New" themselves.
			$new_funnel_id = wp_insert_post( array(
				'post_type'   => Quickout_Funnel_CPT::POST_TYPE,
				'post_title'  => $flow->post_title . ' (from CartFlows)',
				'post_status' => 'draft',
			) );

			if ( is_wp_error( $new_funnel_id ) || ! $new_funnel_id ) {
				$results[] = array( 'title' => $flow->post_title, 'ok' => false );
				continue;
			}

			if ( ! empty( $data['products'] ) ) {
				update_post_meta( $new_funnel_id, Quickout_Funnel_Products::META_KEY, $data['products'] );
			}

			$results[] = array(
				'title'       => $flow->post_title,
				'ok'          => true,
				'funnel_id'   => $new_funnel_id,
				'products'    => count( $data['products'] ),
				'unsupported' => $data['unsupported'],
			);
		}

		set_transient( 'quickout_cartflows_import_results_' . get_current_user_id(), $results, 60 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=quickout_funnel&page=quickout-import-cartflows&imported=1' ) );
		exit;
	}

	public static function render_page() {
		$flows   = self::get_cartflows_flows();
		$results = get_transient( 'quickout_cartflows_import_results_' . get_current_user_id() );
		if ( isset( $_GET['imported'] ) ) {
			delete_transient( 'quickout_cartflows_import_results_' . get_current_user_id() );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import from CartFlows', 'quickout' ); ?></h1>
			<p><?php esc_html_e( 'CartFlows is active on this site. Pick the funnels below to bring into Quickout as new draft funnels — review and publish each one when you\'re happy with it.', 'quickout' ); ?></p>
			<p class="description">
				<?php esc_html_e( 'What migrates: funnel name and attached WooCommerce products (the first product becomes the pre-selected one). Quickout uses a single landing+checkout page instead of separate steps, so any CartFlows Upsell/Downsell steps are not auto-converted — you\'ll see a note for those below and can rebuild them with Quickout\'s own one-click upsell shortcode after importing.', 'quickout' ); ?>
			</p>

			<?php if ( $results ) : ?>
				<div class="notice notice-success">
					<p><strong><?php esc_html_e( 'Import finished:', 'quickout' ); ?></strong></p>
					<ul style="list-style:disc;padding-left:20px;">
						<?php foreach ( $results as $r ) : ?>
							<li>
								<?php if ( $r['ok'] ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( $r['funnel_id'] ) ); ?>"><?php echo esc_html( $r['title'] ); ?></a>
									&mdash; <?php echo esc_html( sprintf( _n( '%d product', '%d products', $r['products'], 'quickout' ), $r['products'] ) ); ?>
									<?php if ( ! empty( $r['unsupported'] ) ) : ?>
										<em><?php echo esc_html( sprintf( __( '(skipped: %s steps — no Quickout equivalent)', 'quickout' ), implode( ', ', $r['unsupported'] ) ) ); ?></em>
									<?php endif; ?>
								<?php else : ?>
									<?php echo esc_html( $r['title'] ); ?> &mdash; <?php esc_html_e( 'import failed', 'quickout' ); ?>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( empty( $flows ) ) : ?>
				<p><?php esc_html_e( 'No CartFlows funnels found on this site.', 'quickout' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="quickout_import_cartflows">
					<?php wp_nonce_field( 'quickout_import_cartflows', 'quickout_import_cartflows_nonce' ); ?>
					<table class="widefat striped" style="max-width:600px;">
						<thead><tr><th style="width:30px;"></th><th><?php esc_html_e( 'CartFlows Funnel', 'quickout' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $flows as $flow ) : ?>
								<tr>
									<td><input type="checkbox" name="flow_ids[]" value="<?php echo esc_attr( $flow->ID ); ?>" checked></td>
									<td><?php echo esc_html( $flow->post_title ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Import Selected Funnels', 'quickout' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
