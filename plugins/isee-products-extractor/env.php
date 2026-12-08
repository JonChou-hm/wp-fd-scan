<?php if ( ! defined( 'ABSPATH' ) ) exit;

$constants = [
    'ADMIN_AJAX_SECURITY' => 'ijSXceapNAHDX9oBNecwgwBK',
    'SITE_AJAX_SECURITY' => 'LQ909UlRdiEcWxdmlBE36f17',
    'ISEE_API_BASE_TOKEN' => 'vn5vlIYC3zBoW7zvhkGfMBU+ZLE'
];

foreach ($constants as $key => $value) {
    putenv("$key=$value");
}