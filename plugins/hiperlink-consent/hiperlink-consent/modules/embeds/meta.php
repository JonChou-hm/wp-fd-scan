<?php
/** Embeds module: off by default, because it changes how videos and maps in posts appear. It has no settings tab. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 40,
    'settings' => false,
    'text'     => static function () {
        return array(
            __( 'Embeds behind consent', 'hiperlink-consent' ),
            __( 'Shows a placeholder instead of YouTube, maps and social media embeds until visitors agree.', 'hiperlink-consent' ),
        );
    },
);
