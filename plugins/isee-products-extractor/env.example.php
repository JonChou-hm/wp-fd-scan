<?php if ( ! defined( 'ABSPATH' ) ) exit;

$constants = [
    'ADMIN_AJAX_SECURITY' => 'ADMIN_AJAX_SECURITY',
    'ISEE_API_BASE_TOKEN' => 'ISEE_API_BASE_TOKEN'
];

foreach ($constants as $key => $value) {
    putenv("$key=$value");
}
