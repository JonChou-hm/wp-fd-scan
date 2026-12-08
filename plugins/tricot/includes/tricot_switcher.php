<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Switcher')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_Switcher
    {
        /** @var Tricot father class */
        private $tricot;
        private $options;
        function __construct(&$tricot)
        {
            global $wpdb;

            $this->tricot = &$tricot;

            $this->options = $this->normalize_options(get_option('tricot_language_switcher_options', array()));

            add_filter('wp_nav_menu_items', array($this, 'add_language_switcher_to_menu'), 10, 2);
            add_shortcode('tricot_language_switcher', array($this, 'language_switcher_shortcode'));
            add_shortcode('tricot_lang_switcher', array($this, 'simple_language_switcher_shortcode'));

            add_action('wp_enqueue_scripts', array($this, 'add_styles'));
            add_action('wp_footer', array($this, 'render_floating_language_switcher'));

            add_filter('nav_menu_meta_box_object', array($this, 'tricot_add_meta_boxes_menu'), 10, 1);
            add_action('wp_nav_menu_item_custom_fields', array($this, 'tricot_language_switcher_menu_item_fields'), 10, 4);

            add_action('wp_update_nav_menu_item', array($this, 'save_tricot_language_switcher_menu_item_fields'), 10, 2);

            if (is_admin()) {
                add_filter('wp_setup_nav_menu_item', array($this, 'admin_nav_menu_available_items'), 10, 1);
            } else {
                add_filter('wp_get_nav_menu_items', array($this, 'frontend_wp_get_nav_menu_items'), 10, 3);
            }


        }

        private function get_default_floating_options()
        {
            return array(
                    'enabled' => false,
                    'position' => 'bottom-right',
                    'offset_x' => 20,
                    'offset_y' => 20,
                    'display_style' => 'flag_code',
                    'hide_current' => false,
                    'show_arrow' => true,
                    'flag_shape' => 'rounded',
                    'flag_size' => 'medium',
                    'hide_on_desktop' => false,
                    'hide_on_mobile' => false,
                    'mobile_breakpoint' => 768,
                    'shadow' => true,
                    'background_color' => '#ffffff',
                    'text_color' => '#232323',
                    'border_color' => '#d7deea',
                    'hover_background' => '#f3f6fb',
                    'active_color' => '#424242',
                    'font_size' => 15,
                    'border_radius' => 12,
                    'padding_vertical' => 11,
                    'padding_horizontal' => 14
            );
        }

        private function get_default_options()
        {
            return array(
                    'menu_locations' => array(),
                    'position' => 'end',
                    'display_style' => 'code',
                    'hide_current' => true,
                    'use_theme_styles' => false,
                    'integration_mode' => 'standard',
                    'custom_selector' => '',
                    'style_options' => array(
                            'background_color' => '',
                            'text_color' => '',
                            'hover_background' => '',
                            'hover_text_color' => '',
                            'font_size' => '15',
                            'border_radius' => '4',
                            'padding_vertical' => '15',
                            'padding_horizontal' => '10',
                            'custom_class' => ''
                    ),
                    'floating_options' => $this->get_default_floating_options()
            );
        }

        private function normalize_options($options)
        {
            $options = wp_parse_args(is_array($options) ? $options : array(), $this->get_default_options());
            $options['style_options'] = wp_parse_args(
                    isset($options['style_options']) && is_array($options['style_options']) ? $options['style_options'] : array(),
                    $this->get_default_options()['style_options']
            );
            $options['floating_options'] = wp_parse_args(
                    isset($options['floating_options']) && is_array($options['floating_options']) ? $options['floating_options'] : array(),
                    $this->get_default_floating_options()
            );

            return $options;
        }

        private function get_flag_country_code($lang_code)
        {
            $flags = array(
                    'fr' => 'fr',
                    'en' => 'gb',
                    'es' => 'es',
                    'de' => 'de',
                    'it' => 'it',
                    'pt' => 'pt',
                    'nl' => 'nl',
                    'pl' => 'pl',
                    'ru' => 'ru',
                    'ja' => 'jp',
                    'zh' => 'cn',
                    'ko' => 'kr',
                    'ar' => 'sa',
                    'tr' => 'tr',
                    'sv' => 'se',
                    'da' => 'dk',
                    'no' => 'no',
                    'fi' => 'fi',
                    'uk' => 'ua',
            );

            $code = strtolower(substr($lang_code, 0, 2));

            return isset($flags[$code]) ? $flags[$code] : 'gb';
        }

        private function get_flag_image_url($lang_code, $width = 48)
        {
            $code = strtolower(substr($lang_code, 0, 2));
            $relative_path = 'assets/images/flags/' . $code . '.png';
            $absolute_path = TRICOT_PATH . $relative_path;

            if (!file_exists($absolute_path)) {
                $relative_path = 'assets/images/flags/en.png';
            }

            return TRICOT_URL . $relative_path;
        }

        private function get_language_items()
        {
            $languages = array();
            $active_languages = $this->tricot->langues_actives();

            foreach ($active_languages as $lang => $langue) {
                if (!(isset($langue["public"]) && $langue["public"])) {
                    if (!current_user_can('edit_posts')) {
                        continue;
                    }
                }

                $url = $this->tricot->urls->get_lang_url_current_page($lang);
                if ($url === null) {
                    continue;
                }

                $languages[$lang] = array(
                        'code' => $lang,
                        'name' => isset($langue["name"]) ? $langue["name"] : $lang,
                        'current' => $lang == $this->tricot->current_language,
                        'url' => $url,
                        'flag_url' => $this->get_flag_image_url(isset($langue['code']) ? $langue['code'] : $lang),
                );
            }

            return $languages;
        }

        private function get_language_label($lang, $display_style)
        {
            if (in_array($display_style, array('code', 'flag_code'), true)) {
                return strtoupper($lang['code']);
            }

            return $lang['name'];
        }

        function admin_nav_menu_available_items($item)
        {
            if ($item->type == "tricot_language_switcher") {
                $item->type_label = "Tricot";
                $item->title = esc_html__('Language selector', 'tricot');
            }
            return $item;
        }

        function frontend_wp_get_nav_menu_items($items, $menu, $args)
        {
            $items_langs = array();
            $order_decal = 0;

            $active_languages = $this->tricot->langues_actives();

            // Filter out menu items for pages excluded from the current language
            $removed_ids = array();
            if ($this->tricot->current_language !== $this->tricot->default_language) {
                foreach ($items as $key => $item) {
                    if ($item->type === 'post_type' && !empty($item->object_id)
                        && $this->tricot->is_language_excluded_for_post((int) $item->object_id, $this->tricot->current_language)) {
                        $removed_ids[] = (string) $item->db_id;
                        unset($items[$key]);
                    }
                }
                // Remove orphaned children
                if (!empty($removed_ids)) {
                    foreach ($items as $key => $item) {
                        if (in_array((string) $item->menu_item_parent, $removed_ids, true)) {
                            $removed_ids[] = (string) $item->db_id;
                            unset($items[$key]);
                        }
                    }
                }
            }

            foreach ($items as $key => $item) {
                if ($item->type == "tricot_language_switcher") {
                    if (empty($active_languages)) {
                        $item = null;
                    } else {
                        $display_style = get_post_meta($item->ID, '_menu_item_tricot_display_style', true);
                        $menu_style = get_post_meta($item->ID, '_menu_item_tricot_menu_style', true);
                        $hide_current = get_post_meta($item->ID, '_menu_item_tricot_hide_current', true);
                        $first_item_selected = false;
                        foreach ($active_languages as $lang => $langue) {
                            $first_item = false;
                            if (!(isset($langue["public"]) && $langue["public"])) {
                                if (!current_user_can('edit_posts')) {
                                    continue;
                                }
                            }

                            // Skip languages excluded for the current page
                            $lang_url = $this->tricot->urls->get_lang_url_current_page($lang);
                            if ($lang_url === null) {
                                continue;
                            }

                            if ($menu_style == "dropdown") {
                                if ($lang == $this->tricot->current_language) {
                                    $first_item = true;
                                }
                            } else {
                                if ($hide_current && $lang == $this->tricot->current_language) {
                                    continue;
                                }
                                if (!$first_item_selected) {
                                    $first_item_selected = true;
                                    $first_item = true;
                                }

                            }

                            if ($first_item) {
                                $item->type_label = "Tricot";
                                $item->classes[] = "tricot_langue_switcher";
                                $item->classes[] = TRICOT_NOTRANSLATE_CLASS;

                                if ($display_style === 'code') {
                                    $item->title = strtoupper($lang);
                                } else {
                                    $item->title = isset($langue["name"]) ? $langue["name"] : $lang;
                                }

                                $item->url = $lang_url;
                            } else {
                                $order_decal++;
                                $item_lang = clone $item;

                                if (!in_array("tricot_langue_switcher", $item_lang->classes))
                                    $item_lang->classes[] = "tricot_langue_switcher";
                                if (!in_array(TRICOT_NOTRANSLATE_CLASS, $item_lang->classes))
                                    $item_lang->classes[] = TRICOT_NOTRANSLATE_CLASS;


                                $item_lang->ID = $item->ID . "_" . $lang;
                                $item_lang->db_id = $item->db_id . "_" . $lang;

                                $item_lang->menu_order = $item->menu_order + $order_decal;
                                if ($menu_style == "dropdown") {
                                    $item_lang->menu_item_parent = $item->db_id;
                                } else {
                                    if (($lang == $this->tricot->current_language))
                                        $item_lang->classes[] = "tricot_langue_active";
                                }

                                if ($display_style === 'code') {
                                    $item_lang->title = strtoupper($lang);
                                } else {
                                    $item_lang->title = isset($langue["name"]) ? $langue["name"] : $lang;
                                }
                                $item_lang->url = $lang_url;
                                $items_langs[] = $item_lang;

                            }

                        }

                    }
                } else {
                    $item->menu_order = $item->menu_order + $order_decal;
                }
            }

            $items = array_merge($items, $items_langs);
            uasort($items, function ($a, $b) {
                if ($a->menu_order == $b->menu_order) {
                    return 0;
                }
                return ($a->menu_order < $b->menu_order) ? -1 : 1;
            });

            return $items;
        }


        public function tricot_add_meta_boxes_menu($post_type)
        {
            add_meta_box(
                    "tricot_language_switcher",
                    'Tricot - ' . esc_html__('Language selector', 'tricot'),
                    array($this, 'wp_nav_menu_item_tricot_language_switcher_meta_box'),
                    'nav-menus',
                    'side',
                    'low',
                    'tricot_language_switcher'
            );
            return $post_type;
        }


        function wp_nav_menu_item_tricot_language_switcher_meta_box($data_object, $box)
        {
            global $_nav_menu_placeholder, $nav_menu_selected_id;
            ?>
            <div id="<?php echo esc_attr("tricot_language_switcher"); ?>" class="posttypediv">
                <div id="tabs-panel-tricot_language_switcher-pop" class="tabs-panel tabs-panel-active" role="region"
                     tabindex="0">
                    <ul class="categorychecklist form-no-clear">
                        <li><label class="menu-item-title">
                                <input type="checkbox" class="menu-item-checkbox"
                                       name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-object-id]"
                                       value="tricot">
                                <?php esc_html_e('Language selector', 'tricot') ?></label>
                            <input type="hidden" class="menu-item-type"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-type]"
                                   value="tricot_language_switcher">
                            <input type="hidden" class="menu-item-title"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-title]"
                                   value="<?php esc_html_e('Language selector', 'tricot') ?>">
                            <input type="hidden" class="menu-item-target"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-target]"
                                   value="">
                            <input type="hidden" class="menu-item-attr-title"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-attr-title]"
                                   value="">
                            <input type="hidden" class="menu-item-classes"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-classes]"
                                   value="">
                            <input type="hidden" class="menu-item-xfn"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-xfn]"
                                   value="">
                            <input type="hidden" class="menu-item-tricot_hide_current"
                                   name="menu-item[<?php echo esc_attr($_nav_menu_placeholder) ?>][menu-item-tricot_hide_current]"
                                   value="1">

                        </li>
                    </ul>
                </div>
                <p class="button-controls wp-clearfix"
                   data-items-type="<?php echo esc_attr("tricot_language_switcher"); ?>">

          			<span class="add-to-menu">
          				<input type="submit"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?>
          					class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu'); ?>"
                               name="add-post-type-menu-item"
                               id="<?php echo esc_attr("submit-tricot_language_switcher"); ?>"
                        />
          				<span class="tricot-spinner"></span>
          			</span>
                </p>

            </div><!-- /.posttypediv -->

            <?php
        }


        function tricot_language_switcher_menu_item_fields($item_id, $item, $depth, $args)
        {
            // var_dump($item);
            if ($item->type == "tricot_language_switcher") {
                $display_style = get_post_meta($item_id, '_menu_item_tricot_display_style', true);
                $menu_style = get_post_meta($item_id, '_menu_item_tricot_menu_style', true);
                $hide_current = get_post_meta($item_id, '_menu_item_tricot_hide_current', true);
                if (!$display_style) {
                    $display_style = "code";
                }
                if (!$menu_style) {
                    $menu_style = "inline";
                }
                ?>
                <p class="description description-wide">
                    <label for="edit-menu-item-menu_style-<?php echo esc_attr($item_id); ?>">
                        <?php _e('Menu display', 'tricot'); ?><br/>
                        <select id="menu_style-<?php echo esc_attr($item_id); ?>"
                                class="widefat edit-menu-item-menu_style"
                                name="menu-item-menu_style[<?php echo esc_attr($item_id); ?>]">
                            <option value="inline" <?php selected($menu_style, 'inline'); ?> ><?php esc_html_e('Inline', 'tricot'); ?></option>
                            <option value="dropdown" <?php selected($menu_style, 'dropdown'); ?> ><?php esc_html_e('Dropdown', 'tricot'); ?></option>
                        </select>
                    </label>
                </p>
                <p class="description description-wide">
                    <label for="edit-menu-item-display_style-<?php echo esc_attr($item_id); ?>">
                        <?php _e('Display style', 'tricot'); ?><br/>
                        <select id="tricot_display_style-<?php echo esc_attr($item_id); ?>"
                                class="widefat edit-menu-item-display_style"
                                name="menu-item-display_style[<?php echo esc_attr($item_id); ?>]">
                            <option value="code" <?php selected($display_style, 'code'); ?> ><?php esc_html_e('Language code (EN, FR, etc.)', 'tricot'); ?></option>
                            <option value="name" <?php selected($display_style, 'name'); ?> ><?php esc_html_e('Language name (English, French, etc.)', 'tricot'); ?></option>
                        </select>
                    </label>
                </p>
                <p class="description description-wide menu-item-hide_current"
                   style="<?php if ($menu_style == "dropdown") echo esc_attr('display:none;'); ?>">
                    <label for="edit-menu-item-hide_current-<?php echo esc_attr($item_id); ?>">
                        <input type="checkbox" <?php checked($hide_current); ?>
                               id="edit-menu-item-hide_current-<?php echo esc_attr($item_id); ?>"
                               value="_blank" name="menu-item-hide_current[<?php echo esc_attr($item_id); ?>]">
                        <?php esc_html_e('Hide currently selected language', 'tricot'); ?>
                    </label>
                </p>
                <script>
                    console.log("test");
                    jQuery("#edit-menu-item-title-<?php echo esc_attr($item_id); ?>").parents(".description").hide();
                </script>
                <?php
            }
        }

        function save_tricot_language_switcher_menu_item_fields($menu_id, $menu_item_db_id)
        {
            if (isset($_POST['menu-item-menu_style'][$menu_item_db_id])) {
                $menu_style = sanitize_text_field($_POST['menu-item-menu_style'][$menu_item_db_id]);
                update_post_meta($menu_item_db_id, '_menu_item_tricot_menu_style', $menu_style);
            } else {
                delete_post_meta($menu_item_db_id, '_menu_item_tricot_menu_style');
            }

            if (isset($_POST['menu-item-display_style'][$menu_item_db_id])) {
                $display_style = sanitize_text_field($_POST['menu-item-display_style'][$menu_item_db_id]);
                update_post_meta($menu_item_db_id, '_menu_item_tricot_display_style', $display_style);
            } else {
                delete_post_meta($menu_item_db_id, '_menu_item_tricot_display_style');
            }

            if (isset($_POST['menu-item-hide_current'][$menu_item_db_id])) {
                $hide_current = isset($_POST['menu-item-hide_current'][$menu_item_db_id]);
                update_post_meta($menu_item_db_id, '_menu_item_tricot_hide_current', $hide_current);
            } else {
                delete_post_meta($menu_item_db_id, '_menu_item_tricot_hide_current');
            }
        }

        private function should_use_advanced_integration()
        {
            return isset($this->options['integration_mode']) &&
                    ($this->options['integration_mode'] === 'advanced' || $this->options['integration_mode'] === 'both');
        }

        public function add_language_switcher_to_menu($items, $args)
        {

            if (isset($this->options['integration_mode']) && $this->options['integration_mode'] === 'location') {
                if (!isset($args->theme_location) || !in_array($args->theme_location, $this->options['menu_locations'])) {
                    return $items;
                }
            } else {
                $menu = null;
                if (isset($args->menu)) {
                    if (is_object($args->menu)) {
                        $menu = $args->menu->slug;
                    } else {
                        $menu = $args->menu;
                    }
                }

                if (!isset($menu) || !in_array($menu, $this->options['menu_locations'])) {
                    return $items;
                }
            }

            $switcher = $this->generate_language_switcher();
            if (empty($switcher)) {
                return $items;
            }

            $menu_item = '<li class="menu-item menu-item-language-switcher">' . $switcher . '</li>';

            if ($this->options['position'] === 'start') {
                return $menu_item . $items;
            } else {
                return $items . $menu_item;
            }
        }


        /**
         * Markup of the inline language switcher.
         *
         * Called without arguments by the [tricot_language_switcher]
         * shortcode and the classic-menu integration (global switcher
         * settings apply, unchanged behavior), and with per-block overrides
         * by the tricot/language-switcher block.
         *
         * @since 3.14.0 Accepts optional overrides.
         * @param array|null $args Optional overrides of the switcher options
         *                         (display_style, hide_current, …) plus
         *                         'extra_class': extra CSS classes appended
         *                         to the wrapper.
         * @return string Switcher markup, empty when no language applies.
         */
        public function generate_language_switcher($args = null)
        {
            $options = is_array($args) ? wp_parse_args($args, $this->options) : $this->options;

            $active_languages = $this->get_language_items();


            if (empty($active_languages)) {
                return '';
            }

            $custom_class = !empty($options['style_options']['custom_class'])
                    ? ' ' . esc_attr($options['style_options']['custom_class'])
                    : '';

            if (!empty($options['extra_class'])) {
                $custom_class .= ' ' . esc_attr($options['extra_class']);
            }

            $theme_style_class = isset($options['use_theme_styles']) && $options['use_theme_styles']
                    ? ' use-theme-styles'
                    : '';

            $output = '<div class="tricot-lang-switcher ' . TRICOT_NOTRANSLATE_CLASS . $custom_class . $theme_style_class . '">';

            foreach ($active_languages as $lang => $langue) {
                if ($options['hide_current'] && $langue['current']) {
                    continue;
                }

                $lang_display = $this->get_language_label($langue, $options['display_style']);
                $active_class = $langue['current'] ? ' active' : '';

                if ($langue['current']) {
                    $output .= '<span class="lang-item' . $active_class . '" id="lang_' . esc_attr($lang) . '">'
                            . esc_html($lang_display) . '</span>';
                } else {
                    $output .= '<a href="' . esc_url(trailingslashit($langue['url'])) . '"
                              class="lang-item' . $active_class . '"
                              id="lang_' . esc_attr($lang) . '"
                              data-type="languageswitcher">' . esc_html($lang_display) . '</a>';
                }
            }

            $output .= '</div>';

            return $output;
        }

        public function generate_simple_language_switcher()
        {
            $active_languages = $this->get_language_items();

            if (empty($active_languages)) {
                return '';
            }

            $custom_class = !empty($this->options['style_options']['custom_class'])
                    ? ' ' . esc_attr($this->options['style_options']['custom_class'])
                    : '';

            $theme_style_class = isset($this->options['use_theme_styles']) && $this->options['use_theme_styles']
                    ? ' use-theme-styles'
                    : '';

            $output = '<div class="simple-lang-switcher ' . TRICOT_NOTRANSLATE_CLASS . $custom_class . $theme_style_class . '">';

            foreach ($active_languages as $lang => $langue) {
                if ($langue['current']) {
                    continue;
                }

                $output .= '<a href="' . esc_url(trailingslashit($langue['url'])) . '"
                          class="lang-item"
                          id="lang_' . esc_attr($lang) . '"
                          data-type="languageswitcher">' . esc_html(strtoupper($lang)) . '</a>';
            }

            $output .= '</div>';

            return $output;
        }

        public function add_styles()
        {
            $css = '
            .tricot-lang-switcher,
            .simple-lang-switcher {
                display: flex;
                flex-wrap: wrap;
                gap: 5px;
                align-items: center;
            }
            
            .tricot-lang-switcher .lang-item,
            .simple-lang-switcher .lang-item {
                text-decoration: none;
                transition: all 0.3s ease;
                position: relative;
                display: inline-block;
            }
            
            .menu-item-language-switcher {
                display: flex;
                align-items: center;
            }
            ';

            if (!isset($this->options['use_theme_styles']) || !$this->options['use_theme_styles']) {
                $css .= '
                .tricot-lang-switcher .lang-item,
                .simple-lang-switcher .lang-item {
                    background-color: ' . esc_attr($this->options['style_options']['background_color']) . ' !important;
                    color: ' . esc_attr($this->options['style_options']['text_color']) . ' !important;
                    font-size: ' . esc_attr($this->options['style_options']['font_size']) . 'px !important;
                    border-radius: ' . esc_attr($this->options['style_options']['border_radius']) . 'px !important;
                    padding: ' . esc_attr($this->options['style_options']['padding_vertical']) . 'px ' .
                        esc_attr($this->options['style_options']['padding_horizontal']) . 'px !important;
                    font-weight: 600;
                }
                
                .tricot-lang-switcher .lang-item:hover,
                .simple-lang-switcher .lang-item:hover {
                    background-color: ' . esc_attr($this->options['style_options']['hover_background']) . ' !important;
                    color: ' . esc_attr($this->options['style_options']['hover_text_color']) . ' !important;
                }
                
                .tricot-lang-switcher .lang-item.active:after {
                    content: "";
                    position: absolute;
                    bottom: -4px;
                    left: 50%;
                    transform: translateX(-50%);
                    width: 4px;
                    height: 4px;
                    background-color: ' . esc_attr($this->options['style_options']['text_color']) . ';
                    border-radius: 50%;
                }
                ';
            }

            $menu_breakpoint = isset($this->options['menu_breakpoint']) ? intval($this->options['menu_breakpoint']) : 768;
            if (!empty($this->options['hide_on_mobile'])) {
                $css .= '@media (max-width: ' . $menu_breakpoint . 'px) {
                    .tricot-lang-switcher, .simple-lang-switcher, .menu-item-language-switcher { display: none !important; }
                }';
            }
            if (!empty($this->options['hide_on_desktop'])) {
                $css .= '@media (min-width: ' . ($menu_breakpoint + 1) . 'px) {
                    .tricot-lang-switcher, .simple-lang-switcher, .menu-item-language-switcher { display: none !important; }
                }';
            }

            wp_register_style('tricot-frontend', false, array(), TRICOT_VERSION);
            wp_enqueue_style('tricot-frontend');
            wp_add_inline_style('tricot-frontend', $css);


        }

        public function render_floating_language_switcher()
        {
            if (is_admin()) {
                return;
            }

            $floating_options = isset($this->options['floating_options']) ? $this->options['floating_options'] : array();
            if (empty($floating_options['enabled'])) {
                return;
            }

            $languages = $this->get_language_items();
            if (empty($languages)) {
                return;
            }

            $current_language = null;
            foreach ($languages as $language) {
                if ($language['current']) {
                    $current_language = $language;
                    break;
                }
            }

            if (!$current_language) {
                return;
            }

            $show_flag = in_array($floating_options['display_style'], array('flag_only', 'flag_code', 'flag_name'), true);
            $show_label = in_array($floating_options['display_style'], array('code', 'name', 'flag_code', 'flag_name'), true);
            $flag_size_map = array(
                    'small' => 18,
                    'medium' => 24,
                    'large' => 30,
            );
            $flag_size = isset($flag_size_map[$floating_options['flag_size']]) ? $flag_size_map[$floating_options['flag_size']] : 24;
            $flag_radius = '6px';
            if ($floating_options['flag_shape'] === 'circle') {
                $flag_radius = '999px';
            } elseif ($floating_options['flag_shape'] === 'square') {
                $flag_radius = '0';
            }

            $shadow = !empty($floating_options['shadow']) ? '0 12px 30px rgba(15, 23, 42, 0.16)' : 'none';
            $position = isset($floating_options['position']) ? $floating_options['position'] : 'bottom-right';
            $position_css = '';
            switch ($position) {
                case 'top-left':
                    $position_css = 'top:' . intval($floating_options['offset_y']) . 'px;left:' . intval($floating_options['offset_x']) . 'px;';
                    break;
                case 'top-right':
                    $position_css = 'top:' . intval($floating_options['offset_y']) . 'px;right:' . intval($floating_options['offset_x']) . 'px;';
                    break;
                case 'bottom-left':
                    $position_css = 'bottom:' . intval($floating_options['offset_y']) . 'px;left:' . intval($floating_options['offset_x']) . 'px;';
                    break;
                default:
                    $position_css = 'bottom:' . intval($floating_options['offset_y']) . 'px;right:' . intval($floating_options['offset_x']) . 'px;';
                    break;
            }

            $dropdown_anchor_css = strpos($position, 'bottom') === 0 ? 'bottom:calc(100% + 8px);' : 'top:calc(100% + 8px);';
            $dropdown_anchor_css .= strpos($position, 'left') !== false ? 'left:0;right:auto;' : 'right:0;left:auto;';
            ?>
            <div class="tricot-floating-switcher <?php echo esc_attr(TRICOT_NOTRANSLATE_CLASS); ?>"
                 data-tricot-floating-switcher
                 translate="no"
                 style="<?php echo esc_attr($position_css); ?>">
                <button type="button" class="tricot-floating-switcher__trigger" aria-expanded="false">
                    <?php if ($show_flag) { ?>
                        <span class="tricot-floating-switcher__flag" aria-hidden="true"><img src="<?php echo esc_url($current_language['flag_url']); ?>" alt="" loading="eager" decoding="async"></span>
                    <?php } ?>
                    <?php if ($show_label) { ?>
                        <span class="tricot-floating-switcher__label"><?php echo esc_html($this->get_language_label($current_language, $floating_options['display_style'])); ?></span>
                    <?php } ?>
                    <?php if (!empty($floating_options['show_arrow'])) { ?>
                        <span class="tricot-floating-switcher__arrow" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
                        </span>
                    <?php } ?>
                </button>
                <div class="tricot-floating-switcher__dropdown" style="<?php echo esc_attr($dropdown_anchor_css); ?>">
                    <?php foreach ($languages as $lang) {
                        if (!empty($floating_options['hide_current']) && $lang['current']) {
                            continue;
                        }
                        ?>
                        <a href="<?php echo esc_url(trailingslashit($lang['url'])); ?>"
                           class="tricot-floating-switcher__item<?php echo $lang['current'] ? ' is-current' : ''; ?>"
                           hreflang="<?php echo esc_attr($lang['code']); ?>">
                            <?php if ($show_flag) { ?>
                                <span class="tricot-floating-switcher__flag" aria-hidden="true"><img src="<?php echo esc_url($lang['flag_url']); ?>" alt="" loading="lazy" decoding="async"></span>
                            <?php } ?>
                            <?php if ($show_label) { ?>
                                <span class="tricot-floating-switcher__label"><?php echo esc_html($this->get_language_label($lang, $floating_options['display_style'])); ?></span>
                            <?php } ?>
                            <?php if ($lang['current']) { ?>
                                <span class="tricot-floating-switcher__check" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                </span>
                            <?php } ?>
                        </a>
                    <?php } ?>
                </div>
            </div>
            <style>
                .tricot-floating-switcher{position:fixed;z-index:99999}
                .tricot-floating-switcher__trigger{display:flex;align-items:center;gap:10px;border:1px solid <?php echo esc_attr($floating_options['border_color']); ?>;background:<?php echo esc_attr($floating_options['background_color']); ?>;color:<?php echo esc_attr($floating_options['text_color']); ?>;border-radius:<?php echo intval($floating_options['border_radius']); ?>px;padding:<?php echo intval($floating_options['padding_vertical']); ?>px <?php echo intval($floating_options['padding_horizontal']); ?>px;font-size:<?php echo intval($floating_options['font_size']); ?>px;font-weight:600;line-height:1;box-shadow:<?php echo esc_attr($shadow); ?>;cursor:pointer;transition:background-color .2s ease,border-color .2s ease,transform .2s ease}
                .tricot-floating-switcher__trigger:hover{background:<?php echo esc_attr($floating_options['hover_background']); ?>;border-color:<?php echo esc_attr($floating_options['active_color']); ?>}
                .tricot-floating-switcher__trigger:focus-visible{outline:2px solid <?php echo esc_attr($floating_options['active_color']); ?>;outline-offset:2px}
                .tricot-floating-switcher__dropdown{position:absolute;right:0;min-width:220px;background:<?php echo esc_attr($floating_options['background_color']); ?>;border:1px solid <?php echo esc_attr($floating_options['border_color']); ?>;border-radius:<?php echo intval($floating_options['border_radius']); ?>px;box-shadow:<?php echo esc_attr($shadow); ?>;opacity:0;visibility:hidden;transform:translateY(4px);transition:opacity .2s ease,transform .2s ease,visibility .2s ease;overflow:hidden}
                .tricot-floating-switcher.is-open .tricot-floating-switcher__dropdown{opacity:1;visibility:visible;transform:translateY(0)}
                .tricot-floating-switcher__item{display:flex;align-items:center;gap:10px;padding:<?php echo intval($floating_options['padding_vertical']); ?>px <?php echo intval($floating_options['padding_horizontal']); ?>px;color:<?php echo esc_attr($floating_options['text_color']); ?>;text-decoration:none;font-size:<?php echo intval($floating_options['font_size']); ?>px;border-top:1px solid <?php echo esc_attr($floating_options['border_color']); ?>;transition:background-color .2s ease,color .2s ease}
                .tricot-floating-switcher__item:first-child{border-top:0}
                .tricot-floating-switcher__item:hover{background:<?php echo esc_attr($floating_options['hover_background']); ?>;color:<?php echo esc_attr($floating_options['active_color']); ?>}
                .tricot-floating-switcher__item.is-current{background:<?php echo esc_attr($floating_options['hover_background']); ?>;color:<?php echo esc_attr($floating_options['active_color']); ?>}
                .tricot-floating-switcher__flag{display:inline-flex;align-items:center;justify-content:center;width:<?php echo intval($flag_size); ?>px;height:<?php echo intval(round($flag_size * 0.75)); ?>px;border-radius:<?php echo esc_attr($flag_radius); ?>;line-height:1;overflow:hidden;flex-shrink:0}
                .tricot-floating-switcher__flag img{display:block;width:100%;height:100%;object-fit:cover;flex:0 0 auto}
                .tricot-floating-switcher__label{white-space:nowrap}
                .tricot-floating-switcher__arrow{display:inline-flex;align-items:center;opacity:.7;transition:transform .2s ease}
                .tricot-floating-switcher__arrow svg,.tricot-floating-switcher__check svg{width:14px;height:14px}
                .tricot-floating-switcher.is-open .tricot-floating-switcher__arrow{transform:rotate(180deg)}
                .tricot-floating-switcher__check{margin-left:auto;color:<?php echo esc_attr($floating_options['active_color']); ?>}
                @media print{.tricot-floating-switcher{display:none !important}}
                <?php if (!empty($floating_options['hide_on_mobile'])) { ?>
                @media (max-width:<?php echo intval($floating_options['mobile_breakpoint']); ?>px){.tricot-floating-switcher{display:none !important}}
                <?php } ?>
                <?php if (!empty($floating_options['hide_on_desktop'])) { ?>
                @media (min-width:<?php echo intval($floating_options['mobile_breakpoint']) + 1; ?>px){.tricot-floating-switcher{display:none !important}}
                <?php } ?>
            </style>
            <script>
                (function () {
                    var switcher = document.querySelector('[data-tricot-floating-switcher]');
                    if (!switcher) {
                        return;
                    }
                    var trigger = switcher.querySelector('.tricot-floating-switcher__trigger');
                    var setOpen = function (open) {
                        switcher.classList.toggle('is-open', open);
                        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                    };
                    trigger.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        setOpen(!switcher.classList.contains('is-open'));
                    });
                    document.addEventListener('click', function (event) {
                        if (!switcher.contains(event.target)) {
                            setOpen(false);
                        }
                    });
                    document.addEventListener('keydown', function (event) {
                        if (event.key === 'Escape') {
                            setOpen(false);
                        }
                    });
                }());
            </script>
            <?php
        }

        public function language_switcher_shortcode()
        {
            return $this->generate_language_switcher();
        }

        public function simple_language_switcher_shortcode()
        {
            return $this->generate_simple_language_switcher();
        }
    }
}
