<?php
/**
 * No jobs found template.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="jobmo-container jobmo-no-jobs">
    <div class="jobmo-no-jobs__content">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
        </svg>
        <h3><?php esc_html_e( 'No jobs found', 'job-monetizer' ); ?></h3>
        <p><?php esc_html_e( 'Try adjusting your search criteria or check back later for new listings.', 'job-monetizer' ); ?></p>
    </div>
</div>
