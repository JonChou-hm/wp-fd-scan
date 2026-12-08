<?php

/**
 * Global plugin helpers and hook callbacks.
 *
 * @package KeyideasUniversalFilterSearch
 */

use KeyideasUniversalFilterSearch\Admin\AdminMenu;
use KeyideasUniversalFilterSearch\Core\Activator;
use KeyideasUniversalFilterSearch\Core\Deactivator;
use KeyideasUniversalFilterSearch\Core\IconPackStorage;
use KeyideasUniversalFilterSearch\Core\Installer;
use KeyideasUniversalFilterSearch\Frontend\FrontendController;

defined('ABSPATH') || exit;

/**
 * Activation callback.
 *
 * @return void
 */
function kufs_activate()
{
    Activator::activate();
}

/**
 * Deactivation callback.
 *
 * @return void
 */
function kufs_deactivate()
{
Deactivator::deactivate();
}

/**
 * Keep existing installs aligned with the current database schema.
 *
 * @return void
 */
function kufs_maybe_upgrade_database()
{
    $installed_db_version = (string) get_option('kufs_db_version', '');

    if (KUFS_DB_VERSION === $installed_db_version) {
        return;
    }

    Installer::install();
}

/**
 * Redirect a first-time activation into the Setup Wizard.
 *
 * Fires once, guarded by a short-lived transient set only on a true fresh
 * install (see Activator::maybe_queue_setup_wizard_redirect()).
 *
 * @return void
 */
function kufs_maybe_redirect_to_setup_wizard()
{
    if (wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    if (isset($_GET['activate-multi']) || ! current_user_can('manage_options')) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    if (! get_transient('kufs_setup_wizard_redirect')) {
        return;
    }

    delete_transient('kufs_setup_wizard_redirect');

    $target = AdminMenu::SETUP_PAGE_SLUG;
wp_safe_redirect(admin_url('admin.php?page=' . $target));
    exit;
}
/**
 * Return the admin menu service.
 *
 * @return AdminMenu
 */
function kufs_admin_menu()
{
    static $admin_menu = null;

    if (null === $admin_menu) {
        $admin_menu = new AdminMenu();
    }

    return $admin_menu;
}

/**
 * Render an admin template partial with isolated variable scope.
 *
 * @param string               $relative_path Path relative to templates/, without extension.
 * @param array<string, mixed> $args Values available to the template as $args.
 * @return void
 * @throws RuntimeException If the resolved template file doesn't exist.
 */
function kufs_render_admin_template($relative_path, array $args = array())
{
    $template_path = KUFS_PLUGIN_PATH . 'templates/' . $relative_path . '.php';

    if (! file_exists($template_path)) {
        throw new RuntimeException('KUFS admin template not found: ' . esc_html($template_path));
    }

    include $template_path;
}

/**
 * Return the frontend controller service.
 *
 * @return FrontendController
 */
function kufs_frontend_controller()
{
    static $frontend = null;

    if (null === $frontend) {
        $frontend = new FrontendController();
    }

    return $frontend;
}




/**
 * Return the plugin documentation URL shown in the admin header and Overview.
 *
 * @return string
 */
function kufs_get_docs_url()
{
    // Placeholder until the documentation site is live.
    return (string) apply_filters('kufs_docs_url', '#');
}

/**
 * Return the plugin support URL shown in the admin header.
 *
 * @return string
 */
function kufs_get_support_url()
{
    // Same Keyideas support page the Ring Builder plugin links to.
    return (string) apply_filters('kufs_support_url', 'https://www.keyideasinfotech.com/contact-us/');
}

/**
 * Return whether Smart Search can search fields beyond the product title and short description.
 *
 * @return bool
 */
function kufs_can_search_all_fields()
{
return false;
}


/**
 * Return UI types enabled in the current build.
 *
 * @return array<int,string>
 */
function kufs_get_allowed_ui_types()
{
    $allowed = defined('KUFS_ALLOWED_UI_TYPES') && is_array(KUFS_ALLOWED_UI_TYPES) ? KUFS_ALLOWED_UI_TYPES : array();
    $allowed = array_values(array_unique(array_filter(array_map('sanitize_key', $allowed))));

    return ! empty($allowed) ? $allowed : array( 'checkbox', 'radio', 'select', 'range', 'sort', 'toggle' );
}

/**
 * Return whether a UI type is enabled in the current build.
 *
 * @param string $ui_type UI type key.
 * @return bool
 */
function kufs_is_ui_type_allowed($ui_type)
{
    return in_array(sanitize_key($ui_type), kufs_get_allowed_ui_types(), true);
}

/**
 * Return whether a meta key is part of the built-in WooCommerce filter set.
 *
 * These keys are allowed in every build because they power the core price,
 * stock, and rating filters. Arbitrary custom meta filters are also available.
 *
 * @param string $source_key Meta key.
 * @return bool
 */
function kufs_is_builtin_meta_source_key($source_key)
{
    return in_array(
        sanitize_key($source_key),
        array(
            '_price',
            '_stock_status',
            '_wc_average_rating',
        ),
        true
    );
}





















/**
 * Register admin menu pages.
 *
 * @return void
 */
function kufs_admin_add_menu_page()
{
    kufs_admin_menu()->add_menu_page();
}
/**
 * Enqueue plugin admin assets.
 *
 * @param string $hook_suffix Current admin page hook.
 * @return void
 */
function kufs_admin_enqueue_assets($hook_suffix)
{
    kufs_admin_menu()->enqueue_assets($hook_suffix);
}

/**
 * Handle setup wizard submission.
 *
 * @return void
 */
function kufs_handle_setup_wizard_submission()
{
kufs_admin_menu()->handle_setup_wizard_submission();
}

/**
 * Handle filter set submission.
 *
 * @return void
 */
function kufs_handle_filter_set_submission()
{
kufs_admin_menu()->handle_filter_set_submission();
}

/**
 * Handle AJAX filter set submission.
 *
 * @return void
 */
function kufs_handle_ajax_filter_set_submission()
{
kufs_admin_menu()->handle_ajax_filter_set_submission();
}

/**
 * Handle AJAX filter set status toggles.
 *
 * @return void
 */
function kufs_handle_ajax_filter_set_status_toggle()
{
kufs_admin_menu()->handle_ajax_filter_set_status_toggle();
}

/**
 * Handle the Smart Search on/off switch over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_smart_search_toggle()
{
kufs_admin_menu()->handle_ajax_smart_search_toggle();
}

/**
 * Handle search form create, duplicate and delete submissions.
 *
 * @return void
 */
function kufs_handle_search_form_action()
{
kufs_admin_menu()->handle_search_form_action();
}

/**
 * Handle search form create, duplicate and delete over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_search_form_action()
{
kufs_admin_menu()->handle_ajax_search_form_action();
}

/**
 * Save the search form editor (fallback when JavaScript is off).
 *
 * @return void
 */
function kufs_handle_save_search_form()
{
kufs_admin_menu()->handle_save_search_form();
}

/**
 * Save the search form editor over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_save_search_form()
{
kufs_admin_menu()->handle_ajax_save_search_form();
}

/**
 * Return another Smart Search view over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_smart_search_view()
{
kufs_admin_menu()->handle_ajax_smart_search_view();
}

/**
 * Handle a search form status switch over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_search_form_status()
{
kufs_admin_menu()->handle_ajax_search_form_status();
}

/**
 * Save the Smart Search Performance tab (fallback when JavaScript is off).
 *
 * @return void
 */
function kufs_handle_save_smart_search_settings()
{
kufs_admin_menu()->handle_save_smart_search_settings();
}

/**
 * Save the Smart Search Performance tab over AJAX.
 *
 * @return void
 */
function kufs_handle_ajax_save_smart_search_settings()
{
kufs_admin_menu()->handle_ajax_save_smart_search_settings();
}
/**
 * Handle AJAX setup wizard preview refreshes.
 *
 * @return void
 */
function kufs_handle_ajax_setup_wizard_preview()
{
kufs_admin_menu()->handle_ajax_setup_wizard_preview();
}

/**
 * Handle data scan request.
 *
 * @return void
 */
function kufs_handle_run_data_scan()
{
kufs_admin_menu()->handle_run_data_scan();
}

/**
 * Handle missing data creation request.
 *
 * @return void
 */
function kufs_handle_create_missing_data()
{
kufs_admin_menu()->handle_create_missing_data();
}

/**
 * Enqueue frontend assets.
 *
 * @return void
 */
function kufs_frontend_enqueue_assets()
{
kufs_frontend_controller()->enqueue_assets();
}

/**
 * Prepare WooCommerce archive toolbar behavior.
 *
 * @return void
 */
function kufs_frontend_prepare_archive_toolbar()
{
kufs_frontend_controller()->prepare_archive_toolbar();
}

/**
 * Render product archive filters.
 *
 * @return void
 */
function kufs_frontend_render_archive_filters()
{
kufs_frontend_controller()->render_archive_filters();
}

/**
 * Open the AJAX product replacement target.
 *
 * @return void
 */
function kufs_frontend_render_product_target_open()
{
kufs_frontend_controller()->render_product_target_open();
}

/**
 * Close the AJAX product replacement target.
 *
 * @return void
 */
function kufs_frontend_render_product_target_close()
{
kufs_frontend_controller()->render_product_target_close();
}

/**
 * Render KUFS-owned product archive pagination.
 *
 * @return void
 */
function kufs_frontend_render_plugin_pagination()
{
kufs_frontend_controller()->render_plugin_pagination();
}

/**
 * Hide block pagination when KUFS-owned pagination is enabled.
 *
 * @param string $block_content Block HTML.
 * @param array  $block Block data.
 * @return string
 */
function kufs_frontend_filter_pagination_blocks($block_content, $block)
{
return kufs_frontend_controller()->filter_pagination_block($block_content, $block);
}

/**
 * Apply product archive filters.
 *
 * @param WP_Query $query Query instance.
 * @return void
 */
function kufs_frontend_apply_archive_filters($query)
{
kufs_frontend_controller()->apply_archive_filters($query);
}

/**
 * Restore the filters' product ID limit and sort after WooCommerce resets them on the main shop query.
 *
 * @param WP_Query $query Query instance.
 * @return void
 */
function kufs_frontend_reapply_archive_overrides($query)
{
kufs_frontend_controller()->reapply_archive_overrides($query);
}

/**
 * Handle AJAX filter apply requests from the storefront.
 *
 * @return void
 */
function kufs_frontend_handle_ajax_apply_filters()
{
kufs_frontend_controller()->handle_ajax_apply_filters();
}

/**
 * Return live Smart Search results while a shopper types.
 *
 * @return void
 */
function kufs_handle_ajax_live_search()
{
\KeyideasUniversalFilterSearch\Frontend\LiveSearch::handle_ajax();
}
/**
 * Register the Smart Search results page and theme search replacement hooks.
 *
 * @return void
 */
function kufs_frontend_register_search_results()
{
\KeyideasUniversalFilterSearch\Frontend\SearchResults::register();
    \KeyideasUniversalFilterSearch\Frontend\LiveSearch::register_theme_replacement();
}

/**
 * Register the Smart Search box assets and load them on pages that need them.
 *
 * @return void
 */
function kufs_frontend_enqueue_live_search_assets()
{
    \KeyideasUniversalFilterSearch\Frontend\LiveSearch::enqueue_assets();
}

/**
 * Render the [kufs_live_search id="N"] shortcode.
 *
 * @param array<string,mixed>|string $atts Shortcode attributes.
 * @return string
 */
function kufs_frontend_render_live_search($atts)
{
return \KeyideasUniversalFilterSearch\Frontend\LiveSearch::render_shortcode($atts);
}


/**
 * Render filter set shortcode.
 *
 * @param array<string,mixed> $atts Shortcode attributes.
 * @return string
 */
function kufs_frontend_render_shortcode($atts)
{
return kufs_frontend_controller()->render_shortcode($atts);
}

/**
 * Return the icon sets available to filter controls.
 *
 * @return array<string,string>
 */
function kufs_get_icon_set_options()
{
    $options = array();
    $packs   = kufs_get_icon_packs();

    foreach ($packs as $pack_key => $pack) {
        $options[ $pack_key ] = $pack['label'];
    }

    if (empty($options)) {
        $options = array(
            'engagement-rings' => __('Engagement rings', 'keyideas-universal-filter-search'),
            'metals'           => __('Metals', 'keyideas-universal-filter-search'),
        );
    }

    return $options;
}

/**
 * Return the default icon set key.
 *
 * @return string
 */
function kufs_get_default_icon_set()
{
    return 'engagement-rings';
}

/**
 * Return the bundled icon pack that best matches a setup filter key.
 *
 * @param string $filter_key Setup filter key.
 * @return string
 */
function kufs_get_default_icon_set_for_filter($filter_key)
{
    $filter_key = sanitize_key($filter_key);
    $map        = array(
        'gender_section' => 'apparel-section',
        'shoe_type'      => 'shoe-type',
        'storage'        => 'electronics-core',
        'processor'      => 'electronics-core',
        'ram'            => 'electronics-core',
        'screen_size'    => 'electronics-core',
        'battery'        => 'electronics-core',
        'warranty'       => 'electronics-core',
        'room'           => 'home-room',
        'skin_type'      => 'beauty-skin-type',
        'diet'           => 'food-diet',
        'form'           => 'health-form',
        'metal'          => 'metals',
    );

    if (isset($map[ $filter_key ])) {
        return kufs_normalize_icon_set($map[ $filter_key ]);
    }

    return kufs_normalize_icon_set('');
}

/**
 * Return the default icon name used beside a known filter label.
 *
 * @param string $filter_key Setup filter key.
 * @return string
 */
function kufs_get_default_label_icon_for_filter($filter_key)
{
    $filter_key = sanitize_key($filter_key);
    $map        = array(
        'gender_section' => 'men',
        'shoe_type'      => 'sneakers',
        'storage'        => 'storage',
        'processor'      => 'processor',
        'ram'            => 'ram',
        'screen_size'    => 'screen-size',
        'battery'        => 'battery',
        'warranty'       => 'warranty',
        'room'           => 'living-room',
        'skin_type'      => 'dry',
        'diet'           => 'vegan',
        'form'           => 'tablet',
        'metal'          => 'metal',
    );

    return isset($map[ $filter_key ]) ? sanitize_file_name($map[ $filter_key ]) : '';
}

/**
 * Normalize an icon set key to an available pack.
 *
 * @param string $icon_set Icon set key.
 * @return string
 */
function kufs_normalize_icon_set($icon_set)
{
    $icon_set = sanitize_key($icon_set);
    $options  = kufs_get_icon_set_options();

    if (isset($options[ $icon_set ])) {
        return $icon_set;
    }

    if (isset($options[ kufs_get_default_icon_set() ])) {
        return kufs_get_default_icon_set();
    }

    return ! empty($options) ? (string) key($options) : kufs_get_default_icon_set();
}

/**
 * Return the curated display label for each known icon pack key.
 *
 * @return array<string,string>
 */
function kufs_get_icon_pack_labels()
{
    return array(
        'engagement-rings'   => __('Engagement rings', 'keyideas-universal-filter-search'),
        'wedding-rings-men'  => __('Wedding rings - men', 'keyideas-universal-filter-search'),
        'wedding-rings-women' => __('Wedding rings - women', 'keyideas-universal-filter-search'),
        'metals'             => __('Metals', 'keyideas-universal-filter-search'),
        'diamond-shapes'     => __('Diamond shapes', 'keyideas-universal-filter-search'),
        'apparel-section'    => __('Apparel section', 'keyideas-universal-filter-search'),
        'shoe-type'          => __('Shoe type', 'keyideas-universal-filter-search'),
        'electronics-core'   => __('Electronics core', 'keyideas-universal-filter-search'),
        'home-room'          => __('Home room', 'keyideas-universal-filter-search'),
        'beauty-skin-type'   => __('Beauty skin type', 'keyideas-universal-filter-search'),
        'food-diet'          => __('Food diet', 'keyideas-universal-filter-search'),
        'health-form'        => __('Health form', 'keyideas-universal-filter-search'),
);
}

/**
 * Build one icon pack's list entry from its directory (manifest + loose icon files).
 *
 * Shared by the built-in scan and the custom-pack scan — both produce the same entry shape.
 *
 * @param string               $pack_dir      Absolute directory path for this pack.
 * @param string               $pack_key      Sanitized pack key.
 * @param string               $storage       IconPackStorage::STORAGE_BUILTIN or STORAGE_CUSTOM.
 * @param string               $icon_url_base Trailing-slashed base URL for this pack's icon files.
 * @param array<string,string> $labels        Curated pack-key => label map (see kufs_get_icon_pack_labels()).
 * @return array<string,mixed>
 */
function kufs_build_icon_pack_entry($pack_dir, $pack_key, $storage, $icon_url_base, $labels)
{
    $manifest      = array();
    $manifest_path = trailingslashit($pack_dir) . 'manifest.json';

    if (file_exists($manifest_path)) {
        $decoded_manifest = kufs_normalize_icon_pack_manifest(file_get_contents($manifest_path), isset($labels[ $pack_key ]) ? $labels[ $pack_key ] : $pack_key); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

        if (! is_wp_error($decoded_manifest)) {
            $manifest = $decoded_manifest;
        }
    }

    $icons          = array();
    $manifest_icons = ! empty($manifest['icons']) && is_array($manifest['icons']) ? $manifest['icons'] : array();

    foreach ($manifest_icons as $icon) {
        $icon_file = sanitize_file_name($icon['file']);
        $icon_key  = sanitize_file_name($icon['key']);
        $icon_path = trailingslashit($pack_dir) . $icon_file;

        if ('' === $icon_key || ! file_exists($icon_path)) {
            continue;
        }

        $icons[ $icon_key ] = array(
            'key'   => $icon_key,
            'label' => sanitize_text_field($icon['name']),
            'file'  => $icon_file,
            'url'   => $icon_url_base . $icon_file,
        );
    }

    foreach (kufs_get_allowed_icon_file_extensions() as $extension) {
        foreach (glob(trailingslashit($pack_dir) . '*.' . $extension) as $icon_path) {
            $icon_file = sanitize_file_name(basename($icon_path));
            $icon_key  = sanitize_file_name(pathinfo($icon_path, PATHINFO_FILENAME));

            if ('' === $icon_key || isset($icons[ $icon_key ])) {
                continue;
            }

            $icons[ $icon_key ] = array(
                'key'   => $icon_key,
                'label' => ucwords(str_replace(array( '-', '_' ), ' ', $icon_key)),
                'file'  => $icon_file,
                'url'   => $icon_url_base . $icon_file,
            );
        }
    }

    ksort($icons);

    return array(
        'key'      => $pack_key,
        'label'    => ! empty($manifest['name']) ? $manifest['name'] : (isset($labels[ $pack_key ]) ? $labels[ $pack_key ] : ucwords(str_replace(array( '-', '_' ), ' ', $pack_key))),
        'icons'    => $icons,
        'editable' => IconPackStorage::STORAGE_CUSTOM === $storage,
        'storage'  => $storage,
        'builtin'  => IconPackStorage::STORAGE_BUILTIN === $storage,
    );
}

/**
 * Return icon packs bundled with the plugin.
 *
 * Additional packs can be supplied by extensions through the `kufs_icon_packs` filter.
 *
 * @return array<string,array<string,mixed>>
 */
function kufs_get_icon_packs()
{
    static $cached_packs = null;

    // Scanned once per request - the editor calls this per card and per term row
    if (null !== $cached_packs) {
        return $cached_packs;
    }

    $builtin_paths = IconPackStorage::get_builtin_paths();
    $base_dir      = trailingslashit($builtin_paths['dir']);
    $labels        = kufs_get_icon_pack_labels();
    $packs         = array();

    $pack_dirs = is_dir($base_dir) ? glob($base_dir . '*', GLOB_ONLYDIR) : array();

    foreach ($pack_dirs as $pack_dir) {
        $pack_key = sanitize_key(basename($pack_dir));

        if ('' === $pack_key) {
            continue;
        }

        $builtin_pack_paths = IconPackStorage::get_builtin_paths($pack_key);

        $packs[ $pack_key ] = kufs_build_icon_pack_entry($pack_dir, $pack_key, IconPackStorage::STORAGE_BUILTIN, trailingslashit($builtin_pack_paths['url']), $labels);
    }

    ksort($packs);

    /**
     * Filters the list of available icon packs.
     *
     * Extensions can supply additional icon packs here.
     *
     * @param array<string,array<string,mixed>> $packs Built-in icon packs, keyed by pack key.
     */
    $cached_packs = apply_filters('kufs_icon_packs', $packs);

    return $cached_packs;
}

/**
 * Return icon file extensions allowed in managed packs.
 *
 * @return array<int,string>
 */
function kufs_get_allowed_icon_file_extensions()
{
    return array( 'svg', 'webp' );
}

/**
 * Normalize an icon pack manifest.
 *
 * @param string|false $manifest_json Raw manifest JSON.
 * @param string       $fallback_name Fallback pack name.
 * @return array<string,mixed>|WP_Error
 */
function kufs_normalize_icon_pack_manifest($manifest_json, $fallback_name = '')
{
    if (false === $manifest_json || '' === trim((string) $manifest_json)) {
        return new WP_Error('manifest_empty');
    }

    $manifest = json_decode((string) $manifest_json, true);
    if (! is_array($manifest)) {
        return new WP_Error('manifest_invalid_json');
    }

    $name = ! empty($manifest['name']) ? sanitize_text_field((string) $manifest['name']) : sanitize_text_field((string) $fallback_name);
    if ('' === $name) {
        return new WP_Error('manifest_missing_name');
    }

    $raw_icons = isset($manifest['icons']) && is_array($manifest['icons']) ? $manifest['icons'] : array();
    $icons     = array();
    $seen      = array();

    foreach ($raw_icons as $icon_key => $icon) {
        if (is_string($icon)) {
            $file = sanitize_file_name($icon);
            $label = is_string($icon_key) ? sanitize_text_field($icon_key) : pathinfo($file, PATHINFO_FILENAME);
        } elseif (is_array($icon)) {
            $file = ! empty($icon['file']) ? sanitize_file_name((string) $icon['file']) : '';
            $label = ! empty($icon['name']) ? sanitize_text_field((string) $icon['name']) : sanitize_text_field((string) $icon_key);
        } else {
            continue;
        }

        $file = basename($file);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $key = sanitize_file_name(pathinfo($file, PATHINFO_FILENAME));

        if ('' === $file || '' === $key || $file !== sanitize_file_name($file) || ! in_array($extension, kufs_get_allowed_icon_file_extensions(), true)) {
            return new WP_Error('manifest_bad_file');
        }

        if ('' === $label || is_numeric((string) $label)) {
            $label = ucwords(str_replace(array( '-', '_' ), ' ', $key));
        }

        if (isset($seen[ $key ]) || isset($seen[ $file ])) {
            return new WP_Error('manifest_duplicate_icon');
        }

        $seen[ $key ]  = true;
        $seen[ $file ] = true;
        $icons[]       = array(
            'key'       => $key,
            'name'      => $label,
            'file'      => $file,
            'extension' => $extension,
        );
    }

    return array(
        'name'  => $name,
        'icons' => $icons,
    );
}

/**
 * Return whether a UI type uses an icon set.
 *
 * @param string $ui_type UI type key.
 * @return bool
 */
function kufs_is_icon_ui_type($ui_type)
{
    return in_array($ui_type, array( 'icon_pills', 'icon_circles', 'icon_labels' ), true);
}
/**
 * Return whether a UI type forces single selection and has no use for the selection-mode control.
 *
 * @param string $ui_type UI type key.
 * @return bool
 */
function kufs_ui_type_forces_single_selection($ui_type)
{
    $single_selection_types = array( 'radio', 'range', 'range_nonlinear', 'sort', 'toggle', 'stepper' );
return in_array($ui_type, $single_selection_types, true);
}

/**
 * Normalize option text for icon matching.
 *
 * @param string $text Raw option text.
 * @return string
 */
function kufs_normalize_icon_match_text($text)
{
    $text = strtolower(remove_accents(sanitize_text_field((string) $text)));
    $text = preg_replace('/[^a-z0-9]+/', ' ', $text);

    return ' ' . trim((string) $text) . ' ';
}

/**
 * Return whether normalized icon text matches a regex pattern.
 *
 * @param string $normalized_text Normalized text.
 * @param string $pattern Regex pattern without delimiters.
 * @return bool
 */
function kufs_icon_text_matches($normalized_text, $pattern)
{
    return 1 === preg_match('/' . $pattern . '/i', $normalized_text);
}

/**
 * Return the first matching icon from regex rules.
 *
 * @param string              $normalized_text Normalized option text.
 * @param array<string,array> $rules Icon rules.
 * @return string
 */
function kufs_match_icon_name_from_rules($normalized_text, $rules)
{
    foreach ($rules as $icon_name => $patterns) {
        foreach ($patterns as $pattern) {
            if (kufs_icon_text_matches($normalized_text, $pattern)) {
                return $icon_name;
            }
        }
    }

    return '';
}

/**
 * Pick an icon name for a filter option.
 *
 * @param string $value Option value.
 * @param string $label Option label.
 * @param string $icon_set Icon set key.
 * @param int    $index Option index.
 * @return string
 */
function kufs_get_term_icon_name($value, $label, $icon_set = 'engagement-rings', $index = 0)
{
    $icon_set = kufs_normalize_icon_set($icon_set);
    $normalized_haystack = kufs_normalize_icon_match_text($value . ' ' . $label);
    $pack_rules = array(
        'apparel-section'  => array(
            'men'    => array( '\bmen\b', '\bmale\b', '\bmens\b', '\bman\b' ),
            'women'  => array( '\bwomen\b', '\bfemale\b', '\bwomens\b', '\bwoman\b', '\bladies\b' ),
            'unisex' => array( '\bunisex\b', '\ball\s+gender\b', '\bgender\s+neutral\b' ),
            'kids'   => array( '\bkids\b', '\bchildren\b', '\bchild\b', '\bboys\b', '\bgirls\b' ),
        ),
        'shoe-type'        => array(
            'sneakers' => array( '\bsneakers\b', '\bsneaker\b', '\btrainers\b' ),
            'running'  => array( '\brunning\b', '\brunner\b', '\brun\b' ),
            'formal'   => array( '\bformal\b', '\bdress\b', '\boxford\b' ),
            'sandals'  => array( '\bsandals\b', '\bsandal\b', '\bslides\b', '\bslippers\b' ),
            'boots'    => array( '\bboots\b', '\bboot\b' ),
        ),
        'electronics-core' => array(
            'storage'     => array( '\bstorage\b', '\bmemory\b', '\bssd\b', '\bhdd\b' ),
            'processor'   => array( '\bprocessor\b', '\bcpu\b', '\bintel\b', '\bryzen\b' ),
            'ram'         => array( '\bram\b' ),
            'screen-size' => array( '\bscreen\s+size\b', '\bdisplay\b', '\binch\b' ),
            'battery'     => array( '\bbattery\b', '\bmah\b' ),
            'warranty'    => array( '\bwarranty\b', '\bguarantee\b' ),
        ),
        'home-room'        => array(
            'living-room' => array( '\bliving\s+room\b', '\blounge\b' ),
            'bedroom'     => array( '\bbedroom\b', '\bbed\s+room\b' ),
            'kitchen'     => array( '\bkitchen\b' ),
            'office'      => array( '\boffice\b', '\bworkspace\b', '\bstudy\b' ),
        ),
        'beauty-skin-type' => array(
            'dry'         => array( '\bdry\b' ),
            'oily'        => array( '\boily\b', '\boil\b' ),
            'combination' => array( '\bcombination\b', '\bcombo\b' ),
            'sensitive'   => array( '\bsensitive\b' ),
        ),
        'food-diet'        => array(
            'vegan'       => array( '\bvegan\b', '\bplant\s+based\b' ),
            'gluten-free' => array( '\bgluten\s+free\b', '\bglutenfree\b' ),
            'sugar-free'  => array( '\bsugar\s+free\b', '\bsugarfree\b', '\bno\s+sugar\b' ),
            'keto'        => array( '\bketo\b', '\bketogenic\b' ),
        ),
        'health-form'      => array(
            'tablet'  => array( '\btablet\b', '\btablets\b' ),
            'capsule' => array( '\bcapsule\b', '\bcapsules\b' ),
            'powder'  => array( '\bpowder\b' ),
            'liquid'  => array( '\bliquid\b', '\bdrops\b', '\bsyrup\b' ),
        ),
    );
    $pack_fallbacks = array(
        'apparel-section'  => array( 'men', 'women', 'unisex', 'kids' ),
        'shoe-type'        => array( 'sneakers', 'running', 'formal', 'sandals', 'boots' ),
        'electronics-core' => array( 'storage', 'processor', 'ram', 'screen-size', 'battery', 'warranty' ),
        'home-room'        => array( 'living-room', 'bedroom', 'kitchen', 'office' ),
        'beauty-skin-type' => array( 'dry', 'oily', 'combination', 'sensitive' ),
        'food-diet'        => array( 'vegan', 'gluten-free', 'sugar-free', 'keto' ),
        'health-form'      => array( 'tablet', 'capsule', 'powder', 'liquid' ),
    );

    if (isset($pack_rules[ $icon_set ], $pack_fallbacks[ $icon_set ])) {
        $match = kufs_match_icon_name_from_rules($normalized_haystack, $pack_rules[ $icon_set ]);

        if ('' !== $match) {
            return $match;
        }

        return $pack_fallbacks[ $icon_set ][ absint($index) % count($pack_fallbacks[ $icon_set ]) ];
    }

    $rules    = array(
        'solitaire'   => array( '\bsolitaire\b' ),
        'halo'        => array( '\bhalo\b' ),
        'three-stone' => array( '\bthree\s+stone\b', '\btrilogy\b' ),
        'pave'        => array( '\bpave\b', '\bpavé\b' ),
        'vintage'     => array( '\bvintage\b', '\bantique\b' ),
        'bypass'      => array( '\bbypass\b', '\btoi\s+et\s+moi\b' ),
        'bezel'       => array( '\bbezel\b' ),
        'cathedral'   => array( '\bcathedral\b' ),
        'floral'      => array( '\bfloral\b', '\bflower\b' ),
        'nature'      => array( '\bnature\b', '\bleaf\b', '\bleaves\b', '\bvine\b' ),
        'side-stone'  => array( '\bside\s+stone\b', '\bside\s+stones\b' ),
        'claw-set'    => array( '\bclaw\b', '\bprong\b' ),
        'single-row'  => array( '\bsingle\s+row\b' ),
        'multi-row'   => array( '\bmulti\s+row\b', '\bdouble\s+row\b' ),
        'accents'     => array( '\baccent\b', '\baccents\b' ),
        'fancy'       => array( '\bfancy\b' ),
    );

    if (kufs_get_default_icon_set() === $icon_set) {
        $match = kufs_match_icon_name_from_rules($normalized_haystack, $rules);

        if ('' !== $match) {
            return $match;
        }
    }

    if ('metals' === $icon_set) {
        $metal_rules = array(
            'white-gold'  => array( '\bwhite\s+gold\b' ),
            'yellow-gold' => array( '\byellow\s+gold\b' ),
            'rose-gold'   => array( '\brose\s+gold\b', '\bpink\s+gold\b' ),
            'platinum'    => array( '\bplatinum\b' ),
            'silver'      => array( '\bsilver\b', '\bsterling\b' ),
            'gold'        => array( '\bgold\b' ),
        );

        $match = kufs_match_icon_name_from_rules($normalized_haystack, $metal_rules);

        if ('' !== $match) {
            return $match;
        }

        $metal_fallbacks = array( 'white-gold', 'yellow-gold', 'rose-gold', 'platinum', 'silver', 'gold', 'metal' );
        return $metal_fallbacks[ absint($index) % count($metal_fallbacks) ];
    }

    if ('diamond-shapes' === $icon_set) {
        $shape_rules = array(
            'round'    => array( '\bround\b', '\bbrilliant\b' ),
            'princess' => array( '\bprincess\b' ),
            'cushion'  => array( '\bcushion\b', '\bcoushion\b' ),
            'emerald'  => array( '\bemerald\b' ),
            'oval'     => array( '\boval\b' ),
            'pear'     => array( '\bpear\b', '\bteardrop\b' ),
            'marquise' => array( '\bmarquise\b', '\bmarquis\b' ),
            'asscher'  => array( '\basscher\b' ),
            'radiant'  => array( '\bradiant\b' ),
            'heart'    => array( '\bheart\b' ),
        );

        $match = kufs_match_icon_name_from_rules($normalized_haystack, $shape_rules);

        if ('' !== $match) {
            return $match;
        }

        $shape_fallbacks = array( 'round', 'princess', 'cushion', 'emerald', 'oval', 'pear', 'marquise', 'asscher', 'radiant', 'heart' );
        return $shape_fallbacks[ absint($index) % count($shape_fallbacks) ];
    }

    $fallbacks = array( 'solitaire', 'halo', 'three-stone', 'pave', 'vintage', 'bypass', 'bezel', 'cathedral', 'floral', 'nature', 'side-stone', 'claw-set', 'single-row', 'multi-row', 'accents', 'fancy' );

    return $fallbacks[ absint($index) % count($fallbacks) ];
}

/**
 * Return a stable key for saved icon overrides and term ordering.
 *
 * @param string $value Option value.
 * @param string $label Option label.
 * @return string
 */
function kufs_get_icon_override_key($value, $label = '')
{
    $key = sanitize_title((string) $value);

    if ('' === $key && '' !== (string) $label) {
        $key = sanitize_title((string) $label);
    }

    return $key;
}

/**
 * Pick an icon while respecting saved per-term overrides.
 *
 * @param string              $value Option value.
 * @param string              $label Option label.
 * @param string              $icon_set Icon set key.
 * @param int                 $index Option index.
 * @param array<string,mixed> $overrides Saved overrides keyed by normalized option keys.
 * @return string
 */
function kufs_get_filter_option_icon_name($value, $label, $icon_set = 'engagement-rings', $index = 0, $overrides = array())
{
    $value_key = kufs_get_icon_override_key($value, $label);
    $label_key = kufs_get_icon_override_key($label, $value);

    foreach (array( $value_key, $label_key ) as $key) {
        if ('' !== $key && ! empty($overrides[ $key ])) {
            return kufs_sanitize_icon_reference($overrides[ $key ]);
        }
    }

    return kufs_get_term_icon_name($value, $label, $icon_set, $index);
}

/**
 * Sanitize a same-pack icon key or cross-pack icon reference.
 *
 * @param string $icon_reference Icon key or pack/icon reference.
 * @return string
 */
function kufs_sanitize_icon_reference($icon_reference)
{
    $icon_reference = str_replace('\\', '/', (string) $icon_reference);
    $parts          = array_values(array_filter(explode('/', $icon_reference), 'strlen'));

    if (count($parts) >= 2) {
        return sanitize_key($parts[0]) . '/' . sanitize_file_name($parts[1]);
    }

    return sanitize_file_name((string) $icon_reference);
}

/**
 * Return the URL for one icon asset.
 *
 * @param string $icon_set Icon set key.
 * @param string $icon_name Icon name.
 * @return string
 */
function kufs_get_icon_asset_url($icon_set, $icon_name)
{
    $packs     = kufs_get_icon_packs();
    $icon_set  = sanitize_key($icon_set);
    $icon_name = kufs_sanitize_icon_reference($icon_name);

    if (empty($packs)) {
        return '';
    }

    if (false !== strpos($icon_name, '/')) {
        $parts     = explode('/', $icon_name, 2);
        $icon_set  = sanitize_key($parts[0]);
        $icon_name = sanitize_file_name($parts[1]);
    } else {
        $icon_name = sanitize_file_name($icon_name);
    }

    if (in_array(strtolower(pathinfo($icon_name, PATHINFO_EXTENSION)), kufs_get_allowed_icon_file_extensions(), true)) {
        $icon_name = sanitize_file_name(pathinfo($icon_name, PATHINFO_FILENAME));
    }

    if (! isset($packs[ $icon_set ])) {
        $icon_set = isset($packs[ kufs_get_default_icon_set() ]) ? kufs_get_default_icon_set() : (string) key($packs);
    }

    if (isset($packs[ $icon_set ]['icons'][ $icon_name ]['url'])) {
        return $packs[ $icon_set ]['icons'][ $icon_name ]['url'];
    }

    $first_icon = ! empty($packs[ $icon_set ]['icons']) ? reset($packs[ $icon_set ]['icons']) : array();

    if (! empty($first_icon['url'])) {
        return $first_icon['url'];
    }

    if (isset($packs[ kufs_get_default_icon_set() ])) {
        $icon_set   = kufs_get_default_icon_set();
        $first_icon = ! empty($packs[ $icon_set ]['icons']) ? reset($packs[ $icon_set ]['icons']) : array();

        if (! empty($first_icon['url'])) {
            return $first_icon['url'];
        }
    }

    $relative_path = 'assets/icons/' . $icon_set . '/' . $icon_name . '.svg';
    if (! file_exists(KUFS_PLUGIN_PATH . $relative_path)) {
        $fallback      = 'metals' === $icon_set ? 'metal' : 'solitaire';
        $relative_path = 'assets/icons/' . $icon_set . '/' . $fallback . '.svg';
    }

    return file_exists(KUFS_PLUGIN_PATH . $relative_path) ? KUFS_PLUGIN_URL . $relative_path : '';
}

/**
 * Render one icon asset as an image.
 *
 * @param string $icon_set Icon set key.
 * @param string $icon_name Icon name.
 * @param string $alt Accessible alternative text.
 * @return string
 */
function kufs_get_icon_asset_markup($icon_set, $icon_name, $alt = '')
{
    return sprintf(
        '<img src="%1$s" alt="%2$s" loading="lazy" decoding="async" />',
        esc_url(kufs_get_icon_asset_url($icon_set, $icon_name)),
        esc_attr($alt)
    );
}

/**
 * Return the HTML allowlist used to escape plugin-rendered markup at output time.
 *
 * Extends the post allowlist with the form controls, disclosure elements and
 * inline SVG tags that filter forms, product loops and icons rely on.
 *
 * @return array<string,array<string,bool>>
 */
function kufs_get_allowed_html()
{
    static $allowed_html = null;

    if (null !== $allowed_html) {
        return $allowed_html;
    }

    $global_attributes = array(
        'class'            => true,
        'id'               => true,
        'style'            => true,
        'title'            => true,
        'role'             => true,
        'hidden'           => true,
        'tabindex'         => true,
        'lang'             => true,
        'dir'              => true,
        'translate'        => true,
        'data-*'           => true,
        'aria-checked'     => true,
        'aria-controls'    => true,
        'aria-current'     => true,
        'aria-describedby' => true,
        'aria-disabled'    => true,
        'aria-expanded'    => true,
        'aria-haspopup'    => true,
        'aria-hidden'      => true,
        'aria-label'       => true,
        'aria-labelledby'  => true,
        'aria-live'        => true,
        'aria-modal'       => true,
        'aria-pressed'     => true,
        'aria-selected'    => true,
        'aria-valuemax'    => true,
        'aria-valuemin'    => true,
        'aria-valuenow'    => true,
        'aria-valuetext'   => true,
        'aria-autocomplete' => true,
        'aria-activedescendant' => true,
    );

    $extra_tags = array(
        'img'      => array( 'srcset' => true, 'sizes' => true, 'loading' => true, 'decoding' => true, 'fetchpriority' => true ),
        'bdi'      => array(),
        'noscript' => array(),
'form'     => array( 'action' => true, 'method' => true, 'name' => true, 'novalidate' => true, 'autocomplete' => true, 'enctype' => true, 'target' => true ),
        'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'required' => true, 'placeholder' => true, 'min' => true, 'max' => true, 'step' => true, 'size' => true, 'maxlength' => true, 'pattern' => true, 'inputmode' => true, 'autocomplete' => true, 'form' => true, 'list' => true, 'multiple' => true, 'src' => true, 'alt' => true ),
        'select'   => array( 'name' => true, 'disabled' => true, 'multiple' => true, 'required' => true, 'size' => true, 'autocomplete' => true, 'form' => true ),
        'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true, 'label' => true ),
        'optgroup' => array( 'label' => true, 'disabled' => true ),
        'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'disabled' => true, 'readonly' => true, 'required' => true, 'placeholder' => true, 'maxlength' => true ),
        'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true ),
        'label'    => array( 'for' => true ),
        'fieldset' => array( 'disabled' => true, 'name' => true ),
        'legend'   => array(),
        'output'   => array( 'for' => true, 'name' => true, 'form' => true ),
        'details'  => array( 'open' => true, 'name' => true ),
        'summary'  => array(),
        'svg'      => array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'focusable' => true, 'preserveaspectratio' => true ),
        'g'        => array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'transform' => true ),
        'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'fill-rule' => true, 'clip-rule' => true, 'transform' => true ),
        'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
        'ellipse'  => array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true ),
        'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
        'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true ),
        'polyline' => array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
        'polygon'  => array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
    );

    $allowed_html = wp_kses_allowed_html('post');

    foreach ($extra_tags as $tag => $attributes) {
        $allowed_html[ $tag ] = isset($allowed_html[ $tag ]) && is_array($allowed_html[ $tag ])
            ? array_merge($allowed_html[ $tag ], $attributes)
            : $attributes;
    }

    foreach ($allowed_html as $tag => $attributes) {
        $allowed_html[ $tag ] = array_merge(is_array($attributes) ? $attributes : array(), $global_attributes);
    }

    /**
     * Filter the HTML allowlist used when escaping plugin-rendered markup.
     *
     * @param array<string,array<string,bool>> $allowed_html Allowed tags and attributes.
     */
    $allowed_html = apply_filters('kufs_allowed_html', $allowed_html);

    return $allowed_html;
}
