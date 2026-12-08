<?php
/**
 * EventQora Core REST API v1.
 *
 * Stable, capability-aware endpoints for events, occurrences, tickets and
 * bookings. Pro can extend this namespace without changing Core contracts.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Core_REST_API {
    private static $registered = false;
    public static function boot() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        if (self::$registered) return;
        self::$registered = true;
        register_rest_route('eventqora/v1', '/events', [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>[__CLASS__,'events'],
            'permission_callback'=>[__CLASS__,'can_read_public_event_data'],
            'args'=>[
                'page'=>['default'=>1,'sanitize_callback'=>'absint'],
                'per_page'=>['default'=>20,'sanitize_callback'=>'absint'],
                'search'=>['default'=>'','sanitize_callback'=>'sanitize_text_field'],
            ],
        ]);
        register_rest_route('eventqora/v1', '/events/(?P<id>\d+)', [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>[__CLASS__,'event'],
            'permission_callback'=>[__CLASS__,'can_read_public_event_data'],
        ]);
        register_rest_route('eventqora/v1', '/events/(?P<id>\d+)/occurrences', [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>[__CLASS__,'occurrences'],
            'permission_callback'=>[__CLASS__,'can_read_public_event_data'],
            'args'=>[
                'start'=>['default'=>'','sanitize_callback'=>'sanitize_text_field'],
                'end'=>['default'=>'','sanitize_callback'=>'sanitize_text_field'],
                'page'=>['default'=>1,'sanitize_callback'=>'absint'],
                'per_page'=>['default'=>100,'sanitize_callback'=>'absint'],
            ],
        ]);
        register_rest_route('eventqora/v1', '/events/(?P<id>\d+)/tickets', [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>[__CLASS__,'tickets'],
            'permission_callback'=>[__CLASS__,'can_read_event_tickets'],
            'args'=>['occurrence_id'=>['default'=>0,'sanitize_callback'=>'absint']],
        ]);
        register_rest_route('eventqora/v1', '/bookings/(?P<id>\d+)', [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>[__CLASS__,'booking'],
            'permission_callback'=>[__CLASS__,'can_read_booking'],
        ]);
    }

    public static function can_read_public_event_data() {
        return true;
    }

    public static function can_read_event_tickets(WP_REST_Request $request) {
        $event_id = absint($request['id']);
        if (!$event_id || get_post_type($event_id) !== 'evqra_event' || get_post_status($event_id) !== 'publish') {
            return new WP_Error('event_not_found', __('Event not found.', 'eventqora'), ['status' => 404]);
        }

        if (!current_user_can('edit_post', $event_id)) {
            return new WP_Error('rest_forbidden', __('You do not have permission to view ticket inventory.', 'eventqora'), ['status' => 403]);
        }

        return true;
    }

    public static function events(WP_REST_Request $request) {
        $page=max(1,absint($request['page'])); $per_page=max(1,min(100,absint($request['per_page'])));
        $query=new WP_Query([
            'post_type'=>'evqra_event','post_status'=>'publish','paged'=>$page,
            'posts_per_page'=>$per_page,'s'=>sanitize_text_field($request['search']),
            'no_found_rows'=>false,
        ]);
        $items=[]; foreach($query->posts as $post) $items[]=self::event_payload($post->ID);
        $response=rest_ensure_response($items);
        $response->header('X-WP-Total',(int)$query->found_posts);
        $response->header('X-WP-TotalPages',(int)$query->max_num_pages);
        return $response;
    }

    public static function event(WP_REST_Request $request) {
        $id=absint($request['id']);
        if(get_post_type($id)!=='evqra_event'||get_post_status($id)!=='publish') return new WP_Error('event_not_found',__('Event not found.','eventqora'),['status'=>404]);
        return self::event_payload($id);
    }

    private static function event_payload($id) {
        return [
            'id'=>(int)$id,'title'=>get_the_title($id),'link'=>get_permalink($id),
            'description'=>wp_strip_all_tags(get_post_field('post_content',$id)),
            'start'=>get_post_meta($id,'_evqra_event_date',true).' '.get_post_meta($id,'_evqra_event_time',true),
            'timezone'=>class_exists('EVQRA_Core')?EVQRA_Core::event_timezone($id)->getName():wp_timezone_string(),
            'venue_id'=>absint(get_post_meta($id,'_evqra_event_venue_id',true)),
            'organizer_id'=>absint(get_post_meta($id,'_evqra_event_organizer_id',true)),
        ];
    }

    public static function occurrences(WP_REST_Request $request) {
        $id=absint($request['id']);
        if(get_post_type($id)!=='evqra_event'||get_post_status($id)!=='publish') return new WP_Error('event_not_found',__('Event not found.','eventqora'),['status'=>404]);
        $tz=EVQRA_Core::event_timezone($id);
        try {
            $start=$request['start']?new DateTimeImmutable(sanitize_text_field($request['start']),$tz):new DateTimeImmutable('now',$tz);
            $end=$request['end']?new DateTimeImmutable(sanitize_text_field($request['end']),$tz):$start->modify('+1 year');
        } catch (Exception $e) {
            return new WP_Error('invalid_date_range',__('The occurrence date range is invalid.','eventqora'),['status'=>400]);
        }
        if ($end < $start) {
            return new WP_Error('invalid_date_range',__('The occurrence end must be after the occurrence start.','eventqora'),['status'=>400]);
        }
        $page=max(1,absint($request['page'])); $per_page=max(1,min(500,absint($request['per_page'])));
        $rows=EVQRA_Core_Services::occurrences()->query(['event_ids'=>[$id],'start'=>$start,'end'=>$end,'limit'=>$per_page,'offset'=>($page-1)*$per_page]);
        return array_map(function($row){return [
            'id'=>(int)$row->id,'event_id'=>(int)$row->event_id,'key'=>(string)$row->occurrence_key,
            'status'=>(string)$row->status,'start'=>$row->start->format(DateTimeInterface::ATOM),
            'end'=>$row->end->format(DateTimeInterface::ATOM),'timezone'=>$row->start_local->getTimezone()->getName(),
            'venue_id'=>(int)$row->effective_venue_id,'capacity'=>$row->effective_capacity,
        ];},$rows);
    }

    public static function tickets(WP_REST_Request $request) {
        $event_id=absint($request['id']); $occurrence_id=absint($request['occurrence_id']);
        if(get_post_type($event_id)!=='evqra_event'||get_post_status($event_id)!=='publish') return new WP_Error('event_not_found',__('Event not found.','eventqora'),['status'=>404]);
        if($occurrence_id){
            $occurrence=EVQRA_Occurrence_Engine::get($occurrence_id);
            if(!$occurrence || (int)$occurrence->event_id !== $event_id) return new WP_Error('occurrence_not_found',__('Occurrence not found.','eventqora'),['status'=>404]);
            $rows=EVQRA_Occurrence_Inventory::all_for_occurrence($occurrence_id);
        } else $rows=EVQRA_Core_Services::tickets()->all_for_event($event_id);
        return array_map(static function($row){return [
            'id'=>(int)$row->id,'ticket_key'=>(string)$row->ticket_key,'name'=>(string)$row->ticket_name,
            'category'=>(string)$row->category_name,'price'=>(float)$row->price,'currency'=>(string)$row->currency,
            'capacity'=>(int)$row->capacity,'available'=>(int)$row->available,'reserved'=>(int)$row->reserved,
            'sold'=>(int)$row->sold,'min_quantity'=>(int)$row->min_qty,'max_quantity'=>(int)$row->max_qty,
            'sales_start'=>$row->sales_start,'sales_end'=>$row->sales_end,'visibility'=>(string)$row->visibility,
        ];},$rows);
    }

    public static function can_read_booking(WP_REST_Request $request) {
        $id=absint($request['id']); if(!get_post($id)||get_post_type($id)!=='evqra_booking') return new WP_Error('booking_not_found',__('Booking not found.','eventqora'),['status'=>404]);
        if(current_user_can('manage_options')) return true;
        return is_user_logged_in() && (int)get_post_field('post_author',$id)===get_current_user_id();
    }

    public static function booking(WP_REST_Request $request) {
        $id=absint($request['id']);
        $items=class_exists('EVQRA_Booking_Item_Manager')?EVQRA_Booking_Item_Manager::get_by_booking($id):[];
        return [
            'id'=>$id,'event_id'=>absint(get_post_meta($id,'_evqra_booking_event_id',true)),
            'occurrence_id'=>absint(get_post_meta($id,'_evqra_booking_occurrence_id',true)),
            'status'=>sanitize_key(get_post_meta($id,'_evqra_booking_status',true)),
            'payment_status'=>sanitize_key(get_post_meta($id,'_evqra_payment_status',true)),
            'total'=>(float)get_post_meta($id,'_evqra_total_price',true),
            'currency'=>strtoupper(sanitize_text_field(get_post_meta($id,'_evqra_currency',true))),
            'items'=>array_map(static function($item){return ['id'=>(int)$item->id,'ticket_key'=>(string)$item->ticket_key,'ticket_name'=>(string)$item->ticket_name,'unit_price'=>(float)$item->unit_price,'quantity'=>(int)$item->quantity,'subtotal'=>(float)$item->subtotal];},$items),
            'transactions'=>array_map(static function($transaction){
                return [
                    'id'=>(int)$transaction->id,
                    'gateway'=>sanitize_key($transaction->gateway),
                    'transaction_type'=>sanitize_key($transaction->transaction_type),
                    'status'=>sanitize_key($transaction->status),
                    'provider_reference'=>sanitize_text_field($transaction->provider_reference),
                    'amount'=>(float)$transaction->amount,
                    'currency'=>strtoupper(sanitize_text_field($transaction->currency)),
                    'created_at'=>(string)$transaction->created_at,
                    'updated_at'=>(string)$transaction->updated_at,
                ];
            },EVQRA_Core_Services::payments()->transactions($id)),
        ];
    }
}
EVQRA_Core_REST_API::boot();
