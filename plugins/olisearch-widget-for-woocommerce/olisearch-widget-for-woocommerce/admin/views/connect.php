<?php
/**
 * "Conectar con OliSearch": form sent to the OliSearch panel (admin.js submits it).
 *
 * @var array $connect_form ['action' => string, 'fields' => array]
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap olisearch-wrap">
    <h1><?php esc_html_e( 'Connect to OliSearch', 'olisearch-widget-for-woocommerce' ); ?></h1>

    <form id="olisearch-connect" method="post" action="<?php echo esc_url( $connect_form['action'] ); ?>">
        <?php foreach ( (array) $connect_form['fields'] as $olisearch_name => $olisearch_value ) : ?>
            <input type="hidden" name="<?php echo esc_attr( $olisearch_name ); ?>" value="<?php echo esc_attr( (string) $olisearch_value ); ?>">
        <?php endforeach; ?>
        <p><?php esc_html_e( 'Opening OliSearch...', 'olisearch-widget-for-woocommerce' ); ?></p>
        <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'olisearch-widget-for-woocommerce' ); ?></button></p>
    </form>
</div>
