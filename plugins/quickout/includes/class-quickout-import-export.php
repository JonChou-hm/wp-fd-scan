<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports a Funnel (its own meta + every step's content and meta, including
 * `_elementor_*` keys so a step actually built with Elementor round-trips
 * faithfully, not just its plain post_content fallback) to a downloadable
 * JSON file, and imports that file back into a brand-new Funnel + steps.
 * This is what makes a funnel portable between sites (e.g. building it once
 * on wptest, then shipping the finished result to a real store).
 */
class Quickout_Import_Export {

	const EXPORT_VERSION = 1;

	/**
	 * Site-wide (not per-funnel) option keys — Checkout Fields, Tracking,
	 * and the Pro add-ons all apply to every funnel on the site rather than
	 * living on any one Funnel post, so they're bundled into their own
	 * "Export/Import All Settings" download instead of the per-funnel one.
	 */
	const SETTINGS_OPTION_KEYS = array(
		'quickout_checkout_fields',
		'quickout_tracking',
		'quickout_order_bump',
		'quickout_multistep_enabled',
		'quickout_upsell',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_quickout_export_funnel', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_quickout_import_funnel', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_quickout_export_settings', array( __CLASS__, 'handle_export_settings' ) );
		add_action( 'admin_post_quickout_import_settings', array( __CLASS__, 'handle_import_settings' ) );
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Export / Import', 'quickout' ),
			__( 'Export / Import', 'quickout' ),
			'manage_woocommerce',
			'quickout-import-export',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function render_page() {
		settings_errors( 'quickout' );
		$funnels = get_posts(
			array(
				'post_type'      => Quickout_Funnel_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-migrate',
				__( 'Export / Import', 'quickout' ),
				__( 'Move a finished funnel — steps, content, and Elementor designs — to another site.', 'quickout' )
			);
			?>

			<div class="quickout-layout">
				<div>
					<div class="quickout-card">
						<h2>⬇️ <?php esc_html_e( 'Export a funnel', 'quickout' ); ?></h2>
						<p><?php esc_html_e( 'Downloads a .json file containing the funnel, its steps, and their full content (including Elementor designs) — upload it on another site to recreate the funnel there.', 'quickout' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'quickout_export_funnel', 'quickout_export_nonce' ); ?>
							<input type="hidden" name="action" value="quickout_export_funnel" />
							<select name="funnel_id" required style="margin-right:8px;">
								<option value=""><?php esc_html_e( '— Choose a funnel —', 'quickout' ); ?></option>
								<?php foreach ( $funnels as $funnel ) : ?>
									<option value="<?php echo esc_attr( $funnel->ID ); ?>"><?php echo esc_html( $funnel->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="quickout-btn quickout-btn-outline"><?php esc_html_e( 'Download JSON', 'quickout' ); ?></button>
						</form>
					</div>

					<div class="quickout-card">
						<h2>⬆️ <?php esc_html_e( 'Import a funnel', 'quickout' ); ?></h2>
						<p><?php esc_html_e( 'Creates a brand-new funnel from a previously exported .json file. Products are re-attached by ID, so the same products must exist on this store first.', 'quickout' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
							<?php wp_nonce_field( 'quickout_import_funnel', 'quickout_import_nonce' ); ?>
							<input type="hidden" name="action" value="quickout_import_funnel" />
							<input type="file" name="funnel_file" accept="application/json" required style="margin-right:8px;" />
							<button type="submit" class="quickout-btn"><?php esc_html_e( 'Import Funnel', 'quickout' ); ?></button>
						</form>
					</div>

					<div class="quickout-card">
						<h2>⚙️ <?php esc_html_e( 'Export / Import All Settings', 'quickout' ); ?></h2>
						<p><?php esc_html_e( 'Site-wide settings that apply to every funnel — Checkout Fields, Tracking (Pixel IDs), and Pro add-ons (Order Bump, Multistep, Upsell). Separate from the per-funnel export above, since these aren\'t tied to any one funnel.', 'quickout' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:16px;">
							<?php wp_nonce_field( 'quickout_export_settings', 'quickout_export_settings_nonce' ); ?>
							<input type="hidden" name="action" value="quickout_export_settings" />
							<button type="submit" class="quickout-btn quickout-btn-outline"><?php esc_html_e( 'Download Settings JSON', 'quickout' ); ?></button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:inline-block;">
							<?php wp_nonce_field( 'quickout_import_settings', 'quickout_import_settings_nonce' ); ?>
							<input type="hidden" name="action" value="quickout_import_settings" />
							<input type="file" name="settings_file" accept="application/json" required style="margin-right:8px;" />
							<button type="submit" class="quickout-btn"><?php esc_html_e( 'Import Settings', 'quickout' ); ?></button>
						</form>
					</div>
				</div>

				<div>
					<?php Quickout_Admin::render_sidebar(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	public static function handle_export() {
		if ( empty( $_POST['quickout_export_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_export_nonce'] ) ), 'quickout_export_funnel' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'quickout' ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quickout' ) );
		}

		$funnel_id = isset( $_POST['funnel_id'] ) ? absint( $_POST['funnel_id'] ) : 0;
		$funnel    = get_post( $funnel_id );

		if ( ! $funnel || Quickout_Funnel_CPT::POST_TYPE !== $funnel->post_type ) {
			wp_die( esc_html__( 'Funnel not found.', 'quickout' ) );
		}

		$export = array(
			'quickout_export_version' => self::EXPORT_VERSION,
			'funnel'                     => array(
				'title' => $funnel->post_title,
				'meta'  => self::export_meta( $funnel_id ),
			),
			'steps'                      => array(),
		);

		foreach ( Quickout_Funnel_CPT::get_steps( $funnel_id ) as $step ) {
			$step_post = get_post( $step->ID );
			if ( ! $step_post ) {
				continue;
			}
			$export['steps'][] = array(
				'type'    => $step->step_type,
				'order'   => (int) $step->step_order,
				'title'   => $step_post->post_title,
				'content' => $step_post->post_content,
				'meta'    => self::export_meta( $step->ID ),
			);
		}

		$filename = sanitize_title( $funnel->post_title ) . '-quickout-export.json';

		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo wp_json_encode( $export, JSON_PRETTY_PRINT );
		exit;
	}

	/**
	 * Every `_quickout_*` and `_elementor_*` meta key on the post — the
	 * two prefixes that actually matter for a step (or funnel) to round-trip
	 * faithfully. Internal WordPress bookkeeping meta (revisions, etc.) is
	 * deliberately left out.
	 */
	private static function export_meta( $post_id ) {
		$all  = get_post_meta( $post_id );
		$keep = array();
		foreach ( $all as $key => $values ) {
			if ( 0 === strpos( $key, '_quickout_' ) || 0 === strpos( $key, '_elementor_' ) ) {
				$keep[ $key ] = maybe_unserialize( $values[0] );
			}
		}
		return $keep;
	}

	public static function handle_import() {
		if ( empty( $_POST['quickout_import_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_import_nonce'] ) ), 'quickout_import_funnel' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'quickout' ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quickout' ) );
		}

		if ( empty( $_FILES['funnel_file']['tmp_name'] ) || UPLOAD_ERR_OK !== $_FILES['funnel_file']['error'] ) {
			self::redirect_with_error( __( 'No file uploaded, or the upload failed.', 'quickout' ) );
		}

		$raw  = file_get_contents( $_FILES['funnel_file']['tmp_name'] );
		$data = json_decode( $raw, true );

		// CartFlows' own export wraps its whole payload in a JSON string
		// (double-encoded) rather than a plain object/array.
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}

		if ( self::looks_like_cartflows_export( $data ) ) {
			self::import_cartflows( $data );
			return;
		}

		if ( ! is_array( $data ) || empty( $data['funnel'] ) || empty( $data['steps'] ) ) {
			self::redirect_with_error( __( 'That file doesn\'t look like a valid Quickout or CartFlows export.', 'quickout' ) );
		}

		// The auto-step-creation hook must not also fire here — it would
		// create its own default Landing/Thank You steps in addition to the
		// ones we're about to build from the import file.
		remove_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( 'Quickout_Step_CPT', 'maybe_create_default_steps' ) );

		$funnel_id = wp_insert_post(
			array(
				'post_type'   => Quickout_Funnel_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $data['funnel']['title'] ) . ' (Imported)',
			)
		);

		add_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( 'Quickout_Step_CPT', 'maybe_create_default_steps' ) );

		if ( is_wp_error( $funnel_id ) || ! $funnel_id ) {
			self::redirect_with_error( __( 'Could not create the funnel.', 'quickout' ) );
		}

		foreach ( (array) $data['funnel']['meta'] as $key => $value ) {
			update_post_meta( $funnel_id, sanitize_key( $key ), $value );
		}

		foreach ( $data['steps'] as $step ) {
			$step_id = wp_insert_post(
				array(
					'post_type'    => Quickout_Step_CPT::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => sanitize_text_field( $step['title'] ?? '' ),
					'post_content' => wp_kses_post( $step['content'] ?? '' ),
				)
			);

			if ( is_wp_error( $step_id ) || ! $step_id ) {
				continue;
			}

			update_post_meta( $step_id, '_quickout_funnel_id', $funnel_id );
			update_post_meta( $step_id, '_quickout_step_type', sanitize_key( $step['type'] ?? 'landing' ) );
			update_post_meta( $step_id, '_quickout_step_order', absint( $step['order'] ?? 1 ) );

			foreach ( (array) ( $step['meta'] ?? array() ) as $key => $value ) {
				update_post_meta( $step_id, sanitize_key( $key ), $value );
			}
		}

		wp_safe_redirect( add_query_arg(
			array(
				'post_type' => Quickout_Funnel_CPT::POST_TYPE,
				'page'      => 'quickout-import-export',
				'imported'  => $funnel_id,
			),
			admin_url( 'edit.php' )
		) );
		exit;
	}

	public static function handle_export_settings() {
		if ( empty( $_POST['quickout_export_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_export_settings_nonce'] ) ), 'quickout_export_settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'quickout' ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quickout' ) );
		}

		$export = array( 'quickout_settings_export_version' => self::EXPORT_VERSION );
		foreach ( self::SETTINGS_OPTION_KEYS as $key ) {
			$export[ $key ] = get_option( $key, null );
		}

		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="quickout-settings-export.json"' );
		echo wp_json_encode( $export, JSON_PRETTY_PRINT );
		exit;
	}

	public static function handle_import_settings() {
		if ( empty( $_POST['quickout_import_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_import_settings_nonce'] ) ), 'quickout_import_settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'quickout' ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quickout' ) );
		}

		if ( empty( $_FILES['settings_file']['tmp_name'] ) || UPLOAD_ERR_OK !== $_FILES['settings_file']['error'] ) {
			self::redirect_with_error( __( 'No file uploaded, or the upload failed.', 'quickout' ) );
		}

		$data = json_decode( file_get_contents( $_FILES['settings_file']['tmp_name'] ), true );

		if ( ! is_array( $data ) || ! isset( $data['quickout_settings_export_version'] ) ) {
			self::redirect_with_error( __( 'That file doesn\'t look like a valid Quickout settings export.', 'quickout' ) );
		}

		foreach ( self::SETTINGS_OPTION_KEYS as $key ) {
			if ( array_key_exists( $key, $data ) && null !== $data[ $key ] ) {
				update_option( $key, $data[ $key ] );
			}
		}

		add_settings_error( 'quickout', 'quickout_settings_imported', __( 'Settings imported — Checkout Fields, Tracking, and Pro add-on settings have been applied.', 'quickout' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=quickout_funnel&page=quickout-import-export&settings-updated=1' ) );
		exit;
	}

	private static function redirect_with_error( $message ) {
		add_settings_error( 'quickout', 'quickout_import_error', $message );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=quickout_funnel&page=quickout-import-export&settings-updated=1' ) );
		exit;
	}

	private static function looks_like_cartflows_export( $data ) {
		return is_array( $data ) && isset( $data[0]['flow_type'], $data[0]['steps'] );
	}

	/**
	 * CartFlows' own export format is a list of "flows", each with its own
	 * `steps` (checkout/landing/thankyou/etc., each carrying raw post_content
	 * + meta — including `_elementor_data` when the step was built with
	 * Elementor). This is a *content* migration, not a functional one: the
	 * design, copy, and images carry over as-is, but CartFlows' own
	 * checkout/product widgets inside that Elementor data won't be
	 * interactive here (they're a different plugin's widget classes) — the
	 * merchant still needs to drop in Quickout's own Buy Box / Checkout
	 * Form widget wherever they want live pricing and a working checkout.
	 */
	private static function import_cartflows( $flows ) {
		remove_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( 'Quickout_Step_CPT', 'maybe_create_default_steps' ) );

		$imported_funnel_id = 0;

		foreach ( $flows as $flow ) {
			$funnel_id = wp_insert_post(
				array(
					'post_type'   => Quickout_Funnel_CPT::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => sanitize_text_field( $flow['title'] ?? __( 'Imported Funnel', 'quickout' ) ) . ' (from CartFlows)',
				)
			);

			if ( is_wp_error( $funnel_id ) || ! $funnel_id ) {
				continue;
			}
			$imported_funnel_id = $funnel_id;

			$order          = 1;
			$coupon_enabled = false;

			foreach ( (array) ( $flow['steps'] ?? array() ) as $cf_step ) {
				$cf_type = sanitize_key( $cf_step['type'] ?? 'landing' );
				$type    = in_array( $cf_type, array( 'thankyou', 'thank-you', 'thank_you' ), true )
					? 'thankyou'
					: ( 'checkout' === $cf_type ? 'checkout' : 'landing' );

				// CartFlows exports meta the way raw get_post_meta($id) returns
				// it — every value wrapped in an array of all values for that
				// key, even single-value fields (e.g. `["builder"]` instead of
				// `"builder"`). Unwrap those before using anything below, or
				// `_elementor_data` ends up double-wrapped and Elementor can't
				// parse it.
				$meta = array_map(
					function ( $value ) {
						return ( is_array( $value ) && 1 === count( $value ) ) ? reset( $value ) : $value;
					},
					(array) ( $cf_step['meta'] ?? array() )
				);

				if ( ! empty( $meta['wcf-show-coupon-field'] ) && 'yes' === $meta['wcf-show-coupon-field'] ) {
					$coupon_enabled = true;
				}

				$step_id = wp_insert_post(
					array(
						'post_type'    => Quickout_Step_CPT::POST_TYPE,
						'post_status'  => 'publish',
						'post_title'   => sanitize_text_field( $cf_step['title'] ?? '' ),
						'post_content' => wp_kses_post( $cf_step['post_content'] ?? '' ),
					)
				);

				if ( is_wp_error( $step_id ) || ! $step_id ) {
					continue;
				}

				update_post_meta( $step_id, '_quickout_funnel_id', $funnel_id );
				update_post_meta( $step_id, '_quickout_step_type', $type );
				update_post_meta( $step_id, '_quickout_step_order', $order++ );

				// Carry over the original Elementor design (if any) so the
				// imported page keeps its look instead of falling back to
				// plain text. Deliberately NOT copying
				// `_elementor_page_settings` — it's page-level extras (TOC
				// titles, custom CSS, etc.), not the actual design, and
				// source sites sometimes carry a corrupted/double-serialized
				// value there that fatals Elementor's settings manager on
				// render; skipping it costs nothing but keeps imports safe.
				if ( isset( $meta['_elementor_data'] ) ) {
					$value = $meta['_elementor_data'];
					update_post_meta( $step_id, '_elementor_data', wp_slash( is_array( $value ) ? wp_json_encode( $value ) : $value ) );
				}
				foreach ( array( '_elementor_edit_mode', '_elementor_template_type', '_elementor_version' ) as $key ) {
					if ( isset( $meta[ $key ] ) ) {
						update_post_meta( $step_id, $key, $meta[ $key ] );
					}
				}
				if ( in_array( $type, array( 'landing', 'checkout' ), true ) ) {
					update_post_meta( $step_id, '_wp_page_template', 'elementor_canvas' );
				}
			}

			update_post_meta( $funnel_id, Quickout_Checkout_Fields::COUPON_META_KEY, $coupon_enabled ? '1' : '' );
		}

		add_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( 'Quickout_Step_CPT', 'maybe_create_default_steps' ) );

		if ( ! $imported_funnel_id ) {
			self::redirect_with_error( __( 'Could not import any funnels from that CartFlows file.', 'quickout' ) );
		}

		add_settings_error(
			'quickout',
			'quickout_cartflows_imported',
			__( 'Imported from CartFlows. The design, copy, and images carried over — but since checkout is plugin-specific, open each imported step in Elementor and drop in Quickout\'s own Buy Box / Checkout Form widget wherever you want live pricing and a working checkout.', 'quickout' ),
			'success'
		);
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		wp_safe_redirect( add_query_arg(
			array(
				'post_type' => Quickout_Funnel_CPT::POST_TYPE,
				'page'      => 'quickout-import-export',
				'imported'  => $imported_funnel_id,
			),
			admin_url( 'edit.php' )
		) );
		exit;
	}
}
