<?php

namespace Pinecast {

    /**
     * Class Pinecast
     */
    class Pinecast {

        /** @var string Plugin version */
        public $version = '2.4.0';

        /** @var string Main plugin file */
        public $file = PINECAST_FILE;

        /** @var \Pinecast\Admin\Admin Admin instance */
        public $admin = null;

        /** @var Pinecast Main plugin instance */
        private static $instance;


        /**
         * Constructor.
         *
         * @since 1.0.0
         */
        public function __construct() {
        }


        /**
         * Instance.
         *
         * An global instance of the class. Used to retrieve the instance
         * to use on other files/plugins/themes.
         *
         * @since 1.0.0
         * @return  object Instance of the class.
         */
        public static  function instance() {
            if (is_null(self::$instance)) {
                self::$instance = new self();
            }

            return self::$instance;
        }


        /**
         * Initialize plugin parts.
         *
         * @since 1.0.0
         */
        public function init() {
            // Load textdomain
            $this->load_textdomain();

            // Allow <details>/<summary> in post content on WordPress versions
            // where kses does not yet allow them, so collapsed transcripts
            // survive syncing without an authenticated user.
            add_filter('wp_kses_allowed_html', array($this, 'filter_kses_allowed_html'), 10, 2);

            // Admin
            if (is_admin()) {
                $this->admin = new \Pinecast\Admin\Admin();
                $this->admin->init();
            }
        }


        /**
         * Add <details> and <summary> to the tags allowed in post content.
         *
         * @param array $tags Allowed tags, attributes, and/or entities.
         * @param string $context Context name.
         * @return array Filtered tags.
         */
        public function filter_kses_allowed_html($tags, $context) {
            if ($context === 'post' && is_array($tags)) {
                if (!isset($tags['details'])) {
                    $tags['details'] = array('open' => true);
                }
                if (!isset($tags['summary'])) {
                    $tags['summary'] = array();
                }
            }

            return $tags;
        }


        /**
         * Textdomain.
         *
         * Load the textdomain based on WP language.
         *
         * @since 1.0.0
         */
        public function load_textdomain() {
            load_plugin_textdomain('pinecast', false, basename(dirname(__FILE__)) . '/languages');
        }
    }
}

namespace {

    /**
     * The main function responsible for returning the Pinecast object.
     *
     * Use this function like you would a global variable, except without needing to declare the global.
     *
     * Example: <?php Pinecast()->method_name(); ?>
     *
     * @since 1.0.0
     *
     * @return \Pinecast\Pinecast Return the singleton Pinecast object.
     */
    function Pinecast() {
        return \Pinecast\Pinecast::instance();
    }
    Pinecast()->init();
}
