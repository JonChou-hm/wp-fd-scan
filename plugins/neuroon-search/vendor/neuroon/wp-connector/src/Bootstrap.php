<?php

namespace Neuroon\Connector;

defined( 'ABSPATH' ) || exit;

final class Bootstrap {
	private static $scheduled = false;
	private static $booted    = false;

	public static function schedule(): void {
		if ( self::$scheduled ) {
			return;
		}
		self::$scheduled = true;
		if ( did_action( 'plugins_loaded' ) && ! doing_action( 'plugins_loaded' ) ) {
			self::boot();
			return;
		}
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 5 );
	}

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		Connector::registry()->boot();
		Connector::connection()->boot();
		add_action( 'init', array( Container::instance()->get( 'connection.migration' ), 'run' ), 5 );
		add_action( 'init', array( Store\Schema::class, 'maybe_install' ), 6 );
		Connector::capabilities()->boot();
		Connector::consent()->merchant()->boot();
		add_action( 'init', array( Support\Translations::class, 'load' ), 1 );
		Connector::admin()->boot();
		Container::instance()->get( 'deliveries' )->boot( Connector::admin() );
		Container::instance()->get( 'deliverer' )->boot();
		Container::instance()->get( 'sweeper' )->boot();
		Container::instance()->get( 'privacy' )->boot();
		Container::instance()->get( 'policy_text' )->boot();
		Container::instance()->get( 'oauth' )->boot();
		Container::instance()->get( 'verification_tag' )->boot();
		Container::instance()->get( 'coexistence_notice' )->boot();
		Container::instance()->get( 'visitor_cookie' )->boot();
		Container::instance()->get( 'visitor_endpoint' )->boot();
		Container::instance()->get( 'cookie_info' )->boot();
		Container::instance()->get( 'widget_bridge' )->boot();
		if ( class_exists( 'WooCommerce' ) ) {
			Container::instance()->get( 'reconciler' )->boot();
			Connector::tracker()->register( Container::instance()->get( 'order_placed' ) );
			Connector::tracker()->register( Container::instance()->get( 'order_paid' ) );
			Connector::tracker()->register( Container::instance()->get( 'order_refunded' ) );
			Container::instance()->get( 'order_history' )->boot();
			Container::instance()->get( 'history_card' )->boot( Connector::admin() );
			Connector::tracker()->register( Container::instance()->get( 'cart_fact' ) );
		}
		Connector::tracker()->register( Container::instance()->get( 'identification' ) );
		Connector::tracker()->register( Container::instance()->get( 'capture_fact' ) );
		Connector::tracker()->boot();
		do_action( 'neuroon_connector_ready' );
	}

	public static function reset(): void {
		self::$scheduled = false;
		self::$booted    = false;
	}
}
