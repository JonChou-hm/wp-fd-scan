<?php
/** Owner-facing diagnostics and private appointment context. */
if(!defined('ABSPATH')) { exit; }
final class YATOON_Booking_Tools {
    public static function init() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('wp_ajax_yatoon_visit_context',array(__CLASS__,'visit_context'));
        add_action('admin_footer',array(__CLASS__,'context_script'));
    }
    public static function menu() { add_submenu_page('yatoon-booking-system','Availability diagnosis','Availability diagnosis','manage_options','yatoon-availability-diagnosis',array(__CLASS__,'diagnose')); }
    public static function can_view_client() { return current_user_can('manage_options') || (current_user_can('yatoon_manage_clients') && current_user_can('yatoon_manage_bookings')); }
    public static function visit_context() {
        check_ajax_referer('yatoon_visit_context','nonce');
        if(!self::can_view_client()) { wp_send_json_error(array('message'=>'You do not have access to customer history.'),403); }
        global $wpdb;
        $booking=$wpdb->get_row($wpdb->prepare("SELECT b.*,s.name AS service_name FROM {$wpdb->prefix}yatoon_bookings b LEFT JOIN {$wpdb->prefix}yatoon_services s ON s.id=b.service_id WHERE b.id=%d",absint($_POST['booking_id']??0)));
        if(!$booking) { wp_send_json_error(array('message'=>'Appointment not found.'),404); }
        // The same contact identity as the client directory, without matching empty identifiers.
        $where=array();$args=array();
        $phone_match = !$booking->customer_email && $booking->customer_phone && 1 === (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_clients WHERE customer_phone=%s",$booking->customer_phone));
        if($booking->customer_email) { $where[]='b.customer_email=%s';$args[]=$booking->customer_email; }
        elseif($phone_match) { $where[]='b.customer_phone=%s';$args[]=$booking->customer_phone; }
        $history=$where ? $wpdb->get_results($wpdb->prepare("SELECT b.id,b.start_time,b.notes,s.name AS service_name FROM {$wpdb->prefix}yatoon_bookings b LEFT JOIN {$wpdb->prefix}yatoon_services s ON s.id=b.service_id WHERE (".implode(' OR ',$where).") AND b.id<>%d AND b.start_time<%s AND b.status NOT IN ('cancelled','no_show','DECLINED') ORDER BY b.start_time DESC LIMIT 5",...array_merge($args,array($booking->id,$booking->start_time)))) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL is assembled only from fixed fragments, internal table names, integer-cast IDs and bound placeholders; no request input is concatenated.
        $looks=class_exists('YATOON_Client_Looks') ? YATOON_Client_Looks::latest_looks_for_contacts($phone_match ? array($booking->customer_phone) : array(),array_filter(array($booking->customer_email))) : array();
        $look=$booking->customer_email ? ($looks['email:'.$booking->customer_email]??null) : ($looks['phone:'.$booking->customer_phone]??null);
        $options=yatoon_visible_option_names($wpdb->get_col($wpdb->prepare("SELECT o.name FROM {$wpdb->prefix}yatoon_booking_options bo JOIN {$wpdb->prefix}yatoon_service_options o ON o.id=bo.option_id WHERE bo.booking_id=%d",$booking->id)));
        $money_allowed=current_user_can('manage_options') || current_user_can('yatoon_manage_commerce');
        ob_start(); ?>
        <h2 id="yatoon-context-title"><?php echo esc_html($booking->customer_name ?: __( 'Guest', 'yatoon-booking-system' )); ?></h2>
        <p><?php echo esc_html($booking->service_name.' · '.$booking->start_time); ?></p>
        <p><strong><?php esc_html_e( 'Reference:', 'yatoon-booking-system' ); ?></strong> <?php echo esc_html($booking->client_reference ?? ('#'.$booking->id)); ?></p>
        <h3><?php esc_html_e( 'This visit', 'yatoon-booking-system' ); ?></h3><?php if($options): ?><p><?php echo esc_html(implode(' · ',$options)); ?></p><?php endif; ?><?php if(!empty($booking->design_image_url)): ?><a href="<?php echo esc_url($booking->design_image_url); ?>" target="_blank" rel="noopener"><img alt="<?php echo esc_attr__( 'This visit reference', 'yatoon-booking-system' ); ?>" src="<?php echo esc_url($booking->design_image_url); ?>" style="max-width:180px;max-height:180px;object-fit:contain"></a><?php endif; ?><p><?php echo nl2br(esc_html($booking->notes ?: __( 'No additional requests.', 'yatoon-booking-system' ))); ?></p>
        <?php if($money_allowed): ?><p><strong><?php esc_html_e( 'Recorded deposit:', 'yatoon-booking-system' ); ?></strong> <?php echo esc_html( YATOON_Tax::format_money( (float) ( $booking->deposit_paid ? $booking->deposit_amount : 0 ) ) ); ?></p>
        <?php $order=class_exists('YATOON_Commerce') ? $wpdb->get_row($wpdb->prepare("SELECT o.id,o.currency,o.balance_due FROM {$wpdb->prefix}yatoon_orders o JOIN {$wpdb->prefix}yatoon_order_items i ON i.order_id=o.id WHERE i.booking_id=%d LIMIT 1",$booking->id)) : null; ?>
        <?php if($order): ?><p><strong><?php esc_html_e( 'Order balance:', 'yatoon-booking-system' ); ?></strong> <?php echo esc_html($order->currency.' '.number_format_i18n((float)$order->balance_due,2)); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-orders&order_id='.$order->id)); ?>"><?php esc_html_e( 'Open order', 'yatoon-booking-system' ); ?></a></p><?php else: ?><p><?php echo esc_html( sprintf( /* translators: %s: payment status. */ __( 'Payment status: %s. Check payments before collecting a balance.', 'yatoon-booking-system' ), $booking->payment_status ?: __( 'unpaid', 'yatoon-booking-system' ) ) ); ?></p><?php endif;endif; ?>
        <?php if($look): ?><h3><?php esc_html_e( 'Latest saved look', 'yatoon-booking-system' ); ?></h3><p><?php echo esc_html(($look->service_name??'').' · '.($look->visit_date??'')); ?></p><p><?php echo nl2br(esc_html($look->notes??'')); ?></p><?php foreach(array('reference_image_url'=>__( 'Reference', 'yatoon-booking-system' ),'result_image_url'=>__( 'Result', 'yatoon-booking-system' )) as $field=>$label): if(!empty($look->$field)): ?><figure><figcaption><?php echo esc_html($label); ?></figcaption><a href="<?php echo esc_url($look->$field); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url($look->$field); ?>" alt="<?php echo esc_attr($label); ?>" style="max-width:180px;max-height:180px;object-fit:contain"></a></figure><?php endif;endforeach;endif; ?>
        <h3><?php esc_html_e( 'Previous visits', 'yatoon-booking-system' ); ?></h3><?php if(!$history): ?><p><?php esc_html_e( 'No previous visits found.', 'yatoon-booking-system' ); ?></p><?php endif;foreach((array)$history as $row): ?><p><strong><?php echo esc_html($row->service_name.' · '.$row->start_time); ?></strong><br><?php echo nl2br(esc_html($row->notes??'')); ?></p><?php endforeach; ?>
        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-clients&s='.rawurlencode($booking->customer_email ?: $booking->customer_phone))); ?>"><?php esc_html_e( 'Open customer directory', 'yatoon-booking-system' ); ?></a>
        <?php wp_send_json_success(array('html'=>ob_get_clean()));
    }
    public static function context_script() {
        if(!self::can_view_client()) { return; }
        ?><script>jQuery(function($){let opener;$(document).on('click','.yatoon-visit-context',function(){opener=this;let dialog=document.getElementById('yatoon-visit-dialog');if(!dialog){dialog=document.createElement('dialog');dialog.id='yatoon-visit-dialog';dialog.setAttribute('aria-labelledby','yatoon-context-title');dialog.innerHTML='<button type="button" class="button yatoon-context-close">'+<?php echo wp_json_encode( __( 'Close', 'yatoon-booking-system' ) ); ?>+'</button><div class="yatoon-context-content" aria-live="polite"></div>';document.body.appendChild(dialog);$(dialog).on('click','.yatoon-context-close',()=>dialog.close());dialog.addEventListener('close',()=>opener?.focus());}$(dialog).find('.yatoon-context-content').text(<?php echo wp_json_encode( __( 'Loading appointment…', 'yatoon-booking-system' ) ); ?>);dialog.showModal();$.post(ajaxurl,{action:'yatoon_visit_context',nonce:<?php echo wp_json_encode(wp_create_nonce('yatoon_visit_context')); ?>,booking_id:$(this).data('booking')}).done(response=>{if(response.success)$(dialog).find('.yatoon-context-content').html(response.data.html);else $(dialog).find('.yatoon-context-content').text(response.data?.message || <?php echo wp_json_encode( __( 'Could not load appointment.', 'yatoon-booking-system' ) ); ?>);}).fail(()=>$(dialog).find('.yatoon-context-content').text(<?php echo wp_json_encode( __( 'Connection failed. Close and try again.', 'yatoon-booking-system' ) ); ?>));});});</script><style>#yatoon-visit-dialog{width:min(620px,90vw);max-height:85vh;overflow:auto;padding:24px;border:1px solid #dfe3ea;border-radius:14px}#yatoon-visit-dialog::backdrop{background:rgba(15,23,42,.5)}#yatoon-visit-dialog .yatoon-context-close{float:right}</style><?php
    }
    public static function diagnose() {
        if(!current_user_can('manage_options')) { return; } global $wpdb;
        $services=$wpdb->get_results("SELECT id,name FROM {$wpdb->prefix}yatoon_services WHERE is_active=1 ORDER BY name");
        $service=absint($_POST['service_id']??0);$location=absint($_POST['location_id']??0);
        $date=sanitize_text_field(wp_unslash($_POST['date']??current_time('Y-m-d')));
        $time=sanitize_text_field(wp_unslash($_POST['time']??'15:30'));
        $option_text=sanitize_text_field(wp_unslash($_POST['option_ids']??''));
        $option_ids=$option_text!=='' ? array_values(array_filter(array_map('absint',preg_split('/[\s,]+/',$option_text)))) : null;
        echo '<div class="wrap"><h1>' . esc_html__( 'Availability diagnosis', 'yatoon-booking-system' ) . '</h1><p>' . esc_html__( 'Check one requested time using the same local appointment planner used by booking submission. Results refer to the salon timezone. No appointment is created.', 'yatoon-booking-system' ) . '</p><form method="post">';wp_nonce_field('yatoon_availability_diagnosis');
        echo '<select name="service_id">';foreach((array)$services as $row) { echo '<option value="'.absint($row->id).'" '.selected($service,$row->id,false).'>'.esc_html($row->name).'</option>'; }echo '</select> <input type="date" name="date" value="'.esc_attr($date).'" required> <input type="time" name="time" value="'.esc_attr($time).'" required> <label>' . esc_html__( 'Location ID (0 = default)', 'yatoon-booking-system' ) . ' <input type="number" name="location_id" min="0" value="'.absint($location).'"></label> <label>' . esc_html__( 'Option IDs (optional, comma separated)', 'yatoon-booking-system' ) . ' <input name="option_ids" value="'.esc_attr($option_text).'"></label> <button class="button button-primary">' . esc_html__( 'Check this time', 'yatoon-booking-system' ) . '</button></form>';
        if($service) {
            check_admin_referer('yatoon_availability_diagnosis');
            if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)) { echo '<p>' . esc_html__( 'Enter a valid date and time.', 'yatoon-booking-system' ) . '</p></div>';return; }
            if(get_option('yatoon_active_platform','local')!=='local') { echo '<p>' . esc_html__( 'The active external booking platform must provide live availability. Use its connection and synchronization diagnostics; this local planner cannot establish remote availability.', 'yatoon-booking-system' ) . '</p></div>';return; }
            $staff=$wpdb->get_results("SELECT id,name,is_active,is_bookable FROM {$wpdb->prefix}yatoon_staff ORDER BY sort_order,name");
            $labels=array('staff_service_location'=>__( 'Not active, not bookable, or not assigned to this service / location.', 'yatoon-booking-system' ),'business_hours'=>__( 'The complete service does not fit business hours or crosses a break.', 'yatoon-booking-system' ),'booking_notice_window'=>__( 'Too soon, in the past, or beyond the booking window.', 'yatoon-booking-system' ),'staff_schedule_location'=>__( 'Employee hours or location assignment does not cover the complete appointment.', 'yatoon-booking-system' ),'booked_or_buffered'=>__( 'Existing appointment, payment hold, preparation, or cleaning time overlaps.', 'yatoon-booking-system' ),'staff_time_off'=>__( 'Employee time off overlaps.', 'yatoon-booking-system' ),'external_calendar'=>__( 'External calendar busy time overlaps.', 'yatoon-booking-system' ),'group_session'=>__( 'A group session overlaps.', 'yatoon-booking-system' ),'resource_capacity'=>__( 'Required chair or resource has no capacity.', 'yatoon-booking-system' ),'cart_staff_overlap'=>__( 'Services require the same employee at overlapping times.', 'yatoon-booking-system' ),'assignment_limit'=>__( 'The number of staff / option combinations exceeds the planning limit.', 'yatoon-booking-system' ));
            echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Employee', 'yatoon-booking-system' ) . '</th><th>' . esc_html__( 'Result', 'yatoon-booking-system' ) . '</th></tr></thead><tbody>';
            foreach((array)$staff as $person) {
                $reasons=array();$plan=YATOON_Business_Hours::plan_local_visit($date.'T'.$time.':00',array(array('service_id'=>$service,'staff_id'=>$person->id,'option_choices'=>YATOON_Business_Hours::waitlist_option_choices($service,$option_ids),'guest_label'=>'Me')),$location,array(),$reasons);
                $explanation=$plan ? 'Available for at least one valid service option. Exact options may change the duration.' : implode(' ',array_map(static function($key)use($labels){return $labels[$key]??str_replace('_',' ',$key);},array_keys($reasons)));
                echo '<tr><td>'.esc_html($person->name).'</td><td>'.esc_html($explanation ?: 'No valid service option or appointment configuration.').'</td></tr>';
            }
            echo '</tbody></table>';
            $health=(array)get_option('yatoon_ms_graph_sync_health',array());
            if(in_array($health['status']??'',array('degraded','error'),true)) echo '<p><strong>' . esc_html__( 'Outlook connection needs attention:', 'yatoon-booking-system' ) . '</strong> '.esc_html($health['error'] ?? __( 'Live calendar data could not be verified.', 'yatoon-booking-system' )).'</p>';
            echo '<p>This checks legal service options; compare the exact option selected by the customer. External providers can still reject a request if their calendar or connection changes.</p>';
        }
        echo '</div>';
    }
}
YATOON_Booking_Tools::init();
