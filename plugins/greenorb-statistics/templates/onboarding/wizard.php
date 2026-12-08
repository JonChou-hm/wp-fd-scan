<?php
/**
 * Onboarding wizard — first-run setup.
 *
 * Standalone admin page (no plugin nav/header) so the user stays focused on
 * setup. Each step writes straight to the plugin's existing options.
 *
 * @var array $data steps, step_key, index, total, is_last, step_action,
 *                  step_nonce, form_action, back_url, skip_url, wc_active,
 *                  priv_exclude_staff, priv_retention, priv_dnt, staff_list,
 *                  retention_choices, email_enabled, email_frequency,
 *                  email_recipients, spike_enabled, aff_paths, aff_detected,
 *                  aff_detected_source, goals_available, affiliate_goal_exists,
 *                  geo_dbip_installed, geo_cf_detected, geo_default, geo_error,
 *                  dc_available, dc_checked, dc_db_installed, dc_error
 *                  (the affiliates step/keys appear only when an affiliate
 *                  plugin is detected or paths are already configured)
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$steps    = isset( $data['steps'] ) && is_array( $data['steps'] ) ? $data['steps'] : array();
$step_key = $data['step_key'] ?? 'welcome';
$index    = (int) ( $data['index'] ?? 1 );
$total    = (int) ( $data['total'] ?? count( $steps ) );
$is_last  = ! empty( $data['is_last'] );

// Inline tags permitted inside translatable copy.
$greenorb_ob_tags = array(
    'strong' => array(),
    'em'     => array(),
    'code'   => array(),
);
?>
<div class="wrap greenorb-ob-wrap">
    <div class="greenorb-ob">

        <header class="greenorb-ob-head">
            <span class="greenorb-ob-logo" aria-hidden="true">📊</span>
            <h1><?php esc_html_e( 'Welcome to GreenOrb Statistics', 'greenorb-statistics' ); ?></h1>
            <p class="greenorb-ob-tag"><?php esc_html_e( 'Just a few quick choices to get you started. You can change anything later in Settings.', 'greenorb-statistics' ); ?></p>
        </header>

        <!-- Progress -->
        <ol class="greenorb-ob-steps">
            <?php
            $i = 0;
            foreach ( $steps as $slug => $label ) :
                ++$i;
                $state = $i < $index ? 'done' : ( $i === $index ? 'current' : 'upcoming' );
                ?>
                <li class="greenorb-ob-step is-<?php echo esc_attr( $state ); ?>">
                    <span class="greenorb-ob-step-num"><?php echo 'done' === $state ? '&#10003;' : (int) $i; ?></span>
                    <span class="greenorb-ob-step-label"><?php echo esc_html( $label ); ?></span>
                </li>
            <?php endforeach; ?>
        </ol>

        <form class="greenorb-ob-card" method="post" action="<?php echo esc_url( $data['form_action'] ); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr( $data['step_action'] ); ?>" />
            <input type="hidden" name="step" value="<?php echo (int) $index; ?>" />
            <?php wp_nonce_field( $data['step_nonce'] ); ?>

            <div class="greenorb-ob-body">
                <?php
                switch ( $step_key ) :

                    case 'welcome': ?>
                        <h2><?php esc_html_e( 'Get started in under a minute', 'greenorb-statistics' ); ?></h2>
                        <p class="greenorb-ob-lede"><?php esc_html_e( 'GreenOrb Statistics keeps all your analytics inside your own WordPress site — no third-party tracking services and nothing sent to the cloud. This quick setup covers a few things:', 'greenorb-statistics' ); ?></p>
                        <ul class="greenorb-ob-list">
                            <li><?php echo wp_kses( __( '<strong>Privacy &amp; data</strong> — who to exclude from tracking, how long to keep data, and honouring browser privacy signals.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                            <?php if ( ! empty( $data['spike_available'] ) ) : ?>
                                <li><?php echo wp_kses( __( '<strong>Email reports</strong> — get a traffic summary in your inbox, and alerts when traffic spikes.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                            <?php else : ?>
                                <li><?php echo wp_kses( __( '<strong>Email reports</strong> — get a traffic summary in your inbox.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                            <?php endif; ?>
                            <?php if ( isset( $steps['affiliates'] ) ) : ?>
                                <li><?php echo wp_kses( __( '<strong>Affiliates</strong> — track clicks on your cloaked affiliate links (and turn them into a goal).', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                            <?php endif; ?>
                            <li><?php echo wp_kses( __( '<strong>Geography</strong> — optionally see which countries your visitors come from, and spot bots from data-centre networks.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                        </ul>
                        <p class="greenorb-ob-note"><?php echo wp_kses( __( 'Prefer to dive straight in? You can <em>Skip setup</em> at any time and configure everything later under <strong>Settings</strong>.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>
                        <?php break;

                    case 'privacy':
                        $staff_list = (string) ( $data['staff_list'] ?? '' );
                        $retention  = (int) ( $data['priv_retention'] ?? 365 );
                        $choices    = isset( $data['retention_choices'] ) && is_array( $data['retention_choices'] ) ? $data['retention_choices'] : array();
                        ?>
                        <h2><?php esc_html_e( 'Privacy & data', 'greenorb-statistics' ); ?></h2>
                        <p class="greenorb-ob-lede"><?php echo wp_kses( __( 'GreenOrb Statistics is privacy-first. <strong>Visitor IP addresses are never stored</strong> — they’re used only to look up a country, then discarded.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>

                        <?php if ( ! empty( $data['consent_bridge_missing'] ) ) :
                            $greenorb_ob_cmp = implode( ' / ', array_map( 'esc_html', (array) $data['consent_plugins'] ) ); ?>
                        <div class="greenorb-ob-warn">
                            <?php
                            printf(
                                /* translators: %s: names of the detected consent plugins. */
                                wp_kses( __( '🍪 <strong>%s is active, but consent decisions aren’t reaching this plugin.</strong> Consent plugins publish a visitor’s choice through the free <strong>WP Consent API</strong> plugin, which isn’t installed — so GreenOrb Statistics can’t tell who accepted and currently assumes consent. Two ways to fix it: install <strong>WP Consent API</strong> (Plugins → Add New — no configuration needed), <em>or</em> switch off the returning-visitor cookie under <strong>Settings → Privacy &amp; Data</strong>, after which GreenOrb Statistics sets no cookies at all and there is nothing for the banner to gate. You can finish setup now and sort it afterwards.', 'greenorb-statistics' ), $greenorb_ob_tags ),
                                $greenorb_ob_cmp // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped per item above
                            );
                            ?>
                        </div>
                        <?php endif; ?>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-check">
                                <input type="checkbox" name="greenorb_statistics_exclude_staff" value="1" <?php checked( ! empty( $data['priv_exclude_staff'] ) ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Don’t track logged-in staff', 'greenorb-statistics' ); ?></strong>
                                    <span class="greenorb-ob-help">
                                        <?php
                                        esc_html_e( 'Skip visits from your own team', 'greenorb-statistics' );
                                        echo $staff_list !== '' ? ' (' . esc_html( $staff_list ) . ')' : '';
                                        echo ' ';
                                        esc_html_e( 'so your activity doesn’t inflate the numbers. You can fine-tune which roles later in Settings.', 'greenorb-statistics' );
                                        ?>
                                    </span>
                                </span>
                            </label>
                        </div>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-field-label" for="greenorb-ob-retention"><strong><?php esc_html_e( 'Keep detailed data for', 'greenorb-statistics' ); ?></strong></label>
                            <select id="greenorb-ob-retention" name="greenorb_statistics_retention_days">
                                <?php
                                // Preserve a non-preset current value rather than silently changing it.
                                if ( ! isset( $choices[ $retention ] ) ) {
                                    printf(
                                        '<option value="%d" selected>%s</option>',
                                        (int) $retention,
                                        /* translators: %d: number of days. */
                                        esc_html( sprintf( _n( '%d day', '%d days', $retention, 'greenorb-statistics' ), $retention ) )
                                    );
                                }
                                foreach ( $choices as $val => $label ) {
                                    printf(
                                        '<option value="%d"%s>%s</option>',
                                        (int) $val,
                                        selected( $retention, (int) $val, false ),
                                        esc_html( $label )
                                    );
                                }
                                ?>
                            </select>
                            <span class="greenorb-ob-help"><?php echo wp_kses( __( 'Older raw records are pruned after this. <strong>Monthly totals are kept forever</strong>, so year-on-year comparisons always survive.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></span>
                        </div>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-check">
                                <input type="checkbox" name="greenorb_statistics_respect_dnt" value="1" <?php checked( ! empty( $data['priv_dnt'] ) ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Honour browser privacy signals', 'greenorb-statistics' ); ?></strong>
                                    <span class="greenorb-ob-help"><?php esc_html_e( 'Don’t track visitors whose browser sends a Do Not Track or Global Privacy Control signal.', 'greenorb-statistics' ); ?></span>
                                </span>
                            </label>
                        </div>
                        <?php break;

                    case 'email':
                        $em_enabled    = ! empty( $data['email_enabled'] );
                        $em_frequency  = (string) ( $data['email_frequency'] ?? 'weekly' );
                        $em_recipients = (string) ( $data['email_recipients'] ?? '' );
                        $em_spike      = ! empty( $data['spike_enabled'] );
                        ?>
                        <h2><?php esc_html_e( 'Stay informed by email', 'greenorb-statistics' ); ?></h2>
                        <p class="greenorb-ob-lede"><?php echo wp_kses( __( 'Get a plain-English traffic summary in your inbox — <strong>no need to log in</strong> to know how your site is doing. Sent from your own site; nothing goes through a third-party service.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-check">
                                <input type="checkbox" name="greenorb_statistics_email_enabled" value="1" <?php checked( $em_enabled ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Email me a traffic summary', 'greenorb-statistics' ); ?></strong>
                                    <span class="greenorb-ob-help"><?php esc_html_e( 'Views, visitors, top posts, referrers and devices for the period — with change vs the previous one.', 'greenorb-statistics' ); ?></span>
                                </span>
                            </label>
                        </div>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-field-label" for="greenorb-ob-email-freq"><strong><?php esc_html_e( 'How often', 'greenorb-statistics' ); ?></strong></label>
                            <select id="greenorb-ob-email-freq" name="greenorb_statistics_email_frequency">
                                <option value="weekly" <?php selected( 'weekly', $em_frequency ); ?>><?php esc_html_e( 'Weekly (recommended)', 'greenorb-statistics' ); ?></option>
                                <option value="monthly" <?php selected( 'monthly', $em_frequency ); ?>><?php esc_html_e( 'Monthly', 'greenorb-statistics' ); ?></option>
                                <option value="daily" <?php selected( 'daily', $em_frequency ); ?>><?php esc_html_e( 'Daily', 'greenorb-statistics' ); ?></option>
                                <option value="biweekly" <?php selected( 'biweekly', $em_frequency ); ?>><?php esc_html_e( 'Every two weeks', 'greenorb-statistics' ); ?></option>
                            </select>
                            <span class="greenorb-ob-help"><?php esc_html_e( 'Weekly reports arrive on Monday mornings. You can change the day and content later in Settings.', 'greenorb-statistics' ); ?></span>
                        </div>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-field-label" for="greenorb-ob-email-to"><strong><?php esc_html_e( 'Send to', 'greenorb-statistics' ); ?></strong></label>
                            <input type="text" id="greenorb-ob-email-to" name="greenorb_statistics_email_recipients" class="regular-text" value="<?php echo esc_attr( $em_recipients ); ?>" />
                            <span class="greenorb-ob-help"><?php esc_html_e( 'One address per line or comma-separated — everyone listed receives every report.', 'greenorb-statistics' ); ?></span>
                        </div>

                        <?php if ( ! empty( $data['spike_available'] ) ) : ?>
                            <div class="greenorb-ob-field">
                                <label class="greenorb-ob-check">
                                    <input type="checkbox" name="greenorb_statistics_spike_enabled" value="1" <?php checked( $em_spike ); ?> />
                                    <span>
                                        <strong><?php esc_html_e( 'Also alert me when traffic spikes', 'greenorb-statistics' ); ?></strong>
                                        <span class="greenorb-ob-help"><?php esc_html_e( 'A one-off email when a post suddenly takes off — so you catch the moment, not the aftermath.', 'greenorb-statistics' ); ?></span>
                                    </span>
                                </label>
                            </div>
                        <?php endif; ?>
                        <?php break;

                    case 'affiliates':
                        $aff_paths   = (string) ( $data['aff_paths'] ?? '' );
                        $detected    = ! empty( $data['aff_detected'] );
                        $src         = (string) ( $data['aff_detected_source'] ?? '' );
                        $goals_ok    = ! empty( $data['goals_available'] );
                        $goal_exists = ! empty( $data['affiliate_goal_exists'] );
                        ?>
                        <h2><?php esc_html_e( 'Affiliate link tracking', 'greenorb-statistics' ); ?></h2>
                        <p class="greenorb-ob-lede"><?php echo wp_kses( __( 'If you use cloaked affiliate links (e.g. <code>/recommends/…</code>), GreenOrb Statistics records every click as an event — and optionally as a conversion goal.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>

                        <?php if ( $detected && '' !== $src ) : ?>
                            <p class="greenorb-ob-detected">&#10003;
                                <?php
                                printf(
                                    /* translators: %s: name of the detected affiliate plugin (e.g. ThirstyAffiliates). */
                                    wp_kses( __( 'Detected <strong>%s</strong> — we’ve pre-filled its link path below. Adjust it if needed.', 'greenorb-statistics' ), $greenorb_ob_tags ),
                                    esc_html( $src )
                                );
                                ?>
                            </p>
                        <?php endif; ?>

                        <?php $prli_count = (int) ( $data['prli_count'] ?? 0 ); ?>
                        <?php if ( $prli_count > 0 ) : ?>
                            <p class="greenorb-ob-detected">&#10003;
                                <?php
                                printf(
                                    /* translators: %s: number of links in the Pretty Links plugin. */
                                    wp_kses( _n( 'Detected <strong>Pretty Links</strong> — clicks on your %s link are already tracked. You only need a path below for other cloaked links.', 'Detected <strong>Pretty Links</strong> — clicks on your %s links are already tracked. You only need a path below for other cloaked links.', $prli_count, 'greenorb-statistics' ), $greenorb_ob_tags ),
                                    esc_html( number_format_i18n( $prli_count ) )
                                );
                                ?>
                            </p>
                        <?php endif; ?>

                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-field-label" for="greenorb-ob-aff"><strong><?php esc_html_e( 'Affiliate link paths', 'greenorb-statistics' ); ?></strong></label>
                            <textarea id="greenorb-ob-aff" name="greenorb_statistics_affiliate_paths" rows="3" class="large-text code" placeholder="/recommends/"><?php echo esc_textarea( $aff_paths ); ?></textarea>
                            <span class="greenorb-ob-help"><?php esc_html_e( 'One path per line. Any outbound click whose URL starts with one of these is counted as an affiliate click. Leave blank if you don’t cloak affiliate links.', 'greenorb-statistics' ); ?></span>
                        </div>

                        <?php if ( $goals_ok ) : ?>
                            <div class="greenorb-ob-field">
                                <?php if ( $goal_exists ) : ?>
                                    <p class="greenorb-ob-detected">&#10003; <?php esc_html_e( 'You already have an affiliate-click goal — nothing to do here.', 'greenorb-statistics' ); ?></p>
                                <?php else : ?>
                                    <label class="greenorb-ob-check">
                                        <input type="checkbox" name="greenorb_statistics_create_affiliate_goal" value="1" checked />
                                        <span>
                                            <strong><?php esc_html_e( 'Create an affiliate-click conversion goal', 'greenorb-statistics' ); ?></strong>
                                            <span class="greenorb-ob-help"><?php esc_html_e( 'Adds a goal that counts every affiliate click as a conversion, so it shows up under Goals & Conversions. You can rename or remove it anytime.', 'greenorb-statistics' ); ?></span>
                                        </span>
                                    </label>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php break;

                    case 'geography':
                        $dbip_installed = ! empty( $data['geo_dbip_installed'] );
                        $cf_detected    = ! empty( $data['geo_cf_detected'] );
                        $sel            = (string) ( $data['geo_default'] ?? 'dbip' );
                        ?>
                        <h2><?php esc_html_e( 'Geography', 'greenorb-statistics' ); ?></h2>
                        <p class="greenorb-ob-lede"><?php echo wp_kses( __( 'Want to see which countries your visitors come from? Choose how GreenOrb Statistics resolves locations. <strong>IP addresses are still never stored</strong> — they’re only used for the lookup, then discarded.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>

                        <fieldset class="greenorb-ob-radios">
                            <label class="greenorb-ob-radio">
                                <input type="radio" name="greenorb_statistics_geo_choice" value="dbip" <?php checked( 'dbip' === $sel ); ?> />
                                <span>
                                    <strong>
                                        <?php esc_html_e( 'Use the free DB-IP Lite database', 'greenorb-statistics' ); ?>
                                        <?php if ( $dbip_installed ) : ?><span class="greenorb-ob-pill greenorb-ob-pill--ok"><?php esc_html_e( 'already installed', 'greenorb-statistics' ); ?></span><?php else : ?><?php esc_html_e( '(recommended)', 'greenorb-statistics' ); ?><?php endif; ?>
                                    </strong>
                                    <span class="greenorb-ob-help">
                                        <?php
                                        if ( $dbip_installed ) {
                                            esc_html_e( 'The database is already downloaded — country and city lookups are ready to go.', 'greenorb-statistics' );
                                        } else {
                                            esc_html_e( 'A one-time download (a few MB) from DB-IP via jsDelivr — no account or API key. Adds both country and city from a single consistent source. This may take a few seconds.', 'greenorb-statistics' );
                                        }
                                        ?>
                                    </span>
                                </span>
                            </label>

                            <label class="greenorb-ob-radio">
                                <input type="radio" name="greenorb_statistics_geo_choice" value="cloudflare" <?php checked( 'cloudflare' === $sel ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Use Cloudflare', 'greenorb-statistics' ); ?> <?php if ( $cf_detected ) : ?><span class="greenorb-ob-pill greenorb-ob-pill--ok"><?php esc_html_e( 'detected', 'greenorb-statistics' ); ?></span><?php endif; ?></strong>
                                    <span class="greenorb-ob-help">
                                        <?php
                                        esc_html_e( 'Uses Cloudflare’s country header automatically — no download, zero overhead. City-level data needs a Cloudflare Pro plan; for city on the free plan, choose DB-IP Lite above instead.', 'greenorb-statistics' );
                                        if ( $cf_detected ) {
                                            echo ' ';
                                            esc_html_e( 'Looks like you’re on Cloudflare already.', 'greenorb-statistics' );
                                        }
                                        ?>
                                    </span>
                                </span>
                            </label>

                            <label class="greenorb-ob-radio">
                                <input type="radio" name="greenorb_statistics_geo_choice" value="skip" <?php checked( 'skip' === $sel ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Skip for now', 'greenorb-statistics' ); ?></strong>
                                    <span class="greenorb-ob-help"><?php esc_html_e( 'Set it up later under Settings → Geography (you can also upload the database manually there).', 'greenorb-statistics' ); ?></span>
                                </span>
                            </label>
                        </fieldset>

                        <?php if ( ! empty( $data['dc_available'] ) ) : ?>
                        <div class="greenorb-ob-field">
                            <label class="greenorb-ob-check">
                                <input type="checkbox" name="greenorb_statistics_dc_enabled" value="1" <?php checked( ! empty( $data['dc_checked'] ) ); ?> />
                                <span>
                                    <strong><?php esc_html_e( 'Spot bots from data-centre networks', 'greenorb-statistics' ); ?> <?php esc_html_e( '(recommended)', 'greenorb-statistics' ); ?></strong>
                                    <span class="greenorb-ob-help">
                                        <?php
                                        esc_html_e( 'Visits from cloud and hosting companies (Tencent Cloud, Amazon, Google Cloud and similar) are almost always automated. They are marked as suspected bots so you can review them; nothing is left out of your statistics.', 'greenorb-statistics' );
                                        echo ' ';
                                        if ( ! empty( $data['dc_db_installed'] ) ) {
                                            esc_html_e( 'The network database is already downloaded.', 'greenorb-statistics' );
                                        } else {
                                            esc_html_e( 'Needs DB-IP’s free network database: a one-time 5 MB download from db-ip.com.', 'greenorb-statistics' );
                                        }
                                        ?>
                                    </span>
                                </span>
                            </label>
                        </div>
                        <?php endif; ?>
                        <?php break;

                    case 'done': ?>
                        <?php if ( ! empty( $data['dc_error'] ) ) : ?>
                            <div class="greenorb-ob-warn">
                                <?php
                                printf(
                                    /* translators: %s: error message returned by the download attempt. */
                                    wp_kses( __( 'The network database download didn’t finish, so the data-centre check is still off: %s You can retry under <strong>Settings → Bot Filtering</strong>.', 'greenorb-statistics' ), $greenorb_ob_tags ),
                                    esc_html( $data['dc_error'] )
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                        <?php if ( ! empty( $data['geo_error'] ) ) : ?>
                            <div class="greenorb-ob-warn">
                                <?php
                                printf(
                                    /* translators: %s: error message returned by the download attempt. */
                                    wp_kses( __( 'The DB-IP database download didn’t finish: %s You can retry (or upload it manually) under <strong>Settings → Geography</strong>.', 'greenorb-statistics' ), $greenorb_ob_tags ),
                                    esc_html( $data['geo_error'] )
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                        <div class="greenorb-ob-done">
                            <span class="greenorb-ob-done-icon" aria-hidden="true">&#9989;</span>
                            <h2><?php esc_html_e( 'You’re all set!', 'greenorb-statistics' ); ?></h2>
                            <p class="greenorb-ob-lede"><?php esc_html_e( 'Tracking is already running. Your reports will start filling in as visitors arrive.', 'greenorb-statistics' ); ?></p>
                            <ul class="greenorb-ob-list">
                                <li><?php echo wp_kses( __( 'Open the <strong>Overview</strong> for today’s views, visitors and live activity.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                                <li><?php echo wp_kses( __( 'Dive into <strong>Reports</strong> for traffic sources, content, devices and geography.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                                <?php if ( ! empty( $data['wc_active'] ) ) : ?>
                                    <li><?php echo wp_kses( __( 'Check <strong>WooCommerce</strong> for revenue, products and your sales funnel.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                                <?php endif; ?>
                                <li><?php echo wp_kses( __( 'Fine-tune anything under <strong>Settings</strong>.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></li>
                            </ul>
                            <p class="greenorb-ob-honest"><?php echo wp_kses( __( '🛡 <strong>One thing to expect:</strong> GreenOrb Statistics filters bots and automated traffic before counting, so your numbers may look <strong>lower</strong> than other analytics plugins show — sometimes noticeably. Lower doesn’t mean missing: it means those hits weren’t people. The Overview shows how much was filtered each week, and <strong>Settings → Bot Filtering</strong> lists exactly what was excluded and why.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>
                            <p class="greenorb-ob-note"><?php echo wp_kses( __( 'Selling with <strong>WooCommerce</strong>, tracking <strong>media plays</strong>, or using <strong>affiliate links</strong>? Those reports light up automatically as data arrives — and their options live under Settings.', 'greenorb-statistics' ), $greenorb_ob_tags ); ?></p>
                        </div>
                        <?php break;

                endswitch;
                ?>
            </div>

            <footer class="greenorb-ob-nav">
                <div class="greenorb-ob-nav-left">
                    <?php if ( ! empty( $data['back_url'] ) ) : ?>
                        <a class="button button-secondary" href="<?php echo esc_url( $data['back_url'] ); ?>">&larr; <?php esc_html_e( 'Back', 'greenorb-statistics' ); ?></a>
                    <?php endif; ?>
                </div>
                <div class="greenorb-ob-nav-right">
                    <?php if ( ! $is_last ) : ?>
                        <a class="greenorb-ob-skip" href="<?php echo esc_url( $data['skip_url'] ); ?>"><?php esc_html_e( 'Skip setup', 'greenorb-statistics' ); ?></a>
                        <button type="submit" name="goto" value="<?php echo (int) ( $index + 1 ); ?>" class="button button-primary button-hero"><?php esc_html_e( 'Continue', 'greenorb-statistics' ); ?> &rarr;</button>
                    <?php else : ?>
                        <button type="submit" name="goto" value="finish" class="button button-primary button-hero"><?php esc_html_e( 'Go to dashboard', 'greenorb-statistics' ); ?> &rarr;</button>
                    <?php endif; ?>
                </div>
            </footer>
        </form>

        <?php if ( ! $is_last ) : ?>
            <p class="greenorb-ob-foot">
                <?php
                /* translators: 1: current step number, 2: total number of steps. */
                printf( esc_html__( 'Step %1$d of %2$d', 'greenorb-statistics' ), (int) $index, (int) $total );
                ?>
            </p>
        <?php endif; ?>

    </div>
</div>
