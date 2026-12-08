<?php
/**
 * Reusable functions.
 *
 * @package WPEXT_Dealpulse
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! function_exists( 'wpext_dealpulse_default_options' ) ) :
	/**
	 * Get the Plugin Default Options.
	 *
	 * @since 1.0.0
	 *
	 * @return array Default Options
	 *
	 * @author     wpextender
	 */
	function wpext_dealpulse_default_options() {
		$default_theme_options = array(
			'deleteAll' => false,
		);

		return apply_filters( 'wpext_dealpulse_default_options', $default_theme_options );
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_get_options' ) ) :

	/**
	 * Get the Plugin Saved Options.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key optional option key.
	 *
	 * @return mixed All Options Array Or Options Value
	 *
	 * @author     wpextender
	 */
	function wpext_dealpulse_get_options( $key = '' ) {
		$options = get_option( WPEXT_DEALPULSE_OPTION_NAME );

		$default_options = wpext_dealpulse_default_options();

		if ( ! empty( $key ) ) {
			if ( isset( $options[ $key ] ) ) {
				return $options[ $key ];
			}
			return isset( $default_options[ $key ] ) ? $default_options[ $key ] : false;
		} else {
			if ( ! is_array( $options ) ) {
				$options = array();
			}

			return array_merge( $default_options, $options );
		}
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_update_options' ) ) :
	/**
	 * Update the Plugin Options.
	 *
	 * @since 1.0.0
	 *
	 * @param string|array $key_or_data array of options or single option key.
	 * @param string       $val value of option key.
	 *
	 * @return mixed All Options Array Or Options Value
	 *
	 * @author     wpextender
	 */
	function wpext_dealpulse_update_options( $key_or_data, $val = '' ) {
		if ( is_string( $key_or_data ) ) {
			$options                 = wpext_dealpulse_get_options();
			$options[ $key_or_data ] = $val;
		} else {
			$options = $key_or_data;
		}
		update_option( WPEXT_DEALPULSE_OPTION_NAME, $options );
	}
endif;


if ( ! function_exists( 'wpext_dealpulse_file_system' ) ) {
	/**
	 *
	 * WordPress file system wrapper
	 *
	 * @since 1.0.0
	 *
	 * @return string|WP_Error directory path or WP_Error object if no permission
	 *
	 * @author     wpextender
	 */
	function wpext_dealpulse_file_system() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'file.php';
		}

		WP_Filesystem();
		return $wp_filesystem;
	}
}
if ( ! function_exists( 'wpext_dealpulse_get_white_label' ) ) :
	/**
	 * Get white label options for this plugin.
	 *
	 * @since 1.0.0
	 * @param string $key optional option key.
	 * @return mixed All Options Array Or Options Value
	 * @author     wpextender
	 */
	function wpext_dealpulse_get_white_label( $key = '' ) {
		$plugin_name = apply_filters(
			'wpext_dealpulse_white_label_plugin_name',
			esc_html__( 'DealPulse', 'dealpulse' )
		);

		$options = apply_filters(
			'wpext_dealpulse_white_label',
			array(
				'admin_menu_page' => array(
					'page_title' => esc_html__( 'DealPulse', 'dealpulse' ),
					'menu_title' => esc_html__( 'DealPulse', 'dealpulse' ),
					'menu_slug'  => WPEXT_DEALPULSE_PLUGIN_NAME,
					'icon_url'   => WPEXT_DEALPULSE_URL . 'assets/img/dealpulse-icon.webp',
					'position'   => null,
				),
				'dashboard'       => array(
					'logo' => WPEXT_DEALPULSE_URL . 'assets/img/brandlogo.webp',
				),
				'landingPage'     => array(
					'banner'        => array(
						'heading'    => $plugin_name,
						'leadText'   => sprintf(
							/* translators: %s is the plugin name */
							esc_html__(
								'Thanks for installing %s. Create your first deal to add countdown timers, banners and dynamic discounts to your WooCommerce store.',
								'dealpulse'
							),
							$plugin_name
						),
						'normalText' => sprintf(
							/* translators: %s is the plugin name */
							esc_html__(
								'Need a hand? Read the documentation or contact our support team. %s helps you run rule-based promotions with urgency that converts.',
								'dealpulse'
							),
							$plugin_name,
						),
						'buttons'    => array(
							array(
								'icon'    => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/></svg>',
								'text'    => esc_html__( 'Get started', 'dealpulse' ),
								'url'     => 'https://wpextender.dev/documentation/',
								'variant' => 'primary',
							),
							array(
								'icon'    => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M13 0H6a2 2 0 0 0-2 2 2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h7a2 2 0 0 0 2-2 2 2 0 0 0 2-2V2a2 2 0 0 0-2-2m0 13V4a2 2 0 0 0-2-2H5a1 1 0 0 1 1-1h7a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1M3 4a1 1 0 0 1 1-1h7a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/></svg>',
								'text'    => esc_html__( 'Documentation', 'dealpulse' ),
								'url'     => 'https://wpextender.dev/documentation/',
								'variant' => 'outline-primary',
							),
							array(
								'icon'    => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M3.1.7a.5.5 0 0 1 .4-.2h9a.5.5 0 0 1 .4.2l2.976 3.974c.149.185.156.45.01.644L8.4 15.3a.5.5 0 0 1-.8 0L.1 5.3a.5.5 0 0 1 0-.6zm11.386 3.785-1.806-2.41-.776 2.413zm-3.633.004.961-2.989H4.186l.963 2.995zM5.47 5.495 8 13.366l2.532-7.876zm-1.371-.999-.78-2.422-1.818 2.425zM1.499 5.5l5.113 6.817-2.192-6.82zm7.889 6.817 5.123-6.83-2.928.002z"/></svg>',
								'text'    => esc_html__( 'Get support', 'dealpulse' ),
								'url'     => 'https://wpextender.dev/contact-us/',
								'variant' => 'secondary',

							),
						),
						'image'      => WPEXT_DEALPULSE_URL . 'assets/img/featured-image.webp',

					),
					'normalColumns' => array(
						array(
							'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/></svg>',
							'title'      => $plugin_name,
							'content'    => sprintf(
								/* translators: %s is the plugin name */
								esc_html__(
									'Find documentation, updates and product news for %s on our website.',
									'dealpulse'
								),
								$plugin_name
							),
							'buttonText' => esc_html__( 'Visit site', 'dealpulse' ),
							'buttonLink' => 'https://wpextender.dev',
						),
						array(
							'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492zM8 1.783C7.015.936 5.587.81 4.287.94c-1.514.153-3.042.672-3.994 1.105A.5.5 0 0 0 0 2.5v11a.5.5 0 0 0 .707.455c.882-.4 2.303-.881 3.68-1.02 1.409-.142 2.59.087 3.223.877a.5.5 0 0 0 .78 0c.633-.79 1.814-1.019 3.222-.877 1.378.139 2.8.62 3.681 1.02A.5.5 0 0 0 16 13.5v-11a.5.5 0 0 0-.293-.455c-.952-.433-2.48-.952-3.994-1.105C10.413.809 8.985.936 8 1.783"/></svg>',
							'title'      => esc_html__( 'Knowledge base', 'dealpulse' ),
							'content'    => esc_html__(
								'Browse step-by-step guides and documentation for DealPulse.',
								'dealpulse'
							),
							'buttonText' => esc_html__( 'Visit knowledge base', 'dealpulse' ),
							'buttonLink' => 'https://wpextender.dev/documentation/',

						),
						array(
							'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="at-svg" viewBox="0 0 16 16"><path d="M2.678 11.894a1 1 0 0 1 .287.801 11 11 0 0 1-.398 2c1.395-.323 2.247-.697 2.634-.893a1 1 0 0 1 .71-.074A8 8 0 0 0 8 14c3.996 0 7-2.807 7-6s-3.004-6-7-6-7 2.808-7 6c0 1.468.617 2.83 1.678 3.894m-.493 3.905a22 22 0 0 1-.713.129c-.2.032-.352-.176-.273-.362a10 10 0 0 0 .244-.637l.003-.01c.248-.72.45-1.548.524-2.319C.743 11.37 0 9.76 0 8c0-3.866 3.582-7 8-7s8 3.134 8 7-3.582 7-8 7a9 9 0 0 1-2.347-.306c-.52.263-1.639.742-3.468 1.105"/></svg>',
							'title'      => esc_html__( 'Support', 'dealpulse' ),
							'content'    => sprintf(
							/* translators: %s is the plugin name */
								esc_html__(
									'Our support team is here to help if you run into any problems while using this plugin.',
									'dealpulse'
								),
								$plugin_name,
							),
							'buttonText' => esc_html__( 'Create a support thread', 'dealpulse' ),
							'buttonLink' => 'https://wpextender.dev/contact-us/',

						),
					),

				),
			)
		);
		if ( ! empty( $key ) ) {
			return $options[ $key ];
		} else {
			return $options;
		}
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_tools_admin_url' ) ) :
	/**
	 * Admin URL for the Tools React route.
	 *
	 * @return string
	 */
	function wpext_dealpulse_tools_admin_url() {
		return admin_url(
			'admin.php?page=' . WPEXT_DEALPULSE_PLUGIN_NAME . '#/tools'
		);
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_require_php_files' ) ) :
	/**
	 * Require PHP files matching a glob.
	 *
	 * @param string        $directory        Absolute directory path.
	 * @param string        $pattern          Glob pattern relative to directory.
	 * @param array<string> $exclude_basenames Optional basenames to skip.
	 * @return void
	 */
	function wpext_dealpulse_require_php_files( $directory, $pattern = 'class-*.php', $exclude_basenames = array() ) {
		$directory = trailingslashit( $directory );

		$glob_result = glob( $directory . $pattern );
		foreach ( ( is_array( $glob_result ) ? $glob_result : array() ) as $file ) {
			$basename = basename( $file );

			if ( 'index.php' === $basename || in_array( $basename, $exclude_basenames, true ) ) {
				continue;
			}

			require_once $file;
		}
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_get_rest_route' ) ) :
	/**
	 * Current REST route path (without /wp-json prefix).
	 *
	 * @return string
	 */
	function wpext_dealpulse_get_rest_route() {
		if ( isset( $GLOBALS['wp'] ) && $GLOBALS['wp'] instanceof WP && ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return (string) $GLOBALS['wp']->query_vars['rest_route'];
		}

		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$uri = esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) );
			if ( preg_match( '#/wp-json(/.*)$#', $uri, $matches ) ) {
				return (string) $matches[1];
			}
		}

		return '';
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_should_skip_storefront_runtime' ) ) :
	/**
	 * Skip heavy deal / WooCommerce overlay work outside the storefront.
	 *
	 * @param array<string, mixed> $context Optional runtime context.
	 * @return bool
	 */
	function wpext_dealpulse_should_skip_storefront_runtime( $context = array() ) {
		if ( ! empty( $context['force_runtime'] ) ) {
			return false;
		}

		$filtered = apply_filters( 'wpext_dealpulse_skip_storefront_runtime', null, $context );
		if ( null !== $filtered ) {
			return (bool) $filtered;
		}

		if ( is_admin() && ! wp_doing_ajax() && ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) ) {
			return true;
		}

		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}

		$route = wpext_dealpulse_get_rest_route();

		if ( preg_match( '#^/wpext-dealpulse/v1(/|$)#', $route ) ) {
			return false;
		}

		if ( preg_match( '#^/wc/store(/|$)#', $route ) ) {
			return false;
		}

		return (bool) preg_match( '#^/(wc-admin|wc-analytics|wc/v[0-9]+)(/|$)#', $route );
	}
endif;
