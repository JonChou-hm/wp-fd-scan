<?php
/**
 * Setup wizard admin page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

use KeyideasUniversalFilterSearch\Core\Installer;
use KeyideasUniversalFilterSearch\Core\ShopAssignment;

defined('ABSPATH') || exit;

/**
 * Renders and saves the initial setup wizard.
 */
class SetupWizardPage
{
    /**
     * Industry preset shown instead of the saved one while rendering an AJAX preview.
     *
     * @var string
     */
    private $preview_industry = '';

    /**
     * Saved wizard option name.
     *
     * @var string
     */
    public const OPTION_NAME = 'kufs_setup_wizard';

    /**
     * Render the setup wizard.
     *
     * @return void
     */
    public function render()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'keyideas-universal-filter-search'));
        }

        $settings          = self::get_settings();
$industries        = self::get_industries();
        $saved_industry    = isset($industries[ $settings['industry'] ]) ? $settings['industry'] : 'apparel';
        $selected_industry = isset($industries[ $this->preview_industry ]) ? $this->preview_industry : $saved_industry;
        $selected_filters  = ($selected_industry === $saved_industry && ! empty($settings['filters'])) ? $settings['filters'] : $industries[ $selected_industry ]['filters'];
        $selected_filters  = self::normalize_industry_filters($selected_industry, $selected_filters);
        $match_strategy    = 'auto';
        $scan_summary      = self::get_scan_summary($settings['post_type']);
        $scan_report       = self::get_scan_report($settings['post_type']);
        $match_rows        = self::get_match_rows($selected_filters, $settings['post_type'], $match_strategy);
        $term_suggestions  = self::get_term_suggestions($selected_filters, $selected_industry);
        $term_mapping_rows = self::get_term_mapping_rows($selected_filters, $selected_industry, $settings['post_type'], $match_strategy, $settings);
        $filter_preview    = self::get_filter_set_preview_rows($selected_filters, $settings['post_type'], $match_strategy, $selected_industry, $settings);
        $preview_control_by_key = array();
        foreach ($filter_preview as $preview_row) {
            ob_start();
            self::render_filter_preview_control($preview_row);
            $preview_control_by_key[ $preview_row['filter_key'] ] = ob_get_clean();
        }
        $category_preview  = self::get_category_preview_terms($settings['post_type']);
        $starter_set_id    = absint($settings['starter_filter_set_id']);
?>
		<div class="wrap kufs-admin-page kufs-wizard">
			<div class="kufs-page-heading">
				<div>
					<h1><?php esc_html_e('Setup Wizard', 'keyideas-universal-filter-search'); ?></h1>
					<p><?php esc_html_e('Answer a few steps to build your first filter set from your store data.', 'keyideas-universal-filter-search'); ?></p>
				</div>
				<!-- <span class="kufs-status-pill">
					<?php
                    echo esc_html(
                        $settings['completed']
                            ? __('Setup saved', 'keyideas-universal-filter-search')
                            : __('Initial setup', 'keyideas-universal-filter-search')
                    );
        ?>
				</span> -->
			</div>

			<?php if (isset($_GET['kufs_status']) && 'saved' === $_GET['kufs_status']) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e('Setup wizard choices saved.', 'keyideas-universal-filter-search'); ?></p>
				</div>
			<?php endif; ?>

			<?php
?>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kufs-wizard__form" data-kufs-wizard>
				<?php wp_nonce_field('kufs_setup_wizard'); ?>
				<input type="hidden" name="action" value="kufs_save_setup_wizard" />
				<input type="hidden" name="kufs_wizard_action" value="finish" data-kufs-wizard-action />
				<input type="hidden" name="site_type" value="<?php echo esc_attr($settings['site_type']); ?>" />
				<input type="hidden" name="post_type" value="product" />

				<section class="kufs-wizard__step is-active" data-kufs-step="1">
					<h2 class="kufs-settings-heading"><?php esc_html_e('Configure setup basics', 'keyideas-universal-filter-search'); ?></h2>
					<p class="kufs-settings-description"><?php esc_html_e('Choose an industry preset before matching WooCommerce sources into one starter filter set.', 'keyideas-universal-filter-search'); ?></p>

					<?php
                    kufs_render_admin_template(
                        'admin-settings/setup-wizard/step-one/detected-data-and-industry-preset',
                        array(
                            'scan_summary'      => $scan_summary,
                            'industries'        => $industries,
                            'selected_industry' => $selected_industry,
                        )
                    );
        ?>

				</section>

				<section class="kufs-wizard__step" data-kufs-step="2" data-kufs-wizard-fragment="match">
					<?php
        kufs_render_admin_template(
            'admin-settings/setup-wizard/step-two/attribute-match-review',
            array( 'match_rows' => $match_rows )
        );
        ?>
				</section>

				<section class="kufs-wizard__step" data-kufs-step="3" data-kufs-wizard-fragment="terms">
					<?php
        kufs_render_admin_template(
            'admin-settings/setup-wizard/step-three/terms-and-missing-data-review',
            array(
                'term_mapping_rows'         => $term_mapping_rows,
                'term_suggestions'          => $term_suggestions,
                'create_missing_attributes' => ! empty($settings['create_missing_attributes']),
                'create_missing_terms'      => ! empty($settings['create_missing_terms']),
            )
        );
        ?>
				</section>

				<section class="kufs-wizard__step" data-kufs-step="4" data-kufs-wizard-fragment="filter-set">
					<?php
        kufs_render_admin_template(
            'admin-settings/setup-wizard/step-four/generate-and-assign-filter-set',
            array(
                'filter_preview'          => $filter_preview,
                'preview_control_by_key'  => $preview_control_by_key,
                'category_preview'        => $category_preview,
                'match_rows'              => $match_rows,
                'settings'                => $settings,
                'industries'              => $industries,
                'selected_industry'       => $selected_industry,
                'starter_set_id'          => $starter_set_id,
            )
        );
        ?>
				</section>

				<div class="kufs-wizard__actions">
					<button type="button" class="kufs-btn-secondary" data-kufs-prev><?php esc_html_e('Back', 'keyideas-universal-filter-search'); ?></button>
					<div>
						<button type="button" class="kufs-btn-secondary" data-kufs-skip><?php esc_html_e('Skip setup', 'keyideas-universal-filter-search'); ?></button>
						<?php
            /* translators: %1$d: current step number, %2$d: total step count */
            $next_button_label = __('Next (%1$d/%2$d)', 'keyideas-universal-filter-search');
        ?>
						<button type="button" class="kufs-btn-primary" data-kufs-next data-kufs-next-label="<?php echo esc_attr($next_button_label); ?>"><?php esc_html_e('Next (1/4)', 'keyideas-universal-filter-search'); ?></button>
						<button type="submit" class="kufs-btn-primary is-hidden" data-kufs-finish><?php esc_html_e('Finish (4/4)', 'keyideas-universal-filter-search'); ?></button>
					</div>
				</div>

				<nav class="kufs-step-dots" aria-label="<?php esc_attr_e('Setup steps', 'keyideas-universal-filter-search'); ?>">
					<button type="button" class="kufs-step-dot is-active" data-kufs-step-target="1">
						<span class="screen-reader-text"><?php esc_html_e('Step 1: Setup', 'keyideas-universal-filter-search'); ?></span>
					</button>
					<button type="button" class="kufs-step-dot" data-kufs-step-target="2">
						<span class="screen-reader-text"><?php esc_html_e('Step 2: Match', 'keyideas-universal-filter-search'); ?></span>
					</button>
					<button type="button" class="kufs-step-dot" data-kufs-step-target="3">
						<span class="screen-reader-text"><?php esc_html_e('Step 3: Terms', 'keyideas-universal-filter-search'); ?></span>
					</button>
					<button type="button" class="kufs-step-dot" data-kufs-step-target="4">
						<span class="screen-reader-text"><?php esc_html_e('Step 4: Filter set', 'keyideas-universal-filter-search'); ?></span>
					</button>
				</nav>

				<div class="kufs-modal is-hidden" data-kufs-skip-modal aria-hidden="true">
					<div class="kufs-modal__overlay" data-kufs-close-skip-modal></div>
					<div class="kufs-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="kufs-skip-setup-title">
						<div class="kufs-modal__head">
							<div>
								<h3 id="kufs-skip-setup-title"><?php esc_html_e('Skip setup wizard?', 'keyideas-universal-filter-search'); ?></h3>
								<p><?php esc_html_e('We recommend using the Setup Wizard the first time you configure this plugin - it detects and maps your product sources automatically. You can still configure everything by hand afterward.', 'keyideas-universal-filter-search'); ?></p>
							</div>
							<button type="button" class="kufs-modal__close" data-kufs-close-skip-modal aria-label="<?php esc_attr_e('Close', 'keyideas-universal-filter-search'); ?>">
								<span class="dashicons dashicons-no-alt"></span>
							</button>
						</div>
						<div class="kufs-modal__foot">
							<button type="button" class="kufs-btn-secondary" data-kufs-close-skip-modal><?php esc_html_e('Continue with wizard', 'keyideas-universal-filter-search'); ?></button>
							<button type="submit" class="kufs-btn-primary" data-kufs-confirm-skip><?php esc_html_e('Skip and set up manually', 'keyideas-universal-filter-search'); ?></button>
						</div>
					</div>
				</div>
			</form>

			<?php
?>
		</div>
		<?php
    }

    /**
     * Save wizard submission.
     *
     * @return void
     */
    public function handle_submission()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to save setup.', 'keyideas-universal-filter-search'));
        }

        check_admin_referer('kufs_setup_wizard');

        $wizard_action = isset($_POST['kufs_wizard_action']) ? sanitize_key(wp_unslash($_POST['kufs_wizard_action'])) : 'finish';
        $settings      = self::get_settings();

        if ('skip' === $wizard_action) {
            $settings['skipped']    = true;
            $settings['completed']  = false;
            $settings['updated_at'] = current_time('mysql');
            update_option(self::OPTION_NAME, $settings, false);

            wp_safe_redirect(add_query_arg('kufs_status', 'saved', admin_url('admin.php?page=' . AdminMenu::PAGE_SLUG)));
            exit;
        }

        $industries           = self::get_industries();
        $available_filters    = self::get_available_filters();
        $posted_industry      = isset($_POST['industry']) ? sanitize_key(wp_unslash($_POST['industry'])) : 'apparel';
        $posted_site_type     = isset($_POST['site_type']) ? sanitize_key(wp_unslash($_POST['site_type'])) : 'existing';
        $posted_post_type     = 'product';
        $posted_assignment    = 'categories';
        $posted_match_strategy = isset($_POST['match_strategy']) ? sanitize_key(wp_unslash($_POST['match_strategy'])) : 'auto';
        $posted_filter_set_name = isset($_POST['filter_set_name']) ? sanitize_text_field(wp_unslash($_POST['filter_set_name'])) : '';
        $posted_display_mode = isset($_POST['display_mode']) ? sanitize_key(wp_unslash($_POST['display_mode'])) : 'sidebar_accordion';
        $posted_filters       = isset($_POST['filters']) && is_array($_POST['filters']) ? array_map('sanitize_key', wp_unslash($_POST['filters'])) : array();
        $posted_filter_labels = isset($_POST['filter_labels']) && is_array($_POST['filter_labels']) ? map_deep(wp_unslash($_POST['filter_labels']), 'sanitize_text_field') : array();
        $posted_filter_ui_types = isset($_POST['filter_ui_types']) && is_array($_POST['filter_ui_types']) ? map_deep(wp_unslash($_POST['filter_ui_types']), 'sanitize_text_field') : array();
        $posted_filter_ranges = isset($_POST['filter_ranges']) && is_array($_POST['filter_ranges']) ? map_deep(wp_unslash($_POST['filter_ranges']), 'sanitize_text_field') : array();
        $posted_filter_curve_strengths = isset($_POST['filter_curve_strengths']) && is_array($_POST['filter_curve_strengths']) ? map_deep(wp_unslash($_POST['filter_curve_strengths']), 'sanitize_text_field') : array();
        $posted_source_overrides = isset($_POST['source_overrides']) && is_array($_POST['source_overrides']) ? map_deep(wp_unslash($_POST['source_overrides']), 'sanitize_text_field') : array();
        $posted_create_attribute_filters = isset($_POST['create_attribute_filters']) && is_array($_POST['create_attribute_filters']) ? array_map('sanitize_key', wp_unslash($_POST['create_attribute_filters'])) : array();
        $posted_suggestion_filters = isset($_POST['suggestion_filters']) && is_array($_POST['suggestion_filters']) ? array_map('sanitize_key', wp_unslash($_POST['suggestion_filters'])) : array();
        $posted_create_terms  = isset($_POST['create_term_values']) && is_array($_POST['create_term_values']) ? map_deep(wp_unslash($_POST['create_term_values']), 'sanitize_text_field') : array();
        $selected_filters     = array_values(array_intersect(array_keys($available_filters), $posted_filters));
        $selected_industry    = isset($industries[ $posted_industry ]) ? $posted_industry : 'apparel';
        $selected_site_type   = in_array($posted_site_type, array( 'new', 'existing' ), true) ? $posted_site_type : 'existing';
        $selected_assignment  = 'categories';
        $selected_post_type   = 'product';
        $selected_match_strategy = self::normalize_match_strategy($posted_match_strategy);
        $create_filter_set    = ! empty($_POST['create_filter_set']);
        $create_missing_attributes = ! empty($_POST['create_missing_attributes']);
        $create_missing_terms = ! empty($_POST['create_missing_terms']);
        $create_term_values   = self::sanitize_term_creation_values($posted_create_terms, $selected_filters);
        $filter_labels        = self::sanitize_filter_labels($posted_filter_labels, $selected_filters);
        $filter_ui_types      = self::sanitize_filter_ui_types($posted_filter_ui_types, $selected_filters);
        $filter_ranges        = self::sanitize_filter_ranges($posted_filter_ranges, $selected_filters);
        $filter_curve_strengths = self::sanitize_filter_curve_strengths($posted_filter_curve_strengths, $selected_filters);
        $source_overrides     = self::sanitize_source_overrides($posted_source_overrides, $selected_filters);
        $create_attribute_filters = array_values(array_intersect($selected_filters, $posted_create_attribute_filters));
        $suggestion_filters   = array_values(array_intersect($selected_filters, $posted_suggestion_filters));
        $display_mode         = in_array($posted_display_mode, array( 'sidebar_accordion', 'top_bar', 'mobile_drawer' ), true) ? $posted_display_mode : 'sidebar_accordion';

        if ($selected_industry !== $settings['industry']) {
            $selected_filters = $industries[ $selected_industry ]['filters'];
        }

        if (empty($selected_filters)) {
            $selected_filters = $industries[ $selected_industry ]['filters'];
        }

        $selected_filters = self::normalize_industry_filters($selected_industry, $selected_filters);

        $settings = array(
            'site_type'             => $selected_site_type,
            'industry'              => $selected_industry,
            'post_type'             => $selected_post_type,
            'filters'               => $selected_filters,
            'filter_set_name'       => $posted_filter_set_name,
            'filter_labels'         => $filter_labels,
            'filter_ui_types'       => $filter_ui_types,
            'filter_ranges'         => $filter_ranges,
            'filter_curve_strengths' => $filter_curve_strengths,
            'source_overrides'      => $source_overrides,
            'display_mode'          => $display_mode,
            'use_suggested_labels'  => ! empty($_POST['use_suggested_labels']),
            'enable_mobile_drawer'  => ! empty($_POST['enable_mobile_drawer']),
            'assignment_mode'       => $selected_assignment,
            'match_strategy'        => $selected_match_strategy,
            'create_missing_attributes' => $create_missing_attributes,
            'create_attribute_filters' => $create_attribute_filters,
            'create_missing_terms'  => $create_missing_terms,
            'create_term_values'    => $create_term_values,
            'suggestion_filters'    => $suggestion_filters,
            'create_filter_set'     => $create_filter_set,
            'starter_filter_set_id' => absint($settings['starter_filter_set_id']),
            'created_data'          => array(),
            'skipped'               => false,
            'completed'             => true,
            'completed_at'          => current_time('mysql'),
            'updated_at'            => current_time('mysql'),
        );
if ($settings['create_missing_attributes'] || $settings['create_missing_terms']) {
            $settings['created_data'] = self::create_missing_data($settings);
        }

        if ($create_filter_set) {
            $settings['starter_filter_set_id'] = self::save_starter_filter_set($settings);
        }

        update_option(self::OPTION_NAME, $settings, false);
wp_safe_redirect(add_query_arg('kufs_status', 'saved', admin_url('admin.php?page=' . AdminMenu::PAGE_SLUG)));
        exit;
    }

    /**
     * Return refreshed wizard sections for an industry preset.
     *
     * @return void
     */
    public function handle_ajax_industry_preview()
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(
                array( 'message' => __('You do not have permission to preview setup wizard choices.', 'keyideas-universal-filter-search') ),
                403
            );
        }

        check_ajax_referer('kufs_setup_wizard_preview');

        $industries = self::get_industries();
        $industry   = isset($_POST['industry']) ? sanitize_key(wp_unslash($_POST['industry'])) : '';

        if (! isset($industries[ $industry ])) {
            wp_send_json_error(
                array( 'message' => __('Unknown industry preset.', 'keyideas-universal-filter-search') ),
                400
            );
        }

        $this->preview_industry = $industry;

        ob_start();
        $this->render();
        $html = ob_get_clean();

        $this->preview_industry = '';

        $fragments = array();

        foreach (array( 'match', 'terms', 'filter-set' ) as $fragment) {
            $fragments[ $fragment ] = self::extract_wizard_fragment($html, $fragment);
        }

        if (in_array('', $fragments, true)) {
            wp_send_json_error(
                array( 'message' => __('Could not refresh the selected industry preview.', 'keyideas-universal-filter-search') ),
                500
            );
        }

        wp_send_json_success(
            array(
                'industry'      => $industry,
                'industryLabel' => $industries[ $industry ]['label'],
                'fragments'     => $fragments,
            )
        );
    }

    /**
     * Extract one marked wizard section body from rendered markup.
     *
     * @param string $html Rendered wizard markup.
     * @param string $fragment Fragment key.
     * @return string
     */
    private static function extract_wizard_fragment($html, $fragment)
    {
        $pattern = '/<section\b[^>]*data-kufs-wizard-fragment="' . preg_quote($fragment, '/') . '"[^>]*>(.*?)<\/section>/s';

        if (preg_match($pattern, $html, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Return whether the wizard was completed.
     *
     * @return bool
     */
    public static function is_completed()
    {
        return ! empty(self::get_settings()['completed']);
    }

    /**
     * Return whether the wizard was skipped (and not since completed).
     *
     * @return bool
     */
    public static function is_skipped()
    {
        return ! empty(self::get_settings()['skipped']) && empty(self::get_settings()['completed']);
    }
/**
     * Return saved setup settings with defaults.
     *
     * @return array<string, mixed>
     */
    public static function get_settings()
    {
        $defaults = array(
            'site_type'             => 'existing',
            'industry'              => 'apparel',
            'post_type'             => 'product',
            'filters'               => array(),
            'filter_set_name'       => '',
            'display_mode'          => 'sidebar_accordion',
            'use_suggested_labels'  => true,
            'enable_mobile_drawer'  => true,
            'assignment_mode'       => 'categories',
            'filter_labels'         => array(),
            'filter_ui_types'       => array(),
            'filter_ranges'         => array(),
            'filter_curve_strengths' => array(),
            'source_overrides'      => array(),
            'match_strategy'        => 'auto',
            'create_missing_attributes' => true,
            'create_attribute_filters' => array(),
            'create_missing_terms'  => true,
            'create_term_values'    => array(),
            'suggestion_filters'    => array(),
            'create_filter_set'     => true,
            'starter_filter_set_id' => 0,
            'created_data'          => array(),
            'skipped'               => false,
            'completed'             => false,
            'completed_at'          => '',
            'updated_at'            => '',
);

        $saved = get_option(self::OPTION_NAME, array());

        return wp_parse_args(is_array($saved) ? $saved : array(), $defaults);
    }

    /**
     * Return simplified industry presets.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_industries()
    {
        return array(
            'jewelry'     => array(
                'label'         => __('Jewelry & Watches', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-star-filled',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'metal', 'stone', 'ring_size', 'jewelry_type', 'occasion', 'watch_type', 'watch_movement', 'watch_strap_material', 'watch_stones', 'watch_case_size', 'watch_dial_color', 'watch_water_resistance' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Metal', 'Stone', 'Ring Size', 'Jewelry Type', 'Occasion', 'Watch Type', 'Movement', 'Strap Material', 'Stones', 'Case Size', 'Dial Color', 'Water Resistance' ),
            ),
            'apparel'     => array(
                'label'         => __('Apparel & Shoes', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-products',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'gender_section', 'size', 'color', 'fit', 'pattern', 'material', 'occasion', 'shoe_size', 'shoe_color', 'shoe_material', 'shoe_type', 'shoe_sport_activity', 'shoe_closure' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Men/Women Section', 'Size', 'Color', 'Fit', 'Pattern', 'Material', 'Occasion', 'Shoe Size', 'Shoe Color', 'Shoe Material', 'Shoe Type', 'Sport / Activity', 'Closure' ),
            ),
            'electronics' => array(
                'label'         => __('Electronics', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-desktop',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'storage', 'processor', 'ram', 'screen_size', 'battery', 'warranty' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Storage', 'Processor', 'RAM', 'Screen Size', 'Battery', 'Warranty' ),
            ),
            'home_decor'  => array(
                'label'         => __('Home Decor', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-admin-home',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'material', 'color', 'room', 'style', 'dimensions', 'finish' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Material', 'Color', 'Room', 'Style', 'Dimensions', 'Finish' ),
            ),
            'beauty'      => array(
                'label'         => __('Beauty', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-palmtree',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'skin_type', 'concern', 'finish', 'shade', 'hair_type', 'ingredients' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Skin Type', 'Concern', 'Finish', 'Shade', 'Hair Type', 'Ingredients' ),
            ),
            'food'        => array(
                'label'         => __('Food', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-food',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'flavor', 'diet', 'pack_size', 'organic', 'weight', 'origin' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Flavor', 'Diet', 'Pack Size', 'Organic', 'Weight', 'Origin' ),
            ),
            'health'      => array(
                'label'         => __('Health', 'keyideas-universal-filter-search'),
                'icon'          => 'dashicons-heart',
                'filters'       => array( 'category', 'price', 'brand', 'rating', 'availability', 'sort', 'purpose', 'ingredient', 'form', 'dosage', 'dietary_preference', 'age_group' ),
                'filter_labels' => array( 'Category', 'Price', 'Brand', 'Rating', 'Availability', 'Sort', 'Purpose', 'Ingredient', 'Form', 'Dosage', 'Dietary Preference', 'Age Group' ),
            ),
        );
    }

    /**
     * Return all starter filter definitions.
     *
     * @return array<string, array<string, string>>
     */
    public static function get_available_filters()
    {
        return array(
            'category'     => array( 'label' => __('Category', 'keyideas-universal-filter-search'), 'source_type' => 'taxonomy', 'source_key' => 'product_cat', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'price'        => array( 'label' => __('Price', 'keyideas-universal-filter-search'), 'source_type' => 'meta', 'source_key' => '_price', 'ui_type' => 'range', 'ui_type_label' => __('Range slider (Linear)', 'keyideas-universal-filter-search') ),
            'brand'        => array( 'label' => __('Brand', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_brand', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'rating'       => array( 'label' => __('Rating', 'keyideas-universal-filter-search'), 'source_type' => 'meta', 'source_key' => '_wc_average_rating', 'ui_type' => 'radio', 'ui_type_label' => __('Radio buttons', 'keyideas-universal-filter-search') ),
            'availability' => array( 'label' => __('Availability', 'keyideas-universal-filter-search'), 'source_type' => 'meta', 'source_key' => '_stock_status', 'ui_type' => 'toggle', 'ui_type_label' => __('Toggle / Checkbox', 'keyideas-universal-filter-search') ),
            'sort'         => array( 'label' => __('Sort', 'keyideas-universal-filter-search'), 'source_type' => 'system', 'source_key' => 'sort', 'ui_type' => 'sort', 'ui_type_label' => __('Sort selector', 'keyideas-universal-filter-search') ),
            'gender_section' => array( 'label' => __('Men/Women Section', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_gender', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'size'         => array( 'label' => __('Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_size', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'color'        => array( 'label' => __('Color', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_color', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'fit'          => array( 'label' => __('Fit', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_fit', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'pattern'      => array( 'label' => __('Pattern', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_pattern', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'material'     => array( 'label' => __('Material', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_material', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'style'        => array( 'label' => __('Style', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_style', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'shoe_size'    => array( 'label' => __('Shoe Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_size', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'shoe_color'   => array( 'label' => __('Shoe Color', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_color', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'shoe_material' => array( 'label' => __('Shoe Material', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_material', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'shoe_type'    => array( 'label' => __('Shoe Type', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_type', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'shoe_sport_activity' => array( 'label' => __('Sport / Activity', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_activity', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'shoe_closure' => array( 'label' => __('Closure', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shoe_closure', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'metal'        => array( 'label' => __('Metal', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_metal', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'stone'        => array( 'label' => __('Stone', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_stone', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'ring_size'    => array( 'label' => __('Ring Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_ring_size', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'purity'       => array( 'label' => __('Purity', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_purity', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'jewelry_type' => array( 'label' => __('Jewelry Type', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_jewelry_type', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'occasion'     => array( 'label' => __('Occasion', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_occasion', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'watch_type'   => array( 'label' => __('Watch Type', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_type', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'watch_movement' => array( 'label' => __('Movement', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_movement', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'watch_strap_material' => array( 'label' => __('Strap Material', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_strap_material', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'watch_stones' => array( 'label' => __('Stones', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_stones', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'watch_case_size' => array( 'label' => __('Case Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_case_size', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'watch_dial_color' => array( 'label' => __('Dial Color', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_dial_color', 'ui_type' => 'pills', 'ui_type_label' => __('Pills', 'keyideas-universal-filter-search') ),
            'watch_water_resistance' => array( 'label' => __('Water Resistance', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_watch_water_resistance', 'ui_type' => 'radio', 'ui_type_label' => __('Radio Buttons', 'keyideas-universal-filter-search') ),
            'storage'      => array( 'label' => __('Storage', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_storage', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'processor'    => array( 'label' => __('Processor', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_processor', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'ram'          => array( 'label' => __('RAM', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_ram', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'screen_size'  => array( 'label' => __('Screen Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_screen_size', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'battery'      => array( 'label' => __('Battery', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_battery', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'warranty'     => array( 'label' => __('Warranty', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_warranty', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'room'         => array( 'label' => __('Room', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_room', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'dimensions'   => array( 'label' => __('Dimensions', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_dimensions', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'finish'       => array( 'label' => __('Finish', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_finish', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'skin_type'    => array( 'label' => __('Skin Type', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_skin_type', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'concern'      => array( 'label' => __('Concern', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_concern', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'shade'        => array( 'label' => __('Shade', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_shade', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'hair_type'    => array( 'label' => __('Hair Type', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_hair_type', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'ingredients'  => array( 'label' => __('Ingredients', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_ingredients', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'flavor'       => array( 'label' => __('Flavor', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_flavor', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'diet'         => array( 'label' => __('Diet', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_diet', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'pack_size'    => array( 'label' => __('Pack Size', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_pack_size', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'organic'      => array( 'label' => __('Organic', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_organic', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'weight'       => array( 'label' => __('Weight', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_weight', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'origin'       => array( 'label' => __('Origin', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_origin', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'purpose'      => array( 'label' => __('Purpose', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_purpose', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'ingredient'   => array( 'label' => __('Ingredient', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_ingredient', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'form'         => array( 'label' => __('Form', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_form', 'ui_type' => 'icon_labels', 'ui_type_label' => __('Icon circles + labels', 'keyideas-universal-filter-search') ),
            'dosage'       => array( 'label' => __('Dosage', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_dosage', 'ui_type' => 'select', 'ui_type_label' => __('Dropdown', 'keyideas-universal-filter-search') ),
            'dietary_preference' => array( 'label' => __('Dietary Preference', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_dietary_preference', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
            'age_group'    => array( 'label' => __('Age Group', 'keyideas-universal-filter-search'), 'source_type' => 'attribute', 'source_key' => 'pa_age_group', 'ui_type' => 'checkbox', 'ui_type_label' => __('Checkbox list', 'keyideas-universal-filter-search') ),
        );
    }

    /**
     * Normalize selected filters for industry-specific preset changes.
     *
     * @param string             $industry Industry key.
     * @param array<int,string>  $filters Selected filters.
     * @return array<int,string>
     */
    private static function normalize_industry_filters($industry, $filters)
    {
        if ('jewelry' === $industry) {
            $filters = array_values(
                array_filter(
                    $filters,
                    static function ($filter_key) {
                        return 'purity' !== $filter_key;
                    }
                )
            );
        }

        return $filters;
    }

    /**
     * Return public content types for setup.
     *
     * @return array<string, string>
     */
    public static function get_public_post_types()
    {
        return array(
            'product' => __('Products', 'keyideas-universal-filter-search'),
        );
    }

    /**
     * Return a lightweight scan summary for the selected post type.
     *
     * @param string $post_type Post type.
     * @return array<int, array<string, string|int>>
     */
    public static function get_scan_summary($post_type)
    {
        global $wpdb;

        $taxonomies           = get_object_taxonomies($post_type, 'objects');
        $taxonomy_count       = is_array($taxonomies) ? count($taxonomies) : 0;
        $term_count           = 0;
        $woo_attribute_count  = 0;
        $existing_filter_sets = 0;
        $tables               = Installer::get_table_names();

        foreach ($taxonomies as $taxonomy) {
            $taxonomy_terms = wp_count_terms(
                array(
                    'taxonomy'   => $taxonomy->name,
                    'hide_empty' => false,
                )
            );

            if (! is_wp_error($taxonomy_terms)) {
                $term_count += (int) $taxonomy_terms;
            }
        }

        if (function_exists('wc_get_attribute_taxonomies')) {
            $woo_attribute_count = count(wc_get_attribute_taxonomies());
        }

        $table_name = esc_sql($tables['filter_sets']);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing_filter_sets = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return array(
            array( 'label' => __('Product scope', 'keyideas-universal-filter-search'), 'value' => count(self::get_public_post_types()), 'icon' => 'dashicons-products' ),
            array( 'label' => __('Linked taxonomies', 'keyideas-universal-filter-search'), 'value' => $taxonomy_count, 'icon' => 'dashicons-category' ),
            array( 'label' => __('Available terms', 'keyideas-universal-filter-search'), 'value' => $term_count, 'icon' => 'dashicons-tag' ),
            array( 'label' => __('Woo attributes', 'keyideas-universal-filter-search'), 'value' => $woo_attribute_count, 'icon' => 'dashicons-products' ),
            array( 'label' => __('Filter sets', 'keyideas-universal-filter-search'), 'value' => $existing_filter_sets, 'icon' => 'dashicons-filter' ),
        );
    }

    /**
     * Return a scanner report table for the selected post type.
     *
     * @param string $post_type Post type.
     * @return array<int, array<string, string>>
     */
    public static function get_scan_report($post_type)
    {
        global $wpdb;

        $taxonomies           = get_object_taxonomies($post_type, 'objects');
        $term_count           = 0;
        $woo_attribute_count  = 0;
        $meta_count           = 0;
        $existing_filter_sets = 0;
        $tables               = Installer::get_table_names();

        foreach ($taxonomies as $taxonomy) {
            $taxonomy_terms = wp_count_terms(
                array(
                    'taxonomy'   => $taxonomy->name,
                    'hide_empty' => false,
                )
            );

            if (! is_wp_error($taxonomy_terms)) {
                $term_count += (int) $taxonomy_terms;
            }
        }

        if (function_exists('wc_get_attribute_taxonomies')) {
            $woo_attribute_count = count(wc_get_attribute_taxonomies());
        }

        if (post_type_exists($post_type)) {
            $meta_count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT pm.meta_key)
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE p.post_type = %s
					AND pm.meta_key NOT LIKE %s",
                    $post_type,
                    '\_%'
                )
            );
        }

        $table_name = esc_sql($tables['filter_sets']);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing_filter_sets = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return array(
            array(
                'source' => __('Product scope', 'keyideas-universal-filter-search'),
                'result' => __('WooCommerce products', 'keyideas-universal-filter-search'),
                'status' => __('Ready', 'keyideas-universal-filter-search'),
                'tone'   => 'ready',
            ),
            array(
                'source' => __('Taxonomies', 'keyideas-universal-filter-search'),
                'result' => sprintf(
                    /* translators: %d: taxonomy count. */
                    __('%d found', 'keyideas-universal-filter-search'),
                    count($taxonomies)
                ),
                'status' => count($taxonomies) ? __('Ready', 'keyideas-universal-filter-search') : __('Needs setup', 'keyideas-universal-filter-search'),
                'tone'   => count($taxonomies) ? 'ready' : 'warning',
            ),
            array(
                'source' => __('Terms', 'keyideas-universal-filter-search'),
                'result' => sprintf(
                    /* translators: %d: term count. */
                    __('%d found', 'keyideas-universal-filter-search'),
                    $term_count
                ),
                'status' => $term_count ? __('Ready', 'keyideas-universal-filter-search') : __('Optional', 'keyideas-universal-filter-search'),
                'tone'   => $term_count ? 'ready' : 'info',
            ),
            array(
                'source' => __('Woo attributes', 'keyideas-universal-filter-search'),
                'result' => sprintf(
                    /* translators: %d: attribute count. */
                    __('%d found', 'keyideas-universal-filter-search'),
                    $woo_attribute_count
                ),
                'status' => $woo_attribute_count ? __('Ready', 'keyideas-universal-filter-search') : __('Needs review', 'keyideas-universal-filter-search'),
                'tone'   => $woo_attribute_count ? 'ready' : 'warning',
            ),
            array(
                'source' => __('Public meta fields', 'keyideas-universal-filter-search'),
                'result' => sprintf(
                    /* translators: %d: meta field count. */
                    __('%d found', 'keyideas-universal-filter-search'),
                    $meta_count
                ),
                'status' => $meta_count ? __('Optional', 'keyideas-universal-filter-search') : __('None found', 'keyideas-universal-filter-search'),
                'tone'   => $meta_count ? 'info' : 'neutral',
            ),
            array(
                'source' => __('Filter sets', 'keyideas-universal-filter-search'),
                'result' => sprintf(
                    /* translators: %d: filter set count. */
                    __('%d saved', 'keyideas-universal-filter-search'),
                    $existing_filter_sets
                ),
                'status' => $existing_filter_sets ? __('Ready', 'keyideas-universal-filter-search') : __('Not created', 'keyideas-universal-filter-search'),
                'tone'   => $existing_filter_sets ? 'ready' : 'neutral',
            ),
        );
    }

    /**
     * Return match strategy labels.
     *
     * @return array<string, string>
     */
    public static function get_match_strategy_options()
    {
        return array(
            'auto'       => __('Automatic match', 'keyideas-universal-filter-search'),
            'exact'      => __('Exact source key match', 'keyideas-universal-filter-search'),
            'normalized' => __('Text / slug match', 'keyideas-universal-filter-search'),
            'regex'      => __('Regex / pattern match', 'keyideas-universal-filter-search'),
        );
    }

    /**
     * Normalize selected match strategy.
     *
     * @param string $strategy Match strategy.
     * @return string
     */
    private static function normalize_match_strategy($strategy)
    {
        return array_key_exists($strategy, self::get_match_strategy_options()) ? $strategy : 'auto';
    }

    /**
     * Return source matching rows for selected filters.
     *
     * @param array<int, string> $selected_filters Selected filters.
     * @param string             $post_type Post type.
     * @param string             $match_strategy Match strategy.
     * @return array<int, array<string, string>>
     */
    public static function get_match_rows($selected_filters, $post_type, $match_strategy = 'exact')
    {
        $available_filters = self::get_available_filters();
        $match_strategy    = self::normalize_match_strategy($match_strategy);
        $rows              = array();

        foreach ($selected_filters as $filter_key) {
            if (! isset($available_filters[ $filter_key ])) {
                continue;
            }

            $filter     = $available_filters[ $filter_key ];
            $source_key = 'category' === $filter_key ? self::resolve_category_source_key($post_type) : $filter['source_key'];
            $match      = self::get_source_match($filter, $source_key, $post_type, $match_strategy);

            $rows[] = array(
                'filter_key'  => $filter_key,
                'label'      => $filter['label'],
                'source_type' => $filter['source_type'],
                'source_key' => $source_key,
                'found_key'  => $match['found_key'],
                'match_type' => $match['match_type'],
                'match'      => $match['exists'] ? __('Matched', 'keyideas-universal-filter-search') : __('Not found', 'keyideas-universal-filter-search'),
                'action'     => $match['exists'] ? __('Use match', 'keyideas-universal-filter-search') : __('Create or save as suggestion', 'keyideas-universal-filter-search'),
                'tone'       => $match['exists'] ? 'ready' : 'warning',
            );
        }

        return $rows;
    }

    /**
     * Determine source matching details.
     *
     * @param array<string, string> $filter Filter definition.
     * @param string $source_key Source key.
     * @param string $post_type Post type.
     * @param string $match_strategy Match strategy.
     * @return array<string, bool|string>
     */
    private static function get_source_match($filter, $source_key, $post_type, $match_strategy)
    {
        if ('system' === $filter['source_type']) {
            return array(
                'exists'     => true,
                'found_key'  => $source_key,
                'match_type' => __('System handler', 'keyideas-universal-filter-search'),
            );
        }

        if ('meta' === $filter['source_type']) {
            $exists = in_array($source_key, array( '_price', '_stock_status', '_wc_average_rating' ), true);

            return array(
                'exists'     => $exists,
                'found_key'  => $exists ? $source_key : '',
                'match_type' => $exists ? __('Exact meta key', 'keyideas-universal-filter-search') : self::get_match_strategy_options()[ $match_strategy ],
            );
        }

        if (taxonomy_exists($source_key) && is_object_in_taxonomy($post_type, $source_key)) {
            return array(
                'exists'     => true,
                'found_key'  => $source_key,
                'match_type' => __('Exact taxonomy key', 'keyideas-universal-filter-search'),
            );
        }

        if ('exact' === $match_strategy) {
            return array(
                'exists'     => false,
                'found_key'  => '',
                'match_type' => __('Exact source key match', 'keyideas-universal-filter-search'),
            );
        }

        $taxonomies = get_object_taxonomies($post_type, 'objects');
        $needle     = self::normalize_match_text($filter['label']);

        foreach ($taxonomies as $taxonomy) {
            $taxonomy_label = isset($taxonomy->label) ? $taxonomy->label : '';
            $singular_label = isset($taxonomy->labels->singular_name) ? $taxonomy->labels->singular_name : '';
            $haystack       = self::normalize_match_text($taxonomy->name . ' ' . $taxonomy_label . ' ' . $singular_label);

            if (in_array($match_strategy, array( 'auto', 'normalized' ), true) && false !== strpos($haystack, $needle)) {
                return array(
                    'exists'     => true,
                    'found_key'  => $taxonomy->name,
                    'match_type' => __('Text / slug match', 'keyideas-universal-filter-search'),
                );
            }

            if (in_array($match_strategy, array( 'auto', 'regex' ), true) && preg_match('/(^|[_\-\s])' . preg_quote($needle, '/') . '($|[_\-\s])/i', $haystack)) {
                return array(
                    'exists'     => true,
                    'found_key'  => $taxonomy->name,
                    'match_type' => __('Regex / pattern match', 'keyideas-universal-filter-search'),
                );
            }
        }

        return array(
            'exists'     => false,
            'found_key'  => '',
            'match_type' => self::get_match_strategy_options()[ $match_strategy ],
        );
    }

    /**
     * Normalize text for matching.
     *
     * @param string $text Source text.
     * @return string
     */
    private static function normalize_match_text($text)
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($text)), '_');
    }

    /**
     * Return suggested terms for selected filters.
     *
     * @param array<int, string> $selected_filters Selected filters.
     * @param string             $industry Industry key.
     * @return array<string, array<int, string>>
     */
    public static function get_term_suggestions($selected_filters, $industry)
    {
        $available_filters = self::get_available_filters();
        $terms             = self::get_industry_term_dictionary();
        $suggestions       = array();

        foreach ($selected_filters as $filter_key) {
            if (! isset($terms[ $industry ][ $filter_key ], $available_filters[ $filter_key ])) {
                continue;
            }

            $suggestions[ $available_filters[ $filter_key ]['label'] ] = $terms[ $industry ][ $filter_key ];
        }

        return $suggestions;
    }

    /**
     * Return term-level mapping rows for setup review.
     *
     * @param array<int, string> $selected_filters Selected filters.
     * @param string             $industry Industry key.
     * @param string             $post_type Post type.
     * @param string             $match_strategy Match strategy.
     * @param array<string,mixed> $settings Setup settings.
     * @return array<int, array<string, string>>
     */
    public static function get_term_mapping_rows($selected_filters, $industry, $post_type, $match_strategy, $settings = array())
    {
        $available_filters = self::get_available_filters();
        $term_dictionary   = self::get_industry_term_dictionary();
        $match_strategy    = self::normalize_match_strategy($match_strategy);
        $source_overrides  = ! empty($settings['source_overrides']) && is_array($settings['source_overrides']) ? $settings['source_overrides'] : array();
        $rows              = array();

        foreach ($selected_filters as $filter_key) {
            if (empty($term_dictionary[ $industry ][ $filter_key ]) || empty($available_filters[ $filter_key ])) {
                continue;
            }

            $filter     = $available_filters[ $filter_key ];
            $source_key = 'category' === $filter_key ? self::resolve_category_source_key($post_type) : $filter['source_key'];
            $source_match = self::get_source_match($filter, $source_key, $post_type, $match_strategy);

            if (! empty($source_match['found_key'])) {
                $source_key = $source_match['found_key'];
            }

            if (! empty($source_overrides[ $filter_key ])) {
                $source_key = $source_overrides[ $filter_key ];
            }

            foreach ($term_dictionary[ $industry ][ $filter_key ] as $term_name) {
                $match = self::get_term_match($source_key, $term_name, $match_strategy);

                $rows[] = array(
                    'filter_key'        => $filter_key,
                    'attribute'         => $filter['label'],
                    'source_key'        => $source_key,
                    'recommended_term'  => $term_name,
                    'existing_match'    => $match['existing_match'],
                    'match_type'        => $match['match_type'],
                    'suggested_label'   => $term_name,
                    'action_key'        => $match['action_key'],
                );
            }
        }

        return $rows;
    }

    /**
     * Determine term match details.
     *
     * @param string $taxonomy Taxonomy key.
     * @param string $term_name Term name.
     * @param string $match_strategy Match strategy.
     * @return array<string, string>
     */
    private static function get_term_match($taxonomy, $term_name, $match_strategy)
    {
        if (! taxonomy_exists($taxonomy)) {
            return array(
                'existing_match' => __('Not found', 'keyideas-universal-filter-search'),
                'match_type'     => __('Not Found', 'keyideas-universal-filter-search'),
                'action_key'     => 'create',
            );
        }

        $exact = term_exists($term_name, $taxonomy);

        if ($exact && ! is_wp_error($exact)) {
            return array(
                'existing_match' => $term_name,
                'match_type'     => __('Exact Match', 'keyideas-universal-filter-search'),
                'action_key'     => 'use',
            );
        }

        if ('exact' === $match_strategy) {
            return array(
                'existing_match' => __('Not found', 'keyideas-universal-filter-search'),
                'match_type'     => __('Not Found', 'keyideas-universal-filter-search'),
                'action_key'     => 'create',
            );
        }

        $terms = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
            )
        );

        if (is_wp_error($terms)) {
            return array(
                'existing_match' => __('Not found', 'keyideas-universal-filter-search'),
                'match_type'     => __('Not Found', 'keyideas-universal-filter-search'),
                'action_key'     => 'create',
            );
        }

        $needle       = self::normalize_match_text($term_name);
        $needle_parts = array_filter(explode('_', $needle));

        foreach ($terms as $term) {
            $haystack = self::normalize_match_text($term->name . ' ' . $term->slug);

            if (count($needle_parts) > 1 && in_array($match_strategy, array( 'auto', 'normalized' ), true) && false !== strpos($haystack, $needle)) {
                return array(
                    'existing_match' => $term->name,
                    'match_type'     => __('Text Match', 'keyideas-universal-filter-search'),
                    'action_key'     => 'review',
                );
            }

            if (count($needle_parts) > 1 && in_array($match_strategy, array( 'auto', 'regex' ), true) && preg_match('/' . preg_quote($needle, '/') . '/i', $haystack)) {
                return array(
                    'existing_match' => $term->name,
                    'match_type'     => __('Regex Match', 'keyideas-universal-filter-search'),
                    'action_key'     => 'review',
                );
            }
        }

        return array(
            'existing_match' => __('Not found', 'keyideas-universal-filter-search'),
            'match_type'     => __('Not Found', 'keyideas-universal-filter-search'),
            'action_key'     => 'create',
        );
    }

    /**
     * Sanitize selected term creation values.
     *
     * @param array<string, mixed> $posted_terms Posted term values.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, array<int, string>>
     */
    private static function sanitize_term_creation_values($posted_terms, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $clean           = array();

        foreach ($posted_terms as $filter_key => $terms) {
            $filter_key = sanitize_key($filter_key);

            if (! isset($allowed_filters[ $filter_key ]) || ! is_array($terms)) {
                continue;
            }

            $clean[ $filter_key ] = array_values(array_filter(array_map('sanitize_text_field', $terms)));
        }

        return $clean;
    }

    /**
     * Sanitize filter label overrides from the setup preview.
     *
     * @param array<string, mixed> $posted_labels Posted labels.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, string>
     */
    private static function sanitize_filter_labels($posted_labels, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $clean           = array();

        foreach ($posted_labels as $filter_key => $label) {
            $filter_key = sanitize_key($filter_key);

            if (! isset($allowed_filters[ $filter_key ])) {
                continue;
            }

            $label = sanitize_text_field($label);

            if ('' !== $label) {
                $clean[ $filter_key ] = $label;
            }
        }

        return $clean;
    }

    /**
     * Sanitize filter UI type overrides from the setup preview.
     *
     * @param array<string, mixed> $posted_ui_types Posted UI types.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, string>
     */
    private static function sanitize_filter_ui_types($posted_ui_types, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $available_filters = self::get_available_filters();
        $ui_options      = array_intersect_key(self::get_ui_type_options(), array_flip(\kufs_get_allowed_ui_types()));
        $clean           = array();

        foreach ($posted_ui_types as $filter_key => $ui_type) {
            $filter_key = sanitize_key($filter_key);
            $ui_type    = sanitize_key($ui_type);

            if (isset($allowed_filters[ $filter_key ], $available_filters[ $filter_key ], $ui_options[ $ui_type ])) {
                $filter = $available_filters[ $filter_key ];
                $clean[ $filter_key ] = self::normalize_filter_ui_type($filter['source_type'], $filter['source_key'], $filter_key, $ui_type);
            }
        }

        return $clean;
    }

    /**
     * Sanitize range min/max values from the filter editor.
     *
     * @param array<string, mixed> $posted_ranges Posted range values.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, array<string, int>>
     */
    private static function sanitize_filter_ranges($posted_ranges, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $clean           = array();

        foreach ($posted_ranges as $filter_key => $range) {
            $filter_key = sanitize_key($filter_key);

            if (! isset($allowed_filters[ $filter_key ]) || ! is_array($range)) {
                continue;
            }

            $min = isset($range['min']) ? absint($range['min']) : 0;
            $max = isset($range['max']) ? absint($range['max']) : 0;

            if ($max <= $min) {
                $max = $min + 100;
            }

            $clean[ $filter_key ] = array(
                'min' => $min,
                'max' => $max,
            );
        }

        return $clean;
    }

    /**
     * Sanitize non-linear range curve-strength values from the filter editor.
     *
     * @param array<string, mixed> $posted_curve_strengths Posted curve-strength values.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, float>
     */
    private static function sanitize_filter_curve_strengths($posted_curve_strengths, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $clean           = array();

        foreach ($posted_curve_strengths as $filter_key => $curve_strength) {
            $filter_key = sanitize_key($filter_key);

            if (! isset($allowed_filters[ $filter_key ])) {
                continue;
            }

            $clean[ $filter_key ] = max(1.0, min(5.0, (float) $curve_strength));
        }

        return $clean;
    }

    /**
     * Sanitize accepted source overrides from the match step.
     *
     * @param array<string, mixed> $posted_overrides Posted source overrides.
     * @param array<int, string>   $selected_filters Selected filters.
     * @return array<string, string>
     */
    private static function sanitize_source_overrides($posted_overrides, $selected_filters)
    {
        $allowed_filters = array_flip($selected_filters);
        $clean           = array();

        foreach ($posted_overrides as $filter_key => $source_key) {
            $filter_key = sanitize_key($filter_key);

            if (! isset($allowed_filters[ $filter_key ])) {
                continue;
            }

            $source_key = sanitize_key($source_key);

            if ('' !== $source_key) {
                $clean[ $filter_key ] = $source_key;
            }
        }

        return $clean;
    }

    /**
     * Create explicitly approved missing attributes and starter terms.
     *
     * @param array<string, mixed> $settings Saved setup settings.
     * @return array<string, int>
     */
    public static function create_missing_data($settings)
    {
$available_filters = self::get_available_filters();
        $term_dictionary   = self::get_industry_term_dictionary();
        $created           = array(
            'attributes' => 0,
            'terms'      => 0,
            'skipped'    => 0,
        );
        $attribute_filter_allow = ! empty($settings['create_attribute_filters']) && is_array($settings['create_attribute_filters']) ? array_flip($settings['create_attribute_filters']) : null;

        foreach ($settings['filters'] as $filter_key) {
            if (! isset($available_filters[ $filter_key ])) {
                continue;
            }

            $filter = $available_filters[ $filter_key ];

            if ('attribute' !== $filter['source_type']) {
                continue;
            }

            $taxonomy = ! empty($settings['source_overrides'][ $filter_key ]) ? $settings['source_overrides'][ $filter_key ] : $filter['source_key'];

            if (! taxonomy_exists($taxonomy) && ! empty($settings['create_missing_attributes']) && (null === $attribute_filter_allow || isset($attribute_filter_allow[ $filter_key ]))) {
                if (self::create_woocommerce_attribute($filter['source_key'], $filter['label'], $settings['post_type'])) {
                    $created['attributes']++;
                    $taxonomy = $filter['source_key'];
                } else {
                    $created['skipped']++;
                }
            }

            if (empty($settings['create_missing_terms']) || empty($term_dictionary[ $settings['industry'] ][ $filter_key ])) {
                continue;
            }

            if (! taxonomy_exists($taxonomy)) {
                $created['skipped']++;
                continue;
            }

            $terms_to_create = ! empty($settings['create_term_values'][ $filter_key ]) ? $settings['create_term_values'][ $filter_key ] : $term_dictionary[ $settings['industry'] ][ $filter_key ];

            foreach ($terms_to_create as $term_name) {
                if (term_exists($term_name, $taxonomy)) {
                    continue;
                }

                $inserted = wp_insert_term($term_name, $taxonomy);

                if (is_wp_error($inserted)) {
                    $created['skipped']++;
                    continue;
                }

                $created['terms']++;
            }
        }

        return $created;
    }

    /**
     * Create a WooCommerce global attribute and register it for the current request.
     *
     * @param string $taxonomy Attribute taxonomy key, such as pa_color.
     * @param string $label Attribute label.
     * @param string $post_type Post type.
     * @return bool
     */
    private static function create_woocommerce_attribute($taxonomy, $label, $post_type)
    {
        if (0 !== strpos($taxonomy, 'pa_') || ! function_exists('wc_create_attribute')) {
            return false;
        }

        $attribute_slug = substr($taxonomy, 3);
        $result         = wc_create_attribute(
            array(
                'name'         => $label,
                'slug'         => $attribute_slug,
                'type'         => 'select',
                'order_by'     => 'menu_order',
                'has_archives' => false,
            )
        );

        if (is_wp_error($result)) {
            return false;
        }

        if (! taxonomy_exists($taxonomy)) {
            register_taxonomy(
                wc_attribute_taxonomy_name($attribute_slug),
                array( $post_type ),
                array(
                    'labels'       => array(
                        'name'          => $label,
                        'singular_name' => $label,
                    ),
                    'hierarchical' => false,
                    'public'       => false,
                    'show_ui'      => false,
                    'query_var'    => true,
                    'rewrite'      => false,
                )
            );
        }

        delete_transient('wc_attribute_taxonomies');

        return true;
    }

    /**
     * Return starter term dictionaries by industry.
     *
     * @return array<string, array<string, array<int, string>>>
     */
    private static function get_industry_term_dictionary()
    {
        return array(
            'apparel'     => array(
                'gender_section'      => array( 'Men', 'Women', 'Unisex', 'Kids' ),
                'size'                => array( 'XS', 'S', 'M', 'L', 'XL', 'XXL' ),
                'color'               => array( 'Black', 'White', 'Blue', 'Red', 'Green', 'Beige' ),
                'fit'                 => array( 'Regular', 'Slim', 'Relaxed', 'Oversized' ),
                'pattern'             => array( 'Solid', 'Striped', 'Printed', 'Checked' ),
                'material'            => array( 'Cotton', 'Linen', 'Denim', 'Polyester' ),
                'occasion'            => array( 'Casual', 'Formal', 'Party', 'Workwear' ),
                'shoe_size'           => array( '6', '7', '8', '9', '10', '11' ),
                'shoe_color'          => array( 'Black', 'White', 'Brown', 'Blue', 'Grey' ),
                'shoe_type'           => array( 'Sneakers', 'Running', 'Formal', 'Sandals', 'Boots' ),
                'shoe_sport_activity' => array( 'Running', 'Training', 'Walking', 'Football' ),
                'shoe_material'       => array( 'Leather', 'Mesh', 'Canvas', 'Synthetic' ),
                'shoe_closure'        => array( 'Lace-up', 'Slip-on', 'Velcro', 'Buckle' ),
            ),
            'jewelry'     => array(
                'metal'                 => array( 'Yellow Gold 14K', 'Yellow Gold 18K', 'White Gold 14K', 'White Gold 18K', 'Rose Gold 14K', 'Rose Gold 18K', '925 Silver', 'Platinum' ),
                'stone'                 => array( 'Diamond', 'Ruby', 'Emerald', 'Sapphire' ),
                'ring_size'             => array( '5', '6', '7', '8', '9' ),
                'jewelry_type'          => array( 'Rings', 'Earrings', 'Necklaces', 'Bracelets' ),
                'occasion'              => array( 'Daily Wear', 'Wedding', 'Party', 'Gift' ),
                'watch_type'            => array( 'Luxury Watch', 'Dress Watch', 'Dive Watch', 'Chronograph', 'Analog', 'Analog-Digital', 'Digital', 'Hybrid Smart Watch' ),
                'watch_movement'        => array( 'Automatic', 'Manual Automatic', 'Manual Wind', 'Spring Drive', 'Quartz' ),
                'watch_strap_material'  => array( 'Oystersteel', 'Steel', 'Fabric', 'Leather', 'Titanium', 'Silver', 'Yellow Gold', 'White Gold', 'Rose Gold' ),
                'watch_stones'          => array( 'Diamonds', 'Sapphire', 'Ruby', 'Emerald', 'Citrine' ),
                'watch_case_size'       => array( '31mm', '36mm', '38mm', '40mm', '41mm', '42mm', '44mm', '46mm' ),
                'watch_dial_color'      => array( 'Black', 'White', 'Blue', 'Green', 'Silver', 'Champagne', 'Mother of Pearl' ),
                'watch_water_resistance' => array( '30m', '50m', '100m', '200m', '300m+', '1000m+' ),
            ),
            'electronics' => array(
                'storage'     => array( '64GB', '128GB', '256GB', '512GB', '1TB' ),
                'processor'   => array( 'Intel i5', 'Intel i7', 'Ryzen 5', 'Ryzen 7' ),
                'ram'         => array( '4GB', '8GB', '16GB', '32GB' ),
                'screen_size' => array( '13 inch', '15 inch', '24 inch', '32 inch' ),
                'battery'     => array( '3000mAh', '5000mAh', 'Long Battery Life' ),
                'warranty'    => array( '6 Months', '1 Year', '2 Years' ),
            ),
            'home_decor'  => array(
                'material'   => array( 'Wood', 'Metal', 'Glass', 'Fabric' ),
                'color'      => array( 'White', 'Black', 'Brown', 'Grey', 'Gold' ),
                'room'       => array( 'Living Room', 'Bedroom', 'Kitchen', 'Office' ),
                'style'      => array( 'Modern', 'Traditional', 'Minimal', 'Rustic' ),
                'dimensions' => array( 'Small', 'Medium', 'Large' ),
                'finish'     => array( 'Matte', 'Glossy', 'Natural', 'Polished' ),
            ),
            'beauty'      => array(
                'skin_type'   => array( 'Dry', 'Oily', 'Combination', 'Sensitive' ),
                'concern'     => array( 'Acne', 'Aging', 'Dryness', 'Pigmentation' ),
                'finish'      => array( 'Matte', 'Dewy', 'Natural', 'Glossy' ),
                'shade'       => array( 'Light', 'Medium', 'Tan', 'Deep' ),
                'hair_type'   => array( 'Straight', 'Wavy', 'Curly', 'Coily' ),
                'ingredients' => array( 'Aloe', 'Vitamin C', 'Retinol', 'Hyaluronic Acid' ),
            ),
            'food'        => array(
                'flavor'    => array( 'Sweet', 'Spicy', 'Salted', 'Chocolate' ),
                'diet'      => array( 'Vegan', 'Gluten Free', 'Sugar Free', 'Keto' ),
                'pack_size' => array( 'Single', 'Pack of 2', 'Family Pack', 'Bulk' ),
                'organic'   => array( 'Organic', 'Non Organic' ),
                'weight'    => array( '250g', '500g', '1kg', '5kg' ),
                'origin'    => array( 'India', 'Imported', 'Local' ),
            ),
            'health'      => array(
                'purpose'            => array( 'Immunity', 'Energy', 'Sleep', 'Digestion' ),
                'ingredient'         => array( 'Protein', 'Vitamin C', 'Omega 3', 'Calcium' ),
                'form'               => array( 'Tablet', 'Capsule', 'Powder', 'Liquid' ),
                'dosage'             => array( 'Daily', 'Weekly', 'As Needed' ),
                'dietary_preference' => array( 'Vegan', 'Sugar Free', 'Gluten Free' ),
                'age_group'          => array( 'Kids', 'Adults', 'Seniors' ),
            ),
        );
    }

    /**
     * Return UI type labels available in the setup preview.
     *
     * @return array<string, string>
     */
    private static function get_ui_type_options()
    {
        return array(
            'checkbox'     => __('Checkbox list', 'keyideas-universal-filter-search'),
            'icon_circles' => __('Icon circles', 'keyideas-universal-filter-search'),
            'icon_labels'  => __('Icon circles + labels', 'keyideas-universal-filter-search'),
            'icon_pills'   => __('Icon pills (legacy)', 'keyideas-universal-filter-search'),
            'pills'        => __('Pills', 'keyideas-universal-filter-search'),
            'select'   => __('Dropdown', 'keyideas-universal-filter-search'),
            'radio'    => __('Radio buttons', 'keyideas-universal-filter-search'),
            'range'    => __('Range slider (Linear)', 'keyideas-universal-filter-search'),
            'range_nonlinear' => __('Range slider (Non-linear)', 'keyideas-universal-filter-search'),
            'stepper'  => __('Stepper slider', 'keyideas-universal-filter-search'),
            'sort'     => __('Sort selector', 'keyideas-universal-filter-search'),
            'toggle'   => __('Toggle / Checkbox', 'keyideas-universal-filter-search'),
        );
    }

    /**
     * Return the locked UI type for known source keys that require a specific control.
     *
     * @param string $source_type Source type.
     * @param string $source_key Source key.
     * @param string $filter_key Filter key.
     * @return string
     */
    private static function get_locked_filter_ui_type($source_type, $source_key, $filter_key = '')
    {
        $source_type = sanitize_key($source_type);
        $source_key  = sanitize_text_field($source_key);
        $filter_key  = sanitize_key($filter_key);

        if ('system' === $source_type && 'sort' === $source_key) {
            return 'sort';
        }

        if ('price' === $filter_key || '_price' === $source_key) {
            return \kufs_is_ui_type_allowed('range_nonlinear') ? '' : 'range';
        }

        if ('availability' === $filter_key || '_stock_status' === $source_key) {
            return 'toggle';
        }

        if ('rating' === $filter_key || '_wc_average_rating' === $source_key) {
            return 'radio';
        }

        return '';
    }

    /**
     * Return UI type options valid for a specific filter/source.
     *
     * Price supports linear and non-linear range sliders —
     * never the full UI type list, even when {@see get_locked_filter_ui_type} reports no single lock.
     *
     * @param string $source_type Source type.
     * @param string $source_key Source key.
     * @param string $filter_key Filter key.
     * @return array<string,string>
     */
    public static function get_ui_type_options_for_filter($source_type, $source_key, $filter_key = '')
    {
        if ('price' === $filter_key || '_price' === $source_key) {
            $price_options = array_intersect_key(self::get_ui_type_options(), array_flip(array( 'range', 'range_nonlinear' )));

            return array_intersect_key($price_options, array_flip(\kufs_get_allowed_ui_types()));
        }

        $options = self::get_ui_type_options();
        $locked  = self::get_locked_filter_ui_type($source_type, $source_key, $filter_key);

        if ('' !== $locked && isset($options[ $locked ])) {
            return array( $locked => $options[ $locked ] );
        }

        if (! in_array($source_type, array( 'attribute', 'taxonomy' ), true)) {
            unset($options['stepper']);
        }

        return array_intersect_key($options, array_flip(\kufs_get_allowed_ui_types()));
    }

    /**
     * Normalize a selected UI type against known source constraints.
     *
     * @param string $source_type Source type.
     * @param string $source_key Source key.
     * @param string $filter_key Filter key.
     * @param string $ui_type Selected UI type.
     * @return string
     */
    private static function normalize_filter_ui_type($source_type, $source_key, $filter_key, $ui_type)
    {
        $options = self::get_ui_type_options_for_filter($source_type, $source_key, $filter_key);
        $ui_type = sanitize_key($ui_type);

        if (isset($options[ $ui_type ])) {
            return $ui_type;
        }

        reset($options);
        return (string) key($options);
    }

    /**
     * Return generated filter preview rows.
     *
     * @param array<int, string> $selected_filters Selected filters.
     * @param string             $post_type Post type.
     * @param string             $match_strategy Match strategy.
     * @param string             $industry Industry key.
     * @param array<string,mixed> $settings Setup settings.
     * @return array<int, array<string, string>>
     */
    private static function get_filter_set_preview_rows($selected_filters, $post_type, $match_strategy, $industry = 'apparel', $settings = array())
    {
        $available_filters = self::get_available_filters();
        $term_dictionary   = self::get_industry_term_dictionary();
        $ui_options        = self::get_ui_type_options();
        $filter_labels     = ! empty($settings['filter_labels']) && is_array($settings['filter_labels']) ? $settings['filter_labels'] : array();
        $filter_ui_types   = ! empty($settings['filter_ui_types']) && is_array($settings['filter_ui_types']) ? $settings['filter_ui_types'] : array();
        $filter_ranges     = ! empty($settings['filter_ranges']) && is_array($settings['filter_ranges']) ? $settings['filter_ranges'] : array();
        $filter_curve_strengths = ! empty($settings['filter_curve_strengths']) && is_array($settings['filter_curve_strengths']) ? $settings['filter_curve_strengths'] : array();
        $source_overrides  = ! empty($settings['source_overrides']) && is_array($settings['source_overrides']) ? $settings['source_overrides'] : array();
        $create_attribute_filters = ! empty($settings['create_attribute_filters']) && is_array($settings['create_attribute_filters']) ? $settings['create_attribute_filters'] : array();
        $rows              = array();

        foreach ($selected_filters as $filter_key) {
            if (! isset($available_filters[ $filter_key ])) {
                continue;
            }

            $filter     = $available_filters[ $filter_key ];
            $source_key = 'category' === $filter_key ? self::resolve_category_source_key($post_type) : $filter['source_key'];
            $match      = self::get_source_match($filter, $source_key, $post_type, self::normalize_match_strategy($match_strategy));
            $label      = ! empty($filter_labels[ $filter_key ]) ? $filter_labels[ $filter_key ] : $filter['label'];
            $ui_type    = ! empty($filter_ui_types[ $filter_key ]) && isset($ui_options[ $filter_ui_types[ $filter_key ] ]) ? $filter_ui_types[ $filter_key ] : $filter['ui_type'];
            if ('price' === $filter_key && empty($filter_ui_types[ $filter_key ])) {
                $ui_type = 'range';
            }
            $range      = ! empty($filter_ranges[ $filter_key ]) && is_array($filter_ranges[ $filter_key ]) ? $filter_ranges[ $filter_key ] : self::get_default_filter_range($filter_key);
            $curve_strength = isset($filter_curve_strengths[ $filter_key ]) ? max(1.0, min(5.0, (float) $filter_curve_strengths[ $filter_key ])) : 2.0;

            if (! empty($match['found_key'])) {
                $source_key = $match['found_key'];
            }

            if (! empty($source_overrides[ $filter_key ])) {
                $source_key = $source_overrides[ $filter_key ];
            }


            $ui_type = self::normalize_filter_ui_type($filter['source_type'], $source_key, $filter_key, $ui_type);
            $is_generated = ! empty($match['exists']) || ! empty($match['found_key']) || ! empty($source_overrides[ $filter_key ]);

            if ('attribute' === $filter['source_type'] && in_array($filter_key, $create_attribute_filters, true)) {
                $is_generated = true;
            }

            $rows[] = array(
                'filter_key'     => $filter_key,
                'label'          => $label,
                'source_key'     => $source_key,
                'source_type'    => $filter['source_type'],
                'ui_type'        => $ui_type,
                'ui_type_label'  => $ui_options[ $ui_type ],
                'selection_mode' => in_array($ui_type, array( 'radio', 'select', 'sort', 'range', 'range_nonlinear', 'toggle' ), true) ? __('Single', 'keyideas-universal-filter-search') : __('Multiple', 'keyideas-universal-filter-search'),
                'preview_terms'  => ! empty($term_dictionary[ $industry ][ $filter_key ]) ? array_slice($term_dictionary[ $industry ][ $filter_key ], 0, 5) : self::get_default_preview_terms($filter_key),
                'range_min'      => isset($range['min']) ? absint($range['min']) : 0,
                'range_max'      => isset($range['max']) ? absint($range['max']) : 1000,
                'curve_strength' => $curve_strength,
                'is_generated'   => $is_generated,
            );
        }

        return $rows;
    }

    /**
     * Return fallback preview values for filters without industry terms.
     *
     * @param string $filter_key Filter key.
     * @return array<int, string>
     */
    private static function get_default_preview_terms($filter_key)
    {
        $defaults = array(
            'category'     => array( 'Rings', 'Earrings', 'Necklaces', 'Bracelets' ),
            'price'        => array( 'Under 500', '500 - 1000', '1000 - 2500', '2500+' ),
            'rating'       => array( '5 stars', '4 stars and up', '3 stars and up' ),
            'availability' => array( 'In stock', 'On sale' ),
            'sort'         => array( 'Best match', 'Newest', 'Price: low to high', 'Price: high to low' ),
        );

        return isset($defaults[ $filter_key ]) ? $defaults[ $filter_key ] : array( 'Option 1', 'Option 2', 'Option 3' );
    }

    /**
     * Return default min/max values for range controls.
     *
     * @param string $filter_key Filter key.
     * @return array<string, int>
     */
    private static function get_default_filter_range($filter_key)
    {
        $defaults = array(
            'price' => array(
                'min' => 100,
                'max' => 10000,
            ),
        );

        return isset($defaults[ $filter_key ]) ? $defaults[ $filter_key ] : array(
            'min' => 0,
            'max' => 100,
        );
    }

    /**
     * Render a frontend-style preview control for a generated filter.
     *
     * @param array<string, mixed> $row Preview row.
     * @return void
     */
    public static function render_filter_preview_control($row)
    {
        $terms                 = ! empty($row['preview_terms']) && is_array($row['preview_terms']) ? $row['preview_terms'] : self::get_default_preview_terms($row['filter_key']);
        $is_multiple_selection = in_array($row['selection_mode'], array( 'multiple', __('Multiple', 'keyideas-universal-filter-search') ), true);
        $show_multi_select     = false; // Setup Wizard preview never needs the scrollable multi-select listbox widget.

        if (in_array($row['ui_type'], array( 'range', 'range_nonlinear' ), true)) {
            $range_min = isset($row['range_min']) ? absint($row['range_min']) : 0;
            $range_max = isset($row['range_max']) ? absint($row['range_max']) : 100;
            ?>
			<div class="kufs-range-preview" data-kufs-range-preview>
				<div class="kufs-range-preview__values">
					<span data-kufs-range-min-label><?php echo esc_html(self::format_range_value($row['filter_key'], $range_min)); ?></span>
					<span data-kufs-range-max-label><?php echo esc_html(self::format_range_value($row['filter_key'], $range_max)); ?></span>
				</div>
				<div class="kufs-range-preview__track" style="--kufs-range-start: 0%; --kufs-range-end: 100%;">
					<span></span>
					<input type="range" min="<?php echo esc_attr($range_min); ?>" max="<?php echo esc_attr($range_max); ?>" value="<?php echo esc_attr($range_min); ?>" data-kufs-preview-range="min" aria-label="<?php esc_attr_e('Preview minimum range value', 'keyideas-universal-filter-search'); ?>" />
					<input type="range" min="<?php echo esc_attr($range_min); ?>" max="<?php echo esc_attr($range_max); ?>" value="<?php echo esc_attr($range_max); ?>" data-kufs-preview-range="max" aria-label="<?php esc_attr_e('Preview maximum range value', 'keyideas-universal-filter-search'); ?>" />
				</div>
			</div>
			<?php
            return;
        }

        if ('stepper' === $row['ui_type'] && \kufs_is_ui_type_allowed('stepper')) {
            $step_terms = array_values($terms);
            if (count($step_terms) < 2) {
                $step_terms = array( __('Step 1', 'keyideas-universal-filter-search'), __('Step 2', 'keyideas-universal-filter-search') );
            }
            $max_index = count($step_terms);
            ?>
			<div class="kufs-stepper-preview" data-kufs-stepper-preview>
				<div class="kufs-stepper-preview__track">
					<?php for ($segment_index = 0; $segment_index < $max_index; $segment_index++) : ?>
						<span class="kufs-stepper-preview__segment is-active" data-kufs-stepper-preview-segment-index="<?php echo esc_attr((string) $segment_index); ?>"></span>
					<?php endfor; ?>
					<input type="range" min="0" max="<?php echo esc_attr((string) $max_index); ?>" step="1" value="0" data-kufs-stepper-preview-range="min" aria-label="<?php esc_attr_e('Preview minimum step', 'keyideas-universal-filter-search'); ?>" />
					<input type="range" min="0" max="<?php echo esc_attr((string) $max_index); ?>" step="1" value="<?php echo esc_attr((string) $max_index); ?>" data-kufs-stepper-preview-range="max" aria-label="<?php esc_attr_e('Preview maximum step', 'keyideas-universal-filter-search'); ?>" />
				</div>
				<div class="kufs-stepper-preview__labels">
					<?php foreach ($step_terms as $index => $term) : ?>
						<span class="kufs-stepper-preview__label is-active" data-kufs-stepper-preview-label-index="<?php echo esc_attr((string) $index); ?>"><?php echo esc_html($term); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
            return;
        }

        if ('sort' === $row['ui_type'] || 'select' === $row['ui_type']) {
            ?>
			<select class="kufs-preview-select" aria-label="<?php echo esc_attr($row['label']); ?>" <?php echo $show_multi_select && 'select' === $row['ui_type'] && $is_multiple_selection ? 'multiple size="' . esc_attr((string) min(5, max(3, count($terms)))) . '"' : ''; ?>>
				<?php if (! $show_multi_select || ! $is_multiple_selection || 'sort' === $row['ui_type']) : ?>
					<option><?php echo esc_html('sort' === $row['ui_type'] ? __('Best match', 'keyideas-universal-filter-search') : __('Select an option', 'keyideas-universal-filter-search')); ?></option>
				<?php endif; ?>
				<?php foreach ($terms as $index => $term) : ?>
					<option <?php selected($show_multi_select && $is_multiple_selection && $index < 2); ?>><?php echo esc_html($term); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
            return;
        }

        if (\kufs_is_icon_ui_type($row['ui_type'])) {
            $show_labels = 'icon_circles' !== $row['ui_type'];
            $icon_set    = \kufs_get_default_icon_set_for_filter($row['filter_key']);
            ?>
			<div class="kufs-icon-preview<?php echo $show_labels ? ' kufs-icon-preview--labels' : ''; ?>" data-kufs-selection-mode="<?php echo esc_attr($row['selection_mode']); ?>">
				<?php foreach (array_slice($terms, 0, 6) as $index => $term) : ?>
					<?php $icon_name = \kufs_get_term_icon_name($term, $term, $icon_set, $index); ?>
					<button type="button" class="<?php echo ($is_multiple_selection ? $index < 2 : 0 === $index) ? 'is-active' : ''; ?>" aria-label="<?php echo esc_attr($term); ?>" title="<?php echo esc_attr($term); ?>">
						<span class="kufs-icon-preview__circle"><?php echo wp_kses_post(\kufs_get_icon_asset_markup($icon_set, $icon_name)); ?></span>
						<?php if ($show_labels) : ?><span class="kufs-icon-preview__label"><?php echo esc_html($term); ?></span><?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
            return;
        }

        if ('pills' === $row['ui_type']) {
            ?>
			<div class="kufs-pill-preview" data-kufs-selection-mode="<?php echo esc_attr($row['selection_mode']); ?>">
				<?php foreach (array_slice($terms, 0, 5) as $index => $term) : ?>
					<button type="button" class="<?php echo ($is_multiple_selection ? $index < 2 : 0 === $index) ? 'is-active' : ''; ?>">
						<?php echo esc_html($term); ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
            return;
        }

        if ('toggle' === $row['ui_type']) {
            $first = reset($terms);
            ?>
			<button type="button" class="kufs-toggle-preview is-on" aria-pressed="true">
				<span class="kufs-toggle-preview__switch" aria-hidden="true"><i></i></span>
				<span><?php echo esc_html($first ? $first : __('Enabled', 'keyideas-universal-filter-search')); ?></span>
			</button>
			<?php
            return;
        }

        ?>
		<div class="kufs-preview-options">
			<?php foreach ($terms as $index => $term) : ?>
				<label><input type="<?php echo $is_multiple_selection ? 'checkbox' : 'radio'; ?>" name="<?php echo esc_attr('kufs-preview-' . $row['filter_key']); ?>" <?php checked($is_multiple_selection ? $index < 2 : 0 === $index); ?> /> <span><?php echo esc_html($term); ?></span></label>
			<?php endforeach; ?>
		</div>
		<?php
    }

    /**
     * Format a range preview value.
     *
     * @param string $filter_key Filter key.
     * @param int    $value Value.
     * @return string
     */
    private static function format_range_value($filter_key, $value)
    {
        if ('price' === $filter_key) {
            return '$' . number_format_i18n($value);
        }

        return (string) $value;
    }

    /**
     * Return optional filter rows outside the selected industry starter set.
     *
     * @param array<int, string> $selected_filters Selected filters.
     * @param string             $industry Industry key.
     * @return array<int, array<string, string>>
     */
    private static function get_extra_filter_rows($selected_filters, $industry)
    {
        $available_filters = self::get_available_filters();
        $industries        = self::get_industries();
        $recommended       = isset($industries[ $industry ]) ? $industries[ $industry ]['filters'] : array();
        $excluded          = array_flip(array_merge($selected_filters, $recommended));
        $rows              = array();

        foreach ($available_filters as $filter_key => $filter) {
            if (isset($excluded[ $filter_key ])) {
                continue;
            }

            $rows[] = array(
                'filter_key' => $filter_key,
                'label'      => $filter['label'],
                'source_key' => $filter['source_key'],
            );
        }

        return array_slice($rows, 0, 6);
    }

    /**
     * Return category preview terms for assignment UI.
     *
     * @param string $post_type Post type.
     * @return array<int, string>
     */
    private static function get_category_preview_terms($post_type)
    {
        $taxonomy = self::resolve_category_source_key($post_type);

        if (! taxonomy_exists($taxonomy)) {
            return array();
        }

        $terms = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'number'     => 6,
            )
        );

        if (is_wp_error($terms)) {
            return array();
        }

        return array_map(
            static function ($term) {
                return $term->name;
            },
            $terms
        );
    }

    /**
     * Return every product category ID.
     *
     * @return array<int>
     */
    private static function get_all_product_category_ids()
    {
        if (! taxonomy_exists('product_cat')) {
            return array();
        }

        $terms = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'fields'     => 'ids',
            )
        );

        if (is_wp_error($terms) || ! is_array($terms)) {
            return array();
        }

        return array_values(array_unique(array_map('absint', $terms)));
    }

    /**
     * Remove newly assigned categories from every other product filter set.
     *
     * @param int        $filter_set_id Current filter set ID.
     * @param array<int> $category_ids Newly assigned product category IDs.
     * @param string     $now Current timestamp.
     * @return void
     */
    private static function unassign_categories_from_other_filter_sets($filter_set_id, $category_ids, $now)
    {
        global $wpdb;

        $category_ids = array_values(array_unique(array_filter(array_map('absint', $category_ids))));

        if (empty($category_ids)) {
            return;
        }

        $tables            = Installer::get_table_names();
        $filter_sets_table = esc_sql($tables['filter_sets']);
        $all_category_ids  = self::get_all_product_category_ids();
        $sets              = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT id, assignment_type, assignment_data, settings_json FROM {$filter_sets_table} WHERE post_type = 'product' AND id != %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $filter_set_id
            ),
            ARRAY_A
        );

        foreach ($sets as $set) {
            $assignment_data = ! empty($set['assignment_data']) ? json_decode($set['assignment_data'], true) : array();
            $assignment_data = is_array($assignment_data) ? $assignment_data : array();
            $assigned_ids    = isset($assignment_data['productCategoryIds']) && is_array($assignment_data['productCategoryIds']) ? array_values(array_unique(array_filter(array_map('absint', $assignment_data['productCategoryIds'])))) : array();

            if ('categories' !== $set['assignment_type']) {
                $assigned_ids = $all_category_ids;
            }

            $remaining_ids = array_values(array_diff($assigned_ids, $category_ids));

            if ($remaining_ids === $assigned_ids) {
                continue;
            }

            $updated_assignment_data = array_merge(
                $assignment_data,
                array(
                    'productCategoryIds' => $remaining_ids,
                )
            );
            $settings_json           = ! empty($set['settings_json']) ? json_decode($set['settings_json'], true) : array();
            $settings_json           = is_array($settings_json) ? $settings_json : array();
            $settings_json['assignmentData'] = $updated_assignment_data;
            $settings_json['lastEditedAt']   = $now;

            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $filter_sets_table,
                array(
                    'assignment_type' => 'categories',
                    'assignment_data' => wp_json_encode($updated_assignment_data),
                    'settings_json'   => wp_json_encode($settings_json),
                    'updated_at'      => $now,
                ),
                array( 'id' => absint($set['id']) ),
                array( '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
        }
    }

    /**
     * Create or update the starter filter set.
     *
     * @param array<string, mixed> $settings Saved setup settings.
     * @return int
     */
    private static function save_starter_filter_set($settings)
    {
global $wpdb;

        $tables             = Installer::get_table_names();
        $filter_sets_table  = esc_sql($tables['filter_sets']);
        $filter_items_table = esc_sql($tables['filter_items']);
        $industries         = self::get_industries();
        $available_filters  = self::get_available_filters();
        $industry          = $industries[ $settings['industry'] ];
        $now               = current_time('mysql');
        $filter_set_id     = absint($settings['starter_filter_set_id']);
        $filter_set_name   = sprintf(
            /* translators: %s: industry label. */
            __('%s Starter Filters', 'keyideas-universal-filter-search'),
            $industry['label']
        );
        if (! empty($settings['filter_set_name'])) {
            $filter_set_name = $settings['filter_set_name'];
        }
        $assignment_type   = 'categories';
        $assignment_data   = array(
            'productCategoryIds' => self::get_all_product_category_ids(),
            ShopAssignment::KEY  => true,
        );

        if ($filter_set_id) {
            $exists = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$filter_sets_table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $filter_set_id
                )
            );

            if (! $exists) {
                $filter_set_id = 0;
            }
        }
$filter_set_data = array(
            'name'            => $filter_set_name,
            'post_type'       => $settings['post_type'],
            'context'         => 'archive',
            'status'          => 'active',
            'assignment_type' => $assignment_type,
            'assignment_data' => wp_json_encode($assignment_data),
            'settings_json'   => wp_json_encode(
                array(
                    'industry'       => $settings['industry'],
                    'setup_wizard'   => true,
                    'assignmentMode' => 'categories',
                    'assignmentData' => $assignment_data,
                    'matchStrategy'  => $settings['match_strategy'],
                    'createdData'    => $settings['created_data'],
                    'displayMode'    => $settings['display_mode'],
                    'useSuggestedLabels' => ! empty($settings['use_suggested_labels']),
                    'enableMobileDrawer' => ! empty($settings['enable_mobile_drawer']),
                    'filterLabels'   => $settings['filter_labels'],
                    'filterUiTypes'  => $settings['filter_ui_types'],
                    'filterRanges'   => $settings['filter_ranges'],
                    'filterCurveStrengths' => $settings['filter_curve_strengths'],
                    'sourceOverrides' => $settings['source_overrides'],
                    'suggestionFilters' => $settings['suggestion_filters'],
                )
            ),
            'updated_at'      => $now,
        );

        if ($filter_set_id) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $filter_sets_table,
                $filter_set_data,
                array( 'id' => $filter_set_id ),
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
        } else {
            $filter_set_data['created_at'] = $now;
            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $filter_sets_table,
                $filter_set_data,
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            $filter_set_id = (int) $wpdb->insert_id;
        }

        if (! $filter_set_id) {
            return 0;
        }

        self::unassign_categories_from_other_filter_sets($filter_set_id, $assignment_data['productCategoryIds'], $now);
        ShopAssignment::unassign_from_other_filter_sets($filter_set_id);

        $wpdb->delete($filter_items_table, array( 'filter_set_id' => $filter_set_id ), array( '%d' )); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        foreach ($settings['filters'] as $order => $filter_key) {
            if (! isset($available_filters[ $filter_key ])) {
                continue;
            }

            $filter = $available_filters[ $filter_key ];
            $label  = ! empty($settings['filter_labels'][ $filter_key ]) ? $settings['filter_labels'][ $filter_key ] : $filter['label'];
            $ui_type_options = self::get_ui_type_options();
            $ui_type = ! empty($settings['filter_ui_types'][ $filter_key ]) && isset($ui_type_options[ $settings['filter_ui_types'][ $filter_key ] ]) ? $settings['filter_ui_types'][ $filter_key ] : $filter['ui_type'];
            if ('price' === $filter_key && empty($settings['filter_ui_types'][ $filter_key ])) {
                $ui_type = 'range';
            }
            $range   = ! empty($settings['filter_ranges'][ $filter_key ]) && is_array($settings['filter_ranges'][ $filter_key ]) ? $settings['filter_ranges'][ $filter_key ] : self::get_default_filter_range($filter_key);
            $curve_strength = isset($settings['filter_curve_strengths'][ $filter_key ]) ? max(1.0, min(5.0, (float) $settings['filter_curve_strengths'][ $filter_key ])) : 2.0;
            $source_key = $filter['source_key'];

            if ('category' === $filter_key) {
                $source_key = self::resolve_category_source_key($settings['post_type']);
            }

            $match = self::get_source_match($filter, $source_key, $settings['post_type'], self::normalize_match_strategy($settings['match_strategy']));

            if (! empty($match['found_key'])) {
                $source_key = $match['found_key'];
            }

            if (! empty($settings['source_overrides'][ $filter_key ])) {
                $source_key = $settings['source_overrides'][ $filter_key ];
            }

            $ui_type = self::normalize_filter_ui_type($filter['source_type'], $source_key, $filter_key, $ui_type);

            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $filter_items_table,
                array(
                    'filter_set_id'  => $filter_set_id,
                    'source_type'    => $filter['source_type'],
                    'source_key'     => $source_key,
                    'label'          => $label,
                    'ui_type'        => $ui_type,
                    'selection_mode' => in_array($ui_type, array( 'radio', 'select', 'sort', 'range', 'range_nonlinear' ), true) ? 'single' : 'multiple',
                    'order_no'       => (int) $order,
                    'status'         => 'active',
                        'config_json'    => wp_json_encode(
                            array(
                                'setupFilterKey' => $filter_key,
                                'iconSet'        => \kufs_get_default_icon_set_for_filter($filter_key),
                                'range'          => $range,
                                'curveStrength'  => $curve_strength,
                        )
                        ),
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ),
                array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
            );
        }

        return $filter_set_id;
    }

    /**
     * Resolve the most suitable category taxonomy for a post type.
     *
     * @param string $post_type Post type.
     * @return string
     */
    private static function resolve_category_source_key($post_type)
    {
        if ('product' === $post_type && taxonomy_exists('product_cat')) {
            return 'product_cat';
        }

        if (taxonomy_exists('category') && is_object_in_taxonomy($post_type, 'category')) {
            return 'category';
        }

        $taxonomies = get_object_taxonomies($post_type);

        return ! empty($taxonomies) ? reset($taxonomies) : 'category';
    }
}
