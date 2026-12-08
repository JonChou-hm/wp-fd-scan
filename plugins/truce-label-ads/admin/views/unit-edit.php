<?php
/**
 * Admin view: ad unit editor.
 *
 * @package TruceLabelAds
 * @var TLAds_Admin $admin
 * @var array       $settings
 * @var array       $unit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial; these variables are scoped to the including admin controller method, not the global namespace.

$u        = $unit;
$id       = (int) $u['id'];
$networks = TLAds_Networks::labels();
$ptypes   = get_post_types( array( 'public' => true ), 'objects' );
$form_url = $admin->page_url( TLAds_Admin::SLUG );
$pub_val  = '' !== $u['adsense_pub'] ? 'ca-pub-' . $u['adsense_pub'] : '';
?>

<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="tlads-form">
	<?php wp_nonce_field( 'tlads_save_unit' ); ?>
	<input type="hidden" name="tlads_save" value="unit" />
	<input type="hidden" name="unit_id" value="<?php echo esc_attr( $id ); ?>" />

	<div class="tlads-editbar">
		<div class="tlads-editbar-left">
			<a class="tlads-back" href="<?php echo esc_url( $form_url ); ?>" title="<?php esc_attr_e( 'Back', 'truce-label-ads' ); ?>"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
			<input type="text" name="unit[name]" value="<?php echo esc_attr( $u['name'] ); ?>" class="tlads-title-input" placeholder="<?php esc_attr_e( 'Ad name', 'truce-label-ads' ); ?>" />
		</div>
		<div class="tlads-editbar-right">
			<label class="tlads-switch">
				<input type="checkbox" name="unit[enabled]" value="1" <?php checked( $u['enabled'], 1 ); ?> />
				<span class="tlads-switch-track"><span class="tlads-switch-knob"></span></span>
				<span><?php esc_html_e( 'Enabled', 'truce-label-ads' ); ?></span>
			</label>
			<button type="submit" class="button button-primary button-hero"><span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save', 'truce-label-ads' ); ?></button>
		</div>
	</div>

	<div class="tlads-grid">
		<div class="tlads-col-main">

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-networking"></span> <?php esc_html_e( 'Ad network', 'truce-label-ads' ); ?></h3>

				<div class="tlads-field">
					<label for="tlads-network"><?php esc_html_e( 'Network', 'truce-label-ads' ); ?></label>
					<select id="tlads-network" name="unit[network]" class="js-tlads-network">
						<?php foreach ( $networks as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $u['network'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="tlads-help"><?php esc_html_e( 'You only enter IDs. The plugin builds the correct ad code for the network you pick — you never paste ad code yourself.', 'truce-label-ads' ); ?></p>
				</div>

				<!-- AdSense display -->
				<div class="tlads-net" data-network="adsense">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Publisher ID', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[adsense_pub]" value="<?php echo esc_attr( $pub_val ); ?>" placeholder="ca-pub-0000000000000000" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'From your AdSense account. The "ca-pub-" prefix is optional.', 'truce-label-ads' ); ?></p>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Ad slot ID', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[adsense_slot]" value="<?php echo esc_attr( $u['adsense_slot'] ); ?>" placeholder="1234567890" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'The numeric slot ID of the ad unit you created in AdSense.', 'truce-label-ads' ); ?></p>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Format', 'truce-label-ads' ); ?></label>
						<select name="unit[adsense_format]">
							<option value="auto" <?php selected( $u['adsense_format'], 'auto' ); ?>><?php esc_html_e( 'Responsive (recommended)', 'truce-label-ads' ); ?></option>
							<option value="in_article" <?php selected( $u['adsense_format'], 'in_article' ); ?>><?php esc_html_e( 'In-article (fluid)', 'truce-label-ads' ); ?></option>
							<option value="rectangle" <?php selected( $u['adsense_format'], 'rectangle' ); ?>><?php esc_html_e( 'Rectangle 336×280', 'truce-label-ads' ); ?></option>
							<option value="leaderboard" <?php selected( $u['adsense_format'], 'leaderboard' ); ?>><?php esc_html_e( 'Leaderboard 728×90', 'truce-label-ads' ); ?></option>
							<option value="skyscraper" <?php selected( $u['adsense_format'], 'skyscraper' ); ?>><?php esc_html_e( 'Skyscraper 160×600', 'truce-label-ads' ); ?></option>
						</select>
					</div>
				</div>

				<!-- AdSense Auto Ads -->
				<div class="tlads-net" data-network="adsense_auto">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Publisher ID', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[adsense_pub]" value="<?php echo esc_attr( $pub_val ); ?>" placeholder="ca-pub-0000000000000000" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'Auto Ads are enabled in your AdSense account. Set Placement to “Header” so the code loads site-wide.', 'truce-label-ads' ); ?></p>
					</div>
				</div>

				<!-- Google Ad Manager -->
				<div class="tlads-net" data-network="gam">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Network code', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[gam_network]" value="<?php echo esc_attr( $u['gam_network'] ); ?>" placeholder="23044683" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'Your Google Ad Manager network/account number.', 'truce-label-ads' ); ?></p>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Ad unit name / path', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[gam_path]" value="<?php echo esc_attr( $u['gam_path'] ); ?>" placeholder="Homepage_Leaderboard" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'The ad unit name as defined in Ad Manager (slashes allowed for sub-units).', 'truce-label-ads' ); ?></p>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Size(s)', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[gam_sizes]" value="<?php echo esc_attr( $u['gam_sizes'] ); ?>" placeholder="300x250,728x90" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'One or more sizes, comma-separated (WxH).', 'truce-label-ads' ); ?></p>
					</div>
				</div>

				<!-- Media.net -->
				<div class="tlads-net" data-network="medianet">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Customer ID (CID)', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[medianet_cid]" value="<?php echo esc_attr( $u['medianet_cid'] ); ?>" placeholder="8CUXXXXXX" class="regular-text" />
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Ad unit / tag ID', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[medianet_tag]" value="<?php echo esc_attr( $u['medianet_tag'] ); ?>" placeholder="123456789" class="regular-text" />
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Size', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[medianet_size]" value="<?php echo esc_attr( $u['medianet_size'] ); ?>" placeholder="300x250" class="regular-text" />
					</div>
				</div>

				<!-- Ezoic -->
				<div class="tlads-net" data-network="ezoic">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Placeholder ID', 'truce-label-ads' ); ?></label>
						<input type="text" name="unit[ezoic_id]" value="<?php echo esc_attr( $u['ezoic_id'] ); ?>" placeholder="101" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'The numeric ID of the Ezoic placeholder. Ezoic fills it via your Ezoic integration.', 'truce-label-ads' ); ?></p>
					</div>
				</div>

				<!-- Direct / Affiliate banner -->
				<div class="tlads-net" data-network="direct affiliate">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Image', 'truce-label-ads' ); ?></label>
						<div class="tlads-image-row">
							<input type="url" name="unit[banner_img]" id="tlads-banner-img" value="<?php echo esc_attr( $u['banner_img'] ); ?>" placeholder="https://example.com/banner.jpg" class="regular-text" />
							<button type="button" class="button js-tlads-media"><span class="dashicons dashicons-format-image"></span> <?php esc_html_e( 'Select', 'truce-label-ads' ); ?></button>
						</div>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Link URL', 'truce-label-ads' ); ?></label>
						<input type="url" name="unit[banner_url]" value="<?php echo esc_attr( $u['banner_url'] ); ?>" placeholder="https://example.com/landing" class="regular-text" />
						<p class="tlads-help"><?php esc_html_e( 'Where the banner links to (e.g. your affiliate link). Amazon Associates banners work here too.', 'truce-label-ads' ); ?></p>
					</div>
					<div class="tlads-field-inline">
						<div class="tlads-field">
							<label><?php esc_html_e( 'Alt text', 'truce-label-ads' ); ?></label>
							<input type="text" name="unit[banner_alt]" value="<?php echo esc_attr( $u['banner_alt'] ); ?>" class="regular-text" />
						</div>
						<div class="tlads-field tlads-field-narrow">
							<label><?php esc_html_e( 'Width', 'truce-label-ads' ); ?></label>
							<input type="number" min="0" max="2000" name="unit[banner_w]" value="<?php echo esc_attr( $u['banner_w'] ); ?>" />
						</div>
						<div class="tlads-field tlads-field-narrow">
							<label><?php esc_html_e( 'Height', 'truce-label-ads' ); ?></label>
							<input type="number" min="0" max="2000" name="unit[banner_h]" value="<?php echo esc_attr( $u['banner_h'] ); ?>" />
						</div>
					</div>
					<div class="tlads-field">
						<label><?php esc_html_e( 'Link rel', 'truce-label-ads' ); ?></label>
						<select name="unit[banner_rel]">
							<option value="sponsored" <?php selected( $u['banner_rel'], 'sponsored' ); ?>><?php esc_html_e( 'sponsored (recommended for ads)', 'truce-label-ads' ); ?></option>
							<option value="nofollow" <?php selected( $u['banner_rel'], 'nofollow' ); ?>>nofollow</option>
							<option value="none" <?php selected( $u['banner_rel'], 'none' ); ?>><?php esc_html_e( 'none', 'truce-label-ads' ); ?></option>
						</select>
					</div>
				</div>
			</section>

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-location-alt"></span> <?php esc_html_e( 'Placement', 'truce-label-ads' ); ?></h3>
				<div class="tlads-field">
					<label for="tlads-placement"><?php esc_html_e( 'Where should this ad show?', 'truce-label-ads' ); ?></label>
					<select id="tlads-placement" name="unit[placement]" class="js-tlads-placement">
						<option value="manual" <?php selected( $u['placement'], 'manual' ); ?>><?php esc_html_e( 'Manual — shortcode or widget only', 'truce-label-ads' ); ?></option>
						<option value="before_content" <?php selected( $u['placement'], 'before_content' ); ?>><?php esc_html_e( 'Before the content', 'truce-label-ads' ); ?></option>
						<option value="after_content" <?php selected( $u['placement'], 'after_content' ); ?>><?php esc_html_e( 'After the content', 'truce-label-ads' ); ?></option>
						<option value="both_content" <?php selected( $u['placement'], 'both_content' ); ?>><?php esc_html_e( 'Before and after the content', 'truce-label-ads' ); ?></option>
						<option value="after_paragraph" <?php selected( $u['placement'], 'after_paragraph' ); ?>><?php esc_html_e( 'After a paragraph', 'truce-label-ads' ); ?></option>
						<option value="header" <?php selected( $u['placement'], 'header' ); ?>><?php esc_html_e( 'Header — site-wide (use for Auto Ads)', 'truce-label-ads' ); ?></option>
						<option value="footer" <?php selected( $u['placement'], 'footer' ); ?>><?php esc_html_e( 'Footer — site-wide', 'truce-label-ads' ); ?></option>
					</select>
				</div>

				<div class="tlads-dep" data-dep="placement" data-show="after_paragraph">
					<div class="tlads-field tlads-field-narrow">
						<label><?php esc_html_e( 'Paragraph number', 'truce-label-ads' ); ?></label>
						<input type="number" min="1" max="50" name="unit[paragraph]" value="<?php echo esc_attr( $u['paragraph'] ); ?>" />
					</div>
				</div>

				<div class="tlads-dep" data-dep="placement" data-show="before_content,after_content,both_content,after_paragraph">
					<div class="tlads-field">
						<label><?php esc_html_e( 'Show on these post types', 'truce-label-ads' ); ?></label>
						<div class="tlads-checkgrid">
							<?php foreach ( $ptypes as $pt ) : ?>
								<label class="tlads-checkpill">
									<input type="checkbox" name="unit[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, (array) $u['post_types'], true ) ); ?> />
									<?php echo esc_html( $pt->labels->singular_name ); ?>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="tlads-help"><?php esc_html_e( 'Applies to content placements. Header and Footer are always site-wide.', 'truce-label-ads' ); ?></p>
					</div>
				</div>
			</section>

		</div>

		<div class="tlads-col-side">
			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-admin-appearance"></span> <?php esc_html_e( 'Display', 'truce-label-ads' ); ?></h3>

				<div class="tlads-field">
					<label><?php esc_html_e( 'Alignment', 'truce-label-ads' ); ?></label>
					<select name="unit[align]">
						<option value="center" <?php selected( $u['align'], 'center' ); ?>><?php esc_html_e( 'Center', 'truce-label-ads' ); ?></option>
						<option value="left" <?php selected( $u['align'], 'left' ); ?>><?php esc_html_e( 'Left', 'truce-label-ads' ); ?></option>
						<option value="right" <?php selected( $u['align'], 'right' ); ?>><?php esc_html_e( 'Right', 'truce-label-ads' ); ?></option>
						<option value="none" <?php selected( $u['align'], 'none' ); ?>><?php esc_html_e( 'None', 'truce-label-ads' ); ?></option>
					</select>
				</div>

				<div class="tlads-field">
					<label><?php esc_html_e( 'Label above ad (optional)', 'truce-label-ads' ); ?></label>
					<input type="text" name="unit[label]" value="<?php echo esc_attr( $u['label'] ); ?>" placeholder="<?php esc_attr_e( 'Advertisement', 'truce-label-ads' ); ?>" class="regular-text" />
				</div>

				<div class="tlads-field">
					<label><?php esc_html_e( 'Show on devices', 'truce-label-ads' ); ?></label>
					<div class="tlads-checkgrid">
						<label class="tlads-checkpill"><input type="checkbox" name="unit[show_desktop]" value="1" <?php checked( $u['show_desktop'], 1 ); ?> /> <?php esc_html_e( 'Desktop', 'truce-label-ads' ); ?></label>
						<label class="tlads-checkpill"><input type="checkbox" name="unit[show_tablet]" value="1" <?php checked( $u['show_tablet'], 1 ); ?> /> <?php esc_html_e( 'Tablet', 'truce-label-ads' ); ?></label>
						<label class="tlads-checkpill"><input type="checkbox" name="unit[show_mobile]" value="1" <?php checked( $u['show_mobile'], 1 ); ?> /> <?php esc_html_e( 'Mobile', 'truce-label-ads' ); ?></label>
					</div>
				</div>

				<div class="tlads-field tlads-field-narrow">
					<label><?php esc_html_e( 'Vertical spacing (px)', 'truce-label-ads' ); ?></label>
					<input type="number" min="0" max="200" name="unit[margin]" value="<?php echo esc_attr( $u['margin'] ); ?>" />
				</div>
			</section>

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-editor-code"></span> <?php esc_html_e( 'Manual placement', 'truce-label-ads' ); ?></h3>
				<p class="tlads-help"><?php esc_html_e( 'Paste this shortcode into any post, page, or text widget:', 'truce-label-ads' ); ?></p>
				<code class="tlads-shortcode" data-copy='[tlads_ad id="<?php echo esc_attr( $id ); ?>"]'>[tlads_ad id="<?php echo esc_html( $id ); ?>"]</code>
			</section>
		</div>
	</div>
</form>
