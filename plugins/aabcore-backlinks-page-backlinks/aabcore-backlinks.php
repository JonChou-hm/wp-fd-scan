<?php


if (!defined('ABSPATH')) exit;


class Aabcore_backlink_seo_ext_backlinks{

    private $option_name_adlink= 'aabcore_backlinks_json_url';


    public function __construct() {
        
    }



    public function aabcore_seo_ext_backlink_backlinks() {


    if (get_option('aaabcore_backlinks_wads', false) === false) {
        update_option('aaabcore_backlinks_wads', '0');
    }

    if (get_option('aaabcore_link_consent', false) === false) {
        update_option('aaabcore_link_consent', 'no');
    }
    if (get_option('aabcore-link-start-stop', false) === false) {update_option('aabcore-link-start-stop', 'stop');}


?>    <br>



          <div class="bg-primary bg-opacity-10 border border-2 border-primary rounded mb-4">
            <div class="row d-flex align-items-center p-3 px-xl-4 flex-xl-nowrap">

              <div class="col-md col-12 px-lg-4">

<img class="img-fluid" src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>aabcore-top.png" alt="backlinks" alt="free backlinks backlink">

              </div>
              <div class="col-md-auto col-12 mt-3 mt-lg-0 d-flex flex-column">

                <a class="btn btn-primary text-nowrap text-white" href="https://aabcore.co.in/seo/" target="_blank" rel="noopener noreferrer">Explore Documentation</a>

                <div class="text-center my-2">or</div>
                <a class="btn btn-danger text-nowrap text-white" href="https://aabcore.co.in/seo/plan.php" target="_blank" rel="noopener noreferrer">PRIMIUM Plan →</a>
              </div>
            </div>
          </div>


   <br>  

<div class="card mb-3 backlinks-p" id="website">
  <div class="row g-0">
    <div class="col-md-4">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>backlinks-free.png" class="img-fluid rounded-start" alt="free backlinks backlink">
    </div>
    <div class="col-md-8">
      <div class="card-body">
        <h4 class="card-title">Select website type</h4>
        <p class="card-text">
<br>
To enable backlink creation, please connect our API service to the plugin so it can submit your website link and create backlinks for your website.
<br><br>
To proceed, please click the <b>“Change Website Type”</b> button and provide your consent for the reciprocal backlink exchange.

</p>
        <p class="card-text"><small class="text-body-secondary"><b>Submit to begin free backlinks.</b></small></p><br>

<?php

if (isset($_POST['aabcore_save_links_rads']) && check_admin_referer('aabcore_save_links_settings', 'aabcore_backlinks_nonce')) {

$aabcore_website_post_link= isset(      $_POST['aabcore_links_website_type'] ) ? sanitize_text_field( wp_unslash(    $_POST['aabcore_links_website_type'] ) ) : '';
$aabcore_anchortext_post= isset(      $_POST['aabcore_anchortext'] ) ? sanitize_text_field( wp_unslash(    $_POST['aabcore_anchortext'] ) ) : '';

$aabcore_links_update="y";
        update_option('aaabcore_backlinks_wads','1');
        update_option('aaabcore_backlink_website_type',$aabcore_website_post_link);
        update_option('aaabcore_my_anchortext',$aabcore_anchortext_post);

    if (get_option('aabcore-datev-links', false) === false) {
        update_option('aabcore-datev-links', current_time('timestamp'));}

		update_option(
			$this->option_name_adlink,
			'https://aabcore.co.in/seo/addlink.php?domain='.get_option('siteurl').'&typeo='.get_option('aaabcore_backlink_website_type')
		);

wp_remote_post("https://aabcore.co.in/seo/api-backlinks.php", ['timeout' => 30, 'method' => 'POST', 'body' => ["domain" => get_site_url(), "email" => get_option('admin_email'), "date" => get_option('aabcore-datev-links'), "category" => get_option('aaabcore_backlink_website_type'), "anchortext" => get_option('aaabcore_my_anchortext')  ]]);

}

if (isset($_POST['aabcore_backlink_eads_off']) && check_admin_referer('aabcore_building_link_settings_off', 'aabcore_backlink_nonce_building')) {

$aabcore_links_update="y";
        update_option('aaabcore_backlinks_wads','0');update_option('aabcore-link-start-stop', 'stop');
}


?>
		  
<div class="backlinks-f">
<?php if(get_option('aaabcore_backlinks_wads')==='1'){ ?><h4 class="card-title">   

<?php

$ntype="Click to Change Website Type";

$wadsb = array("App website","Blog website","Booking website","Business website","Community website","Consulting website","Directory website","Ecommerce website","Entertainment website","Event website","Hobby website","Informational website","Interactive website","Kid-friendly website","Landing page website","Membership website","Memorial website","News and magazine website","Nonprofit website","Online forum","Personal website","Petition website","Pornography website","Portfolio website","School website","Startup website","Subscription website","Travel website","Wedding website","Others website");

foreach($wadsb as $x => $xi_web) {

if($x==get_option('aaabcore_backlink_website_type')){$ntype=esc_attr($xi_web);}

}

echo "<p>Anchor Text :   <br>".esc_attr(get_option('aaabcore_my_anchortext'));
echo "<br><br>Website Type :</p>";
echo esc_attr($ntype)."</p>";

?>


   </h4><?php }else{ ?>
		  <form method="post" action="" >    <?php wp_nonce_field('aabcore_save_links_settings', 'aabcore_backlinks_nonce'); ?>

<p>Select website type</p>
  <select name="aabcore_links_website_type" id="aabcore_links_website_type" class="">
 
  <?php


$adsmb = array("App website","Blog website","Booking website","Business website","Community website","Consulting website","Directory website","Ecommerce website","Entertainment website","Event website","Hobby website","Informational website","Interactive website","Kid-friendly website","Landing page website","Membership website","Memorial website","News and magazine website","Nonprofit website","Online forum","Personal website","Petition website","Pornography website","Portfolio website","School website","Startup website","Subscription website","Travel website","Wedding website","Others");


  foreach($adsmb as $x => $xi_aabcore) { ?>
  <option value="<?php echo esc_attr($x); ?>"  <?php if($x=='22'){ ?>style="color:red;"<?php } ?> ><?php echo  esc_attr($xi_aabcore); ?></option>
  <?php
  }
  ?>

  </select><br><br>
<p>Type Anchor Text (char-25)</p>
<input type="text" name="aabcore_anchortext" id="aabcore_anchortext" size="30" value="<?php echo esc_attr(get_option('aaabcore_my_anchortext')); ?>">

<?php

$wadsb = array("App website","Blog website","Booking website","Business website","Community website","Consulting website","Directory website","Ecommerce website","Entertainment website","Event website","Hobby website","Informational website","Interactive website","Kid-friendly website","Landing page website","Membership website","Memorial website","News and magazine website","Nonprofit website","Online forum","Personal website","Petition website","Pornography website","Portfolio website","School website","Startup website","Subscription website","Travel website","Wedding website","Others");

foreach($wadsb as $x => $xi_web) {

if($x==get_option('aaabcore_backlink_website_type')){//echo esc_attr($xi_web);
}

}

?>

    <button type="submit" name="aabcore_save_links_rads" class="btn btn-primary">
Submit
    </button></form>
<?php } ?>
</div>

<?php if(get_option('aaabcore_backlinks_wads')==='0'){ ?><h4 class="card-title"></h4><?php }else{ ?>
<form method="post" action="">    <?php wp_nonce_field('aabcore_building_link_settings_off', 'aabcore_backlink_nonce_building'); ?>
    <button type="submit" name="aabcore_backlink_eads_off" class="btn btn-primary">
Change Website Type & Your Consent
    </button></form>
<?php } ?>

		  
      </div>
    </div>
  </div>
</div>




<div class="card mb-3 backlinks-p" id="sstop">
  <div class="row g-0">
    <div class="col-md-4">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>backlinks-free.png" class="img-fluid rounded-start" alt="free backlinks backlink">
    </div>
    <div class="col-md-8">
      <div class="card-body">



    <h5 class="card-title">Stop Your Link Anytime — Across All Other Websites</h5>
<p class="card-text">
You can stop or resume your links on your own webpage and across all other websites where your links appear.
<br><br>
Simply click <b>“Stop Link”</b> to stop building backlinks, or click <b>“Start Link”</b> to resume building backlinks on your webpage and across websites worldwide.
<br><br>
<b>Please note</b>: Any changes made by clicking “Stop Link” or <b>“Start Link”</b> will take effect after 12 hours.
<br><br>


<br><br>


</p>


<?php
if (isset($_POST['aabcore_links_start_seo']) && check_admin_referer('aabcore_links_start_settings', 'aabcore_link_start_nonce')) {
update_option('aabcore-link-start-stop','start');
wp_remote_post("https://aabcore.co.in/seo/off-my-ads.php", ['timeout' => 30, 'method' => 'POST', 'body' => ["domain" => get_site_url(), "type" => "start" ]]);
}
?>


<?php
if (isset($_POST['aabcore_links_stop_seo']) && check_admin_referer('aabcore_link_stop_settings', 'aabcore_links_stop_nonce')) {
update_option('aabcore-link-start-stop','stop');
wp_remote_post("https://aabcore.co.in/seo/off-my-ads.php", ['timeout' => 30, 'method' => 'POST', 'body' => ["domain" => get_site_url(), "type" => "stop" ]]);
}
?>

<?php if(get_option('aabcore-link-start-stop')==='stop'){ ?>You cannot create backlinks for your <b>own website</b>.<br>The backlink creation process has been stopped.<br>Please click the <b>Start Backlinks</b> button.<br><br><?php }else{ ?>
<form method="post" action="#sstop">    <?php wp_nonce_field('aabcore_link_stop_settings', 'aabcore_links_stop_nonce'); ?>
  <button type="submit" name="aabcore_links_stop_seo" class="button button-primary" <?php if(get_option('aaabcore_backlinks_wads')!=='1'){ ?>disabled<?php } ?>>
        Stop Link
    </button>
</form>
<?php } ?>

<br>


<?php if(get_option('aabcore-link-start-stop')==='start'){ ?>The backlink creation process has started for your website.<?php }else{ ?>
<form method="post" action="#sstop">    <?php wp_nonce_field('aabcore_links_start_settings', 'aabcore_link_start_nonce'); ?>
  <button type="submit" name="aabcore_links_start_seo" class="button button-primary" <?php if(get_option('aaabcore_backlinks_wads')!=='1'){ ?>disabled<?php } ?>>
        Start Backlink
    </button>
</form>
<?php } ?>

<br>
<?php if(get_option('aaabcore_backlinks_wads')==='1'){ ?>
<?php }else{ ?><a href="/wp-admin/admin.php?page=aabcore-ext-backlinks#website" class="button button-primary">Select website type</a><?php } ?>

      </div>
    </div>
  </div>
</div>




<div class="card">
  <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>seo.png" class="card-img-top" alt="Free SEO Plugin">

  <div class="card-body">
    <h5 class="card-title">Free SEO Plugin</h5>
    <p class="card-text">Boost your website rankings with a free SEO plugin. Optimize content, keywords, meta tags, and performance easily—no coding skills needed.</p>
    <a href="plugin-install.php?s=Aabcore%2520SEO%2520and%2520SEO%2520Backlinks&tab=search&type=term" class="btn btn-primary">Free Install</a>
  </div>
</div>





		<?php
	}

}

new Aabcore_backlink_seo_ext_backlinks();










