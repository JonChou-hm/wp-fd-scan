<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_subscription{

    public function __construct() {

   }

     Public function aabcore_cache_subscription(){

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

?>

                            <div class="cache-cdn cache-cdn row">
                                <div class="cache-cdn cache-cdn col-md-6">
                                    <div class="cache-cdn cache-cdn main-card mb-3 card=">                                     
                                    <h2 class="cache-cdn cache-cdn"><b>Subscription</b></h2><br>
                                    </div>
                                </div>
                            </div>

<div class="cache-cdn cache-cdn row animated fadeInUp">

                            <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn card-shadow-info main-card mb-3 card-">
                                        <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h4><b>Free Plan</b></h4></div>
                                                                <div class="cache-cdn widget-subheading">Cache Plugin<br><br><br>
✅ Cache engine active.<br>
✅ Free CDN active.<br>
✅ Disk cache active.<br>
✅ Cache 404 page control.<br>
 <del></del><br>
 <del></del><br>
 <del></del><br>
 <del></del><br><br></div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success">Free Plan</div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress">
                                                                <div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="65" aria-valuemin="0" aria-valuemax="100" style="width: 45%;"></div>
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">It works</div>
                                                                <div class="cache-cdn sub-label-right">45%</div>
                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"></div>
                                                                <div class="cache-cdn sub-label-right"><a href="admin.php?page=aabcore-cache-premium" class="cache-cdn cache-cdn"><button class="cache-cdn cache-cdn mb-2 mr-2 btn-transition btn btn-outline-primary">Subscribe Now
                                        </button></a></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>

                                        </ul>
                                    </div>
                                </div>



                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn card-shadow-info main-card mb-3 card-">



<div class="cache-cdn cache-cdn flip-box">
  <div class="cache-cdn cache-cdn flip-box-inner">
    <div class="cache-cdn cache-cdn flip-box-front">

                                        <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h4><b>Subscription</b></h4></div>
                                                                <div class="cache-cdn widget-subheading"  style="height:225px;">A subscription gives you ongoing access to exclusive features and services. Instead of making one-time purchases, you can enjoy continuous updates, premium tools, and priority support as long as your subscription is active. <br><br>
With a subscription, you can enjoy a seamless experience, knowing that you always have access to the latest tools and content. Most subscriptions are flexible and easy to manage. This Cache Plugin ensures consistent quality, reliable support, and a service that grows and improves with your needs.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"></div>
                                                                <div class="cache-cdn sub-label-right"><a href="admin.php?page=aabcore-cache-premium" class="cache-cdn cache-cdn"><button class="cache-cdn cache-cdn mb-2 mr-2 btn-transition btn btn-outline-primary">Subscribe Now
                                        </button></a></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>


    </div>
    <div class="cache-cdn cache-cdn flip-box-back">





                                        <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h4><b></b></h4></div>
                                                                <div class="cache-cdn widget-subheading" style="height:250px;"> </div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success">Subscribe Now</div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"></div>
                                                                <div class="cache-cdn sub-label-right"><a href="admin.php?page=aabcore-cache-premium" class="cache-cdn cache-cdn"><button class="cache-cdn cache-cdn mb-2 mr-2 btn-transition btn btn-outline-primary">Subscribe Now
                                        </button></a></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>







    </div>
  </div>
</div>

                                    </div>
                                </div>


</div> 

                            <div class="cache-cdn cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

</div>
</div>
</div>
</div>

<?php
     }}
     new Aabcore_subscription();


