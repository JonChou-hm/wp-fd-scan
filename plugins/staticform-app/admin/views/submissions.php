<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view file included in method scope, not global.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$auth             = new StaticForm_API_Key_Auth();
$is_authenticated = $auth->is_authenticated();

// $stats and $form_configs are passed from render_submissions_page()
$per_form    = $stats['per_form']    ?? [];
$has_error   = ( ( $stats['unread'] ?? null ) === null || ( $stats['spam_total'] ?? null ) === null );
?>

<div class="wrap">
    <h1><?php esc_html_e( 'Submissions', 'staticform-app' ); ?></h1>

    <?php if ( ! $is_authenticated ) : ?>
        <div class="notice notice-warning inline" style="margin-top:16px;">
            <p>
                <?php
                printf(
                    wp_kses(
                        /* translators: %s is the URL to the StaticForm settings page */
                        __( 'StaticForm is not connected. <a href="%s">Go to Settings</a> to connect your API key.', 'staticform-app' ),
                        [ 'a' => [ 'href' => [] ] ]
                    ),
                    esc_url( admin_url( 'admin.php?page=staticform-settings' ) )
                );
                ?>
            </p>
        </div>

    <?php elseif ( ! empty( $stats['refresh_pending'] ) && empty( $per_form ) ) : ?>
        <div class="notice notice-info inline"><p><?php esc_html_e( 'Submission counts are being refreshed in the background. Reload this page shortly.', 'staticform-app' ); ?></p></div>

    <?php elseif ( empty( $per_form ) ) : ?>
        <div class="notice notice-info inline" style="margin-top:16px;">
            <p>
                <?php
                printf(
                    wp_kses(
                        /* translators: %s is the URL to the StaticForm forms page */
                        __( 'No StaticForm forms detected on this site yet. <a href="%s">Go to Forms</a> to add a shortcode form, or embed a form using the Gutenberg block or Elementor widget.', 'staticform-app' ),
                        [ 'a' => [ 'href' => [] ] ]
                    ),
                    esc_url( admin_url( 'admin.php?page=staticform-forms' ) )
                );
                ?>
            </p>
        </div>

    <?php else : ?>

        <?php if ( $has_error ) : ?>
            <div class="notice notice-warning inline" style="margin-top:16px;">
                <p><?php esc_html_e( 'Submission counts could not be loaded. Make sure your API key has the User.Submissions.GetCounts permission. Keys created with the WordPress template include it.', 'staticform-app' ); ?></p>
            </div>
        <?php endif; ?>

        <table class="widefat fixed" style="margin-top:16px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Form', 'staticform-app' ); ?></th>
                    <th style="width:110px;"><?php esc_html_e( 'Total', 'staticform-app' ); ?></th>
                    <th style="width:110px;"><?php esc_html_e( 'Unread', 'staticform-app' ); ?></th>
                    <th style="width:110px;"><?php esc_html_e( 'Spam', 'staticform-app' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Build a map of sf_form_id → shortcode config name for quick lookup.
                $shortcode_ids = [];
                foreach ( $form_configs as $config ) {
                    $sf_id = $config['sf_form_id'] ?? '';
                    if ( $sf_id ) {
                        $shortcode_ids[ $sf_id ] = $config;
                    }
                }

                foreach ( $per_form as $sf_id => $row ) :
                    $config  = $shortcode_ids[ $sf_id ] ?? null;
                    $name    = $config ? $config['name'] : '';
                    $sf_name = $config ? ( $config['sf_form_name'] ?? '' ) : '';
                    $total   = $row['inbox_total'] !== null ? $row['inbox_total'] : '...';
                    $unread  = $row['unread']      !== null ? $row['unread']      : '...';
                    $spam    = $row['spam_total']  !== null ? $row['spam_total']  : '...';
                ?>
                <tr>
                    <td>
                        <?php if ( $name ) : ?>
                            <strong><?php echo esc_html( $name ); ?></strong>
                            <?php if ( $sf_name && $sf_name !== $name ) : ?>
                                <br><span class="description"><?php echo esc_html( $sf_name ); ?></span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span class="description" title="<?php echo esc_attr( $sf_id ); ?>">
                                <?php esc_html_e( 'Block / widget', 'staticform-app' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html( $total ); ?></td>
                    <td>
                        <?php if ( is_int( $unread ) && $unread > 0 ) : ?>
                            <strong><?php echo esc_html( $unread ); ?></strong>
                        <?php else : ?>
                            <?php echo esc_html( $unread ); ?>
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html( $spam ); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php
            $total_all  = $stats['inbox_total'] !== null ? $stats['inbox_total'] : '...';
            $unread_all = $stats['unread']      !== null ? $stats['unread']      : '...';
            $spam_all   = $stats['spam_total']  !== null ? $stats['spam_total']  : '...';
            ?>
            <tfoot>
                <tr>
                    <th><?php esc_html_e( 'Total', 'staticform-app' ); ?></th>
                    <th><?php echo esc_html( $total_all ); ?></th>
                    <th><?php echo esc_html( $unread_all ); ?></th>
                    <th><?php echo esc_html( $spam_all ); ?></th>
                </tr>
            </tfoot>
        </table>

        <p style="margin-top:16px;">
            <a href="https://app.staticform.app/submissions" target="_blank" class="button button-primary">
                <?php esc_html_e( 'Open in StaticForm', 'staticform-app' ); ?>
            </a>
        </p>

        <p class="description" style="margin-top:8px;">
            <?php esc_html_e( 'Counts include forms embedded via shortcode, Gutenberg block, and Elementor widget.', 'staticform-app' ); ?>
        </p>

    <?php endif; ?>
</div>
