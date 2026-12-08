<?php
/**
 * Deleting the plugin removes its key, its settings and each user's answer to the review
 * question from this WordPress install only.
 *
 * The account on the service stays (plan, subscription, credits, billing details, reports), so
 * installing the plugin again and pressing Connect brings it all back. Deleting the data is a
 * separate, explicit step: Disconnect and delete data on the plugin's Settings screen.
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-auditra-cro-api.php';

// Local only: no call to the service.
Auditra_Cro_Api::forget();

// Each user's answer to the review question.
delete_metadata( 'user', 0, 'auditra_cro_review', '', true );
