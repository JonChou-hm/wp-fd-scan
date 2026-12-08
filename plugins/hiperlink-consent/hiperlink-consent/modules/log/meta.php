<?php
/** Consent log module: off by default, because it keeps a record of each visitor's choice in a table of its own. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 25,
    // Rarely needed: listed under Advanced on the first screen.
    'advanced' => true,
    'text'     => static function () {
        return array(
            __( 'Consent log', 'hiperlink-consent' ),
            __( 'Keeps a record of each choice made in the banner, with a random consent ID the visitor can see, so you can show when and how consent was given.', 'hiperlink-consent' ),
        );
    },
);
