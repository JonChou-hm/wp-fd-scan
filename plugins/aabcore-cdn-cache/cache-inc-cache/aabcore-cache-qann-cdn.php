<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

 
class Aabcore_announce{

    public function __construct() {
 
    }

     Public function aabcore_cache_announce(){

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

                            <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2 class="cache-cdn"><b>Announce</b></h2><br>
                                    </div>
                                </div>
                            </div>

                      

                        <div class="cache-cdn tab-content" style="padding:15px;">
                            <div class="cache-cdn tab-pane tabs-animation fade show active TabsAnimation-appear-active" id="tab-content-0" role="tabpanel" aria-labelledby="tab-0">
                                <div class="cache-cdn row">
                                    <div class="cache-cdn col-lg-6-" style="width:100%;"><br>
                                        <div class="cache-cdn card-shadow-info main-card mb-3 card- animated fadeInUp">
                                            <ul class="cache-cdn list-group list-group-flush">
                                                


<div id="demo"></div>
                                                
</ul>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                              
 </div>



                            <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>


</div>

                       


<?php
     }}
new Aabcore_announce();