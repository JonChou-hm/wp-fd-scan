<?php
/**
 * Upgrade to Pro & Free vs Pro Feature Comparison View.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-upgrade-container" style="max-width: 1050px; margin: 0 auto; padding: 10px 0;">
	<!-- Banner Card -->
	<div style="background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #312e81 100%); border-radius: 16px; padding: 36px 32px; color: #fff; text-align: center; box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.4); margin-bottom: 32px; position: relative; overflow: hidden;">
		<div style="position: absolute; top: -50px; right: -50px; width: 200px; height: 200px; background: rgba(99, 102, 241, 0.15); border-radius: 50%; filter: blur(40px);"></div>
		
		<span style="background: rgba(245, 158, 11, 0.2); border: 1px solid rgba(245, 158, 11, 0.4); color: #fbbf24; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; padding: 5px 14px; border-radius: 20px; display: inline-block; margin-bottom: 14px;">
			⚡ <?php esc_html_e( 'UNLOCK ENTERPRISE CATALOG AUTOMATION', 'bajbulk-catalog-editor' ); ?>
		</span>
		
		<h2 style="font-size: 30px; font-weight: 800; margin: 0 0 12px 0; color: #ffffff; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
			<?php esc_html_e( 'Upgrade to BajBulk Pro', 'bajbulk-catalog-editor' ); ?>
		</h2>
		<p style="font-size: 15px; color: #cbd5e1; max-width: 680px; margin: 0 auto 24px auto; line-height: 1.6;">
			<?php esc_html_e( 'Automate product price changes on flash sale dates, rollback accidental catalog edits in 1-click, and use powerful regular expressions to transform product titles and SKUs instantly.', 'bajbulk-catalog-editor' ); ?>
		</p>
		
		<div style="display: flex; gap: 14px; justify-content: center; align-items: center; flex-wrap: wrap;">
			<a href="https://wbplugins.netlify.app/" target="_blank" class="wbpm-btn" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: #fff; font-weight: 700; font-size: 15px; padding: 12px 28px; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(245, 158, 11, 0.4); transition: transform 0.2s;">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
				<?php esc_html_e( 'Get BajBulk Pro License Now', 'bajbulk-catalog-editor' ); ?>
			</a>
			<button type="button" onclick="jQuery('.wbpm-tab[data-tab=\'settings\']').trigger('click');" class="wbpm-btn" style="background: rgba(255,255,255,0.1); color: #e2e8f0; font-weight: 600; font-size: 14px; padding: 12px 22px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); cursor: pointer;">
				🔑 <?php esc_html_e( 'Activate Existing License Key', 'bajbulk-catalog-editor' ); ?>
			</button>
		</div>
	</div>

	<!-- Free vs Pro Feature Comparison Matrix -->
	<div class="wbpm-card" style="background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0,0,0,0.03); overflow: hidden; margin-bottom: 32px;">
		<div style="padding: 20px 24px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
			<h3 style="margin: 0; font-size: 18px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
				<?php esc_html_e( 'Feature Comparison: Free Core vs BajBulk Pro', 'bajbulk-catalog-editor' ); ?>
			</h3>
		</div>

		<table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
			<thead>
				<tr style="background: #f1f5f9; color: #334155; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px;">
					<th style="padding: 14px 20px; width: 50%;"><?php esc_html_e( 'Feature / Capability', 'bajbulk-catalog-editor' ); ?></th>
					<th style="padding: 14px 20px; text-align: center; width: 25%;"><?php esc_html_e( 'Free Core', 'bajbulk-catalog-editor' ); ?></th>
					<th style="padding: 14px 20px; text-align: center; width: 25%; background: #eef2ff; color: #4338ca;"><?php esc_html_e( 'BajBulk Pro ⚡', 'bajbulk-catalog-editor' ); ?></th>
				</tr>
			</thead>
			<tbody style="color: #334155;">
				<tr style="border-bottom: 1px solid #f1f5f9;">
					<td style="padding: 14px 20px; font-weight: 600;"><?php esc_html_e( 'Bulk Inline Spreadsheet Editing (Titles, SKUs, Stock Qty, Status)', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9;">
					<td style="padding: 14px 20px; font-weight: 600;"><?php esc_html_e( 'Bulk Price Adjustments (Percentage & Fixed Increase / Decrease)', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9;">
					<td style="padding: 14px 20px; font-weight: 600;"><?php esc_html_e( 'Bulk Inventory & Stock Management', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9;">
					<td style="padding: 14px 20px; font-weight: 600;"><?php esc_html_e( 'CSV Product Export & Import Migration', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">✓ <?php esc_html_e( 'Included', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9; background: #fefce8;">
					<td style="padding: 14px 20px;">
						<strong style="color: #0f172a; display: block;">⚡ <?php esc_html_e( 'Automated Scheduled Actions', 'bajbulk-catalog-editor' ); ?></strong>
						<span style="font-size: 12px; color: #64748b;"><?php esc_html_e( 'Schedule price changes, flash sale ends, and stock updates for exact future dates', 'bajbulk-catalog-editor' ); ?></span>
					</td>
					<td style="padding: 14px 20px; text-align: center; color: #ef4444; font-weight: 700;">🔒 <?php esc_html_e( 'Locked', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">⭐ <?php esc_html_e( 'Full Access', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9; background: #fefce8;">
					<td style="padding: 14px 20px;">
						<strong style="color: #0f172a; display: block;">🔍 <?php esc_html_e( 'Advanced RegEx Find & Replace', 'bajbulk-catalog-editor' ); ?></strong>
						<span style="font-size: 12px; color: #64748b;"><?php esc_html_e( 'Search and replace complex text patterns across titles, SKUs, and descriptions', 'bajbulk-catalog-editor' ); ?></span>
					</td>
					<td style="padding: 14px 20px; text-align: center; color: #ef4444; font-weight: 700;">🔒 <?php esc_html_e( 'Locked', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">⭐ <?php esc_html_e( 'Full Access', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9; background: #fefce8;">
					<td style="padding: 14px 20px;">
						<strong style="color: #0f172a; display: block;">📜 <?php esc_html_e( 'Catalog Audit History & 1-Click Rollback', 'bajbulk-catalog-editor' ); ?></strong>
						<span style="font-size: 12px; color: #64748b;"><?php esc_html_e( 'Track all catalog modifications with user timestamps and revert any batch edit in 1-click', 'bajbulk-catalog-editor' ); ?></span>
					</td>
					<td style="padding: 14px 20px; text-align: center; color: #ef4444; font-weight: 700;">🔒 <?php esc_html_e( 'Locked', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">⭐ <?php esc_html_e( 'Full Access', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr style="border-bottom: 1px solid #f1f5f9; background: #fefce8;">
					<td style="padding: 14px 20px;">
						<strong style="color: #0f172a; display: block;">🚀 <?php esc_html_e( 'Run Now Instant Queue Execution', 'bajbulk-catalog-editor' ); ?></strong>
						<span style="font-size: 12px; color: #64748b;"><?php esc_html_e( 'Instantly trigger scheduled catalog events on demand', 'bajbulk-catalog-editor' ); ?></span>
					</td>
					<td style="padding: 14px 20px; text-align: center; color: #ef4444; font-weight: 700;">🔒 <?php esc_html_e( 'Locked', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #10b981; font-weight: 700; background: #faf5ff;">⭐ <?php esc_html_e( 'Full Access', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
				<tr>
					<td style="padding: 14px 20px; font-weight: 600;"><?php esc_html_e( 'Customer Support Service', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #64748b;"><?php esc_html_e( 'Community Support', 'bajbulk-catalog-editor' ); ?></td>
					<td style="padding: 14px 20px; text-align: center; color: #6366f1; font-weight: 700; background: #faf5ff;">⭐ <?php esc_html_e( 'Priority 24/7 VIP', 'bajbulk-catalog-editor' ); ?></td>
				</tr>
			</tbody>
		</table>
	</div>

	<!-- Bottom Action CTA Box -->
	<div style="text-align: center; padding: 24px; background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0;">
		<h4 style="margin: 0 0 8px 0; font-size: 18px; color: #0f172a;"><?php esc_html_e( 'Ready to supercharge your WooCommerce store?', 'bajbulk-catalog-editor' ); ?></h4>
		<p style="margin: 0 0 16px 0; color: #64748b; font-size: 14px;"><?php esc_html_e( 'Upgrade to BajBulk Pro today with instant license activation and lifetime updates.', 'bajbulk-catalog-editor' ); ?></p>
		<a href="https://wbplugins.netlify.app/" target="_blank" class="wbpm-btn" style="background: #4f46e5; color: #fff; font-weight: 700; font-size: 15px; padding: 12px 30px; border-radius: 8px; text-decoration: none; display: inline-block;">
			<?php esc_html_e( 'View Plans & Pricing on WBPlugins', 'bajbulk-catalog-editor' ); ?>
		</a>
	</div>
</div>
