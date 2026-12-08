<?php

	if (!defined('ABSPATH')) { header('location: /'); die; }

    $condition_count= $this->logic->getPostCount('logichop-conditions');
    $goal_count= $this->logic->getPostCount('logichop-goals');

	/*$featured = fetch_feed('https://logichop.com/?tag=featured&feed=rss2');
	$featured_count = 0;
    $featured_items = false;
    if (!is_wp_error($featured)) {
    	$featured_count = $featured->get_item_quantity(5);
    	$featured_items = $featured->get_items(0, $featured_count);
    }*/
	$blog = fetch_feed('https://logichop.com/feed/');
	$blog_count = 0;
    $blog_items = false;
    if (!is_wp_error($blog)) {
    	$blog_count = $blog->get_item_quantity(10);
    	$blog_items = $blog->get_items(0, $blog_count);
    }
    $plugin_dir = plugin_dir_url(__FILE__);
?>

<style>
  /* Logic Hop Admin – AI/Modern theme */
  .logichop-ai {
    --lh-surface: #ffffff;
    --lh-muted: #f6f7fb;
    --lh-border: rgba(16, 24, 40, .08);
    --lh-text: #0f172a;
    --lh-accent-1: #6d28d9; /* purple */
    --lh-accent-2: #0ea5e9; /* sky */
    --lh-accent-3: #22c55e; /* green */
  }

  .logichop-ai .welcome-panel-x {
        position: relative;
    overflow: hidden;
    margin: 18px 0 22px;
    padding: 28px 18px 18px;
    border-radius: 14px;
    background: linear-gradient(180deg, var(--lh-surface) 0%, #fafbff 100%);
    border: 1px solid var(--lh-border);
    box-shadow: 0 6px 30px rgba(2, 6, 23, 0.06);
  }
  .logichop-ai .welcome-panel-x::before {
    content: "";
    position: absolute;
    inset: 0;
    background: radial-gradient(1200px 200px at -10% -20%, rgba(13,110,253,.08), transparent 60%),
                radial-gradient(900px 160px at 120% -10%, rgba(99,102,241,.10), transparent 60%);
    pointer-events: none;
  }
  .logichop-ai .welcome-panel-x-content { max-width: 1500px; margin-left: 13px; }
  .logichop-ai .welcome-panel-x h1 {
    margin: 0 0 4px;
    font-weight: 700;
    background: linear-gradient(90deg, var(--lh-accent-1), var(--lh-accent-2));
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  .logichop-ai .about-description { font-size: 15px; color: #475569; margin: 0; }

  /* 3-column responsive grid */
  .logichop-ai .welcome-panel-x-column-container { display: grid; grid-template-columns: repeat(12, 1fr); gap: 16px; }
  .logichop-ai .welcome-panel-x-column { grid-column: span 4; min-width: 260px; }
  .logichop-ai .welcome-panel-x-column:first-child { grid-column: span 4; }
  @media (max-width: 1120px) { .logichop-ai .welcome-panel-x-column { grid-column: span 6; } }
  @media (max-width: 782px) { .logichop-ai .welcome-panel-x-column { grid-column: span 12; } }

  /* Cards */
  .logichop-ai .postbox,
  .logichop-ai .lh-card {
    border: 1px solid var(--lh-border);
    border-radius: 12px;
    background: var(--lh-surface);
    box-shadow: 0 6px 20px rgba(2, 6, 23, 0.05);
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s;
  }
  .logichop-ai .postbox:hover,
  .logichop-ai .lh-card:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(2,6,23,.08); border-color: rgba(99,102,241,.25); }
  .logichop-ai .logichop-metabox-title { font-size: 14px; padding: 10px 12px; margin: 0; line-height: 1.4; border-bottom: 1px solid var(--lh-border); }

  /* Buttons */
  .logichop-ai .button.button-primary,
  .logichop-ai .button.button-hero,
  .logichop-ai .button-primary.button-hero {
    background: linear-gradient(90deg, var(--lh-accent-1), var(--lh-accent-2));
    border: none; color: #fff;
    box-shadow: 0 8px 18px rgba(99,102,241,.25);
  }
  .logichop-ai .button.button-primary:hover,
  .logichop-ai .button.button-hero:hover,
  .logichop-ai .button-primary.button-hero:hover { filter: brightness(1.05); }

  /* Lists */
  .logichop-ai .welcome-panel-x-column ul { margin-top: 8px; }
  .logichop-ai .welcome-panel-x-column li { margin: 6px 0; }

  /* Utility */
  .logichop-ai .logichop-hidden-h2 { display: none; }
  .logichop-ai .logichop-logo { float: left; margin-right: 18px; }
  .logichop-ai .welcome-panel-x-column p { padding-right: 10px; }

  /* Video responsive */
  .logichop-ai .lh-video { position: relative; height: 0; padding-bottom: 56.25%; }
  .logichop-ai .lh-video iframe { position: absolute; width: 100%; height: 100%; left: 0; top: 0; border: 1px solid var(--lh-border); border-radius: 10px; }

  /* Wide screens: 2 columns for dashboard widget containers */
	@media only screen and (min-width: 1500px) {
		#wpbody-content #dashboard-widgets #postbox-container-1,
    #wpbody-content #dashboard-widgets #postbox-container-2 { width: 50%; }
	}
</style>

<script>
	jQuery(function($) {
        // Recipe import moved to Recipes page
	});
</script>

<?php if( !$this->logic->is_onboarding_complete() ) : ?>
<style type="text/css">
	#lh-onboarding {
		max-width: 600px;
		margin: 0 auto;
	}
	#logo-container {
		margin: 0 auto;
		width: 380px;
	}

	#greeting {
		text-align: center;
		margin: 25px 0;
	}

	.step-complete h3 {
		color: green;
	}

	.onboarding-step {
		padding-bottom: 10px;
		border-bottom: 1px solid rgb(195, 196, 199);
	}
	.onboarding-step:last-of-type {
		border-bottom: none;
	}
</style>
<!-- Status CTA full-width for onboarding view -->
<div class="wrap logichop-ai">
<?php
    $partials_base = __DIR__ . '/dashboard/';
    if ( $this->logic->is_license_expired() ) {
        $partial = $partials_base . 'cta-expired.php';
        if ( file_exists( $partial ) ) include $partial;
    } elseif ( ! $this->logic->active() ) {
        $partial = $partials_base . 'cta-trial.php';
        if ( file_exists( $partial ) ) include $partial;
    } else {
        $partial = $partials_base . 'cta-active.php';
        if ( file_exists( $partial ) ) include $partial;
    }
?>
</div>

<div class="wrap logichop-ai" id="lh-onboarding">
	<h2 class="logichop-hidden-h2"></h2>
	<div id="welcome-panel-x" class="welcome-panel-x">
		<div class="welcome-panel-x-content">
			<div id="logo-container" style="text-align: center; padding: 20px; background-color: #f9f9f9; border-bottom: 2px solid #eee;">
				<img class="logichop-logo" src="<?php echo $this->plugin_url('admin'); ?>images/logic-hop.png" style="max-width: 120px;">
				<h1 style="color: #333; font-size: 24px; margin-top: 10px;">Logic Hop</h1>
				<p class="about-description" style="font-size: 18px; color: #666;">CRM-Powered Personalization for WordPress</p>
			</div>
			<div id="greeting" style="padding: 20px;">
				<h3 style="color: #3498db; font-size: 22px;">Welcome to CRM-Enhanced Personalization!</h3>
				<p style="font-size: 18px; color: #666;">Boost your WordPress site's conversion rates and engagement with Logic Hop. Our tools leverage CRM insights to deliver precisely tailored content, offering a seamless blend of marketing personalization and efficient customer management. Start transforming your digital strategy today.</p>
			</div>
            
			<?php $first_incomplete_condition = null; foreach( $this->logic->get_onboarding_steps() as $i => $step ) : ?>
			<?php if( $first_incomplete_condition === null && !$step['complete'] ) $first_incomplete_condition = $step['scope']; ?>
            <?php if ( $this->logic->active() ) : // Only show detailed steps when license is active ?>
			<div class="onboarding-step <?php if( $step['complete'] ) echo 'step-complete'; ?>">
				<h1><?php esc_html_e( $i + 1 ); ?>. <?php esc_html_e( $step['title'] ); ?> <?php if( $step['complete'] ) echo '&nbsp;&#9989;'; ?></h1>
				<?php
					if( $step['scope'] == $first_incomplete_condition ) {
						switch( $step['scope'] ) {
							case 'lh-config':
								?>
								<p>Next, make sure Logic Hop is configured properly for your site by reviewing the options on the settings page.</p>
								<a class="button button-primary"  href="<?php echo $this->plugin_url('settings'); ?>">Go to the settings page</a>
								<?php
								break;
							case 'lh-conditions':
								?>
								<p>Now you're ready to start personalizing! &#127881;</p>
								<p>It's time to create your first <strong>condition</strong>. Conditions are the brains of Logic Hop&mdash;once you've created a condition, you can use it to personalize content anywhere on your site depending on whether the condition is true or false. You can even combine conditions for more powerful personalization.</p>
								<p>Check out our <a class="" href="<?php echo $this->plugin_url('5min'); ?>" target="_blank">Famous Five-Minute Overview</a> to learn the essentials. Then, <a class="" href="<?php echo $this->plugin_url('add-condition'); ?>" target="_blank">create your first condition!</a></p>
								<a class="button button-primary" href="<?php echo $this->plugin_url('add-condition'); ?>">Create your first condition</a>
								<a class="button" target="_blank" href="<?php echo $this->plugin_url('5min'); ?>">Check out our famous five-minute overview</a>
								<?php
								break;
							case 'lh-integrations':
								break;
						}
					}
				?>
			</div>
            <?php endif; ?>
			<?php endforeach; ?>
			<p>Need help? We're here for you. Just email us at <a href="mailto:info@logichop.com">info@logichop.com</a>.
		</div>
	</div>
</div>

<?php else: ?>

<div class="wrap logichop-ai">

	<h2 class="logichop-hidden-h2"></h2>

	<div id="welcome-panel-x" class="welcome-panel-x">
		<div class="welcome-panel-x-content">

			<img class="logichop-logo" src="<?php echo $this->plugin_url('admin'); ?>images/logic-hop.png" alt="Logic Hop" />

			<h1>Personalize Every Visit</h1>
			<p class="about-description">Build rules in minutes. No code. Increase conversions with dynamic content.</p>

            <?php
                // Status-driven CTAs
                $partials_base = __DIR__ . '/dashboard/';
				// Show Expired CTA first if applicable
				if ( $this->logic->is_license_expired() ) {
					$partial = $partials_base . 'cta-expired.php';
					if ( file_exists( $partial ) ) include $partial;
				} elseif ( ! $this->logic->active() ) {
					// No valid API key / license
					$partial = $partials_base . 'cta-trial.php';
					if ( file_exists( $partial ) ) include $partial;
				} else {
					$partial = $partials_base . 'cta-active.php';
					if ( file_exists( $partial ) ) include $partial;
				}
			?>

			<div class="welcome-panel-x-column-container">

				<!-- Left: Guided onboarding checklist -->
				<div class="welcome-panel-x-column">
					<?php if( !$this->logic->is_license_expired() ) : ?>
						<div class="lh-card" style="padding:14px 14px 12px; margin-bottom:16px;">
							<h3 style="margin-top:4px;">Get Started</h3>
							<ol style="margin-left:18px;">
								<li style="margin:6px 0;">Configure Settings &nbsp;<a href="<?php echo $this->plugin_url('settings'); ?>">Open settings</a></li>
								<li style="margin:6px 0;">Create your first Condition &nbsp;<a href="<?php echo $this->plugin_url('add-condition'); ?>">Create</a></li>
								<li style="margin:6px 0;">Add a Goal to measure outcomes &nbsp;<a href="<?php echo $this->plugin_url('add-goal'); ?>">Create</a></li>
								<li style="margin:6px 0;">Install an Integration &nbsp;<a href="<?php echo $this->plugin_url('integrations'); ?>">Browse</a></li>
							</ol>
							<div style="margin-top:10px;">
					<a class="button button-primary button-hero" href="<?php echo $this->plugin_url('add-condition'); ?>">Create a Condition</a>
					<a class="button button-primary button-hero" href="<?php echo $this->plugin_url('add-goal'); ?>">Create a Goal</a>
							</div>
						</div>

                            <div class="lh-card" style="padding:14px 14px 8px;">
                                <h3 style="margin-top:4px;">Logic Hop Recipes</h3>
                                <p style="margin-top:6px;">Ready‑made personalizations to drop into your site.
                                    <a href="https://logichop.com/recipes/?ref=plugin" target="_blank">Explore Recipes</a>
                                </p>
                                <a class="button" href="<?php echo admin_url('admin.php?page=logichop-recipes'); ?>">Open Recipes</a>
                            </div>
					<?php endif; ?>

					<?php if ($condition_count == 0) : ?>
						<div class="lh-card" style="padding:14px 14px 12px; margin-top:16px;">
							<h3 style="margin-top:4px;"><span class="dashicons dashicons-star-filled"></span> New to personalization?</h3>
							<p>Start with our <a href="<?php echo $this->plugin_url('quickstart'); ?>" target="_blank">5‑Minute Quick Start Guide</a>.</p>
						</div>
					<?php endif; ?>
				</div>


				<!-- Middle: What you can do tiles -->
				<div class="welcome-panel-x-column">
					<h3>What you can do</h3>
					<div class="lh-card" style="padding:12px 14px; margin-bottom:12px;">
						<strong>Conditions</strong>
						<p style="margin:6px 0 10px;">Rules that decide what a visitor should see. Target by 40+ data points.</p>
						<a class="button button-primary" href="<?php echo $this->plugin_url('add-condition'); ?>">Create</a>
						<a class="button" href="<?php echo $this->plugin_url('conditions'); ?>">Browse</a>
					</div>
					<div class="lh-card" style="padding:12px 14px; margin-bottom:12px;">
						<strong>Goals</strong>
						<p style="margin:6px 0 10px;">Measure outcomes—clicks, signups, sales—and trigger next‑step personalization.</p>
						<a class="button button-primary" href="<?php echo $this->plugin_url('add-goal'); ?>">Create</a>
						<a class="button" href="<?php echo $this->plugin_url('goals'); ?>">Browse</a>
					</div>
					<div class="lh-card" style="padding:12px 14px;">
						<strong>Logic Bars & Blocks</strong>
						<p style="margin:6px 0 10px;">Announce offers or guide users with targeted pop‑ups, sticky bars and reusable blocks.</p>
						<a class="button" href="<?php echo $this->plugin_url('docs'); ?>" target="_blank">Learn</a>
					</div>

					<div class="lh-card" style="padding:12px 14px; margin-top:12px;">
						<strong>Inspect Usage & Recipes</strong>
						<p style="margin:6px 0 10px; color:#475569;">Visualize how Conditions, Logic Blocks, Variables, Logic Bars and Redirects are used across your site, then export/import them as shareable Recipes.</p>
						<div style="display:flex; gap:8px; flex-wrap:wrap;">
							<a class="button button-primary" href="<?php echo admin_url('admin.php?page=logichop-inspect'); ?>">Open Inspect</a>
							<a class="button" href="<?php echo admin_url('admin.php?page=logichop-recipes'); ?>">Open Recipes</a>
						</div>
					</div>
				</div>


				<!-- Right: Status & resources -->
				<div class="welcome-panel-x-column welcome-panel-x-last">
					<div class="lh-card" style="padding:14px 14px 10px; margin-bottom:12px;">
					<h3>Logic Hop Status</h3>
						<ul>
							<?php if ($this->logic->get_option('debug_mode', false)) : ?>
								<li><span class="dashicons dashicons-flag file-error"></span> <strong>Debug Mode Enabled</strong></li>
							<?php endif; ?>
							<li>
								<?php printf('<a href="%s"><span class="dashicons %s"></span> %s</a>', $this->plugin_url('conditions'), 'dashicons-randomize', sprintf(_n('%s Condition', '%s Conditions', $condition_count), $condition_count)); ?>
							</li>
							<li>
								<?php printf('<a href="%s"><span class="dashicons %s"></span> %s</a>', $this->plugin_url('goals'), 'dashicons-awards', sprintf(_n('%s Goal', '%s Goals', $goal_count), $goal_count)); ?>
							</li>
							<li><span class="dashicons dashicons-admin-settings"></span> <?php echo $this->logic->get_option('disable_conditional_css', false) ? 'CSS Conditions Disabled' : 'CSS Conditions Enabled'; ?></li>
							<li><span class="dashicons dashicons-admin-settings"></span> <?php echo $this->logic->get_option('js_tracking', false) ? 'Javascript Mode Enabled' : 'Javascript Mode Disabled'; ?></li>
							<li><a class="button" href="<?php echo $this->plugin_url('settings'); ?>">Open Settings</a> <a class="button" href="<?php echo admin_url('admin.php?page=logichop-tools'); ?>">Open Tools</a></li>
						</ul>
				</div>

					<div class="lh-card" style="padding:14px 14px 12px;">
					<h3><span class="dashicons dashicons-welcome-learn-more"></span> Personalization Resources</h3>
						<ul>
							<li><a href="<?php echo $this->plugin_url('quickstart'); ?>" target="_blank">Setup Guide</a></li>
							<li><a href="<?php echo $this->plugin_url('5min'); ?>" target="_blank">Five‑Minute Quick Start</a></li>
							<li><a href="<?php echo $this->plugin_url('docs'); ?>" target="_blank">Documentation</a></li>
							<li><a href="https://x.com/logichop" target="_blank" rel="noopener">Follow us on X (@logichop)</a></li>
                            <li>Extend Logic Hop with <a href="<?php echo $this->plugin_url('integrations'); ?>">Integrations</a></li>
						</ul>
					<?php if (!$this->logic->data_plan()) : ?>
							<p style="margin-top:6px;">Questions? <a href="mailto:info@logichop.com" target="_blank">info@logichop.com</a></p>
					<?php endif; ?>
					</div>
				</div>

			</div>
		</div>
	</div>

	<?php if( $condition_count < 5 ) : ?>
	<div id="dashboard-widgets-wrap">
		<div id="dashboard-widgets" class="metabox-holder">

			<div id="postbox-container-1" class="postbox-container">
				<div id="normal-sortables" class="meta-box-sortables ui-sortable">

					<div id="logichop-videos" class="postbox">
						<h2 class="logichop-metabox-title">Getting Started With Logic Hop</h2>
						<div class="inside">
							<p>New to Logic Hop, or to content personalization in general? No problem&mdash;we're here to help you get started.</p>
							<p>Check out <strong>our Famous Five Minute Quick Start Guide</strong> to get started.</p>
							<a class="button button-primary button-hero" href="<?php echo $this->plugin_url('5min'); ?>" target="_blank">Read The Guide</a>
						</div>
					</div>

				</div>
			</div>

			<div id="postbox-container-2" class="postbox-container">
				<div id="side-sortables" class="meta-box-sortables ui-sortable">
						<div id="logichop-blog" class="postbox ">
							<h2 class="logichop-metabox-title">Integrations</h2>
							<div class="inside">
								<p>Did you know that Logic Hop works with every major page builder, including Beaver Builder, Divi, and Elementor; marketing platforms like Drip and ConvertKit; and with data platforms like Google Analytics? Just install your integrations and uplevel your personalization.</p>
								<a class="button button-hero" href="<?php echo $this->plugin_url('integrations'); ?>" target="_blank">Add An Integration</a>
							</div>
						</div>
				</div>
			</div>

		</div>
	</div>
	<?php endif; ?>


	<div id="dashboard-widgets-wrap">
		<div id="dashboard-widgets" class="metabox-holder">

			<div id="postbox-container-1" class="postbox-container">
				<div id="normal-sortables" class="meta-box-sortables ui-sortable">

                    <div id="logichop-videos" class="postbox lh-card">
						<h2 class="logichop-metabox-title">Logic Hop Video Tutorials</h2>
						<div class="inside">
                            <div class="lh-video"><iframe src="https://www.youtube.com/embed/videoseries?list=PLxbGAv2YJgupG8pVa27623D7j3BynDeR-&amp;showinfo=0?ecver=2" width="640" height="360" frameborder="0" allowfullscreen></iframe></div>
						</div>
					</div>

				</div>
			</div>

			<div id="postbox-container-2" class="postbox-container">
				<div id="side-sortables" class="meta-box-sortables ui-sortable">

					<?php if ($blog_items) : ?>
						<div id="logichop-blog" class="postbox ">
							<h2 class="logichop-metabox-title">Logic Hop Tips, Tricks & Tutorials</h2>
							<div class="inside">
								<div class="main">
									<ul class="ul-disc">
										<?php
											if ($blog_count > 0) {
												foreach ($blog_items as $item) {
													printf('<li><a href="%s?ref=plugin" target="_blank">%s</a></li>',
														esc_url($item->get_permalink()),
														esc_html($item->get_title())
													);
												}
											}
										?>
									</ul>
								</div>
							</div>
						</div>
					<?php endif; ?>

				</div>
			</div>

		</div>
	</div>

</div>

<?php endif; ?>