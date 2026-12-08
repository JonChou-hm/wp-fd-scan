<?php
/**
 * Improve: the guided run from "what is wrong" to "here is the work, approve it".
 *
 * All of it is the island: the pipeline moves while the customer watches.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service checks the site, compares it with what a complete page covers, and writes the missing parts.', 'studiometa-seo-audit-fix' ) );
	return;
}
?>
<div id="smseo-improve" class="smseo-island">
	<div class="smseo-island-fallback">
		<div class="smseo-skeleton-rows" aria-hidden="true"><span></span><span></span><span></span></div>
	</div>
</div>
