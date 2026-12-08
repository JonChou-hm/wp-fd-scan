<?php

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access

class Aabcore_top{

    public function __construct() {

    }

     Public function aabcore_cache_top(){

    if (isset($_POST['page'])) {
        if ( ! isset( $_POST['page_once'] ) || ! wp_verify_nonce( sanitize_textarea_field(wp_unslash($_POST['page_once'])), 'aabcore_post_settings' ) ) {
        return;
    }}


     $page_cache_s = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
     $page_cache_t = isset($_GET['aabcore-process']) ? sanitize_text_field(wp_unslash($_GET['aabcore-process'])) : 'no';

     wp_nonce_field( 'aabcore_post_settings', 'page_once' );

     if ($page_cache_s === "aabcore-super-cdn-cache" && $page_cache_t==="no") {
     $top_cache_cdn="Dashboard";}
     else if ($page_cache_s === "aabcore-cache-settings" && $page_cache_t==="no") {
     $top_cache_cdn="Settings";}
     else if ($page_cache_s === "aabcore-cache-cdn" && $page_cache_t==="no") {
     $top_cache_cdn="CDN";}
     else if ($page_cache_s === "aabcore-cache-hit" && $page_cache_t==="no") {
     $top_cache_cdn="Hit";}
     else if ($page_cache_s === "aabcore-cache-purge" && $page_cache_t==="no") {
     $top_cache_cdn="Purge";}
     else if ($page_cache_s === "aabcore-cache-tour" && $page_cache_t==="no") {
     $top_cache_cdn="Tour";}
     else if ($page_cache_s === "aabcore-cache-premium" && $page_cache_t==="no") {
     $top_cache_cdn="Premium";}
     else if ($page_cache_s === "aabcore-cache-users" && $page_cache_t==="no") {
     $top_cache_cdn="Users";}
     else if ($page_cache_s === "aabcore-cache-support" && $page_cache_t==="no") {
     $top_cache_cdn="Support";}
     else if ($page_cache_s === "aabcore-cache-subscription" && $page_cache_t==="no") {
     $top_cache_cdn="Subscription";}
     else if ($page_cache_s === "aabcore-cache-announce" && $page_cache_t==="no") {
     $top_cache_cdn="Announce";}
     else if ($page_cache_s === "aabcore-cache-notice" && $page_cache_t==="no") {
     $top_cache_cdn="Notice";}
   else{$top_cache_cdn="Settings";}

?>



<div class="cache-cdn app-container app-theme-white body-tabs-shadow fixed-sidebar- fixed-header-" style="margin-left:-10px;" onclick="w3_close1()">
       <div class="cache-cdn app-main">
              <div class="cache-cdn app-main__outer">
                    <div class="cache-cdn app-main__inner" >

              <div class="cache-cdn app-header header-shadow HeaderAnimation-appear HeaderAnimation-appear-active" style="background:#fff;margin:-5px 0 20px 0px;height:46px;border-radius:5px;">

        <?php //💬  ✅🖼👤🌏🔔📌🔒🔑🛡⭕❌❓❗🟥📢👈👉👍  💥 📝⚠️🔗❌🧱🖥️🎁    ?>

              <div class="cache-cdn app-header__content= card-shadow-info" style="height:46px;width:100%;">
                  <div class="cache-cdn app-header-left=" style="float:left;margin:2px 0 0px 10px;width:;height:44px;"><!--
                    <ul class="cache-cdn header-menu nav" style="float:left;">
                        <li class="cache-cdn nav-item">
                            <a href="javascript:void(0);" class="cache-cdn nav-link">
                                ptis
                            </a>
                        </li>
                    </ul>-->
                    <div class="cache-cdn search-wrapper" style="float:left;display:none;">
                        <div class="cache-cdn input-holder">
                            <input type="text" class="cache-cdn search-input" placeholder="Type to search">
                            <button class="cache-cdn search-icon"><span></span></button>
                        </div>
                        <button class="cache-cdn close"></button>
                    </div><!---->

                                <div class="cache-cdn header-menu nav" style="margin:6px 0px 0px 0px;">
                                    <div class="cache-cdn btn-group topnav" id="myTopnav">  
                                        <a data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" class="cache-cdn p-0 btn icon">
                                            <h4 onclick="cache_op_cache_a_cache()" id="cache-sho-cache">☰</h4><button onclick="cache_cl_cache_a_cache()" id="cache-clo-cache" style="display:none;" class="cache-cdn mb-2 mr-2 border-0 btn-transition btn btn-outline-primary">Close ❌</button>
                                        </a>

<a href="admin.php?page=aabcore-super-cdn-cache" class="cache-cdn"><button class="cache-cdn mb-2 mr-2 border-0 btn-transition btn btn-outline-primary">Dashboard</button></a>
<a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache" class="cache-cdn"><button class="cache-cdn mb-2 mr-2 border-0 btn-transition btn btn-outline-primary">CDN</button></a>
<a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=e_cache" class="cache-cdn"><button class="cache-cdn mb-2 mr-2 border-0 btn-transition btn btn-outline-info">Cache Hit</button></a>
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right" style="background:#fff;padding:10px;border-radius:5px;" id="aabcore-s_cache-a-cache" onclick="cache_cl_cache_a_cache()">
<button type="button" tabindex="0" class="cache-cdn dropdown-item"><a href="admin.php?page=aabcore-super-cdn-cache" class="cache-cdn cache_colb">Dashboard</a></button>
<button type="button" tabindex="0" class="cache-cdn dropdown-item"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache" class="cache-cdn cache_colb">CDN</a></button>
<button type="button" tabindex="0" class="cache-cdn dropdown-item"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=e_cache" class="cache-cdn cache_colb">Cache Hit</a></button>
<button type="button" tabindex="0" class="cache-cdn dropdown-item"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=c_cache" class="cache-cdn cache_colb">Header</a></button>
<button type="button" tabindex="0" class="cache-cdn dropdown-item"><a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=f_cache" class="cache-cdn cache_colb">Cache Purge</a></button>

                                        </div>
                                    </div>
                                </div>
          </div>


                <div class="cache-cdn app-header-right=" style="app-header background:#fff;float:right;width:;margin:0px 0 0px 0px;height:46px;border-radius:5px;"><!---->
                    <div class="cache-cdn header-btn-lg pr-0">
                        <div class="cache-cdn widget-content p-0">
                            <div class="cache-cdn widget-content-wrapper">
                                <div class="cache-cdn widget-content-left" style="margin:6px 30px 0px 30px;">
                                    <div class="cache-cdn btn-group">
                                        <a data-toggle="dropdown" aria-haspopup="true=" aria-expanded="false=" class="cache-cdn p-0 btn" style="font-size:20px;">
                                        📢
                                        </a><!--
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right">
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <h6 tabindex="-1" class="cache-cdn dropdown-header"></h6>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <div tabindex="-1" class="cache-cdn dropdown-divider"></div>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                        </div>-->
                                    </div>
                                </div>
                                <div class="cache-cdn widget-content-left" style="margin:6px 30px 0px 0px;">
                                    <div class="cache-cdn btn-group">
                                        <a data-toggle="dropdown" aria-haspopup="true=" aria-expanded="false=" class="cache-cdn p-0 btn" style="font-size:20px;">
                                        📌
                                        </a><!--
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right">
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <h6 tabindex="-1" class="cache-cdn dropdown-header"></h6>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <div tabindex="-1" class="cache-cdn dropdown-divider"></div>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                        </div>-->
                                    </div>
                                </div>
                                <div class="cache-cdn widget-content-left" style="margin:6px 30px 0px 0px;">
                                    <div class="cache-cdn btn-group">
                                        <a data-toggle="dropdown" aria-haspopup="true=" aria-expanded="false=" class="cache-cdn p-0 btn" style="font-size:20px;">
                                        🌓
                                        </a>
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right">
<table style="float:left;">
<tr>
<td colspan=3><h6><b> Head Color</b></h6>
</tr>
<tr>
<td>
<ul style="float:left;">
<li>
                                        <div class="cache-cdn swatch-holder bg-primary switch-header-cs-class" data-class="cache-cdn bg-primary header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-secondary switch-header-cs-class" data-class="cache-cdn bg-secondary header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-success switch-header-cs-class" data-class="cache-cdn bg-success header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-info switch-header-cs-class" data-class="cache-cdn bg-info header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-warning switch-header-cs-class" data-class="cache-cdn bg-warning header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-danger switch-header-cs-class" data-class="cache-cdn bg-danger header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-light switch-header-cs-class" data-class="cache-cdn bg-light header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-dark switch-header-cs-class" data-class="cache-cdn bg-dark header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-focus switch-header-cs-class" data-class="cache-cdn bg-focus header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-alternate switch-header-cs-class" data-class="cache-cdn bg-alternate header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-mixed-hopes switch-header-cs-class" data-class="cache-cdn bg-mixed-hopes header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-strong-bliss switch-header-cs-class" data-class="cache-cdn bg-strong-bliss header-text-light">
</li>
</ul>

<td>
<ul style="float:left;">
<li>
                                        <div class="cache-cdn swatch-holder bg-vicious-stance switch-header-cs-class" data-class="cache-cdn bg-vicious-stance header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-midnight-bloom switch-header-cs-class" data-class="cache-cdn bg-midnight-bloom header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-night-sky switch-header-cs-class" data-class="cache-cdn bg-night-sky header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-slick-carbon switch-header-cs-class" data-class="cache-cdn bg-slick-carbon header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-asteroid switch-header-cs-class" data-class="cache-cdn bg-asteroid header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-royal switch-header-cs-class" data-class="cache-cdn bg-royal header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-warm-flame switch-header-cs-class" data-class="cache-cdn bg-warm-flame header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-night-fade switch-header-cs-class" data-class="cache-cdn bg-night-fade header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-sunny-morning switch-header-cs-class" data-class="cache-cdn bg-sunny-morning header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-tempting-azure switch-header-cs-class" data-class="cache-cdn bg-tempting-azure header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-grow-early switch-header-cs-class" data-class="cache-cdn bg-grow-early header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-love-kiss switch-header-cs-class" data-class="cache-cdn bg-love-kiss header-text-light">
</li>
</ul>


<td>
<ul style="float:left;">
<li>

                                        <div class="cache-cdn swatch-holder bg-amy-crisp switch-header-cs-class" data-class="cache-cdn bg-amy-crisp header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-heavy-rain switch-header-cs-class" data-class="cache-cdn bg-heavy-rain header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-mean-fruit switch-header-cs-class" data-class="cache-cdn bg-mean-fruit header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-malibu-beach switch-header-cs-class" data-class="cache-cdn bg-malibu-beach header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-deep-blue switch-header-cs-class" data-class="cache-cdn bg-deep-blue header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-ripe-malin switch-header-cs-class" data-class="cache-cdn bg-ripe-malin header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-arielle-smile switch-header-cs-class" data-class="cache-cdn bg-arielle-smile header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-plum-plate switch-header-cs-class" data-class="cache-cdn bg-plum-plate header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-fisher switch-header-cs-class" data-class="cache-cdn bg-happy-fisher header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-itmeo switch-header-cs-class" data-class="cache-cdn bg-happy-itmeo header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-premium-dark switch-header-cs-class" data-class="cache-cdn bg-premium-dark header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-green switch-header-cs-class" data-class="cache-cdn bg-happy-green header-text-light">
                                        </div>

</li>
</ul>
</tr>
</table>

<table style="float:right;">
<tr>
<td colspan=3><h6><b> Body Color</b></h6>
</tr>
<tr>
<td>
<ul style="float:left;">
                                        <div class="cache-cdn swatch-holder bg-primary switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-primary header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-secondary switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-secondary header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-success switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-success header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-info switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-info header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-warning switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-warning header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-danger switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-danger header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-light switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-light header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-dark switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-dark header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-focus switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-focus header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-alternate switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-alternate header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-mixed-hopes switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-mixed-hopes header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-strong-bliss switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-strong-bliss header-text-light">
</li>
</ul>

<td>
<ul style="float:left;">
<li>
                                        <div class="cache-cdn swatch-holder bg-vicious-stance switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-vicious-stance header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-midnight-bloom switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-midnight-bloom header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-night-sky switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-night-sky header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-slick-carbon switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-slick-carbon header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-asteroid switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-asteroid header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-royal switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-royal header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-warm-flame switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-warm-flame header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-night-fade switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-night-fade header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-sunny-morning switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-sunny-morning header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-tempting-azure switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-tempting-azure header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-grow-early switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-grow-early header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-love-kiss switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-love-kiss header-text-light">
</li>
</ul>


<td>
<ul style="float:left;">
<li>

                                        <div class="cache-cdn swatch-holder bg-amy-crisp switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-amy-crisp header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-heavy-rain switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-heavy-rain header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-mean-fruit switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-mean-fruit header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-malibu-beach switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-malibu-beach header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-deep-blue switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-deep-blue header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-ripe-malin switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-ripe-malin header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-arielle-smile switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-arielle-smile header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-plum-plate switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-plum-plate header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-fisher switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-happy-fisher header-text-dark">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-itmeo switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-happy-itmeo header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-premium-dark switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-premium-dark header-text-light">
                                        </div></li><li>
                                        <div class="cache-cdn swatch-holder bg-happy-green switch-header-cs-class="cache-cdn  data-class="cache-cdn bg-happy-green header-text-light">
                                        </div>
</li>
</ul>
</tr>
</table>
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn widget-content-left" style="margin:6px 10px 0px 0px;">
                                    <div class="cache-cdn btn-group">
                                        <a data-toggle="dropdown" aria-haspopup="true=" aria-expanded="false=" class="cache-cdn p-0 btn" style="font-size:20px;">
                                        👤
                                        </a><!--
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right">
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <h6 tabindex="-1" class="cache-cdn dropdown-header"></h6>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                            <div tabindex="-1" class="cache-cdn dropdown-divider"></div>
                                            <button type="button" tabindex="0" class="cache-cdn dropdown-item"></button>
                                        </div>-->
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>        
                </div>


</div>  
</div>
                        <div class="cache-cdn app-page-title">
                            <div class="cache-cdn page-title-wrapper">
                                <div class="cache-cdn page-title-heading">
                                    <div class="cache-cdn page-title-icon cache-top">
                                     
                                    </div>
                                    <div><h2><b>Cache <?php echo esc_html($top_cache_cdn); ?> </b></h2>
                                        <div class="cache-cdn page-title-subheading">Super Cache Plugin with Free CDN
                                        </div>
                                    </div>
                                </div>
                                <div class="cache-cdn page-title-actions">
                                    <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache">
                                    <button type="button" data-toggle="tooltip" title="" data-placement="bottom" class="cache-cdn btn-shadow mr-3 btn btn-dark" data-original-title="Free CDN" onclick="aabopenmain(event, 'Cache_CDN_dz_cache1')">
                                       CDN
                                    </button></a>


                                    <div class="cache-cdn d-inline-block dropdown">
                                        <button type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" class="cache-cdn btn-shadow dropdown-toggle btn btn-info" onclick="cache_op_cache_f_cache()" id="cache-sho-cache-f">  
                                            <span class="cache-cdn btn-icon-wrapper pr-2 opacity-7">
                                                
                                            </span>
                                            Cache
                                        </button> <button onclick="cache_cl_cache_f_cache()" id="cache-clo-cache-f" style="display:none;" class="cache-cdn btn-shadow dropdown-toggle- btn btn-info">Close ❌</button>      
                                        <div tabindex="-1" role="menu" aria-hidden="true" class="cache-cdn dropdown-menu dropdown-menu-right" style="width:100px;margin-top:40px;" id="aabcore-s_cache-f-cache">
                                            <ul class="cache-cdn nav flex-column">
                                                <li class="cache-cdn nav-item">
                                                    <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=c_cache" class="cache-cdn nav-link">
                                                        <i class="cache-cdn nav-link-icon lnr-picture"></i>
                                                        <span onclick="aabopenmain(event, 'Cache_CDN_ez_cache_1')" data-toggle="dropdown-" >

                                                           Cache Header 
                                                        </span>
                                                    </a>
                                                </li>
                                                <li class="cache-cdn nav-item">
                                                    <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=e_cache" class="cache-cdn nav-link">
                                                        <i class="cache-cdn nav-link-icon lnr-picture"></i>
                                                        <span onclick="aabopenmain(event, 'Cache_CDN_ez_cache1')" data-toggle="dropdown-" >

                                                            Cache Hit
                                                        </span>
                                                    </a>
                                                </li>
                                                
                                                <li class="cache-cdn nav-item">
                                                    <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=f_cache" class="cache-cdn nav-link">
                                                        <i class="cache-cdn nav-link-icon lnr-picture"></i>
                                                        <span onclick="aabopenmain(event, 'Cache_CDN_ez_cache1')" data-toggle="dropdown-" >

                                                            Cache Purge
                                                        </span>
                                                    </a>
                                                </li>
                                                <li class="cache-cdn nav-item">
                                                    <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=g_cache" class="cache-cdn nav-link">
                                                        <i class="cache-cdn nav-link-icon lnr-picture"></i>
                                                        <span onclick="aabopenmain(event, 'Cache_CDN_ez_cache1')" data-toggle="dropdown-" >

                                                            Premium Plan
                                                        </span>
                                                    </a>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>    
                            </div>
                        </div>         
 
<?php
}
     Public function aabcore_cache_footer(){
?>

<div class="cache-cdn app-wrapper-footer">
                        <div class="cache-cdn app-footer">
                            <div class="cache-cdn app-footer__inner">
                                <div class="cache-cdn app-footer-left">
                                    <ul class="cache-cdn nav">
                                        <li class="cache-cdn nav-item">
                                            <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=d_cache" class="cache-cdn nav-link">
                                                Free CDN
                                            </a>
                                        </li>
                                        <li class="cache-cdn nav-item">
                                            <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=e_cache" class="cache-cdn nav-link">
                                                Cache Hit
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                                <div class="cache-cdn app-footer-right">
                                    <ul class="cache-cdn nav">
                                        <li class="cache-cdn nav-item">
                                            <a href="admin.php?page=aabcore-cache-support" class="cache-cdn nav-link">
                                                Support
                                            </a>
                                        </li>
                                        <li class="cache-cdn nav-item">
                                            <a href="admin.php?page=aabcore-super-cdn-cache&aabcore-process&act_cache=b_cache" class="cache-cdn nav-link"><!--
                                                <div class="cache-cdn badge badge-success mr-1 ml-0">
                                                    <small>NEW</small>
                                                </div>-->
                                                Settings
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
</div>
                            <div class="cache-cdn divider mt-0" style="margin-bottom: 30px;"></div>
<?php
}
}new Aabcore_top();