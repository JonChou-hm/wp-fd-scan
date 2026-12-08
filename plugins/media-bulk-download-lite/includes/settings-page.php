<?php
defined( 'ABSPATH' ) || exit;

/**
 * Media Bulk Download — Settings / Upgrade page.
 *
 * The free plugin shows only an upgrade offer here. Pro features are delivered by
 * the separate "Media Bulk Download Pro" add-on from pluginnests.com, which adds
 * its own license-activation screen when installed.
 */

add_action( 'admin_menu', function () {
	add_options_page(
		'Media Bulk Download',
		'Media Bulk Download',
		'manage_options',
		'media-bulk-download-settings',
		'mbdl_render_settings_page'
	);
} );

function mbdl_render_settings_page(): void {
	$is_pro = mbdl_pro_is_active();
	?>
	<div class="wrap" style="max-width:820px;">
		<h1 style="display:flex;align-items:center;gap:10px;">
			Media Bulk Download
			<?php if ( $is_pro ) : ?>
				<span style="background:#16a34a;color:#fff;font-size:11px;font-weight:700;letter-spacing:.06em;padding:3px 10px;border-radius:100px;text-transform:uppercase;">PRO</span>
			<?php else : ?>
				<span style="background:#f1f5f9;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.06em;padding:3px 10px;border-radius:100px;text-transform:uppercase;">FREE</span>
			<?php endif; ?>
		</h1>

		<?php if ( $is_pro ) : ?>

		<div style="background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:20px 24px;margin:16px 0;">
			<p style="margin:0;font-size:15px;color:#15803d;">
				&#10003; <strong>Pro is active.</strong> All limits are removed, and your ZIPs keep their folder structure plus a metadata CSV.
			</p>
		</div>

		<?php else : ?>

		<!-- Upgrade banner -->
		<div style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);border-radius:12px;padding:32px 36px;margin:20px 0 28px;color:#fff;">
			<div style="display:inline-block;background:rgba(34,197,94,.2);color:#86efac;border:1px solid rgba(34,197,94,.4);border-radius:100px;font-size:11px;font-weight:700;letter-spacing:.06em;padding:3px 12px;text-transform:uppercase;margin-bottom:14px;">
				Upgrade
			</div>
			<h2 style="margin:0 0 10px;font-size:22px;font-weight:800;color:#fff;line-height:1.3;">
				Media Bulk Download Pro &mdash; <span style="color:#86efac;">$29/year</span>
			</h2>
			<p style="margin:0 0 20px;color:#94a3b8;font-size:14px;line-height:1.6;max-width:520px;">
				Remove every limit and unlock preserved folder structure plus a metadata CSV in every ZIP. Pro is a quick add-on you install alongside this plugin &mdash; nothing to migrate.
			</p>
			<a href="https://pluginnests.com/media-bulk-download#pricing" target="_blank" rel="noopener"
				style="display:inline-block;background:#22c55e;color:#fff;font-size:14px;font-weight:700;padding:11px 24px;border-radius:100px;text-decoration:none;">
				Get Pro &mdash; $29/year &rarr;
			</a>
		</div>

		<!-- Feature comparison -->
		<div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:24px 28px;margin-bottom:28px;">
			<h2 style="margin:0 0 20px;font-size:15px;font-weight:700;">Free vs Pro</h2>
			<table style="width:100%;border-collapse:collapse;font-size:13px;">
				<thead>
					<tr style="background:#f8fafc;">
						<th style="text-align:left;padding:10px 14px;border-bottom:2px solid #e2e8f0;color:#475569;font-weight:600;">Feature</th>
						<th style="text-align:center;padding:10px 14px;border-bottom:2px solid #e2e8f0;color:#475569;font-weight:600;width:90px;">Free</th>
						<th style="text-align:center;padding:10px 14px;border-bottom:2px solid #e2e8f0;color:#16a34a;font-weight:700;width:90px;">Pro</th>
					</tr>
				</thead>
				<tbody>
					<?php
					$rows = [
						[ 'Download as ZIP (Grid & List)', true,        true        ],
						[ 'Files per ZIP',                 '20 max',    'Unlimited' ],
						[ 'ZIP downloads per day',         '10/day',    'Unlimited' ],
						[ 'Cooldown between downloads',    '1 min',     'None'      ],
						[ 'Preserved folder structure',    false,       true        ],
						[ 'Metadata CSV in every ZIP',     false,       true        ],
						[ 'Commercial use license',        false,       true        ],
						[ 'Priority email support',        false,       true        ],
					];
					foreach ( $rows as $i => [$label, $free, $pro] ) :
						$bg = $i % 2 === 0 ? '' : 'background:#f8fafc;';
						$free_cell = is_bool( $free )
							? ( $free ? '<span style="color:#22c55e;font-weight:700;">&#10003;</span>' : '<span style="color:#cbd5e1;">&#8212;</span>' )
							: '<span style="color:#64748b;">' . esc_html( $free ) . '</span>';
						$pro_cell = is_bool( $pro )
							? ( $pro ? '<span style="color:#22c55e;font-weight:700;">&#10003;</span>' : '<span style="color:#cbd5e1;">&#8212;</span>' )
							: '<span style="color:#16a34a;font-weight:600;">' . esc_html( $pro ) . '</span>';
					?>
					<tr style="<?php echo esc_attr( $bg ); ?>">
						<td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;color:#334155;"><?php echo esc_html( $label ); ?></td>
						<td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;text-align:center;"><?php echo $free_cell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;text-align:center;"><?php echo $pro_cell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p style="margin:18px 0 0;color:#64748b;font-size:13px;">
				Already purchased? <a href="https://pluginnests.com/media-bulk-download" target="_blank" rel="noopener" style="color:#16a34a;">Download the Pro add-on &rarr;</a> and activate your license inside it.
			</p>
		</div>

		<?php endif; ?>

		<hr style="margin:8px 0 20px;">
		<p style="color:#94a3b8;font-size:12px;">
			Questions? Email <a href="mailto:support@pluginnests.com" style="color:#94a3b8;">support@pluginnests.com</a>
		</p>
	</div>
	<?php
}
