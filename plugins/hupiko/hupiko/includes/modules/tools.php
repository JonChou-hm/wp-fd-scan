<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Tools {

	const FORMAT = 1;

	const PREVIEW_PREFIX = 'hupiko_import_';

	const MAX_BYTES = 2097152;

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_post_hupiko_settings_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_hupiko_settings_import', array( __CLASS__, 'handle_import_upload' ) );
		add_action( 'admin_post_hupiko_settings_import_apply', array( __CLASS__, 'handle_import_apply' ) );
		add_action( 'admin_post_hupiko_settings_import_cancel', array( __CLASS__, 'handle_import_cancel' ) );
	}

	public static function excluded_groups() {
		return array(
			'rules' => array(
				'label'    => __( 'Discount rules', 'hupiko' ),
				'desc'     => __( 'Campaign rules, Buy More Pay Less rules and gift achievements. These point at this store\'s own categories, tags and products by their internal IDs - on another store the same IDs mean completely different products, so an imported rule would quietly discount the wrong items. Never exported, and dropped again on import.', 'hupiko' ),
				'ids'      => array(
					'hupiko_campaigns_rules_ui',
					'hupiko_bundles_rules_ui',
					'hupiko_bundles_unlocks',
				),
				'patterns' => array( '#^hupiko_(campaigns|bundles)_r\d+_#' ),
			),
			'site' => array(
				'label'    => __( 'Store specific choices', 'hupiko' ),
				'desc'     => __( 'Category and tag selections, page links (returns, reviews, campaigns page), the user accounts picked as return notification recipients and the data deletion switches ("remove data on uninstall", cancelled order cleanup). These refer to content that only exists on this store, or would silently start deleting data right after an import.', 'hupiko' ),
				'ids'      => array(
					'hupiko_catalog_mode_cats',
					'hupiko_bundles_exclude_tags',
					'hupiko_campaigns_page_id',
					'hupiko_returns_page_id',

					'hupiko_returns_notify_users',
					'hupiko_reviews_page_id',
					'hupiko_campaigns_report',
					'hupiko_general_remove_data_on_uninstall',

					'hupiko_orders_cancelled_cleanup',
					'hupiko_orders_cancelled_cleanup_days',
				),
				'patterns' => array(),
			),
			'secrets' => array(
				'label'    => __( 'API credentials', 'hupiko' ),
				'desc'     => __( 'The shipping integration token.', 'hupiko' ),
				'ids'      => array(
					'hupiko_shipping_bk_token',
				),
				'patterns' => array(),
				'optional' => true,
				'optin'    => __( 'Include the API credentials in the file', 'hupiko' ),
			),
			'seller' => array(
				'label'    => __( 'Seller identity', 'hupiko' ),
				'desc'     => __( 'Company title, address, phone, email and MERSIS number printed on the agreement documents.', 'hupiko' ),
				'ids'      => array(
					'hupiko_compliance_seller_name',
					'hupiko_compliance_seller_address',
					'hupiko_compliance_seller_phone',
					'hupiko_compliance_seller_email',
					'hupiko_compliance_seller_mersis',
				),
				'patterns' => array(),
				'optional' => true,
				'optin'    => __( 'Include the seller identity in the file', 'hupiko' ),
			),
		);
	}

	public static function form_shaped_options() {
		return array(
			'hupiko_shipping_carriers',
			'hupiko_returns_disabled_reasons',
		);
	}

	public static function companion_fields() {
		return array(

			'hupiko_shipping_message_holidays' => array(
				'title'           => __( 'Custom holidays', 'hupiko' ),
				'type'            => 'textarea',
				'default'         => '',
				'hupiko_tab'      => 'shipping',
				'hupiko_section'  => 'message',
				'hupiko_sanitize' => 'sanitize_textarea_field',
			),
		);
	}

	public static function all_fields() {
		return Hupiko_Settings::all_fields() + self::companion_fields();
	}

	public static function blocked_group( $id ) {
		foreach ( self::excluded_groups() as $key => $group ) {
			if ( in_array( $id, $group['ids'], true ) ) {
				return $key;
			}
			foreach ( $group['patterns'] as $pattern ) {
				if ( preg_match( $pattern, $id ) ) {
					return $key;
				}
			}
		}
		return '';
	}

	private static function importable( $id ) {
		$group = self::blocked_group( $id );
		if ( '' === $group ) {
			return true;
		}
		$groups = self::excluded_groups();
		return ! empty( $groups[ $group ]['optional'] );
	}

	private static function build_payload( $with_secrets, $with_seller ) {
		$wanted  = array( 'secrets' => (bool) $with_secrets, 'seller' => (bool) $with_seller );
		$options = array();

		foreach ( self::all_fields() as $id => $field ) {
			$group = self::blocked_group( $id );
			if ( '' !== $group && empty( $wanted[ $group ] ) ) {
				continue;
			}

			$default = array_key_exists( 'default', $field ) ? $field['default'] : null;
			$value   = get_option( $id, $default );
			if ( null === $value ) {
				continue;
			}
			$options[ $id ] = $value;
		}

		ksort( $options );

		return array(
			'hupiko'         => 'settings-export',
			'format'         => self::FORMAT,
			'plugin_version' => defined( 'HUPIKO_VERSION' ) ? HUPIKO_VERSION : '',
			'site'           => home_url( '/' ),
			'exported_at'    => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'includes'       => array_keys( array_filter( $wanted ) ),
			'options'        => $options,
		);
	}

	public static function handle_export() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		check_admin_referer( 'hupiko-settings-export' );

		$payload = self::build_payload(
			! empty( $_POST['hupiko_export_secrets'] ),
			! empty( $_POST['hupiko_export_seller'] )
		);
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'export_failed' ) ) );
			exit;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$name = 'hupiko-' . sanitize_file_name( $host ? $host : 'settings' ) . '-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $json ) );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML; escaping would corrupt it.
		exit;
	}

	private static function preview_key() {
		return self::PREVIEW_PREFIX . get_current_user_id();
	}

	private static function tools_url( $args = array() ) {
		return add_query_arg(
			$args,
			admin_url( 'admin.php?page=' . Hupiko_Settings::SLUG . '&tab=general&section=tools' )
		);
	}

	public static function handle_import_upload() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		check_admin_referer( 'hupiko-settings-import' );

		$error    = isset( $_FILES['hupiko_import_file']['error'] ) ? absint( $_FILES['hupiko_import_file']['error'] ) : UPLOAD_ERR_NO_FILE;
		$size     = isset( $_FILES['hupiko_import_file']['size'] ) ? absint( $_FILES['hupiko_import_file']['size'] ) : 0;
		$tmp_name = isset( $_FILES['hupiko_import_file']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['hupiko_import_file']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is not slashed by WordPress; unslashing would break Windows temp paths.
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'import_no_file' ) ) );
			exit;
		}
		if ( $size > self::MAX_BYTES || filesize( $tmp_name ) > self::MAX_BYTES ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'import_too_big' ) ) );
			exit;
		}

		$raw  = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- yüklenen geçici dosya, uzak kaynak değil.
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) || ! isset( $data['hupiko'] ) || 'settings-export' !== $data['hupiko'] || ! isset( $data['options'] ) || ! is_array( $data['options'] ) ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'import_bad_file' ) ) );
			exit;
		}

		$fields   = self::all_fields();
		$accepted = array();
		$dropped  = array();
		$unknown  = 0;

		foreach ( $data['options'] as $id => $value ) {
			$id = (string) $id;
			if ( ! isset( $fields[ $id ] ) ) {
				++$unknown;
				continue;
			}
			if ( ! self::importable( $id ) ) {
				$group             = self::blocked_group( $id );
				$dropped[ $group ] = ( $dropped[ $group ] ?? 0 ) + 1;
				continue;
			}

			$accepted[ $id ] = self::sanitize_import_value( $value, $fields[ $id ] );
		}

		if ( ! $accepted ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'import_empty' ) ) );
			exit;
		}

		set_transient(
			self::preview_key(),
			array(
				'options' => $accepted,
				'dropped' => $dropped,
				'unknown' => $unknown,
				'site'    => isset( $data['site'] ) && is_string( $data['site'] ) ? esc_url_raw( $data['site'] ) : '',
				'date'    => isset( $data['exported_at'] ) && is_string( $data['exported_at'] ) ? sanitize_text_field( $data['exported_at'] ) : '',
			),
			15 * MINUTE_IN_SECONDS
		);

		wp_safe_redirect( self::tools_url( array( 'hupiko_import' => 'preview' ) ) );
		exit;
	}

	public static function handle_import_apply() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		check_admin_referer( 'hupiko-settings-import-apply' );

		$preview = get_transient( self::preview_key() );
		if ( ! is_array( $preview ) || empty( $preview['options'] ) ) {
			wp_safe_redirect( self::tools_url( array( 'hupiko_error' => 'import_expired' ) ) );
			exit;
		}

		$written = self::apply_options( $preview['options'] );

		delete_transient( self::preview_key() );
		Hupiko::purge_page_caches();

		wp_safe_redirect( self::tools_url( array( 'hupiko_notice' => 'settings_imported', 'hupiko_count' => $written ) ) );
		exit;
	}

	public static function apply_options( $options ) {
		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		}

		$fields  = self::all_fields();
		$shaped  = self::form_shaped_options();
		$use     = array();
		$data    = array();
		$written = 0;

		foreach ( (array) $options as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) || ! self::importable( $id ) ) {
				continue;
			}
			$field = $fields[ $id ];

			if ( isset( $field['hupiko_sanitize'] ) ) {
				update_option( $id, call_user_func( $field['hupiko_sanitize'], (string) $value ) );
				++$written;
				continue;
			}

			if ( in_array( $id, $shaped, true ) ) {
				update_option( $id, self::deep_clean( $value ) );
				++$written;
				continue;
			}

			$use[] = $field;

			$data[ $id ] = wp_slash( $value );
		}

		if ( $use ) {
			WC_Admin_Settings::save_fields( $use, $data );
			$written += count( $use );
		}

		return $written;
	}

	private static function sanitize_import_value( $value, $field ) {
		if ( isset( $field['hupiko_sanitize'] ) ) {
			return call_user_func( $field['hupiko_sanitize'], is_scalar( $value ) ? (string) $value : '' );
		}
		if ( isset( $field['id'] ) && in_array( $field['id'], self::form_shaped_options(), true ) ) {
			return self::deep_clean( $value );
		}
		$type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
		if ( 'checkbox' === $type ) {
			return 'yes' === $value ? 'yes' : 'no';
		}
		if ( in_array( $type, array( 'number', 'integer' ), true ) ) {
			return is_numeric( $value ) ? $value : '';
		}
		$html = in_array( $type, array( 'textarea', 'hupiko_editor' ), true );
		return self::clean_import_tree( $value, $html );
	}

	private static function clean_import_tree( $value, $html, $depth = 0 ) {
		if ( is_array( $value ) ) {
			if ( $depth >= 5 ) {
				return array();
			}
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_text_field( (string) $k ) ] = self::clean_import_tree( $v, $html, $depth + 1 );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		return $html ? wp_kses_post( $value ) : hupiko_sanitize_label( $value, true );
	}

	private static function deep_clean( $value, $depth = 0 ) {
		if ( is_array( $value ) ) {
			if ( $depth >= 5 ) {
				return array();
			}
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( $k ) ] = self::deep_clean( $v, $depth + 1 );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return wc_clean( (string) $value );
	}

	public static function handle_import_cancel() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		check_admin_referer( 'hupiko-settings-import-apply' );
		delete_transient( self::preview_key() );
		wp_safe_redirect( self::tools_url() );
		exit;
	}

	private static function summarize( $value ) {
		if ( is_array( $value ) ) {
			/* translators: %d: number of entries */
			return sprintf( _n( '%d entry', '%d entries', count( $value ), 'hupiko' ), count( $value ) );
		}
		if ( 'yes' === $value ) {
			return __( 'On', 'hupiko' );
		}
		if ( 'no' === $value ) {
			return __( 'Off', 'hupiko' );
		}
		$text = trim( wp_strip_all_tags( (string) $value ) );
		if ( '' === $text ) {
			return __( '(empty)', 'hupiko' );
		}
		return mb_strlen( $text ) > 60 ? mb_substr( $text, 0, 60 ) . '...' : $text;
	}

	private static function field_path( $id, $field ) {
		$tabs  = Hupiko_Settings::tabs();
		$tab   = isset( $field['hupiko_tab'] ) ? $field['hupiko_tab'] : '';
		$parts = array();
		if ( isset( $tabs[ $tab ] ) ) {
			$parts[] = $tabs[ $tab ];
		}
		$sections = $tab ? Hupiko_Settings::sections( $tab ) : array();
		$section  = isset( $field['hupiko_section'] ) ? $field['hupiko_section'] : '';
		if ( isset( $sections[ $section ] ) ) {
			$parts[] = $sections[ $section ];
		}
		$title = isset( $field['title'] ) ? trim( wp_strip_all_tags( (string) $field['title'] ) ) : '';
		$parts[] = '' !== $title ? $title : $id;
		return implode( ' > ', $parts );
	}

	public static function settings_extra() {
		if ( 'general' !== Hupiko_Settings::current_tab() || 'tools' !== Hupiko_Settings::current_section() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız hangi kutunun gösterileceğini seçen okuma; veri yazılmaz.
		$step    = isset( $_GET['hupiko_import'] ) ? sanitize_key( wp_unslash( $_GET['hupiko_import'] ) ) : '';
		$preview = get_transient( self::preview_key() );
		if ( 'preview' === $step && is_array( $preview ) && ! empty( $preview['options'] ) ) {
			self::render_preview( $preview );
			return;
		}

		Hupiko_Settings::render_tool_index();

		self::render_export_box();
		self::render_import_box();
	}

	private static function render_export_box() {
		$groups = self::excluded_groups();
		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Export settings', 'hupiko' ) ) );
		?>
		<p class="description" style="max-width:720px;">
			<?php echo esc_html__( 'Downloads the Hupiko settings of this store as a JSON file. Take that file to another store and load it under "Import settings" to avoid entering everything by hand.', 'hupiko' ); ?>
		</p>

		<p class="description" style="max-width:720px;margin-top:16px;">
			<strong><?php echo esc_html__( 'Never included in the file:', 'hupiko' ); ?></strong>
		</p>
		<ul style="max-width:720px;margin:8px 0 20px;list-style:disc;padding-left:20px;">
			<?php foreach ( $groups as $key => $group ) : ?>
				<?php if ( ! empty( $group['optional'] ) ) { continue; } ?>
				<li style="margin-bottom:10px;color:#50575e;font-size:12px;">
					<strong style="color:#1d2327;"><?php echo esc_html( $group['label'] ); ?></strong>
					<br><?php echo esc_html( $group['desc'] ); ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hupiko-settings-export' ); ?>
			<input type="hidden" name="action" value="hupiko_settings_export">
			<?php foreach ( $groups as $key => $group ) : ?>
				<?php if ( empty( $group['optional'] ) ) { continue; } ?>
				<p style="margin:0 0 12px;">
					<label style="display:flex;align-items:flex-start;gap:8px;max-width:720px;">
						<input type="checkbox" name="hupiko_export_<?php echo esc_attr( $key ); ?>" value="1">
						<span>
							<strong><?php echo esc_html( $group['optin'] ); ?></strong>
							<br><span class="description"><?php echo esc_html( $group['desc'] ); ?></span>
						</span>
					</label>
				</p>
			<?php endforeach; ?>
			<p style="margin-top:18px;">
				<button type="submit" class="button button-primary"><?php echo esc_html__( 'Download settings file', 'hupiko' ); ?></button>
			</p>
		</form>
		<?php
		Hupiko_Settings::tool_card_close();
	}

	private static function render_import_box() {
		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Import settings', 'hupiko' ) ) );
		?>
		<p class="description" style="max-width:720px;">
			<?php echo esc_html__( 'Load a settings file exported from another Hupiko store. Nothing is saved right away: the next screen lists every setting that would change, and it is applied only after you confirm.', 'hupiko' ); ?>
		</p>
		<p class="description" style="max-width:720px;margin-top:8px;">
			<?php echo esc_html__( 'Discount rules are never imported, even if the file contains them - your campaign rules, Buy More Pay Less rules and gift achievements stay exactly as they are.', 'hupiko' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin-top:12px;">
			<?php wp_nonce_field( 'hupiko-settings-import' ); ?>
			<input type="hidden" name="action" value="hupiko_settings_import">
			<p>
				<input type="file" name="hupiko_import_file" accept=".json,application/json" required>
			</p>
			<p class="description" style="max-width:720px;">
				<?php echo esc_html__( 'Pick the .json file you downloaded with "Export settings" (from this or another Hupiko store). If the file is missing, too large or not a valid Hupiko export, an error is shown and no setting is changed.', 'hupiko' ); ?>
			</p>
			<p>
				<button type="submit" class="button"><?php echo esc_html__( 'Read file and preview', 'hupiko' ); ?></button>
			</p>
		</form>
		<?php
		Hupiko_Settings::tool_card_close();
	}

	private static function render_preview( $preview ) {
		$fields    = self::all_fields();
		$changed   = array();
		$unchanged = 0;

		foreach ( $preview['options'] as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) || ! self::importable( $id ) ) {
				continue;
			}
			$field   = $fields[ $id ];
			$default = array_key_exists( 'default', $field ) ? $field['default'] : null;
			$current = get_option( $id, $default );

			if ( wp_json_encode( $current ) === wp_json_encode( $value ) ) {
				++$unchanged;
				continue;
			}
			$changed[ $id ] = array( 'field' => $field, 'from' => $current, 'to' => $value );
		}

		$dropped_total = array_sum( array_map( 'absint', (array) ( $preview['dropped'] ?? array() ) ) );
		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Import preview', 'hupiko' ) ) );
		?>
		<p class="description" style="max-width:720px;">
			<?php
			if ( ! empty( $preview['site'] ) ) {
				printf(
					/* translators: 1: source site URL, 2: export date */
					esc_html__( 'File exported from %1$s on %2$s.', 'hupiko' ),
					'<strong>' . esc_html( $preview['site'] ) . '</strong>',
					esc_html( $preview['date'] )
				);
			}
			?>
		</p>
		<p class="description" style="max-width:720px;margin-top:8px;">
			<?php
			printf(
				/* translators: 1: number of settings that will change, 2: number of identical settings */
				esc_html__( '%1$s settings will change, %2$s are already identical.', 'hupiko' ),
				'<strong>' . esc_html( number_format_i18n( count( $changed ) ) ) . '</strong>',
				'<strong>' . esc_html( number_format_i18n( $unchanged ) ) . '</strong>'
			);
			if ( $dropped_total ) {
				echo ' ';
				printf(
					/* translators: %s: number of settings skipped */
					esc_html__( '%s settings in the file were skipped because they are store specific (discount rules, category and page selections).', 'hupiko' ),
					'<strong>' . esc_html( number_format_i18n( $dropped_total ) ) . '</strong>'
				);
			}
			if ( ! empty( $preview['unknown'] ) ) {
				echo ' ';
				printf(
					/* translators: %s: number of unrecognized settings */
					esc_html__( '%s entries were not recognized by this plugin version and were ignored.', 'hupiko' ),
					'<strong>' . esc_html( number_format_i18n( (int) $preview['unknown'] ) ) . '</strong>'
				);
			}
			?>
		</p>

		<?php if ( $changed ) : ?>
			<table class="widefat striped" style="max-width:900px;margin-top:14px;">
				<thead>
					<tr>
						<th style="width:45%;"><?php echo esc_html__( 'Setting', 'hupiko' ); ?></th>
						<th style="width:27%;"><?php echo esc_html__( 'Current', 'hupiko' ); ?></th>
						<th style="width:28%;"><?php echo esc_html__( 'After import', 'hupiko' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $changed as $id => $row ) : ?>
						<tr>
							<td><?php echo esc_html( self::field_path( $id, $row['field'] ) ); ?></td>
							<td style="color:#8c8f94;"><?php echo esc_html( self::summarize( $row['from'] ) ); ?></td>
							<td><strong><?php echo esc_html( self::summarize( $row['to'] ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;display:flex;gap:10px;align-items:center;">
			<?php wp_nonce_field( 'hupiko-settings-import-apply' ); ?>
			<button type="submit" name="action" value="hupiko_settings_import_apply" class="button button-primary"<?php echo $changed ? '' : ' disabled'; ?>>
				<?php echo esc_html__( 'Apply these settings', 'hupiko' ); ?>
			</button>
			<button type="submit" name="action" value="hupiko_settings_import_cancel" class="button">
				<?php echo esc_html__( 'Cancel', 'hupiko' ); ?>
			</button>
			<span class="description"><?php echo esc_html__( 'The preview expires after 15 minutes.', 'hupiko' ); ?></span>
		</form>
		<?php
		Hupiko_Settings::tool_card_close();
	}
}
