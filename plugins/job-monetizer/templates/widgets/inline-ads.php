<?php
/**
 * Widget Template: Inline Ad Block
 *
 * Used by [jobmo_inline] shortcode.
 * Ad-style block that blends with article content — similar to Google Ads.
 *
 * @var array  $jobmo_widget_jobs  Array of normalized job arrays.
 * @var string $jobmo_widget_theme 'light' or 'dark'.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$jobmo_w_theme = isset( $jobmo_widget_theme ) ? $jobmo_widget_theme : 'light';
?>
<div class="jobmo-w jobmo-w-inline jobmo-w--<?php echo esc_attr( $jobmo_w_theme ); ?>">
    <div class="jobmo-w-inline__header">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M20 6h-4V4c0-1.11-.89-2-2-2h-4c-1.11 0-2 .89-2 2v2H4c-1.11 0-2 .89-2 2v11c0 1.11.89 2 2 2h16c1.11 0 2-.89 2-2V8c0-1.11-.89-2-2-2zm-6 0h-4V4h4v2z"/></svg>
        <span><?php esc_html_e( 'Sponsored Jobs', 'job-monetizer' ); ?></span>
    </div>

    <div class="jobmo-w-inline__jobs">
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
            <div class="jobmo-w-inline__job">
                <div class="jobmo-w-inline__job-logo">
                    <?php if ( ! empty( $jobmo_w_job['logo'] ) ) : ?>
                        <img src="<?php echo esc_url( $jobmo_w_job['logo'] ); ?>"
                             alt="<?php echo esc_attr( $jobmo_w_job['company'] ?? '' ); ?>"
                             loading="lazy" width="40" height="40"/>
                    <?php else : ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    <?php endif; ?>
                </div>

                <div class="jobmo-w-inline__job-info">
                    <a href="<?php echo esc_url( home_url( '/job/' . ( $jobmo_w_job['slug'] ?? '' ) . '/' ) ); ?>" class="jobmo-w-inline__job-title-link"><?php echo esc_html( $jobmo_w_job['title'] ?? '' ); ?></a>
                    <span class="jobmo-w-inline__job-company">
                        <?php echo esc_html( $jobmo_w_job['company'] ?? '' ); ?>
                        <?php if ( ! empty( $jobmo_w_loc ) ) : ?>
                            <span class="jobmo-w-inline__sep">&middot;</span>
                            <?php echo esc_html( $jobmo_w_loc ); ?>
                        <?php endif; ?>
                    </span>
                    <div class="jobmo-w-inline__job-tags">
                        <?php if ( ! empty( $jobmo_w_job['job_type'] ) ) : ?>
                            <span class="jobmo-w-inline__tag"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $jobmo_w_job['job_type'] ) ) ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_w_job['work_mode'] ) ) : ?>
                            <span class="jobmo-w-inline__tag"><?php echo esc_html( ucfirst( $jobmo_w_job['work_mode'] ) ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_w_sal ) ) : ?>
                            <span class="jobmo-w-inline__tag jobmo-w-inline__tag--salary"><?php echo esc_html( $jobmo_w_sal ); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
                   class="jobmo-w-inline__apply jobmo-w-apply-btn"
                   target="_blank"
                   data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_w_job ) ); ?>"
                   data-job-id="<?php echo esc_attr( $jobmo_w_job['id'] ?? '' ); ?>"
                   data-click-type="<?php echo esc_attr( ! empty( $jobmo_w_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
                   data-job-title="<?php echo esc_attr( $jobmo_w_job['title'] ?? '' ); ?>"
                   data-location="<?php echo esc_attr( $jobmo_w_loc ); ?>"
                   rel="noopener noreferrer nofollow">
                    <?php esc_html_e( 'Apply', 'job-monetizer' ); ?>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17l9.2-9.2M17 17V7H7"/></svg>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>
