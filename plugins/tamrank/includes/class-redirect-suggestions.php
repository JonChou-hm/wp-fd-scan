<?php
/**
 * Tam Rank™ Smart Redirect Suggestions v2
 *
 * Zelflerend redirect suggestie systeem met:
 * - Dynamische gewichten op basis van acceptatie/afwijzing
 * - Synoniemen detectie uit handmatige redirects
 * - Verbeterde matching met meerdere signalen
 * - Confidence scoring en match reasons
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_Redirect_Suggestions {

    /**
     * Maximum aantal suggesties per 404 URL
     */
    const MAX_SUGGESTIONS_PER_URL = 3;

    /**
     * Dagen voordat pending suggesties ignored worden
     */
    const DAYS_UNTIL_IGNORED = 30;

    /**
     * Ondergrens voor een voorstel, ook als de opgeslagen tuning lager staat.
     */
    const MIN_SCORE = 50;

    /**
     * Deel van het gewicht van de oude slug dat gedeelde woorden moeten dekken.
     */
    const MIN_COVERAGE = 0.6;

    /**
     * Aftrek als bron en doel allebei een getal hebben, maar een ander
     * (page-3 tegenover page-38). 94 - 20 = 74: altijd onder de hoge drempel
     * (75), dus hooguit een voorstel om te bekijken, nooit voorgeselecteerd.
     */
    const NUMBER_CONFLICT_PENALTY = 20;

    /**
     * Kandidaten per URL, na ordening op aantal treffers.
     */
    const CANDIDATE_LIMIT = 200;

    /**
     * Versie van de matching. Pending suggesties van een oudere versie worden
     * eenmalig opnieuw getoetst (revalidate_pending()).
     */
    const ENGINE_VERSION = 2;

    /**
     * Woorden zonder onderwerp: tellen niet als gedeeld woord.
     */
    const STOPWORDS = array(
        // Nederlands
        'de', 'het', 'een', 'van', 'in', 'op', 'en', 'is', 'zijn', 'voor',
        'met', 'naar', 'aan', 'om', 'te', 'bij', 'door', 'over', 'uit',
        'deze', 'die', 'dat', 'wat', 'wie', 'waar', 'hoe', 'als', 'ons', 'onze',
        'oud', 'oude', 'nieuw', 'nieuwe', 'kopie',
        // Engels
        'the', 'a', 'an', 'of', 'to', 'and', 'for', 'on', 'with',
        'at', 'by', 'from', 'or', 'as', 'be', 'this', 'that',
        'it', 'are', 'was', 'were', 'been', 'being', 'have', 'has',
        'us', 'our', 'old', 'new', 'copy',
        // Test/dev woorden
        'test', 'testing', 'demo', 'example', 'sample', 'tmp', 'temp',
    );

    /**
     * Post types die nooit een doel zijn: bijlagen, blokken en de sjablonen
     * van paginabouwers.
     */
    const EXCLUDED_POST_TYPES = array(
        'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation',
        'elementor_library', 'e-floating-buttons', 'et_pb_layout', 'fl-builder-template',
        'fl-theme-layout', 'ct_template', 'oxy_user_library', 'bricks_template',
        'brizy_template', 'kadence_element', 'us_page_block', 'vc_grid_item',
    );

    /**
     * Tuning configuratie (cached)
     *
     * @var array|null
     */
    private $tuning = null;

    /**
     * Aantal gepubliceerde doel-posts (term_weights()).
     *
     * @var int|null
     */
    private $post_total = null;

    /**
     * Aantal posts per zoekterm (term_weights()).
     *
     * @var array<string,int>
     */
    private $term_df = array();

    /**
     * revalidate_pending() draait hooguit één keer per request.
     *
     * @var bool
     */
    private $revalidated = false;

    /**
     * Wat de laatste revalidate_pending() verwijderde, per reden:
     * target (doel weg, niet gepubliceerd, noindex of homepage), not_404
     * (bron geen echte 404 meer in de log), redirected (exacte redirect),
     * regex_or_noise (regex-redirect, overgeslagen of ruis).
     *
     * @var array<string,int>
     */
    public $revalidation_removed = array();


    /**
     * Constructor
     */
    public function __construct() {
        // AJAX handlers
        add_action( 'wp_ajax_tam_rank_get_suggestions', array( $this, 'ajax_get_suggestions' ) );
        add_action( 'wp_ajax_tam_rank_accept_suggestion', array( $this, 'ajax_accept_suggestion' ) );
        add_action( 'wp_ajax_tam_rank_dismiss_suggestion', array( $this, 'ajax_dismiss_suggestion' ) );
        add_action( 'wp_ajax_tam_rank_generate_suggestions', array( $this, 'ajax_generate_suggestions' ) );
        add_action( 'wp_ajax_tam_rank_run_learning', array( $this, 'ajax_run_learning' ) );

        // Cron voor auto-ignore en learning
        add_action( 'tamrank_weekly_learning', array( $this, 'run_weekly_learning' ) );
        add_action( 'tamrank_daily_cleanup', array( $this, 'mark_old_suggestions_ignored' ) );
        // Daily retention pass on the 404 log (TTL + hard row-cap).
        add_action( 'tamrank_daily_cleanup', array( $this, 'prune_404_log' ) );
        // Same for the suggestions table itself. Runs after mark_old_suggestions_ignored()
        // so a row ignored in this very pass still gets its full retention window.
        add_action( 'tamrank_daily_cleanup', array( $this, 'prune_suggestions' ) );

        // Registreer cron schedules
        if ( ! wp_next_scheduled( 'tamrank_weekly_learning' ) ) {
            wp_schedule_event( time(), 'weekly', 'tamrank_weekly_learning' );
        }
        if ( ! wp_next_scheduled( 'tamrank_daily_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'tamrank_daily_cleanup' );
        }
    }

    /**
     * Retentie-schoonmaak van de 404-log. Draait dagelijks op tamrank_daily_cleanup.
     *
     * De 404-log logt één rij per hit en kent zelf geen opschoning, dus op
     * drukke sites (bot-scans naar niet-bestaande URLs) zou de tabel monotoon
     * groeien tot een admin handmatig "Clear Log" drukt. Deze pass begrenst dat:
     *
     *   1. TTL-prune: rijen ouder dan de retentie-window verdwijnen. Omdat elke
     *      hit een verse timestamp schrijft, blijven URLs die NOG bezocht worden
     *      vanzelf in beeld; alleen "dode" 404's (al > window niet meer geraakt)
     *      vallen weg — precies wat een gebruiker wil zien.
     *   2. Harde row-cap als vangnet tegen bursts binnen de window.
     *
     * Beide defaults zijn filterbaar; days = 0 schakelt de TTL uit (alleen cap).
     * Schema-loos: gebruikt alleen de bestaande timestamp-kolom + KEY timestamp,
     * dus geen migratie/db_version-bump nodig.
     *
     * @since 1.2.9
     * @return void
     */
    public function prune_404_log() {
        global $wpdb;

        $table = $wpdb->prefix . 'tam_rank_404_log';

        // Table may not exist yet on a half-activated install.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- existence check on a custom plugin table; table name bound via prepare(); cron-context, caching not applicable
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return;
        }

        // 1) TTL-prune. Default 90 days; filter to extend/shorten, 0 = keep forever.
        //    timestamp is written with current_time('mysql') (site-local time), so
        //    the cutoff is built on the same basis.
        $days = (int) apply_filters( 'tamrank_404_retention_days', 90 );
        if ( $days > 0 ) {
            $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the {$table} identifier is interpolated, the cutoff value uses a %s placeholder; cron-context write, caching not applicable
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE timestamp < %s", $cutoff ) );
        }

        // Since 1.3.13 flagged noise rows (TamRank_404_Noise, 'twijfel') have
        // their own window and cap, and the 5000 cap below only counts real
        // rows, so noise can never push a real 404 out of the log.
        $real  = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::real_sql() : '1=1';
        $noise = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::noise_sql() : '1=0';

        // 2) Hard row-cap safety-net. Default 5000; filter to raise/lower, 0 = no cap.
        $cap = (int) apply_filters( 'tamrank_404_max_rows', 5000 );
        if ( $cap > 0 ) {
            $this->prune_404_over_cap( $table, $real, $cap );
        }

        if ( '1=0' === $noise ) {
            return;
        }

        /**
         * Days a flagged noise row stays in the 404 log. 0 = no TTL.
         *
         * @since 1.3.13
         * @param int $days Default 7.
         */
        $noise_days = (int) apply_filters( 'tamrank_404_noise_retention_days', 7 );
        if ( $noise_days > 0 ) {
            $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $noise_days * DAY_IN_SECONDS ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the {$table} identifier and the plugin's own noise predicate are interpolated, the cutoff uses a %s placeholder; cron-context write, caching not applicable
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE {$noise} AND timestamp < %s", $cutoff ) );
        }

        /**
         * Max flagged noise rows kept in the 404 log. 0 = no cap.
         *
         * @since 1.3.13
         * @param int $cap Default 1000.
         */
        $noise_cap = (int) apply_filters( 'tamrank_404_noise_max_rows', 1000 );
        if ( $noise_cap > 0 ) {
            $this->prune_404_over_cap( $table, $noise, $noise_cap );
        }
    }

    /**
     * Drop the oldest rows matching $where above $cap.
     *
     * @param string $table Prefix-built table name.
     * @param string $where The plugin's own predicate (real_sql()/noise_sql()).
     * @param int    $cap
     */
    private function prune_404_over_cap( $table, $where, $cap ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- count on a custom plugin table; only the {$table} identifier and the plugin's own predicate are interpolated, no user values; cron-context read, caching not applicable
        $total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
        $excess = $total - (int) $cap;
        if ( $excess > 0 ) {
            // Drop the oldest rows above the cap. DELETE ... ORDER BY ... LIMIT
            // keeps this bounded to the overflow on each daily run.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the {$table} identifier and the plugin's own predicate are interpolated, the limit uses a %d placeholder; cron-context write, caching not applicable
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE {$where} ORDER BY timestamp ASC LIMIT %d", $excess ) );
        }
    }

    /**
     * Retentie-schoonmaak van de suggestietabel. Draait dagelijks op tamrank_daily_cleanup.
     *
     * mark_old_suggestions_ignored() zette rijen na 30 dagen op `ignored` maar
     * verwijderde nooit iets, dus de tabel groeide monotoon door — en een
     * anonieme bezoeker vult hem met een reeks niet-bestaande URLs. Deze pass
     * begrenst dat op dezelfde manier als prune_404_log():
     *
     *   1. TTL-prune: `ignored`-rijen die al langer dan de retentie-window een
     *      beslissing hebben, gaan er echt uit. Wat een gebruiker nog kan
     *      accepteren (`pending`) en wat hij bewust accepteerde of afwees
     *      (`accepted` / `dismissed`) blijft staan.
     *   2. Harde row-cap als vangnet tegen bursts binnen de window. Alleen
     *      `pending` en `ignored` sneuvelen, oudste eerst; een beslissing van de
     *      gebruiker raakt de cap nooit kwijt.
     *
     * Beide defaults zijn filterbaar; 0 schakelt de betreffende stap uit.
     * Schema-loos: leest alleen bestaande kolommen, geen db_version-bump.
     *
     * @since 1.3.10
     * @return void
     */
    public function prune_suggestions() {
        global $wpdb;

        $table = $wpdb->prefix . 'tam_rank_redirect_suggestions';

        // Table may not exist yet on a half-activated install.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- existence check on a custom plugin table; table name bound via prepare(); cron-context, caching not applicable
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return;
        }

        /**
         * Dagen dat een `ignored`-suggestie bewaard blijft. 0 = voor altijd.
         *
         * @since 1.3.10
         * @param int $days Standaard 30.
         */
        $days = (int) apply_filters( 'tamrank_suggestions_ignored_retention_days', self::DAYS_UNTIL_IGNORED );
        if ( $days > 0 ) {
            $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
            // COALESCE: een rij die via de UI op ignored gezet werd heeft decision_at,
            // een oude rij zonder beslissing valt terug op created_at.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the {$table} identifier is interpolated, the cutoff uses a %s placeholder; cron-context write, caching not applicable
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$table} WHERE status = 'ignored' AND COALESCE( decision_at, created_at ) < %s",
                $cutoff
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        }

        /**
         * Harde bovengrens op het aantal open rijen (pending en ignored) in de
     * suggestietabel; beslissingen tellen niet mee. 0 = geen cap.
         *
         * @since 1.3.10
         * @param int $cap Standaard 5000, gelijk aan de 404-log.
         */
        $cap = (int) apply_filters( 'tamrank_suggestions_max_rows', 5000 );
        if ( $cap > 0 ) {
            // Only the rows the cap may delete count. Decisions (accepted,
            // dismissed) are never deleted; counting them made the cap eat
            // open suggestions every day once enough decisions piled up.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- count on a custom plugin table; only the {$table} identifier is interpolated, no user values; cron-context read, caching not applicable
            $total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status IN ( 'pending', 'ignored' )" );
            $excess = $total - $cap;
            if ( $excess > 0 ) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the {$table} identifier is interpolated, the limit uses a %d placeholder; cron-context write, caching not applicable
                $wpdb->query( $wpdb->prepare(
                    "DELETE FROM {$table} WHERE status IN ( 'pending', 'ignored' ) ORDER BY created_at ASC LIMIT %d",
                    $excess
                ) );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            }
        }
    }

    /**
     * Haal tuning configuratie op
     *
     * @return array Tuning weights en thresholds
     */
    private function get_tuning() {
        if ( $this->tuning === null ) {
            $this->tuning = get_option( 'tamrank_redirect_tuning', array() );

            // Fallback defaults
            $defaults = array(
                'levenshtein_weight'   => 0.40,
                'slug_term_weight'     => 0.35,  // Verhoogd voor betere term matching
                'title_term_weight'    => 0.20,
                'similar_text_weight'  => 0.05,
                'exact_match_bonus'    => 100,
                'multi_token_bonus'    => 10,   // Verhoogd
                'category_match_bonus' => 5,
                'post_type_bonus'      => 3,
                'short_slug_penalty'   => -10,  // Verlaagd
                'date_slug_penalty'    => -8,   // Verlaagd
                'numeric_slug_penalty' => -3,   // Verlaagd
                'min_similarity_score' => self::MIN_SCORE, // collect_matches() houdt deze ondergrens ook bij een lagere opgeslagen waarde
                'high_confidence_threshold' => 75,
                'medium_confidence_threshold' => 50,
                'acceptance_boost'     => 1.1,
                'dismissal_penalty'    => 0.9,
            );

            $this->tuning = wp_parse_args( $this->tuning, $defaults );
        }
        return $this->tuning;
    }


    /**
     * Check of een URL moet worden overgeslagen (bots, assets, systeem URLs)
     *
     * @param string $path URL path
     * @return bool True als URL moet worden overgeslagen
     */
    private function should_skip_url( $path ) {
        $path_lower = strtolower( $path );

        // Skip asset bestanden (CSS, JS, afbeeldingen, fonts)
        $asset_extensions = array( '.css', '.js', '.png', '.jpg', '.jpeg', '.gif', '.svg', '.ico', '.woff', '.woff2', '.ttf', '.eot', '.map' );
        foreach ( $asset_extensions as $ext ) {
            if ( substr( $path_lower, -strlen( $ext ) ) === $ext ) {
                return true;
            }
        }

        // Skip WordPress system paths and bot/scanner URLs
        // Loaded from JSON to keep sensitive strings out of PHP source (WAF compatibility)
        static $skip_filters = null;
        if ( $skip_filters === null ) {
            $json_path = TAM_RANK_PLUGIN_PATH . 'assets/data/404-noise-filters.json';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled local JSON asset, not a remote resource.
            $skip_filters = file_exists( $json_path ) ? json_decode( file_get_contents( $json_path ), true ) : array();
        }
        $skip_patterns = isset( $skip_filters['ignore_patterns'] ) ? $skip_filters['ignore_patterns'] : array();
        foreach ( $skip_patterns as $pattern ) {
            if ( strpos( $path_lower, $pattern ) !== false ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Genereer suggesties voor een 404 URL
     *
     * @param string $url_404 De 404 URL
     * @return array Array met suggesties
     */
    public function generate_suggestions( $url_404 ) {
        $matches = $this->collect_matches( $url_404 );

        // Sorteer op score en limiteer; bij gelijke score in een vaste volgorde
        // (compare_matches()), niet in de volgorde van de query.
        usort( $matches, array( $this, 'compare_matches' ) );

        // Alleen wat naast de beste nog een serieuze keuze is. Bij een slug die
        // exact of woord voor woord terugkomt is dat de enige; anders mogen
        // varianten tot 10 punten eronder blijven staan.
        if ( $matches ) {
            $best  = (int) $matches[0]['score'];
            $floor = $best >= 95 ? 95 : $best - 10;
            $matches = array_values( array_filter( $matches, function( $m ) use ( $floor ) {
                return (int) $m['score'] >= $floor;
            } ) );
        }

        return array_slice( $matches, 0, self::MAX_SUGGESTIONS_PER_URL );
    }

    /**
     * Beste vervanger voor een URL die verdwijnt, of null.
     *
     * Voor de verwijdermelding (TamRank_Auto_Redirect_On_Delete): die zet een
     * echte opvolger bovenaan en selecteert hem voor. Zelfde engine en scoring
     * als de 404-suggesties, maar gehouden aan de HOGE drempel. Een zwakke match
     * is als voorgeselecteerd doel niet beter dan de homepage die de melding
     * juist niet meer aanbiedt.
     *
     * @param string $path        Relatief pad van de verdwenen URL.
     * @param int[]  $exclude_ids Posts die geen antwoord mogen zijn: de
     *                            verwijderde post zelf en alles wat tegelijk wegging.
     * @return array|null { post_id, title, url, score } of null.
     */
    public function find_replacement( $path, $exclude_ids = array() ) {
        $tuning  = $this->get_tuning();
        $exclude = array_map( 'intval', (array) $exclude_ids );

        // De homepage is nooit de vervanger: dat is precies de redirect die
        // Google als soft 404 behandelt.
        $front = (int) get_option( 'page_on_front' );
        if ( $front ) {
            $exclude[] = $front;
        }
        $home = untrailingslashit( home_url( '/' ) );

        // Een datum uit de permalinkstructuur (/2024/03/15/slug/) zegt niets
        // over het onderwerp, maar collect_matches() slaat een pad dat zo
        // begint over als datum-archiefruis. Hier weten we dat het een echte
        // post was, dus de datum gaat eraf en de rest van het pad blijft.
        $path = preg_replace( '#^/?\d{4}/\d{2}/(\d{2}/)?#', '/', (string) $path );

        $best = null;
        foreach ( $this->collect_matches( $path ) as $match ) {
            if ( in_array( (int) $match['post_id'], $exclude, true ) ) {
                continue;
            }
            if ( untrailingslashit( (string) $match['url'] ) === $home ) {
                continue;
            }
            if ( $match['score'] < $tuning['high_confidence_threshold'] ) {
                continue;
            }
            if ( null === $best || $this->compare_matches( $match, $best ) < 0 ) {
                $best = $match;
            }
        }

        if ( null === $best ) {
            return null;
        }

        return array(
            'post_id' => (int) $best['post_id'],
            'title'   => (string) $best['title'],
            'url'     => (string) $best['url'],
            'score'   => (int) $best['score'],
        );
    }

    /**
     * Tel een beslissing over een match die buiten de suggestietabel werd
     * aangeboden, zodat de wekelijkse learning hem ook ziet.
     *
     * De verwijdermelding roept dit aan: de aangeboden pagina kiezen is een
     * acceptatie, iets anders kiezen een afwijzing van die match. Aanbieden
     * telt als 'suggested', net als save_suggestion() dat doet.
     *
     * @param int    $score  Score van de aangeboden match.
     * @param string $action 'suggested', 'accepted' of 'dismissed'.
     */
    public function record_decision( $score, $action ) {
        if ( ! in_array( $action, array( 'suggested', 'accepted', 'dismissed' ), true ) ) {
            return;
        }
        $this->update_stats( (int) $score, $action );
    }

    /**
     * Alle matches boven de minimumscore voor een URL, ongesorteerd.
     *
     * Een voorstel komt er alleen als het doel echt aannemelijk is: dezelfde
     * slug, dezelfde woorden, of minstens twee gedeelde hele woorden die samen
     * het grootste deel van de oude URL dekken. Liever geen voorstel dan een
     * fout voorstel.
     *
     * @param string $url_404 De URL of het pad.
     * @return array
     */
    private function collect_matches( $url_404 ) {
        $source = $this->parse_source( $url_404 );
        if ( null === $source ) {
            return array();
        }

        $tuning    = $this->get_tuning();
        $min_score = max( self::MIN_SCORE, (int) $tuning['min_similarity_score'] );
        $weights   = $this->term_weights( $source['terms'] );
        $front     = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        $self_path = untrailingslashit( $source['path'] );

        $matches = array();
        foreach ( $this->fetch_candidates( $source['terms'] ) as $post ) {
            if ( $front && (int) $post->ID === $front ) {
                continue;
            }
            if ( '1' === (string) get_post_meta( $post->ID, '_tam_rank_noindex', true ) ) {
                continue;
            }
            if ( null !== $source['lang'] ) {
                $lang = $this->post_language( $post );
                if ( $lang && $lang !== $source['lang'] ) {
                    continue;
                }
            }

            $permalink   = get_permalink( $post->ID );
            $target_path = untrailingslashit( (string) wp_parse_url( (string) $permalink, PHP_URL_PATH ) );
            // A post that lives at this very path makes a redirect onto itself.
            if ( $target_path === $self_path ) {
                continue;
            }

            $result = $this->score_candidate( $source, $post, $target_path, $weights );
            if ( null === $result || $result['score'] < $min_score ) {
                continue;
            }

            $matches[] = array(
                'post_id'          => $post->ID,
                'title'            => $post->post_title,
                'slug'             => $post->post_name,
                'url'              => $permalink,
                'post_type'        => $post->post_type,
                'score'            => $result['score'],
                'confidence_score' => round( $result['score'] / 100, 2 ),
                'match_reasons'    => $result['reasons'],
                // Tiebreak only (compare_matches()), not stored.
                'number_fit'       => $this->number_fit( $source['numbers'], $this->number_tokens( $post->post_name ) ),
                'slug_distance'    => levenshtein(
                    substr( strtolower( $source['slug'] ), 0, 255 ),
                    substr( strtolower( rawurldecode( (string) $post->post_name ) ), 0, 255 )
                ),
            );
        }

        return $matches;
    }

    /**
     * Ontleed een 404-URL tot wat de engine vergelijkt.
     *
     * Querystring en fragment eraf, een taalprefix (WPML/Polylang) eraf,
     * generieke WP-staarten (feed, amp, page/2, embed ...) eraf zodat de echte
     * slug overblijft. Archieven (category, tag, author), datumpaden en een pad
     * zonder bruikbare woorden krijgen geen voorstel.
     *
     * @param string $url_404
     * @return array|null { path, slug, terms, numbers, parents, lang } of null.
     */
    private function parse_source( $url_404 ) {
        $path = self::normalize_source( $url_404 );
        $trim = trim( $path, '/' );

        // Een site in een submap (/site/): die map is geen taal, archief of
        // woord. Het volledige pad blijft in 'path' voor opslag en de
        // zichzelf-check. De optie 'home' en niet home_url(): WPML zet daar
        // de taal van het request in (/en/), en die moet blijven staan.
        $home_path = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
        if ( '' !== $home_path && 0 === strpos( strtolower( $trim ) . '/', strtolower( $home_path ) . '/' ) ) {
            $trim = (string) substr( $trim, strlen( $home_path ) + 1 );
        }

        if ( '' === $trim || $this->should_skip_url( $trim ) ) {
            return null;
        }

        // Datumpaden: een archief, geen onderwerp.
        if ( preg_match( '#^\d{4}/\d{2}(/|$)#', $trim ) || preg_match( '#^\d{4}-\d{2}-\d{2}#', $trim ) || preg_match( '#(^|/)\d{8}$#', $trim ) ) {
            return null;
        }

        $segments = array_values( array_filter( explode( '/', strtolower( $trim ) ), 'strlen' ) );

        $lang  = null;
        $langs = $this->language_slugs();
        if ( $langs ) {
            if ( isset( $segments[0] ) && in_array( $segments[0], $langs, true ) ) {
                $lang = array_shift( $segments );
            } else {
                $lang = $this->default_language();
            }
        }

        if ( empty( $segments ) ) {
            return null;
        }

        // Een archief (/category/x/, /tag/x/, /author/x/) is geen bericht; een
        // bericht dat toevallig dezelfde woorden draagt is er geen vervanger van.
        $archive_bases = array( 'category', 'tag', 'author', 'product-category', 'product-tag', 'search' );
        foreach ( array( 'category_base', 'tag_base' ) as $base_option ) {
            $base = trim( (string) get_option( $base_option, '' ), '/' );
            if ( '' !== $base ) {
                $archive_bases[] = strtolower( $base );
            }
        }
        if ( in_array( $segments[0], $archive_bases, true ) ) {
            return null;
        }

        // Generieke staart eraf: /slug/feed/, /slug/amp/, /slug/page/2/.
        $generic = array( 'feed', 'rss', 'rss2', 'atom', 'rdf', 'amp', 'embed', 'trackback', 'print', 'index', 'attachment', 'comments' );
        while ( count( $segments ) > 1 ) {
            $last = preg_replace( '/\.(html?|php|aspx?|jsp)$/i', '', end( $segments ) );
            $prev = $segments[ count( $segments ) - 2 ];
            if ( in_array( $last, $generic, true ) || preg_match( '/^comment-page-\d+$/', $last ) ) {
                array_pop( $segments );
            } elseif ( ctype_digit( $last ) && 'page' === $prev ) {
                array_pop( $segments );
                array_pop( $segments );
            } else {
                break;
            }
        }
        if ( empty( $segments ) ) {
            return null;
        }

        $slug = preg_replace( '/\.(html?|php|aspx?|jsp)$/i', '', (string) array_pop( $segments ) );
        if ( strlen( $slug ) < 2 || in_array( $slug, $generic, true ) ) {
            return null;
        }

        $terms = $this->tokenize( $slug );
        if ( empty( $terms ) ) {
            return null;
        }

        $parents = array();
        foreach ( $segments as $segment ) {
            foreach ( $this->tokenize( $segment ) as $token ) {
                if ( ! in_array( $token, $terms, true ) ) {
                    $parents[] = $token;
                }
            }
        }

        return array(
            'path'    => $path,
            'slug'    => $slug,
            'terms'   => $terms,
            'numbers' => $this->number_tokens( $slug ),
            'parents' => array_values( array_unique( $parents ) ),
            'lang'    => $lang,
        );
    }

    /**
     * Bron van een suggestie: alleen het pad, zonder querystring of fragment.
     *
     * @param string $url REQUEST_URI of volledige URL.
     * @return string Pad dat met '/' begint.
     */
    public static function normalize_source( $url ) {
        $url = trim( (string) $url );
        if ( preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
            $path = wp_parse_url( $url, PHP_URL_PATH );
            $url  = is_string( $path ) ? $path : '/';
        }
        $url = preg_replace( '/[?#].*$/s', '', $url );
        return '/' . ltrim( (string) $url, '/' );
    }

    /**
     * Woorden uit een slug of titel: kleine letters, accenten eraf,
     * stopwoorden en losse getallen eruit, meervouds-s eraf.
     *
     * @param string $text
     * @return string[]
     */
    private function tokenize( $text ) {
        $text  = remove_accents( rawurldecode( (string) $text ) );
        $text  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
        $parts = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
        if ( false === $parts ) {
            $parts = preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
        }

        $tokens = array();
        foreach ( (array) $parts as $word ) {
            if ( strlen( $word ) < 2 || ctype_digit( $word ) || in_array( $word, self::STOPWORDS, true ) ) {
                continue;
            }
            // pages -> page, plugins -> plugin; analysis, access en status blijven.
            if ( strlen( $word ) > 3 && 's' === substr( $word, -1 ) && ! in_array( substr( $word, -2 ), array( 'ss', 'us', 'is' ), true ) ) {
                $word = substr( $word, 0, -1 );
            }
            $tokens[] = $word;
        }
        return array_values( array_unique( $tokens ) );
    }

    /**
     * Losse getallen uit een slug (page-3-nl -> [3]). tokenize() laat ze weg,
     * zodat de woorden-vergelijking er niet door verandert; hier tellen ze
     * als heel getal: 3 is geen 38. Voorloopnullen eraf (03 = 3).
     *
     * @param string $text
     * @return string[] Gesorteerd, uniek.
     */
    private function number_tokens( $text ) {
        $parts = preg_split( '/[^0-9]+/', remove_accents( rawurldecode( (string) $text ) ), -1, PREG_SPLIT_NO_EMPTY );
        $out   = array();
        foreach ( (array) $parts as $part ) {
            $trimmed = ltrim( $part, '0' );
            $out[]   = '' === $trimmed ? '0' : $trimmed;
        }
        $out = array_values( array_unique( $out ) );
        sort( $out );
        return $out;
    }

    /**
     * Passen de getallen van bron en doel bij elkaar?
     *
     *   2  allebei getallen, dezelfde (best-seo-plugin-2026 -> ...-2026);
     *   1  aan één kant of nergens een getal (about-2 -> about: de WP-staart);
     *   0  allebei getallen, andere (page-3 -> page-38): een ander item.
     *
     * @param string[] $source_numbers number_tokens() van de bron.
     * @param string[] $target_numbers number_tokens() van de kandidaat.
     * @return int
     */
    private function number_fit( $source_numbers, $target_numbers ) {
        if ( ! $source_numbers || ! $target_numbers ) {
            return 1;
        }
        return $source_numbers === $target_numbers ? 2 : 0;
    }

    /**
     * Volgorde van twee matches: hoogste score eerst. Bij gelijke score gaan
     * passende getallen voor, dan de slug die het dichtst bij de oude ligt,
     * dan de kortste slug, dan de oudste post. Nooit de volgorde van de query: die hangt van de
     * post-ID's af, en dan won bij gelijke score een willekeurig doel.
     *
     * @param array $a Match uit collect_matches().
     * @param array $b Match uit collect_matches().
     * @return int
     */
    private function compare_matches( $a, $b ) {
        $fit_a  = isset( $a['number_fit'] ) ? (int) $a['number_fit'] : 1;
        $fit_b  = isset( $b['number_fit'] ) ? (int) $b['number_fit'] : 1;
        $dist_a = isset( $a['slug_distance'] ) ? (int) $a['slug_distance'] : 0;
        $dist_b = isset( $b['slug_distance'] ) ? (int) $b['slug_distance'] : 0;
        $len_a  = strlen( isset( $a['slug'] ) ? (string) $a['slug'] : '' );
        $len_b  = strlen( isset( $b['slug'] ) ? (string) $b['slug'] : '' );
        return array( (int) $b['score'], $fit_b, $dist_a, $len_a, (int) $a['post_id'] )
            <=> array( (int) $a['score'], $fit_a, $dist_b, $len_b, (int) $b['post_id'] );
    }

    /**
     * Twee woorden zijn hetzelfde woord: gelijk, of bij lange woorden één
     * tikfout verschil.
     *
     * @param string $a
     * @param string $b
     * @return bool
     */
    private function same_word( $a, $b ) {
        if ( $a === $b ) {
            return true;
        }
        return strlen( $a ) >= 5 && strlen( $b ) >= 5 && levenshtein( $a, $b ) <= 1;
    }

    /**
     * Welke woorden uit $needles komen als heel woord voor in $haystack.
     *
     * @param string[] $needles
     * @param string[] $haystack
     * @return string[]
     */
    private function shared_words( $needles, $haystack ) {
        // Each haystack word backs at most one needle, so /horse-house/ does
        // not count twice against a page called just "house". Exact matches
        // claim their word first; a typo match takes what is left.
        $hits = array();
        $left = array();
        foreach ( $needles as $needle ) {
            $key = array_search( $needle, $haystack, true );
            if ( false !== $key ) {
                $hits[ $needle ] = true;
                unset( $haystack[ $key ] );
            } else {
                $left[] = $needle;
            }
        }
        foreach ( $left as $needle ) {
            foreach ( $haystack as $key => $word ) {
                if ( $this->same_word( $needle, $word ) ) {
                    $hits[ $needle ] = true;
                    unset( $haystack[ $key ] );
                    break;
                }
            }
        }
        // Keep the needles' own order.
        return array_values( array_filter( $needles, function ( $needle ) use ( $hits ) {
            return isset( $hits[ $needle ] );
        } ) );
    }

    /**
     * Zoektermen uit een slug. Gebruikt door de diagnose in ajax_generate_suggestions().
     *
     * @param string $slug
     * @return string[]
     */
    private function extract_search_terms( $slug ) {
        return $this->tokenize( $slug );
    }

    /**
     * Post types die een voorstel mogen zijn: publiek en te bekijken, zonder
     * bijlagen en zonder de sjablonen van paginabouwers.
     *
     * @return string[]
     */
    private function target_post_types() {
        $types = array();
        foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
            if ( in_array( $type, self::EXCLUDED_POST_TYPES, true ) || ! is_post_type_viewable( $type ) ) {
                continue;
            }
            $types[] = $type;
        }

        /**
         * Post types die als doel van een redirect-voorstel mogen dienen.
         *
         * @since 1.3.13
         * @param string[] $types
         */
        return array_values( array_unique( (array) apply_filters( 'tamrank_redirect_suggestion_post_types', $types ) ) );
    }

    /**
     * Kandidaten: gepubliceerde posts met minstens één zoekterm in slug of
     * titel, de meeste treffers eerst, pas daarna begrensd.
     *
     * @param string[] $terms
     * @return array
     */
    private function fetch_candidates( $terms ) {
        global $wpdb;

        $types = $this->target_post_types();
        if ( empty( $terms ) || empty( $types ) ) {
            return array();
        }
        $types_sql = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";

        $rel   = array();
        $where = array();
        $vals  = array();
        foreach ( $terms as $term ) {
            $rel[] = '(post_name LIKE %s) + (post_title LIKE %s)';
            $vals[] = '%' . $wpdb->esc_like( $term ) . '%';
            $vals[] = '%' . $wpdb->esc_like( $term ) . '%';
        }
        foreach ( $terms as $term ) {
            $where[] = '(post_title LIKE %s OR post_name LIKE %s)';
            $vals[] = '%' . $wpdb->esc_like( $term ) . '%';
            $vals[] = '%' . $wpdb->esc_like( $term ) . '%';
        }
        $vals[] = self::CANDIDATE_LIMIT;

        $rel_sql   = implode( ' + ', $rel );
        $where_sql = implode( ' OR ', $where );

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb->posts, an esc_sql()'d+quoted post-type list and runtime-built literal %s LIKE clauses are interpolated; all user values bound via prepare() placeholders; admin-context read, caching not applicable
        $sql = $wpdb->prepare(
            "SELECT ID, post_title, post_name, post_type, ({$rel_sql}) AS tr_rel
             FROM {$wpdb->posts}
             WHERE post_status = 'publish'
             AND post_type IN ({$types_sql})
             AND ({$where_sql})
             ORDER BY tr_rel DESC, ID DESC
             LIMIT %d",
            ...$vals
        );
        $results = $wpdb->get_results( $sql );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return is_array( $results ) ? $results : array();
    }

    /**
     * Gewicht per zoekterm: zeldzame woorden zeggen meer dan woorden die op
     * de halve site staan ('wordpress', 'seo'). Telt per term hoeveel
     * gepubliceerde posts hem in slug of titel dragen.
     *
     * @param string[] $terms
     * @return array<string,float>
     */
    private function term_weights( $terms ) {
        global $wpdb;

        $types = $this->target_post_types();
        if ( empty( $types ) ) {
            return array_fill_keys( $terms, 1.0 );
        }
        $types_sql = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";

        if ( null === $this->post_total ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb->posts and an esc_sql()'d+quoted post-type list are interpolated; no user values; admin-context read, cached on the instance
            $this->post_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$types_sql})" );
        }

        // All uncached terms in one pass over the posts table instead of one
        // COUNT per term.
        $missing = array_values( array_diff( array_unique( $terms ), array_keys( $this->term_df ) ) );
        if ( $missing ) {
            $sums = array();
            $args = array();
            foreach ( $missing as $i => $term ) {
                $like   = '%' . $wpdb->esc_like( $term ) . '%';
                $sums[] = "SUM( post_name LIKE %s OR post_title LIKE %s ) AS t{$i}";
                $args[] = $like;
                $args[] = $like;
            }
            $sums_sql = implode( ', ', $sums );
            // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb->posts, an esc_sql()'d+quoted post-type list and a runtime-built list of SUM(... LIKE %s ...) columns are interpolated; every term is bound via prepare(); admin-context read, cached on the instance
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT {$sums_sql} FROM {$wpdb->posts}
                 WHERE post_status = 'publish' AND post_type IN ({$types_sql})",
                $args
            ), ARRAY_N );
            // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            foreach ( $missing as $i => $term ) {
                $this->term_df[ $term ] = isset( $row[ $i ] ) ? (int) $row[ $i ] : 0;
            }
        }

        $weights = array();
        foreach ( $terms as $term ) {
            $weights[ $term ] = log( ( $this->post_total + 1 ) / ( $this->term_df[ $term ] + 1 ) ) + 0.1;
        }
        return $weights;
    }

    /**
     * Score van één kandidaat, of null als hij geen aannemelijk doel is.
     *
     *   100  dezelfde slug;
     *    95  dezelfde woorden (about-2 -> about, contact-us -> contact);
     * 50-90  minstens twee gedeelde hele woorden die samen minstens 60% van
     *        het gewicht van de oude slug dekken. Wat het doel aan eigen
     *        woorden toevoegt telt licht mee.
     *
     * @param array   $source      parse_source().
     * @param object  $post        Kandidaat (ID, post_name, post_title, post_type).
     * @param string  $target_path Pad van de kandidaat, zonder slash aan het eind.
     * @param array   $weights     term_weights().
     * @return array|null { score, reasons }
     */
    private function score_candidate( $source, $post, $target_path, $weights ) {
        $terms       = $source['terms'];
        $slug_words  = $this->tokenize( $post->post_name );
        $title_words = $this->tokenize( $post->post_title );

        if ( strtolower( $source['slug'] ) === strtolower( rawurldecode( (string) $post->post_name ) ) ) {
            return array(
                'score'   => 100,
                'reasons' => array( array( 'type' => 'positive', 'text' => __( 'Exact slug match', 'tam-rank' ) ) ),
            );
        }

        // Andere getallen aan beide kanten (page-3 tegenover page-38): een
        // ander item met dezelfde woorden. Nooit 'dezelfde woorden' (95), en
        // onder de hoge drempel zodat de verwijdermelding hem niet voorselecteert.
        $number_conflict = 0 === $this->number_fit(
            isset( $source['numbers'] ) ? $source['numbers'] : array(),
            $this->number_tokens( $post->post_name )
        );

        $sorted_terms = $terms;
        $sorted_slug  = $slug_words;
        sort( $sorted_terms );
        sort( $sorted_slug );
        if ( $sorted_slug && $sorted_terms === $sorted_slug && ! $number_conflict ) {
            return array(
                'score'   => 95,
                'reasons' => array( array(
                    'type' => 'positive',
                    'text' => sprintf( /* translators: %s: matched search terms */ __( 'Overlap in slug: "%s"', 'tam-rank' ), implode( '", "', $terms ) ),
                ) ),
            );
        }

        $in_slug  = $this->shared_words( $terms, $slug_words );
        $in_title = $this->shared_words( $terms, $title_words );
        $matched  = array_values( array_unique( array_merge( $in_slug, $in_title ) ) );

        // Eén gedeeld woord is toeval, geen opvolger.
        if ( count( $matched ) < 2 ) {
            return null;
        }

        $total = 0.0;
        $hit   = 0.0;
        foreach ( $terms as $term ) {
            $w      = isset( $weights[ $term ] ) ? $weights[ $term ] : 1.0;
            $total += $w;
            if ( in_array( $term, $matched, true ) ) {
                $hit += $w;
            }
        }
        $source_cover = $total > 0 ? $hit / $total : 0;
        if ( $source_cover < self::MIN_COVERAGE ) {
            return null;
        }

        $target_cover = $slug_words ? count( $this->shared_words( $slug_words, $terms ) ) / count( $slug_words ) : 0;
        $score        = 50 + 40 * ( 0.7 * $source_cover + 0.3 * $target_cover );

        $reasons = array();
        if ( $in_slug ) {
            $reasons[] = array(
                'type' => 'positive',
                'text' => sprintf( /* translators: %s: matched search terms */ __( 'Overlap in slug: "%s"', 'tam-rank' ), implode( '", "', $in_slug ) ),
            );
        }
        if ( $in_title ) {
            $reasons[] = array(
                'type' => 'positive',
                'text' => sprintf( /* translators: %s: matched search terms */ __( 'Overlap in title: "%s"', 'tam-rank' ), implode( '", "', $in_title ) ),
            );
        }
        if ( count( $matched ) >= 3 ) {
            $reasons[] = array(
                'type' => 'positive',
                'text' => sprintf( /* translators: %d: number of matching words */ __( '%d+ words match', 'tam-rank' ), count( $matched ) ),
            );
        }

        // Oudersegmenten wegen licht mee: /blog/x/ naar een post onder /blog/.
        if ( $source['parents'] ) {
            $target_segments = $this->tokenize( str_replace( '/', ' ', $target_path ) );
            if ( $this->shared_words( $source['parents'], $target_segments ) ) {
                $score += 3;
            }
        }

        $score = min( 94, round( $score ) );
        if ( $number_conflict ) {
            $score -= self::NUMBER_CONFLICT_PENALTY;
        }

        return array(
            'score'   => (int) $score,
            'reasons' => $reasons,
        );
    }

    /**
     * Taalslugs van WPML of Polylang, leeg zonder meertaligheid.
     *
     * @return string[]
     */
    private function language_slugs() {
        if ( function_exists( 'pll_languages_list' ) ) {
            return array_map( 'strtolower', (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filter; the name is WPML's, not ours.
        $wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
        if ( is_array( $wpml ) && $wpml ) {
            return array_map( 'strtolower', array_keys( $wpml ) );
        }
        return array();
    }

    /**
     * Standaardtaal van de site (de URL's zonder taalprefix).
     *
     * @return string|null
     */
    private function default_language() {
        if ( function_exists( 'pll_default_language' ) ) {
            $lang = pll_default_language( 'slug' );
            return $lang ? strtolower( (string) $lang ) : null;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filter; the name is WPML's, not ours.
        $lang = apply_filters( 'wpml_default_language', null );
        return $lang ? strtolower( (string) $lang ) : null;
    }

    /**
     * Taal van een post, of null als de site of de post er geen heeft.
     *
     * @param object $post
     * @return string|null
     */
    private function post_language( $post ) {
        if ( function_exists( 'pll_get_post_language' ) ) {
            $lang = pll_get_post_language( (int) $post->ID, 'slug' );
            return $lang ? strtolower( (string) $lang ) : null;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filter; the name is WPML's, not ours.
        $lang = apply_filters( 'wpml_element_language_code', null, array(
            'element_id'   => (int) $post->ID,
            'element_type' => 'post_' . $post->post_type,
        ) );
        return $lang ? strtolower( (string) $lang ) : null;
    }

    /**
     * Sla een suggestie op in de database
     *
     * @param string $url_404     De 404 URL
     * @param int    $target_id   Target post ID
     * @param string $target_url  Target URL
     * @param int    $score       Similarity score
     * @param float  $confidence  Confidence score
     * @param array  $reasons     Match reasons
     * @return int|false Insert ID of false bij fout
     */
    public function save_suggestion( $url_404, $target_id, $target_url, $score, $confidence = 0, $reasons = array() ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';

        // De bron is altijd een kaal pad: de redirect die eruit komt vangt dan
        // elke querystring-variant op, en de hertoetsing vindt hem in de log.
        $url_404 = self::normalize_source( $url_404 );

        // Check of suggestie al bestaat
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; user values bound via prepare() placeholders; admin-context read, caching not applicable
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $table_name WHERE source_url = %s AND target_url = %s",
            $url_404,
            $target_url
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $existing ) {
            return $existing;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirect_suggestions); admin-context insert, caching not applicable
        $result = $wpdb->insert(
            $table_name,
            array(
                'source_url'       => $url_404,
                'target_id'        => $target_id,
                'target_url'       => $target_url,
                'score'            => $score,
                'confidence_score' => $confidence,
                'status'           => 'pending',
                'match_reasons'    => wp_json_encode( $reasons ),
                'created_at'       => current_time( 'mysql' ),
            ),
            array( '%s', '%d', '%s', '%d', '%f', '%s', '%s', '%s' )
        );

        // Update statistieken
        $this->update_stats( $score, 'suggested' );

        return $result ? $wpdb->insert_id : false;
    }

    /**
     * Pending suggesties opnieuw toetsen vóór ze geteld of getoond worden.
     *
     * Een pending rij die niet meer klopt verdwijnt; er is nog niets over
     * beslist, dus er gaat niets verloren. Ze klopt niet meer als:
     *   1. het doel weg is, niet gepubliceerd, noindex of de homepage;
     *   2. de bron geen echte 404 meer in de log heeft (alleen ruis, gewist,
     *      of opgeslagen met een querystring van vóór de normalisatie);
     *   3. een actieve redirect (exact of regex) de bron al opvangt;
     *   4. de ruisregels van nu de bron ruis noemen.
     * Daarna worden rijen van een oudere matching eenmalig opnieuw gescoord.
     *
     * @since 1.3.13
     * @return int Aantal verwijderde rijen.
     */
    public function revalidate_pending() {
        global $wpdb;

        if ( $this->revalidated ) {
            return 0;
        }
        $this->revalidated = true;

        $table   = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $log     = $wpdb->prefix . 'tam_rank_404_log';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- existence check on a custom plugin table; table name bound via prepare(); admin-context, caching not applicable
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return 0;
        }

        // 1. Het doel.
        $front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only prefix-built table identifiers are interpolated, the front page id uses a %d placeholder; admin-context write, caching not applicable
        $by_reason = array( 'target' => 0, 'not_404' => 0, 'redirected' => 0, 'regex_or_noise' => 0 );
        $by_reason['target'] = (int) $wpdb->query( $wpdb->prepare(
            "DELETE s FROM {$table} s
             LEFT JOIN {$wpdb->posts} p ON p.ID = s.target_id
             WHERE s.status = 'pending'
             AND ( p.ID IS NULL OR p.post_status <> 'publish' OR p.ID = %d
                   OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m
                               WHERE m.post_id = p.ID AND m.meta_key = '_tam_rank_noindex' AND m.meta_value = '1' ) )",
            $front
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // 2. De bron is nog een echte 404 in de log, onder precies dit pad.
        $real = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::real_sql() : '1=1';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only prefix-built table identifiers and the plugin's own noise predicate are interpolated, no user values; admin-context write, caching not applicable
        $by_reason['not_404'] = (int) $wpdb->query(
            "DELETE s FROM {$table} s
             LEFT JOIN ( SELECT DISTINCT SUBSTRING_INDEX( url, '?', 1 ) AS tr_path FROM {$log} WHERE {$real} ) l
                    ON l.tr_path = s.source_url
             WHERE s.status = 'pending' AND l.tr_path IS NULL"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // 3. Een exacte redirect vangt de bron al op.
        if ( class_exists( 'TamRank_404_Resolution' ) ) {
            $unresolved = TamRank_404_Resolution::unresolved_sql_for_column( 's.source_url' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the prefix-built table identifier and the plugin's own resolution predicate are interpolated, no user values; admin-context write, caching not applicable
            $by_reason['redirected'] = (int) $wpdb->query( "DELETE s FROM {$table} s WHERE s.status = 'pending' AND NOT ( {$unresolved} )" );
        }

        // 3b en 4. Regex-redirects en de ruisregels werken per bron in PHP.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built table identifier is interpolated, no user values; admin-context read, caching not applicable
        $sources = (array) $wpdb->get_col( "SELECT DISTINCT source_url FROM {$table} WHERE status = 'pending'" );
        $drop    = array();
        if ( $sources && class_exists( 'TamRank_404_Resolution' ) && TamRank_404_Resolution::has_regex_rules() ) {
            $drop = array_diff( $sources, TamRank_404_Resolution::drop_regex_resolved( $sources ) );
        }
        foreach ( $sources as $source ) {
            if ( $this->should_skip_url( trim( (string) $source, '/' ) ) ) {
                $drop[] = $source;
            } elseif ( class_exists( 'TamRank_404_Noise' ) && 'echt' !== TamRank_404_Noise::tier( TamRank_404_Noise::classify( $source ) ) ) {
                $drop[] = $source;
            }
        }
        $by_reason['regex_or_noise'] = $this->delete_pending_for_sources( array_values( array_unique( $drop ) ) );
        $this->revalidation_removed  = $by_reason;
        $this->rescore_legacy_pending();

        return array_sum( $by_reason );
    }

    /**
     * Verwijder de pending rijen van deze bronnen.
     *
     * @param string[] $sources
     * @return int
     */
    private function delete_pending_for_sources( $sources ) {
        global $wpdb;

        $table   = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $removed = 0;
        foreach ( array_chunk( $sources, 100 ) as $chunk ) {
            $in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the prefix-built table identifier and a runtime-built list of %s placeholders are interpolated; every source is bound via prepare(); admin-context write, caching not applicable
            $removed += (int) $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$table} WHERE status = 'pending' AND source_url IN ({$in})",
                ...$chunk
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
        }
        return $removed;
    }

    /**
     * Pending rijen van een oudere matching opnieuw scoren, 25 bronnen per
     * request. Stelt de huidige engine hetzelfde doel voor, dan krijgt de rij
     * de nieuwe score; anders blijft ze staan met haar oude score. Niets
     * verdwijnt hier: rijen die echt niet meer kunnen ruimt
     * revalidate_pending() op.
     *
     * Voortgang in de optie tamrank_redirect_sugg_engine: de hoogste rij-id
     * van vóór de upgrade en hoe ver de pass is. Nieuwe rijen zijn al van de
     * huidige engine en blijven buiten schot.
     *
     * Mislukt een lees- of schrijfactie, dan stopt de portie bij die bron:
     * de cursor schuift er niet voorbij en de pass wordt niet afgesloten,
     * zodat rescored_sql() de rijen verborgen houdt tot een volgend request
     * ze wel toetst.
     *
     * @return int Aantal opnieuw gescoorde rijen.
     */
    private function rescore_legacy_pending() {
        global $wpdb;

        $state = get_option( 'tamrank_redirect_sugg_engine', array() );
        $state = is_array( $state ) ? $state : array();
        if ( isset( $state['version'] ) && (int) $state['version'] >= self::ENGINE_VERSION ) {
            return 0;
        }

        $table = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        if ( ! isset( $state['upto'] ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built table identifier is interpolated, no user values; admin-context read, caching not applicable
            $upto = $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
            if ( '' !== $wpdb->last_error ) {
                return 0;
            }
            $state = array( 'upto' => (int) $upto, 'cursor' => 0 );
        }

        $batch = 25;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built table identifier is interpolated, the bounds use %d placeholders; admin-context read, caching not applicable
        $groups = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT source_url, MIN(id) AS first_id FROM {$table}
             WHERE status = 'pending' AND id > %d AND id <= %d
             GROUP BY source_url ORDER BY first_id ASC LIMIT %d",
            (int) $state['cursor'],
            (int) $state['upto'],
            $batch
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $failed = '' !== $wpdb->last_error;

        $rescored = 0;
        foreach ( $failed ? array() : $groups as $group ) {
            $fresh = array();
            foreach ( $this->generate_suggestions( $group->source_url ) as $match ) {
                $fresh[ (int) $match['post_id'] ] = $match;
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built table identifier is interpolated, user values bound via prepare(); admin-context read, caching not applicable
            $rows = (array) $wpdb->get_results( $wpdb->prepare(
                "SELECT id, target_id FROM {$table} WHERE status = 'pending' AND source_url = %s AND id <= %d",
                $group->source_url,
                (int) $state['upto']
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ( '' !== $wpdb->last_error ) {
                $failed = true;
                break;
            }

            foreach ( $rows as $row ) {
                $target = (int) $row->target_id;
                if ( isset( $fresh[ $target ] ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirect_suggestions); admin-context update, caching not applicable
                    $done = $wpdb->update(
                        $table,
                        array(
                            'score'            => $fresh[ $target ]['score'],
                            'confidence_score' => $fresh[ $target ]['confidence_score'],
                            'match_reasons'    => wp_json_encode( $fresh[ $target ]['match_reasons'] ),
                        ),
                        array( 'id' => (int) $row->id ),
                        array( '%d', '%f', '%s' ),
                        array( '%d' )
                    );
                    $rescored += (int) $done;
                } else {
                    // Het huidige matching stelt dit doel niet voor. De rij
                    // blijft staan met haar oude score: een beheerder kan er
                    // nog over beslissen. Wat echt niet meer kan (doel weg,
                    // niet gepubliceerd, noindex, bron opgevangen of ruis)
                    // heeft revalidate_pending() hiervóór al verwijderd.
                    $done = 0;
                }
                if ( false === $done ) {
                    $failed = true;
                    break 2;
                }
            }

            $state['cursor'] = max( (int) $state['cursor'], (int) $group->first_id );
        }

        if ( ! $failed && count( $groups ) < $batch ) {
            $state = array( 'version' => self::ENGINE_VERSION );
        }
        update_option( 'tamrank_redirect_sugg_engine', $state, false );

        return $rescored;
    }

    /**
     * SQL-voorwaarde die pending rijen van de oude engine verbergt zolang
     * rescore_legacy_pending() hun portie nog niet heeft getoetst. Zonder
     * deze rem tonen lijst en tellers bij meer dan 25 bronnen nog oude
     * scores, en kan een beheerder een zwakke match accepteren.
     *
     * @param string $column Kolom met de rij-id, bijvoorbeeld 's.id'.
     * @return string
     */
    private function rescored_sql( $column = 'id' ) {
        $state = get_option( 'tamrank_redirect_sugg_engine', array() );
        if ( ! is_array( $state ) || isset( $state['version'] ) || ! isset( $state['upto'] ) ) {
            return '1=1';
        }
        return sprintf( 'NOT ( %1$s > %2$d AND %1$s <= %3$d )', $column, (int) $state['cursor'], (int) $state['upto'] );
    }

    /**
     * Haal suggesties op voor weergave
     *
     * @param int    $limit  Maximum aantal resultaten
     * @param string $status Filter op status
     * @param string $quality Filter op kwaliteit ('high', 'low', 'all')
     * @return array Array met suggesties
     */
    public function get_suggestions( $limit = 50, $status = 'pending', $quality = 'all' ) {
        global $wpdb;

        $this->revalidate_pending();

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $tuning = $this->get_tuning();

        $where_clauses = array( "s.status = %s" );
        $where_values = array( $status );
        if ( 'pending' === $status ) {
            $where_clauses[] = $this->rescored_sql( 's.id' );
        }

        // Filter op kwaliteit
        if ( $quality === 'high' ) {
            $where_clauses[] = "s.score >= %d";
            $where_values[] = $tuning['medium_confidence_threshold'];
        } elseif ( $quality === 'low' ) {
            $where_clauses[] = "s.score < %d";
            $where_values[] = $tuning['medium_confidence_threshold'];
        }

        $where_sql = implode( ' AND ', $where_clauses );

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table name, $wpdb->posts and a runtime-built WHERE clause of literal %s/%d placeholders are interpolated; all user values bound via prepare() placeholders; admin-context read, caching not applicable
        $sql = $wpdb->prepare(
            "SELECT s.*, p.post_title as target_title
             FROM $table_name s
             LEFT JOIN {$wpdb->posts} p ON s.target_id = p.ID
             WHERE $where_sql
             ORDER BY s.confidence_score DESC, s.score DESC, s.created_at DESC
             LIMIT %d",
            array_merge( $where_values, array( $limit ) )
        );
        $results = $wpdb->get_results( $sql );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Decode match_reasons
        foreach ( $results as &$row ) {
            if ( ! empty( $row->match_reasons ) ) {
                $row->match_reasons = json_decode( $row->match_reasons, true );
            } else {
                $row->match_reasons = array();
            }
        }

        return $results;
    }

    /**
     * Tel suggesties per status
     *
     * @return array Counts per status + quality
     */
    public function count_suggestions() {
        global $wpdb;

        $this->revalidate_pending();

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $tuning = $this->get_tuning();

        $counts = array(
            'pending'      => 0,
            'accepted'     => 0,
            'dismissed'    => 0,
            'ignored'      => 0,
            'high_quality' => 0,
            'low_quality'  => 0,
        );

        $rescored = $this->rescored_sql();

        // Basis counts per status
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; no user values; admin-context read, caching not applicable
        $results = $wpdb->get_results(
            "SELECT status, COUNT(*) as count FROM $table_name WHERE status <> 'pending' OR $rescored GROUP BY status"
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ( $results as $row ) {
            if ( isset( $counts[ $row->status ] ) ) {
                $counts[ $row->status ] = (int) $row->count;
            }
        }

        // Quality counts voor pending
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; user values bound via prepare() placeholders; admin-context read, caching not applicable
        $counts['high_quality'] = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE status = 'pending' AND $rescored AND score >= %d",
            $tuning['medium_confidence_threshold']
        ) );
        $counts['low_quality'] = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE status = 'pending' AND $rescored AND score < %d",
            $tuning['medium_confidence_threshold']
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $counts;
    }

    /**
     * Accepteer een suggestie en maak redirect aan
     *
     * @param int $suggestion_id Suggestie ID
     * @return bool|WP_Error True bij succes
     */
    public function accept_suggestion( $suggestion_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; user value bound via prepare() placeholder; admin-context read, caching not applicable
        $suggestion = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d",
            $suggestion_id
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( ! $suggestion ) {
            return new WP_Error( 'not_found', __( 'Suggestion not found', 'tam-rank' ) );
        }

        // Maak redirect aan via redirect manager
        $redirect_manager = new TamRank_Redirect_Manager();
        $result = $redirect_manager->create_redirect(
            $suggestion->source_url,
            $suggestion->target_url,
            '301',
            true // auto_generated = true
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Update redirect met created_by
        $redirects_table = $wpdb->prefix . 'tam_rank_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirects); admin-context update, caching not applicable
        $wpdb->update(
            $redirects_table,
            array( 'created_by' => 'suggestion' ),
            array( 'source_url' => $suggestion->source_url ),
            array( '%s' ),
            array( '%s' )
        );

        // Update suggestie status
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirect_suggestions); admin-context update, caching not applicable
        $wpdb->update(
            $table_name,
            array(
                'status'      => 'accepted',
                'decision_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $suggestion_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        // Update statistieken
        $this->update_stats( $suggestion->score, 'accepted' );

        return true;
    }

    /**
     * Wijs een suggestie af
     *
     * @param int $suggestion_id Suggestie ID
     * @return bool True bij succes
     */
    public function dismiss_suggestion( $suggestion_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';

        // Haal score op voor statistieken
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; user value bound via prepare() placeholder; admin-context read, caching not applicable
        $suggestion = $wpdb->get_row( $wpdb->prepare(
            "SELECT score FROM $table_name WHERE id = %d",
            $suggestion_id
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirect_suggestions); admin-context update, caching not applicable
        $result = $wpdb->update(
            $table_name,
            array(
                'status'      => 'dismissed',
                'decision_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $suggestion_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        if ( $result !== false && $suggestion ) {
            $this->update_stats( $suggestion->score, 'dismissed' );
        }

        return $result !== false;
    }

    /**
     * Update statistieken voor learning
     *
     * @param int    $score Score van de suggestie
     * @param string $action 'suggested', 'accepted', of 'dismissed'
     */
    private function update_stats( $score, $action ) {
        global $wpdb;

        // $action becomes a column name below: only the three known actions.
        if ( ! in_array( $action, array( 'suggested', 'accepted', 'dismissed' ), true ) ) {
            return;
        }

        $stats_table = $wpdb->prefix . 'tam_rank_redirect_stats';

        // Check of tabel bestaat
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery --admin-context existence check, caching not applicable
        $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $stats_table ) );
        if ( ! $table_exists ) {
            return;
        }

        // Bepaal score range
        if ( $score >= 80 ) {
            $range = '80-100';
        } elseif ( $score >= 60 ) {
            $range = '60-79';
        } else {
            $range = '40-59';
        }

        $column = $action . '_count';

        // Upsert statistiek
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_stats) is interpolated; user value bound via prepare() placeholder; admin-context read, caching not applicable
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $stats_table WHERE score_range = %s AND match_type = 'overall'",
            $range
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $existing ) {
            // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_stats) and an internally-derived column name (<action>_count, where <action> is one of the hardcoded literals 'suggested'/'accepted'/'dismissed') are interpolated; user values bound via prepare() placeholders; admin-context update, caching not applicable
            $wpdb->query( $wpdb->prepare(
                "UPDATE $stats_table SET {$column} = {$column} + 1, last_updated = %s WHERE id = %d",
                current_time( 'mysql' ),
                $existing
            ) );
            // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirect_stats); admin-context insert, caching not applicable
            $wpdb->insert(
                $stats_table,
                array(
                    'score_range'     => $range,
                    'match_type'      => 'overall',
                    $column           => 1,
                    'last_updated'    => current_time( 'mysql' ),
                ),
                array( '%s', '%s', '%d', '%s' )
            );
        }
    }

    /**
     * Markeer oude suggesties als ignored
     */
    public function mark_old_suggestions_ignored() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $cutoff_date = gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::DAYS_UNTIL_IGNORED . ' days' ) );

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; values bound via prepare() placeholders; cron/admin-context update, caching not applicable
        $affected = $wpdb->query( $wpdb->prepare(
            "UPDATE $table_name
             SET status = 'ignored', decision_at = %s
             WHERE status = 'pending' AND created_at < %s",
            current_time( 'mysql' ),
            $cutoff_date
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $affected;
    }


    /**
     * Run wekelijkse learning op basis van statistieken
     */
    public function run_weekly_learning() {
        global $wpdb;

        $stats_table = $wpdb->prefix . 'tam_rank_redirect_stats';
        $tuning = $this->get_tuning();

        // Check of tabel bestaat
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery --cron/admin-context existence check, caching not applicable
        $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $stats_table ) );
        if ( ! $table_exists ) {
            return;
        }

        // Haal statistieken op
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_stats) is interpolated; no user values; cron/admin-context read, caching not applicable
        $stats = $wpdb->get_results(
            "SELECT score_range, suggested_count, accepted_count, dismissed_count
             FROM $stats_table WHERE match_type = 'overall'"
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $updated = false;

        foreach ( $stats as $stat ) {
            $total_decisions = $stat->accepted_count + $stat->dismissed_count;

            if ( $total_decisions < 5 ) {
                continue; // Niet genoeg data
            }

            $acceptance_rate = $stat->accepted_count / $total_decisions;

            // Pas minimum score aan op basis van lage score range
            if ( $stat->score_range === '40-59' && $acceptance_rate < 0.3 ) {
                // Lage scores worden vaak afgewezen → verhoog minimum
                $tuning['min_similarity_score'] = min( 50, $tuning['min_similarity_score'] + 2 );
                $updated = true;
            }

            // Pas gewichten aan
            if ( $stat->score_range === '80-100' && $acceptance_rate > 0.8 ) {
                // Hoge scores worden vaak geaccepteerd → boost confidence thresholds
                $tuning['high_confidence_threshold'] = max( 75, $tuning['high_confidence_threshold'] - 1 );
                $updated = true;
            }
        }

        if ( $updated ) {
            update_option( 'tamrank_redirect_tuning', $tuning );
            $this->tuning = null; // Clear cache
        }
    }

    /**
     * Genereer suggesties voor alle 404 URLs zonder suggesties
     *
     * @param int $limit Maximum aantal te verwerken 404s
     * @return int Aantal gegenereerde suggesties
     */
    public function generate_suggestions_for_404s( $limit = 50 ) {
        global $wpdb;

        $log_table = $wpdb->prefix . 'tam_rank_404_log';
        $suggestions_table = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $redirects_table = $wpdb->prefix . 'tam_rank_redirects';

        // Flagged noise (TamRank_404_Noise) never gets a suggestion.
        $real_404 = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::real_sql( 'l.noise' ) : '1=1';

        // Haal 404 URLs op die nog geen suggestie of redirect hebben
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only prefix-built table identifiers are interpolated; the %d limit is bound via prepare(); admin-context read, caching not applicable
        // Per pad zonder querystring, zoals save_suggestion() de bron opslaat.
        $sql = $wpdb->prepare(
            "SELECT SUBSTRING_INDEX(l.url, '?', 1) AS url
             FROM $log_table l
             LEFT JOIN $suggestions_table s ON SUBSTRING_INDEX(l.url, '?', 1) = s.source_url
             LEFT JOIN $redirects_table r ON l.url = r.source_url OR SUBSTRING_INDEX(l.url, '?', 1) = r.source_url
             WHERE s.id IS NULL AND r.id IS NULL AND {$real_404}
             GROUP BY SUBSTRING_INDEX(l.url, '?', 1)
             ORDER BY MAX(l.timestamp) DESC
             LIMIT %d",
            $limit
        );
        $urls = $wpdb->get_col( $sql );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $total_suggestions = 0;

        foreach ( $urls as $url ) {
            $suggestions = $this->generate_suggestions( $url );

            foreach ( $suggestions as $suggestion ) {
                $saved = $this->save_suggestion(
                    $url,
                    $suggestion['post_id'],
                    $suggestion['url'],
                    $suggestion['score'],
                    $suggestion['confidence_score'],
                    $suggestion['match_reasons']
                );

                if ( $saved ) {
                    $total_suggestions++;
                }
            }
        }

        return $total_suggestions;
    }


    // ========================================
    // AJAX HANDLERS
    // ========================================

    /**
     * AJAX: Haal suggesties op
     */
    public function ajax_get_suggestions() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        $status = isset( $_POST['status'] ) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'pending';
        $quality = isset( $_POST['quality'] ) ? sanitize_text_field(wp_unslash($_POST['quality'])) : 'all';

        $suggestions = $this->get_suggestions( 50, $status, $quality );
        $counts = $this->count_suggestions();

        wp_send_json_success( array(
            'suggestions' => $suggestions,
            'counts'      => $counts,
        ) );
    }

    /**
     * AJAX: Accepteer suggestie
     */
    public function ajax_accept_suggestion() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        // Basis-actie: FREE-feature (redirect_suggestions_basic)
        if ( ! tam_rank_can_use_feature( 'redirect_suggestions_basic' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        $suggestion_id = isset( $_POST['suggestion_id'] ) ? intval( $_POST['suggestion_id'] ) : 0;
        if ( ! $suggestion_id && isset( $_POST['id'] ) ) {
            // The Redirects tab posted this id as `id` up to 1.3.9; keep reading
            // that name too, so an admin page served from cache still resolves to
            // a real suggestion instead of failing with "not found".
            $suggestion_id = intval( $_POST['id'] );
        }

        if ( ! $suggestion_id ) {
            wp_send_json_error(array('message' => tamrank__('error_invalid_suggestion', 'Invalid suggestion ID.'), 'code' => 'not_found'));
        }

        $result = $this->accept_suggestion( $suggestion_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error(array('message' => $result->get_error_message(), 'code' => $result->get_error_code() ?: 'request_failed'));
        }

        // Trigger automatische learning
        $this->maybe_trigger_learning();

        wp_send_json_success( array( 'message' => tamrank__( 'suggestion_accepted', 'Redirect created' ) ) );
    }

    /**
     * AJAX: Wijs suggestie af
     */
    public function ajax_dismiss_suggestion() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        // Basis-actie: FREE
        if ( ! tam_rank_can_use_feature( 'redirect_suggestions_basic' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        $suggestion_id = isset( $_POST['suggestion_id'] ) ? intval( $_POST['suggestion_id'] ) : 0;
        if ( ! $suggestion_id && isset( $_POST['id'] ) ) {
            // The Redirects tab posted this id as `id` up to 1.3.9; keep reading
            // that name too, so an admin page served from cache still resolves to
            // a real suggestion instead of failing with "not found".
            $suggestion_id = intval( $_POST['id'] );
        }

        if ( ! $suggestion_id ) {
            wp_send_json_error(array('message' => tamrank__('error_invalid_suggestion', 'Invalid suggestion ID.'), 'code' => 'not_found'));
        }

        $result = $this->dismiss_suggestion( $suggestion_id );

        if ( ! $result ) {
            wp_send_json_error(array('message' => tamrank__('error_suggestion_reject', 'Could not reject the suggestion.'), 'code' => 'save_failed'));
        }

        // Trigger automatische learning
        $this->maybe_trigger_learning();

        wp_send_json_success( array( 'message' => tamrank__( 'suggestion_dismissed', 'Suggestion rejected' ) ) );
    }

    /**
     * AJAX: Genereer nieuwe suggesties
     */
    public function ajax_generate_suggestions() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        // Basis-actie: FREE
        if ( ! tam_rank_can_use_feature( 'redirect_suggestions_basic' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        global $wpdb;

        // Debug: check hoeveel 404s er zijn
        $log_table = $wpdb->prefix . 'tam_rank_404_log';
        $suggestions_table = $wpdb->prefix . 'tam_rank_redirect_suggestions';
        $redirects_table = $wpdb->prefix . 'tam_rank_redirects';

        // Flagged noise (TamRank_404_Noise) is left out of every count here.
        $real_404   = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::real_sql() : '1=1';
        $real_404_l = class_exists( 'TamRank_404_Noise' ) ? TamRank_404_Noise::real_sql( 'l.noise' ) : '1=1';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_404_log) and the plugin's own noise predicate are interpolated; no user values; admin-context read, caching not applicable
        $total_404s = $wpdb->get_var( "SELECT COUNT(*) FROM $log_table WHERE $real_404" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_404_log) and the plugin's own noise predicate are interpolated; no user values; admin-context read, caching not applicable
        $unique_404s = $wpdb->get_var( "SELECT COUNT(DISTINCT url) FROM $log_table WHERE $real_404" );

        // Check welke 404s nog geen suggesties hebben
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only prefix-built table identifiers are interpolated; no user values; admin-context read, caching not applicable
        $unprocessed = $wpdb->get_results(
            "SELECT DISTINCT l.url
             FROM $log_table l
             LEFT JOIN $suggestions_table s ON l.url = s.source_url
             LEFT JOIN $redirects_table r ON l.url = r.source_url
             WHERE s.id IS NULL AND r.id IS NULL AND $real_404_l
             LIMIT 20"
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Filter URLs die worden overgeslagen en sorteer op kwaliteit
        $filtered_urls = array();
        $valid_urls_with_terms = array();
        foreach ( $unprocessed as $row ) {
            $path = trim( $row->url, '/' );
            if ( $this->should_skip_url( $path ) ) {
                $filtered_urls[] = $row->url;
            } else {
                // Extract zoektermen om kwaliteit te bepalen
                $path_parts = explode( '/', $path );
                $slug = end( $path_parts );
                $slug = preg_replace( '/\.(html?|php|aspx?|jsp)$/i', '', $slug );
                $terms = $this->extract_search_terms( $slug );
                $valid_urls_with_terms[] = array(
                    'url'   => $row->url,
                    'terms' => $terms,
                    'count' => count( $terms ),
                );
            }
        }

        // Sorteer op kwaliteit: aantal termen, dan totale lengte van termen
        usort( $valid_urls_with_terms, function( $a, $b ) {
            // Eerst op aantal termen
            if ( $a['count'] !== $b['count'] ) {
                return $b['count'] - $a['count'];
            }
            // Dan op totale lengte van alle termen (langere woorden = betere kwaliteit)
            $len_a = array_sum( array_map( 'strlen', $a['terms'] ) );
            $len_b = array_sum( array_map( 'strlen', $b['terms'] ) );
            return $len_b - $len_a;
        });

        $valid_urls = array_column( $valid_urls_with_terms, 'url' );

        $debug_info = array(
            'total_404_entries' => (int) $total_404s,
            'unique_404_urls'   => (int) $unique_404s,
            'filtered_urls'     => $filtered_urls,
            'valid_urls'        => $valid_urls,
        );

        // Geen tuning-reset hier. run_weekly_learning() mag min_similarity_score
        // tot 50 ophogen; een reset boven 30 wiste dat bij elke klik op Generate.

        // Genereer suggesties
        $generated = $this->generate_suggestions_for_404s( 100 );

        // Als er geldige URLs waren maar geen suggesties gegenereerd, test handmatig
        if ( $generated === 0 && ! empty( $valid_urls_with_terms ) ) {
            // Pak de URL met de meeste zoektermen
            $best_url_data = $valid_urls_with_terms[0];
            $test_url = $best_url_data['url'];
            $test_suggestions = $this->generate_suggestions( $test_url );
            $debug_info['test_url'] = $test_url;
            $debug_info['test_result'] = $test_suggestions;

            // Extra debug: zoek termen en potentiële matches
            $path = trim( $test_url, '/' );
            $path_parts = explode( '/', $path );
            $slug = end( $path_parts );
            $slug = preg_replace( '/\.(html?|php|aspx?|jsp)$/i', '', $slug );
            $search_terms = $this->extract_search_terms( $slug );
            $debug_info['extracted_terms'] = $search_terms;

            // Check of er überhaupt posts zijn met deze termen
            if ( ! empty( $search_terms ) ) {
                $like_clauses = array();
                $like_values = array();
                foreach ( $search_terms as $term ) {
                    $like_clauses[] = "(post_title LIKE %s OR post_name LIKE %s)";
                    $like_values[] = '%' . $wpdb->esc_like( $term ) . '%';
                    $like_values[] = '%' . $wpdb->esc_like( $term ) . '%';
                }
                $like_sql = implode( ' OR ', $like_clauses );
                // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb->posts and runtime-built literal %s LIKE clauses are interpolated; all search values bound via prepare() placeholders; admin-context read, caching not applicable
                $sql = $wpdb->prepare(
                    "SELECT ID, post_title, post_name FROM {$wpdb->posts}
                     WHERE post_status = 'publish' AND ({$like_sql}) LIMIT 5",
                    ...$like_values
                );
                $potential_matches = $wpdb->get_results( $sql );
                // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $debug_info['potential_matches'] = $potential_matches;
            }

            // Extra debug: check tuning
            $debug_info['tuning'] = $this->get_tuning();
        }

        $response = array(
            'generated' => $generated,
            'message'   => sprintf( /* translators: %d: number of suggestions */ __( '%d new suggestions generated', 'tam-rank' ), $generated ),
        );
        // Internal diagnostics only in debug builds, never in production responses.
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $response['debug'] = $debug_info;
        }
        wp_send_json_success( $response );
    }

    /**
     * AJAX: Run learning handmatig
     */
    public function ajax_run_learning() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        // Reset tuning naar optimale defaults (optioneel via parameter)
        $reset = isset( $_POST['reset_tuning'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['reset_tuning'] ) );
        if ( $reset ) {
            delete_option( 'tamrank_redirect_tuning' );
            $this->tuning = null; // Clear cache
        }

        // Run learning
        $this->run_weekly_learning();

        // Mark old as ignored
        $ignored = $this->mark_old_suggestions_ignored();

        $message = sprintf( /* translators: %d: number of old suggestions */ __( 'Learning completed. %d old suggestions marked as ignored.', 'tam-rank' ), $ignored );
        if ( $reset ) {
            $message .= ' ' . __( 'Tuning reset to optimal defaults.', 'tam-rank' );
        }

        wp_send_json_success( array(
            'message' => $message,
            'tuning'  => $this->get_tuning(),
        ) );
    }

    /**
     * Reset tuning naar defaults
     */
    public function reset_tuning() {
        delete_option( 'tamrank_redirect_tuning' );
        $this->tuning = null;
        return $this->get_tuning();
    }

    /**
     * Haal learning statistieken op
     *
     * @return array Learning stats
     */
    public function get_learning_stats() {
        global $wpdb;

        $table = $wpdb->prefix . 'tam_rank_redirect_suggestions';

        // Tel totaal aantal beslissingen
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the prefix-built table identifier (tam_rank_redirect_suggestions) is interpolated; no user values; admin-context read, caching not applicable
        $total_decisions = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table WHERE status IN ('accepted', 'dismissed')"
        );
        $accepted = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table WHERE status = 'accepted'"
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Bereken acceptance rate
        $acceptance_rate = $total_decisions > 0 ? round( ( $accepted / $total_decisions ) * 100 ) : 0;

        // Haal laatste learning timestamp op
        $last_learning = get_option( 'tamrank_last_learning_run', 0 );

        return array(
            'total_decisions'  => $total_decisions,
            'accepted'         => $accepted,
            'acceptance_rate'  => $acceptance_rate,
            'last_learning'    => $last_learning,
        );
    }

    /**
     * Trigger learning als nodig (elke 5 beslissingen)
     */
    private function maybe_trigger_learning() {
        $stats = $this->get_learning_stats();

        // Run learning elke 5 beslissingen
        if ( $stats['total_decisions'] > 0 && $stats['total_decisions'] % 5 === 0 ) {
            $this->run_weekly_learning();
            update_option( 'tamrank_last_learning_run', time() );
        }
    }
}
