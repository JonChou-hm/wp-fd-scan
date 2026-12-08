<?php
/**
 * Admin bookings list view.
 *
 * Query vars are prepared in qbwdgt_admin_page() after nonce and capability checks.
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap qb-admin-wrap">

  <h1 class="qb-admin-heading">
    <span class="qb-admin-icon">📅</span> Quick Bookings
  </h1>

  <!-- Summary Cards -->
  <div class="qb-summary-cards">
    <div class="qb-card qb-card-total">
      <span class="qb-card-num"><?php echo esc_html( $qbwdgt_total ); ?></span>
      <span class="qb-card-lbl">Total</span>
    </div>
    <div class="qb-card qb-card-pending">
      <span class="qb-card-num"><?php echo esc_html( $qbwdgt_pending ); ?></span>
      <span class="qb-card-lbl">Pending</span>
    </div>
    <div class="qb-card qb-card-confirmed">
      <span class="qb-card-num"><?php echo esc_html( $qbwdgt_approved ); ?></span>
      <span class="qb-card-lbl">Approved</span>
    </div>
    <div class="qb-card qb-card-cancelled">
      <span class="qb-card-num"><?php echo esc_html( $qbwdgt_rejected ); ?></span>
      <span class="qb-card-lbl">Rejected</span>
    </div>
    <div class="qb-card qb-card-cancelled">
      <span class="qb-card-num"><?php echo esc_html( isset( $qbwdgt_cancelled ) ? $qbwdgt_cancelled : 0 ); ?></span>
      <span class="qb-card-lbl">Cancelled</span>
    </div>
  </div>

  <p class="description qb-admin-desc">
    <?php
    printf(
      /* translators: %s: WordPress timezone, e.g. Asia/Karachi */
      esc_html__( 'Booked-on = when submitted (shown in %s). Set timezone under Settings → General. Arrival/Return = dates picked in the booking form.', 'quick-booking-widget' ),
      esc_html( wp_timezone_string() )
    );
    ?>
  </p>

  <!-- Filter Bar -->
  <div class="qb-filter-bar">
    <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=qbwdgt_export_csv' ), 'qbwdgt_export_csv' ) ); ?>">
      <?php esc_html_e( 'Export CSV', 'quick-booking-widget' ); ?>
    </a>
    <button type="button" class="button" id="qb-bulk-delete"><?php esc_html_e( 'Delete selected', 'quick-booking-widget' ); ?></button>
    <form method="get" class="qb-filter-form" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
      <input type="hidden" name="page" value="quick-bookings">
      <?php wp_nonce_field( 'qbwdgt_admin_filter', '_wpnonce' ); ?>
      <label class="screen-reader-text" for="qbwdgt_search"><?php esc_html_e( 'Search bookings', 'quick-booking-widget' ); ?></label>
      <input
        type="search"
        id="qbwdgt_search"
        name="qbwdgt_search"
        value="<?php echo esc_attr( isset( $qbwdgt_search ) ? $qbwdgt_search : '' ); ?>"
        placeholder="<?php esc_attr_e( 'Name, phone or email…', 'quick-booking-widget' ); ?>"
        class="qb-search-input"
      >
      <select name="status_filter">
        <option value=""><?php esc_html_e( 'All Statuses', 'quick-booking-widget' ); ?></option>
        <?php foreach ( array( 'pending', 'approved', 'rejected', 'cancelled' ) as $qbwdgt_s ) : ?>
          <option value="<?php echo esc_attr( $qbwdgt_s ); ?>" <?php selected( $qbwdgt_filter_status, $qbwdgt_s ); ?>>
            <?php echo esc_html( ucfirst( $qbwdgt_s ) ); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="button"><?php esc_html_e( 'Search', 'quick-booking-widget' ); ?></button>
      <?php if ( ! empty( $qbwdgt_search ) || ! empty( $qbwdgt_filter_status ) ) : ?>
        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=quick-bookings' ) ); ?>"><?php esc_html_e( 'Clear', 'quick-booking-widget' ); ?></a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Bookings Table -->
  <?php if ( $qbwdgt_results ) : ?>
    <table class="qb-table">
      <thead>
        <tr>
          <th><input type="checkbox" id="qb-select-all" title="<?php esc_attr_e( 'Select all', 'quick-booking-widget' ); ?>"></th>
          <th>#ID</th>
          <th>Customer</th>
          <th>Email</th>
          <th>Phone</th>
          <th><?php esc_html_e( 'Guests', 'quick-booking-widget' ); ?></th>
          <?php if ( function_exists( 'qbwdgt_show_pro_booking_columns' ) && qbwdgt_show_pro_booking_columns() ) : ?>
          <th><?php esc_html_e( 'Service', 'quick-booking-widget' ); ?></th>
          <th><?php esc_html_e( 'Extra details', 'quick-booking-widget' ); ?></th>
          <?php endif; ?>
          <th>Arrival</th>
          <th>Return</th>
          <th>Status</th>
          <?php if ( function_exists( 'qbwdgt_show_pro_meeting_ui' ) && qbwdgt_show_pro_meeting_ui() ) : ?>
          <th><?php esc_html_e( 'Online meeting', 'quick-booking-widget' ); ?></th>
          <?php endif; ?>
          <th><?php esc_html_e( 'Booked on', 'quick-booking-widget' ); ?></th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ( $qbwdgt_results as $qbwdgt_row ) : ?>
          <?php
          $qbwdgt_service_label = '—';
          if ( ! empty( $qbwdgt_row->resource_id ) && function_exists( 'qbwdgt_pro_get_resource_label' ) ) {
            $qbwdgt_service_label = qbwdgt_pro_get_resource_label( (int) $qbwdgt_row->resource_id );
          } elseif ( ! empty( $qbwdgt_row->resource_id ) ) {
            $qbwdgt_service_label = '#' . (int) $qbwdgt_row->resource_id;
          }
          $qbwdgt_extra_bits = array();
          $qbwdgt_meet_url   = '';
          $qbwdgt_meet_prov  = '';
          if ( ! empty( $qbwdgt_row->booking_notes ) ) {
            $qbwdgt_extra_bits[] = $qbwdgt_row->booking_notes;
          }
          if ( ! empty( $qbwdgt_row->pro_meta ) ) {
            $qbwdgt_meta = json_decode( (string) $qbwdgt_row->pro_meta, true );
            if ( is_array( $qbwdgt_meta ) && ! empty( $qbwdgt_meta['custom_fields'] ) && is_array( $qbwdgt_meta['custom_fields'] ) ) {
              foreach ( $qbwdgt_meta['custom_fields'] as $qbwdgt_ck => $qbwdgt_cv ) {
                $qbwdgt_label = $qbwdgt_ck;
                if ( preg_match( '/^custom_(\d+)$/', (string) $qbwdgt_ck, $qbwdgt_m ) && function_exists( 'qbwdgt_pro_get_custom_field_label' ) ) {
                  $qbwdgt_label = qbwdgt_pro_get_custom_field_label( (int) $qbwdgt_m[1] );
                }
                $qbwdgt_extra_bits[] = $qbwdgt_label . ': ' . ( is_array( $qbwdgt_cv ) ? implode( ', ', $qbwdgt_cv ) : $qbwdgt_cv );
              }
            }
            if ( is_array( $qbwdgt_meta ) && ! empty( $qbwdgt_meta['online_meeting']['join_url'] ) ) {
              $qbwdgt_meet_url  = (string) $qbwdgt_meta['online_meeting']['join_url'];
              $qbwdgt_meet_prov = isset( $qbwdgt_meta['online_meeting']['provider'] ) ? (string) $qbwdgt_meta['online_meeting']['provider'] : '';
            }
          }
          $qbwdgt_extra = ! empty( $qbwdgt_extra_bits ) ? implode( ' | ', $qbwdgt_extra_bits ) : '—';
          ?>
          <tr id="qb-row-<?php echo esc_attr( $qbwdgt_row->id ); ?>">
            <td><input type="checkbox" class="qb-row-cb" value="<?php echo esc_attr( $qbwdgt_row->id ); ?>"></td>
            <td><strong>#<?php echo esc_html( $qbwdgt_row->id ); ?></strong></td>
            <td><?php echo esc_html( $qbwdgt_row->customer_name ); ?></td>
            <td><a href="mailto:<?php echo esc_attr( $qbwdgt_row->customer_email ); ?>"><?php echo esc_html( $qbwdgt_row->customer_email ); ?></a></td>
            <td><?php echo esc_html( $qbwdgt_row->customer_phone ? $qbwdgt_row->customer_phone : '—' ); ?></td>
            <td>
              <?php
              $qbwdgt_guests = isset( $qbwdgt_row->guests ) ? (int) $qbwdgt_row->guests : 0;
              echo esc_html( $qbwdgt_guests > 0 ? (string) $qbwdgt_guests : '—' );
              ?>
            </td>
            <?php if ( function_exists( 'qbwdgt_show_pro_booking_columns' ) && qbwdgt_show_pro_booking_columns() ) : ?>
            <td><?php echo esc_html( $qbwdgt_service_label ); ?></td>
            <td class="qb-extra-cell"><?php echo esc_html( $qbwdgt_extra ); ?></td>
            <?php endif; ?>
            <td><?php echo esc_html( $qbwdgt_row->arrival_date . ' ' . substr( (string) $qbwdgt_row->arrival_time, 0, 5 ) ); ?></td>
            <td><?php echo esc_html( $qbwdgt_row->return_date . ' ' . substr( (string) $qbwdgt_row->return_time, 0, 5 ) ); ?></td>
            <td>
              <span class="qb-status qb-status-<?php echo esc_attr( $qbwdgt_row->status ); ?>">
                <?php echo esc_html( ucfirst( $qbwdgt_row->status ) ); ?>
              </span>
            </td>
            <?php if ( function_exists( 'qbwdgt_show_pro_meeting_ui' ) && qbwdgt_show_pro_meeting_ui() ) : ?>
            <td class="qb-meet-cell">
              <?php if ( $qbwdgt_meet_url ) : ?>
                <a href="<?php echo esc_url( $qbwdgt_meet_url ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $qbwdgt_meet_url ); ?>">
                  <?php echo esc_html( $qbwdgt_meet_prov ? ucwords( str_replace( '_', ' ', $qbwdgt_meet_prov ) ) : __( 'Join', 'quick-booking-widget' ) ); ?>
                </a>
              <?php else : ?>
                —
              <?php endif; ?>
            </td>
            <?php endif; ?>
            <td><?php echo esc_html( qbwdgt_format_datetime( $qbwdgt_row->created_at ) ); ?></td>
            <td class="qb-actions">
              <button class="qb-act-btn qb-act-approve"
                      data-id="<?php echo esc_attr( $qbwdgt_row->id ); ?>"
                      title="Approve & email customer">✔ Approve</button>
              <button class="qb-act-btn qb-act-reject"
                      data-id="<?php echo esc_attr( $qbwdgt_row->id ); ?>"
                      title="Reject & email customer">✖ Reject</button>
              <button class="qb-act-btn qb-act-edit"
                      data-id="<?php echo esc_attr( $qbwdgt_row->id ); ?>"
                      data-status="<?php echo esc_attr( $qbwdgt_row->status ); ?>"
                      data-series-id="<?php echo esc_attr( isset( $qbwdgt_row->series_id ) ? (string) $qbwdgt_row->series_id : '0' ); ?>"
                      data-meet="<?php echo esc_attr( $qbwdgt_meet_url ); ?>"
                      title="<?php esc_attr_e( 'Edit appointment', 'quick-booking-widget' ); ?>">✏ Edit…</button>
              <button class="qb-act-btn qb-act-delete"
                      data-id="<?php echo esc_attr( $qbwdgt_row->id ); ?>"
                      title="Delete booking">🗑</button>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ( $qbwdgt_pages > 1 ) : ?>
      <div class="qb-pagination">
        <?php for ( $qbwdgt_i = 1; $qbwdgt_i <= $qbwdgt_pages; $qbwdgt_i++ ) :
          $qbwdgt_pagination_args = array(
            'page'  => 'quick-bookings',
            'paged' => $qbwdgt_i,
          );
          if ( $qbwdgt_filter_status ) {
            $qbwdgt_pagination_args['status_filter'] = $qbwdgt_filter_status;
          }
          $qbwdgt_url = wp_nonce_url(
            add_query_arg( $qbwdgt_pagination_args, admin_url( 'admin.php' ) ),
            'qbwdgt_admin_filter',
            '_wpnonce'
          );
          ?>
          <a href="<?php echo esc_url( $qbwdgt_url ); ?>" class="qb-page-btn <?php echo ( $qbwdgt_i === $qbwdgt_current_page ) ? 'qb-page-active' : ''; ?>">
            <?php echo esc_html( $qbwdgt_i ); ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>

  <?php else : ?>
    <div class="qb-empty">
      <?php
      if ( ! empty( $qbwdgt_search ) ) {
        printf(
          /* translators: %s: search query */
          esc_html__( 'No booking found for “%s”.', 'quick-booking-widget' ),
          esc_html( $qbwdgt_search )
        );
      } else {
        esc_html_e( 'No bookings found.', 'quick-booking-widget' );
      }
      ?>
    </div>
  <?php endif; ?>

  <!-- Edit appointment modal (Bookly-style) -->
  <div id="qb-edit-modal" class="qb-edit-modal qb-hidden" hidden>
    <div class="qb-edit-content">
      <h2><?php esc_html_e( 'Edit appointment', 'quick-booking-widget' ); ?></h2>
      <p class="qb-modal-note"><?php esc_html_e( 'Email is sent when status is Approved or Rejected.', 'quick-booking-widget' ); ?></p>
      <form id="qb-edit-form">
        <input type="hidden" name="id" id="qb-edit-id">
        <label><?php esc_html_e( 'Status', 'quick-booking-widget' ); ?>
          <select name="status" id="qb-edit-status">
            <?php foreach ( array( 'pending', 'approved', 'rejected', 'cancelled' ) as $qbwdgt_s ) : ?>
              <option value="<?php echo esc_attr( $qbwdgt_s ); ?>"><?php echo esc_html( ucfirst( $qbwdgt_s ) ); ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php if ( function_exists( 'qbwdgt_show_pro_meeting_ui' ) && qbwdgt_show_pro_meeting_ui() ) : ?>
        <div class="qb-meet-edit" style="margin-top:14px;">
          <label for="qb-edit-meet"><?php esc_html_e( 'Online meeting', 'quick-booking-widget' ); ?></label>
          <div style="display:flex;gap:6px;align-items:center;margin-top:4px;">
            <input type="url" id="qb-edit-meet" class="regular-text" style="flex:1;" placeholder="https://">
            <a href="#" id="qb-edit-meet-open" class="button" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Open', 'quick-booking-widget' ); ?>">↗</a>
            <button type="button" class="button" id="qb-edit-meet-copy" title="<?php esc_attr_e( 'Copy', 'quick-booking-widget' ); ?>">⎘</button>
          </div>
          <p class="description"><?php esc_html_e( 'This link can be inserted into notifications with {online_meeting_url} code.', 'quick-booking-widget' ); ?></p>
        </div>
        <?php endif; ?>
        <div class="qb-modal-actions">
          <button type="submit" class="qb-modal-save"><?php esc_html_e( 'Save', 'quick-booking-widget' ); ?></button>
          <button type="button" id="qb-edit-cancel"><?php esc_html_e( 'Cancel', 'quick-booking-widget' ); ?></button>
        </div>
      </form>
    </div>
  </div>

</div>
<?php
$qbwdgt_pro_nonce = wp_create_nonce( 'qbwdgt_pro_admin_nonce' );
?>
<script>
jQuery(function($){
  $(document).on('click', '.qb-act-edit', function(){
    var meet = $(this).attr('data-meet') || '';
    $('#qb-edit-meet').val(meet);
    $('#qb-edit-meet-open').attr('href', meet || '#');
  });
  $('#qb-edit-meet').on('input', function(){
    $('#qb-edit-meet-open').attr('href', $(this).val() || '#');
  });
  $('#qb-edit-meet-copy').on('click', function(){
    var v = $('#qb-edit-meet').val();
    if (!v) return;
    if (navigator.clipboard) { navigator.clipboard.writeText(v); }
    else { $('#qb-edit-meet').select(); document.execCommand('copy'); }
  });
  $('#qb-edit-form').on('submit', function(){
    var id = $('#qb-edit-id').val();
    var meet = $('#qb-edit-meet').val();
    if (typeof qbwdgtAdmin === 'undefined' && typeof ajaxurl === 'undefined') { return; }
    $.post((typeof ajaxurl !== 'undefined' ? ajaxurl : ''), {
      action: 'qbwdgt_pro_update_meeting_url',
      nonce: <?php echo wp_json_encode( $qbwdgt_pro_nonce ); ?>,
      booking_id: id,
      meeting_url: meet
    });
  });
});
</script>
