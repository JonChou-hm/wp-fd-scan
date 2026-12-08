<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Mail {

    public function send_abandoned_email( &$data, $value  ) {

        if ( ! array_key_exists( 'email', $value ) || ! array_key_exists( 'subject', $value ) || ! array_key_exists( 'text', $value ) || ! array_key_exists( 'html', $value ) ) {
            return false;
        }

        if ( empty( $value['email'] ) || empty( $value['subject'] ) ) {
            return false;
        }

        $to = $value['email'];
        $subject = $value['subject'];
        $message = base64_decode( $value['html'] );
        $headers = array('Content-Type: text/html; charset=UTF-8');

        $send = wp_mail( $to, $subject, $message, $headers );

        $data['result'] = true;

        return true;

    }

}
