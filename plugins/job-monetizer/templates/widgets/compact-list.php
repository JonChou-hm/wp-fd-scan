<?php
/**
 * Widget Template: Compact List
 *
 * Used by the classic widget and [jobmo_widget] shortcode.
 * Shows a vertical list of jobs — title, company, salary, apply link.
 *
 * @var array  $jobmo_widget_jobs  Array of normalized job arrays.
 * @var string $jobmo_widget_title Optional heading (shortcode only).
 * @var string $jobmo_widget_theme 'light' or 'dark'.
 * @var string $jobmo_widget_style 'compact' or 'card' (classic widget only).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$jobmo_w_theme = isset( $jobmo_widget_theme ) ? $jobmo_widget_theme : 'light';
$jobmo_w_title = isset( $jobmo_widget_title ) ? $jobmo_widget_title : '';
?>
<div class="jobmo-w jobmo-w-list jobmo-w--<?php echo esc_attr( $jobmo_w_theme ); ?>">

    <?php if ( ! empty( $jobmo_w_title ) ) : ?>
        <div class="jobmo-w-list__header">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" stroke="none"><path d="M20 6h-4V4c0-1.11-.89-2-2-2h-4c-1.11 0-2 .89-2 2v2H4c-1.11 0-2 .89-2 2v11c0 1.11.89 2 2 2h16c1.11 0 2-.89 2-2V8c0-1.11-.89-2-2-2zm-6 0h-4V4h4v2z"/></svg>
            <span class="jobmo-w-list__title"><?php echo esc_html( $jobmo_w_title ); ?></span>
        </div>
    <?php endif; ?>

    <ul class="jobmo-w-list__items">
        <?php foreach ( $jobmo_widget_jobs as $jobmo_w_job ) :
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
            ] );
            $jobmo_w_loc = implode( ', ', $jobmo_w_loc_parts );
            ?>
            <li class="jobmo-w-list__item">
                <div class="jobmo-w-list__item-logo">
                    <?php if ( ! empty( $jobmo_w_job['logo'] ) ) : ?>
                        <img src="<?php echo esc_url( $jobmo_w_job['logo'] ); ?>"
                             alt="<?php echo esc_attr( $jobmo_w_job['company'] ?? '' ); ?>"
                             loading="lazy" width="36" height="36"/>
                    <?php else : ?>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    <?php endif; ?>
                </div>

                <div class="jobmo-w-list__item-info">
                    <a href="<?php echo esc_url( home_url( '/job/' . ( $jobmo_w_job['slug'] ?? '' ) . '/' ) ); ?>" class="jobmo-w-list__item-title-link"><?php echo esc_html( $jobmo_w_job['title'] ?? '' ); ?></a>
                    <span class="jobmo-w-list__item-company"><?php echo esc_html( $jobmo_w_job['company'] ?? '' ); ?></span>

                    <div class="jobmo-w-list__item-meta">
                        <?php if ( ! empty( $jobmo_w_loc ) ) : ?>
                            <span class="jobmo-w-list__meta-tag">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 110-5 2.5 2.5 0 010 5z"/></svg>
                                <?php echo esc_html( $jobmo_w_loc ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_w_sal ) ) : ?>
                            <span class="jobmo-w-list__meta-tag jobmo-w-list__meta-tag--salary">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
                                <?php echo esc_html( $jobmo_w_sal ); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
                   class="jobmo-w__apply jobmo-w-apply-btn"
                   target="_blank"
                   data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
                   data-job-id="<?php echo esc_attr( $jobmo_w_job['id'] ?? '' ); ?>"
                   data-click-type="<?php echo esc_attr( ! empty( $jobmo_w_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
                   data-job-title="<?php echo esc_attr( $jobmo_w_job['title'] ?? '' ); ?>"
                   data-location="<?php echo esc_attr( $jobmo_w_loc ); ?>"
                   rel="noopener noreferrer nofollow"
                   aria-label="<?php esc_attr_e( 'Apply', 'job-monetizer' ); ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17l9.2-9.2M17 17V7H7"/></svg>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
