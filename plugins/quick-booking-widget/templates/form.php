<?php
/**
 * Free booking form — live style (dates/times/guests → details).
 * Multi-step Pro wizard lives in form-wizard.php (license required).
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This file is only ever included from within a prefixed qbwdgt_ function; these are local template variables, not real globals.

global $qbwdgt_uid, $qbwdgt_layout;

$qbwdgt_s      = qbwdgt_get_settings();
$qbwdgt_labels = qbwdgt_get_field_labels();
$qbwdgt_uid    = isset( $qbwdgt_uid ) ? $qbwdgt_uid : 'i1';
$qbwdgt_layout = isset( $qbwdgt_layout ) ? $qbwdgt_layout : qbwdgt_parse_layout_atts( array() );

$is_popup               = ( 'popup' === $qbwdgt_layout['mode'] );
$step1_use_percent      = qbwdgt_use_percent_step1_layout( $is_popup );
$inline_guests_same_row = ( ! $is_popup && ! $step1_use_percent && isset( $qbwdgt_s['inline_guests_same_row'] ) && '1' === $qbwdgt_s['inline_guests_same_row'] );
$step1_row_class        = $step1_use_percent ? 'qb-fields-row qb-col-flex-row' : 'qb-fields-row qb-inline-bar' . ( $inline_guests_same_row ? ' qb-inline-guests-top' : '' );

$root_classes = array(
	'qb-booking-root',
	'qb-mode-' . sanitize_html_class( $qbwdgt_layout['mode'] ),
	'qb-layout-' . sanitize_html_class( $qbwdgt_layout['layout'] ),
	'qb-cols-' . sanitize_html_class( $qbwdgt_layout['columns'] ),
	'qb-align-' . sanitize_html_class( $qbwdgt_layout['align'] ),
	'qb-theme-' . sanitize_html_class( $qbwdgt_s['theme_preset'] ),
	'qb-wrap-' . sanitize_html_class( $qbwdgt_s['wrapper_bg'] ),
);

?>
<div class="<?php echo esc_attr( implode( ' ', $root_classes ) ); ?>" data-qb-root="<?php echo esc_attr( $qbwdgt_uid ); ?>" data-qb-wizard="0">

<?php if ( $is_popup ) : ?>
	<button type="button" class="qb-popup-trigger qb-btn-check">
		<?php echo esc_html( $qbwdgt_layout['trigger'] ); ?>
	</button>
	<div class="qb-popup-overlay qb-hidden qb-layout-<?php echo esc_attr( $qbwdgt_layout['layout'] ); ?> qb-cols-<?php echo esc_attr( $qbwdgt_layout['columns'] ); ?>" aria-hidden="true">
		<div class="qb-popup-dialog" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $qbwdgt_s['form_title'] ); ?>">
			<button type="button" class="qb-popup-close" aria-label="<?php esc_attr_e( 'Close', 'quick-booking-widget' ); ?>">&times;</button>
<?php endif; ?>

	<div class="qb-hero-wrapper" style="max-width:<?php echo esc_attr( $qbwdgt_layout['max_width'] ); ?>;width:100%;">
		<div class="qb-arrows-deco"></div>
		<div class="qb-booking-panel">
			<h2 class="qb-title"><?php echo esc_html( $qbwdgt_s['form_title'] ); ?></h2>

			<div class="qb-step qb-step-1">
				<div class="<?php echo esc_attr( $step1_row_class ); ?>">
					<div <?php echo qbwdgt_field_group_open( 'arrival_date', '', $step1_use_percent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'arrival_date' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['date1'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="date" class="qb-arrival-date" id="<?php echo esc_attr( qbwdgt_field_id( 'arrival_date' ) ); ?>" name="arrival_date" required>
							<?php qbwdgt_field_trigger( 'date' ); ?>
						</div>
					</div>
					<div <?php echo qbwdgt_field_group_open( 'arrival_time', '', $step1_use_percent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'arrival_time' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['time1'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="time" class="qb-arrival-time" id="<?php echo esc_attr( qbwdgt_field_id( 'arrival_time' ) ); ?>" name="arrival_time" required>
							<?php qbwdgt_field_trigger( 'time' ); ?>
						</div>
					</div>
					<div <?php echo qbwdgt_field_group_open( 'return_date', '', $step1_use_percent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'return_date' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['date2'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="date" class="qb-return-date" id="<?php echo esc_attr( qbwdgt_field_id( 'return_date' ) ); ?>" name="return_date" required>
							<?php qbwdgt_field_trigger( 'date' ); ?>
						</div>
					</div>
					<div <?php echo qbwdgt_field_group_open( 'return_time', '', $step1_use_percent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'return_time' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['time2'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="time" class="qb-return-time" id="<?php echo esc_attr( qbwdgt_field_id( 'return_time' ) ); ?>" name="return_time" required>
							<?php qbwdgt_field_trigger( 'time' ); ?>
						</div>
					</div>
					<?php if ( '1' === $qbwdgt_s['show_guests_field'] ) : ?>
					<div <?php echo qbwdgt_field_group_open( 'guests', 'qb-field-guests', $step1_use_percent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'guests' ) ); ?>"><?php echo esc_html( $qbwdgt_s['guests_label'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="number" class="qb-guests" id="<?php echo esc_attr( qbwdgt_field_id( 'guests' ) ); ?>" name="guests" min="1" max="99" value="1" required>
							<?php qbwdgt_field_trigger( 'number' ); ?>
						</div>
					</div>
					<?php endif; ?>
					<?php if ( $step1_use_percent ) : ?>
					<button type="button" class="qb-btn-check qb-next-btn qb-fw-100" style="grid-column:span 12" data-qb-span="12"><?php echo esc_html( $qbwdgt_s['btn_step1'] ); ?></button>
					<?php else : ?>
					<button type="button" class="qb-btn-check qb-next-btn"><?php echo esc_html( $qbwdgt_s['btn_step1'] ); ?></button>
					<?php endif; ?>
				</div>
			</div>

			<div class="qb-step qb-step-2 qb-hidden">
				<div class="qb-details-row qb-col-flex-row">
					<div <?php echo qbwdgt_field_group_open( 'customer_name', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'customer_name' ) ); ?>"><?php esc_html_e( 'Full Name', 'quick-booking-widget' ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="text" class="qb-customer-name" id="<?php echo esc_attr( qbwdgt_field_id( 'customer_name' ) ); ?>" name="customer_name" placeholder="John Doe" required>
							<?php qbwdgt_field_trigger( 'text' ); ?>
						</div>
					</div>
					<div <?php echo qbwdgt_field_group_open( 'customer_email', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'customer_email' ) ); ?>"><?php esc_html_e( 'Email', 'quick-booking-widget' ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="email" class="qb-customer-email" id="<?php echo esc_attr( qbwdgt_field_id( 'customer_email' ) ); ?>" name="customer_email" placeholder="john@example.com" required>
							<?php qbwdgt_field_trigger( 'email' ); ?>
						</div>
					</div>
					<div <?php echo qbwdgt_field_group_open( 'customer_phone', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'customer_phone' ) ); ?>"><?php esc_html_e( 'Phone', 'quick-booking-widget' ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="tel" class="qb-customer-phone" id="<?php echo esc_attr( qbwdgt_field_id( 'customer_phone' ) ); ?>" name="customer_phone" placeholder="+1 234 567 8900">
							<?php qbwdgt_field_trigger( 'tel' ); ?>
						</div>
					</div>
					<?php if ( '1' === $qbwdgt_s['show_notes_field'] ) : ?>
					<div <?php echo qbwdgt_field_group_open( 'booking_notes', 'qb-field-notes', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'booking_notes' ) ); ?>"><?php esc_html_e( 'Special requests', 'quick-booking-widget' ); ?></label>
						<div class="qb-input-wrap">
							<textarea class="qb-booking-notes" id="<?php echo esc_attr( qbwdgt_field_id( 'booking_notes' ) ); ?>" name="booking_notes" rows="3" placeholder="<?php esc_attr_e( 'Optional notes…', 'quick-booking-widget' ); ?>"></textarea>
						</div>
					</div>
					<?php endif; ?>
					<?php do_action( 'qbwdgt_form_after_customer_details' ); ?>
					<div class="qb-step2-actions qb-fw-100" style="grid-column:span 12" data-qb-span="12">
						<button type="button" class="qb-btn-back qb-back-btn">← <?php esc_html_e( 'Back', 'quick-booking-widget' ); ?></button>
						<button type="button" class="qb-btn-check qb-submit-btn"><?php echo esc_html( $qbwdgt_s['btn_step2'] ); ?></button>
					</div>
				</div>
			</div>

			<div class="qb-notice qb-hidden"></div>
			<div class="qb-loading qb-hidden"><span class="qb-spinner"></span> <?php esc_html_e( 'Processing…', 'quick-booking-widget' ); ?></div>
		</div>
	</div>

<?php if ( $is_popup ) : ?>
		</div>
	</div>
<?php endif; ?>

</div>
