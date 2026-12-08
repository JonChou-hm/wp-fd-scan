<?php
/**
 * Widget Template: Banner Strip
 *
 * Used by [jobmo_banner] shortcode.
 * Horizontal banner — great for headers, between content, above/below posts.
 *
 * @var array  $jobmo_widget_job   Single normalized job array.
 * @var string $jobmo_widget_label Label text (e.g. "Featured Job").
 * @var string $jobmo_widget_theme 'light', 'dark', or 'accent'.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$jobmo_w_theme = isset( $jobmo_widget_theme ) ? $jobmo_widget_theme : 'accent';
$jobmo_w_label = isset( $jobmo_widget_label ) ? $jobmo_widget_label : '';
$jobmo_w_job   = $jobmo_widget_job;

// Salary.
$jobmo_w_sal     = '';
$jobmo_w_sal_min = isset( $jobmo_w_job['salary_min'] ) ? (float) $jobmo_w_job['salary_min'] : 0;
$jobmo_w_sal_max = isset( $jobmo_w_job['salary_max'] ) ? (float) $jobmo_w_job['salary_max'] : 0;
$jobmo_w_curr    = ! empty( $jobmo_w_job['salary_curr'] ) ? $jobmo_w_job['salary_curr'] : 'USD';
$jobmo_w_sym     = 'INR' === strtoupper( $jobmo_w_curr ) ? '₹' : '$';

if ( $jobmo_w_sal_min > 0 && $jobmo_w_sal_max > 0 ) {
    $jobmo_w_sal = $jobmo_w_sym . number_format( $jobmo_w_sal_min ) . ' - ' . $jobmo_w_sym . number_format( $jobmo_w_sal_max );
} elseif ( $jobmo_w_sal_min > 0 ) {
    $jobmo_w_sal = $jobmo_w_sym . number_format( $jobmo_w_sal_min ) . '+';
} elseif ( $jobmo_w_sal_max > 0 ) {
    $jobmo_w_sal = esc_html__( 'Up to', 'job-monetizer' ) . ' ' . $jobmo_w_sym . number_format( $jobmo_w_sal_max );
}

// Location.
$jobmo_w_loc_parts = array_filter( [
    $jobmo_w_job['city'] ?? '',
    $jobmo_w_job['state'] ?? '',
    $jobmo_w_job['country'] ?? '',
] );
$jobmo_w_loc = implode( ', ', $jobmo_w_loc_parts );
?>
<div class="jobmo-w jobmo-w-banner jobmo-w-banner--<?php echo esc_attr( $jobmo_w_theme ); ?>">
    <?php if ( ! empty( $jobmo_w_label ) ) : ?>
        <span class="jobmo-w-banner__label">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
            <?php echo esc_html( $jobmo_w_label ); ?>
        </span>
    <?php endif; ?>

    <div class="jobmo-w-banner__logo">
        <?php if ( ! empty( $jobmo_w_job['logo'] ) ) : ?>
            <img src="<?php echo esc_url( $jobmo_w_job['logo'] ); ?>"
                 alt="<?php echo esc_attr( $jobmo_w_job['company'] ?? '' ); ?>"
                 loading="lazy" width="36" height="36"/>
        <?php else : ?>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
        <?php endif; ?>
    </div>

    <div class="jobmo-w-banner__info">
        <a href="<?php echo esc_url( home_url( '/job/' . ( $jobmo_w_job['slug'] ?? '' ) . '/' ) ); ?>" class="jobmo-w-banner__title-link"><?php echo esc_html( $jobmo_w_job['title'] ?? '' ); ?></a>
        <span class="jobmo-w-banner__meta">
            <?php echo esc_html( $jobmo_w_job['company'] ?? '' ); ?>
            <?php if ( ! empty( $jobmo_w_loc ) ) : ?>
                <span class="jobmo-w-banner__sep">&middot;</span>
                <?php echo esc_html( $jobmo_w_loc ); ?>
            <?php endif; ?>
            <?php if ( ! empty( $jobmo_w_sal ) ) : ?>
                <span class="jobmo-w-banner__sep">&middot;</span>
                <strong><?php echo esc_html( $jobmo_w_sal ); ?></strong>
            <?php endif; ?>
        </span>
    </div>

    <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
       class="jobmo-w-banner__apply jobmo-w-apply-btn"
       target="_blank"
       data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
       data-job-id="<?php echo esc_attr( $jobmo_w_job['id'] ?? '' ); ?>"
       data-click-type="<?php echo esc_attr( ! empty( $jobmo_w_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
       data-job-title="<?php echo esc_attr( $jobmo_w_job['title'] ?? '' ); ?>"
       data-location="<?php echo esc_attr( $jobmo_w_loc ); ?>"
       rel="noopener noreferrer nofollow">
        <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17l9.2-9.2M17 17V7H7"/></svg>
    </a>
</div>
