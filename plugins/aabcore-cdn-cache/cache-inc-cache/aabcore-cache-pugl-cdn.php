<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Aabcore_fi_cache_Cdn_Cache {

    public function __construct() { 
       
     add_action('wp_ajax_aabcore_cache_my_cache', array($this, 'aabcore_ajax_purge_my_cache'));
     add_action('wp_ajax_aabcore_cache_all_cache', array($this, 'aabcore_ajax_purge_myall_cache'));
    
    }

    public function aabcore_ajax_purge_my_cache() {
    
       $aabcore_cache_cdn_cache_si_cache=new Aabcore_rd_cache_Cdn_Cache();
       $aabcore_cache_cdn_cache_si_cache->aabcore_ajax_purge_my_cache();
    }

    public function aabcore_ajax_purge_myall_cache() {
    
       $aabcore_cache_cdn_cache_sin_cache=new Aabcore_rd_cache_Cdn_Cache();
       $aabcore_cache_cdn_cache_sin_cache->aabcore_ajax_purge_myall_cache();
    }

    public function aabcore_cnd_cache_fi_cache() {

       ?>
 
                   <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Purge Cache</b></h2><br>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Purge All Cache </b></h5></div>
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore_cache_allst_cache">Click to purge all cache</p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache-"></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
 
            <p>
                <label>URLs to purge</label><br>
                <input type="hidden" id="aabcore_cache_all_cache"  placeholder="cache">
            </p>
            <p><button id="aabcore-cache-btna" class="cache-cdn button button-secondary">Purge All URLs</button></p>
                                                           
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Purge All Cache</div>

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

        <?php /* ?>
 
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
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            <p id="aabcore_cache_myst_cache">Purge Specific URL</p>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache-"></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
            <p>
                <label>URL to purge</label><br>
                <input type="text" id="aabcore_cache_my_cache"  placeholder="https://yoursite.com/page/" class="cache-cdn form-control">
            </p>
            <p><button id="aabcore-cache-btnb" class="cache-cdn button button-secondary">Purge Specific URL</button></p>
                                                           
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Purge Specific URL</div>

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
        <?php */ ?>
 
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
                                                                <div class="cache-cdn widget-subheading">Use these controls to enable cache/disable cache features.</div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;"><br>
<button class="cache-cdn mb-2 me-2 btn-transition btn btn-outline-warning">Only available in Premium version 🔒</button>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_ten_cache_cdn_cache-s-cache-">⭐</strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
            <p>
                <label>URL to purge</label><br>
                <input type="text" id="aabcore_cache_myi_cache"  placeholder="https://yoursite.com/page/" class="cache-cdn form-control">
            </p>
            <p><button id="aabcore-cache-btnb" class="cache-cdn button button-secondary">Purge Specific URL</button></p>
                                                           
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Purge Specific URL</div>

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
                                                                <div class="cache-cdn widget-heading"><h5><b>Support </b></h5></div>
                                                                <div class="cache-cdn widget-subheading"></div>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right">
                                                                <div class="cache-cdn widget-numbers text-success"></div>
                                                            </div>
                                                        </div>
                                                        <br><br>
                                                        <div class="cache-cdn widget-content-wrapper aabc-toggle-group" style="background:;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">Email Us :
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-">aabcore@gmail.com</div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
          
                                                           
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"></div>

                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_ten_cache_cdn_cache-txt-cache-"></div>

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
  
}new Aabcore_fi_cache_Cdn_Cache();