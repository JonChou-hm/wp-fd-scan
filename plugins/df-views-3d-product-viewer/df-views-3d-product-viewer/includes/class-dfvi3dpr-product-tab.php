<?php
/**
 * Product editor: the "DF Views" tab in Product Data (needs WooCommerce).
 *
 * Saving happens through the regular Update button of the product editor. Opening the editor, validating the
 * field and saving never contact DF Views; only the explicit "Check & preview" button starts the viewer, and
 * that counts as one view in DF Views — the button says so.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Data tab.
 */
final class Dfvi3dpr_Product_Tab {

	const NONCE_ACTION = 'dfvi3dpr_product';
	const NONCE_FIELD  = 'dfvi3dpr_nonce';
	const AJAX_CACHE   = 'dfvi3dpr_options_cache';

	/**
	 * Hook into the product editor.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX_CACHE, array( __CLASS__, 'ajax_options_cache' ) );
	}

	/**
	 * Register the tab.
	 *
	 * @param array<string,array<string,mixed>> $tabs Product data tabs.
	 * @return array<string,array<string,mixed>>
	 */
	public static function add_tab( array $tabs ): array {
		$tabs['dfvi3dpr'] = array(
			'label'    => __( 'DF Views', 'df-views-3d-product-viewer' ),
			'target'   => 'dfvi3dpr_product_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Admin assets on the product editor only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		Dfvi3dpr_Admin::enqueue_admin_assets();
		wp_add_inline_script(
			'dfvi3dpr-admin',
			'window.dfvi3dprAdmin = ' . wp_json_encode(
				array(
					'origin'   => Dfvi3dpr_Viewer::origin(),
					'loader'   => Dfvi3dpr_Viewer::loader_url(),
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'action'   => self::AJAX_CACHE,
					'nonce'    => wp_create_nonce( self::AJAX_CACHE ),
					'postId'   => get_the_ID(),
					'siteHost' => wp_parse_url( home_url(), PHP_URL_HOST ),
					'readyMs'  => 120000,
					// Help next to a failed "Check & preview": the guide and a mail hint with plugin facts only (0.6.1-7).
					'helpUrl'  => Dfvi3dpr_Viewer::HELP_URL,
					'mailto'   => Dfvi3dpr_Viewer::support_mailto(),
					'email'    => Dfvi3dpr_Viewer::SUPPORT_EMAIL,
					'version'  => DFVI3DPR_VERSION,
					'i18n'     => array(
						'idOk'        => __( 'Looks like a DF Views product id.', 'df-views-3d-product-viewer' ),
						'idBad'       => __( 'Paste a DF Views product id (prd_…), the viewer link or the embed code.', 'df-views-3d-product-viewer' ),
						'idEmpty'     => __( 'Enter a DF Views product first.', 'df-views-3d-product-viewer' ),
						'checking'    => __( 'Starting the viewer…', 'df-views-3d-product-viewer' ),
						'ready'       => __( 'Connected. The viewer started on this site.', 'df-views-3d-product-viewer' ),
						'groups'      => __( 'Option groups found in the viewer:', 'df-views-3d-product-viewer' ),
						'noGroups'    => __( 'This product has no option groups (no variants) in DF Views.', 'df-views-3d-product-viewer' ),
						'timeout'     => __( 'The viewer did not report readiness within two minutes. Large products may still be loading; check the preview.', 'df-views-3d-product-viewer' ),
						'failed'      => __( 'The viewer could not start:', 'df-views-3d-product-viewer' ),
						/* translators: %s: host name of this website. */
						'notLicensed' => __( 'This website (%s) is not allowed yet. In DF Views open Settings → Embed domains and add it.', 'df-views-3d-product-viewer' ),
						'notFound'    => __( 'DF Views did not find this product id.', 'df-views-3d-product-viewer' ),
						'removed'     => __( 'This product is unpublished in DF Views.', 'df-views-3d-product-viewer' ),
						'session'     => __( 'DF Views did not start a viewer session: check the product id and that the product is published, or try again later.', 'df-views-3d-product-viewer' ),
						'manifest'    => __( 'The viewer could not read the published product: DF Views did not answer, or a network filter, proxy or VPN in this browser blocked it.', 'df-views-3d-product-viewer' ),
						'loaderFail'  => __( 'Could not reach the DF Views viewer from this browser.', 'df-views-3d-product-viewer' ),
						'untrusted'   => __( 'The viewer address configured for this site is not a trusted DF Views address.', 'df-views-3d-product-viewer' ),
						'helpLink'    => __( 'DF Views Help', 'df-views-3d-product-viewer' ),
						'newTab'      => __( '(opens in a new tab)', 'df-views-3d-product-viewer' ),
						/* translators: %s: support e-mail address. */
						'supportLine' => __( 'Need help? Write to %s and mention:', 'df-views-3d-product-viewer' ),
						/* translators: %s: plugin version. */
						'mailVersion' => __( 'Plugin version: %s', 'df-views-3d-product-viewer' ),
						/* translators: %s: error code. */
						'mailCode'    => __( 'Error code: %s', 'df-views-3d-product-viewer' ),
						'mailStep'    => __( 'Step: Check & preview in the product editor', 'df-views-3d-product-viewer' ),
						'mapNoAttributes'    => __( 'This product has no attributes used for variations yet. Add them in Attributes and save the product.', 'df-views-3d-product-viewer' ),
						'mapNoGroups'        => __( 'Press “Check & preview” above: it loads the option groups of the 3D view, then the mapping appears here.', 'df-views-3d-product-viewer' ),
						'mapAttribute'       => __( 'WooCommerce attribute / value', 'df-views-3d-product-viewer' ),
						'mapViewer'          => __( '3D view', 'df-views-3d-product-viewer' ),
						'mapStatus'          => __( 'Status', 'df-views-3d-product-viewer' ),
						/* translators: %s: attribute name. */
						'mapGroupFor'        => __( 'Option group for %s', 'df-views-3d-product-viewer' ),
						/* translators: %s: attribute and value. */
						'mapVariantFor'      => __( 'Variant for %s', 'df-views-3d-product-viewer' ),
						'mapNotVisual'       => __( 'Not shown in 3D', 'df-views-3d-product-viewer' ),
						'mapNone'            => __( '— not mapped —', 'df-views-3d-product-viewer' ),
						/* translators: %s: id of a group or variant that is no longer published. */
						'mapOutdated'        => __( '%s — no longer in the viewer', 'df-views-3d-product-viewer' ),
						'mapStNotVisual'     => __( 'not in 3D', 'df-views-3d-product-viewer' ),
						'mapStOutdatedGroup' => __( 'group no longer in the viewer — choose again', 'df-views-3d-product-viewer' ),
						'mapStUnmapped'      => __( 'not mapped — the 3D view keeps its current look', 'df-views-3d-product-viewer' ),
						'mapStOutdated'      => __( 'outdated — choose again', 'df-views-3d-product-viewer' ),
						'mapSuggest'         => __( 'Suggest matches for empty fields', 'df-views-3d-product-viewer' ),
						/* translators: %s: list of option group names. */
						'mapFree'            => __( 'Not driven by the product form (the shopper sees the published look): %s', 'df-views-3d-product-viewer' ),
					),
				)
			),
			'before'
		);
	}

	/**
	 * Panel markup.
	 */
	public static function render_panel(): void {
		global $post;
		$post_id   = $post instanceof WP_Post ? (int) $post->ID : 0;
		$site      = Dfvi3dpr_Settings::get();
		$enabled   = '1' === (string) get_post_meta( $post_id, Dfvi3dpr_Settings::META_ENABLED, true );
		$df_id     = (string) get_post_meta( $post_id, Dfvi3dpr_Settings::META_PRODUCT, true );
		$placement = (string) get_post_meta( $post_id, Dfvi3dpr_Settings::META_PLACEMENT, true );
		$ratio     = (string) get_post_meta( $post_id, Dfvi3dpr_Settings::META_RATIO, true );
		$loading   = (string) get_post_meta( $post_id, Dfvi3dpr_Settings::META_LOADING, true );
		$cache     = get_post_meta( $post_id, Dfvi3dpr_Settings::META_OPTIONS, true );
		$trusted   = Dfvi3dpr_Viewer::origin_is_trusted();

		$inherit = static function ( string $label ): string {
			/* translators: %s: the site-wide default, e.g. "Below the product gallery". */
			return sprintf( __( 'Site default (%s)', 'df-views-3d-product-viewer' ), $label );
		};
		// The same "Site default" means something else for a product with Variant mapping (§2.3а): the admin script swaps the label
		// while the merchant edits the mapping, so the select always says what the shopper will get.
		$live    = Dfvi3dpr_Settings::for_configurable(
			array(
				'placement'        => $site['placement'],
				'loading'          => $site['loading'],
				'placement_source' => 'site',
				'loading_source'   => 'site',
			)
		);
		$inherit_live = static function ( string $label ): string {
			/* translators: %s: the default for products whose options drive the 3D view, e.g. "Instead of the product gallery". */
			return sprintf( __( 'Default with Variant mapping (%s)', 'df-views-3d-product-viewer' ), $label );
		};
		// Where "instead of the gallery" really lands with the active theme (0.6.0, W4: the editor promised the gallery's place
		// while the page showed the 3D below the photos). Known from the Single Product template; the page decides the same way.
		$support   = Dfvi3dpr_Frontend::gallery_support( $post_id );
		$placement_label = static function ( string $key ) use ( $support ): string {
			$label = Dfvi3dpr_Settings::placements()[ $key ] ?? $key;
			if ( 'gallery' === $key && 'below' === $support ) {
				/* translators: %s: "Instead of the product gallery (…)". */
				$label = sprintf( __( '%s — with your theme: below the gallery', 'df-views-3d-product-viewer' ), $label );
			}
			return $label;
		};
		$product_obj = $post_id ? wc_get_product( $post_id ) : null;
		$has_overrides = false;
		if ( $product_obj instanceof WC_Product && $product_obj->is_type( 'variable' ) ) {
			foreach ( $product_obj->get_children() as $child_id ) {
				if ( ! empty( Dfvi3dpr_Variants::get_override( (int) $child_id ) ) ) {
					$has_overrides = true;
					break;
				}
			}
		}
		?>
		<div id="dfvi3dpr_product_data" class="panel woocommerce_options_panel df-views-panel">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
			<div class="options_group">
				<p class="form-field">
					<label for="dfvi3dpr_enabled"><?php esc_html_e( 'Enable 3D Viewer', 'df-views-3d-product-viewer' ); ?></label>
					<input type="checkbox" class="checkbox" name="dfvi3dpr_enabled" id="dfvi3dpr_enabled" value="1" <?php checked( $enabled ); ?> />
					<span class="description"><?php esc_html_e( 'Show the DF Views 3D view on this product page.', 'df-views-3d-product-viewer' ); ?></span>
				</p>
				<p class="form-field">
					<label for="dfvi3dpr_product"><?php esc_html_e( 'DF Views Product', 'df-views-3d-product-viewer' ); ?></label>
					<input type="text" class="short df-views-product-input" name="dfvi3dpr_product" id="dfvi3dpr_product" value="<?php echo esc_attr( $df_id ); ?>" placeholder="prd_…" autocomplete="off" spellcheck="false" />
					<span class="df-views-field-state" data-df-views-id-state aria-live="polite"></span>
					<span class="description df-views-product-hint" data-df-views-product-hint><?php esc_html_e( 'Paste the product ID (prd_…), the viewer link or the embed code from Products in DF Views Studio. Only the ID is stored.', 'df-views-3d-product-viewer' ); ?>
						<?php echo wp_kses( Dfvi3dpr_Admin::external_link( Dfvi3dpr_Viewer::STUDIO_URL, __( 'Open DF Views Studio', 'df-views-3d-product-viewer' ), 'df-views-studio-link' ), Dfvi3dpr_Admin::LINK_HTML ); ?></span>
				</p>
				<p class="form-field df-views-check-row">
					<label><?php esc_html_e( 'Connection', 'df-views-3d-product-viewer' ); ?></label>
					<button type="button" class="button df-views-button-primary" data-df-views-check <?php disabled( ! $trusted ); ?>>
						<?php esc_html_e( 'Check & preview (loads the viewer, counts as 1 view)', 'df-views-3d-product-viewer' ); ?>
					</button>
					<?php if ( '' !== $df_id && $trusted ) : ?>
						<?php echo wp_kses( Dfvi3dpr_Admin::external_link( Dfvi3dpr_Viewer::product_url( $df_id ), __( 'Open published 3D view', 'df-views-3d-product-viewer' ), 'button df-views-open-published' ), Dfvi3dpr_Admin::LINK_HTML ); ?>
					<?php endif; ?>
					<span class="description"><?php esc_html_e( 'Saving the product does not contact DF Views. Only this button starts the viewer, from this site, exactly like a visitor would.', 'df-views-3d-product-viewer' ); ?></span>
				</p>
				<div class="df-views-check-result" data-df-views-result hidden></div>
				<div class="df-views-preview" data-df-views-preview hidden></div>
				<?php if ( is_array( $cache ) && ! empty( $cache['groups'] ) && is_array( $cache['groups'] ) ) : ?>
					<p class="form-field df-views-cache-note">
						<label><?php esc_html_e( 'Last check', 'df-views-3d-product-viewer' ); ?></label>
						<span class="description">
							<?php
							$names = array();
							foreach ( $cache['groups'] as $g ) {
								if ( is_array( $g ) && isset( $g['slug'] ) ) {
									$n       = isset( $g['label'] ) && '' !== $g['label'] ? $g['label'] : $g['slug'];
									$count   = isset( $g['variants'] ) && is_array( $g['variants'] ) ? count( $g['variants'] ) : 0;
									$names[] = sprintf( '%s (%d)', $n, $count );
								}
							}
							echo esc_html(
								sprintf(
									/* translators: 1: date, 2: option groups list. */
									__( '%1$s — option groups: %2$s', 'df-views-3d-product-viewer' ),
									isset( $cache['checked_at'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $cache['checked_at'] ) : '',
									$names ? implode( ', ', $names ) : __( 'none', 'df-views-3d-product-viewer' )
								)
							);
							?>
						</span>
					</p>
				<?php endif; ?>
			</div>
			<?php self::render_mapping( $post_id ); ?>
			<div class="options_group">
				<div class="df-views-live-note" data-df-views-live-note
					data-site-placement="<?php echo esc_attr( (string) $site['placement'] ); ?>"
					data-site-loading="<?php echo esc_attr( (string) $site['loading'] ); ?>"
					data-overrides="<?php echo $has_overrides ? '1' : '0'; ?>" hidden>
					<p><strong><?php esc_html_e( 'The shopper will not see the options change in 3D on the page.', 'df-views-3d-product-viewer' ); ?></strong>
					<?php esc_html_e( 'With the settings below the 3D view opens in a window, which covers the product options it follows. Show it live in the page instead: next to the options, rotating, with Enlarge for the large window.', 'df-views-3d-product-viewer' ); ?></p>
					<p><button type="button" class="button button-primary" data-df-views-go-live><?php esc_html_e( 'Show the live 3D view on the page', 'df-views-3d-product-viewer' ); ?></button></p>
				</div>
				<p class="form-field">
					<label for="dfvi3dpr_placement"><?php esc_html_e( 'Display mode', 'df-views-3d-product-viewer' ); ?></label>
					<select name="dfvi3dpr_placement" id="dfvi3dpr_placement" class="select short">
						<option value="inherit" <?php selected( '' === $placement || 'inherit' === $placement ); ?>
							data-site-label="<?php echo esc_attr( $inherit( $placement_label( (string) $site['placement'] ) ) ); ?>"
							data-live-label="<?php echo esc_attr( $inherit_live( $placement_label( (string) $live['placement'] ) ) ); ?>"><?php echo esc_html( $inherit( $placement_label( (string) $site['placement'] ) ) ); ?></option>
						<?php foreach ( array_keys( Dfvi3dpr_Settings::placements() ) as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $placement, $key ); ?>><?php echo esc_html( $placement_label( $key ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description df-views-placement-hint" data-df-views-placement-hint="<?php echo esc_attr( $support ); ?>" hidden><?php echo esc_html( Dfvi3dpr_Frontend::placement_hint( $support ) ); ?></span>
				</p>
				<p class="form-field">
					<label for="dfvi3dpr_ratio"><?php esc_html_e( 'Aspect ratio', 'df-views-3d-product-viewer' ); ?></label>
					<select name="dfvi3dpr_ratio" id="dfvi3dpr_ratio" class="select short">
						<option value="inherit" <?php selected( '' === $ratio || 'inherit' === $ratio ); ?>><?php echo esc_html( $inherit( Dfvi3dpr_Settings::ratios()[ $site['ratio'] ] ?? $site['ratio'] ) ); ?></option>
						<?php foreach ( Dfvi3dpr_Settings::ratios() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $ratio, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="form-field">
					<label for="dfvi3dpr_loading"><?php esc_html_e( 'How it opens', 'df-views-3d-product-viewer' ); ?></label>
					<select name="dfvi3dpr_loading" id="dfvi3dpr_loading" class="select short">
						<option value="inherit" <?php selected( '' === $loading || 'inherit' === $loading ); ?>
							data-site-label="<?php echo esc_attr( $inherit( Dfvi3dpr_Settings::loadings()[ $site['loading'] ] ?? $site['loading'] ) ); ?>"
							data-live-label="<?php echo esc_attr( $inherit_live( Dfvi3dpr_Settings::loadings()[ $live['loading'] ] ?? $live['loading'] ) ); ?>"><?php echo esc_html( $inherit( Dfvi3dpr_Settings::loadings()[ $site['loading'] ] ?? $site['loading'] ) ); ?></option>
						<?php foreach ( Dfvi3dpr_Settings::loadings() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $loading, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="form-field">
					<label><?php esc_html_e( 'Site defaults', 'df-views-3d-product-viewer' ); ?></label>
					<span class="description">
						<a href="<?php echo esc_url( Dfvi3dpr_Admin::settings_url() ); ?>"><?php esc_html_e( 'Change the site-wide defaults', 'df-views-3d-product-viewer' ); ?></a>
						· <?php echo wp_kses( Dfvi3dpr_Admin::external_link( Dfvi3dpr_Viewer::HELP_URL, __( 'DF Views Help', 'df-views-3d-product-viewer' ) ), Dfvi3dpr_Admin::LINK_HTML ); ?>
						· <a href="<?php echo esc_url( Dfvi3dpr_Admin::support_url() ); ?>"><?php esc_html_e( 'Help & support', 'df-views-3d-product-viewer' ); ?></a>
					</span>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the tab on product update (runs inside WooCommerce's own nonce-checked save).
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( WC_Product $product ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		$enabled = isset( $_POST['dfvi3dpr_enabled'] ) ? '1' : '';
		$df_id   = isset( $_POST['dfvi3dpr_product'] ) ? Dfvi3dpr_Viewer::extract_product_id( sanitize_text_field( wp_unslash( $_POST['dfvi3dpr_product'] ) ) ) : '';

		$placement = isset( $_POST['dfvi3dpr_placement'] ) ? sanitize_key( wp_unslash( $_POST['dfvi3dpr_placement'] ) ) : 'inherit';
		if ( ! array_key_exists( $placement, Dfvi3dpr_Settings::placements() ) ) {
			$placement = 'inherit';
		}
		$ratio = isset( $_POST['dfvi3dpr_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['dfvi3dpr_ratio'] ) ) : 'inherit';
		$ratio = 'inherit' === $ratio ? 'inherit' : Dfvi3dpr_Viewer::sanitize_ratio( $ratio );
		if ( '' === $ratio ) {
			$ratio = 'inherit';
		}
		$loading = isset( $_POST['dfvi3dpr_loading'] ) ? sanitize_key( wp_unslash( $_POST['dfvi3dpr_loading'] ) ) : 'inherit';
		if ( ! array_key_exists( $loading, Dfvi3dpr_Settings::loadings() ) ) {
			$loading = 'inherit';
		}

		$previous = (string) $product->get_meta( Dfvi3dpr_Settings::META_PRODUCT, true );
		if ( isset( $_POST['dfvi3dpr_map'] ) && $product->is_type( 'variable' ) ) {
			Dfvi3dpr_Variants::save_map( $product, (string) wp_unslash( $_POST['dfvi3dpr_map'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, sanitised key by key in sanitize_map().
		}

		$product->update_meta_data( Dfvi3dpr_Settings::META_ENABLED, $enabled );
		$product->update_meta_data( Dfvi3dpr_Settings::META_PRODUCT, $df_id );
		self::set_or_delete( $product, Dfvi3dpr_Settings::META_PLACEMENT, $placement );
		self::set_or_delete( $product, Dfvi3dpr_Settings::META_RATIO, $ratio );
		self::set_or_delete( $product, Dfvi3dpr_Settings::META_LOADING, $loading );
		if ( $previous !== $df_id ) {
			// The cached option snapshot belongs to the previous product id.
			$product->delete_meta_data( Dfvi3dpr_Settings::META_OPTIONS );
		}
	}

	/**
	 * "Variant mapping" (variable products only): a table rendered by the admin script from the data below — attributes of the
	 * product, option groups of the last "Check & preview", the saved mapping. The table keeps the hidden `dfvi3dpr_map` field
	 * in step; the regular Update button saves it.
	 *
	 * @param int $post_id Product id.
	 */
	private static function render_mapping( int $post_id ): void {
		$product = $post_id ? wc_get_product( $post_id ) : null;
		$data    = $product instanceof WC_Product ? Dfvi3dpr_Variants::editor_data( $product ) : array( 'attributes' => array(), 'groups' => array(), 'map' => array( 'version' => 1, 'axes' => array() ) );
		?>
		<div class="options_group show_if_variable df-views-mapping-group">
			<h4 class="df-views-mapping__title"><?php esc_html_e( 'Variant mapping', 'df-views-3d-product-viewer' ); ?></h4>
			<p class="df-views-mapping__intro description"><?php esc_html_e( 'Link each product attribute to an option group of the 3D view, and each value to a variant. When the shopper picks options on the product page, the 3D view shows the same. Attributes that do not change the look (for example ring size) stay “Not shown in 3D”.', 'df-views-3d-product-viewer' ); ?></p>
			<div class="df-views-mapping" data-df-views-mapping="<?php echo esc_attr( (string) wp_json_encode( $data ) ); ?>"></div>
			<input type="hidden" name="dfvi3dpr_map" id="dfvi3dpr_map" value="<?php echo esc_attr( (string) wp_json_encode( $data['map'] ) ); ?>" />
			<p class="df-views-mapping__save-hint description"><?php esc_html_e( 'New attributes or variations appear here after the product is saved.', 'df-views-3d-product-viewer' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Store `inherit` as absence of the meta.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 * @param string     $value   Value.
	 */
	private static function set_or_delete( WC_Product $product, string $key, string $value ): void {
		if ( 'inherit' === $value || '' === $value ) {
			$product->delete_meta_data( $key );
		} else {
			$product->update_meta_data( $key, $value );
		}
	}

	/**
	 * AJAX: the editor stores the option-group snapshot it received from the viewer on "Check & preview".
	 * Only slugs and labels are kept, bounded in size; nothing else from the viewer is written.
	 */
	public static function ajax_options_cache(): void {
		check_ajax_referer( self::AJAX_CACHE, 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_product', $post_id ) || 'product' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$df_id = isset( $_POST['product'] ) ? Dfvi3dpr_Viewer::extract_product_id( sanitize_text_field( wp_unslash( $_POST['product'] ) ) ) : '';
		$raw   = isset( $_POST['groups'] ) ? json_decode( sanitize_textarea_field( wp_unslash( $_POST['groups'] ) ), true ) : null;
		$groups = array();
		if ( is_array( $raw ) ) {
			foreach ( array_slice( $raw, 0, 32 ) as $g ) {
				if ( ! is_array( $g ) || empty( $g['slug'] ) || ! is_string( $g['slug'] ) ) {
					continue;
				}
				$variants = array();
				if ( isset( $g['variants'] ) && is_array( $g['variants'] ) ) {
					foreach ( array_slice( $g['variants'], 0, 256 ) as $v ) {
						if ( is_array( $v ) && ! empty( $v['slug'] ) && is_string( $v['slug'] ) ) {
							$variants[] = array(
								'slug'  => sanitize_text_field( substr( $v['slug'], 0, 64 ) ),
								'label' => isset( $v['label'] ) && is_string( $v['label'] ) ? sanitize_text_field( substr( $v['label'], 0, 120 ) ) : '',
							);
						}
					}
				}
				$groups[] = array(
					'slug'           => sanitize_text_field( substr( $g['slug'], 0, 64 ) ),
					'label'          => isset( $g['label'] ) && is_string( $g['label'] ) ? sanitize_text_field( substr( $g['label'], 0, 120 ) ) : '',
					'defaultVariant' => isset( $g['defaultVariant'] ) && is_string( $g['defaultVariant'] ) ? sanitize_text_field( substr( $g['defaultVariant'], 0, 64 ) ) : '',
					'variants'       => $variants,
				);
			}
		}
		update_post_meta(
			$post_id,
			Dfvi3dpr_Settings::META_OPTIONS,
			array(
				'version'    => 1,
				'product'    => $df_id,
				'checked_at' => time(),
				'groups'     => $groups,
			)
		);
		wp_send_json_success( array( 'groups' => count( $groups ) ) );
	}
}
