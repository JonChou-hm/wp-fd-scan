<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Aabcore_Af_cache_cdn_cache {

    private $acheFile = "";
    private $data = "";
    private $links = [];
    private $aabcore_cache_cache_onc_cdn ='on';
    private $aabcore_cache_cache_offc_cdn ='off';
    private $acto_cache="y_cache";

    public function __construct() {
      
    }
 
    public function aabcore_ar_cache_cdn_cache() {

    if (isset($_POST['act_cache'])) {
        if ( ! isset( $_POST['act_cache_once'] ) || ! wp_verify_nonce( sanitize_textarea_field(wp_unslash($_POST['act_cache_once'])), 'aabcore_act_settings' ) ) {
        return;
    }}

    wp_nonce_field( 'aabcore_act_settings', 'act_cache_once' );
    $act_cache = isset($_GET['act_cache']) ? sanitize_text_field(wp_unslash($_GET['act_cache'])) : 'y_cache';
    
       ?>

<ul class="cache-cdn body-tabs body-tabs-layout tabs-animated body-tabs-animated nav">
                            <li class="cache-cdn nav-item-" style="float: left;">
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache === 'a_cache' || $act_cache === $this->acto_cache) {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="false" onclick="aabopenmain(event, 'Cache_CDN_az_cache')">
                                    <span>Cache</span>
                                </a>
                            </li>

                            <li class="cache-cdn nav-item" style="float: left;">
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='b_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">
                                    <span>Settings</span>
                                </a>
                            </li>

                            <li class="cache-cdn nav-item" style="float: left;" >
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='c_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_cz_cache')">
                                    <span>Header</span>
                                </a>
                            </li>

                            <li class="cache-cdn nav-item" style="float: left;" >
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='d_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_dz_cache')">
                                    <span>CDN</span>
                                </a>
                            </li>

                            <li class="cache-cdn nav-item" style="float: left;" >
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='e_cache') {echo 'tab-0';} ?>" data-toggle="tab" aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_ez_cache')">
                                    <span>Hit</span>
                                </a>
                            </li>

                            <li class="cache-cdn nav-item" style="float: left;">
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='f_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_fz_cache')">
                                    <span>Purge</span>
                                </a>
                            </li>



<li class="cache-cdn nav-item" style="float: left;" >
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache === 'g_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_gz_cache')">
                                    <span>Premium</span>
                                </a>
                            </li>

<li class="cache-cdn nav-item" style="" >
                                <a role="tab" class="cache-cdn nav-link aabctablinkmain" id="<?php if ($act_cache ==='h_cache') {echo 'tab-0';} ?>" data-toggle="tab"  aria-selected="true" onclick="aabopenmain(event, 'Cache_CDN_hz_cache')">
                                    <span>Users</span>
                                </a>
                            </li>
     
                        </ul>

   <?php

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

<div id="Cache_CDN_az_cache" class="cache-cdn aabcoretabconmain">

                        <div class="cache-cdn tab-content" >                    
                           <div class="cache-cdn tab-pane== tabs-animation fade active show" id="tab-content-1" role="tabpanel">

                  <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>
                               
                            <div class="cache-cdn aabcoretabconmain1" id="Cache_CDN_az_cache1">


                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Cache System Info</b></h2><br>
                                    </div>
                                </div>
                            </div>



                            <div class="cache-cdn row animated fadeInUp">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card=">



                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Enable page caching</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php 
                                                   if ($aabcore_cache_one_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_one_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_one_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                 </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_one_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_one_cache_cdn_cache-pan-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_one_cache_cdn_cache-pan-cache" style="display:none1;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')"><span style='color:green;'>35% -</span> Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_one_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_one_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_one_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
  


                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Background Tasks</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php
                                                   if ($aabcore_cache_thr_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_thr_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_thr_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_thr_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_thr_cache_cdn_cache-pan-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_thr_cache_cdn_cache-pan-cache" style="display:none;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">15% Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_thr_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_thr_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_thr_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
  


                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Cloudflare Free CDN</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php
                                                   if ($aabcore_cache_for_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_for_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_for_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_for_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_cache-botl-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_dz_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_cache-botl-cache" style="display:none;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_dz_cache')">Click to Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_for_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_for_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_for_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>



                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Disk Cache Hit</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php
                                                   if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_ten_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_ten_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_ten_cache_cdn_cache-pan-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_ez_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_ten_cache_cdn_cache-pan-cache" style="display:none;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_ez_cache')">Click to Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_ten_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_ten_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>



                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Gzip Compression</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php
                                                   if ($aabcore_cache_eig_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_eig_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_eig_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_eig_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_eig_cache_cdn_cache-pan-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_cz_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_eig_cache_cdn_cache-pan-cache" style="display:none;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_cz_cache')">Click to Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_eig_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_eig_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_eig_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>



                                 <div class="cache-cdn col-lg-6= col-xl-4-">
                                    <div class="cache-cdn card-shadow-success card mb-3 widget-content">
                                        <div class="cache-cdn widget-content-wrapper">
                                            <div class="cache-cdn widget-content-left">
                                                <div class="cache-cdn widget-heading">Object Caching</div>
                                                <div class="cache-cdn widget-subheading">
                                                <?php
                                                   if ($aabcore_cache_six_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_six_cache_cdn_cache-on-cache" class="cache-cdn cache_green">Enable<?php }else{ ?>
                                                         <span id="aabcore_cache_six_cache_cdn_cache-on-cache" class="cache-cdn cache_red">OFF<?php } ?></span>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers- text-success">
                                                <?php if ($aabcore_cache_six_cache_cdn_cache_op === $this->aabcore_cache_cache_offc_cdn) { ?>
  <button id="aabcore_cache_six_cache_cdn_cache-pan-cache" class="cache-cdn mb-2 me-2 btn- btn-outline-2x btn-outline-warning disabled bt_ecck" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">Click to Active</button>
                                                <?php }else{ ?>
  <button id="aabcore_cache_six_cache_cdn_cache-pan-cache" style="display:none;" class="cache-cdn mb-2 me-2 btn btn-outline-2x btn-outline-warning disabled" onclick="aabopenmain(event, 'Cache_CDN_bz_cache')">Click to Active</button><?php } ?>
                                                </div>
                                            </div>
                                            <div class="cache-cdn widget-content-right">
                                                <div class="cache-cdn widget-numbers text-success">
                                                <?php
                                                   if ($aabcore_cache_six_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                         <span id="aabcore_cache_six_cache_cdn_cache-tw-cache">✅</span><?php }else{ ?>
                                                         <span id="aabcore_cache_six_cache_cdn_cache-tw-cache">❌</span><?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                </div>

</div>

                                <div class="cache-cdn col-md-6">


                                    <div class="cache-cdn card-shadow-success main-card mb-3 card mai-cache">
                                        <div class="cache-cdn card-body pad-cache">
                                            <ul class="cache-cdn list-group">
                                              
                                               
                                               
                                            </ul>
                                        </div>
                                    </div>
</div>

</div></div></div></div>

</div>

<div id="Cache_CDN_bz_cache" class="cache-cdn aabcoretabconmain">

<div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card=">                                     
                                    <h2><b>Settings</b></h2><br>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Enable page caching </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>


     <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'>99.99% </span> Available in Premium version 🔒</button></a>

   </center>
    </div>


                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_one_cache_cdn_cache" <?php echo esc_html($aabcore_cache_one_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-left" style="background:;">
<strong>FREE 35%</strong>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_one_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_one_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_one_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="35" aria-valuemin="0" aria-valuemax="100" style="width: 35%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="35" aria-valuemin="0" aria-valuemax="100" style="width: 35%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache limit</div>
                                                <?php 
                                                   if ($aabcore_cache_one_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">35%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
<!-- -->
                            <div class="cache-cdn col-lg-6 animated fadeInUp">
                                <div class="cache-cdn main-card mb-3 card card-shadow-info">
                                    <div class="cache-cdn card-body" style="padding:0px;margin:20px 0 20px 0px;">
                                        <div class="cache-cdn cache-cdn-cache-cdn" id="world-map-gdp" style="width: 100%; height: 285px;background:;"></div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Full website enable caching </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>

    

     <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'></span>Premium version 🔒</button></a>

   </center>
    </div>



                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                   <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_twoaaaa_cache_cdn_cache" >
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>



</div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_one_cache_cdn_cache-s-cache-">Off</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_onedwc_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Full website caching</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">15%</div>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Minify - HTML </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>



     


     <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'></span>Premium version 🔒</button></a>

   </center>
    </div>


                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_onedc_cache_cdn_cache" >
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>


</div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_onefv_cache_cdn_cache-s-cache-">Off</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Minify - HTML</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">15%</div>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Minify - CSS </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>



     

     <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'></span>Premium version 🔒</button></a>

   </center>
    </div>



                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                   <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_onedcd_cache_cdn_cache" >
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>



</div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_onewrrg_cache_cdn_cache-s-cache-">Off</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Minify - CSS</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">15%</div>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Minify - JS </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>



     

     <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="admin.php?page=aabcore-cache-premium"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'></span>Premium version 🔒</button></a>

   </center>
    </div>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache cdn-cache_cdn" style="display:none;" 
            data-option="aabcore_cache_onefhf_cache_cdn_cache" >
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>

</div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_onekigf_cache_cdn_cache-s-cache-">Off</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_one_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Minify - JS</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_one_cache_cdn_cache-txt-cache">15%</div>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Cache - Logged-in Users </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_two_cache_cdn_cache" <?php echo esc_html($aabcore_cache_two_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_two_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_two_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_two_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_two_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_two_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_two_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_two_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Logged-in Users</div>
                                                <?php 
                                                   if ($aabcore_cache_two_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_two_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_two_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Cache - New Post </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_thr_cache_cdn_cache" <?php echo esc_html($aabcore_cache_thr_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_thr_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_thr_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_thr_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_thr_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_thr_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_thr_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_thr_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">New Post</div>
                                                <?php 
                                                   if ($aabcore_cache_thr_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_thr_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_thr_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Update Post </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_fou_cache_cdn_cache" <?php echo esc_html($aabcore_cache_fou_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_fou_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_fou_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_fou_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fou_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fou_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fou_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fou_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Update Post</div>
                                                <?php 
                                                   if ($aabcore_cache_fou_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_fou_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_fou_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Change Themes </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_fiv_cache_cdn_cache" <?php echo esc_html($aabcore_cache_fiv_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_fiv_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_fiv_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_fiv_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fiv_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fiv_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fiv_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_fiv_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Change Themes</div>
                                                <?php 
                                                   if ($aabcore_cache_fiv_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_fiv_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_fiv_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Object Caching </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_six_cache_cdn_cache" <?php echo esc_html($aabcore_cache_six_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_six_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_six_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_six_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_six_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_six_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_six_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_six_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Object Caching</div>
                                                <?php 
                                                   if ($aabcore_cache_six_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_six_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_six_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Set Disk Cache Time </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-select-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <br>
                                                            <?php $select_one = get_option( 'cache_ti_cdn_cache', 'Select ' ); ?>
<strong id="cache_ti_cdn_cache-status"> ✅ <?php echo esc_html($select_one ); ?></strong> - seconds caching time
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_sev_cache_cdn_cache-s-cache-">ON</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">
    <select id="aab-cache-cdn-caching" data-option="cache_ti_cdn_cache" class="cache-cdn mb-2 mr-2 dropdown-toggle btn btn-outline-secondary-" style="text-align:left;">
            <option value='0'>Select Caching Time</option>
    <?php
     $cache_c_cache= new Aabcore_cache_on_cache();
     if ($cache_c_cache->Aabcore_cache_ona_cache() <> "") {
     $d_cache = json_decode($cache_c_cache->Aabcore_cache_ona_cache(), true);
    foreach ( $d_cache as $it_cache) {
        $t_cache_cache = esc_html( $it_cache['t_cache_cache'] );
        $cache_p_cache = esc_html( $it_cache['cache_cdn'] ); 
        echo "<option value='". esc_html( $cache_p_cache)."' ". selected( $select_one, $cache_p_cache ) ." >".esc_html( $cache_p_cache)." - ".esc_html( $t_cache_cache)."</option>";
    }}
    ?>
    </select>
                                                            </div>


                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Disk Cache Time</div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache-">99.99%</div>
                                                            </div>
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
                                                                <div class="cache-cdn widget-heading">Cache 404 page :</div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    <br>
                <label class="cache-cdn aabcore-cache-swit-cache">
  <input type="checkbox" class="cache-cdn aabcore-cache-togg-cache" 
            data-option="aabcore_cache_sev_cache_cdn_cache" <?php echo esc_html($aabcore_cache_sev_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_sev_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_sev_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_sev_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_sev_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_sev_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_sev_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_sev_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache 404 page</div>
                                                <?php 
                                                   if ($aabcore_cache_sev_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache">15%</div>
                                                <?php } ?>
                                                            </div>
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
<!-- -->
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn main-card mb-3 card">
                                    <div class="cache-cdn card-body">
                                        
                                    </div>
                                </div>
                            </div>


</div>








            
<br><br>
<hr>

</div>

<div id="Cache_CDN_cz_cache" class="cache-cdn aabcoretabconmain">
    
    
    
<?php 

$nd_cache_cache = new Aabcore_nd_cache_Cdn_Cache(); 
$nd_cache_cache->aabcore_cnd_cache_nd_cache();

?>




</div>




<div id="Cache_CDN_dz_cache" class="cache-cdn aabcoretabconmain">
 
<?php
$rd_cache_cache = new Aabcore_rd_cache_Cdn_Cache(); 
$rd_cache_cache->aabcore_cnd_cache_rd_cache();
?>
</div>





    <div id="Cache_CDN_ez_cache" class="cache-cdn aabcoretabconmain">
    
<?php
$fo_cache_cache = new Aabcore_fo_cache_Cdn_Cache(); 
$fo_cache_cache->aabcore_cnd_cache_fo_cache();
?>


</div>


<div id="Cache_CDN_fz_cache" class="cache-cdn aabcoretabconmain">

<?php

$fi_cache_cache = new Aabcore_fi_cache_Cdn_Cache(); 
$fi_cache_cache->aabcore_cnd_cache_fi_cache();

?>

</div>



<div id="Cache_CDN_gz_cache" class="cache-cdn aabcoretabconmain">

<?php

$fm_cache_price = new Aabcore_price(); 
$fm_cache_price->aabcore_cache_price();

?>

</div>




<div id="Cache_CDN_hz_cache" class="cache-cdn aabcoretabconmain">

<?php

$fm_cache_price = new Aabcore_users(); 
$fm_cache_price->aabcore_cache_users();

?>

</div>

        <?php

    }



  
}new Aabcore_Af_cache_cdn_cache();