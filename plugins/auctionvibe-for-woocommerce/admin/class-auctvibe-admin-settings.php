<?php
namespace Auctvibe\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Admin_Settings {


	public function add_plugin_admin_menu() {
		add_submenu_page(
			'auctionvibe-for-woocommerce',
			__( 'AuctionVibe Settings', 'auctionvibe-for-woocommerce' ),
			__( 'Settings', 'auctionvibe-for-woocommerce' ),
			'manage_options',
			'auctvibe-settings',
			array( $this, 'display_plugin_settings_page' )
		);
	}

	public function register_settings() {
		// General Defaults
		register_setting( 'auctvibe_settings_defaults', 'auctvibe_default_start_price', 'floatval' );
		register_setting( 'auctvibe_settings_defaults', 'auctvibe_default_bid_increment', 'floatval' );
		register_setting( 'auctvibe_settings_defaults', 'auctvibe_default_duration', 'absint' );

		// System
		register_setting( 'auctvibe_settings_system', 'auctvibe_enable_ajax_bidding', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_system', 'auctvibe_countdown_format', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_system', 'auctvibe_show_badges', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_system', 'auctvibe_show_timer_single', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_system', 'auctvibe_show_timer_listing', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_system', 'auctvibe_enable_auto_order', 'sanitize_text_field' );

		// Bidding Rules
		register_setting( 'auctvibe_settings_rules', 'auctvibe_enable_bid_confirmation', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_rules', 'auctvibe_allow_admin_bidding', 'sanitize_text_field' );

		// Strings
		register_setting( 'auctvibe_settings_strings', 'auctvibe_string_bid_now', 'sanitize_text_field' );
		register_setting( 'auctvibe_settings_strings', 'auctvibe_string_auction_ended', 'sanitize_text_field' );

		// Colors
		register_setting( 'auctvibe_settings_colors', 'auctvibe_color_primary', 'sanitize_hex_color' );
		register_setting( 'auctvibe_settings_colors', 'auctvibe_color_accent', 'sanitize_hex_color' );
		register_setting( 'auctvibe_settings_colors', 'auctvibe_color_success', 'sanitize_hex_color' );
		register_setting( 'auctvibe_settings_colors', 'auctvibe_color_danger', 'sanitize_hex_color' );

		// Sections
		add_settings_section( 'auctvibe_defaults_section', __( 'Global Auction Defaults', 'auctionvibe-for-woocommerce' ), null, 'auctvibe_settings_defaults' );
		add_settings_section( 'auctvibe_system_section', __( 'Display & Performance', 'auctionvibe-for-woocommerce' ), null, 'auctvibe_settings_system' );
		add_settings_section( 'auctvibe_rules_section', __( 'Bidding Controls & Restrictions', 'auctionvibe-for-woocommerce' ), null, 'auctvibe_settings_rules' );
		add_settings_section( 'auctvibe_strings_section', __( 'String Customization', 'auctionvibe-for-woocommerce' ), null, 'auctvibe_settings_strings' );
		add_settings_section( 'auctvibe_colors_section', __( 'Appearance', 'auctionvibe-for-woocommerce' ), null, 'auctvibe_settings_colors' );

		// Fields: Defaults
		add_settings_field(
			'auctvibe_default_start_price',
			__( 'Default Starting Price', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_number_field' ),
			'auctvibe_settings_defaults',
			'auctvibe_defaults_section',
			array(
				'id'      => 'auctvibe_default_start_price',
				'default' => '0.00',
			)
		);
		add_settings_field(
			'auctvibe_default_bid_increment',
			__( 'Default Bid Increment', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_number_field' ),
			'auctvibe_settings_defaults',
			'auctvibe_defaults_section',
			array(
				'id'      => 'auctvibe_default_bid_increment',
				'default' => '1.00',
			)
		);
		add_settings_field(
			'auctvibe_default_duration',
			__( 'Default Duration (Hours)', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_number_field' ),
			'auctvibe_settings_defaults',
			'auctvibe_defaults_section',
			array(
				'id'      => 'auctvibe_default_duration',
				'default' => '168',
			)
		);

		// Fields: System
		add_settings_field(
			'auctvibe_enable_ajax_bidding',
			__( 'Enable AJAX Live Bidding', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_enable_ajax_bidding',
				'default'     => 'yes',
				'description' => __( 'If disabled, bids will refresh the page normally.', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_countdown_format',
			__( 'Countdown Timer Format', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_select_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'      => 'auctvibe_countdown_format',
				'default' => 'full',
				'options' => array(
					'full'    => __( 'Full (2 Days 5 Hours 10 Mins 30 Secs)', 'auctionvibe-for-woocommerce' ),
					'compact' => __( 'Compact (2d 5h 10m 30s)', 'auctionvibe-for-woocommerce' ),
				),
			)
		);
		add_settings_field(
			'auctvibe_show_badges',
			__( 'Show "Auction" Badge', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_show_badges',
				'default'     => 'yes',
				'description' => __( 'Display the "Auction" badge on product images (shop, archives, and single pages).', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_show_timer_single',
			__( 'Show Countdown on Product Page', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_show_timer_single',
				'default'     => 'yes',
				'description' => __( 'Display the "Time Left" countdown timer on the single auction product page.', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_show_timer_listing',
			__( 'Show Countdown on Listing Pages', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_show_timer_listing',
				'default'     => 'yes',
				'description' => __( 'Display a live countdown on auction cards in shop, archive, and shortcode/grid listings.', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_enable_auto_order',
			__( 'Auto-Create Order For Winner (Coming Soon)', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field_disabled' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_enable_auto_order',
				'default'     => 'no',
				'description' => __( 'Coming Soon', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_show_bid_history_tab',
			__( 'Show Bid History Tab', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_show_bid_history_tab',
				'default'     => 'yes',
				'description' => __( 'Display a list of all bids on the product page.', 'auctionvibe-for-woocommerce' ),
			)
		);
		add_settings_field(
			'auctvibe_mask_usernames',
			__( 'Mask Usernames (Coming Soon)', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field_disabled' ),
			'auctvibe_settings_system',
			'auctvibe_system_section',
			array(
				'id'          => 'auctvibe_mask_usernames',
				'default'     => 'no',
				'description' => __( 'Coming Soon', 'auctionvibe-for-woocommerce' ),
			)
		);

		// Fields: Bidding Rules
		add_settings_field(
			'auctvibe_enable_bid_confirmation',
			__( 'Enable Bid Confirmation Modal', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_rules',
			'auctvibe_rules_section',
			array(
				'id'      => 'auctvibe_enable_bid_confirmation',
				'default' => 'yes',
			)
		);
		add_settings_field(
			'auctvibe_allow_admin_bidding',
			__( 'Allow Administrators to Bid', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_checkbox_field' ),
			'auctvibe_settings_rules',
			'auctvibe_rules_section',
			array(
				'id'      => 'auctvibe_allow_admin_bidding',
				'default' => 'yes',
			)
		);

		// Fields: Strings
		add_settings_field(
			'auctvibe_string_bid_now',
			__( 'Bid Now Button Text', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_text_field' ),
			'auctvibe_settings_strings',
			'auctvibe_strings_section',
			array(
				'id'      => 'auctvibe_string_bid_now',
				'default' => 'Bid Now',
			)
		);
		add_settings_field(
			'auctvibe_string_auction_ended',
			__( 'Auction Ended Text', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_text_field' ),
			'auctvibe_settings_strings',
			'auctvibe_strings_section',
			array(
				'id'      => 'auctvibe_string_auction_ended',
				'default' => 'Auction Ended',
			)
		);

		// Fields: Colors
		add_settings_field(
			'auctvibe_color_primary',
			__( 'Primary Color', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_color_field' ),
			'auctvibe_settings_colors',
			'auctvibe_colors_section',
			array(
				'id'      => 'auctvibe_color_primary',
				'default' => '#1e40af',
			)
		);
		add_settings_field(
			'auctvibe_color_accent',
			__( 'Accent Color', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_color_field' ),
			'auctvibe_settings_colors',
			'auctvibe_colors_section',
			array(
				'id'      => 'auctvibe_color_accent',
				'default' => '#d97706',
			)
		);
		add_settings_field(
			'auctvibe_color_success',
			__( 'Success Color', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_color_field' ),
			'auctvibe_settings_colors',
			'auctvibe_colors_section',
			array(
				'id'      => 'auctvibe_color_success',
				'default' => '#059669',
			)
		);
		add_settings_field(
			'auctvibe_color_danger',
			__( 'Danger Color', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_color_field' ),
			'auctvibe_settings_colors',
			'auctvibe_colors_section',
			array(
				'id'      => 'auctvibe_color_danger',
				'default' => '#dc2626',
			)
		);
	}


	public function render_number_field( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<input type="number" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '" value="' . esc_attr( $value ) . '" step="any" class="regular-text" />';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_text_field( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<input type="text" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '" value="' . esc_attr( $value ) . '" class="regular-text" />';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_color_field( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<input type="color" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '" value="' . esc_attr( $value ) . '" />';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_checkbox_field( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<input type="hidden" name="' . esc_attr( $args['id'] ) . '" value="no" />';
		echo '<input type="checkbox" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '" value="yes" ' . checked( 'yes', $value, false ) . ' />';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_checkbox_field_disabled( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<input type="checkbox" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '" value="yes" disabled="disabled" ' . checked( 'yes', $value, false ) . ' />';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description" style="color: #d97706; font-weight: 500;">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_fixed_value_pro( $args ) {
		echo '<strong>' . esc_html( $args['default'] ) . ' Seconds</strong>';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description" style="color: #d97706; font-weight: 500;">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_select_field( $args ) {
		$value = get_option( $args['id'], $args['default'] );
		echo '<select id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $args['id'] ) . '">';
		foreach ( $args['options'] as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Enqueue admin settings scripts.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_settings_scripts( $hook ) {
		if ( 'auctionvibe_page_auctvibe-settings' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'auctvibe-admin-settings-js',
			AUCTVIBE_PLUGIN_URL . 'admin/js/auctvibe-admin-settings.js',
			array( 'jquery' ),
			AUCTVIBE_VERSION,
			true
		);
	}

	public function display_plugin_settings_page() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'defaults'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AuctionVibe Settings', 'auctionvibe-for-woocommerce' ); ?></h1>
		<?php settings_errors(); ?>
			<h2 class="nav-tab-wrapper">
				<a href="?page=auctvibe-settings&tab=defaults" class="nav-tab <?php echo esc_attr( 'defaults' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Auction Defaults', 'auctionvibe-for-woocommerce' ); ?></a>
				<a href="?page=auctvibe-settings&tab=rules" class="nav-tab <?php echo esc_attr( 'rules' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Bidding Rules', 'auctionvibe-for-woocommerce' ); ?></a>
				<a href="?page=auctvibe-settings&tab=system" class="nav-tab <?php echo esc_attr( 'system' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'System & Ajax', 'auctionvibe-for-woocommerce' ); ?></a>
				<a href="?page=auctvibe-settings&tab=strings" class="nav-tab <?php echo esc_attr( 'strings' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'String Customization', 'auctionvibe-for-woocommerce' ); ?></a>
				<a href="?page=auctvibe-settings&tab=colors" class="nav-tab <?php echo esc_attr( 'colors' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Colors', 'auctionvibe-for-woocommerce' ); ?></a>
			</h2>
			<form method="post" action="options.php">
		<?php
		if ( 'defaults' === $active_tab ) {
			settings_fields( 'auctvibe_settings_defaults' );
			do_settings_sections( 'auctvibe_settings_defaults' );
		} elseif ( 'rules' === $active_tab ) {
			settings_fields( 'auctvibe_settings_rules' );
			do_settings_sections( 'auctvibe_settings_rules' );
		} elseif ( 'system' === $active_tab ) {
			settings_fields( 'auctvibe_settings_system' );
			do_settings_sections( 'auctvibe_settings_system' );
		} elseif ( 'strings' === $active_tab ) {
			settings_fields( 'auctvibe_settings_strings' );
			do_settings_sections( 'auctvibe_settings_strings' );
		} elseif ( 'colors' === $active_tab ) {
			settings_fields( 'auctvibe_settings_colors' );
			do_settings_sections( 'auctvibe_settings_colors' );
		}
				submit_button();
		?>
			</form>
		</div>
		<?php
	}
}