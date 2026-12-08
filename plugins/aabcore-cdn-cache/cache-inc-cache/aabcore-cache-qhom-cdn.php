<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_home{

    public function __construct() {

    }

     Public function aabcore_cache_home(){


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
<br><br><br>

<div class="cache-cdn container-fluid" id="grad11">
    <div class="cache-cdn row justify-content-center mt-0"  style="border:#fff 3px solid;padding:40px 0 40px 0;border-radius:10px;"><!--
        <div class="cache-cdn col-11 col-sm-9 col-md-7 col-lg-6 text-center p-0 mt-3 mb-2">-->
            <div class="cache-cdn cardc- px-0= pt-4= pb-0= mt-3= mb-3=" style="width:100%;text-align:center;">
                <h2><strong>Abcore Cache Tour</strong></h2>
                <p>Cache Plugin with Free CDN</p>
                <div class="cache-cdn row">
                    <div class="cache-cdn col-md-12 mx-0">
                        <form id="msform">
                            <!-- progressbar -->
                            <ul id="progressbar">
                                <li class="cache-cdn active" id="account"><strong>Cache</strong></li>
                                <li id="personal"><strong>CDN</strong></li>
                                <li id="payment"><strong>Purge</strong></li>
                                <li id="confirm"><strong>Finish</strong></li>
                            </ul>
                            <!-- fieldsets -->
                            <fieldset>
                                <div class="cache-cdn form-card">
                                    <h2 class="cache-cdn fs-title">Aabcore Cache Plugin</h2>
                                    <p>A cache plugin stores ready-made versions of your website pages, so the server doesn’t have to rebuild them every time someone visits. This reduces server load, speeds up page delivery, and improves the user experience—especially during high traffic. Most cache plugins also optimize CSS, JavaScript, and images, helping pages load faster and more smoothly.</p>


   
<!--
                                    <input type="email" name="email" placeholder="Email Id"/>
                                    <input type="text" name="uname" placeholder="UserName"/>
                                    <input type="password" name="pwd" placeholder="Password"/>
                                    <input type="password" name="cpwd" placeholder="Confirm Password"/> -->
                                </div>
                                <input type="button" name="next" class="cache-cdn next action-button" value="Next Step"/>
                            </fieldset>
                            <fieldset>
                                <div class="cache-cdn form-card">
                                    <h2 class="cache-cdn fs-title">Free CDN</h2><h4 >Content Delivery Network</h4>

   <p>Works alongside your cache plugin by distributing your website’s content across a global network of servers. When a visitor opens your site, Cloudflare delivers content from the nearest location, reducing latency and improving load times worldwide. The free plan also includes basic DDoS protection, SSL security, and smart caching for static files.</p>
<!--
                                    <input type="text" name="fname" placeholder="First Name"/>
                                    <input type="text" name="lname" placeholder="Last Name"/>
                                    <input type="text" name="phno" placeholder="Contact No."/>
                                    <input type="text" name="phno_2" placeholder="Alternate Contact No."/>-->
                                </div>
                                <input type="button" name="previous" class="cache-cdn previous action-button-previous" value="Previous"/>
                                <input type="button" name="next" class="cache-cdn next action-button" value="Next Step"/>
                            </fieldset>
                            <fieldset>
                                <div class="cache-cdn form-card">
                                    <h2 class="cache-cdn fs-title">Purge</h2>
                                   
                                    <p>Clears all cached data created by this plugin to ensure the latest content and settings are used.</p>
                                    <p>Use this to remove stored cache and force the plugin to regenerate fresh data.</p>
                                </div>
                                <input type="button" name="previous" class="cache-cdn previous action-button-previous" value="Previous"/>
                                <input type="button" name="make_payment" class="cache-cdn next action-button" value="Confirm"/>
                            </fieldset>
                            <fieldset>
                                <div class="cache-cdn form-card">
                                    <h2 class="cache-cdn fs-title text-center">Success !</h2>
                                    <br><br><center>
                                    <div class="cache-cdn row justify-content-center">
                                        <div class="cache-cdn col-3">
                                        <h1>✅</h1><br><br><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process" class="cache-cdn mb-2 mr-2 btn btn-success">
                                        Next to Process</a>
                                        </div>
                                    </div></center>
                                    <br><br>
                                    <div class="cache-cdn row justify-content-center">
                                        <div class="cache-cdn col-7 text-center">
                                            <h5>You Have Successfully completed the tour.</h5>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </form>
                    </div>
                </div>
            </div>
        </div>
</div><br><br>

</div>
</div>
</div>
</div>

<?php
     }}
     new Aabcore_home();