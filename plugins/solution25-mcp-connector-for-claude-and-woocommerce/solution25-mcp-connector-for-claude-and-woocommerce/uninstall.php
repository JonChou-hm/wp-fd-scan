<?php
/**
 * Runs when the plugin is deleted: ends every connection and removes its keys,
 * key users and key roles. It leaves only the s25_aic_uninstalled option on each
 * site, so a request still running from before cannot create a key there;
 * activating the plugin again removes it.
 *
 * Deactivating the plugin keeps the connections and their keys, but the key
 * users have no capabilities while it is inactive, so WooCommerce refuses the
 * assistants until it is activated again. Disconnect ends access for good.
 *
 * @package Solution25\AiConnector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-permissions.php';
require_once __DIR__ . '/includes/class-secret-box.php';
require_once __DIR__ . '/includes/class-api-keys.php';
require_once __DIR__ . '/includes/class-key-user.php';
require_once __DIR__ . '/includes/class-connections.php';
require_once __DIR__ . '/includes/class-gateway-answer.php';
require_once __DIR__ . '/includes/class-gateway.php';
require_once __DIR__ . '/includes/class-connector.php';

Solution25\AiConnector\Connector::disconnect_everywhere_for_uninstall();
