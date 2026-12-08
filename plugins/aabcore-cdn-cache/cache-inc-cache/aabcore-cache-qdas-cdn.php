<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_bddash{
    
    private $aabcore_cache_cache_onc_cdn ='on';
    private $aabcore_cache_cache_offc_cdn ='off';

    public function __construct() {

    //add_action( 'init', array( $this, 'aabcore_ar_cache_cdn_cache_i_cache' ), 0 );
      add_action('wp_ajax_aabcore_cache_cdn_settings', array($this, 'aabcore_cache_jax_cache_set'));
      add_action('wp_ajax_aabcore_cache_cdn_cache_purge_url', array($this, 'aabcore_cache_jax_cache_url'));

    }


    public function aabcore_ar_cache_cdn_cache_i_cache() {

     if (isset($_POST['aabcore_cache_li_cache_submit_cache'])) {
        if ( ! isset( $_POST['aabcore_cache_submit_cache_nonce'] ) || ! wp_verify_nonce( sanitize_textarea_field(wp_unslash($_POST['aabcore_cache_submit_cache_nonce'])), 'aabcore_cache_submit_cache_set_cache' ) ) {
        return;
    }
    update_option('aabcore_cache_my_cache_p_cache_lug', 'y');
    }

    }

     Public function aabcore_cache_bddash(){


   $aabcore_cache_one_cache_cdn_cache_op = get_option('aabcore_cache_one_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_two_cache_cdn_cache_op = get_option('aabcore_cache_two_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_thr_cache_cdn_cache_op = get_option('aabcore_cache_thr_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_fou_cache_cdn_cache_op = get_option('aabcore_cache_fou_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_fiv_cache_cdn_cache_op = get_option('aabcore_cache_fiv_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_six_cache_cdn_cache_op = get_option('aabcore_cache_six_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_sev_cache_cdn_cache_op = get_option('aabcore_cache_sev_cache_cdn_cache', 'off'); // default 'off
   $aabcore_cache_eig_cache_cdn_cache_op = get_option('aabcore_cache_eig_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_nin_cache_cdn_cache_op = get_option('aabcore_cache_nin_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_ten_cache_cdn_cache_op = get_option('aabcore_cache_ten_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_ele_cache_cdn_cache_op = get_option('aabcore_cache_ele_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_twe_cache_cdn_cache_op = get_option('aabcore_cache_twe_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_for_cache_cdn_cache_op = get_option('aabcore_cache_for_cache_cdn_cache', 'off'); // default 'off'

 
   $aabcore_cache_one_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_one_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_two_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_two_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_thr_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_thr_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_fou_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_fou_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_fiv_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_fiv_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_six_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_six_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_sev_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_sev_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_eig_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_eig_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_nin_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_nin_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_ten_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_ten_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_ele_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_ele_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_twe_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_twe_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_for_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_for_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   
   $Aabcore_top = new Aabcore_top(); 
   $Aabcore_top->aabcore_cache_top();

















/*

    $settings = get_option($this->option_name);

$aabcore_admin_cahe_email=get_option('admin_email');

$aabcore_api_key =  ! empty($settings['aabcore_cache_api_key']) ? $settings['aabcore_cache_api_key'] : 'API Key';
$aabcore_email =  ! empty($settings['aabcore_cache_email']) ? $settings['aabcore_cache_email'] : esc_attr($aabcore_admin_cahe_email);
$aabcore_zone_id =  ! empty($settings['aabcore_cache_zone_id']) ? $settings['aabcore_cache_zone_id'] : 'Zone ID';

*/



















 ?>
<div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>




         <div class="cache-cdn row cdn-cache_cdn">
                                               <div class="cache-cdn col-md-6 col-xl-4">
                                <div class="cache-cdn card mb-3 widget-content bg-night-fade-">
                                    <div class="cache-cdn widget-content-wrapper text-white-">

<div class="cache-cdn widget-numbers text-white-" style="display:none;">

 <form method="POST" action="<?php echo esc_url( admin_url('admin.php?page=aabcore-super-cdn-cache') ); ?>">
  <?php   wp_nonce_field( 'aabcore_cache_submit_cache_set_cache', 'aabcore_cache_submit_cache_nonce' ); ?>

      
        <input type="submit" name="aabcore_cache_li_cache_submit_cache" value="Boost Cache Design" style="padding:10px;">
     </form>

                     </div>
                                        </div>
                                    </div>
                                </div>
                            </div>







         <div class="cache-cdn row">
                            <div class="cache-cdn col-md-6 col-xl-4">


                                <div class="cache-cdn card mb-3 card-shadow-info widget-content bg-night-fade">

                                   <h4 style="padding:0px;color:#fff;margin:0px;" class="cache-hit-cache-cdn-golda-"><b>Cloud CDN - Free</b>

<br>

</h4>
                                </div>


                                <div class="cache-cdn card mb-3 card-shadow-info widget-content bg-night-fade" style="margin-top:-12px;">
                                    <div class="cache-cdn widget-content-wrapper text-white">
                                        <div class="cache-cdn widget-content-left">
                                            <div class="cache-cdn widget-heading"><a href="https://cloud-cdn.co.in/" style="color:#fff;">You can use it or ignore it.<br>Forever-Free Cloud CDN<br>CDN Cache Hit<br>Web integration api<br>Cache purge<br>Setup takes 10 minutes<br><br></a></div>
                                            <div class="cache-cdn widget-subheading"><a  style="color:yellow;" href="https://aabcore.co.in/cache/cloud-signup.php">Click to Enable</a><br><a  style="color:yellow;" href="https://aabcore.co.in/cache/cloud-cdn.php">Documentation</a>
</div>
                                        </div>
                                        <div class="cache-cdn widget-content-right">
                                            <div class="cache-cdn widget-numbers text-white cache-hit-cache-cdn-clouda-" style="background:;height:;width:;color:blue;font-size:90px;"><span>☁</span></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="cache-cdn col-md-6 col-xl-4">


                                <div class="cache-cdn card mb-3 widget-content bg-arielle-smile">

                                   <h4 style="padding:0px;color:#fff;margin:0px;" class="cache-hit-cache-cdn-golda-"><b>Cloudflare API Key</b></h4>
                                </div>



                                <div class="cache-cdn card mb-3 widget-content bg-arielle-smile" style="margin-top:-12px;">
                                    <div class="cache-cdn widget-content-wrapper text-white">
                                        <div class="cache-cdn widget-content-left">
                                            <div class="cache-cdn widget-heading">Free Cloudflare API Key<br>Zone ID Setup<br><br><br><br><br><br></div>
                                            <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache">Click to Enable</a><br><a href="https://www.aabcore.co.in/cache/documentation.php">Documentation</a></div>
                                        </div>
                                        <div class="cache-cdn widget-content-right">
                                            <div class="cache-cdn widget-numbers text-white cache-hit-cache-cdn-flarea-" style="background:;height:;width:;color:blue;font-size:50px;"><span>✍️</span></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="cache-cdn col-md-6 col-xl-4">
                                <div class="cache-cdn card mb-3 widget-content bg-happy-green">
                                   <h4 style="padding:0px;color:#fff;margin:0px;" class="cache-hit-cache-cdn-golda-"><b>Local Disk Cache</b></h4>
                                </div>
                                <div class="cache-cdn card mb-3 widget-content bg-happy-green" style="margin-top:-12px;">
                                    <div class="cache-cdn widget-content-wrapper text-white">
                                        <div class="cache-cdn widget-content-left">
                                            <div class="cache-cdn widget-heading">Local Disk Cache<br><br><br><br><br><br><br><br></div>
                                            <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=b_cache">Click to Enable</a></div>
                                        </div>
                                        <div class="cache-cdn widget-content-right">
                                            <div class="cache-cdn widget-numbers text-white  cache-hit-cache-cdn-cache-a-" style="background:;height:;width:;color:blue;font-size:50px;"><span>💻</span></div>
                                        </div>
                                    </div>
                                </div>
                            </div>


</div>


























<br><br>













<div class="cache-cdn row animated fadeInUp">
                            <div class="cache-cdn col-lg-6= card-shadow-info bg-night-fade-">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card= pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item" style="background:;border-radius:5px;">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><br><h5><b>Cloud CDN ( forever free )</b></h5></div>
                                                                <div class="cache-cdn widget-subheading" style="color:#7567ba;">


                                                                <p style="font-size:190px;" class="cache-hit-cache-cdn-cloudb-">☁</p>

<b>Cloud CDN — you can use it or ignore it.</b><br><br>


Forever-Free Cloud CDN<br>
Lightning-Fast Cloud CDN<br>
Lower latency<br>
CDN Cache Hit<br>
Web integration using api<br>
Cache purge<br>
DDoS protection<br>
Reduced server bandwidth<br>
Edge caching static and dynamic<br>
Setup takes 10 minutes<br><font style="color:#fff;">
-----------------------------------------------------------------------------------------------------------------------------------------------------</font>

<br><br>

Ready to setup free Cloud CDN : <a href="https://aabcore.co.in/cache/cloud-cdn.php" target="_blank">Documentation</a><br><br>


</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>





                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">


         
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"><a href="https://aabcore.co.in/cache/cloud-signup.php"><button class="cache-cdn mb-2 mr-2 btn btn-warning=" style="background:#7567ba;color:#fff;">Click to Enable</button></a></div>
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

</div>






<br><br><br>

















<div class="cache-cdn row animated fadeInUp">
                            <div class="cache-cdn col-lg-6= card-shadow-info bg-arielle-smile-">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card= pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item" style="background:;border-radius:5px;">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><br><h5><b>Cloudflare API Key</b></h5><br></div>
                                                                <div class="cache-cdn widget-subheading" style="color:#7567ba;">
                                                                <p style="font-size:100px;" class="cache-hit-cache-cdn-cloudb-">✍️</p>




Free Cloudflare API Key<br>
Zone ID Setup<br>
<font style="color:#fff;">
-----------------------------------------------------------------------------------------------------------------------------------------------------</font>

<br><br>

Cloudflare API Key Free : <a href="https://www.aabcore.co.in/cache/documentation.php" target="_blank">Documentation</a><br><br>


</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>





                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">


         
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache"><button class="cache-cdn mb-2 mr-2 btn btn-warning=" style="background:#3a8cc5;color:#fff;">Click to Enable</button></a></div>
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

</div>






<br><br><br>















<div class="cache-cdn row animated fadeInUp">
                            <div class="cache-cdn col-lg-6= card-shadow-info bg-happy-green-">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card= pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item" style="background:;border-radius:5px;">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><br><h5><b>Local Disk Cache</b></h5><br></div>
                                                                <div class="cache-cdn widget-subheading" style="color:#7567ba;">
                                                                <p style="font-size:100px;" class="cache-hit-cache-cdn-cloudb-">💻</p>




<br><br>
Local Disk Cache Free<br><font style="color:#fff;">
-----------------------------------------------------------------------------------------------------------------------------------------------------</font>





</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>





                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">


         
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=b_cache"><button class="cache-cdn mb-2 mr-2 btn btn-warning=" style="background:#0f9180;color:#fff;">Click to Enable</button></a></div>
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

</div>






<br><br><br>



















 <div class="cache-cdn row">
                              <div class="cache-cdn col-md-12 col-lg-6">
                                <div class="cache-cdn mb-3 card-">
                                    <div class="cache-cdn card-header-tab card-header">
                                        <div class="cache-cdn card-header-title">
                                            <i class="cache-cdn header-icon lnr-rocket icon-gradient bg-tempting-azure"> </i>
                                            Aabcore Premium
                                        </div>
                                        <div class="cache-cdn btn-actions-pane-right">
                                            <div class="cache-cdn nav">
              
                                            </div>
                                        </div>
                                    </div>
                                    <div class="cache-cdn tab-content">
                                        <div class="cache-cdn tab-pane fade active show" id="tab-eg-55">
                                            <div class="cache-cdn widget-chart p-3">
                                                <div style="height: 550px">

                                    <div class="cache-cdn card mb-3 widget-content bg-premium-dark">
                                        <div class="cache-cdn widget-content-wrapper text-white">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Aabcore Cache</div><br>
                                                <div class="cache-cdn widget-subheading-"><a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 mr-2 btn btn-warning">Aabcore Premium
                                        </button></a></div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-warning"><span>Premium Plan</span></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="cache-cdn card-body-">
                                        
                                        <div class="cache-cdn cache-map-cache" id="world-map-gdp" style="width: 100%; height: 300px;background:;"></div>
                                    </div>
                               
                                                </div>
                                            </div>
                                            <div class="cache-cdn pt-2 card-body- cdn-cache_cdn-">
                                                <div class="cache-cdn row">
                                                    <div class="cache-cdn col-md-6">
                                                        <div class="cache-cdn widget-content">
                                                            <div class="cache-cdn widget-content-outer">
                                                                <div class="cache-cdn widget-content-wrapper">
                                                                    <div class="cache-cdn widget-content-left">
                                                                        <div class="cache-cdn widget-numbers fsize-1 text-muted">Cache CDN</div>
                                                                    </div>
                                                                    <div class="cache-cdn widget-content-right">
                                                                        <div class="cache-cdn text-muted opacity-6"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                                    </div>
                                                                </div>
                                                                <div class="cache-cdn widget-progress-wrapper mt-1">
                                                                    <div class="cache-cdn progress-bar-sm progress-bar-animated-alt progress">
                                                                        <div class="cache-cdn progress-bar bg-danger" role="progressbar" aria-valuenow="63" aria-valuemin="0" aria-valuemax="100" style="width: 99.99%;"></div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="cache-cdn col-md-6">
                                                        <div class="cache-cdn widget-content">
                                                            <div class="cache-cdn widget-content-outer">
                                                                <div class="cache-cdn widget-content-wrapper">
                                                                    <div class="cache-cdn widget-content-left">
                                                                        <div class="cache-cdn widget-numbers fsize-1 text-muted">Cache CDN</div>
                                                                    </div>
                                                                    <div class="cache-cdn widget-content-right">
                                                                        <div class="cache-cdn text-muted opacity-6"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                                    </div>
                                                                </div>
                                                                <div class="cache-cdn widget-progress-wrapper mt-1">
                                                                    <div class="cache-cdn progress-bar-sm progress-bar-animated-alt progress">
                                                                        <div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="99.99" aria-valuemin="0" aria-valuemax="100" style="width: 99.99%;"></div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="cache-cdn col-md-6">
                                                        <div class="cache-cdn widget-content">
                                                            <div class="cache-cdn widget-content-outer">
                                                                <div class="cache-cdn widget-content-wrapper">
                                                                    <div class="cache-cdn widget-content-left">
                                                                        <div class="cache-cdn widget-numbers fsize-1 text-muted">Cache CDN</div>
                                                                    </div>
                                                                    <div class="cache-cdn widget-content-right">
                                                                        <div class="cache-cdn text-muted opacity-6"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                                    </div>
                                                                </div>
                                                                <div class="cache-cdn widget-progress-wrapper mt-1">
                                                                    <div class="cache-cdn progress-bar-sm progress-bar-animated-alt progress">
                                                                        <div class="cache-cdn progress-bar bg-primary" role="progressbar" aria-valuenow="71" aria-valuemin="0" aria-valuemax="100" style="width: 99.99%;"></div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="cache-cdn col-md-6">
                                                        <div class="cache-cdn widget-content">
                                                            <div class="cache-cdn widget-content-outer">
                                                                <div class="cache-cdn widget-content-wrapper">
                                                                    <div class="cache-cdn widget-content-left">
                                                                        <div class="cache-cdn widget-numbers fsize-1 text-muted">Cache CDN</div>
                                                                    </div>
                                                                    <div class="cache-cdn widget-content-right">
                                                                        <div class="cache-cdn text-muted opacity-6"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                                    </div>
                                                                </div>
                                                                <div class="cache-cdn widget-progress-wrapper mt-1">
                                                                    <div class="cache-cdn progress-bar-sm progress-bar-animated-alt progress">
                                                                        <div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="41" aria-valuemin="0" aria-valuemax="100" style="width: 99.99%;"></div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

<div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row cache_dis">
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content bg-night-fade">
                                        <div class="cache-cdn widget-content-wrapper text-white">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Cache CDN</div>
                                                <div class="cache-cdn widget-subheading"></div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-white"><a href="admin.php?page=aabcore-cache-premium" style="font-size:20px;"></a></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content bg-arielle-smile">
                                        <div class="cache-cdn widget-content-wrapper text-white">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Cache Hit</div>
                                                <div class="cache-cdn widget-subheading"></div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-white"><a href="admin.php?page=aabcore-cache-premium" style="font-size:20px;"><span></span></a></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content bg-premium-dark">
                                        <div class="cache-cdn widget-content-wrapper text-white">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Header Cache</div>
                                                <div class="cache-cdn widget-subheading"></div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-warning"><a href="admin.php?page=aabcore-cache-premium" style="font-size:20px;"><span></span></a></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content bg-happy-green">
                                        <div class="cache-cdn widget-content-wrapper text-white">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Cache Purge</div>
                                                <div class="cache-cdn widget-subheading"></div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-dark"><a href="admin.php?page=aabcore-cache-premium" style="font-size:20px;"><span></span></a></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>


</div>
</div>
</div>
</div>

<?php
     }}
     new Aabcore_bddash();