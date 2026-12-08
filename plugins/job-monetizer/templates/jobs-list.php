<?php
/**
 * Jobs list wrapper template with search & filter bar.
 *
 * @var array  $jobs
 * @var int    $total_jobs
 * @var bool   $has_more
 * @var string $container_classes
 * @var string $layout
 * @var array  $atts
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<!-- Search & Filter Bar -->
<div class="jobmo-search-bar" id="jobmo-search-bar">
    <!-- Search Row -->
    <div class="jobmo-search-row">
        <div class="jobmo-search-input-wrap">
            <svg class="jobmo-search-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" id="jobmo-search-keyword" class="jobmo-search-input" data-filter="keyword"
                   value="<?php echo esc_attr( $atts['keyword'] ?? '' ); ?>"
                   placeholder="<?php esc_attr_e( 'Search by job title, keywords, or company...', 'job-monetizer' ); ?>" />
        </div>
        <button type="button" class="jobmo-search-btn" id="jobmo-filter-apply">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
            <?php esc_html_e( 'Search', 'job-monetizer' ); ?>
        </button>
    </div>

    <!-- Filter Pills Row -->
    <div class="jobmo-filters-row">
        <div class="jobmo-filter-pills">
            <!-- Job Type -->
            <div class="jobmo-pill-group">
                <button type="button" class="jobmo-pill jobmo-pill--dropdown" data-dropdown="jobmo-dd-job-type">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    <span class="jobmo-pill__text"><?php esc_html_e( 'Job Type', 'job-monetizer' ); ?></span>
                    <svg class="jobmo-pill__arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="jobmo-dropdown jobmo-dropdown--searchable" id="jobmo-dd-job-type" data-filter-key="filter_job_type" data-source="job_types" data-all-label="<?php esc_attr_e( 'All Types', 'job-monetizer' ); ?>">
                    <input type="text" class="jobmo-dropdown__search" placeholder="<?php esc_attr_e( 'Search job types...', 'job-monetizer' ); ?>" />
                    <div class="jobmo-dropdown__list">
                        <label class="jobmo-dropdown__item"><input type="radio" name="jobmo_filter_job_type" value="" checked /> <?php esc_html_e( 'All Types', 'job-monetizer' ); ?></label>
                    </div>
                </div>
            </div>

            <!-- Work Mode -->
            <div class="jobmo-pill-group">
                <button type="button" class="jobmo-pill jobmo-pill--dropdown" data-dropdown="jobmo-dd-work-mode">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <span class="jobmo-pill__text"><?php esc_html_e( 'Work Mode', 'job-monetizer' ); ?></span>
                    <svg class="jobmo-pill__arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="jobmo-dropdown jobmo-dropdown--searchable" id="jobmo-dd-work-mode" data-filter-key="work_mode" data-source="work_modes" data-all-label="<?php esc_attr_e( 'All Modes', 'job-monetizer' ); ?>">
                    <input type="text" class="jobmo-dropdown__search" placeholder="<?php esc_attr_e( 'Search work modes...', 'job-monetizer' ); ?>" />
                    <div class="jobmo-dropdown__list">
                        <label class="jobmo-dropdown__item"><input type="radio" name="jobmo_work_mode" value="" checked /> <?php esc_html_e( 'All Modes', 'job-monetizer' ); ?></label>
                    </div>
                </div>
            </div>

            <!-- State -->
            <div class="jobmo-pill-group">
                <button type="button" class="jobmo-pill jobmo-pill--dropdown" data-dropdown="jobmo-dd-state">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
                    <span class="jobmo-pill__text"><?php esc_html_e( 'State', 'job-monetizer' ); ?></span>
                    <svg class="jobmo-pill__arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="jobmo-dropdown jobmo-dropdown--searchable" id="jobmo-dd-state" data-filter-key="state" data-source="states" data-all-label="<?php esc_attr_e( 'All States', 'job-monetizer' ); ?>">
                    <input type="text" class="jobmo-dropdown__search" placeholder="<?php esc_attr_e( 'Search states...', 'job-monetizer' ); ?>" />
                    <div class="jobmo-dropdown__list">
                        <label class="jobmo-dropdown__item"><input type="radio" name="jobmo_state" value="" checked /> <?php esc_html_e( 'All States', 'job-monetizer' ); ?></label>
                    </div>
                </div>
            </div>

            <!-- City -->
            <div class="jobmo-pill-group">
                <button type="button" class="jobmo-pill jobmo-pill--dropdown" data-dropdown="jobmo-dd-city">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01M9 12v.01M9 15v.01M9 18v.01"/></svg>
                    <span class="jobmo-pill__text"><?php esc_html_e( 'City', 'job-monetizer' ); ?></span>
                    <svg class="jobmo-pill__arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="jobmo-dropdown jobmo-dropdown--searchable" id="jobmo-dd-city" data-filter-key="city" data-source="cities" data-all-label="<?php esc_attr_e( 'All Cities', 'job-monetizer' ); ?>">
                    <input type="text" class="jobmo-dropdown__search" placeholder="<?php esc_attr_e( 'Search cities...', 'job-monetizer' ); ?>" />
                    <div class="jobmo-dropdown__list">
                        <label class="jobmo-dropdown__item"><input type="radio" name="jobmo_city" value="" checked /> <?php esc_html_e( 'All Cities', 'job-monetizer' ); ?></label>
                    </div>
                </div>
            </div>

            <!-- Company -->
            <div class="jobmo-pill-group">
                <button type="button" class="jobmo-pill jobmo-pill--dropdown" data-dropdown="jobmo-dd-company">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                    <span class="jobmo-pill__text"><?php esc_html_e( 'Company', 'job-monetizer' ); ?></span>
                    <svg class="jobmo-pill__arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="jobmo-dropdown jobmo-dropdown--searchable" id="jobmo-dd-company" data-filter-key="company" data-source="companies" data-all-label="<?php esc_attr_e( 'All Companies', 'job-monetizer' ); ?>">
                    <input type="text" class="jobmo-dropdown__search" placeholder="<?php esc_attr_e( 'Search companies...', 'job-monetizer' ); ?>" />
                    <div class="jobmo-dropdown__list">
                        <label class="jobmo-dropdown__item"><input type="radio" name="jobmo_company" value="" checked /> <?php esc_html_e( 'All Companies', 'job-monetizer' ); ?></label>
                    </div>
                </div>
            </div>

            <!-- Salary -->
            <div class="jobmo-pill-group jobmo-pill-group--salary">
                <div class="jobmo-salary-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                    <span class="jobmo-salary-pill__label"><?php esc_html_e( 'SALARY', 'job-monetizer' ); ?></span>
                    <span class="jobmo-salary-pill__value" id="jobmo-salary-display">$0 &mdash; $200k+</span>
                </div>
                <div class="jobmo-salary-slider-wrap">
                    <input type="range" id="jobmo-salary-min-slider" class="jobmo-range-slider" min="0" max="200000" step="5000" value="0" />
                    <input type="range" id="jobmo-salary-max-slider" class="jobmo-range-slider" min="0" max="200000" step="5000" value="200000" />
                </div>
            </div>
        </div>
    </div>

    <!-- Results count row -->
    <div class="jobmo-results-row">
        <div class="jobmo-results-count">
            <?php esc_html_e( 'Showing', 'job-monetizer' ); ?>
            <strong id="jobmo-total-count"><?php echo esc_html( number_format( $total_jobs ) ); ?></strong>
            <?php esc_html_e( 'matching jobs', 'job-monetizer' ); ?>
        </div>
        <div class="jobmo-results-actions">
            <button type="button" class="jobmo-clear-btn" id="jobmo-filter-clear">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                <?php esc_html_e( 'Clear All', 'job-monetizer' ); ?>
            </button>
        </div>
    </div>
</div>

<!-- Jobs Container -->
<div class="<?php echo esc_attr( $container_classes ); ?>" id="jobmo-jobs-container" data-atts="<?php echo esc_attr( wp_json_encode( $atts ) ); ?>">
    <?php if ( empty( $jobs ) ) : ?>
        <?php include JOBMO_PLUGIN_DIR . 'templates/no-jobs.php'; ?>
    <?php else : ?>
        <?php foreach ( $jobs as $jobmo_job ) : ?>
            <?php include JOBMO_PLUGIN_DIR . 'templates/job-card.php'; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if ( ! empty( $jobs ) && ! empty( $has_more ) ) : ?>
<div class="jobmo-load-more-wrap" id="jobmo-load-more-wrap">
    <button class="jobmo-load-more jobmo-apply-btn" id="jobmo-load-more" data-offset="<?php echo esc_attr( count( $jobs ) ); ?>">
        <?php esc_html_e( 'Load More Jobs', 'job-monetizer' ); ?>
    </button>
</div>
<?php endif; ?>

<!-- Job Detail Modal -->
<div class="jobmo-modal-overlay" id="jobmo-modal-overlay">
    <div class="jobmo-modal" id="jobmo-modal">
        <div class="jobmo-modal__loading" id="jobmo-modal-loading">
            <div class="jobmo-modal__spinner"></div>
            <p><?php esc_html_e( 'Loading job details...', 'job-monetizer' ); ?></p>
        </div>
        <div class="jobmo-modal__content" id="jobmo-modal-content" style="display:none;">
            <!-- Header -->
            <div class="jobmo-modal__header" id="jobmo-modal-header">
                <div class="jobmo-modal__header-left">
                    <div class="jobmo-modal__logo" id="jobmo-modal-logo"></div>
                    <div class="jobmo-modal__header-info">
                        <h2 class="jobmo-modal__title" id="jobmo-modal-title"></h2>
                        <p class="jobmo-modal__subtitle" id="jobmo-modal-subtitle"></p>
                    </div>
                </div>
                <div class="jobmo-modal__header-actions">
                    <!-- Share button -->
                    <div class="jobmo-share-wrap" id="jobmo-share-wrap">
                        <button type="button" class="jobmo-share-btn" id="jobmo-share-btn" title="<?php esc_attr_e( 'Share', 'job-monetizer' ); ?>">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        </button>
                        <div class="jobmo-share-dropdown" id="jobmo-share-dropdown">
                            <button type="button" class="jobmo-share-option" data-share="copy">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                                <?php esc_html_e( 'Copy Link', 'job-monetizer' ); ?>
                            </button>
                            <button type="button" class="jobmo-share-option" data-share="linkedin">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="#0A66C2"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                                <?php esc_html_e( 'LinkedIn', 'job-monetizer' ); ?>
                            </button>
                            <button type="button" class="jobmo-share-option" data-share="twitter">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="#000"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                                <?php esc_html_e( 'X (Twitter)', 'job-monetizer' ); ?>
                            </button>
                            <button type="button" class="jobmo-share-option" data-share="facebook">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="#1877F2"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                                <?php esc_html_e( 'Facebook', 'job-monetizer' ); ?>
                            </button>
                            <button type="button" class="jobmo-share-option" data-share="whatsapp">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="#25D366"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                <?php esc_html_e( 'WhatsApp', 'job-monetizer' ); ?>
                            </button>
                            <button type="button" class="jobmo-share-option" data-share="email">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                <?php esc_html_e( 'Email', 'job-monetizer' ); ?>
                            </button>
                            <!-- Copy success tooltip -->
                            <div class="jobmo-share-copied" id="jobmo-share-copied"><?php esc_html_e( 'Link copied!', 'job-monetizer' ); ?></div>
                        </div>
                    </div>

                    <a href="#" class="jobmo-apply-btn jobmo-modal__apply-btn" id="jobmo-modal-apply"
                       target="_blank" rel="noopener noreferrer nofollow">
                        <?php esc_html_e( 'Apply Now', 'job-monetizer' ); ?>
                    </a>
                    <button type="button" class="jobmo-modal__close" id="jobmo-modal-close">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
            </div>

            <!-- Body: two columns -->
            <div class="jobmo-modal__body">
                <!-- Left column: job detail -->
                <div class="jobmo-modal__detail" id="jobmo-modal-detail">
                    <!-- Badges row -->
                    <div class="jobmo-modal__badges" id="jobmo-modal-badges"></div>

                    <!-- Description -->
                    <div class="jobmo-modal__section" id="jobmo-modal-description-section">
                        <h3><?php esc_html_e( 'About the Role', 'job-monetizer' ); ?></h3>
                        <div id="jobmo-modal-description"></div>
                    </div>

                    <!-- Responsibilities -->
                    <div class="jobmo-modal__section" id="jobmo-modal-responsibilities-section" style="display:none;">
                        <h3><?php esc_html_e( 'Responsibilities', 'job-monetizer' ); ?></h3>
                        <ul id="jobmo-modal-responsibilities"></ul>
                    </div>

                    <!-- Qualifications -->
                    <div class="jobmo-modal__section" id="jobmo-modal-qualifications-section" style="display:none;">
                        <h3><?php esc_html_e( 'Qualifications', 'job-monetizer' ); ?></h3>
                        <ul id="jobmo-modal-qualifications"></ul>
                    </div>

                    <!-- Benefits -->
                    <div class="jobmo-modal__section" id="jobmo-modal-benefits-section" style="display:none;">
                        <h3><?php esc_html_e( 'Benefits', 'job-monetizer' ); ?></h3>
                        <ul id="jobmo-modal-benefits"></ul>
                    </div>

                    <!-- Skills -->
                    <div class="jobmo-modal__section" id="jobmo-modal-skills-section" style="display:none;">
                        <h3><?php esc_html_e( 'Skills', 'job-monetizer' ); ?></h3>
                        <div class="jobmo-modal__skills" id="jobmo-modal-skills"></div>
                    </div>
                </div>

                <!-- Right column: similar jobs -->
                <div class="jobmo-modal__sidebar" id="jobmo-modal-sidebar">
                    <div class="jobmo-modal__sidebar-header">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--jobmo-primary)" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                        <h3><?php esc_html_e( 'Similar Jobs', 'job-monetizer' ); ?></h3>
                    </div>
                    <div class="jobmo-modal__similar-list" id="jobmo-modal-similar"></div>
                </div>
            </div>
        </div>
    </div>
</div>
