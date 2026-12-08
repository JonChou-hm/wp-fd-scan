<?php
/**
 * GreenOrbStatistics — Data-centre Networks Module (free)
 *
 * Real people browse from home and mobile networks; automated traffic runs on
 * rented servers. This module looks up which network a visitor's IP address
 * belongs to (its ASN — "autonomous system number") in DB-IP's free network
 * database, held locally, and treats visits from known cloud and hosting
 * companies' networks as suspected bots.
 *
 * Written for the bots seen on royaltyfreemusichub.com on 7 Oct 2026: real
 * desktop Chrome, one page, no engagement, a new cookie and a new IP every
 * time — so no user-agent rule, rate limit or behaviour scan can catch them,
 * but every one came from Tencent Cloud (AS132203) and similar networks.
 *
 * How it works:
 *   1. The visit recorder asks the greenorb_statistics_network_verdict filter
 *      after its own bot checks. This module answers '' (nothing to do),
 *      'flag' or 'exclude'.
 *   2. Flag (the default): the visit is recorded and the visitor gets the
 *      suspected-bot badge with reason "Data-centre network", so the owner can
 *      review it (Not a bot / Delete). Nothing is hidden.
 *      Exclude: the visit isn't recorded and is counted under its own reason in
 *      Bot Activity — "your settings", not "bots", because a real person on a
 *      data-centre VPN can come from these networks too.
 *   3. The network is looked up while the hit is handled and then discarded —
 *      nothing new is stored about the visitor.
 *
 * Which networks count: a built-in list of cloud and hosting companies (each
 * number checked against the RIPE registry, 26 Oct 2026), plus any the owner
 * adds. Networks that carry Apple iCloud Private Relay and Cloudflare WARP —
 * real people behind privacy relays — are never treated as data centres, even
 * if added by hand.
 *
 * The database is downloaded only when the owner presses the button (or ticks
 * the monthly-update box) — the same opt-in rule as the location database.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_DataCentre_Module implements GreenOrbStatistics_Module {

    const OPT_ENABLED     = 'greenorb_statistics_dc_enabled';
    const OPT_MODE        = 'greenorb_statistics_dc_mode';         // 'flag' | 'exclude'
    const OPT_EXTRA       = 'greenorb_statistics_dc_extra_asns';   // owner's additions, as typed
    const OPT_AUTO_UPDATE = 'greenorb_statistics_dc_auto_update';
    const OPT_DB_UPDATED  = 'greenorb_statistics_dc_db_updated';
    const CRON_HOOK       = 'greenorb_statistics_dc_db_update';
    const NONCE           = 'greenorb_statistics_dc_db';

    /** Refresh the database when it is older than this (DB-IP publishes monthly). */
    const MAX_AGE_DAYS = 28;

    /**
     * Cloud and hosting networks treated as data centres. ASN => owner, as
     * registered (RIPEstat, 26 Oct 2026). Left out on checking: AS8100 (now an
     * Australian broadband provider) and AS16265 (not announced).
     *
     * @var array<int, string>
     */
    const BUILT_IN = array(
        132203 => 'Tencent Cloud',
        45090  => 'Tencent (Shenzhen Tencent Computer Systems)',
        45102  => 'Alibaba Cloud',
        37963  => 'Alibaba Cloud (Hangzhou)',
        136907 => 'Huawei Cloud',
        55990  => 'Huawei Cloud data centre',
        38365  => 'Baidu',
        135377 => 'UCloud',
        16509  => 'Amazon Web Services',
        14618  => 'Amazon Web Services',
        8987   => 'Amazon (GovCloud)',
        396982 => 'Google Cloud',
        15169  => 'Google',
        8075   => 'Microsoft (Azure)',
        31898  => 'Oracle Cloud',
        36351  => 'IBM Cloud (SoftLayer)',
        14061  => 'DigitalOcean',
        63949  => 'Akamai Connected Cloud (Linode)',
        20473  => 'Vultr',
        16276  => 'OVH',
        24940  => 'Hetzner',
        213230 => 'Hetzner Cloud',
        51167  => 'Contabo',
        12876  => 'Scaleway',
        60781  => 'Leaseweb (Netherlands)',
        28753  => 'Leaseweb (Germany)',
        30633  => 'Leaseweb (USA)',
        9009   => 'M247',
        47583  => 'Hostinger',
        26496  => 'GoDaddy',
        54290  => 'Hostwinds',
        36352  => 'HostPapa (ColoCrossing)',
        40676  => 'Psychz Networks',
        60068  => 'Datacamp (CDN77)',
        21859  => 'Zenlayer',
        49505  => 'Selectel',
        199524 => 'G-Core Labs',
        8560   => 'IONOS',
        6724   => 'Strato',
        197540 => 'netcup',
        32244  => 'Liquid Web',
    );

    /**
     * Never treated as data centres: these carry real people through privacy
     * relays — Apple iCloud Private Relay (Akamai, Cloudflare, Fastly) and
     * Cloudflare WARP.
     *
     * @var array<int, string>
     */
    const SAFE = array(
        13335 => 'Cloudflare (WARP, iCloud Private Relay)',
        36183 => 'Akamai (iCloud Private Relay)',
        54113 => 'Fastly (iCloud Private Relay)',
    );

    // ── Lifecycle ───────────────────────────────────────────────────────

    public static function activate(): void {
        self::sync_schedule();
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    public static function init(): void {
        add_filter( 'greenorb_statistics_network_verdict', array( __CLASS__, 'filter_network_verdict' ), 10, 2 );
        add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_update' ) );
        if ( is_admin() ) {
            add_action( 'greenorb_statistics_settings_bot_rows', array( __CLASS__, 'render_settings_row' ) );
            add_action( 'greenorb_statistics_settings_saved',    array( __CLASS__, 'save_settings' ) );
            add_action( 'admin_post_greenorb_statistics_dc_download', array( __CLASS__, 'handle_download' ) );
            add_action( 'admin_post_greenorb_statistics_dc_upload',   array( __CLASS__, 'handle_upload' ) );
            add_action( 'admin_notices', array( __CLASS__, 'render_result_notice' ) );
        }
    }

    // ── The check ───────────────────────────────────────────────────────

    /** 'flag' or 'exclude'. */
    public static function mode(): string {
        return get_option( self::OPT_MODE, 'flag' ) === 'exclude' ? 'exclude' : 'flag';
    }

    /**
     * greenorb_statistics_network_verdict: what to do with this visit.
     * Never overrides an answer another listener already gave.
     *
     * @param  mixed $verdict Answer so far ('' = none).
     * @param  mixed $ip      The visitor's IP address.
     * @return string         '' | 'flag' | 'exclude'
     */
    public static function filter_network_verdict( $verdict, $ip ): string {
        if ( (string) $verdict !== '' ) {
            return (string) $verdict;
        }
        if ( ! get_option( self::OPT_ENABLED, 0 ) ) {
            return '';
        }
        $asn = self::lookup_asn( (string) $ip );
        if ( $asn === null || ! self::is_data_centre( $asn, self::extra_asns() ) ) {
            return '';
        }
        return self::mode();
    }

    /**
     * True when the network is a data centre: on the built-in list or the
     * owner's additions, and not one of the privacy-relay networks.
     *
     * @param int   $asn   Network number.
     * @param int[] $extra The owner's additions.
     */
    public static function is_data_centre( int $asn, array $extra ): bool {
        if ( isset( self::SAFE[ $asn ] ) ) {
            return false;
        }
        return isset( self::BUILT_IN[ $asn ] ) || in_array( $asn, $extra, true );
    }

    /**
     * Read network numbers out of free text: "AS12345", "as 12345" or "12345",
     * separated by commas, spaces or new lines. Anything else is ignored.
     *
     * @return int[] Unique, in the order given.
     */
    public static function parse_asn_list( string $text ): array {
        preg_match_all( '/(?<![0-9a-z])(?:as\s*)?([1-9][0-9]{0,9})(?![0-9])/i', $text, $m );
        $out = array();
        foreach ( $m[1] as $n ) {
            $n = (int) $n;
            if ( $n > 0 && $n <= 4294967295 && ! in_array( $n, $out, true ) ) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** @return int[] */
    public static function extra_asns(): array {
        return self::parse_asn_list( (string) get_option( self::OPT_EXTRA, '' ) );
    }

    /** Where the network database lives — beside the location databases. */
    public static function db_path(): string {
        return GreenOrbStatistics_Geo_Detector::db_dir() . '/dbip-asn-lite.mmdb';
    }

    /**
     * The network number for an IP address, or null (no database, private or
     * malformed address, or not listed). Cached per address for a day.
     */
    public static function lookup_asn( string $ip ): ?int {
        if ( $ip === '' ) {
            return null;
        }
        $key    = 'asn_' . substr( md5( $ip ), 0, 16 );
        $cached = wp_cache_get( $key, 'greenorb_statistics_geo' );
        if ( $cached !== false ) {
            return $cached === 'null' ? null : (int) $cached;
        }

        $asn  = null;
        $path = self::db_path();
        if ( file_exists( $path ) ) {
            static $reader = null;
            try {
                if ( $reader === null ) {
                    $reader = new GreenOrbStatistics_MMDB_Reader( $path );
                }
                $record = $reader->record( $ip );
                $asn    = isset( $record['autonomous_system_number'] ) ? (int) $record['autonomous_system_number'] : null;
            } catch ( \Throwable $e ) {
                if ( class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
                    GreenOrbStatistics_Error_Store::log( 'data_centre', 'Network database could not be read: ' . $e->getMessage() );
                }
                $asn = null;
            }
        }

        wp_cache_set( $key, $asn === null ? 'null' : $asn, 'greenorb_statistics_geo', DAY_IN_SECONDS );
        return $asn;
    }

    // ── The database ────────────────────────────────────────────────────

    /** Age of the installed database in days, or null when there is none. */
    public static function db_age_days(): ?int {
        $path = self::db_path();
        return file_exists( $path ) ? (int) floor( ( time() - (int) filemtime( $path ) ) / DAY_IN_SECONDS ) : null;
    }

    /**
     * Download DB-IP's free network database (ASN Lite, CC BY 4.0) and install
     * it. DB-IP publishes a dated file on the 1st of each month; early on the
     * 1st it may not be out yet, so the previous month's is tried next.
     *
     * Requested only on an explicit act by the site owner: the Download button,
     * the setup wizard's data-centre tick-box, or the monthly update they opted into.
     *
     * @return true|\WP_Error
     */
    public static function download_database() {
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,WordPress.PHP.NoSilencedErrors.Discouraged -- guarded by function_exists(); a slow host can take a while over 5 MB.
        }
        self::ensure_dir();
        $gz   = self::db_path() . '.download.gz';
        $last = new \WP_Error( 'download_failed', 'The network database could not be downloaded.' );
        foreach ( array( gmdate( 'Y-m' ), gmdate( 'Y-m', (int) strtotime( 'first day of last month' ) ) ) as $month ) {
            $url      = 'https://download.db-ip.com/free/dbip-asn-lite-' . $month . '.mmdb.gz';
            $response = wp_remote_get( $url, array(
                'timeout'  => 120,
                'stream'   => true,
                'filename' => $gz,
                'headers'  => array( 'User-Agent' => greenorb_statistics_http_user_agent() ),
            ) );
            if ( is_wp_error( $response ) ) {
                $last = $response;
                continue;
            }
            $code = (int) wp_remote_retrieve_response_code( $response );
            if ( $code === 200 ) {
                $result = self::install_file( $gz, true );
                wp_delete_file( $gz );
                return $result;
            }
            $last = new \WP_Error( 'download_failed', 'The network database download failed (HTTP ' . $code . '). Please try again later.' );
        }
        wp_delete_file( $gz );
        return $last;
    }

    /**
     * Unpack (if gzipped), check and install a database file. The live file is
     * only replaced once the new one has been opened and has answered a test
     * lookup with a network number — a corrupt or wrong file never goes live.
     *
     * @return true|\WP_Error
     */
    public static function install_file( string $source, bool $gzipped ) {
        self::ensure_dir();
        $tmp = self::db_path() . '.new';

        if ( $gzipped ) {
            $in  = @gzopen( $source, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is reported below.
            $out = @fopen( $tmp, 'wb' );     // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a decompressed binary file; WP_Filesystem has no streaming API.
            if ( ! $in || ! $out ) {
                return new \WP_Error( 'unpack_failed', 'The network database could not be unpacked.' );
            }
            while ( ! gzeof( $in ) ) {
                $chunk = gzread( $in, 1048576 );
                if ( $chunk === false ) {
                    break;
                }
                fwrite( $out, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            }
            gzclose( $in );
            fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        } elseif ( ! @copy( $source, $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            return new \WP_Error( 'copy_failed', 'The network database could not be copied into place.' );
        }

        try {
            $probe = ( new GreenOrbStatistics_MMDB_Reader( $tmp ) )->record( '8.8.8.8' );
        } catch ( \Throwable $e ) {
            $probe = null;
        }
        if ( empty( $probe['autonomous_system_number'] ) ) {
            wp_delete_file( $tmp );
            return new \WP_Error( 'not_asn_db', 'That file is not a network (ASN) database. Use DB-IP\'s free "IP to ASN Lite" database in MMDB format.' );
        }

        if ( ! @rename( $tmp, self::db_path() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap of the live database file.
            wp_delete_file( $tmp );
            return new \WP_Error( 'install_failed', 'The network database could not be installed.' );
        }
        update_option( self::OPT_DB_UPDATED, current_time( 'mysql' ), false );
        return true;
    }

    /** The shared uploads folder, protected the same way as the location databases. */
    private static function ensure_dir(): void {
        $dir = GreenOrbStatistics_Geo_Detector::db_dir();
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
            file_put_contents( $dir . '/.htaccess', 'deny from all' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        }
    }

    /** Weekly check, only when the owner opted in: refresh once the file is a month old. */
    public static function run_scheduled_update(): void {
        if ( ! get_option( self::OPT_AUTO_UPDATE, 0 ) ) {
            return;
        }
        $age = self::db_age_days();
        if ( $age !== null && $age < self::MAX_AGE_DAYS ) {
            return;
        }
        $result = self::download_database();
        if ( is_wp_error( $result ) && class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
            GreenOrbStatistics_Error_Store::log( 'data_centre', 'Monthly network database update failed: ' . $result->get_error_message() );
        }
    }

    /** Schedule (or clear) the weekly check to match the opt-in. */
    public static function sync_schedule(): void {
        if ( ! get_option( self::OPT_AUTO_UPDATE, 0 ) ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            return;
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::CRON_HOOK );
        }
    }

    // ── Admin: download / upload ────────────────────────────────────────

    public static function handle_download(): void {
        self::check_request();
        // The button posts the whole settings form, so whatever the owner just
        // ticked in this row arrives with it. Save it: otherwise "tick the box,
        // press Download" — the natural order — loses the tick, and the check
        // stays off with the database sitting there unused (found on live RFMH,
        // 27 Oct).
        self::save_row_from_post();
        $result = self::download_database();
        self::redirect_with( $result );
    }

    public static function handle_upload(): void {
        self::check_request();
        self::save_row_from_post();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in check_request().
        $file = isset( $_FILES['greenorb_statistics_dc_file'] ) && is_array( $_FILES['greenorb_statistics_dc_file'] ) ? $_FILES['greenorb_statistics_dc_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed to wp_handle_upload(), which validates it.
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( ! $file || (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
            self::redirect_with( new \WP_Error( 'no_file', 'Choose a .mmdb or .mmdb.gz file to upload.' ) );
            return;
        }
        $name = sanitize_file_name( (string) $file['name'] );
        if ( ! preg_match( '/\.mmdb(\.gz)?$/i', $name ) ) {
            self::redirect_with( new \WP_Error( 'bad_type', 'Upload a .mmdb or .mmdb.gz file.' ) );
            return;
        }
        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $moved = wp_handle_upload( $file, array(
            'test_form' => false,
            'test_type' => false, // MIME sniffing can't recognise .mmdb; install_file() checks the content instead.
            'mimes'     => array( 'mmdb' => 'application/octet-stream', 'gz' => 'application/gzip' ),
        ) );
        if ( isset( $moved['error'] ) ) {
            self::redirect_with( new \WP_Error( 'upload_failed', (string) $moved['error'] ) );
            return;
        }
        $result = self::install_file( (string) $moved['file'], (bool) preg_match( '/\.gz$/i', $name ) );
        wp_delete_file( (string) $moved['file'] );
        self::redirect_with( $result );
    }

    private static function check_request(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( 'Unauthorised', 403 );
        }
        check_admin_referer( self::NONCE, 'greenorb_dc_nonce' );
    }

    /**
     * Back to Settings → Bot Filtering with the outcome. Never returns.
     *
     * @param true|\WP_Error $result
     */
    private static function redirect_with( $result ): void {
        $args = is_wp_error( $result )
            ? array( 'page' => 'greenorb-settings', 'greenorb_dc_error' => rawurlencode( $result->get_error_message() ) )
            : array( 'page' => 'greenorb-settings', 'greenorb_dc_ok' => '1' );
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) . '#greenorb-tab-bots' );
        exit;
    }

    public static function render_result_notice(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only flash message.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( $page !== 'greenorb-settings' ) {
            return;
        }
        if ( isset( $_GET['greenorb_dc_ok'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ Network database installed and your data-centre settings saved.</p></div>';
        }
        if ( isset( $_GET['greenorb_dc_error'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>❌ ' . esc_html( sanitize_text_field( wp_unslash( $_GET['greenorb_dc_error'] ) ) ) . '</p></div>';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    // ── Settings ────────────────────────────────────────────────────────

    /**
     * Save the row. Runs from greenorb_statistics_settings_saved (nonce and the
     * manage capability already checked). The hidden "present" field stops a
     * save from another tab — which posts no checkboxes for this row — from
     * switching the feature off.
     */
    public static function save_settings(): void {
        self::save_row_from_post();
    }

    /**
     * Store this row's fields from the posted form. Callers check a nonce first:
     * the settings handler (greenorb_statistics_settings_saved) or check_request()
     * (the Download / Upload buttons, which post the same form).
     */
    private static function save_row_from_post(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by every caller before this runs.
        if ( ! isset( $_POST['greenorb_statistics_dc_present'] ) || ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            return;
        }
        update_option( self::OPT_ENABLED, empty( $_POST['greenorb_statistics_dc_enabled'] ) ? 0 : 1 );
        $mode = isset( $_POST['greenorb_statistics_dc_mode'] ) ? sanitize_key( wp_unslash( $_POST['greenorb_statistics_dc_mode'] ) ) : 'flag';
        update_option( self::OPT_MODE, $mode === 'exclude' ? 'exclude' : 'flag' );
        $extra = isset( $_POST['greenorb_statistics_dc_extra_asns'] ) ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_dc_extra_asns'] ) ) : '';
        // Store a clean list: one "AS…" per line, only real numbers.
        update_option( self::OPT_EXTRA, implode( "\n", array_map( static function ( $n ) { return 'AS' . $n; }, self::parse_asn_list( $extra ) ) ) );
        update_option( self::OPT_AUTO_UPDATE, empty( $_POST['greenorb_statistics_dc_auto_update'] ) ? 0 : 1 );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        self::sync_schedule();
    }

    /** The "Data-centre networks" row on Settings → Bot Filtering. */
    public static function render_settings_row(): void {
        $enabled = (bool) get_option( self::OPT_ENABLED, 0 );
        $mode    = self::mode();
        $extra   = (string) get_option( self::OPT_EXTRA, '' );
        $auto    = (bool) get_option( self::OPT_AUTO_UPDATE, 0 );
        $age     = self::db_age_days();
        $updated = (string) get_option( self::OPT_DB_UPDATED, '' );
        $post    = esc_url( admin_url( 'admin-post.php' ) );
        ?>
        <tr>
            <th scope="row" class="greenorb-th-top">Data-centre networks</th>
            <td>
                <input type="hidden" name="greenorb_statistics_dc_present" value="1">
                <?php wp_nonce_field( self::NONCE, 'greenorb_dc_nonce', false ); ?>
                <label>
                    <input type="checkbox" name="greenorb_statistics_dc_enabled" value="1" <?php checked( $enabled ); ?>>
                    Check which network each visitor comes from
                </label>
                <p class="description greenorb-desc--mb">
                    Visits from cloud and hosting companies' networks (Tencent Cloud, Amazon, Google Cloud,
                    DigitalOcean and similar) are almost always automated. Applies to new visits only.
                </p>
                <p style="margin:.4em 0 .2em;">
                    <label style="display:block;"><input type="radio" name="greenorb_statistics_dc_mode" value="flag" <?php checked( $mode, 'flag' ); ?>>
                        <strong>Flag</strong> — count the visit, but mark the visitor as a suspected bot for you to review (recommended)</label>
                    <label style="display:block;"><input type="radio" name="greenorb_statistics_dc_mode" value="exclude" <?php checked( $mode, 'exclude' ); ?>>
                        <strong>Exclude</strong> — leave these visits out of your statistics</label>
                </p>
                <p class="description greenorb-desc--mb">
                    A real person using a VPN can come from these networks too, which is why Flag is the safer choice.
                    People behind Apple iCloud Private Relay or Cloudflare WARP are never treated as data-centre traffic.
                </p>

                <p style="margin:.8em 0 .3em;"><strong>Network database</strong> —
                    <?php if ( $age === null ) : ?>
                        not downloaded yet.
                    <?php else : ?>
                        <?php $updated_on = $updated !== '' ? mysql2date( 'j M Y', $updated ) : false; ?>
                        installed<?php echo $updated_on ? ', updated ' . esc_html( $updated_on ) : ''; ?>.
                    <?php endif; ?>
                </p>
                <?php if ( $enabled && $age === null ) : ?>
                <p class="description greenorb-desc--mb">⚠️ The check is switched on but the database isn't downloaded, so nothing is being checked yet.</p>
                <?php elseif ( ! $enabled && $age !== null ) : ?>
                <p class="description greenorb-desc--mb">The database is downloaded, but the check is switched off. Tick <strong>Check which network each visitor comes from</strong> above and save to start using it.</p>
                <?php endif; ?>
                <p style="margin:0 0 .4em;">
                    <button type="submit" class="button button-secondary" formaction="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" name="action" value="greenorb_statistics_dc_download">
                        ⬇ <?php echo $age === null ? 'Download the network database' : 'Download it again'; ?>
                    </button>
                </p>
                <p class="description greenorb-desc--mb">
                    DB-IP's free <em>IP to ASN Lite</em> database (a 5 MB download, published monthly under CC BY 4.0) from
                    <code>download.db-ip.com</code>. Nothing is downloaded until you press the button. Lookups happen on
                    your own server, and the network isn't stored.
                    Network data by <a href="https://db-ip.com" target="_blank" rel="noopener noreferrer">DB-IP</a>.
                </p>
                <label style="display:block;margin:.2em 0 .6em;">
                    <input type="checkbox" name="greenorb_statistics_dc_auto_update" value="1" <?php checked( $auto ); ?>>
                    Keep the network database up to date automatically (checks weekly, downloads once a month)
                </label>
                <p style="margin:0 0 .3em;">Or upload it yourself, if your host blocks downloads (<code>.mmdb</code> or <code>.mmdb.gz</code>):</p>
                <p style="margin:0 0 .8em;">
                    <input type="file" name="greenorb_statistics_dc_file" accept=".mmdb,.gz">
                    <button type="submit" class="button button-secondary" formaction="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" formenctype="multipart/form-data" name="action" value="greenorb_statistics_dc_upload">⬆ Upload</button>
                </p>

                <p style="margin:.4em 0 .2em;"><label for="greenorb_statistics_dc_extra_asns"><strong>Extra networks to treat as data centres</strong></label></p>
                <textarea id="greenorb_statistics_dc_extra_asns" name="greenorb_statistics_dc_extra_asns" rows="3" class="greenorb-textarea-mono" placeholder="AS12345"><?php echo esc_textarea( $extra ); ?></textarea>
                <p class="description">Network numbers, one per line (for example <code>AS12345</code>).</p>

                <details style="margin-top:.6em;">
                    <summary>Networks already included (<?php echo (int) count( self::BUILT_IN ); ?>)</summary>
                    <p class="description" style="columns:2;margin-top:.4em;">
                        <?php foreach ( self::BUILT_IN as $asn => $name ) : ?>
                            AS<?php echo (int) $asn; ?> — <?php echo esc_html( $name ); ?><br>
                        <?php endforeach; ?>
                    </p>
                </details>
            </td>
        </tr>
        <?php
    }
}
