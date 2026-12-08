<?php
/**
 * Single job card template.
 *
 * Available vars: $jobmo_job, $layout (via parent scope from jobs-list.php)
 *
 * @var array  $jobmo_job
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$jobmo_job_slug  = ! empty( $jobmo_job['slug'] ) ? $jobmo_job['slug'] : '';

// Determine current layout from parent scope.
$jobmo_card_layout = isset( $layout ) ? $layout : 'list';

// Format posted date.
$jobmo_posted_date = '';
if ( ! empty( $jobmo_job['posted_date'] ) ) {
    $jobmo_timestamp   = strtotime( $jobmo_job['posted_date'] );
    $jobmo_posted_date = $jobmo_timestamp ? human_time_diff( $jobmo_timestamp, time() ) . ' ' . __( 'ago', 'job-monetizer' ) : '';
}

// Format location parts.
$jobmo_city    = ! empty( $jobmo_job['city'] ) ? $jobmo_job['city'] : '';
$jobmo_state   = ! empty( $jobmo_job['state'] ) ? $jobmo_job['state'] : '';
$jobmo_country = ! empty( $jobmo_job['country'] ) ? $jobmo_job['country'] : '';

// Short location for grid (city, state).
$jobmo_location_short_parts = array_filter( [ $jobmo_city, $jobmo_state ] );
$jobmo_location_short       = ! empty( $jobmo_location_short_parts ) ? implode( ', ', $jobmo_location_short_parts ) : '';

// Full location for list.
$jobmo_location_parts = array_filter( [ $jobmo_city, $jobmo_state, $jobmo_country ] );
$jobmo_location       = ! empty( $jobmo_location_parts ) ? implode( ', ', $jobmo_location_parts ) : '';

// Currency symbol.
$jobmo_currency_symbol = '$';

// Format salary.
$jobmo_salary  = '';
$jobmo_sal_min = isset( $jobmo_job['salary_min'] ) ? (float) $jobmo_job['salary_min'] : 0;
$jobmo_sal_max = isset( $jobmo_job['salary_max'] ) ? (float) $jobmo_job['salary_max'] : 0;

if ( $jobmo_sal_min > 0 && $jobmo_sal_max > 0 ) {
    if ( $jobmo_sal_min === $jobmo_sal_max ) {
        $jobmo_salary = $jobmo_currency_symbol . number_format( $jobmo_sal_min );
    } else {
        $jobmo_salary = $jobmo_currency_symbol . number_format( $jobmo_sal_min ) . ' - ' . $jobmo_currency_symbol . number_format( $jobmo_sal_max );
    }
} elseif ( $jobmo_sal_min > 0 ) {
    $jobmo_salary = __( 'From', 'job-monetizer' ) . ' ' . $jobmo_currency_symbol . number_format( $jobmo_sal_min );
} elseif ( $jobmo_sal_max > 0 ) {
    $jobmo_salary = __( 'Up to', 'job-monetizer' ) . ' ' . $jobmo_currency_symbol . number_format( $jobmo_sal_max );
}

// Format experience.
$jobmo_experience = '';
if ( ! empty( $jobmo_job['exp_min'] ) || ! empty( $jobmo_job['exp_max'] ) ) {
    $jobmo_unit = ! empty( $jobmo_job['exp_unit'] ) ? $jobmo_job['exp_unit'] : __( 'years', 'job-monetizer' );
    if ( ! empty( $jobmo_job['exp_min'] ) && ! empty( $jobmo_job['exp_max'] ) ) {
        $jobmo_experience = $jobmo_job['exp_min'] . '-' . $jobmo_job['exp_max'] . ' ' . $jobmo_unit;
    } elseif ( ! empty( $jobmo_job['exp_min'] ) ) {
        $jobmo_experience = $jobmo_job['exp_min'] . '+ ' . $jobmo_unit;
    } else {
        $jobmo_experience = __( 'Up to', 'job-monetizer' ) . ' ' . $jobmo_job['exp_max'] . ' ' . $jobmo_unit;
    }
}

// Format description excerpt — strip metadata noise from API.
$jobmo_description = '';
if ( ! empty( $jobmo_job['description'] ) ) {
    $jobmo_stripped = trim( wp_strip_all_tags( $jobmo_job['description'] ) );
    $jobmo_stripped = preg_replace( '/Job\s*ID\s*:\s*\S+/i', '', $jobmo_stripped );
    $jobmo_stripped = preg_replace( '/Date\s*posted\s*:\s*[A-Za-z0-9.,\s]+?\d{4}/i', '', $jobmo_stripped );
    $jobmo_stripped = preg_replace( '/Posted\s*(?:on|date)\s*:\s*[A-Za-z0-9.,\s]+?\d{4}/i', '', $jobmo_stripped );
    $jobmo_stripped = preg_replace( '/^Description\s*:\s*/i', '', trim( $jobmo_stripped ) );
    $jobmo_stripped = preg_replace( '/\s{2,}/', ' ', trim( $jobmo_stripped ) );
    if ( ! empty( $jobmo_stripped ) ) {
        $jobmo_description = wp_trim_words( $jobmo_stripped, 20, '...' );
    }
}

// Skills — filter out empty/meaningless values.
$jobmo_skills = [];
if ( ! empty( $jobmo_job['skills'] ) ) {
    $jobmo_skills_raw = is_array( $jobmo_job['skills'] ) ? $jobmo_job['skills'] : explode( ',', $jobmo_job['skills'] );
    $jobmo_skills     = array_filter( array_map( 'trim', $jobmo_skills_raw ), function ( $s ) {
        return ! empty( $s ) && 'none specified' !== strtolower( $s ) && 'n/a' !== strtolower( $s );
    } );
    $jobmo_skills = array_values( $jobmo_skills );
}

// Qualifications — as array for list view.
$jobmo_qualifications = [];
if ( ! empty( $jobmo_job['qualifications'] ) ) {
    $jobmo_quals_raw     = is_array( $jobmo_job['qualifications'] ) ? $jobmo_job['qualifications'] : [ $jobmo_job['qualifications'] ];
    $jobmo_qualifications = array_filter( array_map( 'trim', $jobmo_quals_raw ), function ( $q ) {
        $lower = strtolower( wp_strip_all_tags( $q ) );
        return ! empty( $lower ) && 'none specified' !== $lower && 'n/a' !== $lower && 'none' !== $lower;
    } );
    $jobmo_qualifications = array_values( $jobmo_qualifications );
}

// Admin-only: RPC/RPA badge.
$jobmo_is_admin      = current_user_can( 'manage_options' );
$jobmo_earning_type  = '';
$jobmo_earning_value = '';
if ( $jobmo_is_admin ) {
    $jobmo_cpa = ! empty( $jobmo_job['cpa_value'] ) ? (float) $jobmo_job['cpa_value'] : 0;
    $jobmo_cpc = ! empty( $jobmo_job['cpc_value'] ) ? (float) $jobmo_job['cpc_value'] : 0;
    if ( $jobmo_cpa > 0 ) {
        $jobmo_earning_type  = 'RPA';
        $jobmo_earning_value = '$' . number_format( $jobmo_cpa, 2 );
    } elseif ( $jobmo_cpc > 0 ) {
        $jobmo_earning_type  = 'RPC';
        $jobmo_earning_value = '$' . number_format( $jobmo_cpc, 2 );
    }
}

// Build tag badges (work_mode, job_type, category).
$jobmo_badges = [];
if ( ! empty( $jobmo_job['work_mode'] ) ) {
    $jobmo_badges[] = ucfirst( $jobmo_job['work_mode'] );
}
if ( ! empty( $jobmo_job['job_type'] ) ) {
    $jobmo_badges[] = ucfirst( $jobmo_job['job_type'] );
}
if ( ! empty( $jobmo_job['category'] ) ) {
    $jobmo_cat_items = is_array( $jobmo_job['category'] ) ? $jobmo_job['category'] : explode( ',', $jobmo_job['category'] );
    foreach ( array_slice( array_map( 'trim', $jobmo_cat_items ), 0, 2 ) as $jobmo_cat ) {
        if ( ! empty( $jobmo_cat ) ) {
            $jobmo_badges[] = ucfirst( $jobmo_cat );
        }
    }
}

// Allowed HTML tags for inline SVG icons.
$jobmo_svg_allowed = [
	'svg'    => [ 'width' => true, 'height' => true, 'viewBox' => true, 'fill' => true, 'stroke' => true, 'xmlns' => true ],
	'path'   => [ 'd' => true ],
	'circle' => [ 'cx' => true, 'cy' => true, 'r' => true ],
];

// Work mode icon helper.
$jobmo_work_mode_lower = ! empty( $jobmo_job['work_mode'] ) ? strtolower( $jobmo_job['work_mode'] ) : '';
$jobmo_work_mode_icon  = '';
switch ( $jobmo_work_mode_lower ) {
    case 'remote':
        // Wi-Fi / globe icon for remote
        $jobmo_work_mode_icon = '<svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>';
        break;
    case 'onsite':
        // Building icon for onsite
        $jobmo_work_mode_icon = '<svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M12 7V3H2v18h20V7H12zM6 19H4v-2h2v2zm0-4H4v-2h2v2zm0-4H4V9h2v2zm0-4H4V5h2v2zm4 12H8v-2h2v2zm0-4H8v-2h2v2zm0-4H8V9h2v2zm0-4H8V5h2v2zm10 12h-8v-2h2v-2h-2v-2h2v-2h-2V9h8v10zm-2-8h-2v2h2v-2zm0 4h-2v2h2v-2z"/></svg>';
        break;
    case 'hybrid':
        // Split home+building icon for hybrid
        $jobmo_work_mode_icon = '<svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>';
        break;
    default:
        $jobmo_work_mode_icon = '<svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><circle cx="12" cy="12" r="10"/></svg>';
        break;
}
?>

<?php if ( 'grid' === $jobmo_card_layout ) : ?>
    <!-- ==================== GRID CARD ==================== -->
    <div class="jobmo-job-card jobmo-job-card--grid" data-job-id="<?php echo esc_attr( $jobmo_job['id'] ); ?>" data-slug="<?php echo esc_attr( $jobmo_job_slug ); ?>">

        <div class="jobmo-card-grid__top">
            <?php if ( ! empty( $jobmo_job['logo'] ) ) : ?>
                <div class="jobmo-card-grid__logo">
                    <img src="<?php echo esc_url( $jobmo_job['logo'] ); ?>"
                         alt="<?php echo esc_attr( $jobmo_job['company'] ); ?>"
                         loading="lazy" width="40" height="40" />
                </div>
            <?php else : ?>
                <div class="jobmo-card-grid__logo jobmo-card-grid__logo--placeholder">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                </div>
            <?php endif; ?>

            <div class="jobmo-card-grid__top-right">
                <?php if ( $jobmo_is_admin && ! empty( $jobmo_earning_type ) ) : ?>
                    <span class="jobmo-earning-badge jobmo-earning-badge--<?php echo esc_attr( strtolower( $jobmo_earning_type ) ); ?>">
                        <?php echo esc_html( $jobmo_earning_type ); ?>
                        <strong><?php echo esc_html( $jobmo_earning_value ); ?></strong>
                        <span class="jobmo-earning-badge__info" aria-label="<?php esc_attr_e( 'Visible to administrators only', 'job-monetizer' ); ?>">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <span class="jobmo-earning-badge__tooltip"><?php esc_html_e( 'Visible to administrators only', 'job-monetizer' ); ?></span>
                        </span>
                    </span>
                <?php endif; ?>
                <?php if ( ! empty( $jobmo_posted_date ) ) : ?>
                    <span class="jobmo-card-grid__date"><?php echo esc_html( strtoupper( $jobmo_posted_date ) ); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ( ! empty( $jobmo_job['title'] ) ) : ?>
            <a href="<?php echo esc_url( home_url( '/job/' . $jobmo_job_slug . '/' ) ); ?>" class="jobmo-card-grid__title-link">
                <h3 class="jobmo-card-grid__title"><?php echo esc_html( $jobmo_job['title'] ); ?></h3>
            </a>
        <?php endif; ?>

        <?php if ( ! empty( $jobmo_job['company'] ) ) : ?>
            <span class="jobmo-card-grid__company"><?php echo esc_html( $jobmo_job['company'] ); ?></span>
        <?php endif; ?>

        <div class="jobmo-card-grid__meta">
            <?php if ( ! empty( $jobmo_location_short ) ) : ?>
                <span class="jobmo-card-grid__meta-item">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 110-5 2.5 2.5 0 010 5z"/></svg>
                    <?php echo esc_html( $jobmo_location_short ); ?>
                </span>
            <?php endif; ?>
            <?php if ( ! empty( $jobmo_job['work_mode'] ) ) : ?>
                <span class="jobmo-card-grid__meta-item">
                    <?php echo wp_kses( $jobmo_work_mode_icon, $jobmo_svg_allowed ); ?>
                    <?php echo esc_html( ucfirst( $jobmo_job['work_mode'] ) ); ?>
                </span>
            <?php endif; ?>
            <?php if ( ! empty( $jobmo_job['job_type'] ) ) : ?>
                <span class="jobmo-card-grid__meta-item">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M20 6h-4V4c0-1.11-.89-2-2-2h-4c-1.11 0-2 .89-2 2v2H4c-1.11 0-2 .89-2 2v11c0 1.11.89 2 2 2h16c1.11 0 2-.89 2-2V8c0-1.11-.89-2-2-2zm-6 0h-4V4h4v2z"/></svg>
                    <?php echo esc_html( ucfirst( $jobmo_job['job_type'] ) ); ?>
                </span>
            <?php endif; ?>
            <?php if ( ! empty( $jobmo_salary ) ) : ?>
                <span class="jobmo-card-grid__meta-item jobmo-card-grid__meta-item--salary">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="var(--jobmo-primary)" stroke="none"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
                    <?php echo esc_html( $jobmo_salary ); ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ( ! empty( $jobmo_description ) ) : ?>
            <p class="jobmo-card-grid__desc"><?php echo esc_html( $jobmo_description ); ?></p>
        <?php endif; ?>

        <?php if ( ! empty( $jobmo_skills ) ) : ?>
            <div class="jobmo-card-grid__skills">
                <?php foreach ( array_slice( $jobmo_skills, 0, 4 ) as $jobmo_skill ) : ?>
                    <span class="jobmo-card-grid__skill"><?php echo esc_html( strtoupper( $jobmo_skill ) ); ?></span>
                <?php endforeach; ?>
                <?php if ( count( $jobmo_skills ) > 4 ) : ?>
                    <span class="jobmo-card-grid__skill jobmo-card-grid__skill--more">+<?php echo esc_html( count( $jobmo_skills ) - 4 ); ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="jobmo-card-grid__footer jobmo-card-grid__footer--dual">
            <a href="<?php echo esc_url( home_url( '/job/' . $jobmo_job_slug . '/' ) ); ?>"
               class="jobmo-btn-outline jobmo-view-detail-btn">
                <?php esc_html_e( 'View Details', 'job-monetizer' ); ?>
            </a>
            <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
               class="jobmo-apply-btn jobmo-apply-btn--grid"
               rel="noopener noreferrer nofollow"
               target="_blank"
               data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
               data-job-id="<?php echo esc_attr( $jobmo_job['id'] ); ?>"
               data-click-type="<?php echo esc_attr( ! empty( $jobmo_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
               data-job-title="<?php echo esc_attr( $jobmo_job['title'] ?? '' ); ?>"
               data-location="<?php echo esc_attr( $jobmo_location ); ?>">
                <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
            </a>
        </div>
    </div>

<?php else : ?>
    <!-- ==================== LIST CARD ==================== -->
    <div class="jobmo-job-card jobmo-job-card--list" data-job-id="<?php echo esc_attr( $jobmo_job['id'] ); ?>" data-slug="<?php echo esc_attr( $jobmo_job_slug ); ?>">

        <!-- Header: Logo · Title/Company/Location · Badge+Date+Buttons -->
        <div class="jobmo-card-list__header">

            <?php if ( ! empty( $jobmo_job['logo'] ) ) : ?>
                <div class="jobmo-card-list__logo">
                    <img src="<?php echo esc_url( $jobmo_job['logo'] ); ?>"
                         alt="<?php echo esc_attr( $jobmo_job['company'] ); ?>"
                         loading="lazy" width="52" height="52" />
                </div>
            <?php else : ?>
                <div class="jobmo-card-list__logo jobmo-card-list__logo--placeholder">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                </div>
            <?php endif; ?>

            <!-- Title + company + location -->
            <div class="jobmo-card-list__info">
                <?php if ( ! empty( $jobmo_job['title'] ) ) : ?>
                    <a href="<?php echo esc_url( home_url( '/job/' . $jobmo_job_slug . '/' ) ); ?>" class="jobmo-card-list__title-link">
                        <h3 class="jobmo-card-list__title"><?php echo esc_html( $jobmo_job['title'] ); ?></h3>
                    </a>
                <?php endif; ?>
                <div class="jobmo-card-list__meta-row">
                    <?php if ( ! empty( $jobmo_job['company'] ) ) : ?>
                        <span class="jobmo-card-list__meta-chip jobmo-card-list__meta-chip--company">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                            <?php echo esc_html( $jobmo_job['company'] ); ?>
                        </span>
                    <?php endif; ?>
                    <?php if ( ! empty( $jobmo_location ) ) : ?>
                        <span class="jobmo-card-list__meta-chip jobmo-card-list__meta-chip--location">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?php echo esc_html( $jobmo_location ); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right side: earning badge + date only -->
            <div class="jobmo-card-list__aside">
                <?php if ( $jobmo_is_admin && ! empty( $jobmo_earning_type ) ) : ?>
                    <span class="jobmo-earning-badge jobmo-earning-badge--<?php echo esc_attr( strtolower( $jobmo_earning_type ) ); ?>">
                        <?php echo esc_html( $jobmo_earning_type ); ?>
                        <strong><?php echo esc_html( $jobmo_earning_value ); ?></strong>
                        <span class="jobmo-earning-badge__info" aria-label="<?php esc_attr_e( 'Visible to administrators only', 'job-monetizer' ); ?>">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <span class="jobmo-earning-badge__tooltip"><?php esc_html_e( 'Visible to administrators only', 'job-monetizer' ); ?></span>
                        </span>
                    </span>
                <?php endif; ?>
                <?php if ( ! empty( $jobmo_posted_date ) ) : ?>
                    <span class="jobmo-card-list__date"><?php echo esc_html( $jobmo_posted_date ); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bottom row: chips+skills on left, buttons on right -->
        <?php
        $jobmo_has_info_chips = ! empty( $jobmo_job['work_mode'] ) || ! empty( $jobmo_job['job_type'] ) || ! empty( $jobmo_salary ) || ! empty( $jobmo_experience ) || ! empty( $jobmo_job['category'] );
        ?>
        <div class="jobmo-card-list__footer">

            <!-- Left: chips + skills -->
            <div class="jobmo-card-list__footer-left">

                <?php if ( $jobmo_has_info_chips ) : ?>
                    <div class="jobmo-card-list__chips">
                        <?php if ( ! empty( $jobmo_job['work_mode'] ) ) : ?>
                            <span class="jobmo-chip jobmo-chip--mode">
                                <?php echo wp_kses( $jobmo_work_mode_icon, $jobmo_svg_allowed ); ?>
                                <?php echo esc_html( ucfirst( $jobmo_job['work_mode'] ) ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_job['job_type'] ) ) : ?>
                            <span class="jobmo-chip jobmo-chip--type">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                                <?php echo esc_html( ucfirst( $jobmo_job['job_type'] ) ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_salary ) ) : ?>
                            <span class="jobmo-chip jobmo-chip--salary">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                                <?php echo esc_html( $jobmo_salary ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_experience ) ) : ?>
                            <span class="jobmo-chip jobmo-chip--exp">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo esc_html( $jobmo_experience ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $jobmo_job['category'] ) ) : ?>
                            <?php
                            $jobmo_cat_list  = is_array( $jobmo_job['category'] ) ? $jobmo_job['category'] : explode( ',', $jobmo_job['category'] );
                            $jobmo_first_cat = trim( $jobmo_cat_list[0] ?? '' );
                            ?>
                            <?php if ( ! empty( $jobmo_first_cat ) ) : ?>
                                <span class="jobmo-chip jobmo-chip--cat">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    <?php echo esc_html( ucfirst( $jobmo_first_cat ) ); ?>
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ( ! empty( $jobmo_skills ) ) : ?>
                    <div class="jobmo-card-list__skills">
                        <?php foreach ( array_slice( $jobmo_skills, 0, 5 ) as $jobmo_skill ) : ?>
                            <span class="jobmo-card-list__skill"><?php echo esc_html( strtoupper( $jobmo_skill ) ); ?></span>
                        <?php endforeach; ?>
                        <?php if ( count( $jobmo_skills ) > 5 ) : ?>
                            <span class="jobmo-card-list__skill jobmo-card-list__skill--more">+<?php echo esc_html( count( $jobmo_skills ) - 5 ); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            </div>

            <!-- Right: buttons -->
            <div class="jobmo-card-list__btns">
                <a href="<?php echo esc_url( home_url( '/job/' . $jobmo_job_slug . '/' ) ); ?>"
                   class="jobmo-btn-outline jobmo-btn-outline--sm jobmo-view-detail-btn">
                    <?php esc_html_e( 'View Details', 'job-monetizer' ); ?>
                </a>
                <a href="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   class="jobmo-apply-btn jobmo-apply-btn--sm"
                   rel="noopener noreferrer nofollow"
                   target="_blank"
                   data-apply-url="<?php echo esc_url( \JobMonetizer\Modules\Tracking\TrackingService::get_apply_redirect_url( $jobmo_job ) ); ?>"
                   data-job-id="<?php echo esc_attr( $jobmo_job['id'] ); ?>"
                   data-click-type="<?php echo esc_attr( ! empty( $jobmo_job['cpa_value'] ) ? 'rpa' : 'rpc' ); ?>"
                   data-job-title="<?php echo esc_attr( $jobmo_job['title'] ?? '' ); ?>"
                   data-location="<?php echo esc_attr( $jobmo_location ); ?>">
                    <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
                </a>
            </div>

        </div>

    </div>
<?php endif; ?>
