<?php
/**
 * Getting started: the four steps that leave the store ready for NF-e, in
 * order, built from the diagnostic checks.
 *
 * Shown at the top of the plugin page until everything is done, and as a
 * notice on the plugins screen and the product list, where "Dismiss" hides
 * it for that user for good.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Getting started checklist.
 */
class Dotes_Fiscal_Onboarding {

	const DISMISSED_META = 'dotes_fiscal_onboarding_dismissed';
	const SCREENS        = array( 'plugins', 'edit-product' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'admin_post_dotes_fiscal_onboarding_dismiss', array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * The steps, in order. Each one: id, ok, title, text, url and action.
	 *
	 * @return array<int,array{id:string,ok:bool,title:string,text:string,url:string,action:string}>
	 */
	public static function steps() {
		$items = Dotes_Fiscal_Diagnostic::items();
		$steps = array();

		$steps[] = self::from_item( 'company', $items['issuer'], __( 'Company data', 'dotes-fiscal' ), 'settings', __( 'Fill in the company data', 'dotes-fiscal' ) );
		$steps[] = self::from_item( 'certificate', $items['certificate'], __( 'A1 digital certificate', 'dotes-fiscal' ), 'certificate', __( 'Upload the certificate', 'dotes-fiscal' ) );

		$products = self::from_item( 'products', $items['products'], __( 'Fiscal data of the products', 'dotes-fiscal' ), '', __( 'Show the products to fill in', 'dotes-fiscal' ) );
		if ( ! $products['ok'] ) {
			$products['url'] = Dotes_Fiscal_Catalog::summary()['total'] > 0
				? Dotes_Fiscal_Catalog::incomplete_url()
				: admin_url( 'post-new.php?post_type=product' );
		}
		$steps[] = $products;

		// The rest of the checklist: store address, checkout fields, protected folder.
		$rest  = array_diff_key( $items, array_flip( array( 'issuer', 'certificate', 'products' ) ) );
		$store = array(
			'id'     => 'store',
			'ok'     => true,
			'title'  => __( 'Store ready for NF-e', 'dotes-fiscal' ),
			'text'   => __( 'Store address, checkout fields and protected folder are fine.', 'dotes-fiscal' ),
			'url'    => dotes_fiscal_page_url( 'diagnostic' ),
			'action' => __( 'Open the diagnostic', 'dotes-fiscal' ),
		);
		foreach ( $rest as $item ) {
			if ( 'red' === $item['status'] ) {
				$store['ok']   = false;
				/* translators: %s: title of a diagnostic item, for example "Checkout fields". */
				$store['text'] = sprintf( __( 'Pending: %s.', 'dotes-fiscal' ), $item['title'] );
				break;
			}
		}
		$steps[] = $store;

		return $steps;
	}

	/**
	 * All steps done?
	 *
	 * @return bool
	 */
	public static function done() {
		foreach ( self::steps() as $step ) {
			if ( ! $step['ok'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A step from a diagnostic item: done only when the item is green.
	 *
	 * @param string $id     Step id.
	 * @param array  $item   Diagnostic item.
	 * @param string $title  Step title.
	 * @param string $tab    Plugin tab to open ('' = item URL).
	 * @param string $action Button label.
	 * @return array{id:string,ok:bool,title:string,text:string,url:string,action:string}
	 */
	private static function from_item( $id, array $item, $title, $tab, $action ) {
		$url = '' !== $tab ? dotes_fiscal_page_url( $tab ) : (string) $item['url'];
		return array(
			'id'     => $id,
			'ok'     => 'green' === $item['status'],
			'title'  => $title,
			'text'   => (string) $item['text'],
			'url'    => '' !== $url ? $url : dotes_fiscal_page_url( 'diagnostic' ),
			'action' => $action,
		);
	}

	/**
	 * Where the checklist appears: always on the plugin page; on the plugins
	 * and product list screens only until the user dismisses it (for good).
	 *
	 * @return bool
	 */
	private static function should_show() {
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( Dotes_Fiscal_Admin_Page::HOOK === $screen->id ) {
			return true;
		}
		if ( ! in_array( $screen->id, self::SCREENS, true ) ) {
			return false;
		}
		return ! get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
	}

	/**
	 * Small inline stylesheet for the checklist (no extra request).
	 */
	public static function styles() {
		if ( ! self::should_show() ) {
			return;
		}
		wp_register_style( 'dotes-fiscal-onboarding', false, array( 'dashicons' ), DOTES_FISCAL_VERSION );
		wp_enqueue_style( 'dotes-fiscal-onboarding' );
		wp_add_inline_style(
			'dotes-fiscal-onboarding',
			'.dotes-fiscal-onboarding-steps{margin:4px 0 8px 4px;list-style:none}'
			. '.dotes-fiscal-onboarding-steps li{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:0 0 6px}'
			. '.dotes-fiscal-onboarding-steps .dashicons{color:#8c8f94}'
			. '.dotes-fiscal-onboarding-steps .is-done .dashicons{color:#00a32a}'
			. '.dotes-fiscal-onboarding-steps .is-done .dotes-fiscal-onboarding-text{color:#646970}'
			. '.dotes-fiscal-onboarding-steps .is-next .dashicons{color:#2271b1}'
		);
	}

	/**
	 * Prints the checklist.
	 */
	public static function notice() {
		if ( ! self::should_show() ) {
			return;
		}
		$steps = self::steps();
		$total = count( $steps );
		$done  = count( array_filter( array_column( $steps, 'ok' ) ) );
		if ( $done === $total ) {
			return;
		}

		$screen    = get_current_screen();
		$on_page   = Dotes_Fiscal_Admin_Page::HOOK === $screen->id;
		$next_seen = false;
		?>
		<div class="notice notice-info dotes-fiscal-onboarding">
			<p><strong>
				<?php
				printf(
					/* translators: 1: steps done, 2: total of steps. */
					esc_html__( 'Dotes Fiscal: getting started (%1$d of %2$d done)', 'dotes-fiscal' ),
					(int) $done,
					(int) $total
				);
				?>
			</strong></p>
			<ol class="dotes-fiscal-onboarding-steps">
				<?php foreach ( $steps as $step ) : ?>
					<?php
					$is_next = ! $step['ok'] && ! $next_seen;
					if ( $is_next ) {
						$next_seen = true;
					}
					?>
					<li class="<?php echo esc_attr( $step['ok'] ? 'is-done' : ( $is_next ? 'is-next' : 'is-pending' ) ); ?>">
						<span class="dashicons <?php echo esc_attr( $step['ok'] ? 'dashicons-yes-alt' : 'dashicons-marker' ); ?>" aria-hidden="true"></span>
						<strong><?php echo esc_html( $step['title'] ); ?></strong>
						<span class="dotes-fiscal-onboarding-text"><?php echo esc_html( $step['text'] ); ?></span>
						<?php if ( $is_next ) : ?>
							<a class="button button-primary button-small" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['action'] ); ?></a>
						<?php elseif ( ! $step['ok'] ) : ?>
							<a href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['action'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( ! $on_page ) : ?>
				<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dotes_fiscal_onboarding_dismiss' ), 'dotes_fiscal_onboarding_dismiss' ) ); ?>"><?php esc_html_e( 'Dismiss', 'dotes-fiscal' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * "Dismiss": hides the notice for this user for good (the checklist stays
	 * on the plugin page).
	 */
	public static function dismiss() {
		check_admin_referer( 'dotes_fiscal_onboarding_dismiss' );
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dotes-fiscal' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
