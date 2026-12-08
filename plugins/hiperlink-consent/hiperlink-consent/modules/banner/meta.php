<?php
/** Banner module: on by default; shows only when something on the page waits for consent. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 20,
    'text'    => static function () {
        return array(
            __( 'Cookie banner', 'hiperlink-consent' ),
            __( 'Asks visitors with Accept, Reject and Settings, only when something on the page needs their consent.', 'hiperlink-consent' ),
        );
    },
);
