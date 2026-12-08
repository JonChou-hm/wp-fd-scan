<?php
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Payment_Ledger {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_payment_transactions';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE " . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            gateway varchar(64) NOT NULL,
            transaction_type varchar(32) NOT NULL,
            status varchar(32) NOT NULL,
            provider_reference varchar(191) DEFAULT '',
            idempotency_key varchar(191) DEFAULT NULL,
            amount decimal(20,4) NOT NULL DEFAULT 0,
            currency varchar(8) NOT NULL DEFAULT 'USD',
            parent_transaction_id bigint(20) unsigned NOT NULL DEFAULT 0,
            provider_payload longtext NULL,
            error_code varchar(191) DEFAULT '',
            error_message text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY booking_id (booking_id),
            KEY provider_reference (provider_reference),
            KEY gateway_status (gateway,status)
        ) $charset;";
        dbDelta($sql);
        update_option('evqra_payment_ledger_db_version', defined('EVQRA_DB_VERSION') ? EVQRA_DB_VERSION : '1', false);
    }

    private static function ensure_table() {
        global $wpdb;
        $table = self::table();
        $table_sql = esc_sql($table);

        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists === $table) return true;
        self::install();

        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $exists === $table;
    }

    public static function find_by_idempotency($key) {
        global $wpdb;
        $key = sanitize_text_field($key);
        if ($key === '') return null;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE idempotency_key=%s LIMIT 1',
            self::table(),
            $key
        ));
    }

    public static function record($booking_id, $gateway, $type, $status, array $data = []) {
        global $wpdb;
        if (!self::ensure_table()) {
            return new WP_Error('payment_ledger_unavailable', __('The payment transaction ledger is unavailable.', 'eventqora'));
        }
        $booking_id=absint($booking_id);
        if(!$booking_id)return new WP_Error('invalid_booking',__('Invalid booking.','eventqora'));
        $gateway=sanitize_key($gateway);
        $type=sanitize_key($type);
        $idempotency=sanitize_text_field($data['idempotency_key']??'');
        $idempotency=$idempotency!==''?$idempotency:null;
        $amount=round((float)($data['amount']??0),4);
        $currency=strtoupper(sanitize_text_field($data['currency']??get_option('evqra_currency','USD')));

        if($idempotency!==null){
            $existing=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE idempotency_key=%s LIMIT 1',self::table(),$idempotency));
            if($existing){
                $same=(int)$existing->booking_id===$booking_id
                    && (string)$existing->gateway===$gateway
                    && (string)$existing->transaction_type===$type
                    && abs((float)$existing->amount-$amount)<0.0001
                    && strtoupper((string)$existing->currency)===$currency;
                return $same ? (int)$existing->id : new WP_Error('idempotency_conflict',__('The supplied payment idempotency key is already associated with a different financial operation.','eventqora'),['status'=>409]);
            }
        }

        $now=current_time('mysql',true);


        $ok=$wpdb->insert(self::table(),[
            'booking_id'=>$booking_id,'gateway'=>$gateway,'transaction_type'=>$type,'status'=>sanitize_key($status),
            'provider_reference'=>sanitize_text_field($data['provider_reference']??''),
            'idempotency_key'=>$idempotency,'amount'=>$amount,'currency'=>$currency,
            'parent_transaction_id'=>absint($data['parent_transaction_id']??0),
            'provider_payload'=>isset($data['provider_payload'])?wp_json_encode($data['provider_payload']):null,
            'error_code'=>sanitize_key($data['error_code']??''),
            'error_message'=>sanitize_text_field($data['error_message']??''),
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        if($ok){
            $transaction_id=(int)$wpdb->insert_id;
            $event_name='';
            if($type==='payment' && sanitize_key($status)==='created') $event_name='payment.created';
            elseif($type==='capture' && in_array(sanitize_key($status),['captured','completed','succeeded'],true)) $event_name='payment.captured';
            elseif($type==='refund' && in_array(sanitize_key($status),['refunded','completed','succeeded'],true)) $event_name='payment.refunded';
            elseif(in_array(sanitize_key($status),['failed','cancelled'],true)) $event_name='payment.'.sanitize_key($status);
            if($event_name && class_exists('EVQRA_Event_Bus') && empty($data['defer_event'])){
                EVQRA_Event_Bus::dispatch_after_commit($event_name,['booking_id'=>$booking_id,'transaction_id'=>$transaction_id,'gateway'=>$gateway,'transaction_type'=>$type,'status'=>sanitize_key($status),'amount'=>$amount,'currency'=>$currency],'core',[],'payment',$transaction_id,1);
            }
            return $transaction_id;
        }

        if($idempotency!==null){
            $existing=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE idempotency_key=%s LIMIT 1',self::table(),$idempotency));
            if($existing){
                $same=(int)$existing->booking_id===$booking_id && (string)$existing->gateway===$gateway && (string)$existing->transaction_type===$type && abs((float)$existing->amount-$amount)<0.0001 && strtoupper((string)$existing->currency)===$currency;
                return $same ? (int)$existing->id : new WP_Error('idempotency_conflict',__('The supplied payment idempotency key conflicts with an existing financial operation.','eventqora'),['status'=>409]);
            }
        }
        return new WP_Error('payment_ledger_write_failed',__('Unable to write the payment transaction ledger.','eventqora'));
    }

    public static function get($id) {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id=%d LIMIT 1',
            self::table(),
            absint($id)
        ));
    }

    public static function find_booking($booking_id, $type = '') {
        global $wpdb;
        $booking_id = absint($booking_id);
        if ($type !== '') {
            return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE booking_id=%d AND transaction_type=%s ORDER BY id DESC',self::table(),$booking_id,sanitize_key($type)));
        }
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE booking_id=%d ORDER BY id DESC',self::table(),$booking_id));
    }

    public static function update($id, array $data) {
        global $wpdb;
        $clean = [];
        foreach (['status','provider_reference','error_code','error_message'] as $key) {
            if (array_key_exists($key, $data)) {
                $clean[$key] = in_array($key, ['status','error_code'], true)
                    ? sanitize_key($data[$key])
                    : sanitize_text_field($data[$key]);
            }
        }
        if (array_key_exists('amount', $data)) $clean['amount'] = round((float) $data['amount'], 4);
        if (array_key_exists('currency', $data)) $clean['currency'] = strtoupper(sanitize_text_field($data['currency']));
        if (array_key_exists('provider_payload', $data)) $clean['provider_payload'] = wp_json_encode($data['provider_payload']);
        $clean['updated_at'] = current_time('mysql', true);

        return $wpdb->update(self::table(), $clean, ['id' => absint($id)]) !== false;
    }

    public static function latest_successful_payment($booking_id) {
        global $wpdb;


        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE booking_id=%d
             AND transaction_type IN ('payment','capture')
             AND status IN ('paid','captured','completed','succeeded')
             ORDER BY id DESC LIMIT 1",
            self::table(),
            absint($booking_id)
        ));
    }
}