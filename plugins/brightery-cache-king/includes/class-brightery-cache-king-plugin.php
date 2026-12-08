<?php
/**
 * Main plugin coordinator.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Plugin {
	/** @var self|null */
	private static $instance;

	/** @var BRIGHTERY_CACHE_KING_Cache */
	private $cache;

	/** @var BRIGHTERY_CACHE_KING_Admin|null */
	private $admin;

	/** @var BRIGHTERY_CACHE_KING_Warmer */
	private $warmer;

	/** @return self */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Start the runtime. */
	private function __construct() {
		$this->cache = new BRIGHTERY_CACHE_KING_Cache();
		$this->cache->hooks();
		$this->warmer = new BRIGHTERY_CACHE_KING_Warmer();
		$this->warmer->hooks();

		$this->admin = new BRIGHTERY_CACHE_KING_Admin();
		$this->admin->hooks();

		add_action( 'init', array( $this, 'maybe_upgrade' ), 1 );
	}

	/** Refresh generated integration files after a plugin update. */
	public function maybe_upgrade() {
		if ( BRIGHTERY_CACHE_KING_VERSION === (string) get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_VERSION, '' ) ) {
			return;
		}

		BRIGHTERY_CACHE_KING_Installer::setup();
		BRIGHTERY_CACHE_KING_Warmer::token();
		BRIGHTERY_CACHE_KING_Warmer::schedule_home();
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_VERSION, BRIGHTERY_CACHE_KING_VERSION, false );
	}
}
