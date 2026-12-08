<?php

$theme = isset( $_GET['theme'] ) ? strtolower( trim( wp_unslash( $_GET['theme'] ) ) ) : 'base';
$scope = isset( $_GET['scope'] ) ? trim( wp_unslash( $_GET['scope'] ) ) : '';

// Remove any path traversal characters.
$theme = str_replace( array( '..', '/' ), '', $theme );

$content = @file_get_contents(SECTION_WIDGET_DIR_PATH . "/themes/{$theme}/sw-theme.css");

if(!$content) {
    // Try again with the default theme
    $content = @file_get_contents(SECTION_WIDGET_DIR_PATH . "/themes/base/sw-theme.css");
}

if($content) {
    $content = str_replace('%scope%', $scope, $content);
    $content = str_replace('url(images', "url({$theme}/images", $content);
    header('Content-Type: text/css');
    echo wp_kses_post($content);
}

?>