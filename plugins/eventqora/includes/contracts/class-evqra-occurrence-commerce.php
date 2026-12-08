<?php
if (!defined('ABSPATH')) { exit; }

interface EVQRA_Occurrence_Commerce_Contract {
    public function resolve_scope($event_id, $occurrence_id = 0);
    public function ticket_context($event_id, $occurrence_id = 0, $ticket_key = '');
    public function inventory($event_id, $occurrence_id = 0, $ticket_key = '', $ticket_name = '');
}

final class EVQRA_Occurrence_Commerce_Service implements EVQRA_Occurrence_Commerce_Contract {
    public function resolve_scope($event_id, $occurrence_id = 0) {
        $event_id = absint($event_id);
        $occurrence_id = absint($occurrence_id);
        return [
            'event_id' => $event_id,
            'occurrence_id' => $occurrence_id,
            'scope' => $occurrence_id ? 'occurrence' : 'event',
            'key' => $occurrence_id ? 'occurrence:' . $occurrence_id : 'event:' . $event_id,
        ];
    }

    public function ticket_context($event_id, $occurrence_id = 0, $ticket_key = '') {
        $scope = $this->resolve_scope($event_id, $occurrence_id);
        $scope['ticket_key'] = sanitize_key($ticket_key);
        $scope['inventory_key'] = $scope['key'] . ($scope['ticket_key'] !== '' ? ':' . $scope['ticket_key'] : '');
        return $scope;
    }

    public function inventory($event_id, $occurrence_id = 0, $ticket_key = '', $ticket_name = '') {
        if ($occurrence_id && class_exists('EVQRA_Occurrence_Inventory')) {
            $occurrence = EVQRA_Occurrence_Engine::get($occurrence_id);
            if (!$occurrence || (int)$occurrence->event_id !== absint($event_id) || $occurrence->status === 'cancelled') return null;
            EVQRA_Occurrence_Inventory::ensure($event_id, $occurrence_id, $occurrence->effective_capacity);
            return EVQRA_Occurrence_Inventory::find($occurrence_id, $ticket_key, $ticket_name);
        }
        return $ticket_key !== ''
            ? EVQRA_Ticket_Inventory::find_by_key($event_id, $ticket_key)
            : EVQRA_Ticket_Inventory::find($event_id, $ticket_name);
    }
}
