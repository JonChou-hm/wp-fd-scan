<?php
/**
 * GCC Store Readiness Checklist, Plugin Settings, Language Switcher & WP-CLI Tab.
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$naqla_sz_gen        = $settings['general'];
$naqla_sz_dl_nonce   = wp_create_nonce( 'naqla_sz_download_nonce' );
$naqla_sz_export_url = add_query_arg( array( 'naqla_sz_download' => 'settings_json', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
?>
<div class="naqla-sz-grid naqla-sz-grid-2">
	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>🇸🇦 <?php echo esc_html( __( 'Post-Migration GCC Store Readiness Audit', 'naqla-for-salla-zid' ) ); ?></h2>
			<span class="naqla-sz-badge naqla-sz-badge-ok"><?php echo esc_html( (string) $readiness['score'] ); ?>%</span>
		</div>

		<div class="naqla-sz-table-wrap">
			<table class="naqla-sz-table">
				<tbody>
					<?php foreach ( (array) $readiness['checks'] as $naqla_sz_chk ) : ?>
						<tr>
							<td style="width:36px;"><?php echo ! empty( $naqla_sz_chk['pass'] ) ? '✅' : '⚠️'; ?></td>
							<td>
								<strong><?php echo esc_html( (string) $naqla_sz_chk['title'] ); ?></strong>
								<div class="naqla-sz-small-desc"><?php echo esc_html( (string) $naqla_sz_chk['detail'] ); ?></div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>⚙️ <?php echo esc_html( __( 'General Settings & Language', 'naqla-for-salla-zid' ) ); ?></h2>
		</div>

		<form class="naqla-sz-settings-form">
			<div class="naqla-sz-form-grid">
				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Plugin Interface Language', 'naqla-for-salla-zid' ) ); ?></label>
					<p class="description"><?php echo esc_html( __( 'The interface language follows your WordPress profile language (Users > Profile > Language).', 'naqla-for-salla-zid' ) ); ?></p>
				</div>

				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Dashboard Theme', 'naqla-for-salla-zid' ) ); ?></label>
					<select name="general[theme_mode]">
						<option value="light" <?php selected( (string) $naqla_sz_gen['theme_mode'], 'light' ); ?>><?php echo esc_html( __( 'Light Mode', 'naqla-for-salla-zid' ) ); ?></option>
						<option value="dark" <?php selected( (string) $naqla_sz_gen['theme_mode'], 'dark' ); ?>><?php echo esc_html( __( 'Dark Mode', 'naqla-for-salla-zid' ) ); ?></option>
					</select>
				</div>
			</div>

			<div class="naqla-sz-form-grid">
				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Default Country Code', 'naqla-for-salla-zid' ) ); ?></label>
					<input type="text" maxlength="2" name="general[default_country]" value="<?php echo esc_attr( (string) $naqla_sz_gen['default_country'] ); ?>" dir="ltr" />
				</div>
				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Default Currency', 'naqla-for-salla-zid' ) ); ?></label>
					<select name="general[default_currency]">
						<?php foreach ( array( 'SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'EGP', 'JOD', 'USD' ) as $naqla_sz_cur ) : ?>
							<option value="<?php echo esc_attr( $naqla_sz_cur ); ?>" <?php selected( (string) $naqla_sz_gen['default_currency'], $naqla_sz_cur ); ?>><?php echo esc_html( $naqla_sz_cur ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Category Hierarchy Separator', 'naqla-for-salla-zid' ) ); ?></label>
				<select name="import[category_separator]">
					<option value=">" <?php selected( (string) $settings['import']['category_separator'], '>' ); ?>>&gt; (عبايات &gt; يومية)</option>
					<option value="/" <?php selected( (string) $settings['import']['category_separator'], '/' ); ?>>/ (عبايات / يومية)</option>
					<option value="|" <?php selected( (string) $settings['import']['category_separator'], '|' ); ?>>| (عبايات | يومية)</option>
				</select>
			</div>

			<div class="naqla-sz-check-stack">
				<label class="naqla-sz-switch">
					<input type="checkbox" name="general[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $naqla_sz_gen['delete_data_on_uninstall'] ) ); ?> />
					<span><?php echo esc_html( __( 'Delete all plugin tables and settings permanently on uninstall', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
			</div>

			<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary">💾 <?php echo esc_html( __( 'Save Settings', 'naqla-for-salla-zid' ) ); ?></button>
		</form>
	</section>
</div>

<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>🧰 <?php echo esc_html( __( 'Settings Backup & WP-CLI Automation', 'naqla-for-salla-zid' ) ); ?></h2>
	</div>

	<div class="naqla-sz-btn-row" style="margin-bottom:12px;">
		<a href="<?php echo esc_url( $naqla_sz_export_url ); ?>" class="naqla-sz-btn">⬇️ <?php echo esc_html( __( 'Export Settings JSON', 'naqla-for-salla-zid' ) ); ?></a>
	</div>

	<div class="naqla-sz-field">
		<label><?php echo esc_html( __( 'Import Settings JSON', 'naqla-for-salla-zid' ) ); ?></label>
		<textarea id="naqla-sz-import-json" rows="3" placeholder="{ ... }" dir="ltr"></textarea>
	</div>
	<button type="button" class="naqla-sz-btn" id="naqla-sz-btn-import-settings">⬆️ <?php echo esc_html( __( 'Import JSON', 'naqla-for-salla-zid' ) ); ?></button>

	<pre class="naqla-sz-cli-box">wp naqla-sz import salla-products.xlsx --platform=salla --type=products --dry-run
wp naqla-sz import salla-products.xlsx --platform=salla --type=products
wp naqla-sz import zid-products.csv --platform=zid --type=products
wp naqla-sz import salla-orders.xlsx --platform=salla --type=orders
wp naqla-sz rollback 1</pre>
</section>
