<?php
/**
 * Admin controller.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Admin {

	const SLUG          = 'truce-label-ads';
	const SLUG_SETTINGS = 'truce-label-ads-settings';

	/**
	 * Screen hook suffixes (to gate asset loading).
	 *
	 * @var array
	 */
	protected $hooks = array();

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . TLADS_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Register admin menu.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hooks['main'] = add_menu_page(
			__( 'Truce Label Ads', 'truce-label-ads' ),
			__( 'Truce Ads', 'truce-label-ads' ),
			TLADS_CAP,
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-megaphone',
			58
		);

		add_submenu_page( self::SLUG, __( 'Ad Units', 'truce-label-ads' ), __( 'Ad Units', 'truce-label-ads' ), TLADS_CAP, self::SLUG, array( $this, 'render_page' ) );

		$this->hooks['settings'] = add_submenu_page(
			self::SLUG,
			__( 'Settings', 'truce-label-ads' ),
			__( 'Settings', 'truce-label-ads' ),
			TLADS_CAP,
			self::SLUG_SETTINGS,
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Enqueue admin assets only on plugin screens.
	 *
	 * @param string $hook Current screen hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'tlads-admin', TLADS_URL . 'assets/css/admin.css', array(), TLADS_VERSION );
		wp_enqueue_script( 'tlads-admin', TLADS_URL . 'assets/js/admin.js', array(), TLADS_VERSION, true );

		// Media picker for banner images.
		if ( $hook === $this->hooks['main'] ) {
			wp_enqueue_media();
		}

		wp_localize_script(
			'tlads-admin',
			'TLAdsAdmin',
			array(
				'i18n' => array(
					'confirmDelete' => __( 'Delete this ad unit?', 'truce-label-ads' ),
					'selectImage'   => __( 'Select image', 'truce-label-ads' ),
					'useImage'      => __( 'Use this image', 'truce-label-ads' ),
					'copied'        => __( 'Copied!', 'truce-label-ads' ),
				),
			)
		);
	}

	/**
	 * Capability guard helper.
	 *
	 * @return bool
	 */
	protected function can() {
		return current_user_can( TLADS_CAP );
	}

	/* --------------------------------------------------------------------- */
	/* Save handlers                                                          */
	/* --------------------------------------------------------------------- */

	/**
	 * Handle form submissions.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( empty( $_POST['tlads_save'] ) || ! $this->can() ) {
			return;
		}
		$what = sanitize_key( wp_unslash( $_POST['tlads_save'] ) );
		check_admin_referer( 'tlads_save_' . $what );

		if ( 'unit' === $what ) {
			$id = isset( $_POST['unit_id'] ) ? absint( $_POST['unit_id'] ) : 0;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is validated/sanitized in TLAds_Settings::sanitize_unit().
			$posted = isset( $_POST['unit'] ) ? (array) wp_unslash( $_POST['unit'] ) : array();
			$this->save_unit( $id, $posted );
		} elseif ( 'settings' === $what ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is validated/sanitized in TLAds_Settings::sanitize().
			$posted = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array();
			$this->save_settings( $posted );
		}
	}

	/**
	 * Save a single unit.
	 *
	 * @param int   $id     Unit id (0 to create a new one).
	 * @param array $posted Raw, unslashed unit fields (validated on save).
	 * @return void
	 */
	protected function save_unit( $id, array $posted ) {
		if ( $id < 1 ) {
			$id = TLAds_Settings::next_id();
		}

		$settings                 = TLAds_Settings::all();
		$settings['units'][ $id ] = $posted;
		TLAds_Settings::save( TLAds_Settings::sanitize( $settings ) );

		wp_safe_redirect( $this->page_url( self::SLUG, array( 'edit' => $id, 'msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * Save global settings.
	 *
	 * @param array $posted Raw, unslashed settings (validated on save).
	 * @return void
	 */
	protected function save_settings( array $posted ) {
		$settings           = TLAds_Settings::all();
		$settings['global'] = $posted;
		TLAds_Settings::save( TLAds_Settings::sanitize( $settings ) );

		wp_safe_redirect( $this->page_url( self::SLUG_SETTINGS, array( 'msg' => 'saved' ) ) );
		exit;
	}

	/* --------------------------------------------------------------------- */
	/* Row actions (add / delete / toggle)                                    */
	/* --------------------------------------------------------------------- */

	/**
	 * Handle add / delete / toggle actions.
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( empty( $_GET['tlads_action'] ) || ! $this->can() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['tlads_action'] ) );
		$id     = isset( $_GET['unit'] ) ? (int) $_GET['unit'] : 0;

		check_admin_referer( 'tlads_' . $action . '_' . $id );

		$settings = TLAds_Settings::all();

		switch ( $action ) {
			case 'add':
				$new_id                        = TLAds_Settings::next_id();
				$settings['units'][ $new_id ]  = TLAds_Settings::default_unit( $new_id );
				TLAds_Settings::save( TLAds_Settings::sanitize( $settings ) );
				wp_safe_redirect( $this->page_url( self::SLUG, array( 'edit' => $new_id, 'msg' => 'created' ) ) );
				exit;

			case 'delete':
				if ( isset( $settings['units'][ $id ] ) ) {
					unset( $settings['units'][ $id ] );
					TLAds_Settings::save( TLAds_Settings::sanitize( $settings ) );
				}
				wp_safe_redirect( $this->page_url( self::SLUG, array( 'msg' => 'deleted' ) ) );
				exit;

			case 'toggle':
				if ( isset( $settings['units'][ $id ] ) ) {
					$settings['units'][ $id ]['enabled'] = empty( $settings['units'][ $id ]['enabled'] ) ? 1 : 0;
					TLAds_Settings::save( TLAds_Settings::sanitize( $settings ) );
				}
				wp_safe_redirect( $this->page_url( self::SLUG, array( 'msg' => 'updated' ) ) );
				exit;
		}
	}

	/* --------------------------------------------------------------------- */
	/* Views                                                                  */
	/* --------------------------------------------------------------------- */

	/**
	 * Render the main page (list or editor).
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! $this->can() ) {
			return;
		}
		$admin    = $this;
		$settings = TLAds_Settings::all();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$edit = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;

		echo '<div class="wrap tlads-wrap">';
		$this->topbar( 'units' );

		if ( $edit ) {
			$unit = isset( $settings['units'][ $edit ] ) ? $settings['units'][ $edit ] : TLAds_Settings::default_unit( $edit );
			require TLADS_DIR . 'admin/views/unit-edit.php';
		} else {
			require TLADS_DIR . 'admin/views/units.php';
		}
		echo '</div>';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_settings() {
		if ( ! $this->can() ) {
			return;
		}
		$admin    = $this;
		$settings = TLAds_Settings::all();

		echo '<div class="wrap tlads-wrap">';
		$this->topbar( 'settings' );
		require TLADS_DIR . 'admin/views/settings.php';
		echo '</div>';
	}

	/**
	 * Output the gradient topbar + tabs.
	 *
	 * @param string $active Active tab key.
	 * @return void
	 */
	protected function topbar( $active ) {
		$tabs = array(
			'units'    => array( 'label' => __( 'Ad Units', 'truce-label-ads' ), 'url' => $this->page_url( self::SLUG ), 'icon' => 'megaphone' ),
			'settings' => array( 'label' => __( 'Settings', 'truce-label-ads' ), 'url' => $this->page_url( self::SLUG_SETTINGS ), 'icon' => 'admin-generic' ),
		);
		echo '<div class="tlads-topbar">';
		echo '<div class="tlads-brand"><span class="dashicons dashicons-megaphone"></span> <strong>Truce Label Ads</strong> <span class="tlads-ver">v' . esc_html( TLADS_VERSION ) . '</span></div>';
		echo '<nav class="tlads-tabs">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a class="tlads-tab%1$s" href="%2$s"><span class="dashicons dashicons-%3$s"></span> %4$s</a>',
				$active === $key ? ' active' : '',
				esc_url( $tab['url'] ),
				esc_attr( $tab['icon'] ),
				esc_html( $tab['label'] )
			);
		}
		echo '</nav></div>';
	}

	/**
	 * Admin notices for saved/deleted actions.
	 *
	 * @return void
	 */
	public function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::SLUG !== $page && self::SLUG_SETTINGS !== $page ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
		$map = array(
			'saved'   => __( 'Saved.', 'truce-label-ads' ),
			'created' => __( 'Ad unit created. Choose a network and enter your IDs.', 'truce-label-ads' ),
			'deleted' => __( 'Ad unit deleted.', 'truce-label-ads' ),
			'updated' => __( 'Updated.', 'truce-label-ads' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $map[ $msg ] ) );
		}
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = $this->page_url( self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Ad Units', 'truce-label-ads' ) . '</a>' );
		return $links;
	}

	/**
	 * Build an admin page URL.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public function page_url( $slug, $args = array() ) {
		$args = array_merge( array( 'page' => $slug ), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Nonced action URL.
	 *
	 * @param string $action Action key.
	 * @param int    $id     Unit id.
	 * @return string
	 */
	public function action_url( $action, $id ) {
		$url = $this->page_url( self::SLUG, array( 'tlads_action' => $action, 'unit' => $id ) );
		return wp_nonce_url( $url, 'tlads_' . $action . '_' . $id );
	}
}
