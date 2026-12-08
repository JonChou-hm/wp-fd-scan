<?php
/** Scanner module: on by default; it works only in the dashboard and adds nothing to pages. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 50,
    'text'    => static function () {
        return array(
            __( 'Scanner', 'hiperlink-consent' ),
            __( 'Finds the trackers, embeds and cookies on your pages, suggests a category for each and shows what loads before consent.', 'hiperlink-consent' ),
        );
    },
);
