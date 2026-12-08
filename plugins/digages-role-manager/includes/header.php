<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
// phpcs:disable 
$arrowupimg = plugins_url('../assets/img/arrowup.svg', __FILE__); 
// phpcs:enable 
?>
<div class="digages-aplwoo-settings-headbg">
    <div class="digages-aplwoo-settings-headbg-item">
        <div class="digages-aplwoo-settings-headbg-item-txt1"><?php echo wp_kses_post( $digages_rm_page_title ); ?></div>
        <?php if ( ! empty( $digages_rm_show_create ) ) : ?>
            <a class="digages-aplwoo-settings-create-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-edit-role' ) ); ?>">
                <i class="ph ph-plus"></i> <?php esc_html_e( 'Create new', 'digages-role-manager' ); ?>
            </a>
        <?php endif; ?>
    </div>

    
    <div class="digages-aplwoo-settings-headbg-item2"> 

        <div>
            <?php
            echo '<a href="' . esc_url( add_query_arg( array( 'page' => 'digages-rm-about' ), admin_url( 'admin.php' ) ) ) . '" >';
            esc_html_e( 'Help Center', 'digages-role-manager' );
            ?></a>
        </div>
        <div class="ddi-header-menu-separator">|</div>
        <div><a class="digages-aplwoo-settings-upgrade" href="https://digages.com/digages-role-manager/" target="_blank" rel="noopener noreferrer" style="color:#3858E9 !important;"><i class="ph-fill ph-star" style="color:#3858E9 !important;"></i> <?php esc_html_e( 'Role Manager', 'digages-role-manager' ); ?></a></div>
        <div class="ddi-header-menu-separator">|</div>
        <div class="ddi-header-menu-item-docs"><a href="https://digages.com/docs/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Docs', 'digages-role-manager' ); ?></a> &nbsp;
            <?php
              // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?> <img src="<?php echo esc_url($arrowupimg) ?>" />
            <?php
             // phpcs:enable
            ?></div>
        <div class="ddi-header-menu-separator">|</div>
        <div class="ddi-header-menu-item-docs"><a href="https://digages.com/contact/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'digages-role-manager' ); ?></a> &nbsp;
            <?php
              // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?> <img src="<?php echo esc_url($arrowupimg) ?>" />
            <?php
             // phpcs:enable
            ?></div> 
    </div>
</div>

<div class="digages-aplwoo-setting-mbm"></div>
