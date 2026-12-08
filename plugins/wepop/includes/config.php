<?php
if (!defined('ABSPATH')) {
    exit;
}

/* Add settings menu */
function wepop_add_admin_menu() {
    add_options_page(
        __('WePOP Settings', 'wepop'),
        'WePOP',
        'manage_options',
        'wepop',
        'wepop_settings_page'
    );
}
add_action('admin_menu', 'wepop_add_admin_menu');

/* Save settings */
function wepop_save_settings() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['wedok_pop_nonce'])) {
        if (
            ! isset($_POST['wedok_pop_nonce']) ||
            ! wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['wedok_pop_nonce'])),
                'wedok_pop_settings_nonce'
            )
        ) {
            wp_die(__('Invalid request.', 'wepop'));
        }

        $group_mode = isset($_POST['group_mode'])
            ? sanitize_text_field(wp_unslash($_POST['group_mode']))
            : 'gallery';
        $allowed_group_modes = array('gallery', 'all', 'none');
        if (! in_array($group_mode, $allowed_group_modes, true)) {
            $group_mode = 'gallery';
        }

        $language = isset($_POST['language'])
            ? sanitize_text_field(wp_unslash($_POST['language']))
            : 'auto';
        $allowed_languages = wepop_allowed_languages();
        if (! in_array($language, $allowed_languages, true)) {
            $language = 'auto';
        }

        $options = array(
            'show_alt_text'       => isset($_POST['show_alt_text']),
            'language'            => $language,
            'group_mode'          => $group_mode,
            'popup_on_front_home' => isset($_POST['popup_on_front_home']),
        );

        update_option('wedok_pop_settings', $options);

        wp_safe_redirect(add_query_arg('settings-updated', 'true', wp_get_referer()));
        exit;
    }
}
add_action('admin_init', 'wepop_save_settings');

/* Settings page output */
function wepop_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $default_options = array(
        'show_alt_text'       => false,
        'language'            => 'auto',
        'group_mode'          => 'gallery',
        'popup_on_front_home' => false,
    );

    $options = wp_parse_args(get_option('wedok_pop_settings', array()), $default_options);
    // Existing installs keep their saved language (ja/en/…). New installs default to auto.
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WePOP Settings', 'wepop'); ?></h1>

        <?php if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true'): ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('Settings saved.', 'wepop'); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('wedok_pop_settings_nonce', 'wedok_pop_nonce'); ?>

            <table class="form-table">

                <!-- Alt Text -->
                <tr>
                    <th scope="row"><?php esc_html_e('Show Alt Text', 'wepop'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="show_alt_text" <?php checked($options['show_alt_text'], true); ?>>
                            <?php esc_html_e('Display alt text below images', 'wepop'); ?>
                        </label>
                    </td>
                </tr>

                <!-- Front / blog home -->
                <tr>
                    <th scope="row"><?php esc_html_e('Front page & blog home', 'wepop'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="popup_on_front_home" <?php checked($options['popup_on_front_home'], true); ?>>
                            <?php esc_html_e('Enable popups on the front page and the blog posts index', 'wepop'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('When unchecked (default): scripts load only on singular pages and posts, and links are detected only inside the main content area (main / entry-content). When checked: also loads on the front page and blog index, and on posts and pages links in the header, footer, and widgets are included.', 'wepop'); ?></p>
                    </td>
                </tr>

                <!-- Popup Grouping -->
                <tr>
                    <th scope="row"><?php esc_html_e('Popup Mode', 'wepop'); ?></th>
                    <td>

                        <label>
                            <input type="radio" name="group_mode" value="gallery" <?php checked($options['group_mode'], 'gallery'); ?>>
                            <strong><?php _e('Gallery Blocks Grouping Mode', 'wepop'); ?></strong><br>
                            <small><?php _e('Images added using the WordPress Gallery block will be grouped into a popup viewer with navigation arrows. Other images open individually.', 'wepop'); ?></small>
                        </label><br><br>

                        <label>
                            <input type="radio" name="group_mode" value="all" <?php checked($options['group_mode'], 'all'); ?>>
                            <strong><?php _e('All Images Grouping Mode', 'wepop'); ?></strong><br>
                            <small><?php _e('All image links in the post will be grouped together into a single popup viewer with navigation arrows.', 'wepop'); ?></small>
                        </label><br><br>

                        <label>
                            <input type="radio" name="group_mode" value="none" <?php checked($options['group_mode'], 'none'); ?>>
                            <strong><?php _e('No Grouping Mode', 'wepop'); ?></strong><br>
                            <small><?php _e('Each image opens in its own popup window with no grouping or navigation arrows.', 'wepop'); ?></small>
                        </label>

                    </td>
                </tr>

                <!-- Language -->
                <tr>
                    <th scope="row"><?php esc_html_e('Language', 'wepop'); ?></th>
                    <td>
                        <select name="language">
                            <option value="auto" <?php selected($options['language'], 'auto'); ?>>🌐 <?php echo esc_html__('Auto (match WordPress language)', 'wepop'); ?></option>
                            <option value="ja" <?php selected($options['language'], 'ja'); ?>>🇯🇵 日本語（ja_JP）</option>
                            <option value="en" <?php selected($options['language'], 'en'); ?>>🇺🇸 英語（en）</option>
                            <option value="es" <?php selected($options['language'], 'es'); ?>>🇪🇸 スペイン語（es）</option>
                            <option value="fr" <?php selected($options['language'], 'fr'); ?>>🇫🇷 フランス語（fr）</option>
                            <option value="de" <?php selected($options['language'], 'de'); ?>>🇩🇪 ドイツ語（de）</option>
                            <option value="zh_CN" <?php selected($options['language'], 'zh_CN'); ?>>🇨🇳 中国語（簡体字）（zh_CN）</option>
                            <option value="it_IT" <?php selected($options['language'], 'it_IT'); ?>>🇮🇹 イタリア語（it_IT）</option>
                            <option value="ko_KR" <?php selected($options['language'], 'ko_KR'); ?>>🇰🇷 韓国語（ko_KR）</option>
                            <option value="pt_BR" <?php selected($options['language'], 'pt_BR'); ?>>🇧🇷 ポルトガル語（ブラジル）（pt_BR）</option>
                        </select>
                        <p class="description"><?php esc_html_e('Auto follows the WordPress site language (and updates when WordPress language changes). Unsupported languages fall back to English. Choose a fixed language only when you need WePOP to differ from the site language.', 'wepop'); ?></p>
                        <p class="description" style="margin-top:10px; margin-bottom:4px;"><strong><?php esc_html_e('Supported languages', 'wepop'); ?></strong></p>
                        <ul style="margin:0 0 0 1.2em; list-style:disc; line-height:1.7;">
                            <li>🇯🇵 日本語（ja_JP）</li>
                            <li>🇺🇸 英語（en）</li>
                            <li>🇪🇸 スペイン語（es）</li>
                            <li>🇫🇷 フランス語（fr）</li>
                            <li>🇩🇪 ドイツ語（de）</li>
                            <li>🇨🇳 中国語（簡体字）（zh_CN）</li>
                            <li>🇮🇹 イタリア語（it_IT）</li>
                            <li>🇰🇷 韓国語（ko_KR）</li>
                            <li>🇧🇷 ポルトガル語（ブラジル）（pt_BR）</li>
                        </ul>
                    </td>
                </tr>

            </table>

            <p class="submit">
                <input type="submit" class="button-primary" value="<?php esc_attr_e('Save Changes', 'wepop'); ?>">
            </p>
        </form>

        <div class="notice notice-info inline" style="padding:12px 15px; margin-top:20px;">
            <p>
                <?php
                $reviews_url = 'https://wordpress.org/plugins/wepop/reviews/';
                echo wp_kses(
                    sprintf(
                        /* translators: 1: opening link tag, 2: closing link tag */
                        __('If WePOP is helpful on your site, we would appreciate your honest review or feedback on %1$sWordPress.org%2$s. Your comments help us improve WePOP. Thank you.', 'wepop'),
                        '<a href="' . esc_url($reviews_url) . '" target="_blank" rel="noopener noreferrer">',
                        '</a>'
                    ),
                    array(
                        'a' => array(
                            'href'   => array(),
                            'target' => array(),
                            'rel'    => array(),
                        ),
                    )
                );
                ?>
            </p>
        </div>

        <!-- Additional Information -->
        <div class="notice notice-info wepop-note-box"
             style="padding:15px; margin-top:20px; background:#fff; border:none; border-left:4px solid #39b54a;">
            <p><strong><?php _e('WePOP Basic Information', 'wepop'); ?></strong></p>
            <ul style="margin-left:20px; list-style:disc; padding-left:20px;">

                <li><?php _e('WePOP triggers popups based on the file type of the link target. If the link points to an image or a video URL, the popup will run even when clicking non-image elements such as text links.', 'wepop'); ?></li>

                <li><?php _e('Supported popup targets are image files (jpg, jpeg, png, gif, webp, svg, avif), MP4 / MOV files, and YouTube / Vimeo video URLs (single videos only—not channel or profile pages). Other file types (PDF, external URLs, etc.) do not trigger popups.', 'wepop'); ?></li>

                <li><?php _e('Only image-file links are grouped in Gallery mode. Items linked to non-image URLs are skipped and not included in the slide navigation.', 'wepop'); ?></li>

                <li><?php _e('If a gallery image contains a video link (MP4 / MOV / YouTube / Vimeo), the video will open as a standalone popup.', 'wepop'); ?></li>

                <li><?php _e('To disable the popup for a specific image, select the image block in the block editor and enable the “Disable Popup” toggle in the WePOP panel.', 'wepop'); ?></li>

            </ul>
        </div>

    </div>
    <?php
}
