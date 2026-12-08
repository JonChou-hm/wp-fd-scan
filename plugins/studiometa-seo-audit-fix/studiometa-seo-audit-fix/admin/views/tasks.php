<?php
/**
 * Tasks: one list of everything worth doing, and who does it.
 *
 * All of it is the island; the list comes from SMSEO_Tasks::fetch().
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service builds the task list from your audit, Search Console and the AI answers.', 'studiometa-seo-audit-fix' ) );
	return;
}
?>
<div id="smseo-tasks" class="smseo-island">
	<div class="smseo-island-fallback">
		<div class="smseo-skeleton-rows" aria-hidden="true"><span></span><span></span><span></span></div>
	</div>
</div>
