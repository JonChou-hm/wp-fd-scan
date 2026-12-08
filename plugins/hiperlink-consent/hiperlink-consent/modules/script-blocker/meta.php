<?php
/** Script blocker module: off by default, because it changes scripts that other plugins add. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 30,
    'text'    => static function () {
        return array(
            __( 'Script blocker', 'hiperlink-consent' ),
            __( 'Holds back trackers that other plugins add, such as the Meta Pixel, until visitors agree.', 'hiperlink-consent' ),
        );
    },
);
