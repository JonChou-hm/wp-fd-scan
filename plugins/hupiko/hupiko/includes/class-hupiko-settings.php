<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Settings {

	const SLUG = 'hupiko';

	const SAVE_SENTINEL = 'hupiko_form_end';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );

		add_action( 'admin_init', array( __CLASS__, 'maybe_save' ) );

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_styles' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_color_picker' ) );

		add_action( 'woocommerce_admin_field_hupiko_fold_start', array( __CLASS__, 'render_fold_start' ) );
		add_action( 'woocommerce_admin_field_hupiko_fold_end', array( __CLASS__, 'render_fold_end' ) );
	}

	public static function fold( $key, $title, $hint, $fields ) {
		return array_merge(
			array( array( 'type' => 'hupiko_fold_start', 'fold' => $key, 'title' => $title, 'hint' => $hint ) ),
			$fields,
			array( array( 'type' => 'hupiko_fold_end' ) )
		);
	}

	public static function render_fold_start( $value ) {
		$key = sanitize_key( (string) ( $value['fold'] ?? '' ) );
		echo '<details class="hupiko-fold" id="' . esc_attr( 'hupiko-fold-' . $key ) . '">';
		echo '<summary><span class="hupiko-fold-title">' . esc_html( (string) ( $value['title'] ?? '' ) ) . '</span>';
		if ( ! empty( $value['hint'] ) ) {
			echo '<span class="hupiko-fold-hint">' . esc_html( (string) $value['hint'] ) . '</span>';
		}
		echo '</summary><div class="hupiko-fold-body">';
	}

	public static function render_fold_end( $value ) {
		echo '</div></details>';
	}

	public static function with_more_tips( $fields ) {
		foreach ( $fields as $k => $f ) {

			if ( 'title' === ( $f['type'] ?? '' ) && ! empty( $f['hupiko_preview'] ) ) {
				$fields[ $k ]['desc'] = ( isset( $f['desc'] ) ? (string) $f['desc'] : '' ) . "\n\n" . self::preview_tip_html( (string) $f['hupiko_preview'] );
			}
			if ( empty( $f['hupiko_more'] ) || ! is_string( $f['hupiko_more'] ) ) {
				continue;
			}
			$tip = self::more_tip_html( $f['hupiko_more'] );
			if ( 'checkbox' === ( $f['type'] ?? '' ) && isset( $f['desc_tip'] ) && is_string( $f['desc_tip'] ) && '' !== $f['desc_tip'] ) {
				$fields[ $k ]['desc_tip'] .= $tip;
			} elseif ( 'checkbox' !== ( $f['type'] ?? '' ) ) {
				$fields[ $k ]['desc'] = ( isset( $f['desc'] ) ? (string) $f['desc'] : '' ) . $tip;
			}
		}
		return $fields;
	}

	public static function more_tip_html( $text ) {
		$plain = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $plain ) {
			return '';
		}

		return ' <button type="button" class="hk-tip hk-tip--info" data-hk-move="th" aria-label="' . esc_attr__( 'More details', 'hupiko' ) . '" data-hk-tip="' . esc_attr( $plain ) . '"></button>';
	}

	public static function preview_tip_html( $file ) {
		$file = sanitize_file_name( $file );
		$path = HUPIKO_DIR . 'assets/previews/' . $file;
		if ( '' === $file || ! is_readable( $path ) ) {
			return '';
		}
		$size = wp_getimagesize( $path );
		return ' <button type="button" class="hk-tip hk-tip--preview" data-hk-tip="' . esc_attr__( 'Example (Woodmart theme); the look follows your theme.', 'hupiko' ) . '"'
			. ' data-hk-tip-img="' . esc_url( HUPIKO_URL . 'assets/previews/' . $file . '?ver=' . HUPIKO_VERSION ) . '"'
			. ( $size ? ' data-hk-tip-img-size="' . (int) $size[0] . 'x' . (int) $size[1] . '"' : '' )
			. '>' . esc_html__( 'How does it look?', 'hupiko' ) . '</button>';
	}

	public static function svg_allowed_html() {
		$shape = array( 'd' => true, 'fill' => true, 'cx' => true, 'cy' => true, 'r' => true, 'x' => true, 'y' => true, 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'rx' => true, 'ry' => true, 'width' => true, 'height' => true, 'points' => true );
		return array(
			'svg'      => array( 'class' => true, 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'style' => true, 'aria-hidden' => true, 'focusable' => true ),
			'path'     => $shape,
			'circle'   => $shape,
			'rect'     => $shape,
			'line'     => $shape,
			'polyline' => $shape,
			'polygon'  => $shape,
			'g'        => array( 'fill' => true ),
		);
	}

	public static function screen_hook() {
		return 'woocommerce_page_' . self::SLUG;
	}

	public static function enqueue_admin_styles( $hook ) {
		if ( self::screen_hook() !== $hook ) {
			return;
		}
		$file = HUPIKO_DIR . 'assets/admin-settings.css';
		wp_enqueue_style(
			'hupiko-admin-settings',
			HUPIKO_URL . 'assets/admin-settings.css',
			array( 'woocommerce_admin_styles' ),
			is_readable( $file ) ? (string) filemtime( $file ) : HUPIKO_VERSION
		);

		$js = HUPIKO_DIR . 'assets/admin-settings.js';
		wp_enqueue_script(
			'hupiko-admin-settings',
			HUPIKO_URL . 'assets/admin-settings.js',
			array( 'jquery' ),
			is_readable( $js ) ? (string) filemtime( $js ) : HUPIKO_VERSION,
			true
		);
		wp_add_inline_script(
			'hupiko-admin-settings',
			'window.hupikoUiL10n = ' . wp_json_encode(
				array(
					'confirmTitle' => __( 'Are you sure?', 'hupiko' ),
					'cancel'       => __( 'Cancel', 'hupiko' ),
					'del'          => __( 'Delete', 'hupiko' ),
					'ok'           => __( 'Continue', 'hupiko' ),
					'showPassword' => __( 'Show password', 'hupiko' ),
					'hidePassword' => __( 'Hide password', 'hupiko' ),
				)
			) . ';',
			'before'
		);
	}

	public static function enqueue_color_picker( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		wp_add_inline_script(
			'wp-color-picker',
			'jQuery(function($){$(".hupiko-color-field").each(function(){var d=$(this).attr("data-default-color")||"#66cc00";$(this).wpColorPicker({defaultColor:d}).off("focus");});});'
		);

		wp_enqueue_script( 'wc-enhanced-select' );
		$defer_sel = '.wc-enhanced-select,.wc-enhanced-select-nostd,.chosen_select,.chosen_select_nostd,'
			. '.wc-product-search,.wc-page-search,.wc-customer-search,.wc-category-search,'
			. '.wc-taxonomy-term-search,.wc-attribute-search';
		wp_add_inline_script(
			'wc-enhanced-select',
			'jQuery(function($){$(".hupiko-panel[hidden],.hupiko-sec[hidden],.hupiko-extras[hidden]").find('
				. wp_json_encode( $defer_sel )
				. ').addClass("enhanced hupiko-s2-deferred");});',
			'before'
		);
	}

	public static function maybe_save() {
		if ( empty( $_POST['hupiko_save'] ) || ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		if ( self::is_truncated_save_request() ) {
			wp_safe_redirect( add_query_arg( 'hupiko_error', 'save_incomplete', self::save_return_url() ) );
			exit;
		}

		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		}

		$numeric_fields = self::critical_numeric_fields();
		$numeric_raw    = array();
		foreach ( array_keys( $numeric_fields ) as $fid ) {
			if ( isset( $_POST[ $fid ] ) && is_scalar( $_POST[ $fid ] ) ) {
				$numeric_raw[ $fid ] = trim( sanitize_text_field( wp_unslash( (string) $_POST[ $fid ] ) ) );
			}
		}

		$backup_get = $_GET;
		foreach ( self::tabs() as $tkey => $tlabel ) {
			$_GET['tab'] = $tkey;
			$tsections   = self::sections( $tkey );
			foreach ( $tsections ? array_keys( $tsections ) : array( '' ) as $skey ) {
				$_GET['section'] = $skey;
				WC_Admin_Settings::save_fields( self::fields( $tkey ) );

				do_action( 'hupiko_settings_saved', $tkey, $skey );
			}
		}
		$_GET = $backup_get;

		$corrections = array();
		foreach ( $numeric_raw as $fid => $raw ) {
			$saved = get_option( $fid, null );
			if ( null === $saved || ! is_scalar( $saved ) ) {
				continue;
			}
			if ( self::is_silent_numeric_correction( $raw, (string) $saved ) ) {
				$corrections[] = array(
					'tab'   => $numeric_fields[ $fid ]['tab'],
					'title' => $numeric_fields[ $fid ]['title'],
					'saved' => (string) $saved,
				);
			}
		}

		foreach ( self::$save_notes as $note ) {
			$corrections[] = array( 'message' => $note );
		}
		self::$save_notes = array();
		if ( $corrections ) {
			set_transient( 'hupiko_save_corrections_' . get_current_user_id(), $corrections, MINUTE_IN_SECONDS );
		}

		Hupiko::purge_page_caches();

		wp_safe_redirect( add_query_arg( 'hupiko_notice', 'saved', self::save_return_url() ) );
		exit;
	}

	public static function is_truncated_save_request() {
		return empty( $_POST[ self::SAVE_SENTINEL ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- caller (maybe_save) verified the nonce; presence check only.
	}

	private static function save_return_url() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- caller (maybe_save) verified the nonce.
		$active_tab = sanitize_key( wp_unslash( $_POST['hupiko_active_tab'] ?? '' ) );
		$active_tab = isset( self::tabs()[ $active_tab ] ) ? $active_tab : self::current_tab();
		$url        = self::tab_url( $active_tab );
		$tsections  = self::sections( $active_tab );
		if ( $tsections ) {
			$active_sec = sanitize_key( wp_unslash( $_POST['hupiko_active_section'] ?? '' ) );
			$url        = add_query_arg( 'section', isset( $tsections[ $active_sec ] ) ? $active_sec : array_key_first( $tsections ), $url );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $url;
	}

	public static function note_save_correction( $message ) {
		$message = (string) $message;
		if ( '' !== $message && ! in_array( $message, self::$save_notes, true ) ) {
			self::$save_notes[] = $message;
		}
	}

	public static function pending_save_notes() {
		return self::$save_notes;
	}

	private static $save_notes = array();

	public static function queue_toast( $type, $message, $link = array() ) {
		$type = in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info';
		self::$toasts[] = array(
			'type'  => $type,
			'lines' => array( (string) $message ),
			'link'  => is_array( $link ) ? $link : array(),
		);
	}

	private static $toasts = array();

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Hupiko Settings', 'hupiko' ),
			__( 'Hupiko Settings', 'hupiko' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function tabs() {

		return array(
			'general'      => __( 'General', 'hupiko' ),
			'catalog'      => __( 'Catalog', 'hupiko' ),

			'product_page' => __( 'Product Page', 'hupiko' ),
			'checkout'   => __( 'Checkout', 'hupiko' ),
			'orders'     => __( 'Orders', 'hupiko' ),
			'shipping'   => __( 'Shipping', 'hupiko' ),
			'returns'    => __( 'Returns', 'hupiko' ),
			'sms'        => __( 'SMS', 'hupiko' ),
			'whatsapp'   => __( 'WhatsApp', 'hupiko' ),

			'buyer_chat' => __( 'Chat Bot', 'hupiko' ),

			'discounts'  => __( 'Discounts', 'hupiko' ),
			'reviews'    => __( 'Product Reviews', 'hupiko' ),
			'compliance' => __( 'Agreements', 'hupiko' ),
		);
	}

	private static function nav_groups() {
		return array(
			__( 'Store', 'hupiko' )         => array( 'general', 'catalog', 'product_page' ),
			__( 'Sales Flow', 'hupiko' )    => array( 'checkout', 'orders', 'shipping', 'returns' ),
			__( 'Notifications', 'hupiko' ) => array( 'sms', 'whatsapp', 'buyer_chat' ),
			__( 'Marketing', 'hupiko' )     => array( 'discounts' ),
			__( 'Site', 'hupiko' )          => array( 'reviews', 'compliance' ),
		);
	}

	public static function search_index() {
		$backup = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- superglobal backup/restore around field providers, not read as input.
		$tabs   = self::tabs();
		$out    = array();
		$seen   = array();
		$clean  = static function ( $text ) {
			$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
			return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		};
		$add = static function ( $kind, $label, $path, $tab, $section, $id = '' ) use ( &$out, &$seen, $clean ) {
			$label = $clean( $label );
			if ( '' === $label || mb_strlen( $label ) > 120 ) {
				return;
			}
			$key = $tab . '|' . $section . '|' . mb_strtolower( $label );
			if ( isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$out[]        = array( 'k' => $kind, 'l' => $label, 'p' => $path, 't' => $tab, 's' => $section, 'id' => (string) $id );
		};
		foreach ( $tabs as $tkey => $tlabel ) {
			$_GET['tab'] = $tkey;
			$tsections   = self::sections( $tkey );
			$add( 'tab', $tlabel, '', $tkey, '' );
			foreach ( $tsections ? $tsections : array( '' => '' ) as $skey => $slabel ) {
				$_GET['section'] = $skey;
				$path            = '' !== $slabel ? $tlabel . ' › ' . $slabel : $tlabel;
				if ( '' !== $slabel && $slabel !== $tlabel ) {
					$add( 'section', $slabel, $tlabel, $tkey, $skey );
				}
				foreach ( self::fields( $tkey ) as $field ) {
					$type  = isset( $field['type'] ) ? $field['type'] : '';
					$title = isset( $field['title'] ) ? (string) $field['title'] : '';
					if ( 'sectionend' === $type || 'hupiko_fold_end' === $type ) {
						continue;
					}
					if ( 'title' === $type ) {
						$add( 'heading', $title, $path, $tkey, $skey );
						continue;
					}
					if ( 'hupiko_fold_start' === $type ) {
						$add( 'heading', $title, $path, $tkey, $skey, 'hupiko-fold-' . sanitize_key( (string) ( $field['fold'] ?? '' ) ) );
						continue;
					}

					if ( '' === $title && 'checkbox' === $type && ! empty( $field['desc'] ) ) {
						$title = (string) $field['desc'];
					}
					$add( 'field', $title, $path, $tkey, $skey, isset( $field['id'] ) ? $field['id'] : '' );

					foreach ( (array) ( $field['hupiko_search'] ?? array() ) as $extra ) {
						$add( 'field', (string) ( $extra[0] ?? '' ), $path, $tkey, $skey, (string) ( $extra[1] ?? '' ) );
					}
				}

			}
		}
		$_GET = $backup;
		foreach ( self::tools_registry() as $tool ) {
			$tl   = isset( $tabs[ $tool['tab'] ] ) ? $tabs[ $tool['tab'] ] : $tool['tab'];
			$ts   = self::sections( $tool['tab'] );
			$path = isset( $ts[ $tool['section'] ] ) ? $tl . ' › ' . $ts[ $tool['section'] ] : $tl;
			$add( 'tool', $tool['title'], $path, $tool['tab'], $tool['section'] );
		}
		return $out;
	}

	private static function tab_icon( $tab ) {
		if ( 'whatsapp' === $tab && class_exists( 'Hupiko_Whatsapp' ) ) {
			return Hupiko_Whatsapp::icon_svg( 20 );
		}
		$icons = array(
			'general'    => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
			'catalog'    => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/><path d="M22 7v3a2 2 0 0 1-2 2a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12a2 2 0 0 1-2-2V7"/>',

			'product_page' => '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
			'checkout'   => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
			'orders'     => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
			'shipping'   => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
			'returns'    => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5a5.5 5.5 0 0 1-5.5 5.5H11"/>',
			'sms'        => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M13 8H7"/><path d="M17 12H7"/>',

			'buyer_chat' => '<path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/>',

			'discounts'  => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m15 9-6 6"/><path d="M9 9h.01"/><path d="M15 15h.01"/>',
			'bundles'    => '<path d="M2.97 12.92A2 2 0 0 0 2 14.63v3.24a2 2 0 0 0 .97 1.71l3 1.8a2 2 0 0 0 2.06 0L12 19v-5.5l-5-3-4.03 2.42Z"/><path d="m7 16.5-4.74-2.85"/><path d="m7 16.5 5-3"/><path d="M7 16.5v5.17"/><path d="M12 13.5V19l3.97 2.38a2 2 0 0 0 2.06 0l3-1.8a2 2 0 0 0 .97-1.71v-3.24a2 2 0 0 0-.97-1.71L17 10.5l-5 3Z"/><path d="m17 16.5-5-3"/><path d="m17 16.5 4.74-2.85"/><path d="M17 16.5v5.17"/><path d="M7.97 4.42A2 2 0 0 0 7 6.13v4.37l5 3 5-3V6.13a2 2 0 0 0-.97-1.71l-3-1.8a2 2 0 0 0-2.06 0l-3 1.8Z"/><path d="M12 8 7.26 5.15"/><path d="m12 8 4.74-2.85"/><path d="M12 13.5V8"/>',
			'reviews'    => '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>',
			'gift_unlocks' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>',
			'compliance' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
		);
		$inner = isset( $icons[ $tab ] ) ? $icons[ $tab ] : $icons['general'];
		return '<svg class="hupiko-tab-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
	}

	private static function providers( $tab ) {
		$map = array(
			'general'    => array( 'Hupiko_General', 'Hupiko_Shortcodes', 'Hupiko_Tools' ),
			'orders'     => array( 'Hupiko_Orders', 'Hupiko_Order_Search', 'Hupiko_Gift_Cards' ),
			'checkout'   => array( 'Hupiko_Checkout' ),

			'catalog'      => array( 'Hupiko_Catalog', 'Hupiko_Catalog_Mode' ),
			'product_page' => array( 'Hupiko_Catalog', 'Hupiko_Complete_Look', 'Hupiko_Set_Options', 'Hupiko_Companions' ),
			'shipping'   => array( 'Hupiko_Shipping', 'Hupiko_Shipping_Message' ),

			'discounts'  => array( 'Hupiko_Discounts_Hub', 'Hupiko_Campaigns', 'Hupiko_Bundles', 'Hupiko_Gift_Unlocks', 'Hupiko_Coupons' ),
			'reviews'    => array( 'Hupiko_Reviews' ),
			'compliance' => array( 'Hupiko_Compliance' ),
			'returns'    => array( 'Hupiko_Returns' ),
			'sms'        => array( 'Hupiko_Promo' ),
			'whatsapp'   => array( 'Hupiko_Whatsapp' ),
			'buyer_chat' => array( 'Hupiko_Buyer_Chat' ),
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : array();
	}

	private static function fields( $tab ) {
		$fields = array();
		foreach ( self::providers( $tab ) as $class ) {
			if ( method_exists( $class, 'settings_fields' ) ) {
				$fields = array_merge( $fields, $class::settings_fields() );
			}
		}

		foreach ( $fields as $i => $field ) {
			if ( isset( $field['type'], $field['desc'] ) && 'title' === $field['type'] && '' !== $field['desc'] ) {
				$fields[ $i ]['desc'] = str_replace( ' - ', ' &#45; ', $field['desc'] );
			}
		}

		$sections = self::sections( $tab );
		$label    = isset( $sections[ self::current_section() ] ) ? $sections[ self::current_section() ] : '';
		$tabs     = self::tabs();
		$tlabel   = isset( $tabs[ $tab ] ) ? $tabs[ $tab ] : '';
		foreach ( $fields as $i => $field ) {
			if ( ! isset( $field['type'], $field['title'] ) || 'title' !== $field['type'] ) {
				continue;
			}
			if ( ( '' !== $label && $label === $field['title'] ) || ( '' !== $tlabel && $tlabel === $field['title'] ) ) {
				$fields[ $i ]['title'] = '';
			}
		}

		return $fields;
	}

	public static function all_fields() {
		$backup = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- superglobal backup/restore around field providers, not read as input.
		$out    = array();
		foreach ( self::tabs() as $tkey => $tlabel ) {
			$_GET['tab'] = $tkey;
			$tsections   = self::sections( $tkey );
			foreach ( $tsections ? array_keys( $tsections ) : array( '' ) as $skey ) {
				$_GET['section'] = $skey;
				foreach ( self::fields( $tkey ) as $field ) {
					if ( empty( $field['id'] ) || empty( $field['type'] ) ) {
						continue;
					}
					if ( in_array( $field['type'], array( 'title', 'sectionend' ), true ) ) {
						continue;
					}
					if ( isset( $field['is_option'] ) && false === $field['is_option'] ) {
						continue;
					}
					$field['hupiko_tab']     = $tkey;
					$field['hupiko_section'] = $skey;
					$out[ $field['id'] ]     = $field;
				}
			}
		}
		$_GET = $backup;
		return $out;
	}

	private static function critical_numeric_fields() {
		$tabs = self::tabs();
		$out  = array();
		foreach ( self::all_fields() as $id => $field ) {
			if ( empty( $field['type'] ) || 'number' !== $field['type'] ) {
				continue;
			}
			$tkey       = isset( $field['hupiko_tab'] ) ? $field['hupiko_tab'] : '';
			$out[ $id ] = array(
				'title' => ( isset( $field['title'] ) && '' !== $field['title'] ) ? $field['title'] : $id,
				'tab'   => isset( $tabs[ $tkey ] ) ? $tabs[ $tkey ] : $tkey,
			);
		}
		return $out;
	}

	private static function is_silent_numeric_correction( $raw, $saved ) {
		$saved = trim( $saved );
		if ( '' === $raw ) {
			return false;
		}
		if ( $raw === $saved ) {
			return false;
		}
		if ( is_numeric( $raw ) && is_numeric( $saved ) && (float) $raw === (float) $saved ) {
			return false;
		}
		return true;
	}

	public static function sections( $tab = null ) {
		$tab = $tab ? $tab : self::current_tab();
		$map = array(
			'general'    => array( 'general' => __( 'General', 'hupiko' ), 'tools' => __( 'Import & Export', 'hupiko' ) ),
			'catalog'    => array( 'general' => __( 'Catalog Display', 'hupiko' ), 'mode' => __( 'Catalog Mode', 'hupiko' ) ),

			'product_page' => array( 'general' => __( 'Product Page Display', 'hupiko' ), 'look' => __( 'Complete the Look', 'hupiko' ), 'sets' => __( 'Set Options', 'hupiko' ), 'companions' => __( 'Buy Together', 'hupiko' ) ),
			'orders'     => array( 'general' => __( 'Order Behavior', 'hupiko' ), 'search' => __( 'Order Search', 'hupiko' ), 'note' => __( 'Gift Note Card', 'hupiko' ) ),
			'checkout'   => array( 'fields' => __( 'Form Fields', 'hupiko' ), 'address' => __( 'Address', 'hupiko' ), 'behavior' => __( 'Behavior', 'hupiko' ), 'fees' => __( 'Fee & Discount', 'hupiko' ) ),
			'shipping'   => array( 'tracking' => __( 'Shipping Tracking', 'hupiko' ), 'message' => __( 'Shipping Message', 'hupiko' ), 'general' => __( 'Shipping Options', 'hupiko' ) ),
			'returns'    => array( 'general' => __( 'Return Rules', 'hupiko' ), 'shipping' => __( 'Return Shipping', 'hupiko' ), 'resolutions' => __( 'Return Options', 'hupiko' ) ),

			'whatsapp'   => array( 'support' => __( 'Customer Service', 'hupiko' ), 'order' => __( 'Order via WhatsApp', 'hupiko' ) ),

			'buyer_chat' => array( 'general' => __( 'Site Chat Bot', 'hupiko' ) ),

			'reviews'    => array( 'general' => __( 'Reviews Page', 'hupiko' ) ),
			'compliance' => array( 'docs' => __( 'Documents & Seller', 'hupiko' ), 'templates' => __( 'Templates', 'hupiko' ) ),

			'discounts'  => array_merge(
				class_exists( 'Hupiko_Discounts_Hub' ) ? Hupiko_Discounts_Hub::settings_sections() : array(),
				class_exists( 'Hupiko_Campaigns' ) ? Hupiko_Campaigns::settings_sections() : array(),
				class_exists( 'Hupiko_Bundles' ) ? Hupiko_Bundles::settings_sections() : array(),
				class_exists( 'Hupiko_Gift_Unlocks' ) ? Hupiko_Gift_Unlocks::settings_sections() : array(),
				class_exists( 'Hupiko_Coupons' ) ? Hupiko_Coupons::settings_sections() : array()
			),
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : array();
	}

	public static function current_section() {
		$sections = self::sections();
		if ( ! $sections ) {
			return '';
		}
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.

		$aliases = self::section_aliases();
		if ( isset( $aliases[ $section ] ) ) {
			$section = $aliases[ $section ];
		}
		return isset( $sections[ $section ] ) ? $section : array_key_first( $sections );
	}

	private static function section_aliases() {
		$raw_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		if ( 'coupons' === $raw_tab ) {

			return array(
				''        => 'coupons_auto',
				'general' => 'coupons_auto',
				'bulk'    => 'coupons_bulk',
			);
		}
		if ( 'campaigns' === $raw_tab ) {

			return array(
				''             => 'general',
				'rules'        => 'general',
				'bundle_rules' => 'offers',
			);
		}

		return array(
			'rules'        => 'general',
			'bundle_rules' => 'offers',
		);
	}

	public static function section_url( $section ) {
		return add_query_arg( 'section', $section, self::tab_url( self::current_tab() ) );
	}

	public static function section_intro( $text, $tone = 'warning' ) {

		$border = 'info' === $tone ? '#72aee6' : '#dba617';
		return '<span style="display:block;margin:2px 0 10px;padding:2px 0 2px 10px;border-left:3px solid ' . $border . ';color:#646970;font-size:12.5px;">'
			. esc_html( $text )
			. '</span>';
	}

	public static function flow_notice() {
		return self::section_intro(
			__( 'Affects the cart and checkout flow; place a test order after enabling.', 'hupiko' ),
			'warning'
		);
	}

	public static function tool_card_open( $args = array() ) {
		$args = wp_parse_args( $args, array( 'title' => '', 'id' => '' ) );
		if ( '' !== $args['title'] ) {
			echo '<h3 class="hupiko-tool-title"' . ( '' !== $args['id'] ? ' id="' . esc_attr( $args['id'] ) . '"' : '' ) . '>' . esc_html( $args['title'] ) . '</h3>';
		}
		echo '<div class="hupiko-tool-card">';
	}

	public static function tool_card_close() {
		echo '</div>';
	}

	public static function tools_registry() {
		return array(
			array(
				'title'   => __( 'Import and export settings', 'hupiko' ),
				'desc'    => __( 'Carry the Hupiko settings of this store to another store with a JSON file.', 'hupiko' ),
				'tab'     => 'general',
				'section' => 'tools',
			),
			array(
				'title'   => __( 'Order search list setup', 'hupiko' ),
				'desc'    => __( 'Build the fast order search list so admin search covers past orders too.', 'hupiko' ),
				'tab'     => 'orders',
				'section' => 'search',
			),
			array(
				'title'   => __( 'Update sales counts', 'hupiko' ),
				'desc'    => __( 'Recalculate the weekly and monthly sales counts of every product right now.', 'hupiko' ),
				'tab'     => 'catalog',
				'section' => 'general',
			),
			array(
				'title'   => __( 'Recalculate discount percentages', 'hupiko' ),
				'desc'    => __( 'Fill in the discount percentage of every product so sort by discount covers the whole catalog.', 'hupiko' ),
				'tab'     => 'catalog',
				'section' => 'general',
			),
			array(
				'title'   => __( 'Set image titles and alt texts', 'hupiko' ),
				'desc'    => __( 'Write product names into the image titles and alt texts across the catalog.', 'hupiko' ),
				'tab'     => 'catalog',
				'section' => 'general',
			),
			array(
				'title'   => __( 'Generate coupons in bulk', 'hupiko' ),
				'desc'    => __( 'Create many coupons at once and download the code list as a CSV file.', 'hupiko' ),
				'tab'     => 'discounts',
				'section' => 'coupons_bulk',
			),
		);
	}

	public static function render_tool_index() {
		$tools = self::tools_registry();
		if ( ! $tools ) {
			return;
		}
		echo '<h2>' . esc_html__( 'All tools', 'hupiko' ) . '</h2>';
		echo '<p class="description" style="max-width:720px;">' . esc_html__( 'One-off tools live next to the settings they belong to. This is a shortcut to every one of them.', 'hupiko' ) . '</p>';
		echo '<ul class="hupiko-tool-index-list">';
		foreach ( $tools as $t ) {
			$url = esc_url( add_query_arg( 'section', $t['section'], self::tab_url( $t['tab'] ) ) );
			echo '<li>';
			echo '<span class="hupiko-tool-index-text"><strong>' . esc_html( $t['title'] ) . '</strong><span>' . esc_html( $t['desc'] ) . '</span></span>';
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open tool', 'hupiko' ) . '</a>';
			echo '</li>';
		}
		echo '</ul>';
	}

	public static function section_fields( $fields, $map, $descs = array() ) {
		$section  = self::current_section();
		$sections = self::sections();
		if ( '' === $section || ! $sections ) {
			return $fields;
		}

		$out = array();
		foreach ( $fields as $field ) {
			if ( isset( $field['type'] ) && in_array( $field['type'], array( 'title', 'sectionend' ), true ) ) {
				continue;
			}
			$id = isset( $field['id'] ) ? $field['id'] : '';
			if ( ( isset( $map[ $id ] ) ? $map[ $id ] : array_key_first( $sections ) ) === $section ) {
				$out[] = $field;
			}
		}

		return array_merge(
			array( array(
				'title' => $sections[ $section ],
				'desc'  => isset( $descs[ $section ] ) ? $descs[ $section ] : '',
				'type'  => 'title',
				'id'    => 'hupiko_section_' . $section,
			) ),
			$out,
			array( array( 'type' => 'sectionend', 'id' => 'hupiko_section_' . $section ) )
		);
	}

	public static function current_tab() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.

		$aliases = self::tab_aliases();
		if ( isset( $aliases[ $tab ] ) ) {
			$tab = $aliases[ $tab ];
		}

		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		if ( 'catalog' === $tab && 'sets' === $section ) {
			$tab = 'product_page';
		}
		$tabs = self::tabs();
		return isset( $tabs[ $tab ] ) ? $tab : 'general';
	}

	private static function tab_aliases() {
		return array(
			'campaigns' => 'discounts',
			'coupons'   => 'discounts',
		);
	}

	public static function tab_url( $tab ) {
		return admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		}

		$tab = self::current_tab();

		$backup_get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- superglobal backup/restore around field providers, not read as input.
		$has_fields = false;
		$_GET['tab'] = $tab;
		foreach ( self::sections( $tab ) ? array_keys( self::sections( $tab ) ) : array( '' ) as $skey ) {
			$_GET['section'] = $skey;
			if ( self::fields( $tab ) ) {
				$has_fields = true;
				break;
			}
		}
		$_GET = $backup_get;

		$notice_map = array(
			'saved'                => __( 'Settings saved.', 'hupiko' ),
			'reviews_page_created' => __( 'The "Reviews" page was created and selected.', 'hupiko' ),
			'reviews_page_exists'  => __( 'The Reviews page already exists and is selected.', 'hupiko' ),
			'campaigns_page_created' => __( 'The "Campaigns" page was created and selected.', 'hupiko' ),
			'campaigns_page_exists'  => __( 'The Campaigns page already exists and is selected.', 'hupiko' ),
			'returns_page_created' => __( 'The "Return Request" page was created and selected.', 'hupiko' ),
			'returns_page_exists'  => __( 'The Return Request page already exists and is selected.', 'hupiko' ),
			/* translators: %d: number of settings */
			'settings_imported'    => __( '%d settings were imported. Discount rules were not touched.', 'hupiko' ),
			'shipped_email_test_sent' => __( 'Test email sent to your address.', 'hupiko' ),
		);

		$toasts     = array();
		$notice_key = isset( $_GET['hupiko_notice'] ) ? sanitize_key( wp_unslash( $_GET['hupiko_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		if ( isset( $notice_map[ $notice_key ] ) ) {
			$notice_text = $notice_map[ $notice_key ];
			if ( false !== strpos( $notice_text, '%d' ) ) {
				$notice_text = sprintf( $notice_text, absint( $_GET['hupiko_count'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
			}
			$toasts[] = array( 'type' => 'success', 'lines' => array( $notice_text ) );
		}

		$error_map = array(
			'bulk_amount_invalid'      => __( 'The discount amount must be a number greater than zero (and at most 100 for percentage coupons). No coupons were generated.', 'hupiko' ),
			'shipped_email_test_failed' => __( 'The test email could not be sent - check that the order exists and the "Order Shipped" email is enabled.', 'hupiko' ),
			'export_failed'            => __( 'The settings file could not be created.', 'hupiko' ),
			'import_no_file'           => __( 'No file was selected, or the upload did not complete.', 'hupiko' ),
			'import_too_big'           => __( 'The file is too large; a Hupiko settings file is at most 2 MB.', 'hupiko' ),
			'import_bad_file'          => __( 'This file is not a Hupiko settings export. Pick the JSON file downloaded from the "Export settings" button.', 'hupiko' ),
			'import_empty'             => __( 'The file contains no settings that can be imported. Store specific entries such as discount rules are always skipped.', 'hupiko' ),
			'import_expired'           => __( 'The import preview expired. Upload the file again.', 'hupiko' ),
			'save_incomplete'          => __( 'Nothing was saved: the form reached the server incomplete (usually the PHP max_input_vars limit). Ask your hosting provider to raise max_input_vars (for example to 5000), then save again.', 'hupiko' ),
		);
		$error_key = isset( $_GET['hupiko_error'] ) ? sanitize_key( wp_unslash( $_GET['hupiko_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		if ( isset( $error_map[ $error_key ] ) ) {
			$toasts[] = array( 'type' => 'error', 'lines' => array( $error_map[ $error_key ] ) );
		}

		$correction_key = 'hupiko_save_corrections_' . get_current_user_id();
		$corrections    = get_transient( $correction_key );
		if ( is_array( $corrections ) && $corrections ) {
			delete_transient( $correction_key );
			$lines = array();
			foreach ( $corrections as $c ) {
				if ( isset( $c['message'] ) ) {
					$lines[] = (string) $c['message'];
					continue;
				}
				$lines[] = sprintf(
					/* translators: 1: tab name, 2: field name, 3: value that was saved */
					__( 'The value in the "%2$s" field on the %1$s tab was invalid; it was saved as %3$s.', 'hupiko' ),
					isset( $c['tab'] ) ? $c['tab'] : '',
					isset( $c['title'] ) ? $c['title'] : '',
					isset( $c['saved'] ) ? $c['saved'] : ''
				);
			}
			$toasts[] = array( 'type' => 'warning', 'lines' => $lines );
		}
		$toasts       = array_merge( $toasts, self::$toasts );
		self::$toasts = array();
		$just_saved   = 'saved' === $notice_key;

		?>
		<div class="wrap woocommerce hupiko-settings">
			<div class="hupiko-header">
				<img class="hupiko-brand" src="<?php echo esc_url( HUPIKO_URL . 'assets/hupiko-logo.svg' ); ?>" alt="Hupiko">
				<h1><?php echo esc_html__( 'Settings', 'hupiko' ); ?></h1>
				<?php if ( $has_fields ) : ?>
					<?php

					?>
					<div class="hk-savebar">
						<span class="hk-savebar-status<?php echo $just_saved ? ' is-saved' : ''; ?>" id="hupiko-save-status" aria-live="polite"><?php
						if ( $just_saved ) {
							echo '<svg class="hk-savebar-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>' . esc_html__( 'Saved', 'hupiko' );
						} else {
							echo esc_html__( 'No unsaved changes', 'hupiko' );
						}
						?></span>
						<button type="submit" form="hupiko-settings-form" name="hupiko_save" value="1" class="hk-btn hk-btn--primary hupiko-save" data-clean="1" aria-describedby="hupiko-save-status" data-hk-tip="<?php echo esc_attr__( 'Save changes on all tabs', 'hupiko' ); ?>"><?php echo esc_html__( 'Save', 'hupiko' ); ?></button>
					</div>
				<?php endif; ?>
			</div>
			<hr class="wp-header-end" style="display:none;">
			<?php

			if ( class_exists( 'Hupiko_Promo' ) ) {
				Hupiko_Promo::render_profit_strip();
			}
			?>
			<div class="hupiko-shell">
				<nav class="hupiko-nav" aria-label="<?php echo esc_attr__( 'Hupiko settings', 'hupiko' ); ?>">
					<div class="hk-nav-search">
						<svg class="hk-nav-search-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
						<input type="search" id="hupiko-nav-search" class="hk-nav-search-input" autocomplete="off" spellcheck="false"
							placeholder="<?php echo esc_attr__( 'Search settings...', 'hupiko' ); ?>"
							aria-label="<?php echo esc_attr__( 'Search settings', 'hupiko' ); ?>"
							role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="hupiko-nav-search-results">
						<div class="hk-search-results" id="hupiko-nav-search-results" role="listbox" aria-label="<?php echo esc_attr__( 'Search results', 'hupiko' ); ?>" hidden></div>
					</div>
					<div class="hk-nav-list">
					<?php

					$all_tabs = self::tabs();
					$grouped  = array();
					foreach ( self::nav_groups() as $gname => $gkeys ) {
						$grouped[ $gname ] = array_intersect( $gkeys, array_keys( $all_tabs ) );
					}
					$leftover = array_diff( array_keys( $all_tabs ), array_merge( ...array_values( $grouped ) ) );
					if ( $leftover ) {
						$grouped[ array_key_last( $grouped ) ] = array_merge( end( $grouped ), $leftover );
					}
					foreach ( $grouped as $gname => $gkeys ) {
						if ( ! $gkeys ) {
							continue;
						}
						echo '<span class="hupiko-nav-group">' . esc_html( $gname ) . '</span>';
						foreach ( $gkeys as $key ) {
							printf(
								'<a href="%s" data-tab="%s" class="%s"%s>%s<span class="hk-nav-label">%s</span></a>',
								esc_url( self::tab_url( $key ) ),
								esc_attr( $key ),
								$key === $tab ? 'active' : '',
								$key === $tab ? ' aria-current="page"' : '',
								wp_kses( self::tab_icon( $key ), self::svg_allowed_html() ),
								esc_html( $all_tabs[ $key ] )
							);
						}
					}
					?>
					</div>
				</nav>
				<div class="hupiko-content">
		<?php

		$backup_get      = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- superglobal backup/restore around field providers, not read as input.
		$current_section = self::current_section();

		echo '<form method="post" action="" id="hupiko-settings-form">';
		wp_nonce_field( 'hupiko-settings' );

		echo '<input type="hidden" name="hupiko_active_tab" id="hupiko-active-tab" value="' . esc_attr( $tab ) . '">';
		echo '<input type="hidden" name="hupiko_active_section" id="hupiko-active-section" value="' . esc_attr( $current_section ) . '">';

		foreach ( self::tabs() as $tkey => $tlabel ) {
			$_GET['tab'] = $tkey;
			$tsections   = self::sections( $tkey );
			$is_active   = $tkey === $tab;
			$active_sec  = $is_active ? $current_section : ( $tsections ? array_key_first( $tsections ) : '' );

			echo '<div class="hupiko-panel" data-tab="' . esc_attr( $tkey ) . '"' . ( $is_active ? '' : ' hidden' ) . '>';

			if ( $tsections ) {
				$links = array();
				foreach ( $tsections as $skey => $slabel ) {

					$is_cur   = $skey === $active_sec;
					$links[] = sprintf(
						'<li><a href="%s" data-section="%s" class="%s"%s>%s</a></li>',
						esc_url( add_query_arg( 'section', $skey, self::tab_url( $tkey ) ) ),
						esc_attr( $skey ),
						$is_cur ? 'current' : '',
						$is_cur ? ' aria-current="page"' : '',
						esc_html( $slabel )
					);
				}

				echo '<div class="hk-tabs-bar"><ul class="hupiko-sections hk-tabs">' . wp_kses(
					implode( '', $links ),
					array(
						'li' => array(),
						'a'  => array( 'href' => true, 'data-section' => true, 'class' => true, 'aria-current' => true ),
					)
				) . '</ul></div>';
			}

			foreach ( $tsections ? array_keys( $tsections ) : array( '' ) as $skey ) {
				$_GET['section'] = $skey;
				$sfields         = self::fields( $tkey );
				echo '<div class="hupiko-sec" data-section="' . esc_attr( $skey ) . '"' . ( $skey === $active_sec ? '' : ' hidden' ) . '>';
				if ( $sfields ) {
					WC_Admin_Settings::output_fields( self::with_more_tips( $sfields ) );
				}
				echo '</div>';
			}

			echo '</div>';
		}
		$_GET = $backup_get;

		echo '<input type="hidden" name="' . esc_attr( self::SAVE_SENTINEL ) . '" value="1">';
		echo '</form>';

		foreach ( self::tabs() as $tkey => $tlabel ) {
			$_GET['tab'] = $tkey;
			$tsections   = self::sections( $tkey );
			$is_active   = $tkey === $tab;
			$active_sec  = $is_active ? $current_section : ( $tsections ? array_key_first( $tsections ) : '' );
			foreach ( $tsections ? array_keys( $tsections ) : array( '' ) as $skey ) {
				$_GET['section'] = $skey;
				ob_start();
				foreach ( self::providers( $tkey ) as $class ) {
					if ( method_exists( $class, 'settings_extra' ) ) {
						$class::settings_extra();
					}
				}
				$extra = trim( ob_get_clean() );
				if ( '' !== $extra ) {
					$show = $is_active && $skey === $active_sec;
					echo '<div class="hupiko-extras" data-tab="' . esc_attr( $tkey ) . '" data-section="' . esc_attr( $skey ) . '"' . ( $show ? '' : ' hidden' ) . '>' . $extra . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Buffered output of the modules' own settings_extra() renderers, which escape their output (forms, inline scripts); wp_kses would strip them.
				}
			}
		}
		$_GET = $backup_get;

		echo '</div></div>';

		wp_print_inline_script_tag(
			wp_json_encode( self::search_index(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/json',
				'id'   => 'hupiko-search-index',
			)
		);

		self::render_toasts( $toasts );

		echo '</div>';

		self::dependent_fields_assets();
	}

	private static function render_toasts( $toasts ) {
		if ( ! $toasts ) {
			return;
		}
		$icons = array(
			'success' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
			'error'   => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
			'warning' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
			'info'    => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
		);
		echo '<div class="hk-toasts" id="hupiko-toasts">';
		foreach ( $toasts as $toast ) {
			$type   = isset( $icons[ $toast['type'] ] ) ? $toast['type'] : 'info';
			$sticky = in_array( $type, array( 'error', 'warning' ), true );
			printf(
				'<div class="hk-toast hk-toast--%1$s" role="%2$s"%3$s>',
				esc_attr( $type ),
				$sticky ? 'alert' : 'status',
				$sticky ? '' : ' data-hk-autohide="5000"'
			);
			echo '<svg class="hk-toast-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . wp_kses( $icons[ $type ], self::svg_allowed_html() ) . '</svg>';
			echo '<div class="hk-toast-body">';
			foreach ( (array) $toast['lines'] as $line ) {
				echo '<p>' . esc_html( (string) $line ) . '</p>';
			}
			if ( ! empty( $toast['link']['url'] ) && ! empty( $toast['link']['label'] ) ) {
				printf(
					'<p><a href="%s"%s>%s</a></p>',
					esc_url( $toast['link']['url'] ),
					! empty( $toast['link']['new_tab'] ) ? ' target="_blank" rel="noopener"' : '',
					esc_html( $toast['link']['label'] )
				);
			}
			echo '</div>';
			echo '<button type="button" class="hk-toast-close" aria-label="' . esc_attr__( 'Dismiss', 'hupiko' ) . '"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>';
			echo '</div>';
		}
		echo '</div>';
	}

	private static function dependent_fields_assets() {
		$inline_vars = array(
			'__HUPIKO_JS_0__' => wp_json_encode( __( 'Unsaved changes on this tab', 'hupiko' ) ),
			'__HUPIKO_JS_1__' => wp_json_encode( __( 'Unsaved changes in this section', 'hupiko' ) ),
			'__HUPIKO_JS_2__' => wp_json_encode( __( 'No unsaved changes', 'hupiko' ) ),
			/* translators: %d: number of settings sections with unsaved changes */
			'__HUPIKO_JS_3__' => wp_json_encode( _n( '%d section changed', '%d sections changed', 1, 'hupiko' ) ),
			/* translators: %d: number of settings sections with unsaved changes */
			'__HUPIKO_JS_4__' => wp_json_encode( _n( '%d section changed', '%d sections changed', 2, 'hupiko' ) ),
			'__HUPIKO_JS_5__' => wp_json_encode( __( 'No matching settings', 'hupiko' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
			jQuery( function ( $ ) {
				function hupikoSyncDependents() {
					$( '[data-hupiko-requires]' ).each( function () {
						var ids = String( $( this ).data( 'hupikoRequires' ) ).split( /[\s,]+/ );
						var wanted = $( this ).data( 'hupikoRequiresValue' );
						wanted = ( undefined === wanted ) ? null : String( wanted ).split( /[\s,]+/ );
						var anyOn = false, found = false;
						$.each( ids, function ( _, id ) {
							if ( ! id ) { return; }
							var $c = $( '#' + id );
							if ( ! $c.length ) { return; }
							found = true;
							var chained = 'true' === $c.attr( 'aria-disabled' );
							var cOn;
							if ( $c.is( 'select' ) ) {
								var val = String( $c.val() );
								cOn = wanted ? ( -1 !== $.inArray( val, wanted ) ) : ( '' !== val && 'none' !== val );
							} else {
								cOn = $c.prop( 'checked' );
							}
							if ( cOn && ! chained ) { anyOn = true; }
						} );
						if ( ! found ) {
							return;
						}
						var off = ! anyOn;
						var $td  = $( this ).closest( 'td' );
						var $box = ( $( this ).is( 'input[type=checkbox]' ) && $td.length && $td.find( 'input[type=checkbox]' ).length > 1 )
							? $( this ).closest( 'label' )
							: $( this ).closest( '.hupiko-tier-gift, .hupiko-rule-field, tr' );
						$( this )
							.attr( 'tabindex', off ? -1 : null )
							.attr( 'aria-disabled', off ? 'true' : null );
						$box.toggleClass( 'hupiko-dependent-off', off );
					} );
				}
				$( document ).on( 'change', 'input[type=checkbox], select', hupikoSyncDependents );
				hupikoSyncDependents();

				var hupikoDirty   = false;
				var $hupikoForm   = $( '#hupiko-settings-form' );
				var $hupikoPanels = $( '.hupiko-panel' );
				var hupikoSuppressDirty = false;

				$hupikoPanels.not( '[hidden]' ).each( function () {
					$( this ).data( 'hupikoActive', String( $( this ).find( '.hupiko-sec:not([hidden])' ).first().data( 'section' ) || '' ) );
				} );

				function hupikoFixSelect2Width( $scope ) {
					$scope.find( '.select2-container' ).each( function () {
						if ( parseInt( this.style.width, 10 ) < 40 ) {
							this.style.width = '100%';
						}
					} );
				}

				function hupikoInitDeferredSelect2( $scope ) {
					if ( ! $scope || ! $scope.length ) {
						return;
					}
					var $d = $scope.find( '.hupiko-s2-deferred' );
					if ( ! $d.length ) {
						return;
					}
					$d.removeClass( 'enhanced hupiko-s2-deferred' );
					hupikoSuppressDirty = true;
					$( document.body ).trigger( 'wc-enhanced-select-init' );
					window.setTimeout( function () { hupikoSuppressDirty = false; }, 0 );
				}

				function hupikoShowPanel( tab, section ) {
					var $panel = $hupikoPanels.filter( '[data-tab="' + tab + '"]' );
					if ( ! $panel.length ) {
						return;
					}
					var $secs = $panel.find( '.hupiko-sec' );
					if ( undefined === section || null === section ) {
						section = $panel.data( 'hupikoActive' );
						if ( undefined === section ) {
							section = String( $secs.first().data( 'section' ) || '' );
						}
					}
					section = String( section );
					$hupikoPanels.each( function () { this.hidden = ( $( this ).data( 'tab' ) !== tab ); } );
					$secs.each( function () { this.hidden = ( String( $( this ).data( 'section' ) ) !== section ); } );
					$panel.data( 'hupikoActive', section );
					$panel.find( '.hupiko-sections a' ).each( function () {
						var secOn = String( $( this ).data( 'section' ) ) === section;
						$( this ).toggleClass( 'current', secOn ).attr( 'aria-current', secOn ? 'page' : null );
					} );
					$( '.hupiko-nav a[data-tab]' ).each( function () {
						var tabOn = $( this ).data( 'tab' ) === tab;
						$( this ).toggleClass( 'active', tabOn ).attr( 'aria-current', tabOn ? 'page' : null );
					} );
					$( '.hupiko-extras' ).each( function () {
						this.hidden = ! ( $( this ).data( 'tab' ) === tab && String( $( this ).data( 'section' ) ) === section );
					} );
					$( '#hupiko-active-tab' ).val( tab );
					$( '#hupiko-active-section' ).val( section );
					var $visSec = $panel.find( '.hupiko-sec:not([hidden])' );
					hupikoInitDeferredSelect2( $visSec.length ? $visSec : $panel );
					hupikoInitDeferredSelect2( $( '.hupiko-extras:not([hidden])' ) );
					hupikoFixSelect2Width( $panel );
					hupikoFixSelect2Width( $( '.hupiko-extras:not([hidden])' ) );
					hupikoSyncDependents();
					window.scrollTo( {
						top: 0,
						behavior: window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth'
					} );
					try {
						var u = new URL( window.location.href );
						u.searchParams.set( 'tab', tab );
						if ( section ) {
							u.searchParams.set( 'section', section );
						} else {
							u.searchParams.delete( 'section' );
						}
						u.searchParams.delete( 'hupiko_notice' );
						u.searchParams.delete( 'hupiko_error' );
						window.history.replaceState( null, '', u.toString() );
					} catch ( err ) {}
				}

				$( document ).on( 'click', '.hupiko-nav a[data-tab]', function ( e ) {
					if ( 1 !== e.which || e.ctrlKey || e.metaKey || e.shiftKey ) {
						return;
					}
					e.preventDefault();
					hupikoShowPanel( $( this ).data( 'tab' ) );
				} );
				$( document ).on( 'click', '.hupiko-sections a[data-section]', function ( e ) {
					if ( 1 !== e.which || e.ctrlKey || e.metaKey || e.shiftKey ) {
						return;
					}
					e.preventDefault();
					hupikoShowPanel( $( this ).closest( '.hupiko-panel' ).data( 'tab' ), $( this ).data( 'section' ) );
				} );

				var hupikoDirtyTitle    = __HUPIKO_JS_0__;
				var hupikoSecDirtyTitle = __HUPIKO_JS_1__;
				var hupikoSaveText      = {
					clean: __HUPIKO_JS_2__,
					one: __HUPIKO_JS_3__,
					many: __HUPIKO_JS_4__
				};
				var hupikoBase   = null;
				var hupikoDirtyS = {};
				var $hupikoSaveBtn    = $( 'button.hupiko-save' );
				var $hupikoSaveStatus = $( '#hupiko-save-status' );
				function hupikoSecKey( $sec ) {
					return String( $sec.closest( '.hupiko-panel' ).data( 'tab' ) ) + '/' + String( $sec.data( 'section' ) );
				}
				function hupikoSecState( $sec ) {
					var del = $sec.find( 'details.hupiko-rule.is-deleting' ).map( function () {
						return this.id || $( this ).find( 'summary' ).text();
					} ).get().join( ',' );
					return $sec.find( ':input' ).serialize() + '|' + del;
				}
				function hupikoTinySave() {
					if ( ! window.tinymce || ! window.tinymce.get ) { return; }
					$.each( window.tinymce.get() || [], function ( _, ed ) {
						if ( ed && ! ed.isHidden() && $( ed.getElement() ).closest( '#hupiko-settings-form' ).length ) {
							ed.save();
						}
					} );
				}
				function hupikoRenderDirty() {
					var count = 0, tabs = {};
					$.each( hupikoDirtyS, function ( key ) {
						count++;
						tabs[ key.split( '/' )[ 0 ] ] = true;
					} );
					hupikoDirty = count > 0;
					$( '.hupiko-nav a[data-tab]' ).each( function () {
						var on = !! tabs[ String( $( this ).data( 'tab' ) ) ];
						$( this ).toggleClass( 'hupiko-tab-dirty', on ).attr( 'data-hk-tip', on ? hupikoDirtyTitle : null );
					} );
					$( '.hupiko-sections a[data-section]' ).each( function () {
						var key = String( $( this ).closest( '.hupiko-panel' ).data( 'tab' ) ) + '/' + String( $( this ).data( 'section' ) );
						var on  = !! hupikoDirtyS[ key ];
						$( this ).toggleClass( 'hupiko-sec-dirty', on ).attr( 'data-hk-tip', on ? hupikoSecDirtyTitle : null );
					} );
					if ( $hupikoSaveBtn.length ) {
						$hupikoSaveBtn.attr( 'data-clean', hupikoDirty ? null : '1' );
						if ( hupikoDirty ) {
							$hupikoSaveStatus.removeClass( 'is-saved' ).addClass( 'is-dirty' )
								.text( ( 1 === count ? hupikoSaveText.one : hupikoSaveText.many ).replace( '%d', count ) );
						} else if ( ! $hupikoSaveStatus.hasClass( 'is-saved' ) ) {
							$hupikoSaveStatus.removeClass( 'is-dirty' ).text( hupikoSaveText.clean );
						}
					}
				}
				function hupikoMeasure( $secs ) {
					if ( ! hupikoBase ) { return; }
					hupikoTinySave();
					$secs.each( function () {
						var $sec = $( this );
						var key  = hupikoSecKey( $sec );
						if ( hupikoSecState( $sec ) !== hupikoBase[ key ] ) {
							hupikoDirtyS[ key ] = true;
						} else {
							delete hupikoDirtyS[ key ];
						}
					} );
					hupikoRenderDirty();
				}
				$( window ).on( 'load', function () {
					setTimeout( function () {
						hupikoTinySave();
						hupikoBase = {};
						$hupikoForm.find( '.hupiko-sec' ).each( function () {
							hupikoBase[ hupikoSecKey( $( this ) ) ] = hupikoSecState( $( this ) );
						} );
						$hupikoForm.on( 'change input', ':input', function () {
							if ( hupikoSuppressDirty ) { return; }
							var $sec = $( this ).closest( '.hupiko-sec' );
							if ( $sec.length ) { hupikoMeasure( $sec ); }
						} );
						$( document ).on( 'hupiko:dirty', function () { hupikoMeasure( $hupikoForm.find( '.hupiko-sec' ) ); } );
						if ( window.tinymce && window.tinymce.get ) {
							$.each( window.tinymce.get() || [], function ( _, ed ) {
								var $ta = $( ed.getElement() );
								if ( ! $ta.closest( '#hupiko-settings-form' ).length ) { return; }
								ed.on( 'change input undo redo keyup', function () { hupikoMeasure( $ta.closest( '.hupiko-sec' ) ); } );
							} );
						}
					}, 300 );
					if ( $hupikoSaveStatus.hasClass( 'is-saved' ) ) {
						setTimeout( function () {
							$hupikoSaveStatus.removeClass( 'is-saved' );
							hupikoRenderDirty();
						}, 3000 );
					}
				} );
				$hupikoForm.on( 'submit', function () {
					hupikoDirty  = false;
					hupikoDirtyS = {};
					$( '.hupiko-nav a.hupiko-tab-dirty' ).removeClass( 'hupiko-tab-dirty' ).removeAttr( 'title' );
				} );
				var hupikoInvalidBusy = false;
				var hupikoReporting   = false;
				if ( $hupikoForm.length ) {
					$hupikoForm[ 0 ].addEventListener( 'invalid', function ( e ) {
						if ( hupikoReporting ) {
							return;
						}
						e.preventDefault();
						if ( hupikoInvalidBusy ) {
							return;
						}
						hupikoInvalidBusy = true;
						var el     = e.target;
						var $el    = $( el );
						var $panel = $el.closest( '.hupiko-panel' );
						var $sec   = $el.closest( '.hupiko-sec' );
						if ( $panel.length && ( $panel[ 0 ].hidden || ( $sec.length && $sec[ 0 ].hidden ) ) ) {
							hupikoShowPanel( $panel.data( 'tab' ), $sec.length ? String( $sec.data( 'section' ) ) : undefined );
						}
						$el.parents( 'details' ).attr( 'open', '' );
						window.setTimeout( function () {
							hupikoInvalidBusy = false;
							if ( el.getClientRects().length ) {
								hupikoReporting = true;
								el.focus();
								el.reportValidity();
								hupikoReporting = false;
								return;
							}
							var btn = document.querySelector( 'button.hupiko-save' );
							if ( el.hasAttribute( 'data-hupiko-unblocked' ) ) {
								$hupikoForm[ 0 ].noValidate = true;
							} else {
								el.setAttribute( 'data-hupiko-unblocked', '1' );
								[ 'required', 'min', 'max', 'minlength', 'maxlength', 'pattern', 'step' ].forEach( function ( a ) { el.removeAttribute( a ); } );
							}
							if ( $hupikoForm[ 0 ].requestSubmit && btn ) {
								$hupikoForm[ 0 ].requestSubmit( btn );
							} else if ( btn ) {
								btn.click();
							}
						}, 350 );
					}, true );
				}
				function hupikoRevealTarget( id ) {
					var el = id ? document.getElementById( id ) : null;
					if ( ! el || ! $( el ).closest( '.hupiko-content' ).length ) {
						return false;
					}
					var $el    = $( el );
					var $box   = $el.closest( '.hupiko-sec, .hupiko-extras' );
					var $panel = $el.closest( '.hupiko-panel' );
					var tab    = $panel.length ? $panel.data( 'tab' ) : $box.data( 'tab' );
					if ( $box.length && $box[ 0 ].hidden ) {
						hupikoShowPanel( tab, String( $box.data( 'section' ) ) );
					} else if ( $panel.length && $panel[ 0 ].hidden ) {
						hupikoShowPanel( tab );
					}
					$el.parents( 'details' ).attr( 'open', '' );
					if ( 'DETAILS' === el.tagName ) {
						el.setAttribute( 'open', '' );
					}
					hupikoInitDeferredSelect2( $box );
					hupikoFixSelect2Width( $box );
					hupikoSyncDependents();
					var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
					window.setTimeout( function () {
						var spot = 'DETAILS' === el.tagName || 'FORM' === el.tagName ? el : ( $el.closest( 'tr' )[ 0 ] || el );
						spot.scrollIntoView( { block: 'start', behavior: reduce ? 'auto' : 'smooth' } );
						$( spot ).addClass( 'is-target' );
						window.setTimeout( function () { $( spot ).removeClass( 'is-target' ); }, 2200 );
						var focus = null;
						if ( 'DETAILS' === el.tagName ) {
							focus = el.classList.contains( 'hupiko-rule-new' )
								? el.querySelector( '.hupiko-rule-body input[type=text], .hupiko-rule-body input[type=number]' )
								: el.querySelector( 'summary' );
						}
						if ( focus ) {
							try { focus.focus( { preventScroll: true } ); } catch ( err ) { focus.focus(); }
						}
					}, 90 );
					return true;
				}
				window.hupikoRevealTarget = hupikoRevealTarget;
				$( document ).on( 'click', 'a[data-hupiko-target]', function ( e ) {
					if ( 1 !== e.which || e.ctrlKey || e.metaKey || e.shiftKey ) {
						return;
					}
					var href = this.getAttribute( 'href' ) || '';
					var dest;
					try { dest = new URL( href, window.location.href ); } catch ( err ) { return; }
					var tab = dest.searchParams.get( 'tab' );
					if ( dest.pathname !== window.location.pathname || ! tab || ! $hupikoPanels.filter( '[data-tab="' + tab + '"]' ).length ) {
						return;
					}
					e.preventDefault();
					hupikoShowPanel( tab, dest.searchParams.get( 'section' ) || undefined );
					hupikoRevealTarget( this.getAttribute( 'data-hupiko-target' ) );
					try { window.history.replaceState( null, '', dest.toString() ); } catch ( err ) {}
				} );

				var HUPIKO_FOLD_KEY = 'hupikoOpenFolds';
				$hupikoForm.on( 'submit', function () {
					var open = [];
					$( 'details.hupiko-fold[open]' ).each( function () { open.push( this.id ); } );
					try { sessionStorage.setItem( HUPIKO_FOLD_KEY, JSON.stringify( open ) ); } catch ( err ) {}
				} );
				( function () {
					var saved = [];
					try {
						saved = JSON.parse( sessionStorage.getItem( HUPIKO_FOLD_KEY ) || '[]' );
						sessionStorage.removeItem( HUPIKO_FOLD_KEY );
					} catch ( err ) {}
					$.each( saved, function ( _, id ) {
						var d = document.getElementById( id );
						if ( d ) { d.setAttribute( 'open', '' ); }
					} );
					$( 'details.hupiko-fold' ).each( function () {
						this.addEventListener( 'toggle', function () {
							if ( this.open ) {
								hupikoInitDeferredSelect2( $( this ) );
								hupikoFixSelect2Width( $( this ) );
							}
						} );
					} );
				} )();
				if ( window.location.hash.length > 1 ) {
					var hupikoHashId = '';
					try { hupikoHashId = decodeURIComponent( window.location.hash.slice( 1 ) ); } catch ( err ) {}
					if ( hupikoHashId ) {
						window.setTimeout( function () { hupikoRevealTarget( hupikoHashId ); }, 150 );
					}
				}

				window.addEventListener( 'beforeunload', function ( e ) {
					if ( ! hupikoDirty ) {
						return;
					}
					e.preventDefault();
					e.returnValue = '';
				} );

				var $strip = $( '.hupiko-panel:not([hidden]) .hupiko-sections' );
				var $cur   = $strip.find( 'a.current' );
				if ( $cur.length && $strip[ 0 ].scrollWidth > $strip[ 0 ].clientWidth ) {
					$strip[ 0 ].scrollLeft = $cur[ 0 ].offsetLeft - 12;
				}

				function hupikoSyncRadioFields() {
					var cur = $( 'input[name="hupiko_shipping_provider"]:checked' ).val();
					$( '[data-hupiko-show-when-provider]' ).each( function () {
						$( this ).closest( 'tr' ).toggle( $( this ).data( 'hupikoShowWhenProvider' ) === cur );
					} );
				}
				$( document ).on( 'change', 'input[name="hupiko_shipping_provider"]', hupikoSyncRadioFields );
				hupikoSyncRadioFields();

				( function () {
					var $input = $( '#hupiko-nav-search' );
					var $list  = $( '#hupiko-nav-search-results' );
					if ( ! $input.length ) { return; }
					var index = [];
					try { index = JSON.parse( document.getElementById( 'hupiko-search-index' ).textContent || '[]' ); } catch ( err ) {}
					var noResult = __HUPIKO_JS_5__;
					var kindRank = { tab: 0, section: 1, tool: 2, heading: 3, field: 4 };
					var results  = [];
					var active   = -1;
					function fold( s ) {
						return String( s ).toLocaleLowerCase( 'tr' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /ı/g, 'i' );
					}
					$.each( index, function ( _, it ) { it.f = fold( it.l ); it.fp = fold( it.p ); } );
					function close() {
						$list.prop( 'hidden', true ).empty();
						$input.attr( 'aria-expanded', 'false' ).removeAttr( 'aria-activedescendant' );
						results = [];
						active  = -1;
					}
					function setActive( i ) {
						var $opts = $list.children( '[role=option]' );
						if ( ! $opts.length ) { return; }
						active = ( i + $opts.length ) % $opts.length;
						$opts.attr( 'aria-selected', 'false' ).removeClass( 'is-active' );
						var $a = $opts.eq( active ).attr( 'aria-selected', 'true' ).addClass( 'is-active' );
						$input.attr( 'aria-activedescendant', $a.attr( 'id' ) );
						$a[ 0 ].scrollIntoView( { block: 'nearest' } );
					}
					function render() {
						var q = $.trim( fold( $input.val() ) );
						if ( ! q ) { close(); return; }
						var words = q.split( /\s+/ );
						results = [];
						$.each( index, function ( _, it ) {
							var hay = it.f + ' ' + it.fp;
							for ( var w = 0; w < words.length; w++ ) {
								if ( -1 === hay.indexOf( words[ w ] ) ) { return; }
							}
							var score = 0 === it.f.indexOf( q ) ? 0 : ( -1 !== it.f.indexOf( q ) ? 1 : 2 );
							results.push( { it: it, score: score * 10 + ( kindRank[ it.k ] || 0 ) } );
						} );
						results.sort( function ( a, b ) { return a.score - b.score; } );
						results = results.slice( 0, 12 );
						$list.empty();
						if ( ! results.length ) {
							$list.append( $( '<div class="hk-search-empty">' ).text( noResult ) );
						}
						$.each( results, function ( i, r ) {
							var $o = $( '<div role="option" class="hk-search-option" aria-selected="false">' ).attr( 'id', 'hupiko-search-opt-' + i ).attr( 'data-i', i );
							$o.append( $( '<span class="hk-search-label">' ).text( r.it.l ) );
							if ( r.it.p ) { $o.append( $( '<span class="hk-search-path">' ).text( r.it.p ) ); }
							$list.append( $o );
						} );
						$list.prop( 'hidden', false );
						$input.attr( 'aria-expanded', 'true' );
						active = -1;
						if ( results.length ) { setActive( 0 ); }
					}
					function choose( i ) {
						var r = results[ i ];
						if ( ! r ) { return; }
						var it = r.it;
						$input.val( '' );
						close();
						hupikoShowPanel( it.t, it.s || undefined );
						var el = it.id ? document.getElementById( it.id ) : null;
						if ( ! el && it.id ) {
							var $alt = $hupikoForm.find( '[name="' + it.id + '"], [name^="' + it.id + '["]' ).first();
							if ( $alt.length ) {
								$alt.parents( 'details' ).attr( 'open', '' );
								var spot = $alt.closest( 'tr' )[ 0 ] || $alt[ 0 ];
								window.setTimeout( function () {
									spot.scrollIntoView( { block: 'start' } );
									$( spot ).addClass( 'is-target' );
									window.setTimeout( function () { $( spot ).removeClass( 'is-target' ); }, 2200 );
								}, 90 );
								return;
							}
						}
						if ( el && hupikoRevealTarget( it.id ) ) {
							if ( $( el ).is( ':input' ) ) {
								window.setTimeout( function () {
									if ( el.getClientRects().length ) {
										try { el.focus( { preventScroll: true } ); } catch ( err ) { el.focus(); }
									}
								}, 140 );
							}
							return;
						}
						if ( 'heading' === it.k ) {
							var $h = $hupikoPanels.filter( '[data-tab="' + it.t + '"]' ).find( '.hupiko-sec:not([hidden]) h2' ).filter( function () {
								return $.trim( $( this ).text() ) === it.l;
							} ).first();
							if ( $h.length ) {
								window.setTimeout( function () { $h[ 0 ].scrollIntoView( { block: 'start' } ); }, 90 );
							}
						}
					}
					$input.on( 'input', render );
					$input.on( 'keydown', function ( e ) {
						if ( 'ArrowDown' === e.key ) { e.preventDefault(); if ( $list.prop( 'hidden' ) ) { render(); } else { setActive( active + 1 ); } }
						else if ( 'ArrowUp' === e.key ) { e.preventDefault(); setActive( active - 1 ); }
						else if ( 'Enter' === e.key ) { e.preventDefault(); choose( active < 0 ? 0 : active ); }
						else if ( 'Escape' === e.key ) { if ( $input.val() ) { e.preventDefault(); $input.val( '' ); } close(); }
					} );
					$list.on( 'mousedown', '[role=option]', function ( e ) {
						e.preventDefault();
						choose( parseInt( $( this ).attr( 'data-i' ), 10 ) );
					} );
					$input.on( 'blur', function () { window.setTimeout( close, 120 ); } );
				} )();

				( function () {
					var $toasts = $( '#hupiko-toasts .hk-toast' );
					if ( ! $toasts.length ) { return; }
					function dismiss( $t ) {
						$t.addClass( 'is-leaving' );
						window.setTimeout( function () {
							$t.remove();
							if ( ! $( '#hupiko-toasts .hk-toast' ).length ) { $( '#hupiko-toasts' ).remove(); }
						}, 200 );
					}
					$toasts.each( function () {
						var $t   = $( this );
						var body = $t.find( '.hk-toast-body' )[ 0 ];
						var html = body.innerHTML;
						body.innerHTML = '';
						window.setTimeout( function () { body.innerHTML = html; }, 120 );
						var ms = parseInt( $t.attr( 'data-hk-autohide' ), 10 );
						if ( ms > 0 ) {
							var timer = window.setTimeout( function () { dismiss( $t ); }, ms );
							$t.on( 'mouseenter focusin', function () { window.clearTimeout( timer ); } );
							$t.on( 'mouseleave focusout', function () {
								window.clearTimeout( timer );
								timer = window.setTimeout( function () { dismiss( $t ); }, 2000 );
							} );
						}
					} );
					$( document ).on( 'click', '.hk-toast-close', function () { dismiss( $( this ).closest( '.hk-toast' ) ); } );
					try {
						var u = new URL( window.location.href );
						if ( u.searchParams.has( 'hupiko_notice' ) || u.searchParams.has( 'hupiko_error' ) ) {
							u.searchParams.delete( 'hupiko_notice' );
							u.searchParams.delete( 'hupiko_error' );
							u.searchParams.delete( 'hupiko_count' );
							window.history.replaceState( null, '', u.toString() );
						}
					} catch ( err ) {}
				} )();
			} );
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}
}
