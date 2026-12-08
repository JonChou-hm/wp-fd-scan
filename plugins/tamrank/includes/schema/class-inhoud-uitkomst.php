<?php
/**
 * Content outcome of the background check (1.3.11).
 *
 * A visitor's page load never reads the page itself. After a save, and later
 * in a background sweep, TamRank opens the page once as a logged-out visitor
 * (a loopback on this site's own host). That one render runs the late route
 * of the renderer unchanged, proof included, and keeps only what the graph
 * took from the content, as one post meta row of at most 64 KB. A visitor's
 * response reads that row, which WordPress already loaded with the post, and
 * nothing else; without a valid row the content-derived nodes are left out.
 *
 * @package TamRank
 * @subpackage Schema
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TAMRANK_Inhoud_Uitkomst {

    /** Post meta holding the outcome row. Protected: out of REST and the custom fields panel. */
    const META = '_tamrank_inhoud_uitkomst';

    /** Post meta holding only the status of the row ('ok', 'geen', 'fout'), so it can be counted. */
    const STATUS_META = '_tamrank_inhoud_status';

    /** Post meta holding the last failed attempt: time, reason, count (back-off). */
    const POGING_META = '_tamrank_inhoud_poging';

    /**
     * Post meta marking a post whose check waits for the sweep (1.3.12): the
     * time it was queued. A save beyond PLAN_MAX in one request, or a check
     * event beyond the run budget in one cron request, lands here instead of
     * in its own cron event.
     */
    const WACHT_META = '_tamrank_inhoud_wacht';

    /** Separate check events one request plans; the rest waits for the sweep. */
    const PLAN_MAX = 5;

    /**
     * Autoloaded option: generation counter. Stored in each row apart from the
     * key: a row of an older generation is still served, the sweep renews it.
     */
    const GENERATIE = 'tamrank_inhoud_generatie';

    /** Option: plugin version the outcomes were last invalidated for. */
    const VERSIE_OPTIE = 'tamrank_inhoud_versie';

    /** Option: the outcome revision (UITKOMST_REVISIE) the stored rows were made under. */
    const REVISIE_OPTIE = 'tamrank_inhoud_revisie';

    /**
     * Revision of what a check stores, part of every key. Up to 1.3.11 the key
     * held the plugin version, so every update took the content-based schema
     * of every page away until the sweep reached it (about 10 hours per 1,000
     * posts). From 1.3.12 an update keeps the stored outcomes in place while
     * the sweep renews them, unless this revision changed.
     *
     * Raise it (to the version that raises it) only when a value a visitor
     * would read from an older row may not be served any more: a fix that
     * stops content from leaking into the graph, or a stored value the visit
     * can no longer read. It starts at '1.3.11'. The key of 1.3.11 itself
     * also held the PRO version and the generation: its rows are matched by
     * that formula until the sweep renews them (OUDE_VERSIE, oud()).
     */
    const UITKOMST_REVISIE = '1.3.11';

    /**
     * The version whose key also held the TamRank PRO version and the
     * generation (up to and including 1.3.11). Its rows carry no 'generatie'.
     */
    const OUDE_VERSIE = '1.3.11';

    /**
     * Autoloaded option: the PRO version and the generation a 1.3.11 row was
     * keyed with, fixed by the first version check after the update from
     * 1.3.11. Until the sweep renews them, those rows keep being served.
     */
    const OUD_OPTIE = 'tamrank_inhoud_1311';

    /** Option: progress of the current sweep round. */
    const RONDE_OPTIE = 'tamrank_inhoud_ronde';

    /** Option: the last background check that ran, for Site Health. */
    const LAATSTE_OPTIE = 'tamrank_inhoud_laatste';

    /** Option: the site looked closed to visitors (coming-soon, maintenance, a login), since. */
    const NIET_PUBLIEK_OPTIE = 'tamrank_inhoud_niet_publiek';

    /** Option: the site went live; the audit page starts the full scan once, on an admin's next visit. */
    const SCAN_NA_LIVE_OPTIE = 'tamrank_inhoud_scan_na_live';

    /**
     * Failed posts still to be put back in the queue after "Check again"
     * (1.3.14): the sweep finishes the job when the browser does not.
     */
    const HERHAAL_OPTIE = 'tamrank_inhoud_herhaal';

    /**
     * Failed posts put back in the queue per query of herhaal_mislukte().
     */
    const HERHAAL_PORTIE = 250;

    /** Format version of the row. */
    const FORMAAT = 1;

    /** Default time to live of an outcome without an edit: 7 days. */
    const STANDAARD_TTL = 604800;

    /** Default ceiling of the serialized row: 64 KB. */
    const STANDAARD_MAX = 65536;

    /** Cron hook: one check of one post. */
    const PROEF_HOOK = 'tamrank_proef_bericht';

    /** Cron hook: the sweep. One recurring event (1.3.14), see plan_veeg(). */
    const VEEG_HOOK = 'tamrank_proef_veeg';

    /** Recurring schedule of the sweep's event: TamRank_Cron::SCHEDULE_SWEEP (every 5 minutes). */
    const VEEG_SCHEMA = 'tamrank_sweep';

    /** Option: when the next real sweep run is due (timestamp). Not autoloaded. */
    const VEEG_TIJD_OPTIE = 'tamrank_proef_veeg_tijd';

    /**
     * Seconds a tick of the recurring event may come before the due time and
     * still run: the tick after a run comes 5 minutes after that run's tick,
     * while the run planned "in 5 minutes" from its end.
     */
    const VEEG_SPELING = 60;

    /** Seconds after a sweep run's time budget by which a started check must end. */
    const VEEG_MARGE = 5;

    /**
     * Revision of the schema detection. Raise it by one whenever the detector
     * or the engine reads pages differently, also within one plugin version;
     * every automatic outcome stored under a lower revision is detected again
     * by the background sweep, without a save.
     *
     * 2 (1.3.12): every price on the page into offers, the product name when
     * the title is only a plan name, and the editor's hint per type.
     */
    const HERKENNER_REVISIE = 2;

    /** Seconds a sweep run must have left to start a detection: its own page fetch may take 15 s. */
    const HERKEN_RESERVE = 15;

    /** Query parameter of the check's own request. */
    const PROEF_PARAM = 'tamrank_proef';

    /** Response header the check's own request carries. */
    const PROEF_HEADER = 'X-TamRank-Proef';

    /** Prefix of the check transients: one per check (see proef_transient()). */
    const PROEF_TRANSIENT = 'tamrank_proef_';

    /**
     * Valid outcome values per post for this request.
     *
     * @var array
     */
    private static $voor_cache = array();

    /**
     * Theme part of the key, once per request.
     *
     * @var string|null
     */
    private static $thema = null;

    /**
     * Key parts of 1.3.11 for this request (oud()): null unknown, false none.
     *
     * @var array|false|null
     */
    private static $oud = null;

    /**
     * End (microtime) of the sweep run in this request, or null outside one.
     *
     * @var float|null
     */
    private static $grens = null;

    /**
     * Check events this request planned (plan_proef()).
     *
     * @var int
     */
    private static $gepland = 0;

    /**
     * Separate check events this request ran, and when the first started.
     *
     * @var array { aantal, begin }
     */
    private static $los = array( 'aantal' => 0, 'begin' => 0.0 );

    /**
     * Hooks of the background check. Visitor requests only get read access.
     */
    public static function init() {
        add_action( self::PROEF_HOOK, array( __CLASS__, 'proef_uit_cron' ) );
        add_action( self::VEEG_HOOK, array( __CLASS__, 'veeg' ) );
        // A run whose checks met a server error or a login: is the site closed?
        add_action( 'tamrank_content_check_sweep', array( __CLASS__, 'na_veeg_run' ) );

        // A save: one check, 10 s later, never inside the save itself.
        add_action( 'tamrank_schema_gedetecteerd', array( __CLASS__, 'na_detectie' ), 10, 2 );
        // Saved without a user who may edit the post (a scheduled post going
        // live in WP-Cron, WP-CLI without --user, an import): the detection
        // does not run then, so the same check is planned here.
        add_action( 'wp_after_insert_post', array( __CLASS__, 'na_opslaan_zonder_gebruiker' ), 10, 2 );
        // A choice saved over AJAX changes the key without post_modified_gmt.
        add_action( 'added_post_meta', array( __CLASS__, 'na_meta' ), 10, 3 );
        add_action( 'updated_post_meta', array( __CLASS__, 'na_meta' ), 10, 3 );
        add_action( 'deleted_post_meta', array( __CLASS__, 'na_meta' ), 10, 3 );

        // Everything that changes what any page looks like: a new generation.
        add_action( 'switch_theme', array( __CLASS__, 'nieuwe_generatie' ) );
        // TamRank PRO does not change the schema output: switching or updating
        // it starts no round.
        add_action( 'upgrader_process_complete', array( __CLASS__, 'na_upgrade' ), 10, 2 );
        add_action( 'activated_plugin', array( __CLASS__, 'na_plugin_wissel' ) );
        add_action( 'deactivated_plugin', array( __CLASS__, 'na_plugin_wissel' ) );
        add_action( 'update_option_tamrank_schema_global_settings', array( __CLASS__, 'nieuwe_generatie' ) );
        add_action( 'update_option_tamrank_schema_templates', array( __CLASS__, 'nieuwe_generatie' ) );
        // The first save of a setting adds the option: update_option_* does not fire then.
        add_action( 'add_option_tamrank_schema_global_settings', array( __CLASS__, 'nieuwe_generatie' ) );
        add_action( 'add_option_tamrank_schema_templates', array( __CLASS__, 'nieuwe_generatie' ) );
        add_action( 'add_option_WPLANG', array( __CLASS__, 'nieuwe_generatie' ) );
        add_action( 'update_option_WPLANG', array( __CLASS__, 'nieuwe_generatie' ) );
        add_action( 'save_post_wp_block', array( __CLASS__, 'na_blok' ), 10, 3 );

        // After an update the catch-up round starts by itself; never on a visit.
        // An automatic or WP-CLI update runs the old code at
        // upgrader_process_complete, so the next admin, cron or WP-CLI request
        // compares the version.
        add_action( 'admin_init', array( __CLASS__, 'controleer_versie' ) );
        add_action( 'wp_loaded', array( __CLASS__, 'controleer_versie_buiten_beheer' ) );
    }

    // ------------------------------------------------------------------
    // Key, row, accessor
    // ------------------------------------------------------------------

    /**
     * The key without the locale: everything a row depends on that a cron run
     * can read as well. Only values WordPress already loaded with the post.
     *
     * @param WP_Post $post Post object.
     * @return string sha256.
     */
    public static function basis( WP_Post $post ) {
        return self::basis_van( $post, null );
    }

    /**
     * The base as the key formula of 1.3.11 had it: with the PRO version and
     * the generation (see oud()).
     *
     * @param WP_Post $post Post object.
     * @param array   $oud  { generatie, pro }.
     * @return string sha256.
     */
    private static function basis_1311( WP_Post $post, array $oud ) {
        return self::basis_van( $post, $oud );
    }

    /**
     * The base of the current formula, or of 1.3.11's when $oud is given.
     *
     * @param WP_Post    $post Post object.
     * @param array|null $oud  { generatie, pro } of 1.3.11, or null.
     * @return string sha256.
     */
    private static function basis_van( WP_Post $post, $oud ) {
        $meta = array();
        foreach ( (array) get_post_meta( $post->ID ) as $naam => $waarden ) {
            $naam = (string) $naam;
            if ( 0 !== strpos( $naam, '_tamrank_schema_' ) && 0 !== strpos( $naam, 'tamrank_schema_' ) ) {
                continue;
            }
            if ( TAMRANK_RENDERED_SOURCE_META === $naam || '_tamrank_schema_added_unverified' === $naam ) {
                continue;
            }
            $waarde = implode( "\0", array_map( 'strval', (array) $waarden ) );
            if ( '_tamrank_schema_auto_details' === $naam && strlen( $waarde ) >= 4096 ) {
                $waarde = 'len:' . strlen( $waarde );
            }
            $meta[ $naam ] = $waarde;
        }
        ksort( $meta, SORT_STRING );

        $eigen = '' !== (string) get_post_meta( $post->ID, '_tam_rank_meta_description', true ) ? 1 : 0;
        if ( null !== $oud ) {
            // Byte for byte the array of 1.3.11, in its order.
            $delen = array(
                'v'          => self::FORMAAT,
                'gewijzigd'  => (string) $post->post_modified_gmt,
                'wachtwoord' => '' !== (string) $post->post_password ? 1 : 0,
                'tamrank'    => self::OUDE_VERSIE,
                'pro'        => (string) $oud['pro'],
                'thema'      => self::thema(),
                'generatie'  => (int) $oud['generatie'],
                'meta'       => hash( 'sha256', serialize( $meta ) ),
                'eigen_beschrijving' => $eigen,
            );
            return hash( 'sha256', serialize( $delen ) );
        }
        $delen = array(
            'v'          => self::FORMAAT,
            'gewijzigd'  => (string) $post->post_modified_gmt,
            'wachtwoord' => '' !== (string) $post->post_password ? 1 : 0,
            'tamrank'    => self::UITKOMST_REVISIE,
            'thema'      => self::thema(),
            'meta'       => hash( 'sha256', serialize( $meta ) ),
            'eigen_beschrijving' => $eigen,
        );
        return hash( 'sha256', serialize( $delen ) );
    }

    /**
     * The full key: the base plus the locale of this request.
     *
     * @param WP_Post $post Post object.
     * @return string sha256.
     */
    public static function sleutel( WP_Post $post ) {
        return hash( 'sha256', self::basis( $post ) . '|' . determine_locale() );
    }

    /**
     * The PRO version and the generation 1.3.11 keyed its served rows with,
     * or null when no row of 1.3.11 may be served.
     *
     * Fixed by the first version check after the update (OUD_OPTIE). Before
     * that check (a visit right after the update, which only reads) they are
     * worked out the same way as the check does.
     *
     * @return array|null { generatie, pro }
     */
    public static function oud() {
        if ( null !== self::$oud ) {
            return false === self::$oud ? null : self::$oud;
        }
        self::$oud = false;
        $vast      = get_option( self::OUD_OPTIE );
        if ( is_array( $vast ) && isset( $vast['generatie'], $vast['pro'] ) ) {
            self::$oud = array( 'generatie' => (int) $vast['generatie'], 'pro' => (string) $vast['pro'] );
        } elseif ( self::OUDE_VERSIE === get_option( self::VERSIE_OPTIE ) ) {
            self::$oud = self::oud_nu();
        }
        return false === self::$oud ? null : self::$oud;
    }

    /**
     * The PRO version and the generation 1.3.11 served with just before this
     * version took over. 1.3.11 runs its own hook at upgrader_process_complete
     * in the update request itself and raises the generation there, starting a
     * round in its own format (no 'schema_blijft'). Only that round, started
     * after these files were written and not touched by any sweep run since,
     * lowers the generation by one. In any other case the generation stays:
     * a row of another generation then does not match and is not served.
     *
     * @return array { generatie, pro }
     */
    private static function oud_nu() {
        $generatie = self::generatie();
        $ronde     = get_option( self::RONDE_OPTIE );
        $geschreven = (int) @filemtime( __FILE__ ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false (0) when unknown: then no lowering.
        if ( $geschreven > 0 && is_array( $ronde ) && ! array_key_exists( 'schema_blijft', $ronde )
            && isset( $ronde['start'] ) && (int) $ronde['start'] >= $geschreven
            && empty( $ronde['cursor'] ) && empty( $ronde['bekeken'] ) && empty( $ronde['klaar'] ) ) {
            --$generatie;
        }
        return array(
            'generatie' => $generatie,
            'pro'       => defined( 'TAM_RANK_PRO_VERSION' ) ? (string) TAM_RANK_PRO_VERSION : '',
        );
    }

    /**
     * Is this a row of 1.3.11 (no generation stored) whose key matches the
     * 1.3.11 formula for this request?
     *
     * @param array   $rij  Row.
     * @param WP_Post $post Post object.
     * @return bool
     */
    private static function is_oude_sleutel( array $rij, WP_Post $post ) {
        if ( array_key_exists( 'generatie', $rij ) ) {
            return false;
        }
        $oud = self::oud();
        if ( null === $oud ) {
            return false;
        }
        return hash_equals( $rij['sleutel'], hash( 'sha256', self::basis_1311( $post, $oud ) . '|' . determine_locale() ) );
    }

    /**
     * Stylesheet, template and theme version.
     *
     * @return string
     */
    private static function thema() {
        if ( null === self::$thema ) {
            $thema       = wp_get_theme();
            self::$thema = get_stylesheet() . '|' . get_template() . '|' . (string) $thema->get( 'Version' );
        }
        return self::$thema;
    }

    /**
     * Time to live of an outcome without an edit, in seconds.
     *
     * @return int
     */
    public static function ttl() {
        /**
         * Filter how long a content outcome counts as fresh without an edit.
         * An expired outcome with a matching key is served until the sweep
         * renews it, for at most one day longer.
         *
         * @since 1.3.11
         * @param int $ttl Seconds, default 7 days.
         */
        return max( HOUR_IN_SECONDS, (int) apply_filters( 'tamrank_content_outcome_ttl', self::STANDAARD_TTL ) );
    }

    /**
     * Ceiling of the serialized row, in bytes.
     *
     * @return int
     */
    public static function max_bytes() {
        /**
         * Filter the largest content outcome kept per post, in bytes of the
         * serialized row. Over it the outcome is not kept (status 'geen').
         *
         * @since 1.3.11
         * @param int $bytes Default 64 KB.
         */
        return max( 1024, (int) apply_filters( 'tamrank_content_outcome_max_bytes', self::STANDAARD_MAX ) );
    }

    /**
     * The stored row of a post, or null.
     *
     * @param int $post_id Post ID.
     * @return array|null
     */
    public static function rij( $post_id ) {
        $rij = get_post_meta( (int) $post_id, self::META, true );
        return is_array( $rij ) && isset( $rij['v'] ) ? $rij : null;
    }

    /**
     * The generation now.
     *
     * @return int
     */
    public static function generatie() {
        return (int) get_option( self::GENERATIE, 0 );
    }

    /**
     * What a visitor's response may use: the stored values when the key of
     * this request matches, the row is not older than TTL plus one day and
     * tamrank_schema_render_late is on. Otherwise null: no content-derived
     * nodes (the same as tamrank_schema_render_late off). A row of an older
     * generation is still used: the key covers the post, its schema meta,
     * the plugin version and the theme, and the sweep renews the row.
     *
     * Reads only the post meta WordPress loaded with the post: no query.
     *
     * @param WP_Post $post Post object.
     * @return array|null
     */
    public static function voor( WP_Post $post ) {
        $id = (int) $post->ID;
        if ( array_key_exists( $id, self::$voor_cache ) ) {
            return self::$voor_cache[ $id ];
        }
        self::$voor_cache[ $id ] = null;

        /** This filter is documented in includes/schema/class-schema-render.php */
        if ( ! apply_filters( 'tamrank_schema_render_late', true, $post ) ) {
            return null;
        }
        $rij = self::rij( $id );
        if ( null === $rij || self::FORMAAT !== (int) $rij['v'] || 'ok' !== ( isset( $rij['status'] ) ? $rij['status'] : '' ) || ! isset( $rij['waarden'] ) || ! is_array( $rij['waarden'] ) ) {
            return null;
        }
        if ( (int) $rij['gemaakt'] + self::ttl() + DAY_IN_SECONDS < time() ) {
            return null;
        }
        if ( ! is_string( $rij['sleutel'] ) || '' === $rij['sleutel'] ) {
            return null;
        }
        // A row of 1.3.11 keeps being served after the update from 1.3.11
        // while its own key formula still matches (oud()).
        if ( ! hash_equals( $rij['sleutel'], self::sleutel( $post ) ) && ! self::is_oude_sleutel( $rij, $post ) ) {
            return null;
        }
        self::$voor_cache[ $id ] = $rij['waarden'];
        return $rij['waarden'];
    }

    /**
     * Forget what this request read (a row was just written).
     *
     * @param int $post_id Post ID.
     */
    public static function vergeet( $post_id ) {
        unset( self::$voor_cache[ (int) $post_id ] );
    }

    /**
     * Does this row still describe the post as it is now (cron view: the base,
     * not the locale), checked in the current generation?
     *
     * @param array|null $rij  Row.
     * @param WP_Post    $post Post object.
     * @return bool
     */
    public static function rij_klopt( $rij, WP_Post $post ) {
        return self::basis_klopt( $rij, $post ) && isset( $rij['generatie'] ) && (int) $rij['generatie'] === self::generatie();
    }

    /**
     * Does this row's base match the post, whatever its generation?
     *
     * @param array|null $rij  Row.
     * @param WP_Post    $post Post object.
     * @return bool
     */
    public static function basis_klopt( $rij, WP_Post $post ) {
        if ( ! is_array( $rij ) || ! isset( $rij['basis'] ) || ! is_string( $rij['basis'] ) ) {
            return false;
        }
        if ( hash_equals( $rij['basis'], self::basis( $post ) ) ) {
            return true;
        }
        // A row of 1.3.11 that is still served (see voor()). It has no
        // generation, so rij_klopt() stays false and the sweep renews it.
        $oud = array_key_exists( 'generatie', $rij ) ? null : self::oud();
        return null !== $oud && hash_equals( $rij['basis'], self::basis_1311( $post, $oud ) );
    }

    /**
     * Write a row. Over the ceiling the copied text is shortened first; still
     * over it, the row becomes 'geen' with reason 'te-groot' (fail closed).
     * A changed outcome purges the post caches and announces itself.
     *
     * @param int   $post_id Post ID.
     * @param array $rij     Row.
     * @return array The row as stored.
     */
    public static function schrijf( $post_id, array $rij ) {
        $post_id = (int) $post_id;
        $rij     = self::binnen_plafond( $rij );
        $vorige  = self::rij( $post_id );

        // The metadata API unslashes what it is given; wp_slash() keeps the values exact.
        update_post_meta( $post_id, self::META, wp_slash( $rij ) );
        update_post_meta( $post_id, self::STATUS_META, $rij['status'] );
        self::vergeet( $post_id );

        $veranderd = null === $vorige
            || ( isset( $vorige['status'] ) ? $vorige['status'] : '' ) !== $rij['status']
            || serialize( isset( $vorige['waarden'] ) ? $vorige['waarden'] : array() ) !== serialize( $rij['waarden'] )
            || ( isset( $vorige['sleutel'] ) ? $vorige['sleutel'] : '' ) !== $rij['sleutel'];
        if ( $veranderd ) {
            clean_post_cache( $post_id );
            // Breeze hooks neither clean_post_cache nor the action below, so a
            // copy cached before the check stayed up to its TTL. Breeze 2.4+
            // purges this one post through its own action.
            if ( defined( 'BREEZE_VERSION' ) ) {
                do_action( 'purge_post_cache', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's action, not ours.
            }
            /**
             * Fires after the stored content outcome of a post changed, so a
             * page cache can purge the page.
             *
             * @since 1.3.11
             * @param int $post_id Post ID.
             */
            do_action( 'tamrank_content_outcome_updated', $post_id );
        }
        return $rij;
    }

    /**
     * Keep the row under the ceiling: shorten 'tekst' (the only copied text),
     * else 'geen' / 'te-groot'.
     *
     * @param array $rij Row.
     * @return array
     */
    private static function binnen_plafond( array $rij ) {
        $max   = self::max_bytes();
        $grootte = strlen( serialize( $rij ) );
        if ( $grootte <= $max ) {
            return $rij;
        }
        if ( isset( $rij['waarden']['tekst'] ) && is_string( $rij['waarden']['tekst'] ) ) {
            $teveel = $grootte - $max + 64;
            $tekst  = $rij['waarden']['tekst'];
            $lengte = max( 0, strlen( $tekst ) - $teveel );
            $kort   = function_exists( 'mb_strcut' ) ? mb_strcut( $tekst, 0, $lengte, 'UTF-8' ) : self::utf8_kort( $tekst, $lengte );
            $rij['waarden']['tekst'] = $kort;
            if ( strlen( serialize( $rij ) ) <= $max ) {
                return $rij;
            }
        }
        $rij['status']  = 'geen';
        $rij['reden']   = 'te-groot';
        $rij['waarden'] = array();
        return $rij;
    }

    /**
     * Cut a UTF-8 string at a byte length without splitting a character.
     *
     * @param string $tekst  Text.
     * @param int    $lengte Byte length.
     * @return string
     */
    private static function utf8_kort( $tekst, $lengte ) {
        $tekst = substr( $tekst, 0, $lengte );
        while ( '' !== $tekst && ( ord( substr( $tekst, -1 ) ) & 0xC0 ) === 0x80 ) {
            $tekst = substr( $tekst, 0, -1 );
        }
        if ( '' !== $tekst && ord( substr( $tekst, -1 ) ) >= 0xC0 ) {
            $tekst = substr( $tekst, 0, -1 );
        }
        return $tekst;
    }

    // ------------------------------------------------------------------
    // The check's own request (server side)
    // ------------------------------------------------------------------

    /**
     * Is this request the check of the queried post? Only with the right
     * one-time token, as GET, without cookies sent by the requester, logged
     * out, for the post of the token, and only for a published post. The
     * token is used up on a match; a wrong token leaves a running check alone.
     *
     * A request without the parameter costs nothing; with it, at most one
     * transient lookup. Nothing is written for a visitor.
     *
     * @param WP_Post $doel Queried post.
     * @return array|null { proef_id, gewijzigd } or null.
     */
    public static function open_poort( WP_Post $doel ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a one-time token checked with hash_equals() against a transient; no state change for the requester.
        if ( ! isset( $_GET[ self::PROEF_PARAM ] ) || ! is_string( $_GET[ self::PROEF_PARAM ] ) || isset( $_GET['tamrank_skip_schema'] ) ) {
            return null;
        }
        // Compared, never stored or printed: only an exact GET and a 32-digit hex token pass.
        $methode = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- strict comparison below.
        if ( 'GET' !== $methode || self::stuurde_cookies() || is_user_logged_in() ) {
            return null;
        }
        $token = wp_unslash( $_GET[ self::PROEF_PARAM ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only a 32-digit hex string passes the check below.
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
            return null;
        }
        $sleutel    = self::proef_transient( $doel->ID, hash( 'sha256', $token ) );
        $opgeslagen = get_transient( $sleutel );
        if ( ! is_array( $opgeslagen ) || empty( $opgeslagen['hash'] ) || ! is_string( $opgeslagen['hash'] ) ) {
            return null;
        }
        if ( ! hash_equals( $opgeslagen['hash'], hash( 'sha256', $token ) ) ) {
            return null;
        }
        if ( (int) $opgeslagen['post'] !== (int) $doel->ID || 'publish' !== $doel->post_status ) {
            return null;
        }
        delete_transient( $sleutel );
        return array(
            'proef_id'  => (string) $opgeslagen['proef_id'],
            'gewijzigd' => (string) $opgeslagen['gewijzigd'],
        );
    }

    /**
     * Did the requester itself send cookies? Read from the raw Cookie header,
     * not from $_COOKIE: plugins write into $_COOKIE on the server (WPML puts
     * its language cookie there on every front-end request), and those say
     * nothing about who is asking. The check itself sends no cookies; any
     * cookie in the header means a visitor whose page may be personal.
     *
     * Every SAPI that fills $_COOKIE from the request takes it from this same
     * header, so a request with cookies never passes with an empty one.
     *
     * @since 1.3.17
     * @return bool
     */
    private static function stuurde_cookies() {
        if ( ! isset( $_SERVER['HTTP_COOKIE'] ) ) {
            return false;
        }
        // Only tested for being empty, never stored or printed.
        $kop = $_SERVER['HTTP_COOKIE']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- only checked for emptiness.
        return ! is_string( $kop ) || '' !== trim( $kop );
    }

    /**
     * Name of the transient of one check: per post and per token, so two
     * checks of the same post that run at the same time (cron and "Check
     * now", two WP-CLI calls) never overwrite or delete each other's token.
     *
     * @param int    $post_id Post ID.
     * @param string $hash    sha256 of the token.
     * @return string
     */
    public static function proef_transient( $post_id, $hash ) {
        return self::PROEF_TRANSIENT . (int) $post_id . '_' . substr( (string) $hash, 0, 32 );
    }

    /**
     * Mark the check's own response: the header the caller looks for, and no
     * page cache may keep it for visitors.
     *
     * @param array $proef From open_poort().
     */
    public static function markeer_respons( array $proef ) {
        if ( ! headers_sent() ) {
            header( self::PROEF_HEADER . ': ' . preg_replace( '/[^a-f0-9]/', '', $proef['proef_id'] ) );
            nocache_headers();
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-ecosystem standard constant read by caching plugins; must not be prefixed.
        }
    }

    /**
     * Write what the check's own render found, on shutdown, after every
     * buffer was flushed. Nothing when the post changed while it ran: the
     * sweep tries again.
     *
     * @param WP_Post $post    Post object.
     * @param array   $proef   From open_poort().
     * @param string  $status  'ok' or 'geen'.
     * @param string  $reden   Reason for 'geen'.
     * @param array   $waarden What the graph took from the content.
     */
    public static function sluit_proef( WP_Post $post, array $proef, $status, $reden, array $waarden ) {
        $nu = self::verse_wijziging( $post->ID );
        if ( $nu !== (string) $proef['gewijzigd'] || (string) $post->post_modified_gmt !== (string) $proef['gewijzigd'] ) {
            return;
        }
        $rij = self::schrijf( $post->ID, array(
            'v'        => self::FORMAAT,
            'sleutel'  => 'ok' === $status ? self::sleutel( $post ) : '',
            'basis'    => self::basis( $post ),
            'generatie' => self::generatie(),
            'gemaakt'  => time(),
            'proef_id' => (string) $proef['proef_id'],
            'status'   => 'ok' === $status ? 'ok' : 'geen',
            'reden'    => 'ok' === $status ? '' : (string) $reden,
            'waarden'  => 'ok' === $status ? $waarden : array(),
        ) );
        if ( 'ok' === $rij['status'] ) {
            delete_post_meta( $post->ID, self::POGING_META );
        }
    }

    /**
     * post_modified_gmt as the database has it now: the object cache may still
     * hold the post from the start of this request.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private static function verse_wijziging( $post_id ) {
        global $wpdb;
        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fresh value on purpose, see above.
    }

    // ------------------------------------------------------------------
    // The check (caller side: cron, AJAX, WP-CLI)
    // ------------------------------------------------------------------

    /**
     * Does this post need its own outcome at all? Only a published, public
     * post whose graph reads the page source.
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    public static function heeft_uitkomst_nodig( WP_Post $post ) {
        if ( 'publish' !== $post->post_status || ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) ) {
            return false;
        }
        $manager  = function_exists( 'tamrank_get_schema_manager' ) ? tamrank_get_schema_manager() : null;
        $renderer = $manager ? $manager->get_renderer() : null;
        $detector = class_exists( 'TAMRANK_Schema_Detector_Manager' ) ? TAMRANK_Schema_Detector_Manager::krijg_instantie() : null;
        if ( ! $renderer ) {
            return false;
        }
        // A public custom post type is never detected on save, but opening its
        // editor detects it, and up to 1.3.10 a visit then built that page's
        // FAQ from the stored detection (tamrank.com: docs and feature). Such a
        // post needs its outcome too; one without a detection reads nothing,
        // so it gets no loopback (1.3.12).
        if ( $detector && ! $detector->is_post_type_ondersteund( $post->post_type ) ) {
            if ( ! in_array( $post->post_type, self::posttypes(), true ) ) {
                return false;
            }
            if ( '' === (string) get_post_meta( $post->ID, '_tamrank_schema_auto_type', true ) && '1' !== (string) get_post_meta( $post->ID, '_tamrank_schema_manual_active', true ) ) {
                return false;
            }
        }
        return $renderer->leest_paginabron( $post );
    }

    /**
     * Run one check of one post: open it once as a logged-out visitor and let
     * that render store its outcome. The response itself is thrown away; only
     * its status code and header are read, then the stored row.
     *
     * @param int $post_id Post ID.
     * @return array { status, reden }
     */
    public static function proef( $post_id ) {
        $post = get_post( (int) $post_id );
        if ( ! $post instanceof WP_Post || ! self::heeft_uitkomst_nodig( $post ) ) {
            return array( 'status' => 'niet-nodig', 'reden' => '' );
        }
        if ( '' !== (string) $post->post_password ) {
            self::schrijf( $post->ID, self::lege_rij( $post, 'geen', 'afgeschermd' ) );
            return array( 'status' => 'geen', 'reden' => 'afgeschermd' );
        }

        $vorige   = self::rij( $post->ID );
        $begin    = time();
        $token    = bin2hex( random_bytes( 16 ) );
        $proef_id = bin2hex( random_bytes( 8 ) );
        $hash     = hash( 'sha256', $token );
        $sleutel  = self::proef_transient( $post->ID, $hash );
        set_transient( $sleutel, array(
            'hash'      => $hash,
            'proef_id'  => $proef_id,
            'gewijzigd' => (string) $post->post_modified_gmt,
            'post'      => (int) $post->ID,
        ), 120 );

        $reden = self::haal_op( $post, $token, $proef_id );
        delete_transient( $sleutel );

        if ( '' === $reden ) {
            wp_cache_delete( $post->ID, 'post_meta' );
            self::vergeet( $post->ID );
            $rij = self::rij( $post->ID );
            if ( null !== $rij && isset( $rij['proef_id'] ) && $proef_id === $rij['proef_id'] ) {
                self::onthoud_laatste( $rij['status'], $rij['reden'] );
                self::misschien_live( $vorige );
                return array( 'status' => $rij['status'], 'reden' => $rij['reden'] );
            }
            // Another check of the same post ran at the same time and wrote
            // last: its row describes this same state of the post. Only when
            // the post was not saved meanwhile: $post is the state at the
            // start, so a row of that state would read as current (1.3.12).
            if ( null !== $rij && ! empty( $rij['proef_id'] ) && (int) $rij['gemaakt'] >= $begin && self::verse_wijziging( $post->ID ) === (string) $post->post_modified_gmt && self::rij_klopt( $rij, $post ) ) {
                self::onthoud_laatste( $rij['status'], $rij['reden'] );
                return array( 'status' => $rij['status'], 'reden' => $rij['reden'] );
            }
            // The render ran but wrote nothing: the post changed meanwhile.
            return array( 'status' => 'gewijzigd', 'reden' => 'gewijzigd' );
        }

        self::mislukt( $post, $reden );
        self::onthoud_laatste( 'fout', $reden );
        return array( 'status' => 'fout', 'reden' => $reden );
    }

    /**
     * The loopback itself. Redirects are not followed blindly: one to the same
     * post gets the token again (at most three), one to another post or host
     * is a reason of its own.
     *
     * @param WP_Post $post     Post object.
     * @param string  $token    One-time token.
     * @param string  $proef_id Check ID.
     * @return string '' when the check's own render answered, else the reason.
     */
    private static function haal_op( WP_Post $post, $token, $proef_id ) {
        $geen_redirects = function () {
            return 0;
        };
        $gewisseld = false;
        add_filter( 'tamrank_self_fetch_max_redirects', $geen_redirects );
        try {
            $gewisseld = self::wpml_naar_taal_van( $post );
            $url       = get_permalink( $post );
            if ( ! is_string( $url ) || '' === $url ) {
                return 'geblokkeerd';
            }
            for ( $hop = 0; $hop <= 3; $hop++ ) {
                $antwoord = tam_rank_self_fetch( add_query_arg( self::PROEF_PARAM, $token, $url ), array(
                    'timeout'                     => 10,
                    'headers'                     => array( 'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8' ),
                    'tamrank_redirect_teruggeven' => true,
                ) );
                if ( is_wp_error( $antwoord ) ) {
                    $code = $antwoord->get_error_code();
                    if ( in_array( $code, array( 'tamrank_self_fetch_foreign', 'tamrank_self_fetch_offsite_redirect', 'tamrank_self_fetch_no_host' ), true ) ) {
                        return 'andere-host';
                    }
                    if ( false !== stripos( $antwoord->get_error_message(), 'timed out' ) || false !== stripos( $antwoord->get_error_message(), 'cURL error 28' ) ) {
                        return 'timeout';
                    }
                    return 'geblokkeerd';
                }
                $status = (int) wp_remote_retrieve_response_code( $antwoord );
                if ( $status >= 300 && $status <= 399 ) {
                    $locatie = wp_remote_retrieve_header( $antwoord, 'location' );
                    $locatie = is_array( $locatie ) ? (string) reset( $locatie ) : (string) $locatie;
                    if ( '' === $locatie ) {
                        return 'ander-object';
                    }
                    $volgende = WP_Http::make_absolute_url( $locatie, $url );
                    if ( ! tam_rank_url_is_own_host( $volgende, tam_rank_self_fetch_host() ) ) {
                        return 'andere-host';
                    }
                    $kaal = remove_query_arg( self::PROEF_PARAM, $volgende );
                    if ( (int) url_to_postid( $kaal ) !== (int) $post->ID ) {
                        return 'ander-object';
                    }
                    $url = $kaal;
                    continue;
                }
                if ( 401 === $status ) {
                    return 'auth';
                }
                if ( 403 === $status || 429 === $status ) {
                    return 'geblokkeerd';
                }
                if ( 404 === $status || 410 === $status ) {
                    return 'niet-gevonden';
                }
                if ( $status >= 500 ) {
                    return 'server';
                }
                if ( 200 !== $status ) {
                    return 'onverwacht';
                }
                // A 200 without this check's header came from a page cache.
                $kop = wp_remote_retrieve_header( $antwoord, strtolower( self::PROEF_HEADER ) );
                $kop = is_array( $kop ) ? (string) reset( $kop ) : (string) $kop;
                if ( $proef_id !== trim( $kop ) ) {
                    return 'pagecache';
                }
                return '';
            }
            return 'ander-object';
        } finally {
            remove_filter( 'tamrank_self_fetch_max_redirects', $geen_redirects );
            if ( $gewisseld ) {
                self::wpml_taal_terug();
            }
        }
    }

    /**
     * With WPML, make the post's own language the current one for the check.
     * WPML's default 'auto_adjust_ids' turns the ID of a translation into the
     * ID in the current language: in the sweep (default language) the
     * permalink of an English page was the Dutch page's URL, so the check
     * opened another post and read as pagecache. url_to_postid() of a
     * redirect target gets the same treatment.
     *
     * @since 1.3.17
     * @param WP_Post $post Post object.
     * @return bool True when the language was switched; undo with wpml_taal_terug().
     */
    private static function wpml_naar_taal_van( WP_Post $post ) {
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hooks; the names are WPML's, not ours.
        $nu = apply_filters( 'wpml_current_language', null );
        if ( ! is_string( $nu ) || '' === $nu ) {
            return false;
        }
        $taal = apply_filters( 'wpml_element_language_code', null, array(
            'element_id'   => (int) $post->ID,
            'element_type' => $post->post_type,
        ) );
        if ( ! is_string( $taal ) || '' === $taal || $taal === $nu ) {
            return false;
        }
        do_action( 'wpml_switch_language', $taal );
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return true;
    }

    /**
     * Undo wpml_naar_taal_van(). WPML keeps a stack of switches: null pops
     * this one, which restores the language and WPML's icl_language_switched
     * flag exactly. Switching to the old code would push a second frame and
     * leave the flag set for the rest of the request.
     *
     * @since 1.3.17
     */
    private static function wpml_taal_terug() {
        do_action( 'wpml_switch_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook.
    }

    /**
     * A failed check. It never replaces an outcome that still describes the
     * post: a loopback that hiccups once must not take the FAQ away. The
     * attempt, its reason and the back-off are kept apart.
     *
     * @param WP_Post $post  Post object.
     * @param string  $reden Reason.
     */
    private static function mislukt( WP_Post $post, $reden ) {
        $poging = get_post_meta( $post->ID, self::POGING_META, true );
        $aantal = is_array( $poging ) && isset( $poging['aantal'] ) ? (int) $poging['aantal'] + 1 : 1;
        update_post_meta( $post->ID, self::POGING_META, array(
            'tijd'   => time(),
            'reden'  => (string) $reden,
            'aantal' => $aantal,
        ) );
        // A valid outcome stays, also one of an older generation that is
        // still served; the back-off plans the next attempt.
        $rij = self::rij( $post->ID );
        if ( null !== $rij && 'ok' === $rij['status'] && self::basis_klopt( $rij, $post ) ) {
            return;
        }
        self::schrijf( $post->ID, self::lege_rij( $post, 'fout', $reden ) );
    }

    /**
     * A row without values, written outside the check's own render: its key
     * is empty, so a visitor never uses it.
     *
     * @param WP_Post $post   Post object.
     * @param string  $status 'geen' or 'fout'.
     * @param string  $reden  Reason.
     * @return array
     */
    private static function lege_rij( WP_Post $post, $status, $reden ) {
        return array(
            'v'        => self::FORMAAT,
            'sleutel'  => '',
            'basis'    => self::basis( $post ),
            'generatie' => self::generatie(),
            'gemaakt'  => time(),
            'proef_id' => '',
            'status'   => $status,
            'reden'    => (string) $reden,
            'waarden'  => array(),
        );
    }

    /**
     * Back-off after a failed check: 5 minutes, doubling up to 1 hour.
     *
     * @param int $post_id Post ID.
     * @return int Seconds to wait from the last attempt, 0 without one.
     */
    public static function wachttijd( $post_id ) {
        $poging = get_post_meta( (int) $post_id, self::POGING_META, true );
        if ( ! is_array( $poging ) || empty( $poging['aantal'] ) ) {
            return 0;
        }
        return (int) min( HOUR_IN_SECONDS, 5 * MINUTE_IN_SECONDS * pow( 2, max( 0, (int) $poging['aantal'] - 1 ) ) );
    }

    /**
     * Is the next check of this post still backed off?
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function in_backoff( $post_id ) {
        $poging = get_post_meta( (int) $post_id, self::POGING_META, true );
        return is_array( $poging ) && isset( $poging['tijd'] ) && (int) $poging['tijd'] + self::wachttijd( $post_id ) > time();
    }

    /**
     * Keep the last check's result for Site Health.
     *
     * @param string $status Status.
     * @param string $reden  Reason.
     */
    private static function onthoud_laatste( $status, $reden ) {
        update_option( self::LAATSTE_OPTIE, array( 'tijd' => time(), 'status' => (string) $status, 'reden' => (string) $reden ), false );
    }

    /**
     * Does this post need a new check now (cron view)?
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    public static function moet_proef( WP_Post $post ) {
        if ( ! self::heeft_uitkomst_nodig( $post ) ) {
            return false;
        }
        $rij = self::rij( $post->ID );
        if ( null === $rij || ! self::rij_klopt( $rij, $post ) || 'fout' === $rij['status'] ) {
            return ! self::in_backoff( $post->ID );
        }
        return (int) $rij['gemaakt'] + self::ttl() < time();
    }

    /**
     * A failed row of a post that no longer needs an outcome (it got its own
     * description, its FAQ went): the sweep never checks that post again, so
     * the row would count as a failure for ever and could keep the "not
     * public" notice up on a live site (1.3.17). The row goes, with its
     * attempt: the post is then as one that never needed a check (proef()
     * writes nothing for it either), and should it need one again, the
     * sweep checks it at once. The row's key is empty, so no visitor ever
     * used it: nothing served changes.
     *
     * @param WP_Post $post Post object.
     * @return bool Whether a row was removed.
     */
    private static function ruim_niet_nodig( WP_Post $post ) {
        $id = (int) $post->ID;
        if ( 'fout' !== (string) get_post_meta( $id, self::STATUS_META, true ) ) {
            return false;
        }
        // The sweep read this batch's meta at its start, and a run takes
        // seconds: meanwhile an editor may have removed the description and
        // "Check now" may have written a fresh row. Decide on the database as
        // it is now, never on that copy.
        wp_cache_delete( $id, 'post_meta' );
        wp_cache_delete( $id, 'posts' );
        $vers = get_post( $id );
        // One read: the status, the row and the attempt as they are now. The
        // cleanup decides on these and removes only these values, so what
        // another request saves meanwhile (schrijf(), mislukt()) stays
        // (Greptile #44 P1, #51 P1).
        $status     = (string) get_post_meta( $id, self::STATUS_META, true );
        $oud_rij    = get_post_meta( $id, self::META, true );
        $oud_poging = get_post_meta( $id, self::POGING_META, true );
        if ( ! $vers instanceof WP_Post || 'fout' !== $status || self::heeft_uitkomst_nodig( $vers ) ) {
            return false;
        }
        // The row first: a row that changed is a fresh check, and then nothing
        // goes. schrijf() writes the row before the status, so a row that is
        // no failure is a fresh outcome as well: it stays, the 'fout' status goes.
        $fout_rij = '' !== $oud_rij && ! ( is_array( $oud_rij ) && isset( $oud_rij['status'] ) && 'fout' !== $oud_rij['status'] );
        if ( $fout_rij && ! delete_post_meta( $id, self::META, wp_slash( $oud_rij ) ) ) {
            return false;
        }
        // Only a status that is still 'fout' goes.
        if ( ! delete_post_meta( $id, self::STATUS_META, 'fout' ) ) {
            return false;
        }
        // A failed check that landed between the two deletes found the status
        // still 'fout' (its write a no-op) and lost it: its fresh row gets it back.
        wp_cache_delete( $id, 'post_meta' );
        $nu = get_post_meta( $id, self::META, true );
        if ( is_array( $nu ) && isset( $nu['status'] ) && 'fout' === $nu['status'] ) {
            add_post_meta( $id, self::STATUS_META, 'fout', true );
        }
        if ( '' !== $oud_poging ) {
            delete_post_meta( $id, self::POGING_META, wp_slash( $oud_poging ) );
        }
        self::vergeet( $id );
        self::na_laatste_fout();
        return true;
    }

    /**
     * A failed row went without a check (ruim_niet_nodig()). With no failed
     * published post left, the last failed check (Site Health) and the note
     * that the site looked closed describe nothing any more (1.3.17).
     */
    private static function na_laatste_fout() {
        if ( self::fout_berichten( 1 ) ) {
            return;
        }
        $laatste = get_option( self::LAATSTE_OPTIE );
        if ( is_array( $laatste ) && isset( $laatste['status'] ) && 'fout' === $laatste['status'] ) {
            delete_option( self::LAATSTE_OPTIE );
        }
        delete_option( self::NIET_PUBLIEK_OPTIE );
    }

    /**
     * Does this post carry an automatic schema outcome that a new detection may
     * replace? Published, of a detected post type, with a stored automatic main
     * type, a source the storage reads as automatic, and nothing the user chose
     * or changed: no switched-off schema, no field overrides, no removed,
     * restored or answered card. Reads the meta directly: the storage's own
     * reader writes as a side effect.
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    public static function heeft_automatische_uitkomst( WP_Post $post ) {
        if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, self::posttypes(), true ) ) {
            return false;
        }
        $id = (int) $post->ID;
        if ( '' === (string) get_post_meta( $id, '_tamrank_schema_auto_type', true ) ) {
            return false;
        }
        $bron = (string) get_post_meta( $id, 'tamrank_schema_bron', true );
        if ( 'automatisch' !== $bron && ( '' !== $bron || '1' === (string) get_post_meta( $id, '_tamrank_schema_manual_active', true ) ) ) {
            return false;
        }
        if ( '0' === (string) get_post_meta( $id, 'tamrank_schema_enabled', true ) ) {
            return false;
        }
        // A hint (_tamrank_schema_hints, 1.3.12) is deliberately not in this
        // list: the page stays automatic under a hint and is detected again
        // after an upgrade like any other (Sam, 9 October).
        foreach ( array( 'tamrank_schema_overrides', '_tamrank_schema_added_dismissed', '_tamrank_schema_added_restored', '_tamrank_schema_added_answers' ) as $sleutel ) {
            if ( ! empty( get_post_meta( $id, $sleutel, true ) ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Does the sweep detect this post again: an automatic outcome stored under
     * a lower detection revision (HERKENNER_REVISIE)? An outcome without the
     * revision meta predates it and counts as revision 0.
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    public static function moet_herkennen( WP_Post $post ) {
        return (int) get_post_meta( $post->ID, '_tamrank_schema_auto_revisie', true ) < self::HERKENNER_REVISIE && self::heeft_automatische_uitkomst( $post );
    }

    /**
     * Detect a post again, then drop the separate check its detection planned
     * when the caller checks it itself right after (no second loopback).
     *
     * @param WP_Post $post Post object.
     * @return mixed The detection result, or null without a detector.
     */
    public static function herken( WP_Post $post ) {
        $detector = class_exists( 'TAMRANK_Schema_Detector_Manager' ) ? TAMRANK_Schema_Detector_Manager::krijg_instantie() : null;
        if ( ! $detector ) {
            return null;
        }
        $gepland = wp_next_scheduled( self::PROEF_HOOK, array( (int) $post->ID ) );
        $uit     = $detector->voer_detectie_uit( $post );
        if ( ! $gepland ) {
            wp_clear_scheduled_hook( self::PROEF_HOOK, array( (int) $post->ID ) );
        }
        return $uit;
    }

    // ------------------------------------------------------------------
    // Who starts a check
    // ------------------------------------------------------------------

    /**
     * After the detection of a save: one check in 10 s, as a cron event. The
     * second save_post of the block editor adds nothing.
     *
     * @param mixed   $resultaat Detection result.
     * @param WP_Post $post      Post object.
     */
    public static function na_detectie( $resultaat, $post ) {
        if ( $post instanceof WP_Post ) {
            self::plan_proef( $post );
        }
    }

    /**
     * A published post saved without a user who may edit it: the detection
     * stops on that (TAMRANK_Schema_Detector_Manager::bij_post_opslaan()),
     * so plan the check a save with such a user plans.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public static function na_opslaan_zonder_gebruiker( $post_id, $post ) {
        if ( $post instanceof WP_Post && 'publish' === $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
            self::plan_proef( $post );
        }
    }

    /**
     * A meta value the key depends on changed (also over AJAX, without a new
     * post_modified_gmt): plan a check.
     *
     * @param mixed  $meta_id  Meta ID(s).
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     */
    public static function na_meta( $meta_id, $post_id, $meta_key ) {
        $meta_key = (string) $meta_key;
        if ( '_tam_rank_meta_description' !== $meta_key && 0 !== strpos( $meta_key, '_tamrank_schema_' ) && 0 !== strpos( $meta_key, 'tamrank_schema_' ) ) {
            return;
        }
        if ( TAMRANK_RENDERED_SOURCE_META === $meta_key || '_tamrank_schema_added_unverified' === $meta_key ) {
            return;
        }
        $post = get_post( (int) $post_id );
        if ( $post instanceof WP_Post && 'revision' !== $post->post_type ) {
            self::plan_proef( $post );
        }
    }

    /**
     * Plan one check of a post in 10 s, unless one is planned already or a
     * row for this very state is less than a minute old. Past PLAN_MAX events
     * in one request (a bulk edit, an import, WP-CLI) the post waits for the
     * sweep instead, which checks it within its own budget (1.3.12): one
     * cron request never has hundreds of checks to run.
     *
     * @param WP_Post $post Post object.
     * @return bool Whether an event was planned.
     */
    public static function plan_proef( WP_Post $post ) {
        if ( wp_next_scheduled( self::PROEF_HOOK, array( (int) $post->ID ) ) || ! self::heeft_uitkomst_nodig( $post ) ) {
            return false;
        }
        $rij = self::rij( $post->ID );
        if ( null !== $rij && 'fout' !== $rij['status'] && (int) $rij['gemaakt'] > time() - MINUTE_IN_SECONDS && self::rij_klopt( $rij, $post ) ) {
            return false;
        }
        if ( self::$gepland >= self::PLAN_MAX ) {
            self::wacht( $post->ID );
            return false;
        }
        self::$gepland++;
        return (bool) wp_schedule_single_event( time() + 10, self::PROEF_HOOK, array( (int) $post->ID ) );
    }

    /**
     * Let a post's check wait for the sweep, and have the sweep come within a
     * minute.
     *
     * @param int $post_id Post ID.
     */
    private static function wacht( $post_id ) {
        if ( '' === (string) get_post_meta( (int) $post_id, self::WACHT_META, true ) ) {
            update_post_meta( (int) $post_id, self::WACHT_META, time() );
        }
        self::veeg_binnen_minuut();
    }

    /**
     * The next sweep run within a minute (an earlier one stays).
     */
    private static function veeg_binnen_minuut() {
        $grens    = time() + MINUTE_IN_SECONDS;
        $volgende = self::volgende_veeg();
        if ( $volgende && $volgende <= $grens ) {
            return;
        }
        $tijd = get_option( self::VEEG_TIJD_OPTIE, false );
        self::plan_veeg( false !== $tijd && (int) $tijd <= $grens ? (int) $tijd : $grens );
    }

    /**
     * When the next sweep run comes: the due time, or the recurring event's
     * next tick when that is later (a run starts at a tick). Inside a cron
     * request the event is not moved, so there only the due time counts.
     *
     * @return int|false Timestamp, false without the event.
     */
    private static function volgende_veeg() {
        $event = wp_next_scheduled( self::VEEG_HOOK );
        if ( ! $event ) {
            return false;
        }
        $tijd = get_option( self::VEEG_TIJD_OPTIE, false );
        if ( false === $tijd ) {
            return (int) $event;
        }
        return wp_doing_cron() ? (int) $tijd : max( (int) $event, (int) $tijd );
    }

    /**
     * Plan the next sweep run at $tijd (1.3.14). The sweep is one recurring
     * event every 5 minutes; the due time is an option that veeg() checks
     * first. Simultaneous WP-Cron requests race on the cron array, so a sweep
     * run never writes it: inside a cron request only the option changes and
     * the next tick (within 5 minutes) takes it. Outside one (admin, a save,
     * "check again") the event may be moved forward to keep "within a
     * minute". A missing event, or a single one left by 1.3.13, is (re)made
     * in any request.
     *
     * @param int $tijd Timestamp.
     */
    private static function plan_veeg( $tijd ) {
        $tijd = (int) $tijd;
        if ( (int) get_option( self::VEEG_TIJD_OPTIE, 0 ) !== $tijd ) {
            update_option( self::VEEG_TIJD_OPTIE, $tijd, false );
        }
        // The event never waits longer than one interval: the due time gates
        // the runs, so a run planned later from a cron request is not stuck
        // behind a far event.
        $eerst = min( $tijd, time() + 5 * MINUTE_IN_SECONDS );
        $event = wp_get_scheduled_event( self::VEEG_HOOK );
        if ( $event && self::VEEG_SCHEMA === $event->schedule && ( wp_doing_cron() || (int) $event->timestamp <= $eerst ) ) {
            return;
        }
        wp_clear_scheduled_hook( self::VEEG_HOOK );
        wp_schedule_event( $eerst, self::VEEG_SCHEMA, self::VEEG_HOOK );
    }

    /**
     * "Check again" on the dashboard (1.3.12): the failed posts lose their
     * back-off and wait for the sweep, which comes within a minute. All of
     * them (1.3.13): a queued post does not count as failed, so a partly
     * queued site would flip between the dashboard notices. In portions
     * within a time budget (1.3.14): with thousands of failed posts one
     * request ran out of time. The dashboard calls again while posts are
     * left; what a closed browser leaves, the next sweep run finishes.
     *
     * @param float $seconden Time budget of this call.
     * @return array { gedaan: posts queued by this call, over: failed posts not queued yet }
     */
    public static function herhaal_mislukte( $seconden = 5.0 ) {
        $begin  = microtime( true );
        $gedaan = 0;
        do {
            $ids = self::niet_wachtende_fouten( self::HERHAAL_PORTIE );
            if ( $ids ) {
                update_meta_cache( 'post', $ids );
            }
            $voor = $gedaan;
            foreach ( $ids as $id ) {
                delete_post_meta( $id, self::POGING_META );
                if ( '' === (string) get_post_meta( $id, self::WACHT_META, true ) ) {
                    update_post_meta( $id, self::WACHT_META, time() );
                }
                wp_cache_delete( $id, 'post_meta' );
                $gedaan++;
                if ( microtime( true ) - $begin >= $seconden ) {
                    break 2;
                }
            }
        } while ( count( $ids ) === self::HERHAAL_PORTIE && $gedaan > $voor );
        $over = self::niet_wachtende_fouten( 1, true );
        if ( $over > 0 ) {
            update_option( self::HERHAAL_OPTIE, time(), false );
        } else {
            delete_option( self::HERHAAL_OPTIE );
        }
        if ( $gedaan > 0 ) {
            self::veeg_binnen_minuut();
        }
        return array( 'gedaan' => $gedaan, 'over' => $over );
    }

    /**
     * Failed published posts that are not in the sweep's queue, newest first.
     *
     * @param int  $aantal At most this many.
     * @param bool $tel    Return how many there are instead.
     * @return int[]|int
     */
    private static function niet_wachtende_fouten( $aantal, $tel = false ) {
        $types = self::posttypes();
        if ( ! $types ) {
            return $tel ? 0 : array();
        }
        $query = new WP_Query( array(
            'post_type'        => $types,
            'post_status'      => 'publish',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin action and cron, failed posts only, in portions.
            'meta_query'       => array(
                'relation' => 'AND',
                array( 'key' => self::STATUS_META, 'value' => 'fout' ),
                array( 'key' => self::WACHT_META, 'compare' => 'NOT EXISTS' ),
            ),
            'orderby'          => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
            'fields'           => 'ids',
            'posts_per_page'   => (int) $aantal,
            'no_found_rows'    => ! $tel,
            'cache_results'    => false,
        ) );
        return $tel ? (int) $query->found_posts : array_map( 'intval', $query->posts );
    }

    /**
     * Posts waiting for the sweep, longest waiting first (at most 50).
     *
     * @return int[]
     */
    private static function wachtende() {
        global $wpdb;
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY CAST(meta_value AS UNSIGNED) ASC, post_id ASC LIMIT 50", self::WACHT_META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cron only, the queue of the sweep.
    }

    /**
     * A sweep run: check the waiting posts first, within the run's budget.
     *
     * @param array $budget  Budget of the run.
     * @param float $begin   Start of the run.
     * @param array $log     Log of the run, appended to.
     * @param float $langste Longest check of the run, updated.
     * @return int Checks done.
     */
    private static function werk_wachtrij( array $budget, $begin, array &$log, &$langste ) {
        $gedaan = 0;
        $ids    = self::wachtende();
        if ( $ids ) {
            update_meta_cache( 'post', $ids );
        }
        foreach ( $ids as $id ) {
            if ( $gedaan >= $budget['maximum'] || microtime( true ) - $begin >= $budget['seconden'] ) {
                break;
            }
            if ( $gedaan > 0 && microtime( true ) - $begin + $budget['tussen'] + $langste > $budget['seconden'] + self::VEEG_MARGE ) {
                break;
            }
            delete_post_meta( $id, self::WACHT_META );
            $post = get_post( $id );
            if ( ! $post instanceof WP_Post ) {
                continue;
            }
            if ( ! self::moet_proef( $post ) ) {
                self::ruim_niet_nodig( $post );
                continue;
            }
            if ( $gedaan > 0 && $budget['tussen'] > 0 ) {
                if ( microtime( true ) - $begin + $budget['tussen'] >= $budget['seconden'] ) {
                    update_post_meta( $id, self::WACHT_META, time() );
                    break;
                }
                sleep( $budget['tussen'] );
            }
            $start = microtime( true );
            self::scans_vooraf( $post );
            $uit     = self::proef( $post->ID );
            $langste = max( $langste, microtime( true ) - $start );
            $gedaan++;
            $log[] = array( 'tijd' => microtime( true ), 'post' => (int) $id, 'gewijzigd' => $post->post_modified_gmt, 'status' => $uit['status'], 'reden' => $uit['reden'] );
        }
        return $gedaan;
    }

    /**
     * Cron: the check of one post.
     *
     * @param int $post_id Post ID.
     */
    public static function proef_uit_cron( $post_id ) {
        $post = get_post( (int) $post_id );
        if ( ! $post instanceof WP_Post ) {
            return;
        }
        // WP-Cron runs every due event in one request. Past the sweep's run
        // budget (checks or seconds, counted from the start of the request
        // when PHP has a time limit) the rest waits for the sweep (1.3.12).
        $budget = self::budget();
        if ( 0 === self::$los['aantal'] ) {
            self::$los['begin'] = self::begin_verzoek();
        }
        if ( self::$los['aantal'] >= $budget['maximum'] || microtime( true ) - self::$los['begin'] >= $budget['seconden'] ) {
            self::wacht( $post->ID );
            return;
        }
        self::$los['aantal']++;
        self::scans_vooraf( $post );
        self::proef( $post->ID );
    }

    /**
     * The whole-page scans that used to be queued by a visitor: run them here,
     * before the check, when their answer is still unknown.
     *
     * @param WP_Post $post Post object.
     */
    private static function scans_vooraf( WP_Post $post ) {
        $manager  = function_exists( 'tamrank_get_schema_manager' ) ? tamrank_get_schema_manager() : null;
        $renderer = $manager ? $manager->get_renderer() : null;
        if ( ! $renderer ) {
            return;
        }
        $detector  = class_exists( 'TAMRANK_Schema_Detector_Manager' ) ? TAMRANK_Schema_Detector_Manager::krijg_instantie() : null;
        $effectief = $detector ? $detector->krijg_effectief_schema( $post->ID ) : null;
        if ( $effectief && in_array( 'FAQPage', $effectief->get_extra_types(), true ) && null === tamrank_get_external_faqpage( $post->ID ) ) {
            $renderer->scan_external_faqpage( $post->ID );
        }
        if ( function_exists( 'tamrank_site_has_rival_schema_source' ) && tamrank_site_has_rival_schema_source() && null === tamrank_get_external_schema_types( $post->ID ) ) {
            $renderer->scan_external_schema_types( $post->ID );
        }
    }

    /**
     * A new generation: every row is checked again in a new sweep round that
     * starts soon. Meanwhile the rows are still served (see voor()).
     */
    public static function nieuwe_generatie() {
        update_option( self::GENERATIE, self::generatie() + 1, true );
        self::start_ronde();
    }

    /**
     * Is this plugin file TamRank PRO? Matched on the file name: the folder
     * can have another name (a renamed or candidate build).
     *
     * @param mixed $plugin Plugin file relative to the plugins folder.
     * @return bool
     */
    public static function is_pro( $plugin ) {
        return is_string( $plugin ) && 'tam-rank-pro.php' === basename( $plugin );
    }

    /**
     * A plugin was activated or deactivated: a new generation, unless it is
     * TamRank PRO.
     *
     * @param string $plugin Plugin file.
     */
    public static function na_plugin_wissel( $plugin = '' ) {
        if ( self::is_pro( $plugin ) ) {
            return;
        }
        // TamRank itself being deactivated: its deactivation just cleared
        // every cron event of the plugin, a new round would plan the sweep
        // again (1.3.14). Its activation still starts one.
        if ( 'deactivated_plugin' === current_filter() && defined( 'TAM_RANK_PLUGIN_BASENAME' ) && TAM_RANK_PLUGIN_BASENAME === $plugin ) {
            return;
        }
        self::nieuwe_generatie();
    }

    /**
     * A synced pattern (wp_block) was saved: a new generation, unless it is
     * new. A block saved for the first time is in no page yet; the page that
     * uses it is saved itself and checked (1.3.12).
     *
     * @param int          $post_id Post ID.
     * @param WP_Post|null $post    Post object.
     * @param bool         $update  Whether an existing block was updated.
     */
    public static function na_blok( $post_id = 0, $post = null, $update = true ) {
        if ( ! $update ) {
            return;
        }
        self::nieuwe_generatie();
    }

    /**
     * Is this plugin active on this site (or network-wide)?
     *
     * @param mixed $plugin Plugin file relative to the plugins folder.
     * @return bool
     */
    private static function plugin_actief( $plugin ) {
        if ( ! is_string( $plugin ) || '' === $plugin ) {
            return false;
        }
        if ( in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
            return true;
        }
        if ( function_exists( 'is_multisite' ) && is_multisite() ) {
            $netwerk = (array) get_site_option( 'active_sitewide_plugins', array() );
            return isset( $netwerk[ $plugin ] );
        }
        return false;
    }

    /**
     * An update finished: a new generation, unless every plugin in it is
     * TamRank PRO (a zip upload, also "replace current", or an update). A new
     * install changes nothing until it is activated (activated_plugin,
     * switch_theme); a zip that replaces an installed one is an update.
     * Neither does an update of only inactive plugins, or of only themes the
     * site does not use: no page runs their code (1.3.12). An update that
     * names nothing still starts one.
     *
     * @param WP_Upgrader|null $upgrader   Upgrader.
     * @param array            $hook_extra Type, action and the plugins.
     */
    public static function na_upgrade( $upgrader = null, $hook_extra = array() ) {
        $hook_extra = is_array( $hook_extra ) ? $hook_extra : array();
        if ( isset( $hook_extra['action'] ) && 'install' === $hook_extra['action']
            && ! ( is_object( $upgrader ) && isset( $upgrader->skin ) && is_object( $upgrader->skin ) && ! empty( $upgrader->skin->overwrite ) ) ) {
            return;
        }
        if ( isset( $hook_extra['type'] ) && 'plugin' === $hook_extra['type'] ) {
            $plugins = array();
            if ( ! empty( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
                $plugins = $hook_extra['plugins'];
            } elseif ( ! empty( $hook_extra['plugin'] ) ) {
                $plugins = array( $hook_extra['plugin'] );
            } elseif ( is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) ) {
                // An install names no plugin: the upgrader knows what it put in place.
                $plugins = array( $upgrader->plugin_info() );
            }
            if ( array() !== $plugins && count( $plugins ) === count( array_filter( $plugins, array( __CLASS__, 'is_pro' ) ) ) ) {
                return;
            }
            if ( array() !== $plugins && array() === array_filter( $plugins, array( __CLASS__, 'plugin_actief' ) ) ) {
                return;
            }
        }
        if ( isset( $hook_extra['type'] ) && 'theme' === $hook_extra['type'] ) {
            $themas = array();
            if ( ! empty( $hook_extra['themes'] ) && is_array( $hook_extra['themes'] ) ) {
                $themas = $hook_extra['themes'];
            } elseif ( ! empty( $hook_extra['theme'] ) ) {
                $themas = array( $hook_extra['theme'] );
            } elseif ( is_object( $upgrader ) && method_exists( $upgrader, 'theme_info' ) ) {
                $info   = $upgrader->theme_info();
                $themas = is_object( $info ) && method_exists( $info, 'get_stylesheet' ) ? array( $info->get_stylesheet() ) : array();
            }
            if ( array() !== $themas && array() === array_intersect( array_map( 'strval', $themas ), array( get_stylesheet(), get_template() ) ) ) {
                return;
            }
        }
        self::nieuwe_generatie();
    }

    /**
     * Admin only: after an update (from 1.3.10 or any other version) the
     * catch-up round starts by itself, newest posts first.
     */
    public static function controleer_versie() {
        $vorige = get_option( self::VERSIE_OPTIE );
        if ( $vorige !== TAM_RANK_VERSION ) {
            // Rows from before 1.3.12 were keyed with the plugin version they
            // were made under: that is their revision.
            $revisie = (string) get_option( self::REVISIE_OPTIE, (string) $vorige );
            // Rows of 1.3.11 keep their own key formula: fix its PRO version
            // and generation before the generation goes up below. After any
            // later update they are no longer served.
            if ( self::OUDE_VERSIE === $vorige ) {
                update_option( self::OUD_OPTIE, self::oud_nu(), true );
            } else {
                delete_option( self::OUD_OPTIE );
            }
            self::$oud = null;
            update_option( self::VERSIE_OPTIE, TAM_RANK_VERSION, true );
            update_option( self::REVISIE_OPTIE, self::UITKOMST_REVISIE, false );
            // The new code checks every page again. The stored outcomes stay
            // served meanwhile, unless their revision is not this one: then no
            // key matches and content-based schema returns page by page.
            update_option( self::GENERATIE, self::generatie() + 1, true );
            self::start_ronde( self::UITKOMST_REVISIE === $revisie );
            return;
        }
        $volgende = self::volgende_veeg();
        $ronde    = get_option( self::RONDE_OPTIE );
        // An open round has its next run within 5 minutes. Without one (a run
        // died before it planned the next, on a host time limit or a fatal
        // error), or with only the daily one, the round goes on in a minute.
        if ( is_array( $ronde ) && empty( $ronde['klaar'] ) && ( ! $volgende || $volgende > time() + 10 * MINUTE_IN_SECONDS ) ) {
            self::plan_veeg( time() + MINUTE_IN_SECONDS );
            return;
        }
        if ( ! $volgende ) {
            self::plan_veeg( time() + DAY_IN_SECONDS );
        }
    }

    /**
     * The same version check in a WP-Cron or WP-CLI request; a visit does not
     * reach it.
     */
    public static function controleer_versie_buiten_beheer() {
        if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            self::controleer_versie();
        }
    }

    /**
     * Start a new sweep round, in about a minute.
     *
     * @param bool $schema_blijft Whether the stored outcomes are served during
     *                            the round (false after a version change). An
     *                            open round where they are not stays so.
     */
    public static function start_ronde( $schema_blijft = true ) {
        $vorige = get_option( self::RONDE_OPTIE );
        if ( is_array( $vorige ) && empty( $vorige['klaar'] ) && isset( $vorige['schema_blijft'] ) && ! $vorige['schema_blijft'] ) {
            $schema_blijft = false;
        }
        update_option( self::RONDE_OPTIE, array(
            'start'         => time(),
            'cursor'        => 0,
            'totaal'        => self::aantal_berichten(),
            'bekeken'       => 0,
            'gecontroleerd' => 0,
            'klaar'         => 0,
            'schema_blijft' => $schema_blijft ? 1 : 0,
        ), false );
        self::plan_veeg( time() + MINUTE_IN_SECONDS );
    }

    /**
     * Post types the sweep looks at: the detector's, plus every public post
     * type except attachments and the internal builder types (1.3.12). Of the
     * latter only posts with a stored detection are checked
     * (heeft_uitkomst_nodig()).
     *
     * @return string[]
     */
    private static function posttypes() {
        $detector = class_exists( 'TAMRANK_Schema_Detector_Manager' ) ? TAMRANK_Schema_Detector_Manager::krijg_instantie() : null;
        $types    = $detector ? (array) apply_filters( 'tamrank_schema_detectie_post_types', array( 'post', 'page' ) ) : array( 'post', 'page' );
        $intern   = function_exists( 'tam_rank_internal_post_types' ) ? tam_rank_internal_post_types() : array();
        foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
            if ( 'attachment' !== $type && ! in_array( $type, $intern, true ) ) {
                $types[] = $type;
            }
        }

        /**
         * Filters the post types the background check sweeps.
         *
         * @since 1.3.12
         * @param string[] $types Post type slugs.
         */
        $types = (array) apply_filters( 'tamrank_inhoud_uitkomst_post_types', $types );
        return array_values( array_unique( array_filter( array_map( 'strval', $types ) ) ) );
    }

    /**
     * Number of published posts the sweep walks.
     *
     * @return int
     */
    private static function aantal_berichten() {
        global $wpdb;
        $types = self::posttypes();
        if ( ! $types ) {
            return 0;
        }
        $plek = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($plek)", $types ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built from the list above.
    }

    /**
     * Budget of one sweep run.
     *
     * @return array { seconden, maximum, tussen }
     */
    public static function budget() {
        /**
         * Filter the budget of one background sweep run.
         *
         * @since 1.3.11
         * @param array $budget { seconden: time budget (20), maximum: checks per run (10), tussen: seconds between two checks (2) }.
         */
        $budget = (array) apply_filters( 'tamrank_content_check_budget', array( 'seconden' => 20, 'maximum' => 10, 'tussen' => 2 ) );
        return array(
            'seconden' => max( 1, (int) ( isset( $budget['seconden'] ) ? $budget['seconden'] : 20 ) ),
            'maximum'  => max( 1, (int) ( isset( $budget['maximum'] ) ? $budget['maximum'] : 10 ) ),
            'tussen'   => max( 0, (int) ( isset( $budget['tussen'] ) ? $budget['tussen'] : 2 ) ),
        );
    }

    /**
     * Where the time budget of a sweep run counts from: the start of the whole
     * request when PHP has a time limit, since the host's limit counts from
     * there too and WP-Cron may have spent seconds on other events first.
     * Without a limit (WP-CLI, where one process can run many events) it is
     * the start of the run, so a long-lived process does not starve the sweep.
     *
     * @since 1.3.12
     * @return float
     */
    private static function begin_verzoek() {
        $nu    = microtime( true );
        $start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : $nu;
        if ( (int) ini_get( 'max_execution_time' ) > 0 && $start > 0 && $start < $nu ) {
            return $start;
        }
        return $nu;
    }

    /**
     * Cron: the sweep. Walks the published posts newest first and checks the
     * ones without a valid outcome, within the budget. While there is work it
     * runs every 5 minutes; after a full round it runs daily, and earlier for
     * posts whose check failed, when their back-off ends. The recurring event
     * ticks every 5 minutes; a tick before the due time does nothing.
     */
    public static function veeg() {
        $tijd = get_option( self::VEEG_TIJD_OPTIE, false );
        if ( false !== $tijd && (int) $tijd > time() + self::VEEG_SPELING ) {
            return;
        }
        // One sweep at a time. WP-Cron can start the same event in several
        // requests at once under load; parallel sweeps check the same posts
        // and multiply the page fetches. A database lock goes with the
        // connection, so a run that dies frees it. A run that finds it taken
        // only makes sure a next run is planned (the holder replaces it at
        // its end). Without GET_LOCK (null) the sweep goes on as before.
        $lock = self::veeg_lock( false );
        if ( '0' === $lock ) {
            if ( ! wp_next_scheduled( self::VEEG_HOOK ) ) {
                self::plan_veeg( time() + 5 * MINUTE_IN_SECONDS );
            }
            return;
        }
        try {
            self::veeg_run();
        } finally {
            if ( '1' === $lock ) {
                self::veeg_lock( true );
            }
        }
    }

    /**
     * Take (GET_LOCK, no wait) or release the sweep's database lock, one per
     * site (database and prefix).
     *
     * @param bool $release True to release, false to take.
     * @return string|null '1' or '0' as the database answers, null without GET_LOCK.
     */
    private static function veeg_lock( $release ) {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
            return null;
        }
        $name     = 'tr_proef_veeg_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . ':' . $wpdb->prefix ), 0, 40 );
        $suppress = $wpdb->suppress_errors( true );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock call, not a data read
        $got = $release
            ? $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) )
            : $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->suppress_errors( $suppress );
        return null === $got ? null : (string) $got;
    }

    /**
     * One sweep run, under the lock of veeg().
     */
    private static function veeg_run() {
        $budget  = self::budget();
        $begin   = self::begin_verzoek();
        // A safety net first: should this run die before its end (a host time
        // limit, a fatal error), the next one still comes. The recurring event
        // is that net: its due time stays passed until the end of the run
        // replaces it. Only a missing event is planned again.
        if ( ! wp_next_scheduled( self::VEEG_HOOK ) ) {
            self::plan_veeg( time() + 5 * MINUTE_IN_SECONDS );
        }
        // Every request of this run ends by the time budget plus a margin, so
        // the run stays within the time limit of a shared host.
        self::$grens = $begin + $budget['seconden'] + self::VEEG_MARGE;
        add_filter( 'http_request_args', array( __CLASS__, 'begrens_verzoek' ), PHP_INT_MAX );
        add_filter( 'pre_http_request', array( __CLASS__, 'stop_na_grens' ), PHP_INT_MAX, 3 );
        // "Check again" left failed posts to queue (a closed browser, or a
        // site that went live): queue the next portion first.
        if ( get_option( self::HERHAAL_OPTIE ) ) {
            self::herhaal_mislukte( 3.0 );
        }
        // Posts whose check waits (a bulk save, an import) go first.
        $log     = array();
        $langste = 0.0;
        $gedaan  = self::werk_wachtrij( $budget, $begin, $log, $langste );
        // Read from the database, not a cache: every write below compares with it.
        $ronde   = self::ronde_nu();
        $gelezen = $ronde;
        // Within a day of a full round: only retry the failed posts, the
        // round itself stays done.
        if ( is_array( $ronde ) && ! empty( $ronde['klaar'] ) && time() < (int) $ronde['klaar'] + DAY_IN_SECONDS ) {
            self::herhaal_fout( $ronde, $budget, $begin, $gedaan, $log );
            self::einde_run();
            return;
        }
        if ( ! is_array( $ronde ) || ! empty( $ronde['klaar'] ) ) {
            $ronde = array(
                'start'         => time(),
                'cursor'        => 0,
                'totaal'        => self::aantal_berichten(),
                'bekeken'       => 0,
                'gecontroleerd' => 0,
                'klaar'         => 0,
            );
        }
        $types     = self::posttypes();
        $einde     = false;
        $vervangen = false;
        while ( $gedaan < $budget['maximum'] && microtime( true ) - $begin < $budget['seconden'] ) {
            $ids = $types ? get_posts( array(
                'post_type'        => $types,
                'post_status'      => 'publish',
                'orderby'          => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
                'fields'           => 'ids',
                'posts_per_page'   => 50,
                'offset'           => (int) $ronde['cursor'],
                'no_found_rows'    => true,
            ) ) : array();
            if ( ! $ids ) {
                $einde = true;
                break;
            }
            update_meta_cache( 'post', $ids );
            foreach ( $ids as $id ) {
                if ( $gedaan >= $budget['maximum'] || microtime( true ) - $begin >= $budget['seconden'] ) {
                    break 2;
                }
                $ronde['cursor']++;
                $ronde['bekeken']++;
                $post = get_post( $id );
                if ( ! $post instanceof WP_Post ) {
                    continue;
                }
                // An automatic outcome from before this detection revision is
                // detected again first, so the check below stores the graph of
                // the new outcome.
                $herken = self::moet_herkennen( $post );
                if ( ! $herken && ! self::moet_proef( $post ) ) {
                    self::ruim_niet_nodig( $post );
                    continue;
                }
                // A check as long as the longest of this run must end within
                // the margin after the budget, else this post waits for the
                // next run.
                if ( $gedaan > 0 && microtime( true ) - $begin + $budget['tussen'] + $langste > $budget['seconden'] + self::VEEG_MARGE ) {
                    $ronde['cursor']--;
                    $ronde['bekeken']--;
                    break 2;
                }
                // A detection may fetch the page itself: it only starts with
                // that time left in the run, else a cut-off fetch would store a
                // poorer outcome. The first post of a run always goes.
                if ( $herken && $gedaan > 0 && self::$grens - microtime( true ) - $budget['tussen'] < self::HERKEN_RESERVE ) {
                    $ronde['cursor']--;
                    $ronde['bekeken']--;
                    break 2;
                }
                if ( $gedaan > 0 && $budget['tussen'] > 0 ) {
                    // The pause counts toward the time budget: no check starts
                    // after it ran out. This post waits for the next run.
                    if ( microtime( true ) - $begin + $budget['tussen'] >= $budget['seconden'] ) {
                        $ronde['cursor']--;
                        $ronde['bekeken']--;
                        break 2;
                    }
                    sleep( $budget['tussen'] );
                }
                // The progress is kept before each check: a run that dies in
                // it keeps the posts before it, and the next run goes on after
                // this one.
                $start = microtime( true );
                if ( $herken ) {
                    // Kept before the detection as well: a run that dies in it
                    // leaves the post's old outcome, so a next round detects it.
                    if ( ! $vervangen && ! self::bewaar_ronde( $ronde, $gelezen ) ) {
                        $vervangen = true;
                    }
                    self::herken( $post );
                    $post = get_post( $id );
                    if ( ! $post instanceof WP_Post || ! self::moet_proef( $post ) ) {
                        if ( $post instanceof WP_Post ) {
                            self::ruim_niet_nodig( $post );
                        }
                        $langste = max( $langste, microtime( true ) - $start );
                        $gedaan++;
                        continue;
                    }
                }
                $ronde['gecontroleerd']++;
                if ( ! $vervangen && ! self::bewaar_ronde( $ronde, $gelezen ) ) {
                    $vervangen = true;
                }
                self::scans_vooraf( $post );
                $uit = self::proef( $post->ID );
                $langste = max( $langste, microtime( true ) - $start );
                $gedaan++;
                $log[] = array( 'tijd' => microtime( true ), 'post' => (int) $id, 'gewijzigd' => $post->post_modified_gmt, 'status' => $uit['status'], 'reden' => $uit['reden'] );
            }
        }
        if ( $einde ) {
            $ronde['klaar'] = time();
        }
        // A new generation started a new round while this run checked: that
        // round stays as it is, with its own next run, and looks at the posts
        // before the old cursor again.
        if ( ! $vervangen ) {
            $vervangen = ! self::bewaar_ronde( $ronde, $gelezen );
        }

        /**
         * Fires after one sweep run, with what it checked.
         *
         * @since 1.3.11
         * @param array $log   One entry per check: tijd, post, gewijzigd, status, reden.
         * @param array $ronde Progress of the round.
         */
        do_action( 'tamrank_content_check_sweep', $log, $ronde );

        self::einde_run();
        if ( $vervangen ) {
            return;
        }
        self::plan_veeg( $einde ? self::na_ronde( $ronde ) : time() + 5 * MINUTE_IN_SECONDS );
        if ( self::wachtende() ) {
            self::veeg_binnen_minuut();
        }
    }

    /**
     * Keep the round's progress during a run, unless a new round replaced it
     * meanwhile. One compare-and-swap (1.3.12): the row is only updated while
     * it still holds what this run last read or wrote, so a round that
     * start_ronde() wrote from another request in between is never
     * overwritten. Without a stored round the first one added wins.
     *
     * @param array $ronde   The round as this run has it now.
     * @param mixed $gelezen The round as this run last read or wrote it; set
     *                       to $ronde when kept.
     * @return bool False when a new round replaced this one.
     */
    private static function bewaar_ronde( array $ronde, &$gelezen ) {
        global $wpdb;
        if ( $ronde === $gelezen ) {
            return self::ronde_nu() === $gelezen;
        }
        if ( ! is_array( $gelezen ) ) {
            if ( ! add_option( self::RONDE_OPTIE, $ronde, '', false ) ) {
                return false;
            }
        } else {
            $gezet = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap on purpose: update_option() cannot make the write depend on the stored value.
                $wpdb->options,
                array( 'option_value' => maybe_serialize( $ronde ) ),
                array( 'option_name' => self::RONDE_OPTIE, 'option_value' => maybe_serialize( $gelezen ) )
            );
            wp_cache_delete( self::RONDE_OPTIE, 'options' );
            if ( 1 !== (int) $gezet ) {
                return false;
            }
        }
        $gelezen = $ronde;
        return true;
    }

    /**
     * During a sweep run: no request waits past the end of the run.
     *
     * @param array $args HTTP request arguments.
     * @return array
     */
    public static function begrens_verzoek( $args ) {
        if ( null !== self::$grens && is_array( $args ) ) {
            $rest            = self::$grens - microtime( true );
            $args['timeout'] = max( 0.1, min( isset( $args['timeout'] ) ? (float) $args['timeout'] : 5.0, $rest ) );
        }
        return $args;
    }

    /**
     * During a sweep run: a request after the end of the run is not sent, it
     * fails as a timeout.
     *
     * @param mixed  $pre  Short-circuit value.
     * @param array  $args HTTP request arguments.
     * @param string $url  URL.
     * @return mixed
     */
    public static function stop_na_grens( $pre, $args, $url ) {
        if ( false === $pre && null !== self::$grens && microtime( true ) >= self::$grens ) {
            return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out (the time budget of this background check run is used up)' );
        }
        return $pre;
    }

    /**
     * End of a sweep run: requests are no longer bounded by it.
     */
    private static function einde_run() {
        self::$grens = null;
        remove_filter( 'http_request_args', array( __CLASS__, 'begrens_verzoek' ), PHP_INT_MAX );
        remove_filter( 'pre_http_request', array( __CLASS__, 'stop_na_grens' ), PHP_INT_MAX );
    }

    /**
     * The stored round as the database has it now, not as this request read
     * it: a new generation starts a new round from another request.
     *
     * @return mixed The round, or false without one.
     */
    private static function ronde_nu() {
        global $wpdb;
        $waarde = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::RONDE_OPTIE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fresh value on purpose, start_ronde() may have run in another request during this run.
        return null === $waarde ? false : maybe_unserialize( $waarde );
    }

    /**
     * Failed posts, newest first (at most 50 per run).
     *
     * @param int $aantal At most this many, -1 for all.
     * @return int[]
     */
    private static function fout_berichten( $aantal = 50 ) {
        $types = self::posttypes();
        return $types ? array_map( 'intval', get_posts( array(
            'post_type'        => $types,
            'post_status'      => 'publish',
            'meta_key'         => self::STATUS_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- cron only, failed posts.
            'meta_value'       => 'fout', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- cron only, failed posts.
            'orderby'          => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
            'fields'           => 'ids',
            'posts_per_page'   => (int) $aantal,
            'no_found_rows'    => true,
        ) ) ) : array();
    }

    /**
     * When the sweep runs after a full round: when the first back-off of a
     * failed post ends (at least 5 minutes, at most 1 hour from now), else in
     * a day.
     *
     * @param array $ronde The finished round.
     * @return int Timestamp.
     */
    private static function na_ronde( array $ronde ) {
        $dag   = (int) $ronde['klaar'] + DAY_IN_SECONDS;
        $eerst = null;
        foreach ( self::fout_berichten() as $id ) {
            $poging = get_post_meta( $id, self::POGING_META, true );
            $einde  = ( is_array( $poging ) && isset( $poging['tijd'] ) ? (int) $poging['tijd'] : 0 ) + self::wachttijd( $id );
            $eerst  = null === $eerst ? $einde : min( $eerst, $einde );
        }
        if ( null === $eerst ) {
            return $dag;
        }
        return min( $dag, max( time() + 5 * MINUTE_IN_SECONDS, min( $eerst, time() + HOUR_IN_SECONDS ) ) );
    }

    /**
     * A sweep run after a full round: checks the failed posts whose back-off
     * ended, within the same budget, and plans the next run.
     *
     * @param array $ronde  The finished round (kept as it is).
     * @param array $budget Budget of the run.
     * @param float $begin  Start of the run.
     * @param int   $gedaan Checks this run already did (the queue).
     * @param array $log    Log of the run so far.
     */
    private static function herhaal_fout( array $ronde, array $budget, $begin, $gedaan = 0, array $log = array() ) {
        $ids    = self::fout_berichten();
        if ( $ids ) {
            update_meta_cache( 'post', $ids );
        }
        foreach ( $ids as $id ) {
            if ( $gedaan >= $budget['maximum'] || microtime( true ) - $begin >= $budget['seconden'] ) {
                break;
            }
            $post = get_post( $id );
            if ( ! $post instanceof WP_Post ) {
                continue;
            }
            if ( ! self::moet_proef( $post ) ) {
                self::ruim_niet_nodig( $post );
                continue;
            }
            if ( $gedaan > 0 && $budget['tussen'] > 0 ) {
                if ( microtime( true ) - $begin + $budget['tussen'] >= $budget['seconden'] ) {
                    break;
                }
                sleep( $budget['tussen'] );
            }
            self::scans_vooraf( $post );
            $uit = self::proef( $post->ID );
            $gedaan++;
            $log[] = array( 'tijd' => microtime( true ), 'post' => (int) $id, 'gewijzigd' => $post->post_modified_gmt, 'status' => $uit['status'], 'reden' => $uit['reden'] );
        }

        /** This action is documented in veeg() above. */
        do_action( 'tamrank_content_check_sweep', $log, $ronde );

        // A new round started meanwhile: it keeps its own next run.
        if ( self::ronde_nu() !== $ronde ) {
            return;
        }
        self::plan_veeg( self::na_ronde( $ronde ) );
        if ( self::wachtende() ) {
            self::veeg_binnen_minuut();
        }
    }

    // ------------------------------------------------------------------
    // What the admin sees
    // ------------------------------------------------------------------

    /**
     * Is WP-Cron not running: the oldest open background work is over an hour late?
     *
     * @return bool
     */
    public static function cron_hangt() {
        $grens = time() - HOUR_IN_SECONDS;
        foreach ( (array) _get_cron_array() as $tijd => $hooks ) {
            if ( (int) $tijd >= $grens ) {
                break;
            }
            if ( isset( $hooks[ self::VEEG_HOOK ] ) || isset( $hooks[ self::PROEF_HOOK ] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Number of posts whose last check failed.
     *
     * @return int
     */
    public static function aantal_fout() {
        global $wpdb;
        // Published posts only: a draft or trashed post keeps its last status,
        // but serves no schema, so it is no failure to report. A post waiting
        // in the sweep's queue is being checked again, not failed (1.3.13).
        // A post that no longer needs an outcome is no failure either (1.3.17).
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id LEFT JOIN {$wpdb->postmeta} w ON w.post_id = pm.post_id AND w.meta_key = %s WHERE pm.meta_key = %s AND pm.meta_value = 'fout' AND p.post_status = 'publish' AND w.meta_id IS NULL", self::WACHT_META, self::STATUS_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin count only.
        return count( self::nog_nodig( (array) $ids ) );
    }

    /**
     * Of these failed posts, the ones that still need an outcome (1.3.17). A
     * post that no longer does keeps its old failed row until the sweep comes
     * by (ruim_niet_nodig()); until then it is no failure to report.
     *
     * @param int[] $ids Post IDs.
     * @return int[]
     */
    private static function nog_nodig( array $ids ) {
        $nodig = array();
        foreach ( array_chunk( array_map( 'intval', $ids ), 100 ) as $deel ) {
            // Posts this call loads are let go again after their portion: on a
            // closed site every page can be a failed one, and the dashboard
            // must not hold all of them (content and meta) at once.
            $nieuw = function_exists( '_get_non_cached_ids' ) ? _get_non_cached_ids( $deel, 'posts' ) : array();
            if ( function_exists( '_prime_post_caches' ) ) {
                _prime_post_caches( $deel, false, true );
            }
            foreach ( $deel as $id ) {
                $post = get_post( $id );
                if ( $post instanceof WP_Post && self::heeft_uitkomst_nodig( $post ) ) {
                    $nodig[] = $id;
                }
            }
            foreach ( $nieuw as $id ) {
                wp_cache_delete( (int) $id, 'posts' );
                wp_cache_delete( (int) $id, 'post_meta' );
            }
        }
        return $nodig;
    }

    /**
     * Does the site look closed to visitors (maintenance or coming-soon page,
     * or a login in front of it)? Read from the stored outcomes only: at least
     * 3 published posts, and at least 80% of all checked published posts,
     * failed with a server error or an authentication request. Posts waiting
     * in the sweep's queue are left out (1.3.13): while they are checked
     * again the share stays what the checks so far say, so the notice does
     * not drop back to the count of failed pages halfway. A failed post that
     * no longer needs an outcome is left out as well (1.3.17): its old row is
     * no sign of the site now.
     *
     * @return bool
     */
    public static function lijkt_niet_publiek() {
        global $wpdb;
        $rijen = $wpdb->get_results( $wpdb->prepare( "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id LEFT JOIN {$wpdb->postmeta} w ON w.post_id = pm.post_id AND w.meta_key = %s WHERE pm.meta_key = %s AND p.post_status = 'publish' AND w.meta_id IS NULL", self::WACHT_META, self::STATUS_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin notice only.
        $fout = array();
        foreach ( (array) $rijen as $r ) {
            if ( 'fout' === $r->meta_value ) {
                $fout[] = (int) $r->post_id;
            }
        }
        $totaal = count( (array) $rijen );
        if ( count( $fout ) < 3 ) {
            return false;
        }
        $nodig   = self::nog_nodig( $fout );
        $totaal -= count( $fout ) - count( $nodig );
        $fout    = $nodig;
        if ( count( $fout ) < 3 || count( $fout ) < 0.8 * $totaal ) {
            return false;
        }
        update_meta_cache( 'post', $fout );
        $dicht = 0;
        foreach ( $fout as $post_id ) {
            $rij = self::rij( $post_id );
            if ( null !== $rij && in_array( (string) $rij['reden'], array( 'server', 'auth' ), true ) ) {
                $dicht++;
            }
        }
        return $dicht >= 3 && $dicht >= 0.8 * $totaal;
    }

    /**
     * Note that the site looks closed, so its first good check after going
     * live is recognised (1.3.13). Called from the dashboard and after a
     * sweep run.
     *
     * @param bool|null $dicht Result of lijkt_niet_publiek(), when known.
     */
    public static function noteer_niet_publiek( $dicht = null ) {
        if ( get_option( self::NIET_PUBLIEK_OPTIE ) ) {
            return;
        }
        if ( null === $dicht ? self::lijkt_niet_publiek() : $dicht ) {
            update_option( self::NIET_PUBLIEK_OPTIE, time(), false );
        }
    }

    /**
     * After a sweep run: only a run with a server error or a login among its
     * checks asks whether the site is closed.
     *
     * @param array $log Checks of the run.
     */
    public static function na_veeg_run( $log ) {
        foreach ( (array) $log as $regel ) {
            if ( isset( $regel['status'], $regel['reden'] ) && 'fout' === $regel['status'] && in_array( (string) $regel['reden'], array( 'server', 'auth' ), true ) ) {
                self::noteer_niet_publiek();
                return;
            }
        }
    }

    /**
     * A check succeeded. Was this post's last check closed off by a server
     * error or a login while the site looked closed? Then the site is live:
     * every failed post goes back in the sweep's queue, and the audit page
     * starts the full scan once on an admin's next visit (1.3.13).
     *
     * @param array|null $vorige The post's row before this check.
     */
    private static function misschien_live( $vorige ) {
        if ( ! is_array( $vorige ) || 'fout' !== $vorige['status'] || ! in_array( (string) $vorige['reden'], array( 'server', 'auth' ), true ) ) {
            return;
        }
        if ( ! get_option( self::NIET_PUBLIEK_OPTIE ) ) {
            return;
        }
        delete_option( self::NIET_PUBLIEK_OPTIE );
        self::herhaal_mislukte();
        update_option( self::SCAN_NA_LIVE_OPTIE, time(), false );
    }

    /**
     * Progress of the current round, or null when none runs.
     *
     * @return array|null { bekeken, totaal, schema_blijft }: published posts
     *                     gone through this round (checked or not needing a
     *                     check), of all; whether stored outcomes are served
     *                     meanwhile.
     */
    public static function voortgang() {
        $ronde = get_option( self::RONDE_OPTIE );
        if ( ! is_array( $ronde ) || ! empty( $ronde['klaar'] ) || empty( $ronde['totaal'] ) ) {
            return null;
        }
        return array(
            'bekeken'       => min( (int) $ronde['totaal'], (int) $ronde['bekeken'] ),
            'totaal'        => (int) $ronde['totaal'],
            'schema_blijft' => ! isset( $ronde['schema_blijft'] ) || (bool) $ronde['schema_blijft'],
        );
    }

    /**
     * The status of one post for the Schema tab.
     *
     * @param WP_Post $post Post object.
     * @return array { staat: 'gecontroleerd'|'niet'|'mislukt'|'geen'|'niet-nodig', tijd, reden }
     */
    public static function staat( WP_Post $post ) {
        if ( ! self::heeft_uitkomst_nodig( $post ) ) {
            return array( 'staat' => 'niet-nodig', 'tijd' => 0, 'reden' => '' );
        }
        $rij    = self::rij( $post->ID );
        $poging = get_post_meta( $post->ID, self::POGING_META, true );
        // A row of an older generation is still served: it shows as checked.
        if ( null === $rij || ! self::basis_klopt( $rij, $post ) ) {
            if ( is_array( $poging ) && ! empty( $poging['reden'] ) ) {
                return array( 'staat' => 'mislukt', 'tijd' => (int) $poging['tijd'], 'reden' => (string) $poging['reden'] );
            }
            return array( 'staat' => 'niet', 'tijd' => 0, 'reden' => '' );
        }
        if ( 'fout' === $rij['status'] ) {
            return array( 'staat' => 'mislukt', 'tijd' => (int) $rij['gemaakt'], 'reden' => (string) $rij['reden'] );
        }
        return array( 'staat' => 'ok' === $rij['status'] ? 'gecontroleerd' : 'geen', 'tijd' => (int) $rij['gemaakt'], 'reden' => (string) $rij['reden'] );
    }
}
