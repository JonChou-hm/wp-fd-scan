<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	const OPTION = 'flow_assistant_seo_settings';
	const GROUP  = 'flow_assistant_seo';
	const SLUG   = 'flow-assistant-seo';

	const TONE_MAX = 1000;

	const WELCOME_OPTION = 'flow_assistant_seo_welcome';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FLOW_ASSISTANT_SEO_FILE ), array( __CLASS__, 'action_links' ), 20 );
		add_action( 'init', array( __CLASS__, 'rename_upgrade_menu' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'dismiss_welcome' ) );
		// At the end of admin_menu: WordPress refuses unknown pages right after it, before admin_init.
		add_action( 'admin_menu', array( __CLASS__, 'redirect_old_pages' ), PHP_INT_MAX );
		add_action( 'admin_notices', array( __CLASS__, 'welcome_notice' ) );
	}

	public static function languages() {
		return array(
			'fr'    => __( 'French', 'flow-assistant-seo' ),
			'pt-PT' => __( 'Portuguese', 'flow-assistant-seo' ),
			'es-ES' => __( 'Spanish', 'flow-assistant-seo' ),
			'en'    => __( 'English', 'flow-assistant-seo' ),
		);
	}

	public static function lengths() {
		return array(
			'short'  => __( 'Short (about 700 words)', 'flow-assistant-seo' ),
			'medium' => __( 'Medium (about 1100 words)', 'flow-assistant-seo' ),
			'long'   => __( 'Long (about 1600 words)', 'flow-assistant-seo' ),
		);
	}

	private static function default_language() {
		$locale = get_locale();
		if ( 0 === strpos( $locale, 'fr' ) ) {
			return 'fr';
		}
		if ( 0 === strpos( $locale, 'pt' ) ) {
			return 'pt-PT';
		}
		if ( 0 === strpos( $locale, 'es' ) ) {
			return 'es-ES';
		}
		return 'en';
	}

	/**
	 * Default values. The Pro modules add theirs with the filter flow_assistant_seo_default_settings.
	 */
	public static function defaults() {
		$defaults = array(
			'language'         => self::default_language(),
			'tone'             => '',
			'length'           => 'medium',
			'allowed_roles'    => array( 'administrator' ),
			'elementor_model'  => 0,
			'elementor_layout' => 'sidebar',
			'hide_theme_title' => true,
			'faq_accordion'    => false,
		);
		return array_merge( $defaults, (array) apply_filters( 'flow_assistant_seo_default_settings', array() ) );
	}

	/**
	 * What can be picked as a model: the Elementor templates, and the pages and
	 * posts built with Elementor that are not published (draft or private). On a
	 * site built with Elementor, the published pages and posts are its real
	 * content, not models.
	 */
	public static function elementor_models() {
		$posts = array_merge(
			self::elementor_posts( array( 'elementor_library' ), array( 'publish', 'draft', 'private' ) ),
			self::elementor_posts( array( 'page', 'post' ), array( 'draft', 'private' ) )
		);
		$models = array();
		foreach ( $posts as $post ) {
			$models[ $post->ID ] = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
		}

		// The model already chosen stays in the list, whatever it is.
		$chosen = (int) self::get()['elementor_model'];
		if ( $chosen && ! isset( $models[ $chosen ] ) && get_post( $chosen ) ) {
			$models[ $chosen ] = get_the_title( $chosen );
		}
		return $models;
	}

	private static function elementor_posts( array $types, array $statuses ) {
		// Articles created by this plugin are not offered as models.
		return get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => $statuses,
				// Only run on the settings page, limited to 100 results.
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_elementor_data',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_flow_assistant_seo_language',
						'compare' => 'NOT EXISTS',
					),
				),
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		// Before 0.13.18 the Administrator box could not be unticked and was not saved: administrators were always allowed.
		if ( isset( $saved['allowed_roles'] ) && empty( $saved['roles_choice'] ) ) {
			$saved['allowed_roles'] = array_values( array_unique( array_merge( array( 'administrator' ), (array) $saved['allowed_roles'] ) ) );
		}
		return array_merge( self::defaults(), $saved );
	}

	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		// The values of the other modules are kept (for example the Pro settings, when the Pro modules are not installed).
		$out = get_option( self::OPTION, array() );
		$out = is_array( $out ) ? $out : array();

		$language        = isset( $input['language'] ) ? (string) $input['language'] : '';
		$out['language'] = array_key_exists( $language, self::languages() ) ? $language : $defaults['language'];

		$tone = isset( $input['tone'] ) ? sanitize_textarea_field( (string) $input['tone'] ) : '';
		if ( function_exists( 'mb_substr' ) ) {
			$tone = mb_substr( $tone, 0, self::TONE_MAX );
		} else {
			$tone = substr( $tone, 0, self::TONE_MAX );
		}
		$out['tone'] = $tone;

		$out['faq_accordion'] = ! empty( $input['faq_accordion'] );

		$length        = isset( $input['length'] ) ? (string) $input['length'] : '';
		$out['length'] = array_key_exists( $length, self::lengths() ) ? $length : $defaults['length'];

		$model                  = isset( $input['elementor_model'] ) ? absint( $input['elementor_model'] ) : 0;
		$out['elementor_model'] = ( $model && metadata_exists( 'post', $model, '_elementor_data' ) ) ? $model : 0;

		$out['elementor_layout'] = ( isset( $input['elementor_layout'] ) && 'sidebar' === $input['elementor_layout'] ) ? 'sidebar' : 'full';

		$out['hide_theme_title'] = ! empty( $input['hide_theme_title'] );

		$roles                = isset( $input['allowed_roles'] ) && is_array( $input['allowed_roles'] ) ? array_map( 'sanitize_key', $input['allowed_roles'] ) : array();
		$valid_roles          = array_keys( wp_roles()->get_names() );
		$out['allowed_roles'] = array_values( array_intersect( $roles, $valid_roles ) );
		// Nobody could generate articles any more: the administrators keep the access.
		if ( empty( $out['allowed_roles'] ) ) {
			$out['allowed_roles'] = array( 'administrator' );
		}
		$out['roles_choice'] = true;

		return (array) apply_filters( 'flow_assistant_seo_sanitize_settings', $out, $input );
	}

	/**
	 * The plugin has its own menu in the left bar: Settings first (the tone and
	 * instructions make the quality of the articles), then the generator, then
	 * the Freemius pages (Account, Contact). A user who may generate articles
	 * but not change the settings only sees the generator.
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Flow Assistant SEO', 'flow-assistant-seo' ),
			__( 'Flow Assistant SEO', 'flow-assistant-seo' ),
			Access::can_generate() ? 'edit_posts' : 'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-search',
			26
		);
		add_submenu_page(
			self::SLUG,
			__( 'Flow Assistant SEO', 'flow-assistant-seo' ),
			__( 'Settings', 'flow-assistant-seo' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Before 1.2.1 the pages were under Settings and Posts: the old addresses
	 * (bookmarks, links in e-mails) lead to the new ones.
	 */
	public static function redirect_old_pages() {
		global $pagenow;
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'options-general.php' === $pagenow && self::SLUG === $page ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( 'edit.php' === $pagenow && Generator_Page::SLUG === $page ) {
			wp_safe_redirect( Generator_Page::url() );
			exit;
		}
	}

	public static function enqueue( $hook ) {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'flow-assistant-seo-admin', FLOW_ASSISTANT_SEO_URL . 'admin/assets/css/admin.css', array(), FLOW_ASSISTANT_SEO_VERSION );
		}
	}

	/**
	 * Links under the plugin name, in the list of plugins: Settings, Deactivate,
	 * and in the free version "Get Flow Assistant SEO Pro" (in red, like other
	 * plugins do). Runs after Freemius, whose Upgrade and Opt In links are
	 * replaced by this single link.
	 */
	public static function action_links( $links ) {
		unset( $links['upgrade'] );
		foreach ( array_keys( $links ) as $key ) {
			if ( 0 === strpos( (string) $key, 'opt-in-or-opt-out' ) ) {
				unset( $links[ $key ] );
			}
		}

		$out = array( 'settings' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'flow-assistant-seo' ) . '</a>' );
		$out = array_merge( $out, $links );

		if ( function_exists( 'flow_assistant_seo_fs' ) && ! flow_assistant_seo_fs()->can_use_premium_code() ) {
			$out['get-pro'] = '<a href="' . esc_url( flow_assistant_seo_fs()->get_upgrade_url() ) . '" style="color:#93003c;font-weight:700;">' . esc_html__( 'Get Flow Assistant SEO Pro', 'flow-assistant-seo' ) . '</a>';
		}
		return $out;
	}

	/**
	 * Freemius translates its "Upgrade" menu as "Mise à jour" in French, which
	 * reads like "Update". The plugin gives it a clearer name.
	 */
	public static function rename_upgrade_menu() {
		if ( function_exists( 'flow_assistant_seo_fs' ) ) {
			flow_assistant_seo_fs()->override_i18n( array( 'upgrade' => __( 'Get Pro', 'flow-assistant-seo' ) ) );
		}
	}

	/**
	 * On activation: the welcome message is shown until the generator is opened or the message is dismissed.
	 */
	public static function activate() {
		update_option( self::WELCOME_OPTION, 1, false );
	}

	public static function dismiss_welcome() {
		if ( ! isset( $_GET['fas_welcome'] ) || 'dismiss' !== $_GET['fas_welcome'] ) {
			return;
		}
		if ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'fas_welcome' ) ) {
			delete_option( self::WELCOME_OPTION );
		}
	}

	public static function welcome_notice() {
		if ( ! get_option( self::WELCOME_OPTION ) || ! Access::can_generate() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, Generator_Page::SLUG ) ) {
			return;
		}
		$dismiss = wp_nonce_url( add_query_arg( 'fas_welcome', 'dismiss' ), 'fas_welcome' );
		$admin = current_user_can( 'manage_options' );
		echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'Flow Assistant SEO is installed.', 'flow-assistant-seo' ) . '</strong> ';
		if ( $admin ) {
			echo esc_html__( 'Everything is in the "Flow Assistant SEO" menu of the left bar. Start with the settings: language, length and above all "Tone and instructions for all articles" (your audience, your expertise, your style). This is what makes the articles fit your site. Then open "Generate an article".', 'flow-assistant-seo' ) . '</p><p>';
			echo '<a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( '1. Set up the plugin', 'flow-assistant-seo' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( Generator_Page::url() ) . '">' . esc_html__( '2. Generate my first article', 'flow-assistant-seo' ) . '</a> ';
		} else {
			echo esc_html__( 'The article generator is in the "Flow Assistant SEO" menu of the left bar.', 'flow-assistant-seo' ) . '</p><p>';
			echo '<a class="button button-primary" href="' . esc_url( Generator_Page::url() ) . '">' . esc_html__( 'Generate my first article', 'flow-assistant-seo' ) . '</a> ';
		}
		echo '<a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Hide this message', 'flow-assistant-seo' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * "Support" link under the description of the plugin, in the list of plugins.
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( FLOW_ASSISTANT_SEO_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( FLOW_ASSISTANT_SEO_SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'flow-assistant-seo' ) . '</a>';
		}
		return $links;
	}

	/**
	 * "Need help?" line with the support e-mail address, shown on the plugin screens.
	 */
	public static function support_notice() {
		$email = FLOW_ASSISTANT_SEO_SUPPORT_EMAIL;
		echo '<p class="fas-support">';
		echo esc_html__( 'Need help? Write to', 'flow-assistant-seo' ) . ' ';
		echo '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>. ';
		echo esc_html__( 'Never send your API key or your passwords.', 'flow-assistant-seo' );
		echo '</p>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'flow-assistant-seo' ) );
		}
		include FLOW_ASSISTANT_SEO_DIR . 'admin/views/settings.php';
	}
}
