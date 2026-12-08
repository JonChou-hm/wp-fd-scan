<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Zake_Plugin_Editions {

	const PENDING = 'zake_edition_pending';
	const CATALOG = array(
		'backup' => array( 'zake-backup/zake-backup.php' => 'lite', 'zake-backup-pro/zake-backup-pro.php' => 'pro' ),
		'hover' => array( 'image-hover-effects-mbengue/image-hover-effects-mbengue.php' => 'lite', 'image-hover-mbengue-pro/image-hover-mbengue-pro.php' => 'pro' ),
		'gpsr' => array( 'zake-gpsr-lite/zake-gpsr-lite.php' => 'lite', 'gpsr-woocommerce/gpsr-woocommerce.php' => 'pro' ),
		'orderproof' => array( 'zake-order-evidence-vault/zake-order-evidence-vault.php' => 'lite', 'orderproof-vault/orderproof-vault.php' => 'pro', 'orderproof-vault-lite/orderproof-vault.php' => 'lite', 'orderproof-vault-pro/orderproof-vault.php' => 'pro', 'orderproof-vault-marketplace/orderproof-vault.php' => 'pro' ),
	);

	private static $plugins = array();
	private static $booted = array();

	public static function register( $family, $edition, $file, $loaded = false, $activation = null, $cron = array() ) {
		$plugin = plugin_basename( $file );
		if ( ! self::$plugins ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'finish' ), 1 );
			add_action( 'admin_init', array( __CLASS__, 'reconcile' ), 1 );
			add_action( 'wp_loaded', array( __CLASS__, 'reconcile' ), 1 );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
			add_action( 'pre_uninstall_plugin', array( __CLASS__, 'protect_uninstall' ) );
		}
		self::$plugins[ $family ][ $plugin ] = array( 'edition' => $edition, 'activation' => $activation );
		register_activation_hook( $file, function( $network_wide ) use ( $family, $plugin ) {
			self::activate( $family, $plugin, $network_wide );
		} );
		register_deactivation_hook( $file, function() use ( $cron, $family, $plugin ) {
			$catalog = self::catalog( $family );
			foreach ( self::active( $family ) as $peer ) {
				if ( $peer !== $plugin && 'pro' === $catalog[ $peer ] ) {
					return;
				}
			}
			foreach ( $cron as $hook ) {
				wp_clear_scheduled_hook( $hook );
			}
		} );
		$active = self::active( $family );
		if ( $loaded || isset( self::$booted[ $family ] ) || ( $active && reset( $active ) !== $plugin ) ) {
			return false;
		}
		self::$booted[ $family ] = $plugin;
		return true;
	}

	private static function catalog( $family ) {
		$catalog = self::CATALOG[ $family ];
		foreach ( self::$plugins[ $family ] ?? array() as $file => $config ) {
			$catalog[ $file ] = $config['edition'];
		}
		return $catalog;
	}

	private static function active( $family ) {
		$network = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		$catalog = self::catalog( $family );
		$active = array_values( array_intersect( array_unique( array_merge( array_keys( $network ), (array) get_option( 'active_plugins', array() ) ) ), array_keys( $catalog ) ) );
		$hover_pro = 'image-hover-mbengue-pro/image-hover-mbengue-pro.php';
		if ( 'hover' === $family && in_array( $hover_pro, $active, true ) && in_array( 'image-hover-effects-mbengue/image-hover-effects-mbengue.php', $active, true ) ) {
			$header = get_file_data( WP_PLUGIN_DIR . '/' . $hover_pro, array( 'Version' => 'Version' ) );
			if ( version_compare( $header['Version'], '1.1.0', '<' ) ) {
				$active = array_values( array_diff( $active, array( $hover_pro ) ) );
			}
		}
		usort( $active, function( $a, $b ) use ( $network, $catalog ) {
			$rank_a = ( isset( $network[ $a ] ) ? 2 : 0 ) + ( 'pro' === $catalog[ $a ] ? 1 : 0 );
			$rank_b = ( isset( $network[ $b ] ) ? 2 : 0 ) + ( 'pro' === $catalog[ $b ] ? 1 : 0 );
			return $rank_b <=> $rank_a ?: strcmp( $a, $b );
		} );
		return $active;
	}

	public static function activate( $family, $plugin, $network_wide ) {
		$others = array_values( array_diff( self::active( $family ), array( $plugin ) ) );
		$network = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		if ( ! $network_wide && array_intersect( $others, array_keys( $network ) ) ) {
			wp_die( esc_html__( 'Another edition is network-active. Switch editions from Network Admin rather than overriding a network plugin on one site.', 'zake-backup' ) );
		}
		if ( $others ) {
			deactivate_plugins( $others, false, $network_wide ? null : false );
		}
		$pending = (array) get_option( self::PENDING, array() );
		$pending[ $family ] = $plugin;
		update_option( self::PENDING, $pending, false );
		if ( $others && get_current_user_id() ) {
			set_transient( 'zake_edition_notice_' . get_current_user_id(), true, 5 * MINUTE_IN_SECONDS );
		}
	}

	public static function finish() {
		$pending = (array) get_option( self::PENDING, array() );
		$updated = $pending;
		foreach ( $pending as $family => $plugin ) {
			if ( ( self::$booted[ $family ] ?? '' ) !== $plugin || ! isset( self::$plugins[ $family ][ $plugin ] ) ) {
				continue;
			}
			$active = self::active( $family );
			if ( ! $active || reset( $active ) !== $plugin ) {
				continue;
			}
			$callback = self::$plugins[ $family ][ $plugin ]['activation'];
			if ( is_callable( $callback ) ) {
				call_user_func( $callback );
			}
			unset( $updated[ $family ] );
		}
		if ( $updated !== $pending ) {
			update_option( self::PENDING, $updated, false );
		}
	}

	public static function reconcile() {
		foreach ( array_keys( self::$plugins ) as $family ) {
			$active = self::active( $family );
			if ( count( $active ) > 1 && isset( self::$plugins[ $family ][ reset( $active ) ] ) ) {
				if ( ! function_exists( 'deactivate_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				self::activate( $family, reset( $active ), isset( get_site_option( 'active_sitewide_plugins', array() )[ reset( $active ) ] ) );
			}
		}
	}

	public static function installed_peer( $family, $plugin ) {
		foreach ( self::catalog( $family ) as $peer => $edition ) {
			if ( $peer !== $plugin && is_file( WP_PLUGIN_DIR . '/' . $peer ) ) {
				return true;
			}
		}
		return false;
	}

	public static function protect_uninstall( $plugin ) {
		if ( ! isset( self::catalog( 'orderproof' )[ $plugin ] ) ) {
			return;
		}
		$others = array_diff( self::active( 'orderproof' ), array( $plugin ) );
		if ( $others ) {
			$header = get_file_data( WP_PLUGIN_DIR . '/' . $plugin, array( 'Version' => 'Version' ) );
			if ( ( class_exists( 'OPV_Settings', false ) || class_exists( 'ZOEV_Settings', false ) ) && version_compare( $header['Version'], '1.0.5', '<' ) ) {
				wp_die( esc_html__( 'Update the inactive OrderProof edition before removing it. Its older uninstaller cannot safely run beside the active edition. Shared evidence has not been deleted.', 'zake-backup' ) );
			}
			$settings = (array) get_option( 'opv_settings', array() );
			$settings['delete_data_on_uninstall'] = 0;
			add_filter( 'pre_option_opv_settings', function( $pre ) use ( $plugin, $settings ) {
				return defined( 'WP_UNINSTALL_PLUGIN' ) && WP_UNINSTALL_PLUGIN === $plugin ? $settings : $pre;
			} );
		}
	}

	public static function notice() {
		$key = 'zake_edition_notice_' . get_current_user_id();
		if ( current_user_can( 'activate_plugins' ) && get_transient( $key ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Edition changed. Only the selected edition is active. Shared data and Pro settings are preserved. The inactive copy can be removed from Plugins.', 'zake-backup' ) . '</p></div>';
		}
	}
}
