<?php defined('ABSPATH') or die('No script kiddies please!');

$progress = isset($args['progress']) ? $args['progress'] : 0;
$bgColorType = isset($args['bg_color_type']) ? $args['bg_color_type'] : 0;
?>

<div class="admin-progress-wrapper">
    <div class="admin-progress">
        <div class="admin-progress-bar" style="width: <?= esc_attr($progress . '%') ?>;background-color: <?= esc_attr($bgColorType == 'success' ? '#007cba' : '#842029') ?>;"
            role="progressbar"
            aria-valuenow="0"
            aria-valuemin="0"
            aria-valuemax="100">
            <?= esc_attr($progress . '%'); ?>
        </div>
    </div>
</div>