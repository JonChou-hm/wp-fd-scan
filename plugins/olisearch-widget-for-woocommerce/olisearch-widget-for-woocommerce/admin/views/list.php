<?php
/**
 * Admin view: list of search engines.
 *
 * Available variables:
 *  - $engines  : Olisearch_Engine[]
 *  - $notice   : array|null  ['type' => 'success|error', 'message' => '...']
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$new_url = admin_url( 'admin.php?page=olisearch-widget-new' );
?>
<div class="wrap olisearch-wrap">

    <div class="olisearch-header">
        <h1 class="olisearch-title">
            <span class="olisearch-logo">🔍</span> OlisearchWidget
            <a href="<?php echo esc_url( $new_url ); ?>" class="page-title-action">
                <?php esc_html_e( '+ Add engine', 'olisearch-widget-for-woocommerce' ); ?>
            </a>
        </h1>
    </div>

    <?php if ( $notice ) : ?>
        <div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
            <p><?php echo esc_html( $notice['message'] ); ?></p>
        </div>
    <?php endif; ?>

    <?php
    $olisearch_connected = false;
    foreach ( $engines as $olisearch_engine ) {
        if ( $olisearch_engine->clientid !== '' ) {
            $olisearch_connected = true;
            break;
        }
    }
    ?>
    <div class="olisearch-section olisearch-connect">
        <h3>
            <?php
            echo esc_html( $olisearch_connected
                ? __( 'Connected to OliSearch', 'olisearch-widget-for-woocommerce' )
                : __( 'Connect your shop to OliSearch', 'olisearch-widget-for-woocommerce' ) );
            ?>
        </h3>
        <p>
            <?php
            echo esc_html( $olisearch_connected
                ? __( 'Have you added a language or a currency? Connect again to create the missing search engines. The existing ones are kept.', 'olisearch-widget-for-woocommerce' )
                : __( 'Log in or create your OliSearch account and the search engines of every language and currency of your shop will be created and configured automatically.', 'olisearch-widget-for-woocommerce' ) );
            ?>
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( Olisearch_Admin::NONCE_ACTION, Olisearch_Admin::NONCE_FIELD ); ?>
            <input type="hidden" name="action" value="olisearch_connect">
            <details style="margin-bottom:10px;">
                <summary><?php esc_html_e( 'Advanced', 'olisearch-widget-for-woocommerce' ); ?></summary>
                <p>
                    <label for="olisearch_panel_url"><?php esc_html_e( 'OliSearch panel URL', 'olisearch-widget-for-woocommerce' ); ?></label><br>
                    <input type="url" id="olisearch_panel_url" name="panel_url" class="regular-text"
                           value="<?php echo esc_attr( Olisearch_Connect::panel_url() ); ?>">
                </p>
            </details>
            <button type="submit" class="button button-primary">
                <?php
                echo esc_html( $olisearch_connected
                    ? __( 'Connect again', 'olisearch-widget-for-woocommerce' )
                    : __( 'Connect to OliSearch', 'olisearch-widget-for-woocommerce' ) );
                ?>
            </button>
        </form>
    </div>

    <?php if ( empty( $engines ) ) : ?>
        <div class="olisearch-empty">
            <p><?php esc_html_e( 'No search engines configured.', 'olisearch-widget-for-woocommerce' ); ?></p>
            <a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary">
                <?php esc_html_e( 'Create the first one', 'olisearch-widget-for-woocommerce' ); ?>
            </a>
        </div>
    <?php else : ?>

        <table class="wp-list-table widefat fixed striped olisearch-table">
            <thead>
                <tr>
                    <th scope="col" style="width:40px;">#</th>
                    <th scope="col"><?php esc_html_e( 'Name', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Language', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Currency', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'User role', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Client ID', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Feed URL', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Actions', 'olisearch-widget-for-woocommerce' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $engines as $engine ) : ?>
                    <?php
                    $edit_url = admin_url( 'admin.php?page=olisearch-widget-new&id=' . $engine->id );
                    $feed_url = $engine->get_feed_url();
                    ?>
                    <tr>
                        <td><?php echo (int) $engine->id; ?></td>
                        <td>
                            <strong>
                                <a href="<?php echo esc_url( $edit_url ); ?>">
                                    <?php echo esc_html( $engine->name ); ?>
                                </a>
                            </strong>
                        </td>
                        <td><?php echo esc_html( strtoupper( $engine->iso_lang ) ); ?></td>
                        <td><?php echo esc_html( $engine->currency ); ?></td>
                        <td><?php echo esc_html( $engine->user_role ?: __( 'All', 'olisearch-widget-for-woocommerce' ) ); ?></td>
                        <td><code><?php echo esc_html( $engine->clientid ); ?></code></td>
                        <td>
                            <?php if ( $feed_url ) : ?>
                                <a href="<?php echo esc_url( $feed_url ); ?>" target="_blank" rel="noopener">
                                    <?php esc_html_e( 'View feed', 'olisearch-widget-for-woocommerce' ); ?> ↗
                                </a>
                            <?php else : ?>
                                &mdash;
                            <?php endif; ?>
                        </td>
                        <td class="olisearch-actions">
                            <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">
                                <?php esc_html_e( 'Edit', 'olisearch-widget-for-woocommerce' ); ?>
                            </a>
                            <form method="post"
                                  action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                                  class="olisearch-delete-form"
                                  style="display:inline;">
                                <?php wp_nonce_field( Olisearch_Admin::NONCE_ACTION, Olisearch_Admin::NONCE_FIELD ); ?>
                                <input type="hidden" name="action"    value="olisearch_delete">
                                <input type="hidden" name="engine_id" value="<?php echo (int) $engine->id; ?>">
                                <button type="submit" class="button button-small button-link-delete olisearch-btn-delete">
                                    <?php esc_html_e( 'Delete', 'olisearch-widget-for-woocommerce' ); ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php endif; ?>

</div>
