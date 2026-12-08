<?php
defined('ABSPATH') || exit;

if ( !class_exists('WBC_MHNotice') ) {
    class WBC_MHNotice {
        /**
         * @var WBC_MHCommon
         */
        private $common;

        /**
         * @var array
         */
        private $tempNotices = array();

        public function __construct($common) {
            $this->common = $common;

            $pluginAlias = $common->getPluginAlias();

            add_action('admin_notices', array($this, 'checkNotices'));

            if ( !empty($_GET['MHCommonDismiss']) && !empty($_GET['alias']) && ( sanitize_text_field(wp_unslash($_GET['MHCommonDismiss'])) === $pluginAlias ) ) {
                $alias = sanitize_text_field(wp_unslash($_GET['alias']));

                if ( current_user_can('manage_options')
                     && isset($_GET['_wpnonce'])
                     && wp_verify_nonce( sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'mh_dismiss_' . $pluginAlias . '_' . $alias ) ) {

                    $this->dismissNotice( $alias );
                    // back to the page the notice was on (the plugins page, or the plugin's own)
                    wp_safe_redirect( esc_url_raw( remove_query_arg( array('MHCommonDismiss', 'alias', '_wpnonce') ) ) );
                    exit;
                }
            }
        }

        /**
         * Where a notice shows: 'plugins' — the plugins page (as every notice did until 1.2.0) —
         * or 'plugin_page' — the plugin's own settings page, not its Get PRO tab (the Premium
         * notice and the review request, since 1.2.0).
         */
        private function currentPlace() {
            global $pagenow;

            if ( $pagenow === 'plugins.php' ) {
                return 'plugins';
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which admin page this is
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which settings tab this is
            $tab = isset($_GET['tab']) ? sanitize_file_name(wp_unslash($_GET['tab'])) : '';
            $slug = apply_filters('mh_' . $this->common->getPluginAbbrev() . '_menu_slug', $this->common->getPluginAlias());

            return ( $pagenow === 'admin.php' && $page === $slug && $tab !== 'tab-buy.php' ) ? 'plugin_page' : '';
        }

        public function checkNotices(){
            $place = $this->currentPlace();

            if ( $place === '' ) {
                return;
            }

            $notices = $this->readNotices();
            $pluginAlias = $this->common->getPluginAlias();
            $isPremium = $this->common->isPremiumVersion();

            foreach ( $notices as $alias => $notice ) {
                $trAlias = $this->transactionAlias($alias);
                $dismissDays = !empty($notice['dismissDays']) ? $notice['dismissDays'] : null;
                $where = !empty($notice['where']) ? $notice['where'] : 'plugins';

                if ( $where !== $place || ( !empty($notice['showAfter']) && time() < (int) $notice['showAfter'] ) ) {
                    continue;
                }

                // ignore dismissed notices
                if ( !empty(get_transient($trAlias)) ) {
                    continue;
                }
                else if ( $dismissDays == 0 && !empty(get_option($trAlias)) ) {
                    continue;
                }
                
                // custom hook to prevent display notices
                if ( !apply_filters($this->common->getPluginAbbrev() . '_' . $alias, true) ) {
                    continue;
                }

                // ignore undesired notices
                if ( $isPremium && ( $alias == WBC_MHCommon::PREMIUM_ADV_NOTICE ) ) {
                    continue;
                }

                if ( !$isPremium && ( $alias == WBC_MHCommon::LICENSE_CODE_EMPTY_NOTICE ) ) {
                    continue;
                }

                $dismissUrl = add_query_arg( array('MHCommonDismiss' => $pluginAlias, 'alias' => $alias) );
                $dismissUrl = wp_nonce_url( $dismissUrl, 'mh_dismiss_' . $pluginAlias . '_' . $alias );

                if ( $dismissDays > 0 ) {
                    /* translators: %d: number of days */
                    $dismissLink = sprintf('<a href="%s">%s</a>', esc_url($dismissUrl), sprintf( esc_html__('Dismiss for %d days', 'woo-bookings-calendar'), (int) $dismissDays ));
                }
                else if ( $dismissDays == 0 ) {
                    $dismissLink = sprintf('<a href="%s">%s</a>', esc_url($dismissUrl), esc_html__('Dismiss this notice', 'woo-bookings-calendar'));
                }
                else {
                    $dismissLink = '';
                }

                $pluginTitle = $this->common->getPluginTitle();
                $type = !empty($notice['type']) ? $notice['type'] : '';
                $message = !empty($notice['message']) ? $notice['message'] : '';

                if ( empty($message) ) {
                    continue;
                }

                echo '<div class="notice notice-'.esc_attr($type).'">
                        <strong>'.esc_html($pluginTitle).'</strong>
                        <p>
                            '.wp_kses_post($message).'
                        </p>
                        <p style="text-align: right; margin-top: -10px;">
                            '.wp_kses_post($dismissLink).'
                        </p>
                    </div>';
            }
        }

        /**
         * @param string $where     'plugins' (the plugins page) or 'plugin_page' (the plugin's own settings page)
         * @param int    $showAfter a Unix time before which the notice is not shown (0: at once)
         */
        public function addNotice($alias, $type, $message, $dismissDays, $where = 'plugins', $showAfter = 0) {

            $notices = $this->readNotices();
            $notice = array(
                'message' => $message,
                'type' => $type,
                'dismissDays' => $dismissDays,
                'where' => $where,
                'showAfter' => (int) $showAfter,
            );

            // stored once: this runs on every request
            if ( !isset($notices[$alias]) || $notices[$alias] !== $notice ) {
                $notices[$alias] = $notice;
                $this->storeNotices($notices);
            }
        }

        public function removeNotice($alias) {
            $notices = $this->readNotices();
            
            if ( !empty($notices[$alias]) ) {
                unset($notices[$alias]);
                $this->storeNotices($notices);
            }

            delete_transient($this->transactionAlias($alias));
        }

        public function addTempNotice($type, $message) {
            $hash = md5($type.$message);
            $this->tempNotices[$hash] = array(
                'message' => $message,
                'type' => $type,
                'dismissDays' => -1,
            );
        }


        private function dismissNotice($alias) {
            $notices = $this->readNotices();

            if ( !empty($notices[$alias])) {
                $dismissDays = $notices[$alias]['dismissDays'];
                $trAlias = $this->transactionAlias($alias);

                if ( $dismissDays > 0 ) {
                    $expiration = ( $dismissDays * DAY_IN_SECONDS );
                    set_transient($trAlias, 'x', $expiration);
                }
                else {
                    update_option($trAlias, 'y');
                }
            }
        }

        private function transactionAlias($alias) {
            $pluginAbbrev = $this->common->getPluginAbbrev();
            return $pluginAbbrev . '_notice_' . $alias;
        }

        private function storeNotices($notices) {
            $pluginAbbrev = $this->common->getPluginAbbrev();
            return update_option($pluginAbbrev . '_notices', $notices);
        }

        private function readNotices() {
            $pluginAbbrev = $this->common->getPluginAbbrev();

            $notices = (array) get_option($pluginAbbrev . '_notices', array());
            $notices += (array) $this->tempNotices;

            return $notices;
        }
    }
}
