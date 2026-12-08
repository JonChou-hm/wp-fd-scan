<?php
/** Google tag module: on by default; without a tag ID it prints nothing. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 10,
    'text'    => static function () {
        return array(
            __( 'Google tag with Consent Mode v2', 'hiperlink-consent' ),
            __( 'Adds Google Analytics 4 or Tag Manager to your pages, respecting each visitor\'s consent.', 'hiperlink-consent' ),
        );
    },
);
