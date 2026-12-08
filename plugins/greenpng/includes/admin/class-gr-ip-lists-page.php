<?php
/**
 * IP Lists page: the hosting-network and crawler lists — which public
 * sources feed them, what happens to each kind of crawler, which
 * hosting categories count, the owner's own ranges, and a lookup tool.
 * Every write is a nonce-checked POST that redirects back (PRG) and
 * leaves one audit row; the only outbound requests are the refresh
 * job the owner starts here or schedules weekly.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Asn_Db;
use GreenPNG\Core\Gr_Geoip;
use GreenPNG\Core\Gr_Ip_Catalog;
use GreenPNG\Core\Gr_Ip_Lists;
use GreenPNG\Core\Gr_Ip_Lists_Refresh;
use GreenPNG\Core\Gr_Ip_Sources;
use GreenPNG\Security\Gr_Ip_Policy_Manager;
use GreenPNG\Storage\Gr_Audit_Repository;

/**
 * Admin surface of the IP lists.
 */
final class Gr_Ip_Lists_Page {

    /** Menu slug. */
    public const SLUG = 'greenpng-iplists';

    /** Nonce action shared by every form on the page. */
    public const NONCE_ACTION = 'greenpng-iplists';

    /** Nonce field name. */
    public const NONCE_FIELD = '_greenpng_iplists_nonce';

    /** POST field naming the arm. */
    public const ACTION_FIELD = 'greenpng_iplists_action';

    /** Arms. */
    public const ACTION_REFRESH       = 'refresh';
    public const ACTION_SAVE_SOURCES  = 'save_sources';
    public const ACTION_SAVE_CRAWLERS = 'save_crawlers';
    public const ACTION_SAVE_HOSTING  = 'save_hosting';
    public const ACTION_ADD_CUSTOM    = 'add_custom';
    public const ACTION_IMPORT_CUSTOM = 'import_custom';
    public const ACTION_DELETE_CUSTOM = 'delete_custom';
    private const ACTIONS             = array(
        self::ACTION_REFRESH,
        self::ACTION_SAVE_SOURCES,
        self::ACTION_SAVE_CRAWLERS,
        self::ACTION_SAVE_HOSTING,
        self::ACTION_ADD_CUSTOM,
        self::ACTION_IMPORT_CUSTOM,
        self::ACTION_DELETE_CUSTOM,
    );

    /** Per-crawler select value meaning "use the category's action". */
    private const INHERIT = 'inherit';

    /** Import text ceiling, so one paste cannot exhaust the request. */
    private const IMPORT_MAX_BYTES = 262144;

    /**
     * Registers the write arm; the menu entry lives in Gr_Admin_Menu.
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'admin_init', array( self::class, 'handle_actions' ) );
    }

    /**
     * The gated write arms: capability and nonce both required.
     *
     * @return void
     */
    public static function handle_actions(): void {
        if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD ) ) {
            return;
        }

        $action = isset( $_POST[ self::ACTION_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::ACTION_FIELD ] ) ) : '';
        if ( ! in_array( $action, self::ACTIONS, true ) ) {
            return;
        }

        $before = Gr_Ip_Lists::settings();
        $tab    = 'sources';
        $flag   = 'saved';

        switch ( $action ) {
            case self::ACTION_REFRESH:
                $flag = Gr_Ip_Lists_Refresh::enqueue() ? 'queued' : 'pending';
                self::audit( 'update_requested', array( 'queued' => 'no' ), array( 'queued' => 'queued' === $flag ? 'yes' : 'already_pending' ) );
                break;

            case self::ACTION_SAVE_SOURCES:
                $enabled  = self::posted_list( 'greenpng_sources' );
                $disabled = array_values( array_diff( array_keys( Gr_Ip_Sources::all() ), $enabled ) );
                $weekly   = isset( $_POST['greenpng_weekly'] ) ? 1 : 0;
                $full_asn = isset( $_POST['greenpng_full_asn'] ) ? 1 : 0;
                Gr_Ip_Lists::save_settings(
                    array(
                        'disabled_sources' => $disabled,
                        'weekly'           => $weekly,
                        'full_asn'         => $full_asn,
                    )
                );
                Gr_Ip_Lists_Refresh::set_weekly( $weekly );
                self::audit(
                    'save',
                    array(
                        'disabled_sources' => implode( ',', $before['disabled_sources'] ),
                        'weekly'           => $before['weekly'],
                        'full_asn'         => $before['full_asn'],
                    ),
                    array(
                        'disabled_sources' => implode( ',', $disabled ),
                        'weekly'           => $weekly,
                        'full_asn'         => $full_asn,
                    )
                );
                break;

            case self::ACTION_SAVE_CRAWLERS:
                $tab = 'crawlers';
                self::save_crawlers( $before );
                break;

            case self::ACTION_SAVE_HOSTING:
                $tab        = 'hosting';
                $categories = array_values( array_intersect( array_keys( Gr_Ip_Catalog::hosting_categories() ), self::posted_list( 'greenpng_hosting_categories' ) ) );
                Gr_Ip_Lists::save_settings( array( 'hosting_categories' => $categories ) );
                self::audit( 'save', array( 'hosting_categories' => implode( ',', $before['hosting_categories'] ) ), array( 'hosting_categories' => implode( ',', $categories ) ) );
                break;

            case self::ACTION_ADD_CUSTOM:
            case self::ACTION_IMPORT_CUSTOM:
                $tab    = 'custom';
                $rows   = self::ACTION_ADD_CUSTOM === $action ? self::posted_custom_rows() : self::posted_import_rows();
                $result = Gr_Ip_Lists::add_custom( $rows );
                $flag   = 'added-' . $result['added'] . '-' . $result['skipped'];
                self::audit( 'create', array(), $result );
                break;

            case self::ACTION_DELETE_CUSTOM:
                $tab     = 'custom';
                $removed = Gr_Ip_Lists::remove_custom( self::posted_list( 'greenpng_custom_keys' ) );
                $flag    = 'removed-' . $removed;
                self::audit( 'delete', array(), array( 'removed' => $removed ) );
                break;
        }

        wp_safe_redirect( self::url( $tab, array( 'greenpng_result' => $flag ) ) );
    }

    /**
     * Stores the per-category and per-crawler actions.
     *
     * @param array<string, mixed> $before Settings before the save.
     * @return void
     */
    private static function save_crawlers( array $before ): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $raw_categories = isset( $_POST['greenpng_category_action'] ) && is_array( $_POST['greenpng_category_action'] ) ? map_deep( wp_unslash( $_POST['greenpng_category_action'] ), 'sanitize_key' ) : array();
        $raw_bots       = isset( $_POST['greenpng_bot_action'] ) && is_array( $_POST['greenpng_bot_action'] ) ? map_deep( wp_unslash( $_POST['greenpng_bot_action'] ), 'sanitize_key' ) : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $categories = array();
        foreach ( array_keys( Gr_Ip_Catalog::crawler_categories() ) as $category ) {
            $chosen = (string) ( $raw_categories[ $category ] ?? '' );
            if ( Gr_Ip_Catalog::is_action( $chosen ) ) {
                $categories[ $category ] = $chosen;
            }
        }

        $known = array_keys( Gr_Ip_Catalog::bots() );
        foreach ( array_keys( Gr_Ip_Lists::agents()['agents'] ) as $name ) {
            $known[] = Gr_Ip_Lists::agent_id( $name );
        }

        $bots = array();
        foreach ( $raw_bots as $key => $chosen ) {
            $bot = str_replace( 'agent_', 'agent:', (string) $key );
            if ( in_array( $bot, $known, true ) && Gr_Ip_Catalog::is_action( (string) $chosen ) ) {
                $bots[ $bot ] = (string) $chosen;
            }
        }

        Gr_Ip_Lists::save_settings(
            array(
                'category_actions' => $categories,
                'bot_actions'      => $bots,
            )
        );
        self::audit(
            'save',
            array(
                'category_actions' => (array) $before['category_actions'],
                'bot_actions'      => (array) $before['bot_actions'],
            ),
            array(
                'category_actions' => $categories,
                'bot_actions'      => $bots,
            )
        );
    }

    /**
     * Renders the page.
     *
     * @return void
     */
    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- tab and PRG result words from this page's own links, read-only display.
        $tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'sources';
        $result = isset( $_GET['greenpng_result'] ) ? sanitize_key( wp_unslash( $_GET['greenpng_result'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $tabs = array(
            'sources'  => __( 'Sources & updates', 'greenpng' ),
            'crawlers' => __( 'Crawlers', 'greenpng' ),
            'hosting'  => __( 'Hosting networks', 'greenpng' ),
            'custom'   => __( 'Custom ranges', 'greenpng' ),
            'lookup'   => __( 'Lookup', 'greenpng' ),
        );
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'sources';
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'IP Lists', 'greenpng' ); ?></h1>
            <p><?php echo esc_html__( 'Which hosting network an address belongs to and which crawler a request really comes from. Lists are stored on this site and every lookup runs locally; a refresh downloads the public sources only when you click or turn on the weekly schedule.', 'greenpng' ); ?></p>

            <?php self::render_notice( $result ); ?>

            <nav class="nav-tab-wrapper">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>

            <?php
            switch ( $tab ) {
                case 'crawlers':
                    self::render_crawlers();
                    break;
                case 'hosting':
                    self::render_hosting();
                    break;
                case 'custom':
                    self::render_custom();
                    break;
                case 'lookup':
                    self::render_lookup();
                    break;
                default:
                    self::render_sources();
            }
            ?>
        </div>
        <?php
    }

    /**
     * Result notice of the previous write.
     *
     * @param string $result Result word.
     * @return void
     */
    private static function render_notice( string $result ): void {
        if ( '' === $result ) {
            return;
        }

        $class = 'notice-success';
        if ( 'queued' === $result ) {
            $text = __( 'Update queued. It runs in the background within a minute or two; reload this page to see the new counts.', 'greenpng' );
        } elseif ( 'pending' === $result ) {
            $class = 'notice-warning';
            $text  = __( 'An update is already queued.', 'greenpng' );
        } elseif ( 1 === preg_match( '/^added-(\d+)-(\d+)$/', $result, $m ) ) {
            /* translators: 1: ranges added, 2: lines skipped. */
            $text = sprintf( __( '%1$d ranges added, %2$d skipped (invalid, duplicate, unknown crawler, or over the limit).', 'greenpng' ), (int) $m[1], (int) $m[2] );
        } elseif ( 1 === preg_match( '/^removed-(\d+)$/', $result, $m ) ) {
            /* translators: %d: ranges removed. */
            $text = sprintf( __( '%d ranges removed.', 'greenpng' ), (int) $m[1] );
        } else {
            $text = __( 'Settings saved.', 'greenpng' );
        }
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible"><p><?php echo esc_html( $text ); ?></p></div>
        <?php
    }

    /**
     * Sources tab: per-source toggles, counts, last result, and the
     * update controls.
     *
     * @return void
     */
    private static function render_sources(): void {
        $settings = Gr_Ip_Lists::settings();
        $status   = get_option( Gr_Ip_Lists::OPTION_STATUS, array() );
        $status   = is_array( $status ) ? $status : array();
        $tables   = array(
            Gr_Ip_Sources::TABLE_HOSTING  => Gr_Ip_Lists::table_status( Gr_Ip_Sources::TABLE_HOSTING ),
            Gr_Ip_Sources::TABLE_CRAWLERS => Gr_Ip_Lists::table_status( Gr_Ip_Sources::TABLE_CRAWLERS ),
        );
        $agents   = Gr_Ip_Lists::agents();
        $pending  = false !== get_transient( Gr_Ip_Lists_Refresh::PENDING );
        $kinds    = array(
            'override' => __( 'Updated on this site', 'greenpng' ),
            'bundled'  => __( 'Bundled with the plugin', 'greenpng' ),
            'none'     => __( 'Not available', 'greenpng' ),
        );
        ?>
        <h2><?php echo esc_html__( 'Current lists', 'greenpng' ); ?></h2>
        <table class="widefat striped" style="max-width:760px;">
            <thead><tr>
                <th><?php echo esc_html__( 'List', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Copy in use', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Data date', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'IPv4 ranges', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'IPv6 ranges', 'greenpng' ); ?></th>
            </tr></thead>
            <tbody>
                <tr>
                    <td><?php echo esc_html__( 'Hosting networks', 'greenpng' ); ?></td>
                    <td><?php echo esc_html( $kinds[ $tables['hosting']['kind'] ] ?? $tables['hosting']['kind'] ); ?></td>
                    <td><?php echo esc_html( $tables['hosting']['built'] ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( $tables['hosting']['v4'] ) ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( $tables['hosting']['v6'] ) ); ?></td>
                </tr>
                <tr>
                    <td><?php echo esc_html__( 'Crawler IP ranges', 'greenpng' ); ?></td>
                    <td><?php echo esc_html( $kinds[ $tables['crawlers']['kind'] ] ?? $tables['crawlers']['kind'] ); ?></td>
                    <td><?php echo esc_html( $tables['crawlers']['built'] ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( $tables['crawlers']['v4'] ) ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( $tables['crawlers']['v6'] ) ); ?></td>
                </tr>
                <tr>
                    <td><?php echo esc_html__( 'AI crawler names', 'greenpng' ); ?></td>
                    <td><?php echo esc_html( $kinds[ $agents['kind'] ] ?? $agents['kind'] ); ?></td>
                    <td><?php echo esc_html( $agents['built'] ); ?></td>
                    <td colspan="2">
                        <?php
                        /* translators: %d: number of AI crawler names. */
                        echo esc_html( sprintf( __( '%d names', 'greenpng' ), count( $agents['agents'] ) ) );
                        ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <h2><?php echo esc_html__( 'Sources', 'greenpng' ); ?></h2>
            <p><?php echo esc_html__( 'Unchecked sources are ignored at lookup time and skipped by the next update. Official lists win over network-number (ASN) matches where both cover an address.', 'greenpng' ); ?></p>
            <table class="widefat striped">
                <thead><tr>
                    <th style="width:2em;"></th>
                    <th><?php echo esc_html__( 'Source', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Feeds', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Ranges in use', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Last update', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Downloads from', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ( Gr_Ip_Sources::all() as $id => $source ) : ?>
                        <?php
                        $row   = is_array( $status[ $id ] ?? null ) ? $status[ $id ] : array();
                        $count = Gr_Ip_Sources::AGENTS_SOURCE === $id ? count( $agents['agents'] ) : (int) ( $tables[ $source['table'] ]['sources'][ $id ] ?? 0 );
                        $hosts = array_values( array_unique( array_map( 'wp_parse_url', $source['urls'], array_fill( 0, count( $source['urls'] ), PHP_URL_HOST ) ) ) );
                        ?>
                        <tr>
                            <td><input type="checkbox" name="greenpng_sources[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( ! in_array( $id, $settings['disabled_sources'], true ) ); ?> /></td>
                            <td>
                                <a href="<?php echo esc_url( $source['docs'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $source['name'] ); ?></a>
                                <?php if ( '' !== $source['license'] ) : ?>
                                    <br /><span class="description"><?php echo esc_html( $source['license'] ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( self::table_label( $source['table'] ) ); ?></td>
                            <td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
                            <td>
                                <?php
                                if ( array() === $row ) {
                                    echo esc_html( '—' );
                                } else {
                                    echo esc_html( ( 'ok' === ( $row['result'] ?? '' ) ? __( 'OK', 'greenpng' ) : __( 'Failed, kept previous ranges', 'greenpng' ) ) . ' · ' . wp_date( 'Y-m-d H:i', (int) ( $row['at'] ?? 0 ) ) );
                                }
                                ?>
                            </td>
                            <td><code><?php echo esc_html( implode( ', ', array_filter( array_map( 'strval', $hosts ) ) ) ); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p>
                <label>
                    <input type="checkbox" name="greenpng_weekly" value="1" <?php checked( 1, $settings['weekly'] ); ?> />
                    <?php echo esc_html__( 'Update the enabled sources weekly (off by default)', 'greenpng' ); ?>
                </label>
            </p>
            <p>
                <label>
                    <input type="checkbox" name="greenpng_full_asn" value="1" <?php checked( 1, $settings['full_asn'] ); ?> />
                    <?php echo esc_html__( 'Also build the full network database, so every address shows its network number (ASN) and company, home and mobile providers included (off by default; about 10 MB under uploads, built from the same iptoasn.com download)', 'greenpng' ); ?>
                </label>
                <?php
                $asn_state = Gr_Asn_Db::state();
                if ( array() !== $asn_state ) {
                    echo '<br /><span class="description">' . esc_html(
                        sprintf(
                            /* translators: 1: build date, 2: number of ranges, 3: number of networks. */
                            __( 'Built %1$s: %2$s ranges from %3$s networks.', 'greenpng' ),
                            $asn_state['built'],
                            number_format_i18n( $asn_state['v4'] + $asn_state['v6'] ),
                            number_format_i18n( $asn_state['asns'] )
                        )
                    ) . '</span>';
                }
                ?>
            </p>
            <p><button type="submit" class="button" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_SAVE_SOURCES ); ?>"><?php echo esc_html__( 'Save sources and schedule', 'greenpng' ); ?></button></p>
        </form>

        <h2><?php echo esc_html__( 'Update now', 'greenpng' ); ?></h2>
        <?php if ( $pending ) : ?>
            <p><?php echo esc_html__( 'An update is already queued; the button returns when it finishes.', 'greenpng' ); ?></p>
        <?php else : ?>
            <form method="post">
                <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
                <p><?php echo esc_html__( 'Downloads every enabled source listed above in the background. Only plain GET requests are sent, with no data about your site or visitors; the network-number source is a 9 MB download. A source that fails keeps its previous ranges.', 'greenpng' ); ?></p>
                <button type="submit" class="button button-primary" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_REFRESH ); ?>"><?php echo esc_html__( 'Update lists now', 'greenpng' ); ?></button>
            </form>
        <?php endif; ?>
        <?php
    }

    /**
     * Crawlers tab: category actions, per-crawler overrides, and the
     * AI crawler directory.
     *
     * @return void
     */
    private static function render_crawlers(): void {
        $settings   = Gr_Ip_Lists::settings();
        $categories = Gr_Ip_Catalog::crawler_categories();
        $actions    = self::action_labels();
        $by_cat     = array();
        foreach ( Gr_Ip_Catalog::bots() as $id => $bot ) {
            $by_cat[ $bot['category'] ][ $id ] = $bot;
        }
        $known_names = array();
        foreach ( Gr_Ip_Catalog::bots() as $bot ) {
            $known_names[ strtolower( $bot['name'] ) ] = true;
        }
        $directory = array();
        foreach ( Gr_Ip_Lists::agents()['agents'] as $name => $category ) {
            if ( ! isset( $known_names[ strtolower( $name ) ] ) ) {
                $directory[ $name ] = $category;
            }
        }
        ?>
        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <p><?php echo esc_html__( 'Allow lets a verified crawler skip the security filters. Monitor only labels it in reports. Block answers 403 to anything claiming to be that crawler. Requests that claim to be a search engine from a hosting network and fail verification are always refused.', 'greenpng' ); ?></p>

            <?php foreach ( $categories as $category => $meta ) : ?>
                <h2><?php echo esc_html( $meta['name'] ); ?></h2>
                <p class="description"><?php echo esc_html( $meta['description'] ); ?></p>
                <p>
                    <label>
                        <?php echo esc_html__( 'Action for this category:', 'greenpng' ); ?>
                        <select name="greenpng_category_action[<?php echo esc_attr( $category ); ?>]">
                            <?php foreach ( $actions as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['category_actions'][ $category ] ?? $meta['default'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </p>
                <?php if ( ! empty( $by_cat[ $category ] ) ) : ?>
                    <table class="widefat striped" style="max-width:960px;">
                        <thead><tr>
                            <th><?php echo esc_html__( 'Crawler', 'greenpng' ); ?></th>
                            <th><?php echo esc_html__( 'Operator', 'greenpng' ); ?></th>
                            <th><?php echo esc_html__( 'Verified by', 'greenpng' ); ?></th>
                            <th><?php echo esc_html__( 'Action', 'greenpng' ); ?></th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ( $by_cat[ $category ] as $id => $bot ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $bot['name'] ); ?></td>
                                    <td><?php echo esc_html( $bot['operator'] ); ?></td>
                                    <td><?php echo esc_html( self::verified_by( $id, $bot ) ); ?></td>
                                    <td><?php self::render_bot_select( $id, $settings['bot_actions'][ $id ] ?? self::INHERIT ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endforeach; ?>

            <h2><?php echo esc_html__( 'AI crawler directory', 'greenpng' ); ?></h2>
            <p class="description"><?php echo esc_html__( 'Further AI crawler names from the ai.robots.txt project, recognized by user agent only. They publish no IP list, so they are never verified and an Allow choice does not exempt them from the filters.', 'greenpng' ); ?></p>
            <details>
                <summary>
                    <?php
                    /* translators: %d: number of crawler names. */
                    echo esc_html( sprintf( __( 'Show %d names', 'greenpng' ), count( $directory ) ) );
                    ?>
                </summary>
                <table class="widefat striped" style="max-width:960px;">
                    <tbody>
                        <?php foreach ( $directory as $name => $category ) : ?>
                            <?php $id = Gr_Ip_Lists::agent_id( $name ); ?>
                            <tr>
                                <td><?php echo esc_html( $name ); ?></td>
                                <td><?php echo esc_html( $categories[ $category ]['name'] ?? $category ); ?></td>
                                <td><?php self::render_bot_select( $id, $settings['bot_actions'][ $id ] ?? self::INHERIT ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>

            <p><button type="submit" class="button button-primary" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_SAVE_CRAWLERS ); ?>"><?php echo esc_html__( 'Save crawler actions', 'greenpng' ); ?></button></p>
        </form>
        <?php
    }

    /**
     * Hosting tab: category toggles and the named providers.
     *
     * @return void
     */
    private static function render_hosting(): void {
        $settings = Gr_Ip_Lists::settings();
        $by_cat   = array();
        foreach ( Gr_Ip_Catalog::providers() as $slug => $provider ) {
            $by_cat[ $provider['category'] ][] = $provider['name'];
        }
        ?>
        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <p><?php echo esc_html__( 'The hosting list covers the providers that publish official ranges plus every network announced by a known hosting or datacenter network number (ASN), which reaches thousands of smaller hosts. A hosting address is a label for reports and IP access policies; it never blocks a visitor by itself.', 'greenpng' ); ?></p>
            <table class="widefat striped" style="max-width:960px;">
                <thead><tr>
                    <th style="width:2em;"></th>
                    <th><?php echo esc_html__( 'Category', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Named providers', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ( Gr_Ip_Catalog::hosting_categories() as $category => $label ) : ?>
                        <tr>
                            <td><input type="checkbox" name="greenpng_hosting_categories[]" value="<?php echo esc_attr( $category ); ?>" <?php checked( in_array( $category, $settings['hosting_categories'], true ) ); ?> /></td>
                            <td><strong><?php echo esc_html( $label ); ?></strong></td>
                            <td>
                                <?php
                                $names = $by_cat[ $category ] ?? array();
                                if ( Gr_Ip_Catalog::HOSTING_HOSTING === $category ) {
                                    $names[] = __( 'and every other network on the datacenter ASN lists', 'greenpng' );
                                }
                                echo esc_html( implode( ', ', $names ) );
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description">
                <?php echo esc_html__( 'Unchecked categories are treated as ordinary traffic. To act on hosting traffic, add an IP access policy on the IP Intelligence page.', 'greenpng' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Gr_Ip_Intel_Page::SLUG ) ); ?>"><?php echo esc_html__( 'Open IP Intelligence', 'greenpng' ); ?></a>
            </p>
            <p><button type="submit" class="button button-primary" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_SAVE_HOSTING ); ?>"><?php echo esc_html__( 'Save hosting categories', 'greenpng' ); ?></button></p>
        </form>
        <?php
    }

    /**
     * Custom ranges tab: list with delete, add form, import, export.
     *
     * @return void
     */
    private static function render_custom(): void {
        $rows      = Gr_Ip_Lists::custom_ranges();
        $providers = Gr_Ip_Catalog::providers();
        $bots      = Gr_Ip_Catalog::bots();
        ?>
        <p><?php echo esc_html__( 'Your own ranges win over the downloaded lists. A hosting range labels addresses as that provider (or as your own name); a crawler range verifies that crawler from those addresses without a DNS check.', 'greenpng' ); ?></p>

        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <h2>
                <?php
                /* translators: 1: ranges stored, 2: maximum. */
                echo esc_html( sprintf( __( 'Your ranges (%1$d of %2$d)', 'greenpng' ), count( $rows ), Gr_Ip_Lists::MAX_CUSTOM ) );
                ?>
            </h2>
            <table class="widefat striped" style="max-width:960px;">
                <thead><tr>
                    <th style="width:2em;"></th>
                    <th><?php echo esc_html__( 'Range', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Type', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Provider or crawler', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Note', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                    <?php if ( array() === $rows ) : ?>
                        <tr><td colspan="5"><?php echo esc_html__( 'No custom ranges yet.', 'greenpng' ); ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <tr>
                            <td><input type="checkbox" name="greenpng_custom_keys[]" value="<?php echo esc_attr( $row['type'] . '|' . $row['cidr'] ); ?>" /></td>
                            <td><code><?php echo esc_html( $row['cidr'] ); ?></code></td>
                            <td><?php echo esc_html( 'crawler' === $row['type'] ? __( 'Crawler', 'greenpng' ) : __( 'Hosting', 'greenpng' ) ); ?></td>
                            <td>
                                <?php
                                if ( 'crawler' === $row['type'] ) {
                                    echo esc_html( $bots[ $row['entity'] ]['name'] ?? $row['entity'] );
                                } else {
                                    echo esc_html( $providers[ $row['entity'] ]['name'] ?? ( '' !== $row['name'] ? $row['name'] : __( 'Custom range', 'greenpng' ) ) );
                                }
                                ?>
                            </td>
                            <td><?php echo esc_html( $row['note'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ( array() !== $rows ) : ?>
                <p><button type="submit" class="button button-link-delete" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_DELETE_CUSTOM ); ?>"><?php echo esc_html__( 'Delete selected', 'greenpng' ); ?></button></p>
            <?php endif; ?>
        </form>

        <h2><?php echo esc_html__( 'Add ranges', 'greenpng' ); ?></h2>
        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><label for="greenpng_custom_cidrs"><?php echo esc_html__( 'Ranges', 'greenpng' ); ?></label></th>
                    <td>
                        <textarea id="greenpng_custom_cidrs" name="greenpng_custom_cidrs" rows="4" class="large-text code" placeholder="203.0.113.0/24&#10;2001:db8::/32"></textarea>
                        <p class="description"><?php echo esc_html__( 'One IPv4 or IPv6 address or CIDR per line.', 'greenpng' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_custom_target"><?php echo esc_html__( 'Belongs to', 'greenpng' ); ?></label></th>
                    <td>
                        <select id="greenpng_custom_target" name="greenpng_custom_target">
                            <optgroup label="<?php echo esc_attr__( 'Hosting', 'greenpng' ); ?>">
                                <option value="hosting|"><?php echo esc_html__( 'Hosting: my own name (below)', 'greenpng' ); ?></option>
                                <?php foreach ( $providers as $slug => $provider ) : ?>
                                    <option value="<?php echo esc_attr( 'hosting|' . $slug ); ?>"><?php echo esc_html( $provider['name'] ); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="<?php echo esc_attr__( 'Crawler', 'greenpng' ); ?>">
                                <?php foreach ( $bots as $id => $bot ) : ?>
                                    <option value="<?php echo esc_attr( 'crawler|' . $id ); ?>"><?php echo esc_html( $bot['name'] ); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_custom_name"><?php echo esc_html__( 'Name', 'greenpng' ); ?></label></th>
                    <td><input type="text" id="greenpng_custom_name" name="greenpng_custom_name" class="regular-text" maxlength="80" /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_custom_note"><?php echo esc_html__( 'Note', 'greenpng' ); ?></label></th>
                    <td><input type="text" id="greenpng_custom_note" name="greenpng_custom_note" class="regular-text" maxlength="160" /></td>
                </tr>
            </tbody></table>
            <p><button type="submit" class="button button-primary" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_ADD_CUSTOM ); ?>"><?php echo esc_html__( 'Add ranges', 'greenpng' ); ?></button></p>
        </form>

        <h2><?php echo esc_html__( 'Import', 'greenpng' ); ?></h2>
        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <p class="description"><?php echo esc_html__( 'One range per line as: range,type,provider-or-crawler,note. Type is hosting or crawler; the third column is a provider or crawler id from the lists on this page, or any name for a hosting range. Lines starting with # are ignored.', 'greenpng' ); ?></p>
            <textarea name="greenpng_import" rows="6" class="large-text code" placeholder="203.0.113.0/24,hosting,hetzner,office scanner&#10;198.51.100.0/24,crawler,googlebot"></textarea>
            <p><button type="submit" class="button" name="<?php echo esc_attr( self::ACTION_FIELD ); ?>" value="<?php echo esc_attr( self::ACTION_IMPORT_CUSTOM ); ?>"><?php echo esc_html__( 'Import', 'greenpng' ); ?></button></p>
        </form>

        <h2><?php echo esc_html__( 'Export', 'greenpng' ); ?></h2>
        <p class="description"><?php echo esc_html__( 'Copy this text to back up your ranges or paste it into Import on another site.', 'greenpng' ); ?></p>
        <textarea readonly rows="6" class="large-text code" onclick="this.select();"><?php echo esc_textarea( Gr_Ip_Lists::export_custom() ); ?></textarea>
        <?php
    }

    /**
     * Lookup tab: classify one address and agent with the live lists.
     *
     * @return void
     */
    private static function render_lookup(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookup form for administrators; nothing is written except the DNS verdict cache.
        $ip = isset( $_GET['greenpng_ip'] ) ? sanitize_text_field( wp_unslash( $_GET['greenpng_ip'] ) ) : '';
        $ua = isset( $_GET['greenpng_ua'] ) ? sanitize_text_field( wp_unslash( $_GET['greenpng_ua'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $valid = '' !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP );
        ?>
        <form method="get">
            <input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
            <input type="hidden" name="tab" value="lookup" />
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><label for="greenpng_ip"><?php echo esc_html__( 'IP address', 'greenpng' ); ?></label></th>
                    <td><input type="text" id="greenpng_ip" name="greenpng_ip" class="regular-text code" value="<?php echo esc_attr( $ip ); ?>" required /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_ua"><?php echo esc_html__( 'User agent (optional)', 'greenpng' ); ?></label></th>
                    <td>
                        <input type="text" id="greenpng_ua" name="greenpng_ua" class="large-text code" value="<?php echo esc_attr( $ua ); ?>" />
                        <p class="description"><?php echo esc_html__( 'With a crawler user agent the lookup also runs the reverse DNS check from this server.', 'greenpng' ); ?></p>
                    </td>
                </tr>
            </tbody></table>
            <p><button type="submit" class="button button-primary"><?php echo esc_html__( 'Look up', 'greenpng' ); ?></button></p>
        </form>
        <?php
        if ( '' === $ip ) {
            return;
        }
        if ( ! $valid ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That is not a valid IPv4 or IPv6 address.', 'greenpng' ) . '</p></div>';

            return;
        }

        $result   = Gr_Ip_Lists::classify( $ip, $ua, true );
        $policy   = Gr_Ip_Policy_Manager::evaluate( $ip, '/', '' !== $ua ? $ua : 'Mozilla/5.0' );
        $country  = Gr_Geoip::country( $ip );
        $statuses = array(
            Gr_Ip_Lists::STATUS_UNCLAIMED  => __( 'No crawler claimed', 'greenpng' ),
            Gr_Ip_Lists::STATUS_VERIFIED   => __( 'Verified crawler', 'greenpng' ),
            Gr_Ip_Lists::STATUS_UNVERIFIED => __( 'Unverified crawler claim', 'greenpng' ),
            Gr_Ip_Lists::STATUS_FAKE       => __( 'Fake crawler (refused)', 'greenpng' ),
        );
        $rows     = array(
            __( 'Country', 'greenpng' )          => '' !== $country ? $country : '—',
            __( 'Hosting network', 'greenpng' )  => null === $result['hosting'] ? __( 'None', 'greenpng' ) : self::range_text( $result['hosting'] ),
            __( 'Crawler IP range', 'greenpng' ) => null === $result['range'] ? __( 'None', 'greenpng' ) : self::range_text( $result['range'] ),
            __( 'Claimed crawler', 'greenpng' )  => null === $result['bot'] ? '—' : $result['bot']['name'],
            __( 'Crawler status', 'greenpng' )   => ( $statuses[ $result['status'] ] ?? $result['status'] ) . ( '' !== $result['method'] ? ' (' . $result['method'] . ')' : '' ),
            __( 'Reverse DNS host', 'greenpng' ) => '' !== $result['ptr_host'] ? $result['ptr_host'] : '—',
            __( 'Crawler action', 'greenpng' )   => null === $result['bot'] ? '—' : ( self::action_labels()[ $result['action'] ] ?? $result['action'] ),
            __( 'Access decision', 'greenpng' )  => $policy['action'] . ( '' !== $policy['policy_name'] ? ' — ' . $policy['policy_name'] : '' ),
        );
        ?>
        <h2><?php echo esc_html__( 'Result', 'greenpng' ); ?></h2>
        <table class="widefat striped" style="max-width:760px;"><tbody>
            <?php foreach ( $rows as $label => $value ) : ?>
                <tr><th scope="row" style="width:12em;"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <p><a class="button" href="
        <?php
        echo esc_url(
            add_query_arg(
                array(
                    'page'        => Gr_Firewall_Page::SLUG,
                    'tab'         => 'analyze',
                    'greenpng_ip' => $ip,
                    'greenpng_ua' => $ua,
                ),
                admin_url( 'admin.php' )
            )
        );
        ?>
                                    "><?php echo esc_html__( 'Full IP analysis', 'greenpng' ); ?></a></p>
        <?php
    }

    /**
     * One per-crawler action select.
     *
     * @param string $id      Crawler id.
     * @param string $current Current value.
     * @return void
     */
    private static function render_bot_select( string $id, string $current ): void {
        $name = 'greenpng_bot_action[' . str_replace( 'agent:', 'agent_', $id ) . ']';
        ?>
        <select name="<?php echo esc_attr( $name ); ?>">
            <option value="<?php echo esc_attr( self::INHERIT ); ?>"><?php echo esc_html__( 'Same as category', 'greenpng' ); ?></option>
            <?php foreach ( self::action_labels() as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    /**
     * Action words for display.
     *
     * @return array<string, string>
     */
    private static function action_labels(): array {
        return array(
            Gr_Ip_Catalog::ACTION_ALLOW   => __( 'Allow (verified only)', 'greenpng' ),
            Gr_Ip_Catalog::ACTION_MONITOR => __( 'Monitor', 'greenpng' ),
            Gr_Ip_Catalog::ACTION_BLOCK   => __( 'Block', 'greenpng' ),
        );
    }

    /**
     * How a crawler can be verified.
     *
     * @param string                $id  Crawler id.
     * @param array<string, string> $bot Crawler.
     * @return string
     */
    private static function verified_by( string $id, array $bot ): string {
        $ways = array();
        foreach ( Gr_Ip_Sources::all() as $source ) {
            if ( Gr_Ip_Sources::TABLE_CRAWLERS === $source['table'] && $id === $source['entity'] ) {
                $ways[] = __( 'official IP list', 'greenpng' );
                break;
            }
        }
        if ( in_array( $id, Gr_Ip_Catalog::bot_asns(), true ) ) {
            $ways[] = __( 'operator network (ASN)', 'greenpng' );
        }
        if ( '' !== $bot['ptr'] ) {
            $ways[] = __( 'reverse DNS', 'greenpng' );
        }

        return array() === $ways ? __( 'user agent only', 'greenpng' ) : implode( ', ', $ways );
    }

    /**
     * One range answer as text.
     *
     * @param array<string, string|int> $range Range answer.
     * @return string
     */
    private static function range_text( array $range ): string {
        $span = '' === $range['last'] ? $range['first'] : $range['first'] . ' – ' . $range['last'];

        return $range['name'] . ' [' . $range['category'] . '] ' . $span . ' (' . $range['source'] . ')';
    }

    /**
     * Display name of a table.
     *
     * @param string $table Table name.
     * @return string
     */
    private static function table_label( string $table ): string {
        if ( Gr_Ip_Sources::TABLE_HOSTING === $table ) {
            return __( 'Hosting networks', 'greenpng' );
        }
        if ( Gr_Ip_Sources::TABLE_CRAWLERS === $table ) {
            return __( 'Crawler IP ranges', 'greenpng' );
        }

        return __( 'AI crawler names', 'greenpng' );
    }

    /**
     * A posted list of keys.
     *
     * @param string $field POST field.
     * @return array<int, string>
     */
    private static function posted_list( string $field ): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $raw = isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) ? map_deep( wp_unslash( $_POST[ $field ] ), 'sanitize_text_field' ) : array();

        return array_values( array_map( 'strval', $raw ) );
    }

    /**
     * Rows from the add form.
     *
     * @return array<int, array<string, string>>
     */
    private static function posted_custom_rows(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $text   = isset( $_POST['greenpng_custom_cidrs'] ) ? sanitize_textarea_field( wp_unslash( $_POST['greenpng_custom_cidrs'] ) ) : '';
        $target = isset( $_POST['greenpng_custom_target'] ) ? sanitize_text_field( wp_unslash( $_POST['greenpng_custom_target'] ) ) : 'hosting|';
        $name   = isset( $_POST['greenpng_custom_name'] ) ? sanitize_text_field( wp_unslash( $_POST['greenpng_custom_name'] ) ) : '';
        $note   = isset( $_POST['greenpng_custom_note'] ) ? sanitize_text_field( wp_unslash( $_POST['greenpng_custom_note'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $parts = explode( '|', $target, 2 );
        $rows  = array();
        $lines = preg_split( '/\R/', substr( $text, 0, self::IMPORT_MAX_BYTES ) );
        foreach ( false === $lines ? array() : $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $rows[] = array(
                'cidr'   => $line,
                'type'   => $parts[0],
                'entity' => $parts[1] ?? '',
                'name'   => $name,
                'note'   => $note,
            );
        }

        return $rows;
    }

    /**
     * Rows from the import form.
     *
     * @return array<int, array<string, string>>
     */
    private static function posted_import_rows(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $text = isset( $_POST['greenpng_import'] ) ? sanitize_textarea_field( wp_unslash( $_POST['greenpng_import'] ) ) : '';

        return Gr_Ip_Lists::parse_import( substr( $text, 0, self::IMPORT_MAX_BYTES ) );
    }

    /**
     * One audit row for a write on this page.
     *
     * @param string               $verb   Audit verb.
     * @param array<string, mixed> $before Before state.
     * @param array<string, mixed> $after  After state.
     * @return void
     */
    private static function audit( string $verb, array $before, array $after ): void {
        ( new Gr_Audit_Repository() )->log( $verb, 'ip_lists', 'ip_lists', $before, $after, get_current_user_id() );
    }

    /**
     * Page URL.
     *
     * @param string               $tab  Tab key.
     * @param array<string, mixed> $args Extra query args.
     * @return string
     */
    private static function url( string $tab, array $args = array() ): string {
        return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), admin_url( 'admin.php?page=' . self::SLUG ) );
    }
}
