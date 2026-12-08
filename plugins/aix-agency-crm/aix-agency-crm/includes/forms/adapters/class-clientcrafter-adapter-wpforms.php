<?php
/**
 * WPForms adapter.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WPForms → AIX Agency CRM leads.
 */
class ClientCrafter_Adapter_Wpforms extends ClientCrafter_Form_Adapter {

    public function slug() {
        return 'wpforms';
    }

    public function label() {
        return 'WPForms';
    }

    public function is_plugin_active() {
        return function_exists( 'wpforms' ) || class_exists( 'WPForms' );
    }

    public function register_hooks() {
        if ( ! $this->is_plugin_active() ) {
            return;
        }
        add_action( 'wpforms_process_complete', array( $this, 'on_complete' ), 10, 4 );
    }

    /**
     * @param array<int|string, mixed> $fields    Fields.
     * @param array<string, mixed>     $entry     Entry.
     * @param array<string, mixed>     $form_data Form.
     * @param int                      $entry_id  Entry ID.
     */
    public function on_complete( $fields, $entry, $form_data, $entry_id ) {
        unset( $entry );
        if ( ! $this->is_plugin_active() || ! is_array( $fields ) || ! is_array( $form_data ) ) {
            return;
        }
        $form_id = isset( $form_data['id'] ) ? (string) $form_data['id'] : '';
        if ( '' === $form_id ) {
            return;
        }
        $flat = array();
        foreach ( $fields as $id => $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }
            $key = (string) $id;
            if ( isset( $field['value'] ) && is_array( $field['value'] ) ) {
                $flat[ $key ] = implode( ', ', array_map( 'strval', $field['value'] ) );
            } else {
                $flat[ $key ] = (string) ( $field['value'] ?? '' );
            }
            // Also expose name parts when present.
            if ( isset( $field['first'] ) ) {
                $flat[ $key . '.first' ] = (string) $field['first'];
            }
            if ( isset( $field['last'] ) ) {
                $flat[ $key . '.last' ] = (string) $field['last'];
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
        if ( ! $this->is_plugin_active() || ! function_exists( 'wpforms' ) ) {
            return array();
        }
        $forms = array();
        try {
            $obj = wpforms()->form;
            if ( is_object( $obj ) && method_exists( $obj, 'get' ) ) {
                $forms = $obj->get();
            }
        } catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
            unset( $e );
            return array();
        }
        if ( ! is_array( $forms ) ) {
            return array();
        }
        $out = array();
        foreach ( $forms as $form ) {
            $id    = is_object( $form ) ? (string) ( $form->ID ?? '' ) : '';
            $title = is_object( $form ) ? (string) ( $form->post_title ?? $id ) : $id;
            $fields = array();
            $content = is_object( $form ) ? (string) ( $form->post_content ?? '' ) : '';
            $decoded = json_decode( $content, true );
            if ( is_array( $decoded ) && isset( $decoded['fields'] ) && is_array( $decoded['fields'] ) ) {
                foreach ( $decoded['fields'] as $fid => $field ) {
                    if ( ! is_array( $field ) ) {
                        continue;
                    }
                    $fields[] = array(
                        'id'    => (string) $fid,
                        'label' => (string) ( $field['label'] ?? $fid ),
                    );
                }
            }
            if ( '' !== $id ) {
                $out[] = array(
                    'id'     => $id,
                    'label'  => $title,
                    'fields' => $fields,
                );
            }
        }
        return $out;
    }
}

ClientCrafter_Form_Registry::register( new ClientCrafter_Adapter_Wpforms() );
