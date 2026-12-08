<?php
/**
 * The admin page (WooCommerce, Stock as of), its forms and the product cost field.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Viewing the report needs "view_woocommerce_reports" (shop managers and administrators);
 * changing settings and starting a check need "manage_woocommerce". Every form that changes
 * something posts to admin-post.php with a nonce.
 */
class StockAsOf_Admin {

	const PAGE      = 'stockasof';
	const PER_PAGE  = 50;
	const HIDE_PRO  = 'stockasof_hide_pro';
	const PRO_URL   = 'https://stockasof.tenhatch.com/#pro';
	const HOOK_NAME = 'woocommerce_page_stockasof';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_stockasof_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_stockasof_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_stockasof_check_now', array( __CLASS__, 'handle_check_now' ) );
		add_action( 'admin_post_stockasof_hide_pro', array( __CLASS__, 'handle_hide_pro' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STOCKASOF_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'product_cost_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product_cost' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'variation_cost_field' ), 20, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'save_variation_cost' ), 10, 2 );
	}

	/**
	 * Adds WooCommerce, Stock as of.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Stock as of', 'stockasof' ),
			__( 'Stock as of', 'stockasof' ),
			'view_woocommerce_reports',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * The page's stylesheet, on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( $hook_suffix ) {
		if ( self::HOOK_NAME !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'stockasof-admin', plugins_url( 'assets/admin.css', STOCKASOF_FILE ), array(), STOCKASOF_VERSION );
	}

	/**
	 * "Report" and "Settings" links on the Plugins page.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'stockasof' ) . '</a>',
			'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Report', 'stockasof' ) . '</a>'
		);
		return $links;
	}

	/**
	 * The page's address with query arguments.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The tabs: Report and Settings, and any an add-on adds.
	 *
	 * @return array Tab key => array( label, capability ).
	 */
	public static function tabs() {
		$tabs = array(
			'report'   => array( __( 'Report', 'stockasof' ), 'view_woocommerce_reports' ),
			'settings' => array( __( 'Settings', 'stockasof' ), 'manage_woocommerce' ),
		);
		/**
		 * Filters the page's tabs. Each is key => array( label, capability ); an add-on renders
		 * its own tab on the action "stockasof_admin_tab_{key}".
		 *
		 * @param array $tabs Tabs.
		 */
		$tabs = apply_filters( 'stockasof_admin_tabs', $tabs );
		$out  = array();
		foreach ( $tabs as $key => $tab ) {
			if ( is_array( $tab ) && 2 === count( $tab ) && current_user_can( $tab[1] ) ) {
				$out[ sanitize_key( $key ) ] = $tab;
			}
		}
		return $out;
	}

	/**
	 * Renders the page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'view_woocommerce_reports' ) ) {
			wp_die( esc_html__( 'You do not have permission to see this page.', 'stockasof' ) );
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a tab only reads.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'report';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'report';
		}
		echo '<div class="wrap stockasof">';
		echo '<h1>' . esc_html__( 'Stock as of', 'stockasof' ) . '</h1>';
		self::render_tabs( $tabs, $tab );
		self::render_messages();
		if ( 'report' === $tab ) {
			$model = self::report_model( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the report's filters only read; report_model() unslashes, sanitizes and validates each value it uses.
			include STOCKASOF_DIR . 'views/report.php';
		} elseif ( 'settings' === $tab ) {
			$model = self::settings_model();
			include STOCKASOF_DIR . 'views/settings.php';
		} else {
			/**
			 * Renders an add-on's tab.
			 */
			do_action( 'stockasof_admin_tab_' . $tab );
		}
		echo '</div>';
	}

	/**
	 * The tab links.
	 *
	 * @param array  $tabs    Tabs.
	 * @param string $current Current tab.
	 */
	public static function render_tabs( array $tabs, $current ) {
		echo '<nav class="nav-tab-wrapper wp-clearfix" aria-label="' . esc_attr__( 'Stock as of sections', 'stockasof' ) . '">';
		foreach ( $tabs as $key => $tab ) {
			$active = ( $key === $current );
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( array( 'tab' => $key ) ) ),
				$active ? ' nav-tab-active' : '',
				$active ? ' aria-current="page"' : '',
				esc_html( $tab[0] )
			);
		}
		echo '</nav>';
	}

	/**
	 * The message after a form, from a fixed list.
	 */
	public static function render_messages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message code from a fixed list, only displayed.
		$code     = isset( $_GET['stockasof_msg'] ) ? sanitize_key( wp_unslash( $_GET['stockasof_msg'] ) ) : '';
		$messages = array(
			'saved'  => array( 'success', __( 'Settings saved.', 'stockasof' ) ),
			'check'  => array( 'success', __( 'A check of every product has started. It runs in the background; this page shows when it finished.', 'stockasof' ) ),
			'busy'   => array( 'info', __( 'A check is already running. It runs in the background; this page shows when it finished.', 'stockasof' ) ),
			'hidden' => array( 'success', __( 'Hidden. It will not be shown to you again.', 'stockasof' ) ),
		);
		/**
		 * Filters the messages shown after a form; add-ons add their own codes.
		 *
		 * @param array $messages code => array( type, text ).
		 */
		$messages = apply_filters( 'stockasof_admin_messages', $messages );
		if ( 'invalid' === $code ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- field names from a fixed list, only displayed.
			$fields = isset( $_GET['stockasof_fields'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_GET['stockasof_fields'] ) ) ) : array();
			$names  = array(
				'check_time'    => __( 'Daily check at', 'stockasof' ),
				'keep_years'    => __( 'Keep history for', 'stockasof' ),
				'cost_meta_key' => __( 'Your own cost field', 'stockasof' ),
			);
			$bad    = array();
			foreach ( $fields as $field ) {
				if ( isset( $names[ $field ] ) ) {
					$bad[] = $names[ $field ];
				}
			}
			/* translators: %s: names of settings, separated by commas. */
			$text = sprintf( __( 'Not saved, because these values were not valid: %s. The other settings were saved.', 'stockasof' ), implode( ', ', $bad ) );
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $text ) . '</p></div>';
			return;
		}
		if ( isset( $messages[ $code ] ) ) {
			printf(
				'<div class="notice notice-%1$s inline" role="status"><p>%2$s</p></div>',
				esc_attr( $messages[ $code ][0] ),
				esc_html( $messages[ $code ][1] )
			);
		}
	}

	/**
	 * Everything the report view needs.
	 *
	 * @param array    $query The page's query arguments (unslashed here).
	 * @param int|null $now   Unix time (tests).
	 * @return array
	 */
	public static function report_model( array $query, $now = null ) {
		$query   = wp_unslash( $query );
		$today   = StockAsOf_Report::today( $now );
		$day     = isset( $query['date'] ) ? sanitize_text_field( (string) $query['date'] ) : '';
		$invalid = ( '' !== $day && ! StockAsOf_Dates::is_ymd( $day ) );
		if ( '' === $day || $invalid ) {
			$day = $today;
		}
		$search  = isset( $query['s'] ) ? sanitize_text_field( (string) $query['s'] ) : '';
		$no_cost = ! empty( $query['nocost'] );
		$orderby = isset( $query['orderby'] ) && in_array( $query['orderby'], array( 'name', 'qty', 'value' ), true ) ? $query['orderby'] : 'name';
		$order   = isset( $query['order'] ) && 'desc' === $query['order'] ? 'desc' : 'asc';
		$paged   = isset( $query['paged'] ) ? max( 1, absint( $query['paged'] ) ) : 1;

		$result = StockAsOf_Report::for_day( $day, $now );
		$rows   = StockAsOf_Valuation::filter( $result['rows'], $search, $no_cost );
		$rows   = StockAsOf_Valuation::sort( $rows, $orderby, $order );
		$page   = StockAsOf_Valuation::page( $rows, $paged, self::PER_PAGE );

		$quick = array();
		foreach ( StockAsOf_Dates::month_ends_before( $today, 3 ) as $end ) {
			$quick[] = $end;
		}
		return array(
			'day'           => $day,
			'invalid'       => $invalid,
			'today'         => $today,
			'search'        => $search,
			'no_cost'       => $no_cost,
			'orderby'       => $orderby,
			'order'         => $order,
			'result'        => $result,
			'page'          => $page,
			'filtered'      => count( $rows ),
			'quick'         => $quick,
			'estimate_days' => StockAsOf_Report::estimate_days(),
			'tz_label'      => self::timezone_label(),
			/**
			 * Filters whether the report mentions StockAsOf Pro (on days before recording began);
			 * Pro turns it off.
			 *
			 * @param bool $show Show it.
			 */
			'show_pro'      => (bool) apply_filters( 'stockasof_show_pro_line', true ) && ! get_user_meta( get_current_user_id(), self::HIDE_PRO, true ),
			'started_at'    => StockAsOf_Installer::started_at(),
		);
	}

	/**
	 * Everything the settings view needs.
	 *
	 * @return array
	 */
	public static function settings_model() {
		$settings = StockAsOf_Settings::get();
		$keys     = array_values( StockAsOf_Costs::PLUGIN_KEYS );
		if ( '' !== $settings['cost_meta_key'] ) {
			$keys[] = $settings['cost_meta_key'];
		}
		return array(
			'settings'     => $settings,
			'core_enabled' => StockAsOf_Costs::core_enabled(),
			'meta_counts'  => self::meta_counts( $keys ),
			'started_at'   => StockAsOf_Installer::started_at(),
			'last'         => StockAsOf_Checker::last(),
			'running'      => StockAsOf_Checker::current(),
			'next'         => StockAsOf_Scheduler::next_daily(),
			'rows'         => StockAsOf_Store::count_rows(),
			'tz_label'     => self::timezone_label(),
		);
	}

	/**
	 * How many products have a value in each of these fields.
	 *
	 * @param string[] $keys Field names.
	 * @return array key => count.
	 */
	public static function meta_counts( array $keys ) {
		global $wpdb;
		$keys = array_values( array_unique( array_filter( $keys, array( 'StockAsOf_Cost_Picker', 'valid_meta_key' ) ) ) );
		$out  = array_fill_keys( $keys, 0 );
		if ( empty( $keys ) ) {
			return $out;
		}
		$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.SlowDBQuery -- $in is only %s placeholders; a count shown on the settings page.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, COUNT(*) AS n FROM %i WHERE meta_key IN ({$in}) AND meta_value <> '' GROUP BY meta_key",
				array_merge( array( $wpdb->postmeta ), $keys )
			),
			ARRAY_A
		);
		// phpcs:enable
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ $row['meta_key'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * The store's time zone in words: "Europe/Berlin" or "UTC+2".
	 *
	 * @return string
	 */
	public static function timezone_label() {
		return wp_timezone_string();
	}

	/**
	 * A store day in the site's date format.
	 *
	 * @param string $day YYYY-MM-DD.
	 * @return string
	 */
	public static function day_label( $day ) {
		$noon = new DateTime( $day . ' 12:00:00', wp_timezone() );
		return wp_date( get_option( 'date_format' ), (int) $noon->format( 'U' ) );
	}

	/**
	 * A UTC time in the site's date and time format.
	 *
	 * @param string $utc UTC "Y-m-d H:i:s".
	 * @return string
	 */
	public static function time_label( $utc ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), StockAsOf_Dates::utc_ts( $utc ) );
	}

	/**
	 * Money in the store's currency (HTML from WooCommerce).
	 *
	 * @param float|null $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return null === $amount ? '' : wc_price( (float) $amount );
	}

	/**
	 * A quantity for people: 1,234 or 2.5.
	 *
	 * @param mixed $qty Quantity.
	 * @return string
	 */
	public static function qty( $qty ) {
		$plain    = StockAsOf_Valuation::plain_qty( $qty );
		$decimals = false === strpos( $plain, '.' ) ? 0 : strlen( substr( $plain, strpos( $plain, '.' ) + 1 ) );
		return number_format_i18n( (float) $qty, $decimals );
	}

	/**
	 * Downloads the CSV for a day.
	 */
	public static function handle_export() {
		if ( ! current_user_can( 'view_woocommerce_reports' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this.', 'stockasof' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'stockasof_export', 'stockasof_export_nonce' );
		$day = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		if ( ! StockAsOf_Dates::is_ymd( $day ) ) {
			wp_die( esc_html__( 'That date is not valid.', 'stockasof' ), '', array( 'response' => 400 ) );
		}
		$result = StockAsOf_Report::for_day( $day );
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . StockAsOf_Csv::file_name( $day ) . '"' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		self::output_lines( StockAsOf_Report::csv_lines( $result ) );
		self::stop();
	}

	/**
	 * Writes CSV lines to the response, with a byte-order mark so spreadsheets read UTF-8.
	 *
	 * @param string[] $lines Lines.
	 */
	public static function output_lines( array $lines ) {
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the byte-order mark of a CSV file.
		foreach ( $lines as $line ) {
			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV line built by StockAsOf_Csv, not HTML.
		}
	}

	/**
	 * Saves the settings.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'stockasof' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'stockasof_save_settings', 'stockasof_save_settings_nonce' );
		$before = StockAsOf_Settings::get();
		$input  = array();
		foreach ( array( 'check_time', 'keep_years', 'cost_meta_key' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$input[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		$clean    = StockAsOf_Settings::sanitize( $input );
		$settings = $clean['settings'];
		foreach ( $clean['errors'] as $field ) {
			$settings[ $field ] = $before[ $field ]; // An invalid value keeps the one saved before.
		}
		StockAsOf_Settings::save( $settings );
		if ( $settings['check_time'] !== $before['check_time'] ) {
			StockAsOf_Scheduler::reschedule();
		}
		$args = empty( $clean['errors'] )
			? array(
				'tab'           => 'settings',
				'stockasof_msg' => 'saved',
			)
			: array(
				'tab'              => 'settings',
				'stockasof_msg'    => 'invalid',
				'stockasof_fields' => implode( ',', $clean['errors'] ),
			);
		wp_safe_redirect( self::url( $args ) );
		self::stop();
	}

	/**
	 * Starts a check of every product now.
	 */
	public static function handle_check_now() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'stockasof' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'stockasof_check_now', 'stockasof_check_now_nonce' );
		$run = StockAsOf_Checker::start( 'check' );
		wp_safe_redirect(
			self::url(
				array(
					'tab'           => 'settings',
					'stockasof_msg' => null === $run ? 'busy' : 'check',
				)
			)
		);
		self::stop();
	}

	/**
	 * Hides the line about StockAsOf Pro for this user.
	 */
	public static function handle_hide_pro() {
		if ( ! current_user_can( 'view_woocommerce_reports' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'stockasof' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'stockasof_hide_pro', 'stockasof_hide_pro_nonce' );
		update_user_meta( get_current_user_id(), self::HIDE_PRO, 1 );
		wp_safe_redirect( self::url( array( 'stockasof_msg' => 'hidden' ) ) );
		self::stop();
	}

	/**
	 * StockAsOf's cost field on a product's Inventory tab (only while WooCommerce's own cost field is off).
	 */
	public static function product_cost_field() {
		global $product_object;
		if ( StockAsOf_Costs::core_enabled() || ! is_object( $product_object ) ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'          => StockAsOf_Costs::OWN_KEY,
				/* translators: %s: currency symbol. */
				'label'       => sprintf( __( 'Cost for stock value (%s)', 'stockasof' ), get_woocommerce_currency_symbol() ),
				'desc_tip'    => true,
				'description' => __( 'What one unit cost you. StockAsOf values your stock with it when no other cost is set.', 'stockasof' ),
				'data_type'   => 'price',
				'value'       => $product_object->get_meta( StockAsOf_Costs::OWN_KEY, true ),
			)
		);
		echo '</div>';
	}

	/**
	 * Saves the product's cost field. WooCommerce checks its own nonce before this runs; it is checked again here.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product_cost( $product ) {
		if ( ! current_user_can( 'edit_products' ) || ! self::product_nonce_ok() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in product_nonce_ok().
		if ( ! isset( $_POST[ StockAsOf_Costs::OWN_KEY ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in product_nonce_ok().
		$value = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ StockAsOf_Costs::OWN_KEY ] ) ) );
		self::set_cost_meta( $product, $value );
	}

	/**
	 * StockAsOf's cost field on each variation (only while WooCommerce's own cost field is off).
	 *
	 * @param int     $loop           Variation index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post.
	 */
	public static function variation_cost_field( $loop, $variation_data, $variation ) {
		if ( StockAsOf_Costs::core_enabled() || ! is_object( $variation ) ) {
			return;
		}
		woocommerce_wp_text_input(
			array(
				'id'            => StockAsOf_Costs::OWN_KEY . '_' . (int) $loop,
				'name'          => StockAsOf_Costs::OWN_KEY . '[' . (int) $loop . ']',
				/* translators: %s: currency symbol. */
				'label'         => sprintf( __( 'Cost for stock value (%s)', 'stockasof' ), get_woocommerce_currency_symbol() ),
				'desc_tip'      => true,
				'description'   => __( 'What one unit cost you. Leave empty to use the parent product\'s cost.', 'stockasof' ),
				'data_type'     => 'price',
				'wrapper_class' => 'form-row form-row-full',
				'value'         => get_post_meta( (int) $variation->ID, StockAsOf_Costs::OWN_KEY, true ),
			)
		);
	}

	/**
	 * Saves a variation's cost field.
	 *
	 * @param WC_Product_Variation $variation Variation being saved.
	 * @param int                  $i         Its index in the form.
	 */
	public static function save_variation_cost( $variation, $i ) {
		if ( ! current_user_can( 'edit_products' ) || ! self::product_nonce_ok() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in product_nonce_ok().
		if ( ! isset( $_POST[ StockAsOf_Costs::OWN_KEY ] ) || ! is_array( $_POST[ StockAsOf_Costs::OWN_KEY ] ) || ! isset( $_POST[ StockAsOf_Costs::OWN_KEY ][ $i ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in product_nonce_ok().
		$value = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ StockAsOf_Costs::OWN_KEY ][ $i ] ) ) );
		self::set_cost_meta( $variation, $value );
	}

	/**
	 * Sets or clears the cost field on a product (WooCommerce saves the product afterwards).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $value   Decimal, or empty to clear.
	 */
	private static function set_cost_meta( $product, $value ) {
		$cost = StockAsOf_Cost_Picker::number( $value );
		if ( null === $cost || $cost <= 0 ) {
			$product->delete_meta_data( StockAsOf_Costs::OWN_KEY );
		} else {
			$product->update_meta_data( StockAsOf_Costs::OWN_KEY, wc_format_decimal( $cost ) );
		}
	}

	/**
	 * Ends a form request after its redirect or download. (The plugin's tests define
	 * STOCKASOF_TESTS, so a handler returns there instead of ending the test run.)
	 */
	private static function stop() {
		if ( defined( 'STOCKASOF_TESTS' ) ) {
			return;
		}
		exit;
	}

	/**
	 * Whether the request carries WooCommerce's product form nonce or its save-variations nonce.
	 *
	 * @return bool
	 */
	private static function product_nonce_ok() {
		if ( isset( $_POST['woocommerce_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return true;
		}
		return isset( $_POST['security'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'save-variations' );
	}
}
