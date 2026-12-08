<?php
defined('ABSPATH') || exit;

if ( !class_exists('WBC_MHSettings') ) {
    class WBC_MHSettings {

        /** A field label longer than this puts its group's labels over their fields (group_stacked()). */
        const STACKED_LABEL_CHARS = 44;
        private $pluginAlias;
        private $pluginTitle;
        private $pluginAbbrev;
        private $pluginBaseFile;

        /**
         * @var WBC_MHCommon
         */
        private $common;

        public function __construct($pluginAlias, $pluginAbbrev, $pluginTitle, $pluginBaseFile, $common) {
            $this->pluginAlias = $pluginAlias;
            $this->pluginAbbrev = $pluginAbbrev;
            $this->pluginTitle = $pluginTitle;
            $this->pluginBaseFile = $pluginBaseFile;
            $this->common = $common;

            // do hooks and filters
            add_filter('plugin_action_links_' . plugin_basename($pluginBaseFile), array($this, 'settings_plugin_links') );
            add_action('admin_menu', array($this, 'settings_menu'), 59 );
            add_filter("mh_{$pluginAbbrev}_setting_value", array($this, 'get_option'));
            add_filter("mh_{$pluginAbbrev}_all_options", array($this, 'all_options'));
        }

        public function settings_menu() {
            $pluginAbbrev = $this->pluginAbbrev;
            $title = apply_filters("mh_{$pluginAbbrev}_menu_title", str_replace('WooCommerce ', '', $this->common->getPluginTitle()));
            $parentMenu = apply_filters("mh_{$pluginAbbrev}_parent_menu", 'woocommerce');
            $menuSlug = apply_filters("mh_{$pluginAbbrev}_menu_slug", $this->pluginAlias);

            add_submenu_page(
                $parentMenu,
                $title,
                $title,
                'manage_woocommerce',
                $menuSlug,
                array($this, 'settings_page')
            );
        }

        public function settings_plugin_links($links) {
            $action_links = array();

            if ( $this->display_premium_tab() ) {
                $action_links['get_pro'] = sprintf('<a href="%s" style="color: #46b450; font-weight: bold;">%s</a>', esc_url($this->tab_url('tab-buy.php')), esc_html__('Go Pro', 'woo-bookings-calendar'));
            }

            $action_links['settings'] = sprintf('<a href="%s">%s</a>', esc_url($this->admin_url()), esc_html__('Settings', 'woo-bookings-calendar'));
    
            return array_merge( $action_links, $links );
        }
        
        public function settings_save() {
            // settings_page() checked the nonce before calling this (check_admin_referer); checked again so this public method never saves an unverified request
            if ( ! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'mh_nonce') ) {
                return;
            }

            $opts = $this->merge_settings_post();
    
            // treat boolean values
            foreach ( $this->default_settings() as $name => $val ) {
                if ( isset($opts[$name]) && isset($_POST[$name]) && in_array($val, array('yes', 'no'))) {
                    $opts[$name] = ( !empty($_POST[$name]) ? 'yes' : 'no' );
                }
            }

            $opts = apply_filters("mh_{$this->pluginAbbrev}_saving_options", $opts);
            update_option($this->pluginAbbrev . '_settings', $opts);
        }
        
        public function merge_settings_post() {
            $defaultSettings = $this->default_settings();
            $allOptions = $this->all_options();

            // the settings form's nonce (wp_nonce_field('mh_nonce') in form_header()), as in settings_save()
            if ( ! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'mh_nonce') ) {
                return $allOptions;
            }
    
            foreach ( $_POST as $key => $val ) {
                if ( in_array($key, array_keys($defaultSettings)) ) {
                    if ( is_numeric($defaultSettings[$key]) ) {
                        $allOptions[$key] = (int) sanitize_text_field(wp_unslash($val));
                    }
                    else if ( is_array($val) ) {
                        $allOptions[$key] = array_map('sanitize_text_field', wp_unslash($val));
                    }
                    else {
                        $allOptions[$key] = sanitize_text_field(wp_unslash($val));
                    }
                }
            }
    
            return $allOptions;
        }
        
        public function save_option($option, $value) {
            $opts = $this->all_options();
            $opts[$option] = $value;
    
            update_option($this->pluginAbbrev . '_settings', $opts);
        }
        
        public function all_options() {
            return array_merge($this->default_settings(),
                               get_option($this->pluginAbbrev . '_settings',
                               array()));
        }
        
        public function get_option($name, $default = null) {
            $options = $this->all_options();
            $value = isset($options[$name]) ? $options[$name] : $default;
    
            return $value;
        }
    
        public function admin_url() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the current admin page's slug, to link back to it
            if ( !empty($_REQUEST['page']) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the current admin page's slug, to link back to it
                $page = sanitize_text_field(wp_unslash($_REQUEST['page']));
            }
            
            else {
                $page = apply_filters("mh_{$this->pluginAbbrev}_menu_slug", $this->pluginAlias);
            }

            return admin_url('admin.php?page=' . $page);
        }
        
        public function admin_url_current() {
            return $this->tab_url($this->active_tab());
        }
    
        public function tab_url($tab) {
            return $this->admin_url().'&tab='.$tab;
        }

        public function tab_premium_url() {
            return $this->tab_url('tab-buy.php');
        }
    
        public function setting_tab($tab, $label) {
            $class = ($tab == $this->active_tab()) ? 'nav-tab-active' : '';
            $tab = '<a href="'. esc_url($this->tab_url($tab)) . '" class="nav-tab '.esc_attr($class).'">'.$label.'</a>';
    
            return $tab;
        }
    
        /** What a settings tab link may hold, for wp_kses(). */
        private function tab_allowed_html() {
            return array('a' => array('href' => true, 'class' => true), 'span' => array('style' => true));
        }

        public function active_tab() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which settings tab to show
            $tab = basename(sanitize_file_name( isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '' ));
    
            if ( preg_match('/^tab-(.*)$/', $tab) ) {
                return $tab;
            }
    
            return 'tab-general.php';
        }
        
        public function admin_tab() {
            return esc_html(str_replace('.php', '', $this->active_tab()));
        }

        // A tab's file name is its label through sanitize_title() ("Side cart" → tab-side-cart.php):
        // with strtolower() alone a space stayed, active_tab() read it back as a dash and the tab was empty.
        public function normalize_tabname($tab) {
            return str_replace(array('tab-', '.php'), '', $tab);
        }

        public function display_premium_tab() {
            return ( !$this->common->isPremiumVersion() && $this->has_premium_features() );
        }
    
        public function settings_page() {
            if ( !current_user_can( 'manage_woocommerce' ) ) {
                exit("invalid permissions");
            }
    
            // Save settings if data has been posted
            if ( ! empty( $_POST ) && check_admin_referer('mh_nonce') ) {
                $btnClick = isset($_POST['save']) ? sanitize_text_field(wp_unslash($_POST['save'])) : '';

                switch( $btnClick ) {
                    case esc_html__( 'Save settings', 'woo-bookings-calendar'):
                        $this->settings_save();
                    break;
                    case esc_html__( 'Reset all settings', 'woo-bookings-calendar'):
                        update_option($this->pluginAbbrev . '_settings', $this->default_settings());
                    break;
                    default:
                        do_action("mh_{$this->pluginAbbrev}_trigger_save", $btnClick);
                    break;
                }
            }
            
            $this->enqueue_admin_scripts();

            $title = $this->common->getPluginTitle();
            $displayPremiumTab = $this->display_premium_tab();

            ?>
            <div class="wrap mh-settings-wrap">
                <h1 class="mh-settings-title">
                    <?php echo esc_html($title); ?>
                </h1>
                <nav class="nav-tab-wrapper woo-nav-tab-wrapper">
                    <?php foreach ( $this->build_tabs() as $name => $label ): ?>
                        <?php echo wp_kses($this->setting_tab($name, esc_html($label)), $this->tab_allowed_html()) ?>
                    <?php endforeach; ?>
                    <?php if ( $displayPremiumTab ): ?>
                        <?php echo wp_kses($this->setting_tab(
                            'tab-buy.php',
                            '<span style="color: #46b450;">' . esc_html__('Get PRO', 'woo-bookings-calendar') . '</span>'
                        ), $this->tab_allowed_html()); ?>
                    <?php endif; ?>
                </nav>
                <div class="mh-settings-page">
                    <?php $this->render_active_tab() ?>
                </div>
            </div>
            <?php
        }
        
        public function render_active_tab() {
            $tab = $this->active_tab();

            if ( $tab == 'tab-buy.php' ) {
                $this->render_buy_tab();
                return;
            }

            $settings = array();

            foreach ( $this->get_plugin_settings_definitions() as $name => $conf ) {
                $confTab = 'tab-' . sanitize_title($conf['tab']) . '.php';

                if ( $tab == $confTab ) {
                    $settings[$name] = $conf;
                }
            }

            $normalizedTab = $this->normalize_tabname($tab);

            ?>
            <?php $this->form_header() ?>
            <?php $stacked = $this->group_stacked( array_filter( $settings, function( $conf ) use ( $settings ) { return empty($conf['depends_on']) || !isset($settings[$conf['depends_on']]); } ) ); ?>
            <div class="mh-card">
            <?php foreach ( $settings as $name => $conf ): ?>
                <?php if ( empty($conf['depends_on']) ): ?>
                    <div class="<?php echo esc_attr( $this->row_class($conf, $stacked) ); ?>">
                        <?php $this->render_field($settings, $name, $conf) ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
            </div>
            <?php do_action("mh_{$this->pluginAbbrev}_after_tab", $normalizedTab); ?>
            <?php $this->form_footer() ?>
            <?php
        }

        /** The fields whose label sits beside (or over) a value: not the switches, chips and PRO rows. */
        const VALUE_FIELDS = array('text', 'number', 'select', 'multiselect', 'color', 'date');

        /**
         * Does a group of settings (a tab's card, a sub-options panel) put its value
         * fields' labels over the fields? When one of them is long: squeezed into the
         * label column it ran to four lines, and a group half side by side, half
         * stacked read as two layouts (2026-11-11).
         */
        public function group_stacked($confs) {
            foreach ( $confs as $conf ) {
                if ( in_array( isset($conf['type']) ? $conf['type'] : '', self::VALUE_FIELDS, true )
                    && mb_strlen( (string) ( isset($conf['label']) ? $conf['label'] : '' ) ) > self::STACKED_LABEL_CHARS ) {
                    return true;
                }
            }

            return false;
        }

        /** A setting row's classes: a row of chips is always stacked (its label over the chips). */
        public function row_class($conf, $stacked = false) {
            $type = isset($conf['type']) ? $conf['type'] : '';
            $stack = $type === 'multicheckbox' || ( $stacked && in_array($type, self::VALUE_FIELDS, true) );

            return 'conf conf-' . $type . ( $stack ? ' conf-stacked' : '' );
        }

        public function render_field($settings, $name, $conf) {
            switch($conf['type']) {
                case 'checkbox':
                    $dependants = $this->get_dependant_fields($settings, $name);
                    
                    if ( !empty($dependants) ) {
                        $this->checkbox($name, $conf['label'], 'check-subconf');
                        $this->render_dependant_fields($settings, $dependants);
                    }
                    else {
                        $this->checkbox($name, $conf['label']);
                    }
                    break;

                case 'number':
                    $this->number($name, $conf['label'], $conf['min'], $conf['max']);
                    break;

                case 'text':
                    $size = !empty($conf['size']) ? $conf['size'] : 10;
                    $this->text($name, $conf['label'], $size);
                    break;

                case 'select':
                    $this->select($name, $conf['label'], $conf['options']);
                    break;

                case 'multiselect':
                    $this->multiselect($name, $conf['label'], $conf['options']);
                    break;

                case 'multicheckbox':
                    $this->multicheckbox($name, $conf['label'], $conf['options']);
                    break;

                case 'color':
                    $this->color($name, $conf['label']);
                    break;

                case 'date':
                    $this->date($name, $conf['label']);
                    break;

                case 'pro_locked':
                    $this->pro_locked($name, $conf['label']);
                    break;
            }
        }

        public function get_dependant_fields($settings, $name) {
            $dependants = array();

            foreach ( $settings as $_name => $conf ) {
                if ( !empty($conf['depends_on']) && $conf['depends_on'] == $name ) {
                    $dependants[$_name] = $conf;
                }
            }

            return $dependants;
        }

        public function render_dependant_fields($settings, $dependants) {
            ?>
            <?php $stacked = $this->group_stacked($dependants); ?>
            <div class="mh-subconf">
                <?php foreach ( $dependants as $name => $conf ): ?>
                    <div class="<?php echo esc_attr( $this->row_class($conf, $stacked) ); ?>">
                        <?php $this->render_field($settings, $name, $conf); ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
        }

        public function build_tabs() {
            $arrSettings = $this->get_plugin_settings_definitions();
            $tabs = array();

            foreach ( $arrSettings as $conf ) {
                $name = 'tab-' . sanitize_title($conf['tab']) . '.php';
                $tabs[$name] = $conf['tab'];
            }

            return $tabs;
        }
    
        public function default_settings() {
            $arrSettings = $this->get_plugin_settings_definitions();
            $arr = array();

            foreach ( $arrSettings as $key => $conf ) {
                // a Premium feature shown locked in the free plugin: no value to save
                if ( isset($conf['type']) && $conf['type'] === 'pro_locked' ) {
                    continue;
                }
                $arr[ $key ] = $conf['default'];
            }
    
            return $arr;
        }

        public function get_plugin_settings_definitions() {
            return apply_filters("mh_{$this->pluginAbbrev}_settings", array());
        }
        
        public function enqueue_admin_scripts() {
            $scriptHandle = $this->pluginAbbrev . '_admin_script';

            $cssPath = plugin_dir_path($this->pluginBaseFile) . 'common/assets/admin-settings.css';
            $jsPath = plugin_dir_path($this->pluginBaseFile) . 'common/assets/admin-settings.js';

            $cssVer = file_exists($cssPath) ? filemtime($cssPath) : false;
            $jsVer = file_exists($jsPath) ? filemtime($jsPath) : false;

            wp_enqueue_style( $this->pluginAbbrev . '_admin_style', plugins_url('common/assets/admin-settings.css', $this->pluginBaseFile), array(), $cssVer );
            wp_enqueue_script( $scriptHandle, plugins_url('common/assets/admin-settings.js', $this->pluginBaseFile), array('jquery'), $jsVer, true );

            wp_localize_script( $scriptHandle, 'wbc_tab_current', array($this->admin_tab()));
        }
        
        public function form_header() {
            ?>
            <form method="post" id="mainform" action="" enctype="multipart/form-data">
                <?php wp_nonce_field('mh_nonce'); ?>
            <?php
        }
        
        public function form_footer() {
            ?>
                <div class="mh-actions">
                    <input name="save" class="button button-primary" type="submit" value="<?php echo esc_html__( 'Save settings', 'woo-bookings-calendar'); ?>" />
                    <?php do_action("mh_{$this->pluginAbbrev}_admin_buttons"); ?>
                    <input name="save" class="button mh-reset" type="submit"
                        value="<?php echo esc_html__( 'Reset all settings', 'woo-bookings-calendar'); ?>"
                        onclick="return confirm('<?php echo esc_html__('Are you sure?', 'woo-bookings-calendar') ?>')"/>
                </div>
            </form>
            <?php
        }

        /** The review request (WBC_MHCommon::REVIEW_NOTICE): no incentive, a link to the review form. */
        public function get_rate_recommendation() {
            $pluginUrl = 'https://wordpress.org/support/plugin/' . $this->pluginAlias . '/reviews/#new-post';

            /* translators: 1: the plugin's name, 2: the plugin's review page on WordPress.org */
            $text = sprintf(__('Is %1$s working well for your store? A short review on WordPress.org helps other stores find it — <a href="%2$s" target="_blank">leave a review</a>. Thank you!', 'woo-bookings-calendar'), $this->pluginTitle, $pluginUrl);

            $text = wp_kses($text, array(
                'a' => array('href' => array(), 'target' => array())
            ));

            return $text;
        }

        public function get_premium_url() {
            return apply_filters("mh_{$this->pluginAbbrev}_premium_url", '');
        }

        public function has_premium_features() {
            return ( strlen($this->get_premium_url()) > 0 );
        }

        public function get_premium_notice() {
            $text = sprintf(
                /* translators: 1: the plugin's name, 2: the URL of its PRO tab */
                __('You\'re using a limited version of %1$s. For more features and better support, please <a href="%2$s">consider the premium version</a>.', 'woo-bookings-calendar'),
                $this->pluginTitle,
                $this->tab_premium_url()
            );

            $text = wp_kses($text, array(
                'a' => array('href' => array())
            ));

            return $text;
        }

        public function list_premium_features() {
            $readmeFile = plugin_dir_path( $this->pluginBaseFile ) . '/readme.txt';
        
            if ( !file_exists($readmeFile) ) {
                return array();
            }
        
            $readme = file_get_contents($readmeFile);
        
            // Either heading ("Premium version features:" or "**PRO features:**", WBU's), then its bullet lines.
            preg_match('/(?:Premium version features:|\*\*PRO features:\*\*)[ \t]*\R(?:[ \t]*\R)?((?:\*[^\r\n]*\R?)+)/i', $readme, $match);
        
            if ( !empty($match[1]) ) {
                $features = explode("\n", $match[1]);
                return array_filter($features);
            }

            return array();
        }

        public function render_premium_features() {
            foreach ( $this->list_premium_features() as $feature ) {
                $urlDemo = $this->get_feature_youtube_demo($feature);
                ?>
                <li class="mh-feature">
                    <span class="mh-feature-check" aria-hidden="true">&#10003;</span>
                    <span class="mh-feature-name"><?php echo esc_html($this->format_feature_name($feature)); ?></span>
                    <?php if ( !empty($urlDemo) ): ?>
                        <a href="<?php echo esc_url($urlDemo); ?>" class="mh-feature-video" target="_blank" rel="noopener"
                           title="<?php echo esc_attr__('Watch the demonstration video on YouTube', 'woo-bookings-calendar'); ?>">
                            <svg class="mh-yt-icon" viewBox="0 0 28 20" aria-hidden="true"><rect width="28" height="20" rx="5" fill="#fff"/><path d="M11 5.5v9l8-4.5z" fill="#f00"/></svg>
                            <?php echo esc_html__('Watch demo', 'woo-bookings-calendar'); ?>
                        </a>
                    <?php endif; ?>
                </li>
                <?php
            }
        }

        public function format_feature_name($feature) {
            $feature = preg_replace('/^\s*\*\s*/', '', $feature);
            $feature = preg_replace('/\s*\(?\s*\[view demo\].*$/i', '', $feature);   // "… ([view demo](url))" too

            return trim(str_replace('**', '', $feature));
        }

        public function get_feature_youtube_demo($feature) {
            preg_match('/\[view demo\](.*)/', $feature, $fmatch);
    
            if ( !empty($fmatch[1]) ) {
                $urlDemo = trim(str_replace(array('(', ')'), '', $fmatch[1]));
                $urlDemo = filter_var($urlDemo, FILTER_VALIDATE_URL);

                return $urlDemo;
            }

            return null;
        }

        private function parse_field_options($options) {
            if ( is_callable($options) ) {
                return call_user_func($options);
            }

            return $options;
        }

        public function render_buy_tab() {
            // where the click came from, on Gumroad's own report (utm_content)
            $buyUrl = add_query_arg('utm_content', 'get-pro-tab', $this->get_premium_url());
            ?>
            <div class="mh-buy-div">
                <div class="mh-buy-head">
                    <h1 class="mh-buy-title"><?php echo esc_html($this->pluginTitle); ?> <span class="mh-pro-badge">PRO</span></h1>
                    <a class="button button-primary mh-buy-cta" href="<?php echo esc_url($buyUrl); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html__('Buy on Gumroad', 'woo-bookings-calendar'); ?> &rarr;
                    </a>
                </div>
                <p class="wbc-buy-terms">
                    <?php // the terms of mhtec.org and Gumroad: one payment, a year of updates, the refund ?>
                    <strong><?php echo esc_html__('$35 one-time', 'woo-bookings-calendar'); ?></strong>
                    · <?php echo esc_html__('1 year of updates and priority support', 'woo-bookings-calendar'); ?>
                    · <?php echo esc_html__('7-day money-back guarantee', 'woo-bookings-calendar'); ?>
                    · <?php echo esc_html__('rated 4.7 out of 5 by its buyers on Gumroad', 'woo-bookings-calendar'); ?>
                </p>
                <h3 class="mh-buy-subtitle"><?php echo esc_html__('Features included in PRO version', 'woo-bookings-calendar'); ?></h3>
                <ul class="mh-premium-features">
                    <?php $this->render_premium_features(); ?>
                </ul>
                <p class="mh-buy-footer">
                    <a class="button button-primary button-hero mh-buy-cta" href="<?php echo esc_url($buyUrl); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html__('Buy on Gumroad', 'woo-bookings-calendar'); ?> &rarr;
                    </a>
                </p>
            </div>
            <?php
        }
        
        /** A Premium feature in the free plugin's settings: a switch that cannot be turned on, and a PRO badge to the Get PRO tab. */
        public function pro_locked($name, $label) {
            ?>
            <label class="mh-check wbc-pro-locked">
                <input type="checkbox" disabled="disabled" class="mh-switch" />
                <span><?php echo esc_html($label); ?></span>
                <a href="<?php echo esc_url($this->tab_premium_url()); ?>" class="wbc-pro-badge" title="<?php esc_attr_e('A Premium feature — see what the Premium version adds', 'woo-bookings-calendar'); ?>">PRO</a>
            </label>
            <?php
        }

        public function checkbox($name, $label, $class = null) {
            $value = $this->get_option($name);
            
            ?>
            <input type="hidden" name="<?php echo esc_attr($name) ?>" value="0" />
            <label class="mh-check">
                <input type="checkbox"
                       <?php if ( $value === 'yes' ): ?>checked<?php endif; ?>
                       class="mh-switch <?php echo esc_attr($class) ?>"
                       name="<?php echo esc_attr($name) ?>">
                <span><?php echo esc_html($label); ?></span>
            </label>
            <?php
        }
        
        public function text($name, $label, $size = null) {
            $value = $this->get_option($name);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <input type="text"
                    value="<?php echo esc_attr($value); ?>"
                    size="<?php echo esc_attr($size); ?>"
                    name="<?php echo esc_attr($name); ?>">
            <?php
        }
        
        public function number($name, $label, $min, $max) {
            $value = $this->get_option($name);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <input type="number"
                    value="<?php echo esc_attr($value); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    min="<?php echo esc_attr($min); ?>"
                    max="<?php echo esc_attr($max); ?>">
            <?php
        }
        
        public function color($name, $label) {
            $value = $this->get_option($name);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <input type="color"
                    value="<?php echo esc_attr($value); ?>"
                    name="<?php echo esc_attr($name); ?>">
            <?php
        }

        public function date($name, $label) {
            $value = $this->get_option($name);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <input type="date"
                    value="<?php echo esc_attr($value); ?>"
                    name="<?php echo esc_attr($name); ?>">
            <?php
        }

        public function select($name, $label, $options) {
            $value = $this->get_option($name);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <select name="<?php echo esc_attr($name) ?>">
                <?php foreach ( (array) $options as $optVal => $optLabel ): ?>
                    <option <?php if ( $value == $optVal ): ?>selected<?php endif; ?>
                            value="<?php echo esc_attr($optVal) ?>"><?php echo esc_html($optLabel); ?></option>
                <?php endforeach; ?>
            </select>
            <?php
        }

        public function multiselect($name, $label, $options) {
            $values = (array) $this->get_option($name, array());
            $options = $this->parse_field_options($options);
            
            ?>
            <span class="mh-label"><?php echo esc_html($label); ?></span>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value=""/>
            <select multiple="multiple" name="<?php echo esc_attr($name); ?>[]">
                <?php
                foreach ($options as $key => $optLabel ) { ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected( in_array( $key, $values ) ); ?> >
                        <?php echo esc_html($optLabel); ?>
                    </option>
                <?php } //endforeach ?>
            </select>
            <?php
        }

        function multicheckbox($name, $label, $options ) {
            $values = (array) $this->get_option($name, array());

            ?>
            <span class="mh-label"><?php echo esc_html( $label ); ?></span>
            <span class="mh-chips">
            <?php foreach ( $options as $key => $value ): ?>
                <label class="mh-chip"><input
                            name="<?php echo esc_attr($name); ?>[]"
                            value="<?php echo esc_attr( $key ); ?>"
                            <?php if ( in_array( $key, $values ) ): ?>checked="checked"<?php endif; ?>
                            type="checkbox"/><?php echo esc_html( $value ); ?></label>
            <?php endforeach; ?>
            </span>
            <?php
        }
    }
}
