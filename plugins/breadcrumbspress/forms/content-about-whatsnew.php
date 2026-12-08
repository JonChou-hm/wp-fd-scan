<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// include BREADCRUMBSPRESS_PATH . 'forms/content-about-minor.php';

?>

<div class="d4p-about-whatsnew">
    <div class="d4p-whatsnew-section d4p-whatsnew-heading">
        <div class="d4p-layout-grid">
            <div class="d4p-layout-unit whole align-center">
                <h2>More Breadcrumbs</h2>
                <p class="lead-description">
                    Generate and integrate breadcrumbs with ease.
                </p>
                <p>
                    Add breadcrumbs with the block editor or Elementor, and customize how they appear throughout your site.
                </p>
            </div>
        </div>
    </div>

    <div class="d4p-whatsnew-section core-grid">
        <div class="core-row">
            <div class="core-col-sm-12">
                <h3>Breadcrumb Examples</h3>
                <p>These examples use posts and terms from this site and your current breadcrumb styling.</p>
				<?php include( 'content-about-examples.php' ); ?>
            </div>
        </div>
    </div>

    <div class="d4p-whatsnew-section core-grid">
        <div class="core-row">
            <div class="core-col-sm-12 core-col-md-6">
                <h3>Features Overview</h3>
                <p>
                    Choose paths for different post types, control where breadcrumbs appear, and adjust their styling.
                </p>
                <p>
                    Add breadcrumbs manually, use a block or shortcode, or integrate them with supported themes and custom hooks.
                </p>
            </div>
            <div class="core-col-sm-12 core-col-md-6">
                <h3>More Features</h3>
                <p>
                    The plugin can generate breadcrumb structured data in JSON-LD format. This is enabled by default and can be turned off.
                </p>
                <p>
                    Customize separators and breadcrumb displays, and use the provided functions to generate trails for posts or terms.
                </p>
            </div>
        </div>
    </div>
</div>
