<?php

/**
 * Template part for displaying single posts.
 *
 * @link https://codex.wordpress.org/Template_Hierarchy
 *
 * @package webseide
 */
global $post, $plugin_dpc;

$post_ID = get_the_ID();

// do a redirect if configured in post
if (get_post_meta($post_ID, 'redirect', true) != '') {
	header('HTTP/1.1 301 Moved Permanently');
	header('Location:' . get_post_meta(get_the_ID(), 'redirect', true));
	exit;
}

$settings		= get_post_meta($post_ID, 'jobsettings', true);
$hide_title 	= is_singular('webseide_jobs') && get_theme_mod('webseide_h1-pages') == '1' ? true : false;
$caption 		= (!is_singular('post') ? false : get_post(get_post_thumbnail_id()));


// prepare shema.org data - START  ------------------------------------------------------------------
$image = get_the_post_thumbnail_url($post->ID, 'webseide_large');
if (!$image) {
	$image = get_theme_mod('webseide_logo');
} // fallback to website logo

$authorName = get_the_author_meta('user_nicename');
if (is_object($plugin_dpc) && is_object($metadata = $plugin_dpc->getModuleInstance('basic', 'metadata')) && method_exists($metadata, 'getWebsiteTitle')) {
	$publisherName = $metadata->getWebsiteTitle();
} else {
	$publisherName = get_option('blogname');
}

// Get default values for  the  job location from the plugin Microdata company loocation settings
if (isset($plugin_dpc) && is_object($plugin_dpc) && method_exists($plugin_dpc, 'getModuleSettings')) {
	$module_settings = $plugin_dpc->getModuleSettings( 'professional_microdata' );
}
// prepare shema.org data - END   ------------------------------------------------------------------

get_header();
?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">

		<div class="blogdetailcontent">
			<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
				<?php if (has_post_thumbnail($post->ID)): ?>
					<div class="fullthumbnail" style="background-image: url('<?php echo esc_url((get_theme_mod('webseide_layout') == 'edge-dropping' ?  get_the_post_thumbnail_url($post->ID, 'full') : get_the_post_thumbnail_url($post->ID, 'webseide_large'))); ?>')"></div>
					<?php if (is_object($caption) && $caption->post_excerpt) : ?>
						<p class="caption"><?php echo esc_html($caption->post_excerpt); ?></p>
					<?php endif; ?>
				<?php endif; ?>


				<header class="entry-header">
					<?php
					if (!$hide_title) {
						the_title('<h1 class="entry-title">', '</h1>');
					}
					?>
					<strong class="post-intro"><?php echo (function_exists('webseide_get_post_intro') ? webseide_get_post_intro() : ''); ?></strong>
					<div class="entry-meta">
						<?php
						if (function_exists('webseide_posted_on')) {
							webseide_posted_on(array(
								'delimiter' => ' · ',
								'show_author' => (is_author() ? false : true),
								'show_date' => true,
								'show_category' => (is_category() ? false : true),
								'show_reading_time' => true
							));
						}
						?>
					</div><!-- .entry-meta -->
				</header><!-- .entry-header -->

				<div class="entry-content">
					<?php the_content(); ?>
				</div><!-- .entry-content -->


				<footer class="entry-footer">
					<?php
					if (function_exists('webseide_entry_footer')) {
						webseide_entry_footer();
					}
					?>
				</footer><!-- .entry-footer -->

			</article><!-- #post-## -->
		</div> <!-- .blogdetailcontent -->

	</main><!-- #main -->
</div><!-- #primary -->

<!-- Schema data -->
<script type="application/ld+json">
	{
		"@context": "https://schema.org/",
		"@type": "JobPosting",
		"title": "<?php echo esc_attr(get_the_title()); ?>",
		"description": "<?php echo esc_attr(get_the_excerpt()); ?>",
		"datePosted": "<?php echo esc_attr(!empty($settings['hiring_date']) ? gmdate('Y-m-d', $settings['hiring_date']) : get_the_date('Y-m-d')); ?>",
		"validThrough": "<?php echo esc_attr(!empty($settings['deadline']) ? gmdate('Y-m-d\TH:i:s\Z', $settings['deadline']) : ''); ?>",
		"employmentType": <?php echo json_encode(array_map('trim', json_decode($settings['employment_type'], true) ?: [])); ?>,
		"hiringOrganization": {
			"@type": "Organization",
			"name": "<?php echo esc_attr(get_bloginfo('name')); ?>",
			"sameAs": "<?php echo esc_url(site_url()); ?>",
			"logo": "<?php echo esc_url(get_site_icon_url()); ?>"
		}
		<?php
		// Job Location - only output if we have terms
		$terms = get_the_terms($post->ID, 'dpc_job_location');
		if (!empty($terms) && !is_wp_error($terms)) {
			$first_term = reset($terms);
			$term_settings = get_term_meta($first_term->term_id, 'job_category_settings', true);

			// Build address parts safely, skipping empty ones
			$address_parts = [];
			if (!empty($term_settings['street'])) {
				$address_parts[] = '"streetAddress": "' . esc_attr($term_settings['street']) . '"';
			}
			if (!empty($term_settings['city'])) {
				$address_parts[] = '"addressLocality": "' . esc_attr($term_settings['city']) . '"';
			}
			if (!empty($term_settings['postalcode'])) {
				$address_parts[] = '"postalCode": "' . esc_attr($term_settings['postalcode']) . '"';
			}
			if (!empty($term_settings['country'])) {
				$address_parts[] = '"addressCountry": "' . esc_attr($term_settings['country']) . '"';
			}
			if (!empty($term_settings['state'])) {
				$address_parts[] = '"addressRegion": "' . esc_attr($term_settings['state']) . '"';
			}

			if (!empty($address_parts)) {
				echo ','; // comma before jobLocation because previous property did not end with comma
		?> "jobLocation": {
					"@type": "Place",
					"address": {
						"@type": "PostalAddress",
						<?php echo implode(",\n", $address_parts); ?>
					}
				}
			<?php
			}
		} else {
			// If no terms, we can still output a generic job location
			echo ','; // comma before jobLocation because previous property did not end with comma
			?>
			"jobLocation": {
				"@type": "Place",
				"address": {
					"@type": "PostalAddress",
					"streetAddress": "<?php echo esc_attr(!empty($settings['street_address']) ? $settings['street_address'] : (!empty($module_settings['global_street_address']) ? $module_settings['global_street_address'] : '')); ?>",
					"addressLocality": "<?php echo esc_attr(!empty($settings['address_locality']) ? $settings['address_locality'] : (!empty($module_settings['global_address_locality']) ? $module_settings['global_address_locality'] : '')); ?>",
					"addressRegion": "<?php echo esc_attr(!empty($settings['address_region']) ? $settings['address_region'] : (!empty($module_settings['global_address_region']) ? $module_settings['global_address_region'] : '')); ?>",
					"postalCode": "<?php echo esc_attr(!empty($settings['postal_code']) ? $settings['postal_code'] : (!empty($module_settings['global_postal_code']) ? $module_settings['global_postal_code'] : '')); ?>",
					"addressCountry": "<?php echo esc_attr(!empty($settings['address_country']) ? $settings['address_country'] : (!empty($module_settings['global_address_country']) ? $module_settings['global_address_country'] : '')); ?>"
				}
			}
		}

		// baseSalary - only output if set and has valid numeric value
		if (!empty($settings['base_salary']) && is_numeric($settings['base_salary'])) {
			// If jobLocation was output, we need a comma before baseSalary
			echo ',';
			?> "baseSalary": {
				"@type": "MonetaryAmount",
				"currency": "<?php echo esc_attr(!empty($settings['currency']) ? $settings['currency'] : 'EUR'); ?>",
				"value": {
					"@type": "QuantitativeValue",
					"value": <?php echo esc_attr($settings['base_salary']); ?>,
					"unitText": "<?php echo esc_attr(!empty($settings['base_salary_unit']) ? $settings['base_salary_unit'] : 'YEAR'); ?>"
				}
			}
		<?php
		}
		?>
	}
</script>

<?php get_footer(); ?>