<?php
/**
 * Gravity Forms adapter.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gravity Forms → AIX Agency CRM leads.
 */
class ClientCrafter_Adapter_Gravity extends ClientCrafter_Form_Adapter {

    public function slug() {
        return 'gravity';
    }

    public function label() {
        return 'Gravity Forms';
    }

    public function is_plugin_active() {
        return class_exists( 'GFAPI' ) || class_exists( 'GFForms' );
    }

    public function register_hooks() {
        if ( ! $this->is_plugin_active() ) {
            return;
        }
        add_action( 'gform_after_submission', array( $this, 'on_submission' ), 10, 2 );
    }

    /**
     * @param array<string, mixed> $entry Entry.
     * @param array<string, mixed> $form  Form.
     */
    public function on_submission( $entry, $form ) {
        if ( ! $this->is_plugin_active() || ! is_array( $entry ) || ! is_array( $form ) ) {
            return;
        }
        $form_id = isset( $form['id'] ) ? (string) $form['id'] : '';
        if ( '' === $form_id ) {
            return;
        }
        $flat = array();
        foreach ( $entry as $key => $value ) {
            if ( ! is_numeric( $key ) && ! preg_match( '/^\d+(\.\d+)?$/', (string) $key ) ) {
                continue;
            }
            if ( is_array( $value ) ) {
                $flat[ (string) $key ] = implode( ', ', array_map( 'strval', $value ) );
            } else {
                $flat[ (string) $key ] = (string) $value;
            }
        }
        ClientCrafter_Form_Leads::process_submission( $this->slug(), $form_id, $flat );
    }

    public function list_forms() {
        if ( ! $this->is_plugin_active() || ! class_exists( 'GFAPI' ) || ! method_exists( 'GFAPI', 'get_forms' ) ) {
            return array();
        }
        $forms = GFAPI::get_forms();
        if ( ! is_array( $forms ) ) {
            return array();
        }
        $out = array();
        foreach ( $forms as $form ) {
            if ( ! is_array( $form ) ) {
                continue;
            }
            $fields = array();
            foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
                $id    = is_object( $field ) ? (string) ( $field->id ?? '' ) : (string) ( $field['id'] ?? '' );
                $label = is_object( $field ) ? (string) ( $field->label ?? $id ) : (string) ( $field['label'] ?? $id );
                if ( '' === $id ) {
                    continue;
                }
                $fields[] = array(
                    'id'    => $id,
                    'label' => $label,
                );
            }
            $out[] = array(
                'id'     => (string) ( $form['id'] ?? '' ),
                'label'  => (string) ( $form['title'] ?? $form['id'] ?? '' ),
                'fields' => $fields,
            );
        }
        return $out;
    }
}

ClientCrafter_Form_Registry::register( new ClientCrafter_Adapter_Gravity() );
