<?php
/**
 * Booking form template — Pro multi-step wizard (requires valid license).
 *
 * Steps: Service → Time → Details → [Payment] → Done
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

$is_popup          = ( 'popup' === $qbwdgt_layout['mode'] );
$step1_use_percent = qbwdgt_use_percent_step1_layout( $is_popup );
$show_progress     = ! isset( $qbwdgt_s['show_progress_tracker'] ) || '1' === $qbwdgt_s['show_progress_tracker'];
$show_payment      = function_exists( 'qbwdgt_show_payment_step' ) && qbwdgt_show_payment_step();
$show_repeat       = (bool) apply_filters( 'qbwdgt_wizard_show_repeat_step', false );
if ( $show_repeat && $show_payment ) {
	$done_step      = 6;
	$progress_class = 'qb-progress-6';
	$details_step   = 4;
	$payment_step   = 5;
} elseif ( $show_repeat ) {
	$done_step      = 5;
	$progress_class = 'qb-progress-5';
	$details_step   = 4;
	$payment_step   = 0;
} elseif ( $show_payment ) {
	$done_step      = 5;
	$progress_class = 'qb-progress-5';
	$details_step   = 3;
	$payment_step   = 4;
} else {
	$done_step      = 4;
	$progress_class = 'qb-progress-4';
	$details_step   = 3;
	$payment_step   = 0;
}
// Single booking is the default path. Pro opt-in checkbox can send Time → Repeat (3).
$time_next_step = $details_step;

$business_type = isset( $qbwdgt_s['business_type'] ) ? $qbwdgt_s['business_type'] : 'hotel';

$root_classes = array(
	'qb-booking-root',
	'qb-wizard',
	'qb-mode-' . sanitize_html_class( $qbwdgt_layout['mode'] ),
	'qb-layout-' . sanitize_html_class( $qbwdgt_layout['layout'] ),
	'qb-cols-' . sanitize_html_class( $qbwdgt_layout['columns'] ),
	'qb-align-' . sanitize_html_class( $qbwdgt_layout['align'] ),
	'qb-theme-' . sanitize_html_class( $qbwdgt_s['theme_preset'] ),
	'qb-wrap-' . sanitize_html_class( $qbwdgt_s['wrapper_bg'] ),
	'qb-biz-' . sanitize_html_class( $business_type ),
);
if ( $show_payment ) {
	$root_classes[] = 'qb-has-payment';
}

?>
<div
	class="<?php echo esc_attr( implode( ' ', $root_classes ) ); ?>"
	data-qb-root="<?php echo esc_attr( $qbwdgt_uid ); ?>"
	data-qb-wizard="1"
	data-business-type="<?php echo esc_attr( $business_type ); ?>"
	data-has-payment="<?php echo $show_payment ? '1' : '0'; ?>"
	data-done-step="<?php echo esc_attr( (string) $done_step ); ?>"
>

<?php if ( $is_popup ) : ?>
	<button type="button" class="qb-popup-trigger qb-btn-check">
		<?php echo esc_html( $qbwdgt_layout['trigger'] ); ?>
	</button>
	<div class="qb-popup-overlay qb-hidden qb-layout-<?php echo esc_attr( $qbwdgt_layout['layout'] ); ?> qb-cols-<?php echo esc_attr( $qbwdgt_layout['columns'] ); ?>" aria-hidden="true">
		<div class="qb-popup-dialog" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $qbwdgt_s['form_title'] ); ?>">
			<button type="button" class="qb-popup-close" aria-label="<?php esc_attr_e( 'Close', 'quick-booking-widget' ); ?>">&times;</button>
<?php endif; ?>

	<div class="qb-hero-wrapper">
		<div class="qb-arrows-deco" aria-hidden="true"></div>
		<div class="qb-booking-panel qb-wizard-panel">
			<h2 class="qb-title"><?php echo esc_html( $qbwdgt_s['form_title'] ); ?></h2>

			<?php if ( $show_progress ) : ?>
			<nav class="qb-progress <?php echo esc_attr( $progress_class ); ?>" aria-label="<?php esc_attr_e( 'Booking steps', 'quick-booking-widget' ); ?>" data-has-repeat="<?php echo $show_repeat ? '1' : '0'; ?>">
				<div class="qb-progress-step qb-progress-current" data-step="1">
					<span class="qb-progress-label"><span class="qb-progress-num">1.</span> <?php esc_html_e( 'Service', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
				<div class="qb-progress-step" data-step="2">
					<span class="qb-progress-label"><span class="qb-progress-num">2.</span> <?php esc_html_e( 'Time', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
				<?php if ( $show_repeat ) : ?>
				<div class="qb-progress-step" data-step="3" data-step-role="repeat">
					<span class="qb-progress-label"><span class="qb-progress-num">3.</span> <?php esc_html_e( 'Repeat', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
				<?php endif; ?>
				<div class="qb-progress-step" data-step="<?php echo esc_attr( (string) $details_step ); ?>">
					<span class="qb-progress-label"><span class="qb-progress-num"><?php echo esc_html( (string) $details_step ); ?>.</span> <?php esc_html_e( 'Details', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
				<?php if ( $show_payment ) : ?>
				<div class="qb-progress-step" data-step="<?php echo esc_attr( (string) $payment_step ); ?>">
					<span class="qb-progress-label"><span class="qb-progress-num"><?php echo esc_html( (string) $payment_step ); ?>.</span> <?php esc_html_e( 'Payment', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
				<?php endif; ?>
				<div class="qb-progress-step" data-step="<?php echo esc_attr( (string) $done_step ); ?>">
					<span class="qb-progress-label"><span class="qb-progress-num"><?php echo esc_html( (string) $done_step ); ?>.</span> <?php esc_html_e( 'Done', 'quick-booking-widget' ); ?></span>
					<span class="qb-progress-bar"></span>
				</div>
			</nav>
			<?php endif; ?>

			<!-- STEP 1: Service -->
			<div class="qb-step qb-step-1 qb-step-service" data-qb-step="1">
				<p class="qb-step-lead"><?php esc_html_e( 'Please select a service:', 'quick-booking-widget' ); ?></p>
				<div class="qb-step-body qb-col-flex-row">
					<?php
					/**
					 * Pro: service / category / staff selectors + blocked-date notice.
					 */
					do_action( 'qbwdgt_form_before_step1' );
					do_action( 'qbwdgt_form_service_step' );
					?>
					<?php if ( '1' === $qbwdgt_s['show_guests_field'] ) : ?>
					<div <?php echo qbwdgt_field_group_open( 'guests', 'qb-field-guests', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'guests' ) ); ?>"><?php echo esc_html( $qbwdgt_s['guests_label'] ); ?></label>
						<div class="qb-input-wrap qb-has-trigger">
							<input type="number" class="qb-guests" id="<?php echo esc_attr( qbwdgt_field_id( 'guests' ) ); ?>" name="guests" min="1" max="99" value="1" required>
							<?php qbwdgt_field_trigger( 'number' ); ?>
						</div>
					</div>
					<?php endif; ?>
					<div class="qb-step-actions qb-fw-100" data-qb-span="12">
						<button type="button" class="qb-btn-check qb-wizard-next" data-goto="2"><?php echo esc_html( $qbwdgt_s['btn_step1'] ? $qbwdgt_s['btn_step1'] : __( 'Next', 'quick-booking-widget' ) ); ?></button>
					</div>
				</div>
			</div>

			<!-- STEP 2: Time (Bookly-style: date → slot chips, not a tall overlay list) -->
			<div class="qb-step qb-step-2 qb-step-time qb-hidden" data-qb-step="2">
				<p class="qb-step-lead qb-time-context" aria-live="polite"></p>
				<p class="qb-step-hint qb-time-intro qb-hidden" hidden><?php esc_html_e( 'Select a date, then click an available time slot to continue.', 'quick-booking-widget' ); ?></p>
				<?php do_action( 'qbwdgt_form_before_time_step' ); ?>
				<div class="qb-time-layout qb-time-layout--bookly">
					<div class="qb-time-calendar-col">
						<div <?php echo qbwdgt_field_group_open( 'arrival_date', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'arrival_date' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['date1'] ); ?></label>
							<div class="qb-input-wrap qb-has-trigger">
								<input type="date" class="qb-arrival-date" id="<?php echo esc_attr( qbwdgt_field_id( 'arrival_date' ) ); ?>" name="arrival_date" required>
								<?php qbwdgt_field_trigger( 'date' ); ?>
							</div>
						</div>
						<div <?php echo qbwdgt_field_group_open( 'return_date', 'qb-return-date-field' . ( 'appointment' === $business_type ? ' qb-appt-hide-end-date' : '' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo 'appointment' === $business_type ? ' hidden' : ''; ?>>
							<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'return_date' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['date2'] ); ?></label>
							<div class="qb-input-wrap qb-has-trigger">
								<input type="date" class="qb-return-date" id="<?php echo esc_attr( qbwdgt_field_id( 'return_date' ) ); ?>" name="return_date" required>
								<?php qbwdgt_field_trigger( 'date' ); ?>
							</div>
						</div>
					</div>
					<div class="qb-time-slots-col">
						<div class="qb-slots-panel">
							<div class="qb-slots-header"><span class="qb-slots-date-label"><?php esc_html_e( 'Available times', 'quick-booking-widget' ); ?></span></div>
							<div class="qb-slot-grid" role="listbox" aria-label="<?php esc_attr_e( 'Time slots', 'quick-booking-widget' ); ?>"></div>
						</div>
						<?php do_action( 'qbwdgt_form_after_time_slots' ); ?>
						<div class="qb-time-manual qb-col-flex-row qb-time-manual--hidden" aria-hidden="true" hidden>
							<div <?php echo qbwdgt_field_group_open( 'arrival_time', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'arrival_time' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['time1'] ); ?></label>
								<div class="qb-input-wrap qb-has-trigger">
									<input type="time" class="qb-arrival-time" id="<?php echo esc_attr( qbwdgt_field_id( 'arrival_time' ) ); ?>" name="arrival_time" required tabindex="-1">
									<?php qbwdgt_field_trigger( 'time' ); ?>
								</div>
							</div>
							<div <?php echo qbwdgt_field_group_open( 'return_time', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<label class="qb-label" for="<?php echo esc_attr( qbwdgt_field_id( 'return_time' ) ); ?>"><?php echo esc_html( $qbwdgt_labels['time2'] ); ?></label>
								<div class="qb-input-wrap qb-has-trigger">
									<input type="time" class="qb-return-time" id="<?php echo esc_attr( qbwdgt_field_id( 'return_time' ) ); ?>" name="return_time" required tabindex="-1">
									<?php qbwdgt_field_trigger( 'time' ); ?>
								</div>
							</div>
						</div>
					</div>
				</div>
				<?php
				do_action( 'qbwdgt_form_after_step1' );
				do_action( 'qbwdgt_form_after_time_step' );
				?>
				<div class="qb-step-actions">
					<button type="button" class="qb-btn-back qb-wizard-back" data-goto="1"><?php esc_html_e( 'Back', 'quick-booking-widget' ); ?></button>
					<button type="button" class="qb-btn-check qb-wizard-next" data-goto="<?php echo esc_attr( (string) $time_next_step ); ?>"><?php esc_html_e( 'Next', 'quick-booking-widget' ); ?></button>
				</div>
			</div>

			<?php if ( $show_repeat ) : ?>
			<!-- STEP 3: Repeat (Pro) -->
			<div class="qb-step qb-step-3 qb-step-repeat qb-hidden" data-qb-step="3">
				<?php do_action( 'qbwdgt_form_repeat_step' ); ?>
				<div class="qb-step-actions">
					<button type="button" class="qb-btn-back qb-wizard-back" data-goto="2"><?php esc_html_e( 'Back', 'quick-booking-widget' ); ?></button>
					<button type="button" class="qb-btn-check qb-wizard-next" data-goto="<?php echo esc_attr( (string) $details_step ); ?>"><?php esc_html_e( 'Next', 'quick-booking-widget' ); ?></button>
				</div>
			</div>
			<?php endif; ?>

			<!-- Details -->
			<div class="qb-step qb-step-<?php echo esc_attr( (string) $details_step ); ?> qb-step-details qb-hidden" data-qb-step="<?php echo esc_attr( (string) $details_step ); ?>">
				<p class="qb-step-lead"><?php esc_html_e( 'Please tell us your details:', 'quick-booking-widget' ); ?></p>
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
					<div class="qb-step-actions qb-fw-100" data-qb-span="12">
						<button type="button" class="qb-btn-back qb-wizard-back" data-goto="<?php echo esc_attr( (string) ( $show_repeat ? 3 : 2 ) ); ?>"><?php esc_html_e( 'Back', 'quick-booking-widget' ); ?></button>
						<?php if ( $show_payment ) : ?>
						<button type="button" class="qb-btn-check qb-wizard-next" data-goto="<?php echo esc_attr( (string) $payment_step ); ?>"><?php esc_html_e( 'Next', 'quick-booking-widget' ); ?></button>
						<?php else : ?>
						<button type="button" class="qb-btn-check qb-submit-btn"><?php echo esc_html( $qbwdgt_s['btn_step2'] ? $qbwdgt_s['btn_step2'] : __( 'Complete booking', 'quick-booking-widget' ) ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<?php if ( $show_payment ) : ?>
			<!-- Payment (Pro) -->
			<div class="qb-step qb-step-<?php echo esc_attr( (string) $payment_step ); ?> qb-step-payment qb-hidden" data-qb-step="<?php echo esc_attr( (string) $payment_step ); ?>">
				<p class="qb-step-lead"><?php
					echo esc_html(
						apply_filters(
							'qbwdgt_payment_step_lead',
							__( 'Please tell us how you would like to pay:', 'quick-booking-widget' )
						)
					);
				?></p>
				<div class="qb-payment-panel">
					<?php
					/**
					 * Pro renders the ordered payment methods list.
					 */
					do_action( 'qbwdgt_form_before_submit' );
					do_action( 'qbwdgt_form_payment_step' );
					?>
					<div class="qb-payment-summary qb-pro-price-summary-host"></div>
				</div>
				<div class="qb-step-actions">
					<button type="button" class="qb-btn-back qb-wizard-back" data-goto="<?php echo esc_attr( (string) $details_step ); ?>"><?php esc_html_e( 'Back', 'quick-booking-widget' ); ?></button>
					<button type="button" class="qb-btn-check qb-submit-btn"><?php echo esc_html( $qbwdgt_s['btn_step2'] ? $qbwdgt_s['btn_step2'] : __( 'Complete booking', 'quick-booking-widget' ) ); ?></button>
				</div>
			</div>
			<?php endif; ?>

			<!-- Done -->
			<div class="qb-step qb-step-done qb-step-<?php echo esc_attr( (string) $done_step ); ?> qb-hidden" data-qb-step="<?php echo esc_attr( (string) $done_step ); ?>">
				<div class="qb-done-panel">
					<div class="qb-done-icon" aria-hidden="true">✓</div>
					<h3 class="qb-done-title"><?php esc_html_e( 'Thank you!', 'quick-booking-widget' ); ?></h3>
					<p class="qb-done-message"></p>
					<?php if ( function_exists( 'qbwdgt_show_pro_meeting_ui' ) && qbwdgt_show_pro_meeting_ui() ) : ?>
					<div class="qb-done-meet qb-hidden" hidden>
						<p class="qb-done-meet-label"><?php esc_html_e( 'Video Meeting Link:', 'quick-booking-widget' ); ?></p>
						<a class="qb-done-meet-link" href="#" target="_blank" rel="noopener noreferrer"></a>
					</div>
					<?php endif; ?>
					<?php do_action( 'qbwdgt_form_done_panel' ); ?>
					<button type="button" class="qb-btn-check qb-wizard-restart"><?php esc_html_e( 'Book another', 'quick-booking-widget' ); ?></button>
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
