<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Tariff_Tax_Admin {
    const PAGE = 'chileshipping-tariff-tax';
    const ACTION = 'chileshippingfw_confirm_tariff_tax';
    const AUTHORIZE = 'chileshippingfw_authorize_tariff_transition';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_notices', array( __CLASS__, 'pending_notice' ) );
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'confirm' ) );
        add_action( 'admin_post_' . self::AUTHORIZE, array( __CLASS__, 'authorize_transition' ) );
    }

    public static function menu() {
        add_submenu_page( 'woocommerce', __( 'Interpretación de tarifas', 'chile-shipping-for-woocommerce' ),
            __( 'Impuestos de Chile Shipping', 'chile-shipping-for-woocommerce' ), 'manage_woocommerce', self::PAGE,
            array( __CLASS__, 'render' ) );
    }

    private static function url() {
        return admin_url( 'admin.php?page=' . self::PAGE );
    }

    public static function render_link() {
        printf( '<small><a href="%1$s">%2$s</a></small>',
            esc_url( self::url() ),
            esc_html__( 'Comparar y confirmar el modo', 'chile-shipping-for-woocommerce' )
        );
    }

    public static function pending_notice() {
        if ( ! current_user_can( 'manage_woocommerce' ) || null !== Tariff_Tax::mode() ||
            ! Shipping_Policy::enabled() || ! function_exists( 'get_current_screen' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen || ! preg_match( '/chile-shipping|chileshipping|^(woocommerce_page_wc-settings|dashboard|plugins)$/', (string) $screen->id ) ) {
            return;
        }
        $decision = Tariff_Tax::resolution();
        if ( 'default' === $decision['source'] ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        /* translators: 1: active tariff price mode, 2: source of the mode. */
        printf( esc_html__( 'Se corrigió el cálculo tributario de Chile Shipping. Modo activo: %1$s (%2$s). Los despachos válidos siguen disponibles. Compara ambos modos con tus tarifas y confirma tu preferencia definitiva.', 'chile-shipping-for-woocommerce' ),
            esc_html( Tariff_Tax::label( $decision['mode'] ) ),
            esc_html( Tariff_Tax::source_label( $decision['source'] ) )
        );
        echo ' ';
        self::render_link();
        echo '</p></div>';
    }

    private static function input( $key ) {
        return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
    }

    private static function fields() {
        return array(
            'amount'   => self::input( 'amount' ),
            'commune'  => self::input( 'commune' ),
            'postcode' => self::input( 'postcode' ),
            'class'    => self::input( 'class' ),
            'carrier'  => sanitize_key( self::input( 'carrier' ) ),
            'exempt'   => '1' === self::input( 'exempt' ) ? '1' : '0',
        );
    }

    private static function reference_amount( $input, $commune ) {
        if ( '' !== $input['amount'] ) {
            return preg_match( '/\A[0-9]{1,12}(?:[.,][0-9]{1,6})?\z/D', $input['amount'] )
                ? (float) str_replace( ',', '.', $input['amount'] ) : null;
        }
        $key = Data::normalize_commune_name( $commune['commune'] );
        if ( '' === $input['carrier'] ) {
            return Data::commune_cost_map()[ $key ] ?? null;
        }
        $amounts = array();
        foreach ( (array) get_option( 'chileshippingfw_courier_rates', array() ) as $row ) {
            if ( $input['carrier'] === ( $row['carrier_slug'] ?? '' ) &&
                $commune['region_code'] === ( $row['region_code'] ?? '' ) &&
                $key === Data::normalize_commune_name( $row['commune'] ?? '' ) &&
                'yes' === ( $row['enabled'] ?? 'yes' ) && is_numeric( $row['cost'] ?? '' ) && (float) $row['cost'] >= 0 ) {
                $amounts[ (string) (float) $row['cost'] ] = (float) $row['cost'];
            }
        }
        return 1 === count( $amounts ) ? reset( $amounts ) : null;
    }

    private static function compare( $input ) {
        $communes = Data::commune_catalog_index();
        $commune = $communes[ Data::normalize_commune_name( $input['commune'] ) ] ?? null;
        $tax_classes = array_merge( array( '' ), \WC_Tax::get_tax_class_slugs() );
        if ( ! $commune || ! in_array( $input['class'], $tax_classes, true ) ||
            ( '' !== $input['carrier'] && ! isset( Data::carrier_options()[ $input['carrier'] ] ) ) ) {
            return new \WP_Error( 'preview', __( 'Selecciona una comuna, un courier y una clase tributaria válidos.', 'chile-shipping-for-woocommerce' ) );
        }
        $amount = self::reference_amount( $input, $commune );
        if ( null === $amount ) {
            return new \WP_Error( 'preview', __( 'No se encontró un importe único. Indica el importe de una tarifa o regla que ya tengas configurada.', 'chile-shipping-for-woocommerce' ) );
        }

        $address = array( 'country' => 'CL', 'state' => $commune['region_code'], 'city' => $commune['commune'], 'postcode' => $input['postcode'] );
        $customer = new \WC_Customer();
        foreach ( $address as $key => $value ) {
            $customer->{'set_shipping_' . $key}( $value );
            $customer->{'set_billing_' . $key}( $value );
        }
        $customer->set_is_vat_exempt( '1' === $input['exempt'] );

        $enabled = wc_tax_enabled();
        $rates = $enabled ? Tariff_Tax::preview_rates( $input['class'], $customer ) : array();
        $settings = (array) get_option( 'chileshippingfw_settings', array() );
        $zone = \WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => $address ) );
        $instances = array();
        foreach ( $zone->get_shipping_methods( true ) as $method ) {
            if ( Shipping_Policy::METHOD !== $method->id ) {
                continue;
            }
            $status = $method->get_option( 'tax_status', 'taxable' );
            $taxes = 'taxable' === $status && ! $customer->get_is_vat_exempt() ? $rates : array();
            $instances[ $method->get_instance_id() ] = array(
                'status' => $status,
                'free' => Tariff_Tax::summary( Tariff_Tax::historical( $amount, 'free', $settings, $status, $enabled, $customer->get_is_vat_exempt(), $rates ) ),
                'pro' => Tariff_Tax::summary( Tariff_Tax::historical( $amount, 'pro', $settings, $status, $enabled, $customer->get_is_vat_exempt(), $rates ) ),
                'net' => Tariff_Tax::summary( Tariff_Tax::split( $amount, Tariff_Tax::NET, $taxes ) ),
                'gross' => Tariff_Tax::summary( Tariff_Tax::split( $amount, Tariff_Tax::FINAL_PRICE, $taxes ) ),
            );
        }
        if ( ! $instances ) {
            return new \WP_Error( 'preview', __( 'La zona de esa comuna no tiene una instancia activa de Chile Shipping.', 'chile-shipping-for-woocommerce' ) );
        }

        $decision = Tariff_Tax::resolution();
        $tax_context = array( $enabled, $rates, get_option( 'woocommerce_tax_based_on' ),
            get_option( 'woocommerce_shipping_tax_class' ), get_option( 'woocommerce_tax_round_at_subtotal' ),
            wc_get_price_decimals() );
        $revision = hash( 'sha256', serialize( array(
            $input, $decision, $settings, $tax_context, $instances,
            get_option( 'chileshippingfw_commune_rates' ), get_option( 'chileshippingfw_courier_rates' ),
            get_option( 'chileshippingfw_smart_zones' ), get_option( 'chileshippingfw_shipping_rules' ),
        ) ) );
        return array( 'instances' => $instances, 'revision' => $revision, 'amount' => $amount );
    }

    public static function confirm() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Tu cuenta no puede confirmar la interpretación de tarifas.', 'chile-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( self::ACTION );
        $preview = self::compare( self::fields() );
        $mode = self::input( 'mode' );
        $status = 'review';
        if ( in_array( $mode, array( Tariff_Tax::NET, Tariff_Tax::FINAL_PRICE ), true ) &&
            ! is_wp_error( $preview ) && '1' === self::input( 'accept' ) &&
            wp_verify_nonce( self::input( 'comparison' ), self::ACTION . ':' . $preview['revision'] ) ) {
            update_option( Tariff_Tax::OPTION, $mode, false );
            if ( $mode === Tariff_Tax::mode() ) {
                $status = 'saved';
            }
        }
        wp_safe_redirect( add_query_arg( 'csp_tax_result', $status, self::url() ) );
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        $current = Tariff_Tax::mode();
        $decision = Tariff_Tax::resolution();
        $fields = array( 'amount' => '', 'commune' => '', 'postcode' => '', 'class' => '', 'carrier' => '', 'exempt' => '0' );
        $preview = null;
        if ( isset( $_POST['csp_tax_preview'] ) ) {
            check_admin_referer( 'chileshippingfw_preview_tariff_tax' );
            $fields = self::fields();
            $preview = self::compare( $fields );
        }
        $status = isset( $_GET['csp_tax_result'] ) && is_string( $_GET['csp_tax_result'] ) ? sanitize_key( wp_unslash( $_GET['csp_tax_result'] ) ) : '';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Interpretación de tarifas de Chile Shipping', 'chile-shipping-for-woocommerce' ); ?></h1>
            <?php if ( 'saved' === $status ) : ?>
                <div class="notice notice-success"><p><?php esc_html_e( 'Modo confirmado y guardado para FREE y PRO.', 'chile-shipping-for-woocommerce' ); ?></p></div>
            <?php elseif ( 'review' === $status || is_wp_error( $preview ) ) : ?>
                <div class="notice notice-warning"><p><?php echo esc_html( is_wp_error( $preview ) ? $preview->get_error_message() :
                    __( 'La confirmación no se aplicó. Calcula una comparación vigente y vuelve a revisar.', 'chile-shipping-for-woocommerce' ) ); ?></p></div>
            <?php endif; ?>
            <p><strong><?php 
                /* translators: 1: active tariff price mode, 2: source of the mode. */
                printf( esc_html__( 'Modo activo: %1$s (%2$s)', 'chile-shipping-for-woocommerce' ),
                esc_html( Tariff_Tax::label( $decision['mode'] ) ),
                esc_html( Tariff_Tax::source_label( $decision['source'] ) )
            ); ?></strong></p>
            <p><?php esc_html_e( 'El precio neto se usa como base para añadir el impuesto de WooCommerce. El precio final incluye el impuesto que corresponda en el domicilio fiscal simulado.', 'chile-shipping-for-woocommerce' ); ?></p>
            <h2><?php esc_html_e( 'Confirmar modalidad definitiva', 'chile-shipping-for-woocommerce' ); ?></h2>
            <p><?php esc_html_e( 'Puedes confirmar con tus tarifas actuales aunque todavía no hayas vendido. La elección se aplica a todas las tarifas propias y queda guardada sin vencimiento. Se conservan los importes guardados y los pedidos ya realizados.', 'chile-shipping-for-woocommerce' ); ?></p>
            <?php if ( null === $current ) : ?>
                <p><?php esc_html_e( 'Los despachos que cumplen tu cobertura y reglas siguen disponibles mientras revisas el cálculo corregido. Una autorización temporal vigente solo conserva el cobro comprobado para la oferta que corresponda.', 'chile-shipping-for-woocommerce' ); ?></p>
            <?php endif; ?>
            <form method="post">
                <?php wp_nonce_field( 'chileshippingfw_preview_tariff_tax' ); ?>
                <input type="hidden" name="csp_tax_preview" value="1">
                <p><label><?php esc_html_e( 'Comuna del domicilio fiscal simulado', 'chile-shipping-for-woocommerce' ); ?> <input name="commune" required value="<?php echo esc_attr( $fields['commune'] ); ?>"></label>
                    <label><?php esc_html_e( 'Código postal', 'chile-shipping-for-woocommerce' ); ?> <input name="postcode" value="<?php echo esc_attr( $fields['postcode'] ); ?>"></label></p>
                <p><label><?php esc_html_e( 'Tarifa configurada de referencia', 'chile-shipping-for-woocommerce' ); ?>
                    <select name="carrier">
                        <option value=""><?php esc_html_e( 'Tarifa general de la comuna', 'chile-shipping-for-woocommerce' ); ?></option>
                        <?php foreach ( Data::carrier_options() as $slug => $label ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $fields['carrier'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select></label></p>
                <p><label><?php esc_html_e( 'Importe de referencia manual (opcional)', 'chile-shipping-for-woocommerce' ); ?>
                    <input name="amount" inputmode="decimal" value="<?php echo esc_attr( $fields['amount'] ); ?>"></label>
                    <small><?php esc_html_e( 'Úsalo para comparar una regla ya configurada o cuando el courier tenga más de un importe.', 'chile-shipping-for-woocommerce' ); ?></small></p>
                <p><label><?php esc_html_e( 'Clase de referencia si WooCommerce usa la clase de los productos', 'chile-shipping-for-woocommerce' ); ?>
                <select name="class"><option value=""><?php esc_html_e( 'Estándar', 'chile-shipping-for-woocommerce' ); ?></option>
                    <?php foreach ( \WC_Tax::get_tax_classes() as $class ) : ?>
                        <option value="<?php echo esc_attr( sanitize_title( $class ) ); ?>" <?php selected( $fields['class'], sanitize_title( $class ) ); ?>><?php echo esc_html( $class ); ?></option>
                    <?php endforeach; ?>
                </select></label>
                    <label><input type="checkbox" name="exempt" value="1" <?php checked( $fields['exempt'], '1' ); ?>> <?php esc_html_e( 'Comprador exento', 'chile-shipping-for-woocommerce' ); ?></label></p>
                <?php submit_button( __( 'Comparar cobros', 'chile-shipping-for-woocommerce' ) ); ?>
            </form>
            <?php if ( is_array( $preview ) ) : self::comparison_table( $preview, $fields ); endif; ?>
            <?php if ( null === $current ) : ?>
                <details <?php if ( isset( $_POST['csp_transition_preview'] ) || isset( $_GET['csp_tax_transition_result'] ) ) echo 'open'; ?>>
                    <summary><?php esc_html_e( 'Conservar temporalmente un cobro histórico verificable', 'chile-shipping-for-woocommerce' ); ?></summary>
                    <?php self::transition_form(); ?>
                </details>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function authorize_transition() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( '', '', array( 'response' => 403 ) );
        }
        check_admin_referer( self::AUTHORIZE );
        $fields = self::transition_fields();
        $review = self::transition_proposal( $fields );
        $saved = $review && '1' === self::input( 'approve_transition' )
            && wp_verify_nonce( self::input( 'transition_proof' ), self::AUTHORIZE . ':' . Tariff_Transition::token( $review ) )
            && Tariff_Transition::authorize( $review, get_current_user_id() );
        wp_safe_redirect( add_query_arg( 'csp_tax_transition_result', $saved ? 'saved' : 'review', self::url() ) );
        exit;
    }

    private static function transition_fields() {
        return array( 'order' => self::input( 'order' ), 'edition' => self::input( 'edition' ),
            'entered' => str_replace( ',', '.', self::input( 'entered' ) ), 'expiry' => self::input( 'expiry' ) );
    }

    private static function transition_proposal( $fields ) {
        return Tariff_Transition::proposal( absint( $fields['order'] ), $fields['edition'], $fields['entered'], $fields['expiry'] );
    }

    private static function transition_form() {
        $state = Tariff_Transition::state();
        $labels = array(
            'pending' => __( 'Pendiente de revisión. Sin autorización vigente para un importe anterior.', 'chile-shipping-for-woocommerce' ),
            'authorized' => __( 'Conservación temporal autorizada para las ofertas que coincidan con la evidencia.', 'chile-shipping-for-woocommerce' ),
            'deferred' => __( 'Permiso vencido o fuera de alcance. Las ofertas válidas usan el modo activo de la tienda.', 'chile-shipping-for-woocommerce' ),
        );
        $fields = self::transition_fields();
        $preview = null;
        $submitted = isset( $_POST['csp_transition_preview'] );
        if ( $submitted ) {
            check_admin_referer( 'chileshippingfw_preview_transition' );
            $preview = self::transition_proposal( $fields );
        }
        $result = isset( $_GET['csp_tax_transition_result'] ) && is_string( $_GET['csp_tax_transition_result'] )
            ? sanitize_key( wp_unslash( $_GET['csp_tax_transition_result'] ) ) : '';
        ?>
        <h2><?php esc_html_e( 'Conservación temporal del cobro anterior', 'chile-shipping-for-woocommerce' ); ?></h2>
        <p><?php echo esc_html( $labels[ $state ] ?? '' ); ?></p>
        <?php foreach ( Tariff_Transition::records() as $record ) : ?>
            <p><?php 
                /* translators: 1: reference order ID, 2: authorization deadline. */
                printf( esc_html__( 'Pedido de referencia #%1$d. Revisa antes de %2$s.', 'chile-shipping-for-woocommerce' ),
                (int) $record['order'], esc_html( wp_date( 'Y-m-d H:i T', $record['expires'] ) ) ); ?></p>
        <?php endforeach; ?>
        <?php if ( 'saved' === $result ) : ?>
            <p role="status"><?php esc_html_e( 'Autorización temporal guardada.', 'chile-shipping-for-woocommerce' ); ?></p>
        <?php elseif ( 'review' === $result || ( $submitted && ! $preview ) ) : ?>
            <p role="alert"><?php esc_html_e( 'La oferta no puede resolverse automáticamente con estos datos. Verifica el pedido pagado, la configuración fiscal y la vigencia, o confirma el modo definitivo.', 'chile-shipping-for-woocommerce' ); ?></p>
        <?php endif; ?>
        <p><?php esc_html_e( 'Selecciona un pedido pagado con un único despacho propio y sin cupones ni devoluciones. La autorización cubre la misma oferta y el mismo contexto. Al vencer, el despacho válido usa el modo activo de la tienda.', 'chile-shipping-for-woocommerce' ); ?></p>
        <form method="post">
            <?php wp_nonce_field( 'chileshippingfw_preview_transition' ); ?>
            <input type="hidden" name="csp_transition_preview" value="1">
            <p><label><?php esc_html_e( 'Pedido de referencia', 'chile-shipping-for-woocommerce' ); ?>
                <input type="number" min="1" name="order" required value="<?php echo esc_attr( $fields['order'] ); ?>"></label></p>
            <p><label><?php esc_html_e( 'Edición del cobro de referencia', 'chile-shipping-for-woocommerce' ); ?>
                <select name="edition" required><option value=""><?php esc_html_e( 'Selecciona la edición', 'chile-shipping-for-woocommerce' ); ?></option>
                    <option value="free" <?php selected( 'free', $fields['edition'] ); ?>>FREE</option>
                    <option value="pro" <?php selected( 'pro', $fields['edition'] ); ?>>PRO</option>
                </select></label></p>
            <p><label><?php esc_html_e( 'Importe configurado de la oferta', 'chile-shipping-for-woocommerce' ); ?>
                <input name="entered" inputmode="decimal" required value="<?php echo esc_attr( $fields['entered'] ); ?>"></label></p>
            <p><label><?php esc_html_e( 'Vigencia (hora de la tienda)', 'chile-shipping-for-woocommerce' ); ?>
                <input name="expiry" type="datetime-local" required value="<?php echo esc_attr( $fields['expiry'] ); ?>"></label></p>
            <?php submit_button( __( 'Verificar cobro anterior', 'chile-shipping-for-woocommerce' ) ); ?>
        </form>
        <?php if ( $preview ) : ?>
            <ul>
                <li><?php esc_html_e( 'Total de envío del pedido', 'chile-shipping-for-woocommerce' ); ?> <?php echo wp_kses_post( wc_price( $preview['amount'] ) ); ?></li>
                <li><?php esc_html_e( 'Total corregido con entrada neta', 'chile-shipping-for-woocommerce' ); ?> <?php echo wp_kses_post( wc_price( $preview['expected_net'] ) ); ?></li>
                <li><?php esc_html_e( 'Total corregido con entrada final', 'chile-shipping-for-woocommerce' ); ?> <?php echo wp_kses_post( wc_price( $preview['expected_final'] ) ); ?></li>
            </ul>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( self::AUTHORIZE ); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr( self::AUTHORIZE ); ?>">
                <input type="hidden" name="transition_proof" value="<?php echo esc_attr( wp_create_nonce( self::AUTHORIZE . ':' . Tariff_Transition::token( $preview ) ) ); ?>">
                <?php foreach ( $fields as $key => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
                <p><label><input type="checkbox" name="approve_transition" value="1" required> <?php esc_html_e( 'Autorizo mantener temporalmente el total comprobado para la misma oferta.', 'chile-shipping-for-woocommerce' ); ?></label></p>
                <?php submit_button( __( 'Autorizar conservación temporal', 'chile-shipping-for-woocommerce' ) ); ?>
            </form>
        <?php endif;
    }

    private static function comparison_table( $preview, $fields ) {
        $labels = array( 'free' => __( 'FREE histórico', 'chile-shipping-for-woocommerce' ), 'pro' => __( 'PRO histórico', 'chile-shipping-for-woocommerce' ),
            'net' => Tariff_Tax::label( Tariff_Tax::NET ), 'gross' => Tariff_Tax::label( Tariff_Tax::FINAL_PRICE ) );
        ?>
        <h2><?php esc_html_e( 'Comparación de referencia antes de confirmar', 'chile-shipping-for-woocommerce' ); ?></h2>
        <p><?php esc_html_e( 'Importe de referencia', 'chile-shipping-for-woocommerce' ); ?> <?php echo wp_kses_post( wc_price( $preview['amount'] ) ); ?></p>
        <p><?php esc_html_e( 'La estimación usa el importe y el domicilio indicados. El pedido puede variar según la clase, dirección, redondeo o exención del comprador.', 'chile-shipping-for-woocommerce' ); ?></p>
        <table class="widefat striped">
            <thead><tr>
                <?php foreach ( array( __( 'Instancia', 'chile-shipping-for-woocommerce' ), __( 'Modo', 'chile-shipping-for-woocommerce' ), __( 'Base', 'chile-shipping-for-woocommerce' ),
                    __( 'Impuesto', 'chile-shipping-for-woocommerce' ), __( 'Total', 'chile-shipping-for-woocommerce' ) ) as $heading ) : ?>
                    <th scope="col"><?php echo esc_html( $heading ); ?></th>
                <?php endforeach; ?>
            </tr></thead><tbody>
            <?php foreach ( $preview['instances'] as $id => $row ) : ?>
                <?php foreach ( $labels as $key => $label ) : ?>
                    <tr><th scope="row"><?php echo esc_html( $id ); ?></th><td><?php echo esc_html( $label ); ?></td>
                        <?php foreach ( $row[ $key ] as $value ) : ?><td><?php echo wp_kses_post( wc_price( $value ) ); ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( self::ACTION ); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
            <input type="hidden" name="comparison" value="<?php echo esc_attr( wp_create_nonce( self::ACTION . ':' . $preview['revision'] ) ); ?>">
            <?php foreach ( $fields as $key => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
            <p><label><?php esc_html_e( 'Modalidad definitiva para la tienda', 'chile-shipping-for-woocommerce' ); ?>
                <select name="mode" required>
                    <option value=""><?php esc_html_e( 'Selecciona un modo', 'chile-shipping-for-woocommerce' ); ?></option>
                    <?php foreach ( array( Tariff_Tax::NET, Tariff_Tax::FINAL_PRICE ) as $mode ) : ?>
                        <option value="<?php echo esc_attr( $mode ); ?>" <?php selected( Tariff_Tax::mode(), $mode ); ?>><?php echo esc_html( Tariff_Tax::label( $mode ) ); ?></option>
                    <?php endforeach; ?>
                </select></label></p>
            <p><label><input type="checkbox" name="accept" value="1" required> <?php
                esc_html_e( 'Revisé la comparación y autorizo aplicar el modo seleccionado a todas las tarifas propias de esta tienda.', 'chile-shipping-for-woocommerce' ); ?></label></p>
            <?php submit_button( __( 'Confirmar interpretación tributaria', 'chile-shipping-for-woocommerce' ) ); ?>
        </form>
        <?php
    }
}

