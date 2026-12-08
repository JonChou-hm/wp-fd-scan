<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Aabcore_nd_cache_Cdn_Cache {

    private $aabcore_cache_cache_onc_cdn ='on';
    private $aabcore_cache_cache_offc_cdn ='off';


    public function __construct() {
        
           }

    public function aabcore_cnd_cache_nd_cache() {

   $aabcore_cache_eig_cache_cdn_cache_op = get_option('aabcore_cache_eig_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_nin_cache_cdn_cache_op = get_option('aabcore_cache_nin_cache_cdn_cache', 'off'); // default 'off'
   $aabcore_cache_eig_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_eig_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
   $aabcore_cache_nin_cache_cdn_cache_ck  = ( get_option( 'aabcore_cache_nin_cache_cdn_cache')=== 'on' ) ? 'checked' : '';
      
       ?>

          <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>

                            <div class="cache-cdn row">
                                <div class="cache-cdn col-md-6">
                                    <div class="cache-cdn main-card mb-3 card-">                                     
                                    <h2><b>Header Info</b></h2><br>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Gzip Compression </b></h5></div>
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
            data-option="aabcore_cache_eig_cache_cdn_cache" <?php echo esc_html($aabcore_cache_eig_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_eig_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_eig_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_eig_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_eig_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_eig_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_eig_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_eig_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Gzip Compression</div>
                                                <?php 
                                                   if ($aabcore_cache_eig_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_eig_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_eig_cache_cdn_cache-txt-cache">15%</div>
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
                                                                <div class="cache-cdn widget-heading"><h5><b>Browser Caching </b></h5></div>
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
            data-option="aabcore_cache_nin_cache_cdn_cache" <?php echo esc_html($aabcore_cache_nin_cache_cdn_cache_ck); ?>>
                    <span class="cache-cdn asbcore-cache-slid-cache"></span>
                </label>
                                                            </div>
                                                            <div class="cache-cdn widget-content-right" style="margin-right:20px;">
                                                                <div class="cache-cdn widget-numbers text-success-"><strong id="aabcore_cache_nin_cache_cdn_cache-s-cache"><?php echo esc_html($aabcore_cache_nin_cache_cdn_cache_op); ?></strong></div>
                                                            </div>
                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                <?php if ($aabcore_cache_nin_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_nin_cache_cdn_cache-primary-cache">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_nin_cache_cdn_cache-warning-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                <?php }else{ ?>
                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_nin_cache_cdn_cache-warning-cache">
<div class="cache-cdn progress-bar bg-warning" role="progressbar" aria-valuenow="15" aria-valuemin="0" aria-valuemax="100" style="width: 15%;"></div>
                                                            </div>

                                                            <div class="cache-cdn progress-bar-xs progress" id="aabcore_cache_nin_cache_cdn_cache-primary-cache" style="display:none;">
<div class="cache-cdn progress-bar bg-success" role="progressbar" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100" style="width: 85%;"></div>
                                                            </div>
                                                <?php } ?> 
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left">Browser Caching</div>
                                                <?php 
                                                   if ($aabcore_cache_nin_cache_cdn_cache_op === $this->aabcore_cache_cache_onc_cdn) { ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_nin_cache_cdn_cache-txt-cache">85%</div>
                                                <?php }else{ ?>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_nin_cache_cdn_cache-txt-cache">15%</div>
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
                                                        <div class="cache-cdn widget-content-wrapper aabc-select-group" style="border-radius:5px;padding:10px;border:1px solid green;color:#ccc;">
                                                            <div class="cache-cdn widget-content-left" style="background:;">
                                                            
  <?php
  $n_cache_aa_cache = get_option( 'aabc_cache_a_cache', '' );
  $n_cache_ab_cache = get_option( 'aabc_cache_b_cache', '' );
  $n_cache_ac_cache = get_option( 'aabc_cache_c_cache', '' );
  $n_cache_ad_cache = get_option( 'aabc_cache_d_cache', '' );

  
?>
            <b for="tms-select-two">header("Cache-Control: <br>
 <span id="aabc_cache_a_cache-sta-cache"><?php echo esc_attr( $n_cache_aa_cache); ?></span>
  <span id="aabc_cache_b_cache-sta-cache"><?php echo esc_attr( $n_cache_ab_cache); ?></span>
  <span id="aabc_cache_c_cache-sta-cache"><?php echo esc_attr( $n_cache_ac_cache); ?></span>
 <span id="aabc_cache_d_cache-sta-cache"><?php echo esc_attr( $n_cache_ad_cache); ?></span>");
 </b>
                                                            </div>

                                                        </div>
                                                        <div class="cache-cdn widget-progress-wrapper">
                                                            <div class="cache-cdn progress-bar-xs progress1">
    <br><br>
<span id="aabc_cache_a_cache-stas-cache"><?php echo esc_attr( $n_cache_aa_cache); ?></span>
    <br><br>


            <select id="aabc-cache-cla-cache" data-option="aabc_cache_a_cache" class="cache-cdn mb-2 mr-2 dropdown-toggle btn btn-outline-secondary-" style="text-align:left;">
                
          <option value="" >Nothing</option>

<?php

     $cache_c_cache= new Aabcore_cache_on_cache_ia();
     
  if ($cache_c_cache->aabcore_cache_ona_cache_ia() <> "") {

    $a_cache = json_decode($cache_c_cache->aabcore_cache_ona_cache_ia(), true);

    foreach ( $a_cache as $ia_cache) {
        $a_cache_cache = esc_html( $ia_cache['a_cache_cache_a'] );
        $u_cache_a_cache = esc_html( $ia_cache['a_cache_cdn'] ); 

     echo "<option value='".esc_html( $u_cache_a_cache)."' ". selected( $n_cache_aa_cache, $u_cache_a_cache ) ." >" . esc_html( $u_cache_a_cache)."</option>";
    
}}
   ?>



         </select>
                                                            </div>



                                                            <div class="cache-cdn progress-bar-xs progress1">

    <br><br>
   <span id="aabc_cache_b_cache-stas-cache"><?php echo esc_html( $n_cache_ab_cache); ?></span>
    <br><br>


            <select id="aabc-cache-clb-cache" data-option="aabc_cache_b_cache" class="cache-cdn mb-2 mr-2 dropdown-toggle btn btn-outline-secondary-" style="text-align:left;">
                <option value="" >Nothing</option>
<?php

     $cache_c_cache= new Aabcore_cache_on_cache_ib();
     
  if ($cache_c_cache->aabcore_cache_ona_cache_ib() <> "") {

    $b_cache = json_decode($cache_c_cache->aabcore_cache_ona_cache_ib(), true);

    foreach ( $b_cache as $ib_cache) {
        $b_cache_cache = esc_html( $ib_cache['b_cache_cache_b'] );
        $u_cache_b_cache = esc_html( $ib_cache['b_cache_cdn'] ); 

        echo "<option value=' ".esc_html( $u_cache_b_cache)."' ". selected( $n_cache_ab_cache, $u_cache_b_cache ) ." >" . esc_html( $u_cache_b_cache)."</option>";
    
}}
   ?>
            </select>

                                                            </div>
                                                            <div class="cache-cdn progress-bar-xs progress1">
    <br><br>
   <span id="aabc_cache_c_cache-stas-cache"><?php echo esc_html( $n_cache_ac_cache); ?></span>
    <br><br>



            <select id="aabc-cache-clc-cache" data-option="aabc_cache_c_cache" class="cache-cdn mb-2 mr-2 dropdown-toggle btn btn-outline-secondary-" style="text-align:left;">
                <option value="" >Nothing</option>
<?php

     $cache_c_cache= new Aabcore_cache_on_cache_ic();
     
  if ($cache_c_cache->aabcore_cache_ona_cache_ic() <> "") {

    $c_cache = json_decode($cache_c_cache->aabcore_cache_ona_cache_ic(), true);

    foreach ( $c_cache as $ic_cache) {
        $c_cache_cache = esc_html( $ic_cache['c_cache_cache_c'] );
        $u_cache_c_cache = esc_html( $ic_cache['c_cache_cdn'] ); 

        echo "<option value='".esc_html( $u_cache_c_cache)."' ". selected( $n_cache_ac_cache, $u_cache_c_cache ) ." >" . esc_html( $u_cache_c_cache)."</option>";
    
}}
   ?>
            </select>


                                                            </div>
                                                            <div class="cache-cdn progress-bar-xs progress1">



    <br><br>
<span id="aabc_cache_d_cache-stas-cache"><?php echo esc_html( $n_cache_ad_cache); ?></span>
    <br><br>


            <select id="aabc-cache-cld-cache" data-option="aabc_cache_d_cache" class="cache-cdn mb-2 mr-2 dropdown-toggle btn btn-outline-secondary-" style="text-align:left;">
                <option value="" >Nothing</option>
<?php

     $cache_c_cache= new Aabcore_cache_on_cache_id();
     
  if ($cache_c_cache->aabcore_cache_ona_cache_id() <> "") {

    $d_cache = json_decode($cache_c_cache->aabcore_cache_ona_cache_id(), true);

    foreach ( $d_cache as $id_cache) {
        $d_cache_cache = esc_html( $id_cache['d_cache_cache_d'] );
        $u_cache_d_cache = esc_html( $id_cache['d_cache_cdn'] ); 

        echo "<option value=' ".esc_html( $u_cache_d_cache)."' ". selected( $n_cache_ad_cache, $u_cache_d_cache ) ." >" .esc_html($u_cache_d_cache)."</option>";
    
}}
   ?>
            </select>


                                                            </div>
                                                            <div class="cache-cdn progress-sub-label">
                                                                <div class="cache-cdn sub-label-left"></div>
                                                                <div class="cache-cdn sub-label-right" id="aabcore_cache_sev_cache_cdn_cache-txt-cache-"></div>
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

}new Aabcore_nd_cache_Cdn_Cache();