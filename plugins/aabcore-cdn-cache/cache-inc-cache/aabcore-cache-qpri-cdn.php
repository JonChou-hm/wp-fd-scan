<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_price{

    public function __construct() {

    }

     Public function aabcore_cache_price(){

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
   
?>

          <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>



                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Aabcore Premium</b></h2><br>
                                    </div>
                                </div>
                            </div>

<section>
  <div class="cache-cdn container py-5 animated fadeInUp">

    <!-- 
    <header class="cache-cdn text-center mb-5 text-white">
      <div class="cache-cdn row">
        <div class="cache-cdn col-lg-7 mx-auto">
          <h1>Aabcore Premium</h1>
          <p>Cache Premium</a></p>
        </div>
      </div>
    </header>
     -->



    <div class="cache-cdn row text-center align-items-end">
      <!-- Pricing Table-->
      <div class="cache-cdn col-lg-4 mb-5 mb-lg-0">
        <div class="cache-cdn bg-white p-7 rounded-lg shadow">
          <h1 class="cache-cdn h6 text-uppercase font-weight-bold mb-4">Basic</h1>
          <h2 class="cache-cdn h1 font-weight-bold">Free<br><span class="cache-cdn text-small font-weight-normal ml-2"><b>Free <br>Licence Free<br>/ Unlimited</b></span></h2>

          <div class="cache-cdn custom-separator my-4 mx-auto bg-primary"></div>

          <ul class="cache-cdn list-unstyled my-5 text-small text-left">
            <li class="cache-cdn mb-3">
              ✅ Cache engine active.</li>
            <li class="cache-cdn mb-3">
              ✅ Free CDN active.</li>
            <li class="cache-cdn mb-3">
              ✅ Disk cache active.</li>
            <li class="cache-cdn mb-3">
              ✅ Cache 404 page control.</li>
           
            <li class="cache-cdn mb-3 text-muted">
              
              <del></del><br>
            </li>
            <li class="cache-cdn mb-3 text-muted">
              
              <del></del><br>
            </li>
            <li class="cache-cdn mb-3 text-muted">
              
              <del></del><br>
            </li>
            <li class="cache-cdn mb-3 text-muted">
              
              <del></del><br>
            </li>
          </ul>
          <a class="cache-cdn btn btn-primary btn-block p-2 shadow rounded-pill" style="color:#fff;">Free</a>
        </div>
      </div>
      <!-- END -->






    </div>
  </div>
</section>
                                                   
<?php
     }}
     new Aabcore_price();