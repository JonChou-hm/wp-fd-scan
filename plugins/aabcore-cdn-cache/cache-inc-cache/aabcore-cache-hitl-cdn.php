<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Aabcore_fo_cache_Cdn_Cache {

    private $aabcore_cache_cache_onc_cdn ='on';
    private $aabcore_cache_cache_offc_cdn ='off';

    public function __construct() {
        
       add_action('wp_ajax_aabcore_cache_cf_cache_cs_cache', array($this, 'aabcore_cache_cs_cache_cdn'));
       add_action('wp_ajax_aabcore_cache_cf_cache_js_cache', array($this, 'aabcore_cache_js_cache_cdn'));
    
    }

    public function aabcore_cache_cs_cache_cdn() {

       $vv=new Aabcore_rd_cache_Cdn_Cache();
       $vv->aabcore_cache_cs_cache_cdn();       
    }

    public function aabcore_cache_js_cache_cdn() {

       $vvb=new Aabcore_rd_cache_Cdn_Cache();
       $vvb->aabcore_cache_js_cache_cdn();
    }

    public function aabcore_cnd_cache_fo_cache() {
    
   $aabcore_cache_ten_cache_cdn_cache_op = get_option('aabcore_cache_ten_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_ten_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_ten_cache_cdn_cache')=== 'on' ) ? 'checked' : '';

   ?>
       
                   <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Cache Hit / Miss</b></h2><br>
                                    </div>
                                </div>
                            </div>



<div class="cache-cdn row animated fadeInUp cdn-cache_cdn=">
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h5><b>Cloud CDN - Cache Hit / Miss </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">You can use it or ignore it.<br>Forever-Free Lightning-Fast Cloud CDN.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>



                                                        <div class="cache-cdn widget-content-wrapper- aabc-toggle-group" style="background:;">
    <center>
   <a href="https://aabcore.co.in/cache/cloud-cdn.php"><button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning" style='border:green solid 1px;'><span style='color:green;'>Documentation</span></button></a>

   </center>
    </div>

                            

<div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                    
                <label class="cache-cdn aabcore-cache-swit-cache=">
  Faster Content Delivery<br>Reduced Origin Server Load<br>Improved Website Performance<br>Reduced Latency<br>Web integration api<br>Cache purge<br>Setup takes 10 minutes
                    
                </label>
                                                            </div>
                                                            
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;background:;">
                                                                <div class="cache-cdn widget-numbers text-success- cache-hit-cache-cdn-clouda-" style="background:;height:;width:;color:blue;font-size:90px;"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache=">☁</strong></div>
                                                            </div>
                                                        </div>




                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php //if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" style="width: 100%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php //}else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-green" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>
                                                <?php //} ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Benefits of Cloud CDN Cache Hit</div>
                                                <?php 
                                                   if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache">99%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache">99%</div>
                                                <?php } ?>
                                                            </div>
                                                            <br><br>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"><a href="https://aabcore.co.in/cache/cloud-signup.php">Setup takes 10 minutes</a></div>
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
                                        <div class="cache-cdn cache-hit-cache-cdn" id="world-map-gdp" style="width: 100%; height:600px;background:;"></div>
                                    </div>
                                </div>
                            </div>
</div>



















<div class="cache-cdn row animated fadeInUp cdn-cache_cdn">
                            <div class="cache-cdn col-lg-6">
                                <div class="cache-cdn card-shadow-info main-card mb-3 card pad-cache">
                                          <ul class="cache-cdn list-group list-group-flush">
                                            <li class="cache-cdn list-group-item">
                                                <div class="cache-cdn widget-content p-0">
                                                    <div class="cache-cdn widget-content-outer">
                                                        <div class="cache-cdn widget-content-wrapper">
                                                            <div class="cache-cdn widget-content-left">
                                                                <div class="cache-cdn widget-heading"><h5><b>Cache Hit / Miss </b></h5></div>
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
            data-option="aabcore_cache_tena_cache_cdn_cache" <?php echo esc_html($aabcore_cache_ten_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;background:;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_ten_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_ten_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache Hit / Miss</div>
                                                <?php 
                                                   if ($aabcore_cache_ten_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache">15%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache">15%</div>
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
                                        <div class="cache-cdn cache-hit-cache-cdn" id="world-map-gdp" style="width: 100%; height:600px;background:;"></div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Disk Cache Size </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore-cache-cs-cache-cdn">Click to see cache size </p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache-"></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
   
                <input type="hidden" id="aabcore-cache-url-cache-ula" value="2" style="width:400px;">
            <p><button id="aabcore-cache-cdn-cs-btn" class="cache-cdn button button-secondary">Cache Size</button></p>
                                                           
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache Size</div>

                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache-"></div>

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
                                                                <div class="cache-cdn widget-heading"><h5><b>Disk Cache File Count </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore-cache-js-cache-cdn">Click to see cache file count</p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache-"></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                <input type="hidden" id="aabcore-cache-url-cache-ulb" value="2" style="width:400px;">
            <p><button id="aabcore-cache-cdn-js-btn" class="cache-cdn button button-secondary">Cache File Count</button></p>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Cache File Count</div>

                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache-"></div>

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

        <?php
    }
  
}new Aabcore_fo_cache_Cdn_Cache();