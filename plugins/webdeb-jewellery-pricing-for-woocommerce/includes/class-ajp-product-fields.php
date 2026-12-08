<?php
/**
 * Product editor — "Jewellery Pricing" tab for simple products, plus the shared
 * editor renderer used by variation panels.
 *
 * Meta keys are unchanged from 2.x.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Product_Fields {

	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs',            [ $this, 'add_product_tab' ] );
		add_action( 'woocommerce_product_data_panels',          [ $this, 'render_tab_panel' ] );
		add_action( 'woocommerce_admin_process_product_object', [ $this, 'save_product_object' ] );
		add_action( 'woocommerce_process_product_meta',         [ $this, 'after_product_saved' ], 99 );
		add_action( 'admin_enqueue_scripts',                    [ $this, 'enqueue_assets' ] );
	}

	/* ── Tab ────────────────────────────────────────────────────────────── */

	public function add_product_tab( $tabs ) {
		$tabs['wdjp_jewellery'] = [
			'label'    => __( 'Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ),
			'target'   => 'wdjp_jewellery_data',
			'class'    => [ 'hide_if_variable', 'hide_if_grouped', 'hide_if_external' ],
			'priority' => 15,
		];
		return $tabs;
	}

	/* ── Assets ─────────────────────────────────────────────────────────── */

	public function enqueue_assets( $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) { return; }
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'product' ) { return; }

		wp_enqueue_style( 'wdjp-admin', WDJP_PLUGIN_URL . 'assets/admin.css', [], WDJP_VERSION );
		wp_enqueue_script( 'wdjp-product', WDJP_PLUGIN_URL . 'assets/product.js', [ 'jquery' ], WDJP_VERSION, true );
		wp_localize_script( 'wdjp-product', 'WDJP_Product', self::script_data() );
	}

	public static function script_data(): array {
		$metals = [];
		foreach ( WDJP_Metal_Manager::get_metals() as $m ) {
			$metals[ $m['id'] ] = [ 'name' => $m['name'], 'rate' => (float) $m['rate'], 'gst' => (float) ( $m['gst'] ?? 0 ) ];
		}
		$stones = [];
		foreach ( WDJP_Stone_Manager::get_stones() as $s ) {
			$stones[ $s['id'] ] = [ 'name' => $s['name'], 'rate' => (float) $s['rate'] ];
		}
		return [
			'metals'   => (object) $metals,
			'karats'   => (object) WDJP_Metal_Manager::get_karat_purities(),
			'stones'   => (object) $stones,
			'mode'     => wdjp_setting( 'display_price_mode' ),
			'currency' => wdjp_currency_symbol(),
			'decimals' => wc_get_price_decimals(),
			'i18n'     => [
				'metal'        => __( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'wastage'      => __( 'Wastage', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'stones'       => __( 'Stones', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'making'       => __( 'Making charge', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'beforeTax'    => __( 'Before tax', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'gst'          => __( 'GST', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'perGram'      => __( '/g', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'fillIn'       => __( 'Choose metal, purity and weight to see the price.', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'managed'      => __( 'Managed by Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'modeTotal'    => __( 'Shown to customers · incl. GST', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'modeBefore'   => __( 'Shown to customers · before tax', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'modeMaterial' => __( 'Shown to customers · metal + stones', 'webdeb-jewellery-pricing-for-woocommerce' ),
			],
		];
	}

	/* ── Panel ──────────────────────────────────────────────────────────── */

	public function render_tab_panel(): void {
		global $post;
		$pid = $post ? (int) $post->ID : 0;
		echo '<div id="wdjp_jewellery_data" class="panel woocommerce_options_panel hidden">';
		self::render_editor( [ 'scope' => 'simple', 'id' => $pid ] );
		echo '</div>';
	}

	/**
	 * Field name map for a scope.
	 */
	public static function names( string $scope, $loop ): array {
		if ( $scope === 'variation' ) {
			$l = (int) $loop;
			return [
				'enabled'      => "wdjp_variation_enabled[$l]",
				'metal'        => "wdjp_var_metal_id[$l]",
				'karat'        => "wdjp_var_karat[$l]",
				'weight'       => "wdjp_var_metal_weight[$l]",
				'wastage_on'   => "wdjp_var_wastage_enabled[$l]",
				'wastage_pct'  => "wdjp_var_wastage_percent[$l]",
				'stones'       => "wdjp_var_stones[$l]",
				'making_type'  => "wdjp_var_making_type[$l]",
				'making_value' => "wdjp_var_making_value[$l]",
				'gst'          => "wdjp_var_gst_percent[$l]",
			];
		}
		return [
			'enabled'      => '_wdjp_enabled',
			'metal'        => '_wdjp_metal_id',
			'karat'        => '_wdjp_karat',
			'weight'       => '_wdjp_metal_weight',
			'wastage_on'   => '_wdjp_wastage_enabled',
			'wastage_pct'  => '_wdjp_wastage_percent',
			'stones'       => '_wdjp_stones',
			'making_type'  => '_wdjp_making_charge_type',
			'making_value' => '_wdjp_making_charge_value',
			'gst'          => '_wdjp_gst_percent',
		];
	}

	/**
	 * Shared editor (simple product tab + each variation).
	 */
	public static function render_editor( array $ctx ): void {
		$scope = $ctx['scope'] ?? 'simple';
		$id    = (int) ( $ctx['id'] ?? 0 );
		$loop  = $ctx['loop'] ?? null;
		$n     = self::names( $scope, $loop );
		$uid   = 'ajp-ed-' . $scope . '-' . $id;

		$enabled      = (string) get_post_meta( $id, '_wdjp_enabled', true ) === '1';
		$metal_id     = (string) get_post_meta( $id, '_wdjp_metal_id', true );
		$karat        = (string) get_post_meta( $id, '_wdjp_karat', true );
		$weight       = get_post_meta( $id, '_wdjp_metal_weight', true );
		$making_type  = (string) get_post_meta( $id, '_wdjp_making_charge_type', true ) ?: 'percentage';
		$making_val   = get_post_meta( $id, '_wdjp_making_charge_value', true );
		$gst          = get_post_meta( $id, '_wdjp_gst_percent', true );

		$metals = WDJP_Metal_Manager::get_metals_for_ui( $metal_id );
		$karats = WDJP_Metal_Manager::get_karats_for_ui( $karat );

		if ( $metal_id === '' && count( $metals ) === 1 ) { $metal_id = $metals[0]['id']; }
		if ( $gst === '' || $gst === false || (float) $gst <= 0 ) {
			$gst = WDJP_Price_Calculator::get_gst( $id, $metal_id );
		}
		$sym         = wdjp_currency_symbol();
		?>
		<div class="ajp-editor ajp-editor--<?php echo esc_attr( $scope ); ?>" id="<?php echo esc_attr( $uid ); ?>"
		     data-scope="<?php echo esc_attr( $scope ); ?>" data-id="<?php echo esc_attr( $id ); ?>"
		     <?php echo $loop !== null ? 'data-loop="' . esc_attr( $loop ) . '"' : ''; ?>>

			<input type="hidden" name="<?php echo $scope === 'variation' ? 'wdjp_variation_vid[' . esc_attr( $loop ) . ']' : 'wdjp_editor_present'; ?>" value="<?php echo esc_attr( $id ); ?>">

			<div class="ajp-ed-toggle">
				<label class="ajp-switch">
					<input type="checkbox" value="1" data-role="enabled" name="<?php echo esc_attr( $n['enabled'] ); ?>" <?php checked( $enabled ); ?>>
					<span class="ajp-switch-ui" aria-hidden="true"></span>
				</label>
				<div class="ajp-ed-toggle-text">
					<strong><?php esc_html_e( 'Dynamic jewellery pricing', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></strong>
					<span><?php esc_html_e( 'Price is calculated live from today’s metal rate — no manual price updates needed.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
				</div>
				<span class="ajp-ed-badge" data-out="badge"></span>
			</div>

			<div class="ajp-ed-body" <?php echo $enabled ? '' : 'hidden'; ?>>
				<div class="ajp-ed-form">

					<section class="ajp-ed-sec">
						<h4><?php WDJP_Admin_Settings::the_icon( 'coins' ); ?><?php esc_html_e( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h4>
						<div class="ajp-ed-grid ajp-ed-grid--3">
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<select data-role="metal" name="<?php echo esc_attr( $n['metal'] ); ?>">
									<option value=""><?php esc_html_e( 'Select…', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
									<?php foreach ( $metals as $m ) : ?>
										<option value="<?php echo esc_attr( $m['id'] ); ?>" <?php selected( $metal_id, $m['id'] ); ?>><?php echo esc_html( $m['name'] . ' — ' . $sym . number_format_i18n( (float) $m['rate'], 2 ) . '/g' ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'Purity', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<select data-role="karat" name="<?php echo esc_attr( $n['karat'] ); ?>">
									<option value=""><?php esc_html_e( 'Select…', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
									<?php foreach ( $karats as $k => $pct ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $karat, (string) $k ); ?>><?php echo esc_html( $k . ' (' . $pct . '%)' ); ?></option>
									<?php endforeach; ?>
								</select>
								<small class="ajp-fld-hint" data-out="karat-rate"></small>
							</label>
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'Net metal weight', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<span class="ajp-input-affix">
									<input type="number" data-role="weight" name="<?php echo esc_attr( $n['weight'] ); ?>" value="<?php echo esc_attr( $weight ); ?>" step="0.001" min="0" placeholder="0.000">
									<em>g</em>
								</span>
							</label>
						</div>
					</section>

					<?php
					/**
					 * Add-ons (AJP Pro) add editor sections here — e.g. wastage and stones.
					 *
					 * @param array $ctx scope, id, loop, names, uid
					 */
					do_action( 'wdjp_editor_sections', [ 'scope' => $scope, 'id' => $id, 'loop' => $loop, 'names' => $n, 'uid' => $uid ] );
					?>
					<?php if ( ! has_action( 'wdjp_editor_sections' ) && $scope === 'simple' ) : ?>
						<p class="ajp-ed-note"><?php
							printf(
								/* translators: %s: link to AJP Pro */
								esc_html__( 'Need stones, wastage or per-variation pricing? They are available in the %s add-on.', 'webdeb-jewellery-pricing-for-woocommerce' ),
								'<a href="' . esc_url( WDJP_PRO_URL ) . '" target="_blank" rel="noopener">AJP Pro</a>'
							);
						?></p>
					<?php endif; ?>

					<section class="ajp-ed-sec">
						<h4><?php WDJP_Admin_Settings::the_icon( 'hammer' ); ?><?php esc_html_e( 'Making charge & GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h4>
						<div class="ajp-ed-grid ajp-ed-grid--3">
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'Making charge type', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<select data-role="making-type" name="<?php echo esc_attr( $n['making_type'] ); ?>">
									<option value="percentage" <?php selected( $making_type, 'percentage' ); ?>><?php esc_html_e( '% of metal + stones', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
									<option value="per_piece" <?php selected( $making_type, 'per_piece' ); ?>><?php esc_html_e( 'Fixed per piece', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
								</select>
							</label>
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'Making charge', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<span class="ajp-input-affix">
									<input type="number" data-role="making-value" name="<?php echo esc_attr( $n['making_value'] ); ?>" value="<?php echo esc_attr( $making_val !== '' ? $making_val : 14 ); ?>" step="0.01" min="0">
									<em data-out="making-unit"><?php echo $making_type === 'per_piece' ? esc_html( $sym ) : '%'; ?></em>
								</span>
							</label>
							<label class="ajp-fld">
								<span class="ajp-fld-label"><?php esc_html_e( 'GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
								<span class="ajp-input-affix">
									<input type="number" data-role="gst" name="<?php echo esc_attr( $n['gst'] ); ?>" value="<?php echo esc_attr( $gst ); ?>" step="0.01" min="0" max="100" list="ajp-gst-slabs">
									<em>%</em>
								</span>
							</label>
						</div>
					</section>
				</div>

				<aside class="ajp-ed-summary" aria-live="polite">
					<div class="ajp-sum-label"><?php esc_html_e( 'Live price', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></div>
					<div class="ajp-sum-total" data-out="total">—</div>
					<div class="ajp-sum-mode" data-out="mode"></div>
					<dl class="ajp-sum-rows" data-out="rows"></dl>
					<div class="ajp-sum-foot" data-out="foot"></div>
				</aside>
			</div>
		</div>
		<?php
		self::gst_datalist();
	}


	private static function gst_datalist(): void {
		static $done = false;
		if ( $done ) { return; }
		$done = true;
		echo '<datalist id="ajp-gst-slabs">';
		foreach ( (array) get_option( 'wdjp_gst_slabs', [ 3, 5, 12, 18 ] ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '"></option>';
		}
		echo '</datalist>';
	}


	/* ── Save (simple products) ─────────────────────────────────────────── */

	/**
	 * Normalise editor values into a clean, typed array. Every value is sanitized here,
	 * before anything else (including add-ons) sees it.
	 */
	public static function sanitize_input( array $raw ): array {
		$stones = [];
		foreach ( (array) ( $raw['stones'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$sid = sanitize_key( (string) ( $row['stone_id'] ?? '' ) );
			$wt  = (float) ( $row['weight'] ?? 0 );
			if ( $sid !== '' && $wt > 0 ) {
				$stones[] = [ 'stone_id' => $sid, 'weight' => $wt ];
			}
		}
		$type = sanitize_key( (string) ( $raw['making_type'] ?? 'percentage' ) );
		return [
			'metal'        => sanitize_key( (string) ( $raw['metal'] ?? '' ) ),
			'karat'        => sanitize_text_field( (string) ( $raw['karat'] ?? '' ) ),
			'weight'       => max( 0, (float) ( $raw['weight'] ?? 0 ) ),
			'wastage_on'   => ! empty( $raw['wastage_on'] ),
			'wastage_pct'  => min( 100, max( 0, (float) ( $raw['wastage_pct'] ?? 0 ) ) ),
			'stones'       => $stones,
			'making_type'  => in_array( $type, [ 'percentage', 'per_piece' ], true ) ? $type : 'percentage',
			'making_value' => max( 0, (float) ( $raw['making_value'] ?? 0 ) ),
			'gst'          => min( 100, max( 0, (float) ( $raw['gst'] ?? 0 ) ) ),
		];
	}

	/**
	 * Map sanitized editor values to meta updates. Fields that no active add-on handles
	 * (e.g. wastage, stones) are left untouched, so saved data is never wiped.
	 *
	 * @param array $src Output of sanitize_input().
	 */
	public static function collect_meta( array $src ): array {
		$src  = self::sanitize_input( $src );
		$meta = [
			'_wdjp_metal_id'            => $src['metal'],
			'_wdjp_karat'               => $src['karat'],
			'_wdjp_metal_weight'        => $src['weight'],
			'_wdjp_making_charge_type'  => $src['making_type'],
			'_wdjp_making_charge_value' => $src['making_value'],
			'_wdjp_gst_percent'         => $src['gst'],
		];

		/**
		 * Add-ons add their own fields (wastage, stones…) from the already-sanitized values.
		 */
		return (array) apply_filters( 'wdjp_collect_meta', $meta, $src );
	}

	public function save_product_object( $product ): void {
		if ( ! isset( $_POST['wdjp_editor_present'], $_POST['woocommerce_meta_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) { return; }
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) { return; }

		if ( ! $product->is_type( 'simple' ) ) {
			$product->delete_meta_data( '_wdjp_enabled' );
			return;
		}

		$enabled = ! empty( $_POST['_wdjp_enabled'] ) ? '1' : '';
		$product->update_meta_data( '_wdjp_enabled', $enabled );
		if ( ! $enabled ) { return; }

		$meta = self::collect_meta( [
			'metal'        => isset( $_POST['_wdjp_metal_id'] ) ? sanitize_key( wp_unslash( $_POST['_wdjp_metal_id'] ) ) : '',
			'karat'        => isset( $_POST['_wdjp_karat'] ) ? sanitize_text_field( wp_unslash( $_POST['_wdjp_karat'] ) ) : '',
			'weight'       => isset( $_POST['_wdjp_metal_weight'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['_wdjp_metal_weight'] ) ) : 0,
			'wastage_on'   => ! empty( $_POST['_wdjp_wastage_enabled'] ),
			'wastage_pct'  => isset( $_POST['_wdjp_wastage_percent'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['_wdjp_wastage_percent'] ) ) : 0,
			'stones'       => isset( $_POST['_wdjp_stones'] ) && is_array( $_POST['_wdjp_stones'] ) ? map_deep( wp_unslash( $_POST['_wdjp_stones'] ), 'sanitize_text_field' ) : [],
			'making_type'  => isset( $_POST['_wdjp_making_charge_type'] ) ? sanitize_key( wp_unslash( $_POST['_wdjp_making_charge_type'] ) ) : 'percentage',
			'making_value' => isset( $_POST['_wdjp_making_charge_value'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['_wdjp_making_charge_value'] ) ) : 0,
			'gst'          => isset( $_POST['_wdjp_gst_percent'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['_wdjp_gst_percent'] ) ) : 0,
		] );
		foreach ( $meta as $k => $v ) {
			$product->update_meta_data( $k, $v );
		}
	}

	public function after_product_saved( $post_id ): void {
		if ( (string) get_post_meta( $post_id, '_wdjp_enabled', true ) !== '1' ) { return; }
		WDJP_Price_Calculator::flush();
		WDJP_Tools::recalc_product( (int) $post_id );
		do_action( 'wdjp_product_pricing_saved', (int) $post_id );
	}
}
