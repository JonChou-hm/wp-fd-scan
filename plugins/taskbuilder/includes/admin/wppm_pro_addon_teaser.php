<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
if ( empty( $addon ) || ! is_array( $addon ) ) {
    return;
}
?>
<div class="wppm_bootstrap">
    <div class="wppm-pro-teaser">
        <div class="wppm-pro-teaser-icon">
            <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/' . $addon['icon'] ); ?>" alt="">
            <span class="wppm-pro-teaser-lock"><?php echo wppm_pro_lock_svg( 12 ); ?></span>
        </div>
        <span class="wppm-pro-teaser-eyebrow"><?php esc_html_e( 'Pro feature', 'taskbuilder' ); ?></span>
        <h2><?php echo esc_html( $addon['label'] ); ?> <span class="wppm-pro-badge" title="<?php esc_attr_e( 'Pro feature', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 18 ); ?></span></h2>
        <p><?php echo esc_html( $addon['description'] ); ?></p>
        <div class="wppm-pro-teaser-actions">
            <a href="<?php echo esc_url( wppm_pro_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success"><?php esc_html_e( 'Upgrade to Pro', 'taskbuilder' ); ?></a>
            <a href="<?php echo esc_url( $addon['details_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-default"><?php esc_html_e( 'View Details', 'taskbuilder' ); ?></a>
        </div>
        <div class="wppm-pro-teaser-note"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Included in every Taskbuilder Pro plan', 'taskbuilder' ); ?></div>
    </div>
</div>
