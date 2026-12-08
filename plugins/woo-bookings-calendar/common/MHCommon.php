<?php
defined('ABSPATH') || exit;

if ( !class_exists('WBC_MHCommon') ) {
    class WBC_MHCommon {
        const PREMIUM_ADV_NOTICE = 'premium_advertising';
        const LICENSE_CODE_EMPTY_NOTICE = 'license_empty';
        const REVIEW_NOTICE = 'review_request';

        /** Days after the plugin is first seen before it asks for a review on WordPress.org. */
        const REVIEW_AFTER_DAYS = 14;

        private $pluginAbbrev;
        private $pluginAlias;
        private $pluginTitle;
        private $pluginBaseFile;
        private $noticeObj;
        private $settingsObj;
        private static $instance;

        private function __construct($pluginAlias,
                                     $pluginTitle,
                                     $pluginBaseFile,
                                     $pluginAbbrev) {

            $this->pluginAlias = $pluginAlias;
            $this->pluginTitle = $pluginTitle;
            $this->pluginBaseFile = $pluginBaseFile;
            $this->pluginAbbrev = $pluginAbbrev;
        }

        public function getPluginAlias() {
            return $this->pluginAlias;
        }

        public function getPluginAbbrev() {
            return $this->pluginAbbrev;
        }

        public function getPluginBaseFile() {
            return $this->pluginBaseFile;
        }

        public function getPluginTitle() {
            if ( $this->isPremiumVersion() ) {
                return $this->pluginTitle . ' PRO';
            }

            return $this->pluginTitle;
        }

        public function isPremiumVersion() {
            return apply_filters("mh_{$this->pluginAbbrev}_is_premium", false);
        }

        /**
         * @return WBC_MHNotice
         */
        public function getNotice() {
            if ( empty($this->noticeObj) ) {
                include_once( dirname(__FILE__) . '/MHNotice.php' );
                $this->noticeObj = new WBC_MHNotice($this);
            }

            return $this->noticeObj;
        }

        /**
         * @return WBC_MHCommon
         */
        public static function getInstance() {
            return self::$instance;
        }

        /**
         * @return WBC_MHSettings
         */
        public static function getSettings() {
            return self::getInstance()->settingsObj;
        }

        /**
         * Initialize all hooks and filters calls for settings, upgrader and support
         * @version 2
         */
        public static function initializeV2($pluginAlias,
                                            $pluginAbbrev,
                                            $pluginBaseFile,
                                            $pluginTitle) {

            $common = self::$instance = new self($pluginAlias, $pluginTitle, $pluginBaseFile, $pluginAbbrev);

            include_once( dirname(__FILE__) . '/MHSettings.php' );
            $settings = $common->settingsObj = new WBC_MHSettings($pluginAlias, $pluginAbbrev, $pluginTitle, $pluginBaseFile, $common);

            $noticeObject = $common->getNotice();

            if ( $common->isPremiumVersion() ) {
                if ( file_exists(dirname(__FILE__) . '/MHSupport.php') ) {
                    include_once( dirname(__FILE__) . '/MHSupport.php' );
                    new WBC_MHSupport($pluginAlias, $pluginTitle, $pluginBaseFile, $pluginAbbrev);
    
                    include_once( dirname(__FILE__) . '/MHUpgrader.php' );
                    new WBC_MHUpgrader($pluginAlias, $pluginBaseFile, $pluginTitle, $pluginAbbrev, $noticeObject);
                }
            }
            else if ( $settings->has_premium_features() ) {
                // on the plugin's own settings page, back 90 days after it is dismissed (1.2.0: on
                // the plugins page, and gone for good once dismissed — years ago on most sites)
                $text = $settings->get_premium_notice();
                $noticeObject->addNotice(self::PREMIUM_ADV_NOTICE, 'success', $text, 90, 'plugin_page');
            }

            // a review on WordPress.org, asked once on the plugin's own page, two weeks after
            // the plugin is first seen (dismissed: never again)
            if ( !$common->isPremiumVersion() ) {
                $since = (int) get_option($pluginAbbrev . '_installed_at', 0);
                if ( $since <= 0 ) {
                    $since = time();
                    add_option($pluginAbbrev . '_installed_at', $since, '', false);
                }
                $noticeObject->addNotice(self::REVIEW_NOTICE, 'info', $settings->get_rate_recommendation(), 0, 'plugin_page', $since + self::REVIEW_AFTER_DAYS * DAY_IN_SECONDS);
            }
        }
    }
}
