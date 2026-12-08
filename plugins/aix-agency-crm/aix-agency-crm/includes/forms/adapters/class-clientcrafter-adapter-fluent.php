<?php
/**
 * Fluent Forms adapter.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fluent Forms → AIX Agency CRM leads.
 */
class ClientCrafter_Adapter_Fluent extends ClientCrafter_Form_Adapter {

    public function slug() {
        return 'fluent';
    }

    public function label() {
        return 'Fluent Forms';
    }

    public function is_plugin_active() {
        return defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ) || class_exists( 'FluentForm\App\Models\Form' );
    }

    public function register_hooks() {
        if ( ! $this->is_plugin_active() ) {
            return;
        }
        add_action( 'fluentform_submission_inserted', array( $this, 'on_submission' ), 10, 3 );
    }

    /**
     * @param int                  $entry_id Entry ID.
     * @param array<string, mixed> $form_data Posted data.
     * @param array<string, mixed>|object $form Form.
     */
    public function on_submission( $entry_id, $form_data, $form ) {
        if ( ! $this->is_plugin_active() || ! is_array( $form_data ) ) {
            return;
        }
        $form_id = '';
        if ( is_object( $form ) && isset( $form->id ) ) {
            $form_id = (string) $form->id;
        } elseif ( is_array( $form ) && isset( $form['id'] ) ) {
            $form_id = (string) $form['id'];
        }
        if ( '' === $form_id ) {
            return;
        }
        $flat = array();
        foreach ( $form_data as $key => $value ) {
            if ( is_array( $value ) ) {
                $flat[ (string) $key ] = wp_json_encode( $value );
            } else {
                $flat[ (string) $key ] = (string) $value;
            }
        }
        ClientCrafter_Form_Leads::process_submission(
            $this->slug(),
            $form_id,
            $flat,
            array( 'entry_id' => (int) $entry_id )
        );
    }

    public function list_forms() {
        if ( ! $this->is_plugin_active() ) {
            return array();
        }
        global $wpdb;
        $table = $wpdb->prefix . 'fluentform_forms';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( $exists !== $table ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, form_fields FROM %i ORDER BY id ASC LIMIT 100", $table ) );
        $out  = array();
        foreach ( (array) $rows as $row ) {
            $fields  = array();
            $decoded = json_decode( (string) ( $row->form_fields ?? '' ), true );
            $fields_raw = is_array( $decoded ) ? ( $decoded['fields'] ?? $decoded ) : array();
            if ( is_array( $fields_raw ) ) {
                foreach ( $fields_raw as $field ) {
                    if ( ! is_array( $field ) ) {
                        continue;
                    }
                    $attrs = isset( $field['attributes'] ) && is_array( $field['attributes'] ) ? $field['attributes'] : array();
                    $name  = (string) ( $attrs['name'] ?? $field['element'] ?? '' );
                    $label = (string) ( $field['settings']['label'] ?? $name );
                    if ( '' === $name ) {
                        continue;
                    }
                    $fields[] = array(
                        'id'    => $name,
                        'label' => $label,
                    );
                }
            }
            $out[] = array(
                'id'     => (string) $row->id,
                'label'  => (string) $row->title,
                'fields' => $fields,
            );
        }
        return $out;
    }
}

ClientCrafter_Form_Registry::register( new ClientCrafter_Adapter_Fluent() );
