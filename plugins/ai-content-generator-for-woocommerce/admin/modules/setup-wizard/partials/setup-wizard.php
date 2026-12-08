<?php
/**
 * Setup wizard screen.
 *
 * Each provider card is rendered with the markup for every state it can be
 * in (not_installed, inactive, needs_key, connected); the card's data-state
 * attribute picks which one shows, and setup-wizard.js moves it along.
 *
 * @var array $wtofe_setup  Passed in from WTOFE_Setup_Wizard::render_page().
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$wtofe_settings_finish_url = WTOFE_Setup_Wizard::get_finish_url( $wtofe_setup['settings_url'] );

/**
 * Logo, or the provider's initial when the provider plugin (which ships the logo) isn't installed yet.
 */
$wtofe_render_logo = function( $logo_url, $name ) {
    echo '<span class="wtofe-setup-provider__logo" aria-hidden="true">';
    if ( $logo_url ) {
        echo '<img src="' . esc_url( $logo_url ) . '" alt="">';
    } else {
        echo esc_html( mb_substr( $name, 0, 1 ) );
    }
    echo '</span>';
};

/**
 * Card header: logo, name, what the plugin uses it for, and the status badge.
 */
$wtofe_render_head = function( $logo_url, $name, $use ) use ( $wtofe_render_logo ) {
    ?>
    <div class="wtofe-setup-provider__head">
        <?php $wtofe_render_logo( $logo_url, $name ); ?>
        <div class="wtofe-setup-provider__info">
            <span class="wtofe-setup-provider__name"><?php echo esc_html( $name ); ?></span>
            <span class="wtofe-setup-provider__use"><?php echo esc_html( $use ); ?></span>
        </div>
        <span class="wtofe-setup-badge wtofe-setup-badge--connected"><?php esc_html_e( 'Connected', 'ai-content-generator-for-woocommerce' ); ?></span>
        <span class="wtofe-setup-badge wtofe-setup-badge--idle"><?php esc_html_e( 'Not connected', 'ai-content-generator-for-woocommerce' ); ?></span>
    </div>
    <?php
};

/**
 * Key entry row shared by the connector cards and the custom-key card.
 */
$wtofe_render_key_form = function( $id, $name, $keys_url, $action ) {
    $input_id = 'wtofe-setup-key-' . $id;
    ?>
    <label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>">
        <?php
        /* translators: %s: provider name, e.g. OpenAI */
        echo esc_html( sprintf( __( '%s API key', 'ai-content-generator-for-woocommerce' ), $name ) );
        ?>
    </label>
    <div class="wtofe-setup-provider__keyrow">
        <input type="password"
            id="<?php echo esc_attr( $input_id ); ?>"
            class="wtofe-setup-provider__key-input"
            autocomplete="off"
            spellcheck="false"
            placeholder="<?php
            /* translators: %s: provider name, e.g. OpenAI */
            echo esc_attr( sprintf( __( 'Paste your %s API key', 'ai-content-generator-for-woocommerce' ), $name ) );
            ?>">
        <button type="button" class="button button-primary" data-wtofe-action="<?php echo esc_attr( $action ); ?>">
            <?php esc_html_e( 'Connect', 'ai-content-generator-for-woocommerce' ); ?>
        </button>
        <button type="button" class="button-link wtofe-setup-provider__cancel" data-wtofe-action="cancel-replace">
            <?php esc_html_e( 'Cancel', 'ai-content-generator-for-woocommerce' ); ?>
        </button>
    </div>
    <?php if ( $keys_url ) : ?>
        <p class="wtofe-setup-provider__help">
            <a href="<?php echo esc_url( $keys_url ); ?>" target="_blank" rel="noopener noreferrer">
                <?php
                /* translators: %s: provider name, e.g. OpenAI */
                echo esc_html( sprintf( __( 'Get an API key from %s', 'ai-content-generator-for-woocommerce' ), $name ) );
                ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ai-content-generator-for-woocommerce' ); ?></span><span aria-hidden="true"> &#8599;</span>
            </a>
        </p>
    <?php endif; ?>
    <?php
};

/**
 * "Connected · ••••abcd  Replace key" row.
 */
$wtofe_render_connected = function( $masked_key ) {
    ?>
    <p class="wtofe-setup-provider__connected">
        <span class="wtofe-setup-provider__masked"><?php echo esc_html( $masked_key ); ?></span>
        <button type="button" class="button-link" data-wtofe-action="replace"><?php esc_html_e( 'Replace key', 'ai-content-generator-for-woocommerce' ); ?></button>
    </p>
    <?php
};

/**
 * The plugin's own OpenAI key — the only option before WordPress 7.0, and an
 * alternative to the connectors after it.
 */
$wtofe_render_custom_key_card = function() use ( $wtofe_setup, $wtofe_render_head, $wtofe_render_key_form, $wtofe_render_connected ) {
    $custom = $wtofe_setup['custom_key'];
    ?>
    <div class="wtofe-setup-provider"
        data-provider="custom"
        data-name="OpenAI"
        data-state="<?php echo esc_attr( $custom['connected'] ? 'connected' : 'needs_key' ); ?>">
        <?php
        $wtofe_render_head(
            $wtofe_setup['providers']['openai']['logo_url'] ?? '',
            __( 'OpenAI API key', 'ai-content-generator-for-woocommerce' ),
            __( 'Descriptions, titles, tags and product images', 'ai-content-generator-for-woocommerce' )
        );
        ?>
        <div class="wtofe-setup-provider__body" data-for="needs_key">
            <?php $wtofe_render_key_form( 'custom', 'OpenAI', 'https://platform.openai.com/api-keys', 'connect-custom' ); ?>
        </div>
        <div class="wtofe-setup-provider__body" data-for="connected">
            <?php $wtofe_render_connected( $custom['masked_key'] ); ?>
        </div>
        <p class="wtofe-setup-provider__msg" role="alert" hidden></p>
    </div>
    <?php
};
?>
<div class="wrap wtofe-setup" data-step="1">

    <div class="wtofe-setup__header">
        <h1 class="wtofe-setup__title"><?php esc_html_e( 'AI Content Generator setup', 'ai-content-generator-for-woocommerce' ); ?></h1>
        <a class="wtofe-setup__skip" href="<?php echo esc_url( $wtofe_settings_finish_url ); ?>"><?php esc_html_e( 'Skip setup', 'ai-content-generator-for-woocommerce' ); ?></a>
    </div>

    <ol class="wtofe-setup__steps">
        <li data-step="1"><span class="wtofe-setup__step-num">1</span><?php esc_html_e( 'Welcome', 'ai-content-generator-for-woocommerce' ); ?></li>
        <li data-step="2"><span class="wtofe-setup__step-num">2</span><?php esc_html_e( 'Connect a provider', 'ai-content-generator-for-woocommerce' ); ?></li>
        <li data-step="3"><span class="wtofe-setup__step-num">3</span><?php esc_html_e( 'Test and finish', 'ai-content-generator-for-woocommerce' ); ?></li>
    </ol>

    <!-- Step 1: Welcome -->
    <section class="wtofe-setup__panel" data-step="1" aria-labelledby="wtofe-setup-h-1">
        <h2 id="wtofe-setup-h-1" tabindex="-1"><?php esc_html_e( 'Write product content with AI', 'ai-content-generator-for-woocommerce' ); ?></h2>
        <p class="wtofe-setup__lead">
            <?php esc_html_e( 'Generate product content from the product editor or in bulk from the Products list. First, connect the AI provider that will do the writing. It takes a couple of minutes.', 'ai-content-generator-for-woocommerce' ); ?>
        </p>

        <ul class="wtofe-setup__features">
            <li>
                <span class="dashicons dashicons-edit-page" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Product copy', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <span><?php esc_html_e( 'Names, descriptions, short descriptions, tags and brands.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </li>
            <li>
                <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Product images', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <span><?php esc_html_e( 'Featured and gallery images.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </li>
            <li>
                <span class="dashicons dashicons-store" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Store tools', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <span><?php esc_html_e( 'Review summaries, SEO meta and a chatbot.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </li>
        </ul>

        <div class="wtofe-setup__note">
            <strong><?php esc_html_e( 'What you need', 'ai-content-generator-for-woocommerce' ); ?></strong>
            <p><?php esc_html_e( 'An API key from OpenAI, Google or Anthropic. The provider bills you directly for what you generate.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <div class="wtofe-setup__actions">
            <span></span>
            <button type="button" class="button button-primary button-hero" data-wtofe-goto="2"><?php esc_html_e( 'Connect a provider', 'ai-content-generator-for-woocommerce' ); ?></button>
        </div>
    </section>

    <!-- Step 2: Connect -->
    <section class="wtofe-setup__panel" data-step="2" aria-labelledby="wtofe-setup-h-2" hidden>
        <h2 id="wtofe-setup-h-2" tabindex="-1"><?php esc_html_e( 'Connect an AI provider', 'ai-content-generator-for-woocommerce' ); ?></h2>

        <?php if ( $wtofe_setup['connectors_available'] && $wtofe_setup['providers'] ) : ?>
            <p class="wtofe-setup__lead">
                <?php
                echo wp_kses_post( sprintf(
                    /* translators: %s: link to Settings > Connectors */
                    __( 'Connect at least one. Each key is checked with the provider before it\'s saved to %s, where other AI plugins on this site can use it too.', 'ai-content-generator-for-woocommerce' ),
                    '<a href="' . esc_url( $wtofe_setup['connectors_url'] ) . '">' . esc_html__( 'Settings → Connectors', 'ai-content-generator-for-woocommerce' ) . '</a>'
                ) );
                ?>
            </p>

            <div class="wtofe-setup__providers">
                <?php foreach ( $wtofe_setup['providers'] as $wtofe_provider ) :
                    /* translators: %s: provider name, e.g. OpenAI */
                    $wtofe_plugin_name = sprintf( __( 'AI Provider for %s', 'ai-content-generator-for-woocommerce' ), $wtofe_provider['name'] );
                    ?>
                    <div class="wtofe-setup-provider"
                        data-provider="<?php echo esc_attr( $wtofe_provider['id'] ); ?>"
                        data-name="<?php echo esc_attr( $wtofe_provider['name'] ); ?>"
                        data-state="<?php echo esc_attr( $wtofe_provider['state'] ); ?>"
                        data-setting="<?php echo esc_attr( $wtofe_provider['setting'] ); ?>"
                        data-slug="<?php echo esc_attr( $wtofe_provider['slug'] ); ?>"
                        data-plugin="<?php echo esc_attr( $wtofe_provider['plugin'] ); ?>">

                        <?php $wtofe_render_head( $wtofe_provider['logo_url'], $wtofe_provider['name'], $wtofe_provider['use'] ); ?>

                        <div class="wtofe-setup-provider__body" data-for="not_installed">
                            <?php if ( $wtofe_setup['can_install'] && $wtofe_setup['can_activate'] ) : ?>
                                <p>
                                    <?php
                                    /* translators: %s: plugin name, e.g. AI Provider for OpenAI */
                                    echo wp_kses_post( sprintf( __( 'Needs the free %s plugin from WordPress.org.', 'ai-content-generator-for-woocommerce' ), '<strong>' . esc_html( $wtofe_plugin_name ) . '</strong>' ) );
                                    ?>
                                </p>
                                <button type="button" class="button button-secondary" data-wtofe-action="install"><?php esc_html_e( 'Install and activate', 'ai-content-generator-for-woocommerce' ); ?></button>
                            <?php else : ?>
                                <p>
                                    <?php
                                    /* translators: %s: plugin name, e.g. AI Provider for OpenAI */
                                    echo wp_kses_post( sprintf( __( 'Ask a site administrator to install the %s plugin.', 'ai-content-generator-for-woocommerce' ), '<strong>' . esc_html( $wtofe_plugin_name ) . '</strong>' ) );
                                    ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="wtofe-setup-provider__body" data-for="inactive">
                            <?php if ( $wtofe_setup['can_activate'] ) : ?>
                                <p>
                                    <?php
                                    /* translators: %s: plugin name, e.g. AI Provider for OpenAI */
                                    echo wp_kses_post( sprintf( __( 'The %s plugin is installed but not active.', 'ai-content-generator-for-woocommerce' ), '<strong>' . esc_html( $wtofe_plugin_name ) . '</strong>' ) );
                                    ?>
                                </p>
                                <button type="button" class="button button-secondary" data-wtofe-action="activate"><?php esc_html_e( 'Activate', 'ai-content-generator-for-woocommerce' ); ?></button>
                            <?php else : ?>
                                <p>
                                    <?php
                                    /* translators: %s: plugin name, e.g. AI Provider for OpenAI */
                                    echo wp_kses_post( sprintf( __( 'Ask a site administrator to activate the %s plugin.', 'ai-content-generator-for-woocommerce' ), '<strong>' . esc_html( $wtofe_plugin_name ) . '</strong>' ) );
                                    ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="wtofe-setup-provider__body" data-for="needs_key">
                            <?php if ( $wtofe_setup['can_manage_keys'] ) : ?>
                                <?php $wtofe_render_key_form( $wtofe_provider['id'], $wtofe_provider['name'], $wtofe_provider['keys_url'], 'connect' ); ?>
                            <?php else : ?>
                                <p>
                                    <?php
                                    /* translators: %s: provider name, e.g. OpenAI */
                                    echo esc_html( sprintf( __( 'Ask a site administrator to add a %s API key in Settings → Connectors.', 'ai-content-generator-for-woocommerce' ), $wtofe_provider['name'] ) );
                                    ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="wtofe-setup-provider__body" data-for="connected">
                            <?php $wtofe_render_connected( $wtofe_provider['masked_key'] ); ?>
                        </div>

                        <p class="wtofe-setup-provider__msg" role="alert" hidden></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <details class="wtofe-setup__alt" <?php echo $wtofe_setup['custom_key']['connected'] ? 'open' : ''; ?>>
                <summary><?php esc_html_e( 'Use your own OpenAI API key instead', 'ai-content-generator-for-woocommerce' ); ?></summary>
                <p class="description">
                    <?php esc_html_e( 'The plugin calls OpenAI directly with this key instead of going through Settings → Connectors. Only this plugin uses it, and it takes priority over any connector.', 'ai-content-generator-for-woocommerce' ); ?>
                </p>
                <?php $wtofe_render_custom_key_card(); ?>
            </details>
        <?php else : ?>
            <p class="wtofe-setup__lead">
                <?php esc_html_e( 'Add your OpenAI API key. It\'s checked with OpenAI before it\'s saved. On WordPress 7.0 and later you can also connect Google or Anthropic through Settings → Connectors.', 'ai-content-generator-for-woocommerce' ); ?>
            </p>
            <div class="wtofe-setup__providers">
                <?php $wtofe_render_custom_key_card(); ?>
            </div>
        <?php endif; ?>

        <div class="wtofe-setup__actions">
            <button type="button" class="button button-link" data-wtofe-goto="1"><?php esc_html_e( 'Back', 'ai-content-generator-for-woocommerce' ); ?></button>
            <span class="wtofe-setup__actions-end">
                <span class="wtofe-setup__hint" id="wtofe-setup-continue-hint"><?php esc_html_e( 'Connect a provider to continue.', 'ai-content-generator-for-woocommerce' ); ?></span>
                <button type="button" class="button button-primary" id="wtofe-setup-continue" data-wtofe-goto="3" aria-describedby="wtofe-setup-continue-hint"><?php esc_html_e( 'Continue', 'ai-content-generator-for-woocommerce' ); ?></button>
            </span>
        </div>
    </section>

    <!-- Step 3: Test and finish -->
    <section class="wtofe-setup__panel" data-step="3" aria-labelledby="wtofe-setup-h-3" hidden>
        <h2 id="wtofe-setup-h-3" tabindex="-1"><?php esc_html_e( 'Test your connection', 'ai-content-generator-for-woocommerce' ); ?></h2>
        <p class="wtofe-setup__lead">
            <?php esc_html_e( 'Run a quick test to catch billing or quota problems now, not halfway through editing a product. It sends one tiny request to each model the plugin will use.', 'ai-content-generator-for-woocommerce' ); ?>
        </p>

        <div class="wtofe-setup__test">
            <button type="button" id="wtofe-test-connection" class="button button-secondary wtofe-ripple-btn">
                <span class="wtofe-btn-label"><?php esc_html_e( 'Test connection', 'ai-content-generator-for-woocommerce' ); ?></span>
            </button>
            <ul id="wtofe-connection-results" class="wtofe-conn-results" aria-live="polite" hidden></ul>
        </div>

        <h3 class="wtofe-setup__subhead"><?php esc_html_e( 'Where to go next', 'ai-content-generator-for-woocommerce' ); ?></h3>
        <div class="wtofe-setup__next">
            <a class="wtofe-setup__tile" href="<?php echo esc_url( WTOFE_Setup_Wizard::get_finish_url( $wtofe_setup['products_url'] ) ); ?>">
                <span class="dashicons dashicons-products" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Generate for your products', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <span><?php esc_html_e( 'Open a product and use the AI buttons, or select several products and use the AI bulk actions.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </a>
            <a class="wtofe-setup__tile" href="<?php echo esc_url( $wtofe_settings_finish_url ); ?>">
                <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Choose models', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <span><?php esc_html_e( 'Pick the model for each feature, and set up the chatbot, review summaries and SEO meta.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </a>
            <a class="wtofe-setup__tile" href="<?php echo esc_url( $wtofe_setup['guide_url'] ); ?>" target="_blank" rel="noopener noreferrer">
                <span class="dashicons dashicons-book" aria-hidden="true"></span>
                <strong><?php esc_html_e( 'Read the user guide', 'ai-content-generator-for-woocommerce' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ai-content-generator-for-woocommerce' ); ?></span></strong>
                <span><?php esc_html_e( 'Every feature, step by step.', 'ai-content-generator-for-woocommerce' ); ?></span>
            </a>
        </div>

        <div class="wtofe-setup__actions">
            <button type="button" class="button button-link" data-wtofe-goto="2"><?php esc_html_e( 'Back', 'ai-content-generator-for-woocommerce' ); ?></button>
            <a class="button button-primary" href="<?php echo esc_url( $wtofe_settings_finish_url ); ?>"><?php esc_html_e( 'Finish setup', 'ai-content-generator-for-woocommerce' ); ?></a>
        </div>
    </section>
</div>
