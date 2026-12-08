<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'HIDEPBL_Settings' ) ) {

	class HIDEPBL_Settings {

		const PAGE_SLUG     = 'hidepbl-hide-price';
		const OPTION_GROUP  = 'hidepbl_settings_group';
		const SECTION_MAIN  = 'hidepbl_section_main';

		private static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __clone() {}

		public function __wakeup() {}

		public function __construct() {
			add_action( 'admin_menu', array( __CLASS__, 'hidepbl_add_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'hidepbl_register_settings' ) );
		}

		public static function hidepbl_add_menu() {
			add_submenu_page(
				'woocommerce',
				esc_html__( 'Hide Price', 'hide-price-lite' ),
				esc_html__( 'Hide Price', 'hide-price-lite' ),
				'manage_woocommerce',
				self::PAGE_SLUG,
				array( __CLASS__, 'hidepbl_render_settings_page' )
			);
		}

		public static function hidepbl_register_settings() {
			register_setting(
				self::OPTION_GROUP,
				HIDEPBL_OPTION_KEY,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( __CLASS__, 'hidepbl_sanitize_settings' ),
					'default'           => HIDEPBL_Hide_Price_Button_Lite::hidepbl_default_settings(),
				)
			);

			add_settings_section(
				self::SECTION_MAIN,
				esc_html__( 'Visibility settings', 'hide-price-lite' ),
				array( __CLASS__, 'hidepbl_render_section_intro' ),
				self::PAGE_SLUG
			);

			add_settings_field(
				'hide_prices_for_guests',
				esc_html__( 'Hide prices for guests', 'hide-price-lite' ),
				array( __CLASS__, 'hidepbl_field_hide_prices_for_guests' ),
				self::PAGE_SLUG,
				self::SECTION_MAIN
			);

			add_settings_field(
				'hide_button_for_guests',
				esc_html__( 'Hide Add to Cart button for guests', 'hide-price-lite' ),
				array( __CLASS__, 'hidepbl_field_hide_button_for_guests' ),
				self::PAGE_SLUG,
				self::SECTION_MAIN
			);

			add_settings_field(
				'replacement_text',
				esc_html__( 'Replacement text', 'hide-price-lite' ),
				array( __CLASS__, 'hidepbl_field_replacement_text' ),
				self::PAGE_SLUG,
				self::SECTION_MAIN
			);

			add_settings_field(
				'extra_role',
				esc_html__( 'Also hide for this user role', 'hide-price-lite' ),
				array( __CLASS__, 'hidepbl_field_extra_role' ),
				self::PAGE_SLUG,
				self::SECTION_MAIN
			);
		}

		public static function hidepbl_sanitize_settings( $input ) {
			$defaults  = HIDEPBL_Hide_Price_Button_Lite::hidepbl_default_settings();
			$sanitized = $defaults;

			if ( ! is_array( $input ) ) {
				return $sanitized;
			}

			$sanitized['hide_prices_for_guests'] = ! empty( $input['hide_prices_for_guests'] ) ? 'yes' : 'no';
			$sanitized['hide_button_for_guests'] = ! empty( $input['hide_button_for_guests'] ) ? 'yes' : 'no';

			if ( isset( $input['replacement_text'] ) ) {
				$text                          = sanitize_text_field( wp_unslash( $input['replacement_text'] ) );
				$sanitized['replacement_text'] = '' !== $text ? $text : $defaults['replacement_text'];
			}

			if ( isset( $input['extra_role'] ) ) {
				$role  = sanitize_key( wp_unslash( $input['extra_role'] ) );
				$roles = self::hidepbl_get_selectable_roles();
				$sanitized['extra_role'] = isset( $roles[ $role ] ) ? $role : '';
			}

			return $sanitized;
		}

		public static function hidepbl_get_selectable_roles() {
			$selectable = array();
			$roles      = get_editable_roles();
			if ( ! is_array( $roles ) ) {
				return $selectable;
			}
			foreach ( $roles as $role_key => $role ) {
				if ( 'administrator' === $role_key ) {
					continue;
				}
				$selectable[ $role_key ] = isset( $role['name'] ) ? translate_user_role( $role['name'] ) : $role_key;
			}
			return $selectable;
		}

		public static function hidepbl_render_section_intro() {
			echo '<p>' . esc_html__( 'Hide prices and the Add to Cart button site-wide for guests and (optionally) a single user role. Apply to your whole shop.', 'hide-price-lite' ) . '</p>';
		}

		public static function hidepbl_field_hide_prices_for_guests() {
			$settings = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();
			$checked  = 'yes' === $settings['hide_prices_for_guests'] ? 'checked' : '';
			printf(
				'<label><input type="checkbox" name="%1$s[hide_prices_for_guests]" value="yes" %2$s /> %3$s</label>',
				esc_attr( HIDEPBL_OPTION_KEY ),
				esc_attr( $checked ),
				esc_html__( 'Replace the product price with custom text for users who are not logged in.', 'hide-price-lite' )
			);
		}

		public static function hidepbl_field_hide_button_for_guests() {
			$settings = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();
			$checked  = 'yes' === $settings['hide_button_for_guests'] ? 'checked' : '';
			printf(
				'<label><input type="checkbox" name="%1$s[hide_button_for_guests]" value="yes" %2$s /> %3$s</label>',
				esc_attr( HIDEPBL_OPTION_KEY ),
				esc_attr( $checked ),
				esc_html__( 'Hide the Add to Cart button for users who are not logged in.', 'hide-price-lite' )
			);
		}

		public static function hidepbl_field_replacement_text() {
			$settings = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();
			printf(
				'<input type="text" class="regular-text" name="%1$s[replacement_text]" value="%2$s" />',
				esc_attr( HIDEPBL_OPTION_KEY ),
				esc_attr( $settings['replacement_text'] )
			);
			echo '<p class="description">' . esc_html__( 'Shown in place of the price. Plain text only.', 'hide-price-lite' ) . '</p>';
		}

		public static function hidepbl_field_extra_role() {
			$settings = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();
			$current  = $settings['extra_role'];
			$roles    = self::hidepbl_get_selectable_roles();
			echo '<select name="' . esc_attr( HIDEPBL_OPTION_KEY ) . '[extra_role]">';
			echo '<option value="">' . esc_html__( '— None —', 'hide-price-lite' ) . '</option>';
			foreach ( $roles as $role_key => $role_name ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $role_key ),
					selected( $current, $role_key, false ),
					esc_html( $role_name )
				);
			}
			echo '</select>';
			echo '<p class="description">' . esc_html__( 'Logged-in users with this role will also see the replacement text and have the Add to Cart button hidden, using the same toggles above. Administrators are never affected.', 'hide-price-lite' ) . '</p>';
		}

		public static function hidepbl_render_settings_page() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			?>
			<div class="wrap hidepbl-settings-wrap">
				<h1><?php esc_html_e( 'Hide Price', 'hide-price-lite' ); ?></h1>
				<div class="hidepbl-settings-layout" style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;margin-top:16px;">
					<div class="hidepbl-settings-main" style="flex:2;min-width:420px;">
						<form action="options.php" method="post">
							<?php
							settings_fields( self::OPTION_GROUP );
							do_settings_sections( self::PAGE_SLUG );
							submit_button();
							?>
						</form>
					</div>
					<aside class="hidepbl-settings-side" style="flex:1;min-width:260px;max-width:340px;">
						<?php self::hidepbl_render_pro_sidebar(); ?>
					</aside>
				</div>
			</div>
			<?php
		}

		public static function hidepbl_render_pro_sidebar() {
			$features = array(
				esc_html__( 'Hide prices per product, category, or globally.', 'hide-price-lite' ),
				esc_html__( 'Target multiple user roles or specific customers.', 'hide-price-lite' ),
				esc_html__( 'Restrict by country (geolocation).', 'hide-price-lite' ),
				esc_html__( 'Replace Add to Cart with a custom button, link, or Request a Quote.', 'hide-price-lite' ),
				esc_html__( 'Custom HTML / inline enquiry popups.', 'hide-price-lite' ),
				esc_html__( 'Multiple custom replacement messages per rule.', 'hide-price-lite' ),
				esc_html__( 'Conditional cart-total logic and priority-based rule ordering.', 'hide-price-lite' ),
			);
			?>
			<div class="postbox" style="margin:0;">
				<div class="postbox-header"><h2 class="hndle" style="padding:8px 12px;"><?php esc_html_e( 'Upgrade to Pro', 'hide-price-lite' ); ?></h2></div>
				<div class="inside">
					<p><?php esc_html_e( 'Need more granular control?', 'hide-price-lite' ); ?></p>
					<ul style="list-style:disc;padding-left:18px;margin:0 0 12px;">
						<?php foreach ( $features as $feature ) : ?>
							<li><?php echo esc_html( $feature ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( HIDEPBL_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Upgrade to Pro', 'hide-price-lite' ); ?>
						</a>
					</p>
				</div>
			</div>
			<?php
		}

		public static function hidepbl_get_settings_page_url() {
			return add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
				),
				admin_url( 'admin.php' )
			);
		}

		public static function hidepbl_is_current_screen() {
			if ( ! function_exists( 'get_current_screen' ) ) {
				return false;
			}
			$screen = get_current_screen();
			if ( ! $screen ) {
				return false;
			}
			return false !== strpos( $screen->id, self::PAGE_SLUG );
		}
	}

	HIDEPBL_Settings::instance();
}
