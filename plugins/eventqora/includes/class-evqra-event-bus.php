<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Canonical EventQora domain event bus.
 *
 * Events are dispatched only after the caller has completed its Core state
 * mutation. The bus itself is intentionally local/synchronous in P0; listener
 * failures must never be allowed to roll back already-persisted Core state.
 */
final class EVQRA_Event_Bus {
    public const VERSION = 1;

    public static function canonical_events() {
        return [
            'event.created','event.updated','event.deleted',
            'occurrence.created','occurrence.updated','occurrence.deleted',
            'reservation.created','reservation.confirmed','reservation.released','reservation.expired',
            'booking.created','booking.pending','booking.pending_payment','booking.payment_review','booking.confirmed','booking.cancelled','booking.expired','booking.refunded',
            'payment.created','payment.authorized','payment.captured','payment.failed','payment.cancelled','payment.refunded',
            'attendee.created','attendee.updated','attendee.checked_in','attendee.checkin_reverted',
        ];
    }

    public static function dispatch($event, array $payload = [], $source = 'core', array $context = [], $entity_type = '', $entity_id = 0, $version = self::VERSION) {
        $canonical = sanitize_text_field((string)$event);
        $normalized = sanitize_key(str_replace(['.','-'],'_',$canonical));
        if ($normalized === '') return false;

        $entity = self::entity($payload, $entity_type, $entity_id);
        $clean_payload = self::sanitize_payload($payload);
        $clean_context = self::sanitize_payload($context);

        /*
         * Preserve the v1 WordPress hook contract: evqra_event and
         * evqra_event_{name} continue receiving the normalized event name.
         * New domain-event consumers receive the canonical dotted envelope.
         */
        $legacy_envelope = [
            'name' => $normalized,
            'version' => max(1, absint($version)),
            'source' => sanitize_key($source),
            'occurred_at' => current_time('mysql', true),
            'entity_type' => $entity['type'],
            'entity_id' => $entity['id'],
            'payload' => $clean_payload,
            'context' => $clean_context,
        ];
        $domain_envelope = $legacy_envelope;
        $domain_envelope['name'] = $canonical;

        do_action('evqra_event', $normalized, $legacy_envelope);
        do_action('evqra_event_' . $normalized, $legacy_envelope);
        do_action('evqra_domain_event_' . $normalized, $clean_payload, $domain_envelope);

        return $domain_envelope;
    }

    public static function dispatch_after_commit($event, array $payload = [], $source = 'core', array $context = [], $entity_type = '', $entity_id = 0, $version = self::VERSION) {
        return self::dispatch($event, $payload, $source, $context, $entity_type, $entity_id, $version);
    }

    public static function on($event,$callback,$priority=10,$accepted_args=1) {
        add_action('evqra_event_'.sanitize_key(str_replace(['.','-'],'_',$event)),$callback,$priority,$accepted_args);
    }

    private static function entity(array $payload,$type,$id) {
        $type=sanitize_key($type);
        $id=absint($id);
        if($type!==''&&$id)return ['type'=>$type,'id'=>$id];
        foreach([
            'booking_id'=>'booking','occurrence_id'=>'occurrence','reservation_id'=>'reservation',
            'payment_id'=>'payment','transaction_id'=>'payment','attendee_id'=>'attendee','event_id'=>'event'
        ] as $key=>$candidate) {
            if(!empty($payload[$key]))return ['type'=>$candidate,'id'=>absint($payload[$key])];
        }
        return ['type'=>'','id'=>0];
    }

    private static function sanitize_payload($value) {
        if(is_array($value)) {
            $out=[];
            foreach($value as $key=>$item) {
                if(is_scalar($item)||$item===null) $out[is_int($key)?$key:sanitize_key($key)]=$item;
                elseif(is_array($item)) $out[is_int($key)?$key:sanitize_key($key)]=self::sanitize_payload($item);
            }
            return $out;
        }
        if(is_object($value)) return [];
        return is_scalar($value)?$value:null;
    }
}
