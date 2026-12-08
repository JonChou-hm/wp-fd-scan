<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Tabs {

    public static function render( $current ) {
        $tabs = array(
            'settings' => array( 'label' => 'Settings',     'icon' => 'admin-settings', 'page' => 'fpfhacd-settings' ),
            'results'  => array( 'label' => 'Scan Results', 'icon' => 'flag',           'page' => 'fpfhacd-results' ),
            'help'     => array( 'label' => 'How to Use',   'icon' => 'editor-help',    'page' => 'fpfhacd-help' ),
            'support'  => array( 'label' => 'Support',       'icon' => 'sos',            'page' => 'fpfhacd-support' ),
        );
        ?>
        <h2 class="nav-tab-wrapper cps-nav-tabs">
            <?php foreach ( $tabs as $key => $tab ) :
                $url    = admin_url( 'admin.php?page=' . $tab['page'] );
                $active = ( $current === $key ) ? ' nav-tab-active' : '';
            ?>
                <a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo esc_attr( $active ); ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr( $tab['icon'] ); ?>"></span>
                    <?php echo esc_html( $tab['label'] ); ?>
                </a>
            <?php endforeach; ?>
            <span class="cps-nav-version">v<?php echo esc_html( FPFHACD_VERSION ); ?></span>
        </h2>
        <?php
    }
}