<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view file included in method scope, not global.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$auth             = new StaticForm_API_Key_Auth();
$is_authenticated = $auth->is_authenticated();
$user_email       = $auth->get_user_email();
?>

<div class="wrap">
    <h1><?php esc_html_e( 'StaticForm', 'staticform-app' ); ?></h1>

    <div class="staticform-settings">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Status', 'staticform-app' ); ?></th>
                <td>
                    <?php if ( $is_authenticated ) : ?>
                        <span class="staticform-status connected">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <?php esc_html_e( 'Connected', 'staticform-app' ); ?>
                        </span>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s is the user's email address */
                                esc_html__( 'Connected as: %s', 'staticform-app' ),
                                '<strong>' . esc_html( $user_email ) . '</strong>'
                            );
                            ?>
                        </p>
                    <?php else : ?>
                        <span class="staticform-status disconnected">
                            <span class="dashicons dashicons-warning"></span>
                            <?php esc_html_e( 'Not connected', 'staticform-app' ); ?>
                        </span>
                    <?php endif; ?>
                </td>
            </tr>

            <?php if ( ! $is_authenticated ) : ?>
            <tr>
                <th scope="row"><?php esc_html_e( 'API Key', 'staticform-app' ); ?></th>
                <td>
                    <p class="description">
                        <?php
                        printf(
                            wp_kses(
                                /* translators: %s is the URL to create a WordPress API key in StaticForm */
                                __( '<a href="%s" target="_blank">Create an API key</a> in your StaticForm account. Use the <strong>WordPress</strong> template to pre-select the required permissions automatically.', 'staticform-app' ),
                                [ 'a' => [ 'href' => [], 'target' => [] ], 'strong' => [] ]
                            ),
                            'https://app.staticform.app/settings?tab=api-keys&create=wordpress'
                        );
                        ?>
                    </p>
                    <ul style="margin-top:6px;margin-left:1.2em;list-style:disc;">
                        <li><code>User.Account.Get</code></li>
                        <li><code>User.Forms.ListMy</code></li>
                        <li><code>User.Forms.GetById</code></li>
                        <li><code>User.Forms.Submit</code></li>
                        <li><code>User.Submissions.GetCounts</code></li>
                    </ul>
                    <input type="password"
                           id="staticform-api-key"
                           class="regular-text"
                           style="margin-top:10px;"
                           placeholder="sf_live_..."
                           autocomplete="off">
                </td>
            </tr>
            <?php endif; ?>

            <?php if ( $is_authenticated ) : ?>
            <tr>
                <th scope="row"><?php esc_html_e( 'Next steps', 'staticform-app' ); ?></th>
                <td>
                    <ol style="margin:0;padding-left:1.2em;line-height:2.2;">
                        <li><?php
                            printf(
                                wp_kses(
                                    /* translators: %s is the URL to the StaticForm dashboard */
                                    __( '<a href="%s" target="_blank">Create or manage your forms</a> in the StaticForm dashboard.', 'staticform-app' ),
                                    [ 'a' => [ 'href' => [], 'target' => [] ] ]
                                ),
                                'https://app.staticform.app'
                            );
                        ?></li>
                        <li><?php
                            printf(
                                wp_kses(
                                    __( 'Embed a form on any page using one of these options:', 'staticform-app' ),
                                    []
                                )
                            );
                        ?>
                        <ul style="margin:.4em 0 0 1.2em;list-style:disc;line-height:2;">
                            <li><?php
                                printf(
                                    wp_kses(
                                        /* translators: %s is the URL to the StaticForm Forms admin page */
                                        __( '<strong>Shortcode</strong> — go to <a href="%s">StaticForm › Forms</a>, create a form configuration, and paste the shortcode <code>[staticform-app id="..."]</code> anywhere on your site.', 'staticform-app' ),
                                        [ 'strong' => [], 'a' => [ 'href' => [] ], 'code' => [] ]
                                    ),
                                    esc_url( admin_url( 'admin.php?page=staticform-forms' ) )
                                );
                            ?></li>
                            <li><?php
                                printf(
                                    wp_kses(
                                        /* translators: %s is the URL to create a new WordPress page */
                                        __( '<strong>Gutenberg block</strong> — <a href="%s">edit any page</a> and add the <strong>StaticForm</strong> block from the block inserter.', 'staticform-app' ),
                                        [ 'strong' => [], 'a' => [ 'href' => [] ] ]
                                    ),
                                    esc_url( admin_url( 'post-new.php?post_type=page' ) )
                                );
                            ?></li>
                            <li><?php esc_html_e( 'Elementor widget — open any page in Elementor and drag the StaticForm widget from the widget panel.', 'staticform-app' ); ?></li>
                        </ul>
                        </li>
                    </ol>
                    <p class="description" style="margin-top:10px;">
                        <?php esc_html_e( 'Use the shortcode option when you need to embed a form in a sidebar, theme template, WooCommerce page, or anywhere outside a page builder.', 'staticform-app' ); ?>
                    </p>
                </td>
            </tr>
            <?php endif; ?>


            <tr>
                <th scope="row"><?php esc_html_e( 'Actions', 'staticform-app' ); ?></th>
                <td>
                    <?php if ( $is_authenticated ) : ?>
                        <button type="button" class="button button-secondary" id="staticform-disconnect">
                            <?php esc_html_e( 'Disconnect', 'staticform-app' ); ?>
                        </button>
                    <?php else : ?>
                        <button type="button" class="button button-primary" id="staticform-connect">
                            <?php esc_html_e( 'Connect', 'staticform-app' ); ?>
                        </button>
                        <p class="description">
                            <?php
                            printf(
                                wp_kses(
                                    /* translators: %s is the URL to the StaticForm signup page */
                                    __( 'Don\'t have an account? <a href="%s" target="_blank">Sign up for free</a>', 'staticform-app' ),
                                    [ 'a' => [ 'href' => [], 'target' => [] ] ]
                                ),
                                'https://staticform.app'
                            );
                            ?>
                        </p>
                    <?php endif; ?>
                    <div id="staticform-message" style="margin-top:8px;"></div>
                </td>
            </tr>
        </table>
    </div>
</div>
