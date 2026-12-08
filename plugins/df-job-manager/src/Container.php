<?php
namespace DF_JOB_MANAGER;

use Pimple\Container as PimpleContainer;

/**
 * DI Container.
 */
class Container extends PimpleContainer
{
    public static $instance;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->initObjects();
    }

    public static function getInstance()
    {
        if (is_null(self::$instance)) {
            self::$instance = new Container();
        }

        return self::$instance;
    }

    /**
     * Define dependancies.
     */
    public function initObjects()
    {
        $this['seo'] = function ($container) {
            return new SEO($container);
        };

        $this['custom_posts'] = function ($container) {
            return new CustomPosts($container);
        };

        $this['activation'] = function ($container) {
            return new Activation($container);
        };

        $this['shortcodes'] = function ($container) {
            return new Shortcodes($container);
        };

        $this['shortcake'] = function ($container) {
            return new Shortcake($container);
        };

        $this['api'] = function ($container) {
            return new API($container);
        };

        $this['admin'] = function ($container) {
            return new Admin($container);
        };

        $this['menu'] = function ($container) {
            return new Menu($container);
        };

        $this['plugins'] = function ($container) {
            return new Plugins($container);
        };

        $this['themes'] = function ($container) {
            return new Themes($container);
        };

        $this['cmb2'] = function ($container) {
            return new CMB2($container);
        };

        $this['settings'] = function ($container) {
            return new Settings($container);
        };

        $this['template'] = function ($container) {
            return new Template($container);
        };

        $this['job'] = function ($container) {
            return new Job($container);
        };

        $this['static_setting'] = function ($container) {
            return new StaticSetting($container);
        };

        $this['location_filter'] = function ($container) {
            return new LocationFilter($container);
        };

        $this['job_application'] = function ($container) {
            return new JobApplication($container);
        };

        $this['gf'] = function ($container) {
            return new GravityForm($container);
        };
    }

    /**
     * Start the plugin
     */
    public function run()
    {
        $this['job_filters'] = [];
        include_once $this['plugin_dir'] . '/libraries/TGM-Plugin-Activation-2.6.1/class-tgm-plugin-activation.php';
        add_action('tgmpa_register', [$this['plugins'], 'register_required_plugins']);

        add_action('cmb2_admin_init', [$this['cmb2'], 'cmb2_admin_init']);
        add_action('cmb2_admin_init', [$this['settings'], 'register_main_options_metabox']);

        // register custom posts
        $this['custom_posts']->register();

        add_action('register_shortcode_ui', [$this['shortcake'], 'register_shortcode_ui']);

        // register your shortcodes.
        add_shortcode('df-job', [$this['shortcodes'], 'df_job']);
        add_shortcode('df-jobs', [$this['shortcodes'], 'df_jobs']);
        add_shortcode('df-appointment-gf', [$this['shortcodes'], 'appointment_gf']);

        add_action('plugins_loaded', [$this['themes'], 'checkDependancies']);

        add_action('wp_footer', [$this['seo'], 'injectStructuredData']);

        add_action('df_jobs_organization_setting_fields', [$this['static_setting'], 'organization_fields'], 10, 2);
        add_action('df_jobs_locations_setting_fields', [$this['static_setting'], 'locations_fields'], 10, 2);

        add_filter('df_jobs_organization_data_sources', [$this['static_setting'], 'organization_data_source'], 10, 1);
        add_filter('df_jobs_locations_data_sources', [$this['static_setting'], 'location_data_source'], 10, 1);
        add_filter('df_jobs_form_data_sources', [$this['static_setting'], 'form_data_source'], 10, 1);

        add_filter('df_jobs_get_job_location', [$this['job'], 'get_job_location'], 11, 3);
        add_filter('df_jobs_get_job_location', [$this['static_setting'], 'get_job_location'], 10, 3);
        add_filter('df_jobs_get_job_organization', [$this['static_setting'], 'get_job_organization'], 10, 4);

        // template
        add_filter('template_include', [$this['template'], 'template_include']);

        add_action(
            'init', function () {
                if (!wp_next_scheduled('compute_job_application_count')) {
                    wp_schedule_event(time(), 'hourly', 'compute_job_application_count');
                }
            }
        );

        add_action('compute_job_application_count', [$this['gf'], 'compute_job_application_count']);
        $this['gf']->setup_application_count_column();

        // post save hook.
        add_action('save_post', [$this['custom_posts'], 'df_job_save_post_callback']);

        if ($this['plugins']->is_active('cmb2/init.php')) {
            include_once $this['plugin_dir'] . '/libraries/cmb2-conditionals-1.0.4/cmb2-conditionals.php';
        }

    }
}
