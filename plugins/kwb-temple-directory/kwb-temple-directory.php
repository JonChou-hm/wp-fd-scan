<?php
/**
 * Plugin Name: KWB Temple Directory for Khatu Shyam Temples
 * Plugin URI: https://khatuwalebaba.in/temple-directory-plugin-setup/
 * Description: Displays a searchable, filterable temple directory via the [kwbtd_temple_directory] shortcode. Data ships bundled with the plugin -- no upload step needed.
 * Version: 3.2.0
 * Author: KhatuWaleBaba.in
 * Author URI: https://khatuwalebaba.in
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kwb-temple-directory
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KWBTD_VERSION', '3.2.0');
define('KWBTD_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KWBTD_PLUGIN_URL', plugin_dir_url(__FILE__));

/* ------------------------------------------------------------------------
 * i18n: WordPress.org automatically loads translations for hosted plugins
 * since WP 4.6 -- no manual load_plugin_textdomain() call needed.
 * ------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------
 * Data: bundled with the plugin, read directly -- no upload, no database
 * storage, no per-entry posts. Update the data by replacing data/kwb-temple-
 * data.json (a plugin update/reinstall does this automatically).
 * ------------------------------------------------------------------------ */

function kwbtd_get_temples() {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $file = KWBTD_PLUGIN_DIR . 'data/kwb-temple-data.json';
    if (!file_exists($file)) {
        $cache = array();
        return $cache;
    }
    $json = file_get_contents($file);
    $data = json_decode($json, true);
    $cache = is_array($data) ? $data : array();
    return $cache;
}

/* ------------------------------------------------------------------------
 * Settings: just display text (heading/subtitle/footer credit). No data
 * management here -- the dataset itself is not admin-editable by design.
 * ------------------------------------------------------------------------ */

add_action('admin_menu', 'kwbtd_admin_menu');
function kwbtd_admin_menu() {
    add_options_page(
        __('Temple Directory', 'kwb-temple-directory'),
        __('Temple Directory', 'kwb-temple-directory'),
        'manage_options',
        'kwbtd-settings',
        'kwbtd_settings_page'
    );
}

add_action('admin_init', 'kwbtd_register_settings');
function kwbtd_register_settings() {
    register_setting('kwbtd_settings_group', 'kwbtd_settings', array(
        'type'              => 'array',
        'sanitize_callback' => 'kwbtd_sanitize_settings',
        'default'           => array(),
    ));
}

function kwbtd_sanitize_settings($input) {
    $defaults = kwbtd_get_settings();
    $output = array();
    $output['heading'] = sanitize_text_field($input['heading'] ?? $defaults['heading']);
    $output['subtitle'] = sanitize_text_field($input['subtitle'] ?? $defaults['subtitle']);
    $output['footer_credit'] = sanitize_text_field($input['footer_credit'] ?? '');
    foreach (array('color_accent', 'color_dark', 'color_bg_tint') as $key) {
        $clean = isset($input[$key]) ? sanitize_hex_color($input[$key]) : '';
        $output[$key] = $clean ? $clean : $defaults[$key];
    }
    return $output;
}

function kwbtd_get_settings() {
    $defaults = array(
        'heading'       => __('Temple Directory', 'kwb-temple-directory'),
        'subtitle'      => __('Search the full, verified list of {count} locations', 'kwb-temple-directory'),
        'footer_credit' => '',
        'color_accent'  => '#D4521A',
        'color_dark'    => '#7B1E1E',
        'color_bg_tint' => '#FFF3E7',
    );
    return wp_parse_args(get_option('kwbtd_settings', array()), $defaults);
}

add_action('admin_enqueue_scripts', 'kwbtd_admin_assets');
function kwbtd_admin_assets($hook) {
    if ($hook !== 'settings_page_kwbtd-settings') {
        return;
    }
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script('wp-color-picker');
    wp_add_inline_script('wp-color-picker', "jQuery(document).ready(function(\$){ \$('.kwb-td-color-field').wpColorPicker(); });");
}

function kwbtd_settings_page() {
    $settings = kwbtd_get_settings();
    $count = count(kwbtd_get_temples());
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Temple Directory', 'kwb-temple-directory'); ?></h1>

        <div class="card" style="max-width:600px;padding:20px;margin-top:20px;">
            <p><?php printf(
                /* translators: %d: number of locations bundled with the plugin */
                esc_html__('%d locations are bundled with this plugin. To display them, add the shortcode below to any page or post.', 'kwb-temple-directory'),
                (int) $count
            ); ?></p>
            <code style="display:inline-block;background:#f0f0f1;padding:8px 12px;border-radius:4px;">[kwbtd_temple_directory]</code>
        </div>

        <div class="card" style="max-width:600px;padding:20px;margin-top:20px;">
            <h2 style="margin-top:0;"><?php esc_html_e('Display Text', 'kwb-temple-directory'); ?></h2>
            <form method="post" action="options.php">
                <?php settings_fields('kwbtd_settings_group'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="kwbtd_heading"><?php esc_html_e('Heading', 'kwb-temple-directory'); ?></label></th>
                        <td><input type="text" id="kwbtd_heading" name="kwbtd_settings[heading]" value="<?php echo esc_attr($settings['heading']); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="kwbtd_subtitle"><?php esc_html_e('Subtitle', 'kwb-temple-directory'); ?></label></th>
                        <td>
                            <input type="text" id="kwbtd_subtitle" name="kwbtd_settings[subtitle]" value="<?php echo esc_attr($settings['subtitle']); ?>" class="regular-text">
                            <p class="description"><?php esc_html_e('Use {count} as a placeholder for the live location count.', 'kwb-temple-directory'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="kwbtd_footer_credit"><?php esc_html_e('Footer credit line (optional)', 'kwb-temple-directory'); ?></label></th>
                        <td><input type="text" id="kwbtd_footer_credit" name="kwbtd_settings[footer_credit]" value="<?php echo esc_attr($settings['footer_credit']); ?>" class="regular-text"></td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Colors', 'kwb-temple-directory'); ?></h2>
                <p class="description"><?php esc_html_e('Match the directory\'s colors to your site\'s own theme.', 'kwb-temple-directory'); ?></p>
                <table class="form-table">
                    <tr>
                        <th><label for="kwbtd_color_accent"><?php esc_html_e('Accent color', 'kwb-temple-directory'); ?></label></th>
                        <td>
                            <input type="text" id="kwbtd_color_accent" name="kwbtd_settings[color_accent]" value="<?php echo esc_attr($settings['color_accent']); ?>" class="kwb-td-color-field">
                            <p class="description"><?php esc_html_e('Buttons, links, and highlighted badges.', 'kwb-temple-directory'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="kwbtd_color_dark"><?php esc_html_e('Dark accent color', 'kwb-temple-directory'); ?></label></th>
                        <td>
                            <input type="text" id="kwbtd_color_dark" name="kwbtd_settings[color_dark]" value="<?php echo esc_attr($settings['color_dark']); ?>" class="kwb-td-color-field">
                            <p class="description"><?php esc_html_e('Header banner and location name text.', 'kwb-temple-directory'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="kwbtd_color_bg_tint"><?php esc_html_e('Background tint', 'kwb-temple-directory'); ?></label></th>
                        <td>
                            <input type="text" id="kwbtd_color_bg_tint" name="kwbtd_settings[color_bg_tint]" value="<?php echo esc_attr($settings['color_bg_tint']); ?>" class="kwb-td-color-field">
                            <p class="description"><?php esc_html_e('Subtle background for info boxes.', 'kwb-temple-directory'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
    </div>
    <?php
}

/* ------------------------------------------------------------------------
 * Front-end assets
 * ------------------------------------------------------------------------ */

add_action('wp_enqueue_scripts', 'kwbtd_maybe_enqueue_assets');
function kwbtd_maybe_enqueue_assets() {
    global $post;
    if (!is_a($post, 'WP_Post') || !has_shortcode($post->post_content, 'kwbtd_temple_directory')) {
        return;
    }
    wp_enqueue_style('kwb-td-style', KWBTD_PLUGIN_URL . 'assets/directory.css', array(), KWBTD_VERSION);
    wp_enqueue_script('kwb-td-script', KWBTD_PLUGIN_URL . 'assets/directory.js', array(), KWBTD_VERSION, true);

    // Color overrides must be attached here (during wp_enqueue_scripts, before
    // wp_head prints styles) rather than echoed as a raw <style> tag from
    // within the shortcode, which renders too late in the page body to be
    // caught by WordPress's own style-printing pipeline.
    $settings = kwbtd_get_settings();
    $inline_css = sprintf(
        '.kwb-mandir-directory { --orange: %s; --dark-red: %s; --cream2: %s; }',
        esc_html($settings['color_accent']),
        esc_html($settings['color_dark']),
        esc_html($settings['color_bg_tint'])
    );
    wp_add_inline_style('kwb-td-style', $inline_css);
}

/* ------------------------------------------------------------------------
 * Shortcode: [kwbtd_temple_directory]
 * Reads directly from the bundled data file -- nothing else involved.
 * ------------------------------------------------------------------------ */

add_shortcode('kwbtd_temple_directory', 'kwbtd_render_shortcode');
function kwbtd_render_shortcode($atts) {
    $temples = kwbtd_get_temples();
    $total = count($temples);
    $settings = kwbtd_get_settings();

    if ($total === 0) {
        if (current_user_can('manage_options')) {
            return '<p><em>' . esc_html__('No bundled data file found. Check that data/kwb-temple-data.json exists in the plugin folder.', 'kwb-temple-directory') . '</em></p>';
        }
        return '';
    }

    $state_counts = array();
    $verified_count = 0;
    $count_100plus = 0;
    $count_500plus = 0;

    foreach ($temples as $t) {
        $state = isset($t['s']) ? $t['s'] : '';
        if ($state !== '') {
            $state_counts[$state] = isset($state_counts[$state]) ? $state_counts[$state] + 1 : 1;
        }
        $reviews = isset($t['c']) ? $t['c'] : null;
        if ($reviews !== null && $reviews !== '') {
            $verified_count++;
            if ((int) $reviews >= 100) $count_100plus++;
            if ((int) $reviews >= 500) $count_500plus++;
        }
    }
    arsort($state_counts);

    $heading = $settings['heading'];
    $subtitle = str_replace('{count}', number_format_i18n($total), $settings['subtitle']);

    ob_start();
    ?>
    <div class="kwb-mandir-directory">
      <div class="header">
        <h1><?php echo esc_html($heading); ?></h1>
        <p><?php echo esc_html($subtitle); ?></p>
      </div>

      <div class="toolbar">
        <div class="search-row">
          <input type="text" id="searchBox" placeholder="<?php esc_attr_e('Search by name, city, or area...', 'kwb-temple-directory'); ?>">
          <select id="stateFilter">
            <option value=""><?php esc_html_e('All regions', 'kwb-temple-directory'); ?></option>
            <?php foreach ($state_counts as $state => $cnt): ?>
              <option value="<?php echo esc_attr($state); ?>"><?php echo esc_html($state); ?> (<?php echo esc_html($cnt); ?>)</option>
            <?php endforeach; ?>
          </select>
          <select id="sortBy">
            <option value="default"><?php esc_html_e('Default order', 'kwb-temple-directory'); ?></option>
            <option value="reviews_desc"><?php esc_html_e('Most reviewed first', 'kwb-temple-directory'); ?></option>
            <option value="name_asc"><?php esc_html_e('Name (A-Z)', 'kwb-temple-directory'); ?></option>
            <option value="state"><?php esc_html_e('By region', 'kwb-temple-directory'); ?></option>
          </select>
        </div>
        <div class="chips">
          <span class="chip active" data-filter="all"><?php esc_html_e('All', 'kwb-temple-directory'); ?> (<?php echo esc_html($total); ?>)</span>
          <span class="chip" data-filter="verified"><?php esc_html_e('Verified', 'kwb-temple-directory'); ?> (<?php echo esc_html($verified_count); ?>)</span>
          <span class="chip" data-filter="100plus">100+ (<?php echo esc_html($count_100plus); ?>)</span>
          <span class="chip" data-filter="500plus">500+ (<?php echo esc_html($count_500plus); ?>)</span>
        </div>
      </div>
      <noscript><p class="noscript-note"><?php esc_html_e('The full list is shown below -- enable JavaScript for search and filters.', 'kwb-temple-directory'); ?></p></noscript>

      <div class="status-row">
        <div id="resultCount"><b><?php echo esc_html($total); ?></b> <?php esc_html_e('results shown', 'kwb-temple-directory'); ?></div>
      </div>

      <div class="grid" id="grid">
        <?php foreach ($temples as $idx => $t):
            $name = isset($t['n']) ? $t['n'] : '';
            $address = isset($t['a']) ? $t['a'] : '';
            $state = isset($t['s']) ? $t['s'] : '';
            $rating = isset($t['r']) ? $t['r'] : '';
            $reviews = isset($t['c']) ? $t['c'] : '';
            $route_url = isset($t['route_url']) ? $t['route_url'] : '';
            $train_url = isset($t['train_url']) ? $t['train_url'] : '';
            $detail_url = isset($t['detail_url']) ? $t['detail_url'] : '';
            $search_blob = function_exists('mb_strtolower') ? mb_strtolower($name . ' ' . $address . ' ' . $state) : strtolower($name . ' ' . $address . ' ' . $state);
        ?>
        <div class="card" data-idx="<?php echo esc_attr($idx); ?>"
             data-search="<?php echo esc_attr($search_blob); ?>"
             data-state="<?php echo esc_attr($state); ?>"
             data-reviews="<?php echo esc_attr($reviews); ?>"
             data-rating="<?php echo esc_attr($rating); ?>">
          <div class="badgerow">
            <span class="badge state"><?php echo esc_html($state); ?></span>
            <?php if ($reviews !== '' && $rating !== ''): ?>
              <span class="badge featured"><?php echo esc_html($rating); ?>★ <?php echo esc_html(number_format_i18n($reviews)); ?></span>
            <?php endif; ?>
          </div>
          <div class="nm"><?php echo esc_html($name); ?></div>
          <div class="ad"><?php echo esc_html($address); ?></div>
          <div class="linkrow">
            <?php if ($detail_url): ?>
              <a class="tlink tlink-detail" href="<?php echo esc_url($detail_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Details', 'kwb-temple-directory'); ?></a>
            <?php endif; ?>
            <?php if ($route_url): ?>
              <a class="tlink" href="<?php echo esc_url($route_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Plan Route', 'kwb-temple-directory'); ?></a>
            <?php endif; ?>
            <?php if ($train_url): ?>
              <a class="tlink" href="<?php echo esc_url($train_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Train Schedule', 'kwb-temple-directory'); ?></a>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <p class="empty" id="emptyMsg"><?php esc_html_e('No results found. Try a different search term.', 'kwb-temple-directory'); ?></p>

      <div class="loadmore-wrap" id="loadMoreWrap">
        <button id="loadMoreBtn" type="button"><?php esc_html_e('Show More', 'kwb-temple-directory'); ?></button>
        <button id="showAllBtn" type="button"><?php esc_html_e('Show All', 'kwb-temple-directory'); ?></button>
      </div>

      <?php if (!empty($settings['footer_credit'])): ?>
        <p class="footer-note"><?php echo esc_html($settings['footer_credit']); ?></p>
      <?php endif; ?>
    </div>

    <script type="application/ld+json">
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kwbtd_build_schema() returns pre-escaped JSON (wp_json_encode with JSON_HEX_TAG/JSON_HEX_AMP), not HTML; passing it through esc_html() would corrupt the JSON.
    echo kwbtd_build_schema($temples);
    ?>
    </script>
    <?php
    return ob_get_clean();
}

/* ------------------------------------------------------------------------
 * JSON-LD schema.org ItemList generation
 * ------------------------------------------------------------------------ */

function kwbtd_build_schema($temples) {
    $items = array();
    foreach ($temples as $i => $t) {
        $entry = array(
            '@type' => 'ListItem',
            'position' => $i + 1,
            'item' => array(
                '@type' => 'Place',
                'name' => isset($t['n']) ? $t['n'] : '',
                'address' => array(
                    '@type' => 'PostalAddress',
                    'streetAddress' => isset($t['a']) ? $t['a'] : '',
                ),
            ),
        );
        if (!empty($t['lat']) && !empty($t['lon'])) {
            $entry['item']['geo'] = array(
                '@type' => 'GeoCoordinates',
                'latitude' => $t['lat'],
                'longitude' => $t['lon'],
            );
        }
        // NOTE: aggregateRating deliberately omitted. Google's structured
        // data guidelines explicitly exclude Place (and its subtypes,
        // including HinduTemple) from review-snippet rich results --
        // https://developers.google.com/search/docs/appearance/structured-data/review-snippet
        // Including it here would only produce permanent "critical issue"
        // warnings in Search Console with zero chance of ever rendering.
        $items[] = $entry;
    }

    $schema = array(
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'numberOfItems' => count($temples),
        'itemListElement' => $items,
    );

    // Escaped for HTML/script-tag safety via JSON_HEX_TAG (prevents a
    // location name/address containing "</script>" from breaking out of
    // the tag) plus JSON_UNESCAPED_UNICODE for correct non-Latin display.
    // wp_json_encode() output here is JSON, not HTML -- passing it through
    // esc_html() would corrupt/double-escape it, so this is intentionally
    // exempted from the standard escaping check.
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    return wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}
