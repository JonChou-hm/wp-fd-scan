<?php
if ( !defined( 'ABSPATH' ) ) exit;

class YEAMCO_Dependencies {
    const MIN_WC_VERSION = '8.7.0';
    private $missing = [];

    /**
     * @var bool
     */
    private $allOk = true;

    public function check() {

        if ( !in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
            $link = esc_url(
                add_query_arg(
                    [
                        'tab'       => 'plugin-information',
                        'plugin'    => 'woocommerce',
                        'TB_iframe' => 'true',
                        'width'     => '640',
                        'height'    => '500',
                    ], admin_url( 'plugin-install.php' )
                )
            );
            $this->missing['WooCommerce'] = $link;
            $this->allOk = false;
        } elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, self::MIN_WC_VERSION, '<' ) ) {
            add_action( 'admin_notices', [ $this, '_old_warning' ] );
            $this->allOk = false;
        }

        if ( !empty( $this->missing ) ) {
            add_action( 'admin_notices', [ $this, '_missing_plugins_warning' ] );
        }

        return $this->allOk;
    }


    /**
     * Adds admin notice.
     */
    public function _missing_plugins_warning() {

        $missing = '';
        $counter = 0;
        foreach ( $this->missing as $title => $url ) {
            $counter++;
            if ( $counter == sizeof( $this->missing ) ) {
                $sep = '';
            } elseif ( $counter == sizeof( $this->missing ) - 1 ) {
                $sep = ' ' . esc_html__( 'and', 'connect-yeamazing' ) . ' ';
            } else {
                $sep = ', ';
            }
            if ( $title === "WooCommerce" ) {
                $missing .= '<a class="thickbox open-plugin-details-modal" href="' . $url . '">' . $title . '</a>' . $sep;
            } else {
                $missing .= '<a href="' . $url . '">' . $title . '</a>' . $sep;
            }
        }
        ?>

        <div class="notice notice-error">
            <p><?php
                /* translators: %s is the missing requirement needed for the plugin to work */
                echo wp_kses( sprintf( __( '<strong>Yeamazing Connect</strong> is enabled but not effective. It requires %s in order to work.', 'connect-yeamazing' ), $missing ), [
                    'strong' => [],
                    'a'      => [
                        'href'  => true,
                        'class' => true
                    ]
                ] ); ?></p>
        </div>
        <?php
    }

    public function _old_warning() {
        $link = esc_url(
            add_query_arg(
                [
                    'tab'       => 'plugin-information',
                    'plugin'    => 'woocommerce',
                    'TB_iframe' => 'true',
                    'width'     => '640',
                    'height'    => '500',
                ], admin_url( 'plugin-install.php' )
            )
        );

        echo wp_kses( sprintf(
            '<div class="notice notice-error"><p><strong>Yeamazing Connect</strong> is enabled but not effective. It is not compatible with <a class="thickbox open-plugin-details-modal" href="%1$s">Woocommerce</a> versions prior %2$s.</p></div>',
            $link,
            self::MIN_WC_VERSION
        ), [
            'div'    => [ 'class' => true ],
            'p'      => [],
            'strong' => [],
            'a'      => [ 'href' => true, 'class' => true ]
        ] );
    }
}