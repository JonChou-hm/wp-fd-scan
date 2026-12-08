<?php
/**
 * Removes plugin data on uninstall.
 *
 * The wholesale_customer role is kept, because users may still be assigned to it.
 *
 * @package WholesaleOrderRules
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wsor_rules' );
