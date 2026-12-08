<?php
/**
 * Contact Form 7 adapter.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CF7 → AIX Agency CRM leads.
 */
class ClientCrafter_Adapter_Cf7 extends ClientCrafter_Form_Adapter {

    public function slug() {
        return 'cf7';
    }

    public function label() {
        return 'Contact Form 7';
    }

    public function is_plugin_active() {
        return class_exists( 'WPCF7_ContactForm' ) || defined( 'WPCF7_VERSION' );
    }

    public function register_hooks() {
        if ( ! $this->is_plugin_active() ) {
            return;
        }
        add_action( 'wpcf7_mail_sent', array( $this, 'on_mail_sent' ), 10, 1 );
    }

    /**
     * @param mixed $contact_form CF7 form object.
     */
    public function on_mail_sent( $contact_form ) {
        if ( ! $this->is_plugin_active() || ! is_object( $contact_form ) || ! method_exists( $contact_form, 'id' ) ) {
            return;
        }
        $form_id = (string) $contact_form->id();
        $submission = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
        if ( ! $submission || ! method_exists( $submission, 'get_posted_data' ) ) {
            return;
        }
        $posted = $submission->get_posted_data();
        if ( ! is_array( $posted ) ) {
            return;
        }
        $flat = array();
        foreach ( $posted as $key => $value ) {
            if ( is_array( $value ) ) {
                $flat[ (string) $key ] = implode( ', ', array_map( 'strval', $value ) );
            } else {
                $flat[ (string) $key ] = (string) $value;
            }
        }
        ClientCrafter_Form_Leads::process_submission( $this->slug(), $form_id, $flat );
    }

    public function list_forms() {
        if ( ! $this->is_plugin_active() || ! function_exists( 'get_posts' ) ) {
            return array();
        }
        $posts = get_posts(
            array(
                'post_type'      => 'wpcf7_contact_form',
                'posts_per_page' => 100,
                'post_status'    => 'publish',
            )
        );
        $out = array();
        foreach ( (array) $posts as $post ) {
            $fields = array();
            if ( class_exists( 'WPCF7_ContactForm' ) ) {
                $form = WPCF7_ContactForm::get_instance( $post->ID );
                if ( $form && method_exists( $form, 'scan_form_tags' ) ) {
                    foreach ( (array) $form->scan_form_tags() as $tag ) {
                        $name = is_object( $tag ) ? (string) ( $tag->name ?? '' ) : '';
                        if ( '' === $name || str_starts_with( $name, '_' ) ) {
                            continue;
                        }
                        $fields[] = array(
                            'id'    => $name,
                            'label' => $name,
                        );
                    }
                }
            }
            $out[] = array(
                'id'     => (string) $post->ID,
                'label'  => (string) $post->post_title,
                'fields' => $fields,
            );
        }
        return $out;
    }
}

ClientCrafter_Form_Registry::register( new ClientCrafter_Adapter_Cf7() );
