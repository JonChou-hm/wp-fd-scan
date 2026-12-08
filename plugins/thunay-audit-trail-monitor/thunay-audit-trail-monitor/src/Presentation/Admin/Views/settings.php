<?php
/**
 * Settings screen.
 *
 * @var string|null   $notice
 * @var string|null   $error
 * @var int           $days
 * @var array<int>    $allowedDays
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables are scoped to the including controller method.

$retentionLabels = array(
	0   => __( 'Keep forever', 'thunay-audit-trail-monitor' ),
	7   => __( '7 days', 'thunay-audit-trail-monitor' ),
	30  => __( '30 days', 'thunay-audit-trail-monitor' ),
	90  => __( '90 days', 'thunay-audit-trail-monitor' ),
	180 => __( '180 days', 'thunay-audit-trail-monitor' ),
	365 => __( '1 year', 'thunay-audit-trail-monitor' ),
);
?>
<div class="wrap thunay-audit-trail-monitor">
	<h1><?php esc_html_e( 'Thunay Audit Trail Monitor Settings', 'thunay-audit-trail-monitor' ); ?></h1>

	<?php if ( $notice !== null ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html( $notice ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $error !== null ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php echo esc_html( $error ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'thunay_audit_trail_settings', '_wpnonce' ); ?>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="thunay-audit-trail-monitor-retention"><?php esc_html_e( 'Retention period', 'thunay-audit-trail-monitor' ); ?></label>
					</th>
					<td>
						<select id="thunay-audit-trail-monitor-retention" name="retention_days">
							<?php foreach ( $allowedDays as $value ) : ?>
								<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $days, $value ); ?>>
									<?php echo esc_html( $retentionLabels[ $value ] ?? (string) $value ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Audit entries older than this period are removed automatically by a daily scheduled job.', 'thunay-audit-trail-monitor' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>

		<p class="submit">
			<button type="submit" name="thunay_audit_trail_save" value="1" class="button button-primary">
				<?php esc_html_e( 'Save Changes', 'thunay-audit-trail-monitor' ); ?>
			</button>
		</p>
	</form>
</div>
