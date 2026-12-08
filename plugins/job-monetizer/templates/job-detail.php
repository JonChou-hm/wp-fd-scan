<?php
/**
 * Job Detail Page Template (virtual page).
 *
 * @var array $jobmo_job     Full job data from the API.
 * @var array $jobmo_similar Similar jobs array.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Format location.
$jobmo_d_city    = $jobmo_job['city'] ?? '';
$jobmo_d_state   = $jobmo_job['state'] ?? '';
$jobmo_d_country = $jobmo_job['country'] ?? '';
$jobmo_d_loc_parts = array_filter( [ $jobmo_d_city, $jobmo_d_state, $jobmo_d_country ] );
$jobmo_d_location  = implode( ', ', $jobmo_d_loc_parts );

// Salary.
$jobmo_d_salary   = '';
$jobmo_d_sal_min  = isset( $jobmo_job['salary_min'] ) ? (float) $jobmo_job['salary_min'] : 0;
$jobmo_d_sal_max  = isset( $jobmo_job['salary_max'] ) ? (float) $jobmo_job['salary_max'] : 0;
$jobmo_d_curr     = ! empty( $jobmo_job['salary_curr'] ) ? $jobmo_job['salary_curr'] : 'USD';
$jobmo_d_sym      = 'INR' === strtoupper( $jobmo_d_curr ) ? '₹' : '$';

if ( $jobmo_d_sal_min > 0 && $jobmo_d_sal_max > 0 ) {
    if ( $jobmo_d_sal_min === $jobmo_d_sal_max ) {
        $jobmo_d_salary = $jobmo_d_sym . number_format( $jobmo_d_sal_min );
    } else {
        $jobmo_d_salary = $jobmo_d_sym . number_format( $jobmo_d_sal_min ) . ' - ' . $jobmo_d_sym . number_format( $jobmo_d_sal_max );
    }
} elseif ( $jobmo_d_sal_min > 0 ) {
    $jobmo_d_salary = esc_html__( 'From', 'job-monetizer' ) . ' ' . $jobmo_d_sym . number_format( $jobmo_d_sal_min );
} elseif ( $jobmo_d_sal_max > 0 ) {
    $jobmo_d_salary = esc_html__( 'Up to', 'job-monetizer' ) . ' ' . $jobmo_d_sym . number_format( $jobmo_d_sal_max );
}

// Experience.
$jobmo_d_experience = '';
if ( ! empty( $jobmo_job['exp_min'] ) || ! empty( $jobmo_job['exp_max'] ) ) {
    $jobmo_d_unit = ! empty( $jobmo_job['exp_unit'] ) ? $jobmo_job['exp_unit'] : __( 'years', 'job-monetizer' );
    if ( ! empty( $jobmo_job['exp_min'] ) && ! empty( $jobmo_job['exp_max'] ) ) {
        $jobmo_d_experience = $jobmo_job['exp_min'] . '-' . $jobmo_job['exp_max'] . ' ' . $jobmo_d_unit;
    } elseif ( ! empty( $jobmo_job['exp_min'] ) ) {
        $jobmo_d_experience = $jobmo_job['exp_min'] . '+ ' . $jobmo_d_unit;
    } else {
        $jobmo_d_experience = esc_html__( 'Up to', 'job-monetizer' ) . ' ' . $jobmo_job['exp_max'] . ' ' . $jobmo_d_unit;
    }
}

// Posted date.
$jobmo_d_posted = '';
if ( ! empty( $jobmo_job['posted_date'] ) ) {
    $jobmo_d_ts = strtotime( $jobmo_job['posted_date'] );
    if ( $jobmo_d_ts ) {
        $jobmo_d_posted = human_time_diff( $jobmo_d_ts, time() ) . ' ' . __( 'ago', 'job-monetizer' );
    }
}

// Skills.
$jobmo_d_skills = [];
if ( ! empty( $jobmo_job['skills'] ) ) {
    $jobmo_d_skills_raw = is_array( $jobmo_job['skills'] ) ? $jobmo_job['skills'] : explode( ',', $jobmo_job['skills'] );
    $jobmo_d_skills     = array_filter( array_map( 'trim', $jobmo_d_skills_raw ), function ( $s ) {
        return ! empty( $s ) && 'none specified' !== strtolower( $s ) && 'n/a' !== strtolower( $s );
    } );
    $jobmo_d_skills = array_values( $jobmo_d_skills );
}

// Keywords.
$jobmo_d_keywords = [];
if ( ! empty( $jobmo_job['keywords'] ) ) {
    $jobmo_d_kw_raw = is_array( $jobmo_job['keywords'] ) ? $jobmo_job['keywords'] : explode( ',', $jobmo_job['keywords'] );
    $jobmo_d_keywords = array_filter( array_map( 'trim', $jobmo_d_kw_raw ), function ( $k ) {
        return ! empty( $k ) && 'none' !== strtolower( $k ) && 'n/a' !== strtolower( $k );
    } );
    $jobmo_d_keywords = array_values( $jobmo_d_keywords );
}

// Qualifications.
$jobmo_d_qualifications = [];
if ( ! empty( $jobmo_job['qualifications'] ) ) {
    $jobmo_d_quals_raw = is_array( $jobmo_job['qualifications'] ) ? $jobmo_job['qualifications'] : [ $jobmo_job['qualifications'] ];
    $jobmo_d_qualifications = array_filter( array_map( 'trim', $jobmo_d_quals_raw ), function ( $q ) {
        $lower = strtolower( wp_strip_all_tags( $q ) );
        return ! empty( $lower ) && 'none specified' !== $lower && 'n/a' !== $lower && 'none' !== $lower;
    } );
    $jobmo_d_qualifications = array_values( $jobmo_d_qualifications );
}

// Responsibilities.
$jobmo_d_responsibilities = [];
if ( ! empty( $jobmo_job['responsibilities'] ) ) {
    $jobmo_d_resp_raw = is_array( $jobmo_job['responsibilities'] ) ? $jobmo_job['responsibilities'] : [ $jobmo_job['responsibilities'] ];
    $jobmo_d_responsibilities = array_filter( array_map( 'trim', $jobmo_d_resp_raw ), function ( $r ) {
        $lower = strtolower( wp_strip_all_tags( $r ) );
        return ! empty( $lower ) && 'none specified' !== $lower && 'n/a' !== $lower && 'none' !== $lower;
    } );
    $jobmo_d_responsibilities = array_values( $jobmo_d_responsibilities );
}

// Benefits.
$jobmo_d_benefits = [];
if ( ! empty( $jobmo_job['benefits'] ) ) {
    $jobmo_d_ben_raw = is_array( $jobmo_job['benefits'] ) ? $jobmo_job['benefits'] : [ $jobmo_job['benefits'] ];
    $jobmo_d_benefits = array_filter( array_map( 'trim', $jobmo_d_ben_raw ), function ( $b ) {
        $lower = strtolower( wp_strip_all_tags( $b ) );
        return ! empty( $lower ) && 'none specified' !== $lower && 'n/a' !== $lower && 'none' !== $lower;
    } );
    $jobmo_d_benefits = array_values( $jobmo_d_benefits );
}

// Categories.
$jobmo_d_categories = [];
if ( ! empty( $jobmo_job['category'] ) ) {
    $jobmo_d_cat_raw = is_array( $jobmo_job['category'] ) ? $jobmo_job['category'] : explode( ',', $jobmo_job['category'] );
    $jobmo_d_categories = array_filter( array_map( 'trim', $jobmo_d_cat_raw ) );
    $jobmo_d_categories = array_values( $jobmo_d_categories );
}

// Company info.
$jobmo_d_company_info = $jobmo_job['company_info'] ?? [];
$jobmo_d_has_company_details = ! empty( $jobmo_d_company_info ) && (
    ! empty( $jobmo_d_company_info['industry'] ) ||
    ! empty( $jobmo_d_company_info['headcount'] ) ||
    ! empty( $jobmo_d_company_info['revenue'] ) ||
    ! empty( $jobmo_d_company_info['website_url'] ) ||
    ! empty( $jobmo_d_company_info['linkedin_url'] ) ||
    ! empty( $jobmo_d_company_info['glassdoor_rating'] ) ||
    ! empty( $jobmo_d_company_info['city'] ) ||
    ! empty( $jobmo_d_company_info['country'] )
);

// Admin earning badge.
$jobmo_d_is_admin      = current_user_can( 'manage_options' );
$jobmo_d_earning_type  = '';
$jobmo_d_earning_value = '';
if ( $jobmo_d_is_admin ) {
    $jobmo_d_cpa = ! empty( $jobmo_job['cpa_value'] ) ? (float) $jobmo_job['cpa_value'] : 0;
    $jobmo_d_cpc = ! empty( $jobmo_job['cpc_value'] ) ? (float) $jobmo_job['cpc_value'] : 0;
    if ( $jobmo_d_cpa > 0 ) {
        $jobmo_d_earning_type  = 'RPA';
        $jobmo_d_earning_value = '$' . number_format( $jobmo_d_cpa, 2 );
    } elseif ( $jobmo_d_cpc > 0 ) {
        $jobmo_d_earning_type  = 'RPC';
        $jobmo_d_earning_value = '$' . number_format( $jobmo_d_cpc, 2 );
    }
}

// Description.
$jobmo_d_description = '';
if ( ! empty( $jobmo_job['description'] ) ) {
    $jobmo_d_description = wp_kses_post( $jobmo_job['description'] );
}
?>

<div class="jobmo-detail-page">

    <!-- Breadcrumbs -->
    <nav class="jobmo-detail__breadcrumbs">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'job-monetizer' ); ?></a>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
        <span><?php echo esc_html( $jobmo_job['title'] ?? '' ); ?></span>
    </nav>

    <!-- Header Card -->
    <div class="jobmo-detail__header">
        <div class="jobmo-detail__header-top">
            <div class="jobmo-detail__header-left">
                <div class="jobmo-detail__logo">
                    <?php if ( ! empty( $jobmo_job['logo'] ) ) : ?>
                        <img src="<?php echo esc_url( $jobmo_job['logo'] ); ?>"
                             alt="<?php echo esc_attr( $jobmo_job['company'] ?? '' ); ?>"
                             width="56" height="56"/>
                    <?php else : ?>
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    <?php endif; ?>
                </div>
                <div class="jobmo-detail__header-info">
                    <h1 class="jobmo-detail__title"><?php echo esc_html( $jobmo_job['title'] ?? '' ); ?></h1>
                    <div class="jobmo-detail__subtitle">
                        <?php if ( ! empty( $jobmo_job['company'] ) ) : ?>
                            <span class="jobmo-detail__company-name"><?php echo esc_html( $jobmo_job['company'] ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_d_location ) ) : ?>
                            <span class="jobmo-detail__location-text">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <?php echo esc_html( $jobmo_d_location ); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="jobmo-detail__header-actions">
                <?php if ( $jobmo_d_is_admin && ! empty( $jobmo_d_earning_type ) ) : ?>
                    <span class="jobmo-earning-badge jobmo-earning-badge--<?php echo esc_attr( strtolower( $jobmo_d_earning_type ) ); ?>">
                        <?php echo esc_html( $jobmo_d_earning_type ); ?>
                        <strong><?php echo esc_html( $jobmo_d_earning_value ); ?></strong>
                    </span>
                <?php endif; ?>
                <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   class="jobmo-apply-btn jobmo-detail__apply-btn"
                   target="_blank"
                   data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   data-job-id="<?php echo esc_attr( $jobmo_job['id'] ?? '' ); ?>"
                   data-click-type="<?php echo esc_attr( ! empty( $jobmo_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
                   data-job-title="<?php echo esc_attr( $jobmo_job['title'] ?? '' ); ?>"
                   data-location="<?php echo esc_attr( $jobmo_d_location ); ?>"
                   rel="noopener noreferrer nofollow">
                    <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17l9.2-9.2M17 17V7H7"/></svg>
                </a>
            </div>
        </div>

    </div>

    <!-- Body: two columns -->
    <div class="jobmo-detail__body">

        <!-- Left: main content -->
        <div class="jobmo-detail__main">

            <!-- Description -->
            <?php if ( ! empty( $jobmo_d_description ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <?php esc_html_e( 'About the Role', 'job-monetizer' ); ?>
                    </h2>
                    <div class="jobmo-detail__content"><?php echo wp_kses_post( $jobmo_d_description ); ?></div>
                </div>
            <?php endif; ?>

            <!-- Responsibilities -->
            <?php if ( ! empty( $jobmo_d_responsibilities ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        <?php esc_html_e( 'Responsibilities', 'job-monetizer' ); ?>
                    </h2>
                    <ul class="jobmo-detail__list">
                        <?php foreach ( $jobmo_d_responsibilities as $jobmo_d_resp ) : ?>
                            <li><?php echo wp_kses_post( $jobmo_d_resp ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Qualifications -->
            <?php if ( ! empty( $jobmo_d_qualifications ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 2 3 3 6 3s6-1 6-3v-5"/></svg>
                        <?php esc_html_e( 'Qualifications', 'job-monetizer' ); ?>
                    </h2>
                    <ul class="jobmo-detail__list">
                        <?php foreach ( $jobmo_d_qualifications as $jobmo_d_qual ) : ?>
                            <li><?php echo wp_kses_post( $jobmo_d_qual ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Benefits -->
            <?php if ( ! empty( $jobmo_d_benefits ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        <?php esc_html_e( 'Benefits', 'job-monetizer' ); ?>
                    </h2>
                    <div class="jobmo-detail__benefits-grid">
                        <?php foreach ( $jobmo_d_benefits as $jobmo_d_ben ) : ?>
                            <div class="jobmo-detail__benefit-item">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                <span><?php echo wp_kses_post( $jobmo_d_ben ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Skills -->
            <?php if ( ! empty( $jobmo_d_skills ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        <?php esc_html_e( 'Required Skills', 'job-monetizer' ); ?>
                    </h2>
                    <div class="jobmo-detail__skills">
                        <?php foreach ( $jobmo_d_skills as $jobmo_d_skill ) : ?>
                            <span class="jobmo-detail__skill"><?php echo esc_html( $jobmo_d_skill ); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Keywords -->
            <?php if ( ! empty( $jobmo_d_keywords ) ) : ?>
                <div class="jobmo-detail__section">
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                        <?php esc_html_e( 'Keywords', 'job-monetizer' ); ?>
                    </h2>
                    <div class="jobmo-detail__keywords">
                        <?php foreach ( $jobmo_d_keywords as $jobmo_d_kw ) : ?>
                            <span class="jobmo-detail__keyword"><?php echo esc_html( $jobmo_d_kw ); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Bottom Apply CTA -->
            <div class="jobmo-detail__bottom-cta">
                <div class="jobmo-detail__cta-text">
                    <h3><?php esc_html_e( 'Interested in this role?', 'job-monetizer' ); ?></h3>
                    <p><?php esc_html_e( 'Apply now and take the next step in your career.', 'job-monetizer' ); ?></p>
                </div>
                <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   class="jobmo-apply-btn jobmo-detail__apply-btn jobmo-detail__apply-btn--lg"
                   target="_blank"
                   data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   data-job-id="<?php echo esc_attr( $jobmo_job['id'] ?? '' ); ?>"
                   data-click-type="<?php echo esc_attr( ! empty( $jobmo_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
                   data-job-title="<?php echo esc_attr( $jobmo_job['title'] ?? '' ); ?>"
                   data-location="<?php echo esc_attr( $jobmo_d_location ); ?>"
                   rel="noopener noreferrer nofollow">
                    <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17l9.2-9.2M17 17V7H7"/></svg>
                </a>
            </div>
        </div>

        <!-- Right: sidebar -->
        <div class="jobmo-detail__sidebar-col">

            <!-- Job Overview Card -->
            <div class="jobmo-detail__card">
                <div class="jobmo-detail__card-header">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--jobmo-primary, #4f46e5)" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    <h3><?php esc_html_e( 'Job Overview', 'job-monetizer' ); ?></h3>
                </div>
                <div class="jobmo-detail__overview-list">
                    <?php if ( ! empty( $jobmo_d_posted ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Date Posted', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( $jobmo_d_posted ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_d_location ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Location', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( $jobmo_d_location ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_job['job_type'] ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Job Type', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( ucfirst( $jobmo_job['job_type'] ) ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_job['work_mode'] ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Work Mode', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( ucfirst( $jobmo_job['work_mode'] ) ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_d_salary ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon jobmo-detail__overview-icon--salary">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Salary', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value jobmo-detail__overview-value--salary"><?php echo esc_html( $jobmo_d_salary ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_d_experience ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Experience', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( $jobmo_d_experience ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_d_categories ) ) : ?>
                        <div class="jobmo-detail__overview-item">
                            <div class="jobmo-detail__overview-icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/></svg>
                            </div>
                            <div>
                                <span class="jobmo-detail__overview-label"><?php esc_html_e( 'Category', 'job-monetizer' ); ?></span>
                                <span class="jobmo-detail__overview-value"><?php echo esc_html( implode( ', ', array_map( 'ucfirst', $jobmo_d_categories ) ) ); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Company Info Card -->
            <?php if ( ! empty( $jobmo_job['company'] ) ) : ?>
                <div class="jobmo-detail__card jobmo-detail__company-card">
                    <div class="jobmo-detail__card-header">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--jobmo-primary, #4f46e5)" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M8 10h.01M16 10h.01M12 10h.01M8 14h.01M16 14h.01M12 14h.01"/></svg>
                        <h3><?php esc_html_e( 'About the Company', 'job-monetizer' ); ?></h3>
                    </div>
                    <div class="jobmo-detail__company-top">
                        <div class="jobmo-detail__company-logo">
                            <?php
                            $jobmo_d_co_logo = '';
                            if ( ! empty( $jobmo_d_company_info['logo_url'] ) ) {
                                $jobmo_d_co_logo = $jobmo_d_company_info['logo_url'];
                            } elseif ( ! empty( $jobmo_job['logo'] ) ) {
                                $jobmo_d_co_logo = $jobmo_job['logo'];
                            }
                            ?>
                            <?php if ( ! empty( $jobmo_d_co_logo ) ) : ?>
                                <img src="<?php echo esc_url( $jobmo_d_co_logo ); ?>" alt="<?php echo esc_attr( $jobmo_job['company'] ); ?>" width="40" height="40"/>
                            <?php else : ?>
                                <span class="jobmo-detail__company-initial"><?php echo esc_html( mb_substr( $jobmo_job['company'], 0, 1 ) ); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="jobmo-detail__company-name-block">
                            <strong><?php echo esc_html( $jobmo_job['company'] ); ?></strong>
                            <?php if ( ! empty( $jobmo_d_company_info['industry'] ) ) : ?>
                                <span><?php echo esc_html( $jobmo_d_company_info['industry'] ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ( $jobmo_d_has_company_details ) : ?>
                        <div class="jobmo-detail__company-details">
                            <?php if ( ! empty( $jobmo_d_company_info['city'] ) || ! empty( $jobmo_d_company_info['country'] ) ) : ?>
                                <div class="jobmo-detail__company-row">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <span><?php echo esc_html( implode( ', ', array_filter( [ $jobmo_d_company_info['city'] ?? '', $jobmo_d_company_info['country'] ?? '' ] ) ) ); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ( ! empty( $jobmo_d_company_info['headcount'] ) ) : ?>
                                <div class="jobmo-detail__company-row">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                                    <span><?php echo esc_html( $jobmo_d_company_info['headcount'] ); ?> <?php esc_html_e( 'employees', 'job-monetizer' ); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ( ! empty( $jobmo_d_company_info['revenue'] ) ) : ?>
                                <div class="jobmo-detail__company-row">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                                    <span><?php echo esc_html( $jobmo_d_company_info['revenue'] ); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ( ! empty( $jobmo_d_company_info['glassdoor_rating'] ) ) : ?>
                                <div class="jobmo-detail__company-row jobmo-detail__company-row--rating">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="#f59e0b" stroke="#f59e0b" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                    <span><?php echo esc_html( $jobmo_d_company_info['glassdoor_rating'] ); ?> <?php esc_html_e( 'Glassdoor Rating', 'job-monetizer' ); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="jobmo-detail__company-links">
                        <?php if ( ! empty( $jobmo_d_company_info['website_url'] ) ) : ?>
                            <a href="<?php echo esc_url( $jobmo_d_company_info['website_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="jobmo-detail__company-link">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>
                                <?php esc_html_e( 'Website', 'job-monetizer' ); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_d_company_info['linkedin_url'] ) ) : ?>
                            <a href="<?php echo esc_url( $jobmo_d_company_info['linkedin_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="jobmo-detail__company-link">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 8a6 6 0 016 6v7h-4v-7a2 2 0 00-2-2 2 2 0 00-2 2v7h-4v-7a6 6 0 016-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>
                                <?php esc_html_e( 'LinkedIn', 'job-monetizer' ); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Similar Jobs -->
            <?php if ( ! empty( $jobmo_similar ) ) : ?>
                <div class="jobmo-detail__card">
                    <div class="jobmo-detail__card-header">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--jobmo-primary, #4f46e5)" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                        <h3><?php esc_html_e( 'Similar Jobs', 'job-monetizer' ); ?></h3>
                    </div>
                    <div class="jobmo-detail__similar-list">
                        <?php foreach ( $jobmo_similar as $jobmo_s_job ) :
                            $jobmo_s_slug = $jobmo_s_job['slug'] ?? '';
                            $jobmo_s_loc  = implode( ', ', array_filter( [ $jobmo_s_job['city'] ?? '', $jobmo_s_job['state'] ?? '' ] ) );
                            ?>
                            <a href="<?php echo esc_url( home_url( '/job/' . $jobmo_s_slug . '/' ) ); ?>" class="jobmo-detail__similar-card">
                                <div class="jobmo-detail__similar-logo">
                                    <?php if ( ! empty( $jobmo_s_job['logo'] ) ) : ?>
                                        <img src="<?php echo esc_url( $jobmo_s_job['logo'] ); ?>"
                                             alt="<?php echo esc_attr( $jobmo_s_job['company'] ?? '' ); ?>"
                                             loading="lazy" width="32" height="32"/>
                                    <?php else : ?>
                                        <span class="jobmo-detail__similar-initial"><?php echo esc_html( mb_substr( $jobmo_s_job['company'] ?? '?', 0, 1 ) ); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="jobmo-detail__similar-info">
                                    <span class="jobmo-detail__similar-title"><?php echo esc_html( $jobmo_s_job['title'] ?? '' ); ?></span>
                                    <span class="jobmo-detail__similar-company"><?php echo esc_html( $jobmo_s_job['company'] ?? '' ); ?></span>
                                    <?php if ( ! empty( $jobmo_s_loc ) ) : ?>
                                        <span class="jobmo-detail__similar-location"><?php echo esc_html( $jobmo_s_loc ); ?></span>
                                    <?php endif; ?>
                                </div>
                                <svg class="jobmo-detail__similar-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>

</div>

