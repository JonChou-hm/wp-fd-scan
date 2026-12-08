<?php
/**
 * XClick Live Chat settings page.
 */

namespace ChatXClick\LiveChat;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap chatx-settings">
    <header class="chatx-header">
        <img width="44" height="44" src="<?php echo esc_url( plugins_url( 'assets/chatx-logo.png', __FILE__ ) ); ?>" alt="">
        <div>
            <h1><?php esc_html_e( 'XClick Live Chat', 'xclick-live-chat' ); ?></h1>
            <p><?php esc_html_e( 'Live chat for your WordPress site', 'xclick-live-chat' ); ?></p>
        </div>
    </header>

    <?php settings_errors(); ?>

    <div class="chatx-layout">
        <section class="chatx-card" aria-labelledby="chatx-widget-title">
            <div class="chatx-card-heading">
                <h2 id="chatx-widget-title"><?php esc_html_e( 'Website widget', 'xclick-live-chat' ); ?></h2>
                <span class="chatx-status<?php echo $settings['enabled'] ? ' chatx-status-active' : ''; ?>"><?php echo esc_html( $status ); ?></span>
            </div>

            <form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
                <?php settings_fields( SETTINGS_GROUP ); ?>
                <label class="chatx-label" for="chatx-widget">
                    <?php esc_html_e( 'Widget key or installation code', 'xclick-live-chat' ); ?>
                </label>
                <textarea class="code large-text" id="chatx-widget" name="<?php echo esc_attr( OPTION_NAME ); ?>[widget]" rows="3" maxlength="4096" spellcheck="false" dir="ltr" aria-describedby="chatx-widget-help"><?php echo esc_textarea( $settings['widget'] ); ?></textarea>
                <p class="description" id="chatx-widget-help">
                    <?php esc_html_e( 'Paste the code from the Installation tab of your website channel. After saving, this field shows the widget key.', 'xclick-live-chat' ); ?>
                </p>

                <div class="chatx-toggle">
                    <label for="chatx-enabled">
                        <input id="chatx-enabled" name="<?php echo esc_attr( OPTION_NAME ); ?>[enabled]" type="checkbox" value="1" <?php checked( $settings['enabled'] ); ?>>
                        <?php esc_html_e( 'Show chat to visitors', 'xclick-live-chat' ); ?>
                    </label>
                </div>

                <div class="chatx-actions">
                    <?php submit_button( __( 'Save changes', 'xclick-live-chat' ), 'primary', 'submit', false ); ?>
                    <?php if ( $settings['enabled'] ) : ?>
                        <a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check on the site', 'xclick-live-chat' ); ?></a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="chatx-card chatx-guide" aria-labelledby="chatx-guide-title">
            <h2 id="chatx-guide-title"><?php esc_html_e( 'Connect a website channel', 'xclick-live-chat' ); ?></h2>
            <ol>
                <li><?php esc_html_e( 'Open your ChatX.click dashboard and select or create a website channel.', 'xclick-live-chat' ); ?></li>
                <li><?php esc_html_e( 'Copy the installation code, paste it here, then enable and save the widget.', 'xclick-live-chat' ); ?></li>
            </ol>
            <a class="button" href="https://chatx.click/control" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open ChatX.click dashboard', 'xclick-live-chat' ); ?></a>
            <a class="chatx-guide-link" href="https://chatx.click/knowledge-base/widget" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Widget setup guide', 'xclick-live-chat' ); ?></a>
        </section>
    </div>
</div>
