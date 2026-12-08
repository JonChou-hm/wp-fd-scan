<?php


if (!defined('ABSPATH')) exit;


class Aabcore_backlinks_plugins_backlinks{




    public function __construct() {

    }




    public function aabcore_plugins_backlinks_backlinks() {


?>    <br>



          <div class="bg-primary bg-opacity-10 border border-2 border-primary rounded mb-4">
            <div class="row d-flex align-items-center p-3 px-xl-4 flex-xl-nowrap">

              <div class="col-md col-12 px-lg-4">

<img class="img-fluid" src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>aabcore-top.png" alt="backlinks">

              </div>
              <div class="col-md-auto col-12 mt-3 mt-lg-0 d-flex flex-column">

                <a class="btn btn-primary text-nowrap text-white" href="https://aabcore.co.in/seo/" target="_blank" rel="noopener noreferrer">Explore Documentation</a>

                <div class="text-center my-2">or</div>
                <a class="btn btn-danger text-nowrap text-white" href="https://aabcore.co.in/seo/plan.php" target="_blank" rel="noopener noreferrer">PRIMIUM Plan →</a>   
              </div>
            </div>
          </div>


   <br>   
          <div class="bg-primary bg-opacity-10 border border-2 border-primary rounded mb-4">
            <div class="row d-flex align-items-center p-3 px-xl-4 flex-xl-nowrap">

        <h2 class="card-title">Free Aabcore Plugins</h2>
				            </div>
          </div>

<div class="row row-cols-1 row-cols-md-2 g-4">
  <div class="col">
    <div class="card">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>free-ads-plugin.png" class="card-img-top" alt="ads">
      <div class="card-body">
        <h5 class="card-title">Free Classified Ads Plugin</h5>
        <p class="card-text">Grow your business with the Free Ads plugin. Post free ads, showcase your services, connect with customers, and boost your online reach.</p>   <a href="plugin-install.php?s=aabcore%2520classified%2520ads&tab=search&type=term" class="btn btn-primary">Free Install</a>
      </div>
    </div>
  </div>
  <div class="col">
    <div class="card">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>seo.png" class="card-img-top" alt="backlinks">
      <div class="card-body">
        <h5 class="card-title">Free SEO Plugin</h5>
        <p class="card-text">Boost your website rankings with a free SEO plugin. Optimize content, keywords, meta tags, and performance easily—no coding skills needed.</p>   <a href="plugin-install.php?s=Aabcore%2520SEO%2520and%2520SEO%2520Backlinks&tab=search&type=term" class="btn btn-primary">Free Install</a>
      </div>
    </div>
  </div>
  <div class="col">
    <div class="card">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>security-malware-virus.png" class="card-img-top" alt="backlinks">
      <div class="card-body">
        <h5 class="card-title">Security Malware & Virus Scan</h5>
        <p class="card-text">Aabcore Security detects malware, viruses, and threats while providing firewall and website protection to block attacks and keep your site secure.</p>    <a href="plugin-install.php?s=Aabcore%2520Security%2520Malware%2520%2526%2520Virus%2520Scan&tab=search&type=term" class="btn btn-primary">Free Install</a>
      </div>
    </div>
  </div>
  <div class="col">
    <div class="card">
      <img src="<?php echo esc_url(AABCORE_BACKLINK_TABLE_URL); ?>cache-cdn-hit.png" class="card-img-top" alt="...">
      <div class="card-body">
        <h5 class="card-title">CDN cache hit</h5>
        <p class="card-text">Cache plugin includes page cache, img cache, CSS cache, JS cache, web cache, dynamic cache, static cache, page cache, browser caching, CDN cache hit.</p> <a href="plugin-install.php?s=Aabcore%2520CDN%2520cache%2520hit&tab=search&type=term" class="btn btn-primary">Free Install</a>
      </div>
    </div>
  </div>

</div>




		<?php
	}

}

new Aabcore_backlinks_plugins_backlinks();










