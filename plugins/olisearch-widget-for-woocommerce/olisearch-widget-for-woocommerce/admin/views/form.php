<?php
/**
 * Admin view: create / edit a search engine.
 *
 * Available variables:
 *  - $engine               : Olisearch_Engine  (new or existing)
 *  - $notice               : array|null
 *  - $available_languages  : array  [ iso => label ]
 *  - $available_currencies : array  [ iso => label ]
 *  - $available_roles      : array  [ slug => label ]
 *  - $available_image_sizes: array  [ size => label ]
 *  - $attribute_groups     : array  [ id => name ]
 *  - $meta_keys            : string[]
 *  - $excluded_products    : array  [ ['id','name','sku'], ... ]
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$is_edit = $engine->id > 0;
if ( $is_edit ) {
    /* translators: %s: search engine name */
    $form_title = sprintf( __( 'Edit engine: %s', 'olisearch-widget-for-woocommerce' ), $engine->name );
} else {
    $form_title = __( 'New search engine', 'olisearch-widget-for-woocommerce' );
}

$selected_features   = $engine->features_select   ? array_map( 'trim', explode( ',', $engine->features_select ) )   : [];
$selected_attributes = $engine->attributes_select ? array_map( 'trim', explode( ',', $engine->attributes_select ) ) : [];
?>
<div class="wrap olisearch-wrap">

    <div class="olisearch-header">
        <h1 class="olisearch-title">
            <span class="olisearch-logo">🔍</span> OlisearchWidget
        </h1>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=olisearch-widget' ) ); ?>" class="page-title-action">
            ← <?php esc_html_e( 'Back to list', 'olisearch-widget-for-woocommerce' ); ?>
        </a>
    </div>

    <?php if ( $notice ) : ?>
        <div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
            <p><?php echo esc_html( $notice['message'] ); ?></p>
        </div>
    <?php endif; ?>

    <h2><?php echo esc_html( $form_title ); ?></h2>

    <form method="post"
          action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
          class="olisearch-form">

        <?php wp_nonce_field( Olisearch_Admin::NONCE_ACTION, Olisearch_Admin::NONCE_FIELD ); ?>
        <input type="hidden" name="action"    value="olisearch_save">
        <input type="hidden" name="engine_id" value="<?php echo (int) $engine->id; ?>">

        <!-- ================================================================
             SECTION 1: BASIC INFORMATION
        ================================================================= -->
        <div class="olisearch-section">
            <h3><?php esc_html_e( 'Basic information', 'olisearch-widget-for-woocommerce' ); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="name"><?php esc_html_e( 'Engine name', 'olisearch-widget-for-woocommerce' ); ?> *</label></th>
                    <td>
                        <input type="text" id="name" name="name" class="regular-text"
                               value="<?php echo esc_attr( $engine->name ); ?>" required>
                        <p class="description"><?php esc_html_e( 'Identifying name for this search engine.', 'olisearch-widget-for-woocommerce' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- ================================================================
             SECTION 2: API CONNECTION
        ================================================================= -->
        <div class="olisearch-section">
            <h3><?php esc_html_e( 'API connection', 'olisearch-widget-for-woocommerce' ); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="url"><?php esc_html_e( 'API URL', 'olisearch-widget-for-woocommerce' ); ?></label></th>
                    <td>
                        <input type="url" id="url" name="url" class="regular-text"
                               value="<?php echo esc_attr( $engine->url ); ?>">
                    </td>
                </tr>
                <tr>
                    <th><label for="clientid"><?php esc_html_e( 'Client ID', 'olisearch-widget-for-woocommerce' ); ?></label></th>
                    <td>
                        <input type="text" id="clientid" name="clientid" class="regular-text"
                               value="<?php echo esc_attr( $engine->clientid ); ?>">
                    </td>
                </tr>
            </table>
        </div>

        <!-- ================================================================
             SECTION 3: ACTIVATION CONDITIONS
        ================================================================= -->
        <div class="olisearch-section">
            <h3><?php esc_html_e( 'Activation conditions', 'olisearch-widget-for-woocommerce' ); ?></h3>
            <p class="description" style="margin-bottom:12px;">
                <?php esc_html_e( 'This engine activates when the visitor matches the selected language, currency and role.', 'olisearch-widget-for-woocommerce' ); ?>
            </p>
            <table class="form-table">
                <tr>
                    <th><label for="iso_lang"><?php esc_html_e( 'Language', 'olisearch-widget-for-woocommerce' ); ?> *</label></th>
                    <td>
                        <select id="iso_lang" name="iso_lang" required>
                            <?php foreach ( $available_languages as $iso => $label ) : ?>
                                <option value="<?php echo esc_attr( $iso ); ?>"
                                    <?php selected( $engine->iso_lang, $iso ); ?>>
                                    <?php echo esc_html( strtoupper( $iso ) . ' – ' . $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="currency"><?php esc_html_e( 'Currency', 'olisearch-widget-for-woocommerce' ); ?> *</label></th>
                    <td>
                        <select id="currency" name="currency" required>
                            <?php foreach ( $available_currencies as $iso => $label ) : ?>
                                <option value="<?php echo esc_attr( $iso ); ?>"
                                    <?php selected( $engine->currency, $iso ); ?>>
                                    <?php echo esc_html( $iso . ' – ' . $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="user_role"><?php esc_html_e( 'User role', 'olisearch-widget-for-woocommerce' ); ?></label></th>
                    <td>
                        <select id="user_role" name="user_role">
                            <?php foreach ( $available_roles as $slug => $label ) : ?>
                                <option value="<?php echo esc_attr( $slug ); ?>"
                                    <?php selected( $engine->user_role, $slug ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( 'Leave "All users" to apply it to any visitor.', 'olisearch-widget-for-woocommerce' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- ================================================================
             SECTION 4: PRODUCT FEED SETTINGS
        ================================================================= -->
        <div class="olisearch-section">
            <h3><?php esc_html_e( 'Product feed settings', 'olisearch-widget-for-woocommerce' ); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="image_size"><?php esc_html_e( 'Image size', 'olisearch-widget-for-woocommerce' ); ?></label></th>
                    <td>
                        <select id="image_size" name="image_size">
                            <?php foreach ( $available_image_sizes as $size => $label ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>"
                                    <?php selected( $engine->image_size, $size ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Prices', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="show_prices" value="1"
                                <?php checked( $engine->show_prices ); ?>>
                            <?php esc_html_e( 'Send prices in the feed', 'olisearch-widget-for-woocommerce' ); ?>
                        </label><br>
                        <label>
                            <input type="checkbox" name="prices_use_tax" value="1"
                                <?php checked( $engine->prices_use_tax ); ?>>
                            <?php esc_html_e( 'Include tax in prices', 'olisearch-widget-for-woocommerce' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Stock', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="showStock" value="1"
                                <?php checked( $engine->showStock ); ?>>
                            <?php esc_html_e( 'Send stock in the feed', 'olisearch-widget-for-woocommerce' ); ?>
                        </label>
                    </td>
                </tr>

                <!-- Attributes -->
                <tr>
                    <th><?php esc_html_e( 'WooCommerce attributes', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="attributes_on" name="attributes_on" value="1"
                                <?php checked( $engine->attributes_on ); ?>>
                            <?php esc_html_e( 'Include attributes in the feed', 'olisearch-widget-for-woocommerce' ); ?>
                        </label>
                        <?php if ( ! empty( $attribute_groups ) ) : ?>
                            <div id="attributes_select_wrap" style="margin-top:8px; <?php echo $engine->attributes_on ? '' : 'display:none;'; ?>">
                                <p class="description"><?php esc_html_e( 'Select the groups to include (empty = all):', 'olisearch-widget-for-woocommerce' ); ?></p>
                                <select name="attributes_select[]" multiple size="6" style="width:100%;max-width:400px;">
                                    <?php foreach ( $attribute_groups as $gid => $gname ) : ?>
                                        <option value="<?php echo (int) $gid; ?>"
                                            <?php echo in_array( (string) $gid, $selected_attributes ) ? 'selected' : ''; ?>>
                                            <?php echo esc_html( $gname ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Features / meta keys -->
                <tr>
                    <th><?php esc_html_e( 'Custom fields (features)', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="features_on" name="features_on" value="1"
                                <?php checked( $engine->features_on ); ?>>
                            <?php esc_html_e( 'Include custom fields in the feed', 'olisearch-widget-for-woocommerce' ); ?>
                        </label>
                        <?php if ( ! empty( $meta_keys ) ) : ?>
                            <div id="features_select_wrap" style="margin-top:8px; <?php echo $engine->features_on ? '' : 'display:none;'; ?>">
                                <p class="description"><?php esc_html_e( 'Select the meta fields to include (empty = all):', 'olisearch-widget-for-woocommerce' ); ?></p>
                                <select name="features_select[]" multiple size="6" style="width:100%;max-width:400px;">
                                    <?php foreach ( $meta_keys as $key ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>"
                                            <?php echo in_array( $key, $selected_features ) ? 'selected' : ''; ?>>
                                            <?php echo esc_html( $key ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>

        <!-- ================================================================
             SECTION 5: APPEARANCE (managed in the OliSearch panel)
        ================================================================= -->
        <div class="olisearch-section">
            <h3><?php esc_html_e( 'Appearance', 'olisearch-widget-for-woocommerce' ); ?></h3>
            <div class="notice notice-info inline">
                <p>
                    <?php esc_html_e( 'The search selector, colour, logo and what the search shows are set in the OliSearch panel, under Apariencia, and apply to every shop that uses the engine.', 'olisearch-widget-for-woocommerce' ); ?>
                    <a href="https://panel.olisearch.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the OliSearch panel', 'olisearch-widget-for-woocommerce' ); ?></a>
                </p>
            </div>
        </div>

        <!-- ================================================================
             SAVE BUTTON
        ================================================================= -->
        <p class="submit">
            <button type="submit" class="button button-primary button-large">
                <?php esc_html_e( 'Save search engine', 'olisearch-widget-for-woocommerce' ); ?>
            </button>
        </p>

    </form>

    <!-- ================================================================
         SECTION 6: EXCLUDED PRODUCTS (only when the engine already exists)
    ================================================================= -->
    <?php if ( $is_edit ) : ?>
    <div class="olisearch-section" style="margin-top:30px;">
        <h3><?php esc_html_e( 'Products excluded from the feed', 'olisearch-widget-for-woocommerce' ); ?></h3>
        <p class="description"><?php esc_html_e( 'Products added here will not appear in this engine\'s product feed.', 'olisearch-widget-for-woocommerce' ); ?></p>

        <!-- Product search -->
        <div class="olisearch-product-search">
            <input type="text" id="olisearch-product-query"
                   placeholder="<?php esc_attr_e( 'Search product by name or SKU…', 'olisearch-widget-for-woocommerce' ); ?>"
                   class="regular-text">
            <div id="olisearch-product-results" class="olisearch-autocomplete" style="display:none;"></div>
        </div>

        <form method="post"
              action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              id="olisearch-exclude-form">
            <?php wp_nonce_field( Olisearch_Admin::NONCE_ACTION, Olisearch_Admin::NONCE_FIELD ); ?>
            <input type="hidden" name="action"     value="olisearch_exclude_product">
            <input type="hidden" name="engine_id"  value="<?php echo (int) $engine->id; ?>">
            <input type="hidden" name="product_id" id="olisearch-exclude-product-id" value="0">
            <button type="submit" class="button" id="olisearch-exclude-btn" disabled>
                <?php esc_html_e( 'Exclude selected product', 'olisearch-widget-for-woocommerce' ); ?>
            </button>
        </form>

        <!-- Excluded products table -->
        <?php if ( ! empty( $excluded_products ) ) : ?>
        <table class="wp-list-table widefat striped olisearch-excluded-table" style="margin-top:16px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'ID', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th><?php esc_html_e( 'Name', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th><?php esc_html_e( 'SKU', 'olisearch-widget-for-woocommerce' ); ?></th>
                    <th><?php esc_html_e( 'Action', 'olisearch-widget-for-woocommerce' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $excluded_products as $ep ) : ?>
                <tr>
                    <td><?php echo (int) $ep['id']; ?></td>
                    <td><?php echo esc_html( $ep['name'] ); ?></td>
                    <td><?php echo esc_html( $ep['sku'] ); ?></td>
                    <td>
                        <form method="post"
                              action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                              style="display:inline;">
                            <?php wp_nonce_field( Olisearch_Admin::NONCE_ACTION, Olisearch_Admin::NONCE_FIELD ); ?>
                            <input type="hidden" name="action"     value="olisearch_include_product">
                            <input type="hidden" name="engine_id"  value="<?php echo (int) $engine->id; ?>">
                            <input type="hidden" name="product_id" value="<?php echo (int) $ep['id']; ?>">
                            <button type="submit" class="button button-small button-link-delete">
                                <?php esc_html_e( 'Include', 'olisearch-widget-for-woocommerce' ); ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else : ?>
            <p><?php esc_html_e( 'No excluded products.', 'olisearch-widget-for-woocommerce' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Feed URL info -->
    <?php $feed_url = $engine->get_feed_url(); ?>
    <?php if ( $feed_url ) : ?>
    <div class="olisearch-section olisearch-feed-info">
        <h3><?php esc_html_e( 'Product feed URL', 'olisearch-widget-for-woocommerce' ); ?></h3>
        <p class="description">
            <?php esc_html_e( 'This tokenized URL exposes your product catalogue to the Olisearch indexer. Keep it private and paste it into your Olisearch panel.', 'olisearch-widget-for-woocommerce' ); ?>
        </p>
        <p>
            <code id="olisearch-feed-url"><?php echo esc_html( $feed_url ); ?></code>
            <button type="button" class="button button-small" id="olisearch-copy-feed-url">
                <?php esc_html_e( 'Copy', 'olisearch-widget-for-woocommerce' ); ?>
            </button>
        </p>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div>

