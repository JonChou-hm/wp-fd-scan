<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Room_Validator {

    /**
     * Validate room data.
     *
     * @param array $data Submitted form data.
     * @return true|string True if valid, otherwise an error message.
     */
    public static function validate( $data ) {

        if ( empty( trim( $data['name'] ?? '' ) ) ) {

            return 'Room name is required.';

        }

        return null;

    }

}