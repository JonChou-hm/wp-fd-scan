<?php
/**
 * Admin bootstrap.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
final class Admin {

	/**
	 * Initialize admin components.
	 *
	 * @return void
	 */
	public function init(): void {
		$menu                     = new Menu();
		$assets                   = new Assets();
		$settings                 = new Settings();
		$connection_handler       = new ConnectionHandler();
		$template_handler         = new TemplateHandler();
		$cart_handler             = new CartHandler();
		$payment_recovery_handler = new PaymentRecoveryHandler();
		$cod_handler              = new CODHandler();
		$campaign_handler         = new CampaignHandler();

		$menu->init();
		$assets->init();
		$settings->init();
		$connection_handler->init();
		$template_handler->init();
		$cart_handler->init();
		$payment_recovery_handler->init();
		$cod_handler->init();
		$campaign_handler->init();
	}
}
