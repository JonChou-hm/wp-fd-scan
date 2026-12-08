<?php
/**
 * Main plugin class.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter {

	/** @var Owldraft_Newsletter|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		Owldraft_Newsletter_Subscribers::maybe_install();
		Owldraft_Newsletter_Stats::maybe_install();

		new Owldraft_Newsletter_Login();
		new Owldraft_Newsletter_Subscribe();
		new Owldraft_Newsletter_Setup();
		new Owldraft_Newsletter_Sync();
		new Owldraft_Newsletter_Editor();
		new Owldraft_Newsletter_Send();
		new Owldraft_Newsletter_Webhook();
		new Owldraft_Newsletter_Stats();
		new Owldraft_Newsletter_Watch();

		if ( is_admin() ) {
			new Owldraft_Newsletter_Admin();
			new Owldraft_Newsletter_Design_Admin();
			new Owldraft_Newsletter_Subscribers_Admin();
			new Owldraft_Newsletter_Import_Admin();
			new Owldraft_Newsletter_Stats_Admin();
		}
	}
}
