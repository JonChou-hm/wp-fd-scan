<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Form_State {

    public static function create_token() {

        return str_replace(
            '-',
            '',
            wp_generate_uuid4()
        );

    }

    public static function is_valid_token(
        $token
    ) {

        return is_string( $token )
            && preg_match(
                '/^[a-f0-9]{32}$/',
                $token
            );

    }

    public static function save(
        $key,
        $data
    ) {

        set_transient(
            'ezau_form_' . $key,
            $data,
            300
        );

    }

    public static function get(
        $key
    ) {

        $transient_key =
            'ezau_form_' .
            $key;

        $data = get_transient(
            $transient_key
        );

        delete_transient(
            $transient_key
        );

        return is_array( $data )
            ? $data
            : array();

    }

    public static function redirect_with_error(
        $url,
        $message
    ) {

        wp_safe_redirect(
            add_query_arg(
                'ezau_error',
                urlencode( $message ),
                $url
            )
        );

        exit;

    }

}