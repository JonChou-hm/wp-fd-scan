<?php
namespace Getresponse\WordPress;

/**
 * Class GetResponse
 * @package Getresponse\WordPress
 */
class GetResponse {

    const TRACKING_CODE_REGEXP = '/(https:\/\/(.*)\/ga\.js)/';

    /** @var bool */
    public $enable_log = true;
    /** @var string */
    public $plugin_name;
    /** @var string */
    public $plugin_dir;
    /** @var string  */
    public $basename;
    /** @var string */
    public $traceroute_host = 'api.getresponse.com';
    /** @var string  */
    public $contact_form_url = "https://app.getresponse.com/feedback.html?devzone=yes&lang=en";
    /** @var string */
    public $log_path = '';
    /** @var Settings */
    public $settings = null;
    /** @var FlashMessages */
    private $flashMessages;
    /** @var string  */
    public $settings_page = 'gr-integration.php';
    /** @var BuddyPress */
    public $buddypress = null;
    /** @var DbHandler  */
    public $db = null;
    /** @var DbValidator */
    public $db_validator = null;
    /** @var GrWidget  */
    public $int_widget = null;
    /** @var null  */
    public $asset_path = null;
    /** @var ContactForm7 */
    public $contactForm7 = null;
    /** @var NinjaForms */
    public $ninjaForms = null;
    /** @var CoreAdmin */
    public $gr_core_admin = null;

    /**
     * Get instance of GetResponse class.
     * @return GetResponse
     */
    public static function instance() {

        static $instance;

        if ( null === $instance ) {
            $instance = new GetResponse();
            $instance->setup_globals();
            $instance->setup_actions();

            $instance->ninjaForms = new NinjaForms();
            $instance->contactForm7 = new ContactForm7();
            $instance->gr_core_admin = new CoreAdmin();
            $instance->buddypress = new BuddyPress();
            $instance->db = new DbHandler();
            $instance->db_validator = new DbValidator();
            $instance->settings = new Settings();
            $instance->flashMessages = new FlashMessages();
        }

        return $instance;
    }

    /**
     * Setup environment globals variables.
     */
    private function setup_globals() {

        $this->plugin_dir = plugin_dir_path( __FILE__ );

        $this->basename    = basename( $this->plugin_dir ) . '/gr-loader.php';
        $this->plugin_name = 'GetResponse';
        $this->log_path    = $this->plugin_dir . 'log.txt';

        $url              = untrailingslashit( plugins_url( '/', __FILE__ ) );
        $this->asset_path = $url . '/gr-assets';
    }

    /**
     * Setup actions.
     *
     * There is only actions required in the whole plugin (admin + front site).
     */
    private function setup_actions() {
        add_action('wp', array( &$this, 'gr_lpc' ), 1 );
        add_action( 'plugins_loaded', array( &$this, 'gr_langs' ) );
        add_shortcode( 'grwebform', array( &$this, 'show_webform_short_code' ) );
        add_action( 'wp_head', array( &$this, 'add_tracking_code' ) );
        add_action( 'wp_footer', array( &$this, 'tracking_code_set_user_id' ) );
        add_filter( 'comment_form_defaults', array( &$this, 'gr_add_comment_checkbox_logged_out'));
        add_filter( 'comment_form_logged_in', array( &$this, 'gr_add_comment_checkbox_logged_in'));

        if (5 <= (int)get_bloginfo( 'version' )) {
            add_action('init', array(&$this, 'gr_block_post_form_register_block'));
            add_action('wp_ajax_gr_get_forms', array(&$this, 'gr_ajax_forms_list'));
        }

        add_action( 'load-index.php', function() {
            add_action(
                'admin_notices',
                function () {
                    $class   = 'notice notice-error';
                    $message = __( 'The GetResponse for WordPress plugin you\'re using will deprecate in the coming months. It will no longer be developed because we\'ve created an improved solution for our WordPress and WooCommerce users. The updated integration offers faster imports and processing of vast quantities of data without slowing down your site, to name just a few. <a href="https://www.getresponse.com/help/how-to-integrate-wordpress-with-getresponse.html" target="_blank">Learn more about the updated integration to make the switch</a>' );
                    printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ),  $message  );
                });
            });

    }

    function gr_ajax_forms_list() {
        $forms = array();
        $service = new WebformService(ApiFactory::create_api());
        $new_forms = $service->get_new_forms();
        $old_forms = $service->get_old_forms();

        foreach ($new_forms as $form) {
            if (!in_array($form['status'], array('published', 'enabled'))) {
                continue;
            }
            $forms[] = array('label' => $form['name'], 'value' => $form['scriptUrl']);
        }

        foreach ($old_forms as $form) {
            if (!in_array($form['status'], array('published', 'enabled'))) {
                continue;
            }
            $forms[] = array('label' => $form['name'], 'value' => $form['scriptUrl']);
        }

        wp_send_json_success($forms);
        wp_die();
    }

    function gr_block_post_form_register_block() {
        if (false === $this->is_connected_to_getresponse()) {
            return;
        }

        wp_register_script(
            'getresponse-block-forms',
            gr()->asset_path . '/js/gutenberg-block.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-data', 'jquery' )
        );
        register_block_type( 'getresponse/block-forms', array(
            'editor_script' => 'getresponse-block-forms',
        ) );
    }

    function gr_add_comment_checkbox_logged_out( $default ) {
        $default['fields']['gr_comment_checkbox'] = $this->gr_add_comment_checkbox();
        return $default;
    }

    function gr_add_comment_checkbox() {
        if ( null === gr_get_option( 'api_key' ) || 1 !== (int) gr_get_option( 'comment_checkout_enabled' ) ) {
            return '';
        }

        $checked = gr_get_option( 'comment_checked' );
        return '
            <p class="gr_comment_checkbox_handler">
                <input class="GR_checkbox"
                       value="1"
                       id="gr_comment_checkbox"
                       type="checkbox"
                       name="gr_comment_checkbox"
                       ' . ($checked ? 'checked="checked"' : '') .' />
                '. gr_get_option( 'comment_checkout_label' ) . '
            </p>';
    }

    function gr_add_comment_checkbox_logged_in( $default ) {
        $default .= $this->gr_add_comment_checkbox();
        return $default;
    }

    public function add_tracking_code() {
        $api = ApiFactory::create_api();

        if ($api === null) {
            return;
        }

        $service = new TrackingCodeService( $api );

        if ( ! $service->get_status() ) {
            return;
        }

        $tracking_code = $service->get_tracking_code();

        if ( isset( $tracking_code['snippet'] ) ) {

            preg_match(self::TRACKING_CODE_REGEXP, $tracking_code['snippet'], $matches);

            if (empty($matches)) {
                return;
            }

            wp_register_script('getresponse-tracking-code', '');
            wp_enqueue_script('getresponse-tracking-code');

            wp_add_inline_script(
                'getresponse-tracking-code',
                "(function(m, o, n, t, e, r, _){
                      m['__GetResponseAnalyticsObject'] = e;m[e] = m[e] || function() {(m[e].q = m[e].q || []).push(arguments)};
                      r = o.createElement(n);_ = o.getElementsByTagName(n)[0];r.async = 1;r.src = t;r.setAttribute('crossorigin', 'use-credentials');_.parentNode .insertBefore(r, _);
                  })(window, document, 'script', '" . esc_url($matches[0]) . "', 'GrTracking');
            
                   GrTracking('setDomain', 'auto');
                   GrTracking('push');");
        }
    }

    public function tracking_code_set_user_id() {

        $api = ApiFactory::create_api();

        if ($api === null) {
            return;
        }

        $service       = new TrackingCodeService( $api );
        $tracking_code = $service->get_tracking_code();

        if ( empty( $tracking_code ) ) {
            return;
        }

        $user = wp_get_current_user();

        if ( ! empty( $user->user_email ) ) {

            wp_register_script('getresponse-tracking-code-event', '');
            wp_enqueue_script('getresponse-tracking-code-event');

            wp_add_inline_script(
                'getresponse-tracking-code-event',
                'if(window.addEventListener){
				  window.addEventListener("load", function() { gaSetUserId("' . $user->user_email . '"); })
				}else{
				  window.attachEvent("onload", function() { gaSetUserId("' . $user->user_email . '"); } )
				}');
        }
    }

    /**
     * Show WebFrom short code.
     * @param array $atts.
     * @return string
     */
    public function show_webform_short_code( $atts ) {

        $params = shortcode_atts( array(
            'url'           => 'null',
            'css'           => 'on',
            'center'        => 'off',
            'center_margin' => '200',
            'variant'       => ''
        ), $atts );

        $div_start = $div_end = '';
        if ( $params['center'] === 'on' ) {
            $width = is_numeric($params['center_margin']) ? sprintf('width: %spx;', $params['center_margin']) : '';

            $div_start = '<div style="margin-left: auto; margin-right: auto; ' . $width . '">';
            $div_end   = '</div>';
        }

        $css = ( $params['css'] === "off" ) ? htmlspecialchars( "&css=1" ) : "";

        $variant_maps      = array( 'A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'F' => 5, 'G' => 6, 'H' => 7 );
        $params['variant'] = strtoupper( $params['variant'] );
        $variant           = (array_key_exists($params['variant'], $variant_maps)) ? htmlspecialchars( "&v=" . $variant_maps[ $params['variant'] ] ) : "";

        $params['url'] = $this->replace_https_to_http_if_ssl_on( $params['url'] );

        $service = new WebformService(ApiFactory::create_api());

        $oldForms = $service->get_old_forms();
        $newForms = $service->get_new_forms();
        $forms = array_merge($oldForms, $newForms);

        foreach ($forms as $form) {
            $grFormUrlParts = $this->parseFormUrl($form['scriptUrl']);
            $userFormUrlParts = $this->parseFormUrl($params['url']);

            if ($this->checkFormCompatibility($grFormUrlParts, $userFormUrlParts)) {
                return $div_start . '<script type="text/javascript" src="' . esc_url($params['url']) . $css . $variant . '"></script>' . $div_end;
            }
        }

        return '';
    }

    public function parseFormUrl($url) {
        return parse_url($url);
    }

    public function parseQueryParams($url) {
        $queryParams = [];
        parse_str($url['query'], $queryParams);
        return $queryParams;
    }

    public function validateWebformId($webformId) {
        return preg_match('/^[a-zA-Z0-9]/', $webformId);
    }

    public function checkFormCompatibility($grFormUrlParts, $userFormUrlParts) {
        if ($grFormUrlParts['host'] === $userFormUrlParts['host'] &&
            $grFormUrlParts['path'] === $userFormUrlParts['path']) {

            $grFormParams = $this->parseQueryParams($grFormUrlParts);
            $userFormParams = $this->parseQueryParams($userFormUrlParts);

            if ($grFormParams['u'] === $userFormParams['u']) {
                if (isset($userFormParams['webforms_id']) && $this->validateWebformId($userFormParams['webforms_id'])) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Replace https prefix in url if ssl is off
     *
     * @param $url
     *
     * @return mixed
     */
    public function replace_https_to_http_if_ssl_on( $url ) {
        return ( ! empty( $url ) && ! is_ssl() && strpos( $url, 'https' ) === 0 ) ? str_replace( 'https', 'http',
            $url ) : $url;
    }

    /**
     * Check, if file exists.
     *
     * * @param $template string template file source.
     *
     * @return bool
     */
    public function locate_template( $template ) {

        $path = $this->plugin_dir . 'gr-templates/' . $template;

        if ( is_file( $path ) && file_exists( $path ) ) {
            return true;
        }

        return false;
    }

    /**
     * Log data to file.
     *
     * * @param $data
     *
     */
    public function log( $data ) {

        if ( false === $this->enable_log ) {
            return;
        }

        if ( false === is_file( gr()->log_path ) ) {
            return;
        }

        if ( $fh = fopen( gr()->log_path, 'w' ) ) {

            if ( null === $data ) {
                $message = "\n";
            } else {
                $message = "\n" . date( 'Y-m-d H:i:s' ) . ' ' . (string) $data;
            }

            fwrite( $fh, $message, 1024 );
            fclose( $fh );
        }
    }

    /**
     * Load template file.
     *
     * @param string $template template file source.
     * @param array $params array of variables.
     */
    public function load_template( $template, $params = array() ) {
        $path = $this->plugin_dir . 'gr-templates/' . $template;

        if ( false === empty( $params ) ) {
            extract( $params, EXTR_OVERWRITE );
        }

        require( $path );
    }

    /**
     * @param string $message
     */
    public function add_error_message($message)
    {
        $this->flashMessages->addErrorMessage($message);
    }

    /**
     * @return array
     */
    public function getErrorMessages()
    {
        return $this->flashMessages->getErrorMessages();
    }

    /**
     * @param string $message
     */
    function add_success_message($message)
    {
        $this->flashMessages->addSuccessMessage($message);
    }

    /**
     * @return array
     */
    public function getSuccessMessages()
    {
        return $this->flashMessages->getSuccessMessages();
    }

    /**
     * Check requirements.
     *
     */
    public function check_requirements() {

        if ( false === $this->valid_curl_extension() ) {
            return false;
        }

        return true;
    }

    /**
     * Check, if curl extension is available.
     */
    public function valid_curl_extension() {
        if ( extension_loaded( 'curl' ) && is_callable( 'curl_init' ) ) {
            return true;
        }

        return false;
    }

    /**
     * @return bool
     */
    public function is_connected_to_getresponse() {
        $api_key = gr_get_option( 'api_key' );

        if ( empty( $api_key ) ) {
            return false;
        }

        return true;
    }

    public function is_active_woocommerce_checkout() {
        return (bool) get_option( 'woocommerce_checkout_on' );
    }

    public function disconnect_integration() {

        foreach ( wp_load_alloptions() as $option => $value ) {
            if ( strpos( $option, 'gr_' ) === 0 ) {
                delete_option( $option );
            }
        }

        delete_option('widget_getresponse-widget');
        wp_cache_flush();

    }

    /**
     * Check, if plugin is active.
     */
    public function is_woocommerce_plugin_active() {

        $plugins = apply_filters( 'active_plugins', get_option( 'active_plugins' ) );

        foreach ($plugins as $plugin) {
            if( preg_match('/woocommerce\.php/', $plugin)) {
                return true;
            }
        }

        return false;
    }

    public function gr_langs()
    {

    }

    public function gr_lpc()
    {
        $service = new LandingPageService(ApiFactory::create_api());

        if (false === $this->is_connected_to_getresponse()) {
            return;
        }

        $slug = $this->gr_get_clean_url();
        $url = explode( '?', $slug );
        $page = $service->get_page_by_slug( $url[0] );

        if ( empty( $page ) ) {
            return;
        }

        if (isset($url[1])) {
            $page['url'] .= '?' . $url[1];
        }

        if ( !empty( $page ) && $page['status'] === '1') {
            $this->display_iframe( $page['title'], $page['url'] );
        }
    }

    /**
     * @return string
     */
    function gr_get_clean_url() {
        $url = trim( esc_url_raw( add_query_arg( array() ) ), '/' );
        $home = trim( parse_url( home_url(), PHP_URL_PATH ), '/' );

        if ( $home && strpos( $url, $home ) === 0 ) {
            $url = trim( substr( $url, strlen( $home ) ), '/' );
        }

        return urldecode($url);
    }

    /**
     * @return string
     */
    public function get_actual_path()
    {
        return trim(
            strtr (
                home_url( add_query_arg( null, null ) ),
                array( home_url() => '' )
            ),
            '/ '
        );
    }

    /**
     * @param string $title
     * @param string $url
     */
    public function display_iframe($title, $url )
    {
        http_response_code(200);
        ob_start();
        // here we need to display all html page content directly
        echo '<html><title>' . esc_html($title) . '</title><style>*{margin:0;padding:0;}body,html{height:100vh}iframe{height:100vh;width:100vw;border:none;}</style><meta name="viewport" content="width=device-width, initial-scale=1.0"><iframe src="' . esc_url($url) . '"></iframe></html>';
        ob_end_flush();
        die;
    }
}