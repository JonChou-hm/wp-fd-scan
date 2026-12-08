<?php
/**
 * The license status vocabulary, shared across the client.
 *
 * One place naming the statuses the server can return (plus the client-only
 * "none" for no key), so the controller, the grace logic (#80), and the
 * feature gate (#81) never disagree on a string literal. Pure constants.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License status names.
 */
class ABDS_SEO_License_Status_Names {

	const ACTIVE     = 'active';
	const EXPIRED    = 'expired';
	const REVOKED    = 'revoked';
	const NOT_FOUND  = 'not_found';
	const SITE_LIMIT = 'site_limit_reached';

	/**
	 * Client-only: no key has been entered on this site.
	 */
	const NONE = 'none';
}
