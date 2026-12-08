<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Aabcore_rd_cache_Cdn_Cache {

  
    private $option_name = 'aabcore_cache_cache_cf_cdn_settings';

    public function __construct() {
        
        add_action('wp_ajax_aabcore_cache_cdn_settings', array($this, 'aabcore_cache_jax_cache_set'));
        add_action('wp_ajax_aabcore_cache_cdn_cache_purge_url', array($this, 'aabcore_cache_jax_cache_url'));
        add_action('wp_ajax_aabcore_cache_cdn_cache_purge_urlall', array($this, 'aabcore_cache_jax_cache_urlall'));
    
    }

    public function aabcore_cnd_cache_rd_cache() {
       
    $settings = get_option($this->option_name);

$aabcore_admin_cahe_email=get_option('admin_email');

$aabcore_api_key =  ! empty($settings['aabcore_cache_api_key']) ? $settings['aabcore_cache_api_key'] : 'API Key';
$aabcore_email =  ! empty($settings['aabcore_cache_email']) ? $settings['aabcore_cache_email'] : esc_attr($aabcore_admin_cahe_email);
$aabcore_zone_id =  ! empty($settings['aabcore_cache_zone_id']) ? $settings['aabcore_cache_zone_id'] : 'Zone ID';
       ?>

          <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Free Cloudflare CDN</b></h2><br>
                                    </div>
                                </div>
                            </div>

<div class="cache-cdn row animated fadeInUp">
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h5><b>Cloudflare Credentials </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Free Cloudflar CDN<br>
Connect your Cloudflare account to enable CDN features, Cloudflare significantly speeds up your website by leveraging a global network of servers to deliver content faster to your visitors.<br><br>
<a href="https://dash.cloudflare.com/sign-up?pt=f" target="_blank"><button id="aabcore-cdn-cache-bta-" class="cache-cdn button button-primary">Sign up for free</button></a>

<br><br>

To get your API credentials: <a href="https://www.aabcore.co.in/cache/documentation.php" target="_blank">Documentation</a><br><br>
1. Log in to your Cloudflare account and click on "My Profile"<br>
2. Click on API Tokens and scroll to the bottom and click on "View beside Global API Key"<br>
3. Enter your Cloudflare login password and click on "View"<br>
4. Copy the API key and paste it in the form below<br>
</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore-cache-cdn-key"> </p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">

            <p>
                <label>API Key</label><br>
                <input type="text" id="aabcore-cache-k-cdn-key" value="<?php echo esc_attr($aabcore_api_key); ?>" class="cache-cdn form-control">
            </p>

            <p>
                <label>Email</label><br>
                <input type="text" id="aabcore-cache-k-cdn-email" value="<?php echo esc_attr($aabcore_email); ?>" class="cache-cdn form-control">
            </p>

            <p>
                <label>Zone ID</label><br>
                <input type="text" id="aabcore-cache-k-cdn-id" value="<?php echo esc_attr($aabcore_zone_id); ?>" class="cache-cdn form-control">
            </p>
<input type="hidden"  
            data-option="aabcore_cache_six_cache_cdn_cache" >
                    <br>
            <p><button id="aabcore-cdn-cache-bta" class="cache-cdn button button-primary">Save Settings</button></p>
         
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Free CDN</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache-"></div>
                                                            </div>
                                                            <br><br>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>
                                </div>
                            </div>
<!-- -->
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn main-card mb-3 card">
                                    <div class="cache-cdn card-body">
                                        
                                    </div>
                                </div>
                            </div>
</div>

<div class="cache-cdn row">
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h5><b>Purge Specific URL </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Free Cloudflar CDN</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore-cache-cdn-url"> </p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">

            <p>
                <label>URL to purge</label><br>
                <input type="text" id="aabcore-cache-k-cdn-url" placeholder="https://yoursite.com/page/" class="cache-cdn form-control">
            </p>
            <br>
            <p><button id="aabcore-cdn-cache-btb" class="cache-cdn button button-secondary">Purge Specific URL</button></p>

                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Purge Specific URL</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache-"></div>
                                                            </div>
                                                            <br><br>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>
                                </div>
                            </div>
<!-- -->
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn main-card mb-3 card">
                                    <div class="cache-cdn card-body">
                                        
                                    </div>
                                </div>
                            </div>
</div>

<div class="cache-cdn row">
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h5><b>Purge All URLs </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Free Cloudflar CDN</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore-cache-cdn-all"> </p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">

            <p>
                <label>URL to purge</label><br>
                <input type="hidden" id="aabcore-cache-k-cdn-allurl" value="2" style="width:400px;">
             </p>
             <br>
            <p><button id="aabcore-cdn-cache-btc" class="cache-cdn button button-secondary">Purge All URLs</button></p>

                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Purge All URLs</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache-"></div>
                                                            </div>
                                                            <br><br>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>
                                </div>
                            </div>
<!-- -->
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn main-card mb-3 card">
                                    <div class="cache-cdn card-body">
                                        
                                    </div>
                                </div>
                            </div>
</div>


        <?php
    }

    /**
     * AJAX: SAVE SETTINGS WITHOUT PAGE RELOAD
     */
    public function aabcore_cache_jax_cache_set() {

        check_ajax_referer('aabcore_ajax_nonce');


    $aabcore_cache_cache_api_key = isset( $_POST['aabcore_cache_api_key'] )
    ? sanitize_text_field( wp_unslash( $_POST['aabcore_cache_api_key'] ) )
    : '';

    $aabcore_cache_cache_email = isset( $_POST['aabcore_cache_email'] )
    ? sanitize_text_field( wp_unslash( $_POST['aabcore_cache_email'] ) )
    : '';

    $aabcore_cache_cache_zone_id = isset( $_POST['aabcore_cache_zone_id'] )
    ? sanitize_text_field( wp_unslash($_POST['aabcore_cache_zone_id'] ) )
    : '';


        // Save
        update_option($this->option_name, [
            'aabcore_cache_api_key' => $aabcore_cache_cache_api_key,
            'aabcore_cache_email'   => $aabcore_cache_cache_email,
            'aabcore_cache_zone_id' => $aabcore_cache_cache_zone_id,
        ]);
       
        $aabcore_url = esc_url_raw( "https://api.cloudflare.com/client/v4/zones/{$aabcore_cache_cache_zone_id}" );

        // Validate credentials with Cloudflare
        $response = wp_remote_get(
                 $aabcore_url,
            [
                'headers' => [
                    'X-Auth-Email' => $aabcore_cache_cache_email,
                    'X-Auth-Key'   => $aabcore_cache_cache_api_key
                ],
        'timeout' => 15,
            ]
        );

        if (is_wp_error($response)) {
            wp_send_json_error("⚠ Cannot connect to Cloudflare API.");
        }


        $aabcore_cache_cache_email_cache = sanitize_text_field( wp_unslash( $_POST['aabcore_cache_email']));
   
        if (!filter_var($aabcore_cache_cache_email_cache, FILTER_VALIDATE_EMAIL)) {
            wp_send_json_error("❌ Invalid Email.");
        }


        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!$body['success']) {
            update_option( "aabcore_cache_for_cache_cdn_cache", "off" ); 
       
            wp_send_json_error("❌ Invalid API Key, Email, or Zone ID.");
        }
        update_option( "aabcore_cache_for_cache_cdn_cache", "on" ); 

        wp_send_json_success("✅ Cloudflare settings saved successfully!");
    }


    /**
     * AJAX: PURGE URL
     */
    public function aabcore_cache_jax_cache_url() {



        check_ajax_referer('aabcore_ajax_nonce');

     $url= isset( $_POST['url'] )
    ? sanitize_text_field( wp_unslash($_POST['url'] ) )
    : '';



        //$url = sanitize_text_field($_POST['url']);

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            wp_send_json_error("❌ Invalid URL.");
        }
 
        $settings = get_option($this->option_name);

    $aabcore_cache_l_cache_zone_id = ! empty( $settings['aabcore_cache_zone_id'] )
    ? sanitize_text_field(wp_unslash( $settings['aabcore_cache_zone_id'] ))
    : '';

    $aabcore_cache_l_cache_email  = ! empty( $settings['aabcore_cache_email'] )
    ? sanitize_email(wp_unslash( $settings['aabcore_cache_email'] ))
    : '';

    $aabcore_cache_l_cache_api_key = ! empty( $settings['aabcore_cache_api_key'] )
    ? sanitize_text_field(wp_unslash( $settings['aabcore_cache_api_key']) )
    : '';

        $aabcore_api_url = esc_url_raw( "https://api.cloudflare.com/client/v4/zones/{$aabcore_cache_l_cache_zone_id}/purge_cache" );

        $response = wp_remote_post(
            $aabcore_api_url,
            [
                'headers' => [
                    'X-Auth-Email' => $aabcore_cache_l_cache_email,
                    'X-Auth-Key'   => $aabcore_cache_l_cache_api_key,
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode(['files' => [$url]]),
                'timeout' => 15,
            ]
        );

        if (is_wp_error($response)) {
            wp_send_json_error("⚠ Could not reach Cloudflare API.");
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
    
   
        if (!$body['success']) {
            wp_send_json_error("❌ Cloudflare rejected this URL. Check your domain or settings.");
        }

        wp_send_json_success("✅ URL purged successfully!");
    }


    public function aabcore_cache_jax_cache_urlall() {

        check_ajax_referer('aabcore_ajax_nonce');

        $settings = get_option($this->option_name);

    $aabcore_cache_a_cache_zone_id = ! empty( $settings['aabcore_cache_zone_id'] )
    ? sanitize_text_field(wp_unslash( $settings['aabcore_cache_zone_id']) )
    : '';

    $aabcore_cache_a_cache_email  = ! empty( $settings['aabcore_cache_email'] )
    ? sanitize_email(wp_unslash( $settings['aabcore_cache_email']) )
    : '';

    $aabcore_cache_a_cache_api_key = ! empty( $settings['aabcore_cache_api_key'] )
    ? sanitize_text_field(wp_unslash( $settings['aabcore_cache_api_key']) )
    : '';

    $aabcore_cache_api_url = esc_url_raw( "https://api.cloudflare.com/client/v4/zones/{$aabcore_cache_a_cache_zone_id}/purge_cache" );

        $response = wp_remote_post(
            $aabcore_cache_api_url,
            [
                'headers' => [
                    'X-Auth-Email' => $aabcore_cache_a_cache_email,
                    'X-Auth-Key'   => $aabcore_cache_a_cache_api_key,
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode(['purge_everything' => true]),
                'timeout' => 15,
            ]
        );
   

        if (is_wp_error($response)) {
            wp_send_json_error("⚠ Could not reach Cloudflare API.");
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
   
        if (!$body['success']) {
            wp_send_json_error("❌ Cloudflare rejected all urls. Check your domain or settings.");
        }

        wp_send_json_success("✅ All urls purged successfully!"); 

    }


      public function aabcore_cache_cs_cache_cdn() {

        check_ajax_referer('aabcore_ajax_nonce');

     $count_cache_cache=new Aabcore_CACHE_Fa_Cache();
     $cache_size= $count_cache_cache->aabcore_cache_sie_cache();

     wp_send_json_success("✅ $cache_size - KB Cache Size."); 

    }

   public function aabcore_cache_js_cache_cdn() {

        check_ajax_referer('aabcore_ajax_nonce');

     $count_cache_cache=new Aabcore_CACHE_Fa_Cache();
     $cache_count= $count_cache_cache->aabcore_cache_cout_cache();

      wp_send_json_success("✅ $cache_count - Total files."); 

    }


   public function aabcore_ajax_purge_my_cache() {

        check_ajax_referer('aabcore_ajax_nonce');

      $url_cache= isset( $_POST['url'] )
    ? sanitize_text_field( wp_unslash($_POST['url'] ) )
    : '';
        //$url_cache = sanitize_text_field( wp_unslash( $_POST['url']));

        if (!filter_var($url_cache, FILTER_VALIDATE_URL)) {
            wp_send_json_error("❌ Invalid URL.");
        }
     
    $c_cache_cache=new Aabcore_CACHE_Fa_Cache();
    $c_cache_cache->aabcore_d_cache_d($url_cache);

    wp_send_json_success("✅ ".$url_cache ." - URL has been purged."); 

    }


   public function aabcore_ajax_purge_myall_cache() {

        check_ajax_referer('aabcore_ajax_nonce');


    $c_cache_cache=new Aabcore_CACHE_Fa_Cache();
    $c_cache_cache->aabcore_cache_de_cache();

    wp_send_json_success("✅ All urls purged successfully!"); 

    }


}new Aabcore_rd_cache_Cdn_Cache();