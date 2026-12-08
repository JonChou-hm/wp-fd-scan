<?php
/**
 * Central field definition registry.
 *
 * Holds the type, default value and allowed values for every option the
 * plugin stores. Both the settings page (rendering + sanitizing) and the
 * features class (applying) read from here, so a default can never drift
 * between the two again.
 *
 * IMPORTANT: all() and the helpers it uses must NOT call translation
 * functions. They are executed on `plugins_loaded`, and loading a text
 * domain that early triggers a "_load_textdomain_just_in_time" notice on
 * WordPress 6.7+. Translated label sets live in the *_labels() helpers,
 * which are only ever called while rendering the admin screen.
 *
 * @since      2.0.2
 * @package    Arik_Admin_Screen_Customizer
 * @subpackage Arik_Admin_Screen_Customizer/includes
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The field registry class.
 *
 * @since 2.0.2
 */
class ArikASC_Fields {

	/**
	 * Cached field definitions.
	 *
	 * @since  2.0.2
	 * @access private
	 * @var    array|null
	 */
	private static $fields = null;

	/**
	 * The user roles the admin bar can be hidden for.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function roles() {
		return [ 'administrator', 'editor', 'author', 'contributor', 'subscriber', 'customer' ];
	}

	/**
	 * The social networks supported on the maintenance page.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function socials() {
		return [ 'facebook', 'twitter', 'linkedin', 'instagram' ];
	}

	/**
	 * Allowed element position keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function position_keys() {
		return [ 'left', 'center', 'right' ];
	}

	/**
	 * Allowed background-position keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_position_keys() {
		return [ 'left top', 'left center', 'left bottom', 'right top', 'right center', 'right bottom', 'center top', 'center center', 'center bottom' ];
	}

	/**
	 * Allowed background-size keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_size_keys() {
		return [ 'auto', 'cover', 'contain' ];
	}

	/**
	 * Allowed background-repeat keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_repeat_keys() {
		return [ 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' ];
	}

	/**
	 * Allowed background-attachment keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_attachment_keys() {
		return [ 'scroll', 'fixed' ];
	}

	/**
	 * Allowed border-style keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function border_style_keys() {
		return [ 'none', 'solid', 'dotted', 'dashed', 'double' ];
	}

	/**
	 * Allowed Google Font family keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function font_keys() {
		return [ '', 'Inter', 'Montserrat', 'Roboto', 'Open Sans', 'Lato', 'Poppins', 'Nunito', 'Raleway', 'Work Sans' ];
	}

	/**
	 * Allowed login form animation keys.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function animation_keys() {
		return [ '', 'arikasc-fade-in', 'arikasc-slide-up', 'arikasc-slide-down', 'arikasc-zoom-in' ];
	}

	/**
	 * The complete field definition map.
	 *
	 * Each entry supports:
	 *  - type    : checkbox|int|color|url|text|html|choice|attachment
	 *  - default : the value used when nothing is stored
	 *  - min/max : bounds for the "int" type
	 *  - choices : allowed values for the "choice" type
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$fields ) {
			return self::$fields;
		}

		$fields = [

			/* ----------------------------------------------------------- *
			 * Login screen.
			 * ----------------------------------------------------------- */
			'login_logo_image_id'          => [
				'type'    => 'attachment',
				'default' => 0,
			],
			'login_logo_width'             => [
				'type'    => 'int',
				'default' => 84,
				'min'     => 20,
				'max'     => 320,
			],
			'login_logo_height'            => [
				'type'    => 'int',
				'default' => 84,
				'min'     => 20,
				'max'     => 320,
			],
			'login_logo_border_radius'     => [
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 100,
			],
			'login_logo_position'          => [
				'type'    => 'choice',
				'default' => 'center',
				'choices' => self::position_keys(),
			],
			'login_logo_title'             => [
				'type'    => 'text',
				'default' => '',
			],
			'login_logo_url'               => [
				'type'    => 'url',
				'default' => '',
			],
			'login_bg_color'               => [
				'type'    => 'color',
				'default' => '',
			],
			'login_bg_image_id'            => [
				'type'    => 'attachment',
				'default' => 0,
			],
			'login_bg_position'            => [
				'type'    => 'choice',
				'default' => 'center center',
				'choices' => self::bg_position_keys(),
			],
			'login_bg_size'                => [
				'type'    => 'choice',
				'default' => 'cover',
				'choices' => self::bg_size_keys(),
			],
			'login_bg_repeat'              => [
				'type'    => 'choice',
				'default' => 'no-repeat',
				'choices' => self::bg_repeat_keys(),
			],
			'login_bg_attachment'          => [
				'type'    => 'choice',
				'default' => 'scroll',
				'choices' => self::bg_attachment_keys(),
			],
			'login_form_font'              => [
				'type'    => 'choice',
				'default' => '',
				'choices' => self::font_keys(),
			],
			'login_form_animation'         => [
				'type'    => 'choice',
				'default' => '',
				'choices' => self::animation_keys(),
			],
			'login_form_bg_color'          => [
				'type'    => 'color',
				'default' => '#ffffff',
			],
			'login_form_border_width'      => [
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 10,
			],
			'login_form_border_style'      => [
				'type'    => 'choice',
				'default' => 'solid',
				'choices' => self::border_style_keys(),
			],
			'login_form_border_color'      => [
				'type'    => 'color',
				'default' => '#c3c4c7',
			],
			'login_form_border_radius'     => [
				'type'    => 'int',
				'default' => 4,
				'min'     => 0,
				'max'     => 50,
			],
			'login_form_bg_image_id'       => [
				'type'    => 'attachment',
				'default' => 0,
			],
			'login_form_bg_position'       => [
				'type'    => 'choice',
				'default' => 'center center',
				'choices' => self::bg_position_keys(),
			],
			'login_form_bg_size'           => [
				'type'    => 'choice',
				'default' => 'cover',
				'choices' => self::bg_size_keys(),
			],
			'login_form_bg_repeat'         => [
				'type'    => 'choice',
				'default' => 'no-repeat',
				'choices' => self::bg_repeat_keys(),
			],
			'login_footer_text'            => [
				'type'    => 'html',
				'default' => '',
			],
			'login_lost_password_text'     => [
				'type'    => 'text',
				'default' => '',
			],
			'login_back_to_text'           => [
				'type'    => 'text',
				'default' => '',
			],
			'login_error_message'          => [
				'type'    => 'text',
				'default' => '',
			],

			/* ----------------------------------------------------------- *
			 * Admin bar.
			 * ----------------------------------------------------------- */
			'remove_wp_logo'               => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'remove_site_name'             => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'remove_customize_menu'        => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'remove_updates'               => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'remove_comments'              => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'remove_howdy'                 => [
				'type'    => 'checkbox',
				'default' => 0,
			],

			/* ----------------------------------------------------------- *
			 * Dashboard widgets.
			 * ----------------------------------------------------------- */
			'disable_widget_welcome'       => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_activity'      => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_glance'        => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_draft'         => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_health'        => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_wc_setup'      => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_widget_news'          => [
				'type'    => 'checkbox',
				'default' => 0,
			],

			/* ----------------------------------------------------------- *
			 * General.
			 * ----------------------------------------------------------- */
			'footer_text_left'             => [
				'type'    => 'html',
				'default' => '',
			],
			'footer_text_right'            => [
				'type'    => 'html',
				'default' => '',
			],
			'disable_gutenberg'            => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_comments'             => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_rest_api'             => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_feeds'                => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_all_updates'          => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'disable_author_archives'      => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'delete_data_on_uninstall'     => [
				'type'    => 'checkbox',
				'default' => 0,
			],

			/* ----------------------------------------------------------- *
			 * Maintenance mode.
			 * ----------------------------------------------------------- */
			'maintenance_mode_enabled'     => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'maintenance_allow_logged_in'  => [
				'type'    => 'checkbox',
				'default' => 0,
			],
			'maintenance_heading'          => [
				'type'    => 'text',
				'default' => '',
			],
			'maintenance_message'          => [
				'type'    => 'html',
				'default' => '',
			],
			'maintenance_logo_id'          => [
				'type'    => 'attachment',
				'default' => 0,
			],
			'maintenance_logo_position'    => [
				'type'    => 'choice',
				'default' => 'center',
				'choices' => self::position_keys(),
			],
			'maintenance_bg_color'         => [
				'type'    => 'color',
				'default' => '',
			],
			'maintenance_bg_image_id'      => [
				'type'    => 'attachment',
				'default' => 0,
			],
			'maintenance_bg_position'      => [
				'type'    => 'choice',
				'default' => 'center center',
				'choices' => self::bg_position_keys(),
			],
			'maintenance_bg_size'          => [
				'type'    => 'choice',
				'default' => 'cover',
				'choices' => self::bg_size_keys(),
			],
			'maintenance_bg_repeat'        => [
				'type'    => 'choice',
				'default' => 'no-repeat',
				'choices' => self::bg_repeat_keys(),
			],
			'maintenance_footer_text'      => [
				'type'    => 'html',
				'default' => '',
			],
		];

		// Per role admin bar visibility.
		foreach ( self::roles() as $role ) {
			$fields[ 'hide_admin_bar_' . $role ] = [
				'type'    => 'checkbox',
				'default' => 0,
			];
		}

		// Maintenance page social profiles.
		foreach ( self::socials() as $social ) {
			$fields[ 'maintenance_social_' . $social ] = [
				'type'    => 'url',
				'default' => '',
			];
		}

		/**
		 * Filters the plugin field definitions.
		 *
		 * @since 2.0.2
		 * @param array $fields The field definition map.
		 */
		self::$fields = apply_filters( 'arikasc_field_definitions', $fields );

		return self::$fields;
	}

	/**
	 * Returns a single field definition.
	 *
	 * @since  2.0.2
	 * @param  string $key The field key.
	 * @return array|false The definition, or false when the key is unknown.
	 */
	public static function get( $key ) {
		$fields = self::all();
		return isset( $fields[ $key ] ) ? $fields[ $key ] : false;
	}

	/**
	 * Returns the registered default for a field.
	 *
	 * @since  2.0.2
	 * @param  string $key      The field key.
	 * @param  mixed  $fallback Value returned when the field is unknown.
	 * @return mixed
	 */
	public static function default_for( $key, $fallback = '' ) {
		$field = self::get( $key );
		return ( false !== $field && array_key_exists( 'default', $field ) ) ? $field['default'] : $fallback;
	}

	/**
	 * Returns the allowed values for a choice field.
	 *
	 * @since  2.0.2
	 * @param  string $key The field key.
	 * @return array
	 */
	public static function choices_for( $key ) {
		$field = self::get( $key );
		return ( false !== $field && ! empty( $field['choices'] ) ) ? (array) $field['choices'] : [];
	}

	/**
	 * Returns the array of default values for every registered field.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function defaults() {
		$defaults = [];
		foreach ( self::all() as $key => $field ) {
			$defaults[ $key ] = array_key_exists( 'default', $field ) ? $field['default'] : '';
		}
		return $defaults;
	}

	/**
	 * ===================================================================
	 * TRANSLATED LABEL SETS - only call these while rendering the admin UI.
	 * ===================================================================
	 */

	/**
	 * Position labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function position_labels() {
		return [
			'left'   => __( 'Left', 'arik-admin-screen-customizer' ),
			'center' => __( 'Center', 'arik-admin-screen-customizer' ),
			'right'  => __( 'Right', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Background position labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_position_labels() {
		return [
			'left top'      => __( 'Left Top', 'arik-admin-screen-customizer' ),
			'left center'   => __( 'Left Center', 'arik-admin-screen-customizer' ),
			'left bottom'   => __( 'Left Bottom', 'arik-admin-screen-customizer' ),
			'right top'     => __( 'Right Top', 'arik-admin-screen-customizer' ),
			'right center'  => __( 'Right Center', 'arik-admin-screen-customizer' ),
			'right bottom'  => __( 'Right Bottom', 'arik-admin-screen-customizer' ),
			'center top'    => __( 'Center Top', 'arik-admin-screen-customizer' ),
			'center center' => __( 'Center Center', 'arik-admin-screen-customizer' ),
			'center bottom' => __( 'Center Bottom', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Background size labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_size_labels() {
		return [
			'auto'    => __( 'Auto', 'arik-admin-screen-customizer' ),
			'cover'   => __( 'Cover', 'arik-admin-screen-customizer' ),
			'contain' => __( 'Contain', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Background repeat labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_repeat_labels() {
		return [
			'no-repeat' => __( 'No Repeat', 'arik-admin-screen-customizer' ),
			'repeat'    => __( 'Repeat', 'arik-admin-screen-customizer' ),
			'repeat-x'  => __( 'Repeat X', 'arik-admin-screen-customizer' ),
			'repeat-y'  => __( 'Repeat Y', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Background attachment labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function bg_attachment_labels() {
		return [
			'scroll' => __( 'Scroll', 'arik-admin-screen-customizer' ),
			'fixed'  => __( 'Fixed', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Border style labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function border_style_labels() {
		return [
			'none'   => __( 'None', 'arik-admin-screen-customizer' ),
			'solid'  => __( 'Solid', 'arik-admin-screen-customizer' ),
			'dotted' => __( 'Dotted', 'arik-admin-screen-customizer' ),
			'dashed' => __( 'Dashed', 'arik-admin-screen-customizer' ),
			'double' => __( 'Double', 'arik-admin-screen-customizer' ),
		];
	}

	/**
	 * Google font labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function font_labels() {
		return [
			''           => __( 'Default (WordPress)', 'arik-admin-screen-customizer' ),
			'Inter'      => 'Inter',
			'Montserrat' => 'Montserrat',
			'Roboto'     => 'Roboto',
			'Open Sans'  => 'Open Sans',
			'Lato'       => 'Lato',
			'Poppins'    => 'Poppins',
			'Nunito'     => 'Nunito',
			'Raleway'    => 'Raleway',
			'Work Sans'  => 'Work Sans',
		];
	}

	/**
	 * Animation labels.
	 *
	 * @since  2.0.2
	 * @return array
	 */
	public static function animation_labels() {
		return [
			''                    => __( 'None', 'arik-admin-screen-customizer' ),
			'arikasc-fade-in'     => __( 'Fade In', 'arik-admin-screen-customizer' ),
			'arikasc-slide-up'    => __( 'Slide In From Bottom', 'arik-admin-screen-customizer' ),
			'arikasc-slide-down'  => __( 'Slide In From Top', 'arik-admin-screen-customizer' ),
			'arikasc-zoom-in'     => __( 'Zoom In', 'arik-admin-screen-customizer' ),
		];
	}
}
