<?php

if (!defined('ABSPATH'))
    exit;

// Dependencies of editor.js. No build step generates this file: the handles
// are declared by hand and must match the wp.* globals used in editor.js.
return array(
    'dependencies' => array(
        'wp-blocks',
        'wp-element',
        'wp-block-editor',
        'wp-components',
        'wp-i18n',
    ),
    'version' => defined('TRICOT_VERSION') ? TRICOT_VERSION : false,
);
