<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="d4p-content">
    <div class="d4p-cards-wrapper">
		<?php 
include 'content-dashboard-status.php';
include BREADCRUMBSPRESS_PATH . 'forms/content-dashboard-pro.php';
include 'content-dashboard-integration.php';
include 'content-dashboard-notices.php';
?>
    </div>
</div>
