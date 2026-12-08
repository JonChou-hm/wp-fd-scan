<?php
/**
 * Private print view.
 */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php esc_html_e( 'Gift cards for this batch', 'parcel-greeting-cards-for-woocommerce' ); ?></title>
<?php wp_print_styles( $asset ); ?>
<?php wp_print_scripts( $asset ); ?>
</head>
<body>
<header class="controls">
    <div>
        <h1><?php esc_html_e( 'Parcel greeting cards', 'parcel-greeting-cards-for-woocommerce' ); ?></h1>
        <p>
        <?php
        /* translators: 1: number of cards, 2: number of skipped orders. */
        echo esc_html( sprintf( __( 'Cards: %1$d · Orders skipped: %2$d', 'parcel-greeting-cards-for-woocommerce' ), count( $cards ), $skipped ) );
        ?>
        </p>
        <?php if ( $cards ) : ?>
        <p><?php echo esc_html( $four ? __( 'A4 · Four cards per sheet', 'parcel-greeting-cards-for-woocommerce' ) : __( 'A6 · One card per sheet', 'parcel-greeting-cards-for-woocommerce' ) ); ?></p>
        <p><?php esc_html_e( 'Print at 100% scale with browser headers and footers turned off.', 'parcel-greeting-cards-for-woocommerce' ); ?></p>
        <?php else : ?>
        <p><?php esc_html_e( 'None of the selected orders have a printable gift message.', 'parcel-greeting-cards-for-woocommerce' ); ?></p>
        <?php endif; ?>
    </div>
    <div class="controls-actions">
        <?php if ( $cards ) : ?>
            <button id="print-cards" type="button"><?php esc_html_e( 'Print / Save as PDF', 'parcel-greeting-cards-for-woocommerce' ); ?></button>
        <?php endif; ?>
        <a href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'Back to orders', 'parcel-greeting-cards-for-woocommerce' ); ?></a>
    </div>
</header>
<main class="<?php echo $four ? 'layout-a4' : 'layout-a6'; ?>">
<?php
// This template is included from print_batch(); its loop variables are local to that function.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
foreach ( array_chunk( $cards, $four ? 4 : 1 ) as $parcel_greeting_cards_sheet ) : ?>
    <section class="sheet">
    <?php foreach ( $parcel_greeting_cards_sheet as $parcel_greeting_cards_card ) : ?>
        <article class="card">
            <div class="card-rule" aria-hidden="true"></div>
            <h2><?php esc_html_e( 'A gift for you', 'parcel-greeting-cards-for-woocommerce' ); ?></h2>
            <p class="message"><?php echo esc_html( $parcel_greeting_cards_card['message'] ); ?></p>
            <footer>
            <?php
            /* translators: %s: WooCommerce order number. */
            echo esc_html( sprintf( __( 'Order %s', 'parcel-greeting-cards-for-woocommerce' ), $parcel_greeting_cards_card['order'] ) );
            ?>
            </footer>
        </article>
    <?php endforeach; ?>
    </section>
<?php endforeach;
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
</main>
</body>
</html>
