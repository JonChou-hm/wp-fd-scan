<?php

class StActivation {

    private $whizzie_instance;
    private $steps_instance;

    public function __construct($whizzie_instance) {
        $this->whizzie_instance = $whizzie_instance;
        $this->steps_instance = new StSteps($whizzie_instance);
    }

    public function st_demo_importer_pro_mostrar_guide() {

        $st_demo_importer_pro_license_key = st_demo_importer_ThemeWhizzie::get_the_theme_key();

        $api_params = array(
            'slm_action' => 'slm_check',
            'secret_key' => STDI_SECRET_KEY,
            'license_key' => $st_demo_importer_pro_license_key,
        );

        $response = wp_remote_get(
            add_query_arg(
                $api_params,
                STDI_THEMES_HOME_URL
            ),
            array(
                'timeout' => 20,
                'sslverify' => false
            )
        );

        if (is_wp_error($response)) {
            st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
        } else {
            $response_body = wp_remote_retrieve_body($response);
            $response_body = json_decode($response_body);

            $theme_textdomain = wp_get_theme()->get('TextDomain');
            if (isset($response_body->max_allowed_domains)) {

                if( $response_body->max_allowed_domains > 1 ) {

                    $site_exists = false;$current_site_url = site_url();
                    foreach ($response_body->registered_domains as $registered_domain) {
                        if ($current_site_url === $registered_domain->registered_domain) {
                            $site_exists = true;
                            break;
                        }
                    }

                    st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                    if ($site_exists) {
                        st_demo_importer_ThemeWhizzie::set_the_validation_status('true');
                    }

                } else {

                    if (isset($response_body->product_ref) && ($response_body->product_ref == $theme_textdomain) ) {
        
                        if (isset($response_body->status) && $response_body->status == 'active') {
                            st_demo_importer_ThemeWhizzie::set_the_validation_status('true');
                        } else {
                            st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                        }
                    } else {
                        st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                    }
                }
            }    

            
        }
        // Check the validation END
        $theme_validation_status = st_demo_importer_ThemeWhizzie::get_the_validation_status(); ?>
        <?php
        // ── Pre-compute all requirement checks ──────────────────────
        $req_memory_limit       = ini_get('memory_limit');
        $req_memory_limit_num   = (int) str_replace('M', '', $req_memory_limit);
        $req_max_exec           = (int) ini_get('max_execution_time');
        $req_upload             = ini_get('upload_max_filesize');
        $req_upload_num         = (int) str_replace('M', '', $req_upload);
        $req_max_input          = (int) ini_get('max_input_time');
        $req_post_max           = ini_get('post_max_size');
        $req_post_max_num       = (int) str_replace('M', '', $req_post_max);

        $checks = array(
            array('label' => 'memory_limit',      'suggested' => '128M', 'value' => $req_memory_limit,  'pass' => $req_memory_limit_num >= 128),
            array('label' => 'max_execution_time','suggested' => '1000', 'value' => (string)$req_max_exec,   'pass' => $req_max_exec   >= 1000),
            array('label' => 'upload_max_filesize','suggested'=> '128M', 'value' => $req_upload,          'pass' => $req_upload_num  >= 128),
            array('label' => 'max_input_time',    'suggested' => '1000', 'value' => (string)$req_max_input,  'pass' => $req_max_input  >= 1000),
            array('label' => 'post_max_size',     'suggested' => '128M', 'value' => $req_post_max,        'pass' => $req_post_max_num >= 128),
        );

        $has_warnings = false;
        foreach ($checks as $c) {
            if (!$c['pass']) { $has_warnings = true; break; }
        }
        ?>
        <div class="wrapper-info get-stared-page-wrap">
            <details class="stdi-requirements-card <?php echo $has_warnings ? 'stdi-has-warnings' : ''; ?>">
                <summary class="stdi-req-toggle">
                    <div class="stdi-req-toggle-left">
                        <?php if ($has_warnings) : ?>
                            <span class="stdi-warn-icon" title="<?php esc_attr_e('One or more requirements not met', 'st-demo-importer'); ?>">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            </span>
                        <?php endif; ?>
                        <span><?php esc_html_e('System Requirements'); ?></span>
                        <?php if ($has_warnings) : ?>
                            <span class="stdi-warn-badge"><?php esc_html_e('Action needed', 'st-demo-importer'); ?></span>
                        <?php else : ?>
                            <span class="stdi-ok-badge"><?php esc_html_e('All good', 'st-demo-importer'); ?></span>
                        <?php endif; ?>
                    </div>
                    <svg class="stdi-req-chevron" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </summary>
                <div class="stdi-req-body">
                <p><?php esc_html_e('To successfully import a demo content pack, you need to fulfill at least the following PHP configuration parameters:'); ?></p>
                <table class="stdi-req-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Directive'); ?></th>
                            <th><?php esc_html_e('Priority'); ?></th>
                            <th><?php esc_html_e('Least Suggested Value'); ?></th>
                            <th><?php esc_html_e('Current Value'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($checks as $c) : $cls = $c['pass'] ? 'stdi-val-good' : 'stdi-val-bad'; ?>
                        <tr>
                            <td><?php echo esc_html($c['label']); ?></td>
                            <td><span class="stdi-priority"><?php esc_html_e('High'); ?></span></td>
                            <td><?php echo esc_html($c['suggested']); ?></td>
                            <td class="<?php echo esc_attr($cls); ?>">
                                <?php if (!$c['pass']) : ?>
                                    <svg class="stdi-row-warn" xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                                <?php else : ?>
                                    <svg class="stdi-row-ok" xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <?php endif; ?>
                                <?php echo esc_html($c['value']); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p><?php esc_html_e('If you need to change PHP directives you need to modify'); ?> <strong><?php esc_html_e('php.ini'); ?></strong><?php esc_html_e(' file, for more information '); ?><a target="_blank" href="https://docs.presscustomizr.com/article/171-fixing-maximum-upload-and-php-memory-limit-issues"><?php esc_html_e('please read this article'); ?></a><?php esc_html_e(' or contact your hosting provider.'); ?></p>
                <p class="stdi-req-note"><?php esc_html_e('Note: Even if your current value of "max execution time" is lower than recomemended, demo content will be imported in most cases.'); ?></p>
                </div><!-- /.stdi-req-body -->
            </details>

            <div class="stdi-page-layout">

                <!-- ── Left: wizard / license ── -->
                <div class="stdi-wizard-col">
                    <div class="stdi-main-wrapper">
                        <!-- Hidden tab button preserved for JS compatibility -->
                        <div class="tab" style="display:none;">
                            <button class="tablinks active" onclick="openCity(event, 'wee_theme_activation')" data-tab="wee_theme_activation"></button>
                        </div>

                        <div id="wee_theme_activation" class="wee-tabcontent <?php echo defined('IS_ST_PREMIUM') ? 'open' : '' ?>">
                            <?php if(defined('IS_ST_PREMIUM')){ ?>
                                <div class="stdi-license-card">
                                    <div class="wee_theme_activation_spinner">
                                        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" style="margin:auto;background:rgba(255,255,255,0.9);display:block;" width="200px" height="200px" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid">
                                            <g transform="translate(50,50)">
                                                <g transform="scale(0.7)">
                                                    <circle cx="0" cy="0" r="50" fill="#3B3664"></circle>
                                                    <circle cx="0" cy="-28" r="15" fill="#FFDF73">
                                                        <animateTransform attributeName="transform" type="rotate" dur="1s" repeatCount="indefinite" keyTimes="0;1" values="0 0 0;360 0 0"></animateTransform>
                                                    </circle>
                                                </g>
                                            </g>
                                        </svg>
                                    </div>
                                    <div class="wee-theme-wizard-key-status">
                                        <?php if ($theme_validation_status === 'false') {
                                            esc_html_e('Theme License Key is not activated!', 'st-demo-importer');
                                        } else {
                                            esc_html_e('Theme License is Activated!', 'st-demo-importer');
                                        } ?>
                                    </div>
                                    <?php $this->activation_page(); ?>
                                </div>
                            <?php } ?>
                        </div>

                        <div id="wee_demo_offer" class="wee-tabcontent <?php echo !defined('IS_ST_PREMIUM') ? 'open' : '' ?>">
                            <?php $this->steps_instance->wizard_page(); ?>
                        </div>
                    </div>
                </div><!-- /.stdi-wizard-col -->

                <!-- ── Right: theme injects Feature Comparison here via .parent-import-container ── -->
                <div class="stdi-sidebar-col parent-import-container"></div>

            </div><!-- /.stdi-page-layout -->
        </div>
        <?php
    }

    public function activation_page() {
        
        if(defined('IS_ST_PREMIUM')){
            $theme_key = st_demo_importer_ThemeWhizzie::get_the_theme_key();
            $validation_status = st_demo_importer_ThemeWhizzie::get_the_validation_status(); ?>
                <div class="wee-wrap">
                    <label><?php esc_html_e('Enter Your Theme License Key:', 'st-demo-importer'); ?></label>
                    <form id="st_demo_importer_pro_license_form">
                        <input type="text" name="st_demo_importer_pro_license_key" value="<?php echo esc_attr($theme_key); ?>" <?php if ($validation_status === 'true') { echo 'disabled'; } ?> required placeholder="<?php esc_attr_e('License Key', 'st-demo-importer'); ?>" />
                        <div class="licence-key-button-wrap">
                            <button class="button" type="submit" name="button" <?php if ($validation_status === 'true') { echo 'disabled'; } ?>>
                                <?php if ($validation_status === 'true') { ?>
                                    <?php esc_html_e('Activated', 'st-demo-importer'); ?>
                                <?php } else { ?>
                                    <?php esc_html_e('Activate', 'st-demo-importer'); ?>
                                <?php } ?>
                            </button>
                            <?php if ($validation_status === 'true') { ?>
                                <button id="change--key" class="button" type="button" name="button"><?php esc_html_e('Change Key', 'st-demo-importer'); ?></button>
                                <div class="next-button">
                                    <button id="start-now-next" class="button" type="button" name="button" onclick="openCity(event, 'wee_demo_offer')"><?php esc_html_e('Next', 'st-demo-importer'); ?></button>
                                </div>
                            <?php } ?>
                        </div>
                    </form>
                </div>
        <?php }
    }

    public function slm_check_premium_theme_text_domain($st_demo_importer_pro_license_key) {

        $api_params = array(
            'slm_action' => 'slm_check',
            'secret_key' => STDI_SECRET_KEY,
            'license_key' => $st_demo_importer_pro_license_key,
        );

        $response = wp_remote_get(
            add_query_arg(
                $api_params,
                STDI_THEMES_HOME_URL
            ),
            array(
                'timeout' => 20,
                'sslverify' => false
            )
        );

        if (is_wp_error($response)) {
            st_demo_importer_ThemeWhizzie::remove_the_theme_key();
            st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
            st_demo_importer_ThemeWhizzie::set_the_theme_key('');
            
            $response = array('status' => false, 'msg' => 'Something Went Wrong!');
            wp_send_json($response);
            exit;
        } else {
            $response_body = wp_remote_retrieve_body($response);
            $response_body = json_decode($response_body);

            $theme_textdomain = wp_get_theme()->get('TextDomain');

            if ($response_body->result == 'error') {
                
                st_demo_importer_ThemeWhizzie::remove_the_theme_key();
                st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                st_demo_importer_ThemeWhizzie::set_the_theme_key('');

                $response = array('status' => false, 'msg' => $response_body->message);
                wp_send_json($response);
                exit;
            }

            if ($response_body->result == 'success') {

                if ( $response_body->status == 'active' ) {

                    if ( $response_body->max_allowed_domains > 1 ) {
                        $current_site_url = site_url();

                        $site_exists = false;
                        foreach ($response_body->registered_domains as $registered_domain) {
                            if ($current_site_url === $registered_domain->registered_domain) {
                                $site_exists = true;
                                break;
                            }
                        }

                        if ($site_exists) {
                            
                            st_demo_importer_ThemeWhizzie::set_the_validation_status('true');
                            st_demo_importer_ThemeWhizzie::set_the_theme_key($st_demo_importer_pro_license_key);

                            $response = array('status' => true, 'msg' => 'License Key Activated');
                            wp_send_json($response);
                            exit;

                        } else {

                            return 'true';
                        }
                    } else {

                        if (isset($response_body->product_ref) && ($response_body->product_ref != $theme_textdomain)) {

                            st_demo_importer_ThemeWhizzie::remove_the_theme_key();
                            st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                            
                            $response = array('status' => false, 'msg' => 'The key for this theme is incorrect!');
                            wp_send_json($response);
                            exit;
                        } else {
                            
                            $current_site_url = site_url();
    
                            $site_exists = false;
                            foreach ($response_body->registered_domains as $registered_domain) {
                                if ($current_site_url === $registered_domain->registered_domain) {
                                    $site_exists = true;
                                    break;
                                }
                            }
    
                            if ($site_exists) {
                                
                                st_demo_importer_ThemeWhizzie::set_the_validation_status('true');
                                st_demo_importer_ThemeWhizzie::set_the_theme_key($st_demo_importer_pro_license_key);
    
                                $response = array('status' => true, 'msg' => 'License Key Activated');
                                wp_send_json($response);
                                exit;
    
                            } else {
    
                                return 'true';
                            }
                        }
                    }

                } else {

                    return 'true';
                }
            }
        }
    }

    public function wz_activate_st_demo_importer_pro() {

        if(defined('IS_ST_PREMIUM')){
            $st_demo_importer_pro_license_key = sanitize_text_field($_POST['st_demo_importer_pro_license_key']);
            $is_current_theme = $this->slm_check_premium_theme_text_domain($st_demo_importer_pro_license_key);

            if ($is_current_theme == 'true') {
                $api_params = array(
                    'slm_action' => 'slm_activate',
                    'secret_key' => STDI_SECRET_KEY,
                    'license_key' => $st_demo_importer_pro_license_key,
                    'registered_domain' => site_url()
                );
        
                $response = wp_remote_get(
                    add_query_arg(
                        $api_params,
                        STDI_THEMES_HOME_URL
                    ),
                    array(
                        'timeout' => 20,
                        'sslverify' => false
                    )
                );
    
                if (is_wp_error($response)) {
                    st_demo_importer_ThemeWhizzie::remove_the_theme_key();
                    st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
                    st_demo_importer_ThemeWhizzie::set_the_theme_key('');
                    
                    $response = array('status' => false, 'msg' => 'Something Went Wrong!');
                    wp_send_json($response);
                    exit;
                } else {
                    $response_body = wp_remote_retrieve_body($response);
                    $response_body = json_decode($response_body);
    
                    if ($response_body->result == 'error') {
                        
                        st_demo_importer_ThemeWhizzie::remove_the_theme_key();
                        st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
    
                        $response = array('status' => false, 'msg' => $response_body->message);
                        wp_send_json($response);
                        exit;
                    } elseif ($response_body->result == 'success') {
    
                        st_demo_importer_ThemeWhizzie::set_the_validation_status('true');
                        st_demo_importer_ThemeWhizzie::set_the_theme_key($st_demo_importer_pro_license_key);
    
                        $response = array('status' => true, 'msg' => $response_body->message);
                        wp_send_json($response);
                        exit;
                    } else {
    
                        st_demo_importer_ThemeWhizzie::remove_the_theme_key();
                        st_demo_importer_ThemeWhizzie::set_the_validation_status('false');
    
                        $response = array('status' => false, 'msg' => 'Something Went Wrong!');
                        wp_send_json($response);
                        exit;
                    }
                }
            }
        }
    }
}