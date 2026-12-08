<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_support{
   
    public function __construct() {

   }

     Public function aabcore_cache_support(){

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
                     
                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card=">                                     
                                    <h2><b>Support</b></h2><br>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Support </b></h5></div>
                                                                <div class="cache-cdn widget-subheading"></div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group">
                                                            <div class="cache-cdn widget-content-left">
Email us : 
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><h3>aabcore@gmail.com</h3></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                
                                                         
                                                            <br><br>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache CDN</div>
                                                                <div class="cache-cdn sub-label-right"><a href="admin.php?page=aabcore-cache-premium" class="cdn-cache_cdn"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning"></button></a></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </ul>
                                </div>
                            </div>




                           
                            <div class="cache-cdn col-lg-6 cdn-cache_cdn">
                                    <div class="cache-cdn card-shadow-success main-card mb-3 card mai-cache cache_dis">
                                        <div class="cache-cdn card-body pad-cache">
                                            <ul class="cache-cdn list-group">
                                                <li class="cache-cdn list-group-item">
                                                    <div class="cache-cdn widget-content p-0">
                                                        <div class="cache-cdn widget-content-outer">
                                                            <div class="cache-cdn widget-content-wrapper">
                                                                <div class="cache-cdn widget-content-left">
                                                                    <div class="cache-cdn widget-heading">Website caching</div>
                                                                    <div class="cache-cdn widget-subheading">Cache CDN</div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-success"><a href="admin.php?page=aabcore-cache-premium" class="cdn-cache_cdn"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning"></button></a></div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-success"></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="cache-cdn list-group-item">
                                                    <div class="cache-cdn widget-content p-0">
                                                        <div class="cache-cdn widget-content-outer">
                                                            <div class="cache-cdn widget-content-wrapper">
                                                                <div class="cache-cdn widget-content-left">
                                                                    <div class="cache-cdn widget-heading">Minify - HTML</div>
                                                                    <div class="cache-cdn widget-subheading">Cache CDN</div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-success"><a href="admin.php?page=aabcore-cache-premium" class="cdn-cache_cdn"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning"></button></a></div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-primary"></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="cache-cdn list-group-item">
                                                    <div class="cache-cdn widget-content p-0">
                                                        <div class="cache-cdn widget-content-outer">
                                                            <div class="cache-cdn widget-content-wrapper">
                                                                <div class="cache-cdn widget-content-left">
                                                                    <div class="cache-cdn widget-heading">Minify - CSS</div>
                                                                    <div class="cache-cdn widget-subheading">Cache CDN</div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-success"><a href="admin.php?page=aabcore-cache-premium" class="cdn-cache_cdn"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning"></button></a></div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-danger"></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="cache-cdn list-group-item">
                                                    <div class="cache-cdn widget-content p-0">
                                                        <div class="cache-cdn widget-content-outer">
                                                            <div class="cache-cdn widget-content-wrapper">
                                                                <div class="cache-cdn widget-content-left">
                                                                    <div class="cache-cdn widget-heading">Minify - JS</div>
                                                                    <div class="cache-cdn widget-subheading">Cache CDN</div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-success"><a href="admin.php?page=aabcore-cache-premium" class="cdn-cache_cdn"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning"></button></a></div>
                                                                </div>
                                                                <div class="cache-cdn widget-content-right">
                                                                    <div class="cache-cdn widget-numbers text-warning"></div>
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



 <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>
                            <div class="cache-cdn row cache_dis cdn-cache_cdn" style="display:none;">
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-outer">
                                            <div class="cache-cdn widget-content-wrapper">
                                                <div class="cache-cdn widget-content-left">
                                                    <div class="cache-cdn widget-heading">Website caching</div>
                                                    <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                </div>
                                                <div class="cache-cdn widget-content-right">
                                                    <div class="cache-cdn widget-numbers text-success"></div>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-progress-wrapper">
                                                <div class="cache-cdn progress-bar-xs progress cdn-cache_cdn">
                                                    <div class="cache-cdn progress-bar bg-primary cdn-cache_cdn" role="progressbar" aria-valuenow="65" aria-valuemin="0" aria-valuemax="100" style="width: 30%;"></div>
                                                </div>
                                                <div class="cache-cdn progress-sub-label">
                                                    <div class="cache-cdn sub-label-left"></div>
                                                    <div class="cache-cdn sub-label-right"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-outer">
                                            <div class="cache-cdn widget-content-wrapper">
                                                <div class="cache-cdn widget-content-left">
                                                    <div class="cache-cdn widget-heading">Cache Hit</div>
                                                    <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                </div>
                                                <div class="cache-cdn widget-content-right">
                                                    <div class="cache-cdn widget-numbers text-primary"></div>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-progress-wrapper">
                                                <div class="cache-cdn progress-bar-lg progress-bar-animated progress">
                                                    <div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="47" aria-valuemin="0" aria-valuemax="100" style="width: 99%;"></div>
                                                </div>
                                                <div class="cache-cdn progress-sub-label">
                                                    <div class="cache-cdn sub-label-left"></div>
                                                    <div class="cache-cdn sub-label-right"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-outer">
                                            <div class="cache-cdn widget-content-wrapper">
                                                <div class="cache-cdn widget-content-left">
                                                    <div class="cache-cdn widget-heading">Header Cache</div>
                                                    <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                </div>
                                                <div class="cache-cdn widget-content-right">
                                                    <div class="cache-cdn widget-numbers text-warning"></div>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-progress-wrapper">
                                                <div class="cache-cdn progress-bar-xs progress-bar-animated-alt progress">
                                                    <div class="cache-cdn progress-bar bg-danger" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 99%;"></div>
                                                </div>
                                                <div class="cache-cdn progress-sub-label">
                                                    <div class="cache-cdn sub-label-left"></div>
                                                    <div class="cache-cdn sub-label-right"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn col-lg-6 col-xl-4">
                                    <div class="cache-cdn card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-outer">
                                            <div class="cache-cdn widget-content-wrapper">
                                                <div class="cache-cdn widget-content-left">
                                                    <div class="cache-cdn widget-heading">Cache Purge</div>
                                                    <div class="cache-cdn widget-subheading"><a href="admin.php?page=aabcore-cache-premium"></a></div>
                                                </div>
                                                <div class="cache-cdn widget-content-right">
                                                    <div class="cache-cdn widget-numbers text-danger"></div>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-progress-wrapper">
                                                <div class="cache-cdn progress-bar-sm progress-bar-animated-alt progress">
                                                    <div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="65" aria-valuemin="0" aria-valuemax="100" style="width: 99%;"></div>
                                                </div>
                                                <div class="cache-cdn progress-sub-label">
                                                    <div class="cache-cdn sub-label-left"></div>
                                                    <div class="cache-cdn sub-label-right"></div>
                                                </div>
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
     new Aabcore_support();