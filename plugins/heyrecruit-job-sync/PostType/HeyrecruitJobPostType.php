<?php

namespace heyrecruit\JobSync\PostType;

defined('ABSPATH') || exit;

/**
 * Der Custom Post Type, in dem der Sync die Stellen ablegt.
 *
 * Existiert nur, solange Heyrecruit Job Sync aktiv ist. Eine Installation, die
 * nur das Basis-Plugin nutzt und bei den Shortcodes bleibt, kennt den Typ gar
 * nicht - dadurch aendert sich fuer sie weder eine URL noch die Sitemap.
 */
final class HeyrecruitJobPostType {

    /**
     * @var string
     */
    public const POST_TYPE = 'heyrecruit_job';

    /**
     * @var string
     */
    public const TAXONOMY_DEPARTMENT = 'hr_department';

    /**
     * @var string
     */
    public const TAXONOMY_LOCATION = 'hr_location';

    /**
     * @var string
     */
    public const TAXONOMY_EMPLOYMENT = 'hr_employment';

    /**
     * Alle drei, fuer das Abmelden beim Deaktivieren.
     *
     * @var string[]
     */
    public const TAXONOMIES = [
        self::TAXONOMY_DEPARTMENT,
        self::TAXONOMY_LOCATION,
        self::TAXONOMY_EMPLOYMENT,
    ];

    /**
     * Der Schluessel, ueber den der Sync einen Beitrag wiederfindet.
     *
     * Nie ueber den Titel: eine Titelkorrektur in Heyrecruit wuerde sonst einen
     * zweiten Beitrag anlegen statt den vorhandenen zu aktualisieren.
     *
     * @var string
     */
    public const META_JOB_ID = '_hr_job_id';

    /**
     * @var string
     */
    public const META_PRIMARY_LOCATION_ID = '_hr_location_id';

    /**
     * @var string
     */
    public const META_LOCATION_IDS = '_hr_location_ids';

    /**
     * @var string
     */
    public const META_LAST_MODIFICATION = '_hr_last_modification';

    /**
     * @var string
     */
    public const META_STRUCTURED_DATA = '_hr_structured_data';

    /**
     * @var string
     */
    public const META_SYNCED_AT = '_hr_synced_at';

    /**
     * Die Kopfbild-Adresse der Stelle in Heyrecruit.
     *
     * Das Bild selbst liegt als Beitragsbild in der Mediathek
     * (HeyrecruitJobImages), die Adresse steht hier zusaetzlich - sonst waere
     * sie mit dem header-Abschnitt verloren.
     *
     * @var string
     */
    public const META_IMAGE_URL = '_hr_image_url';

    /**
     * Wie oft die Bilder der Stelle hintereinander nicht zu laden waren.
     *
     * @var string
     */
    public const META_IMAGE_ATTEMPTS = '_hr_image_attempts';

    /**
     * Die Video-Adressen des media-Abschnitts.
     *
     * Der gerenderte Text traegt sie als Embed-Block, die Adressen liegen
     * zusaetzlich hier: die Einbettung ist eine Darstellungsfrage, die
     * Adresse sind die Daten.
     *
     * @var string
     */
    public const META_VIDEO_URLS = '_hr_video_urls';

    /**
     * Die Definition des Bewerbungsformulars als JSON.
     *
     * Wird bei jedem Sync erneuert, ist also ein Zwischenspeicher mit der
     * Standzeit des Cron-Takts und keine eingefrorene Kopie. Ohne sie muesste
     * die Stellenseite pro Seitenaufruf die API fragen - und genau das soll
     * der Sync abschaffen.
     *
     * @var string
     */
    public const META_FORM_DEFINITION = '_hr_form';

    /**
     * Die veroeffentlichten Standorte in der Form, die der Standort-Waehler
     * des Bestands-Renderers erwartet.
     *
     * @var string
     */
    public const META_LOCATION_OPTIONS = '_hr_location_options';

    /**
     * Zeitpunkt der Depublizierung. Steht der Wert, ist der Beitrag kein
     * Entwurf, der noch nie live war, sondern eine abgelaufene Stelle - und
     * bekommt die Behandlung aus Abschnitt 8 des Konzepts.
     *
     * @var string
     */
    public const META_RETIRED_AT = '_hr_retired_at';

    /**
     * Der Standard-Slug. Ueber heyrecruit_job_post_type_slug anpassbar, damit
     * eine Seite, die /stellen/ schon anders belegt, nicht kollidiert.
     *
     * @var string
     */
    private const DEFAULT_SLUG = 'stellen';

    /**
     * @return void
     */
    public function register(): void {

        // Die Taxonomien zuerst. Rewrite-Rules werden in der Reihenfolge
        // ausgewertet, in der sie entstehen, und der Post Type bringt eine
        // Anhang-Regel mit, die zwei Segmente frisst:
        //
        //   stellen/[^/]+/([^/]+)/?$  ->  index.php?attachment=$matches[1]
        //
        // Registriert man ihn vorher, faengt diese Regel /stellen/standort/
        // frankfurt-am-main/ ab und die Seite antwortet mit 404 - obwohl der
        // Term existiert und in der Sitemap steht. Nachgemessen in WordPress
        // 7.1: mit dieser Reihenfolge 200, andersherum 404.
        $this->registerTaxonomies();

        register_post_type(self::POST_TYPE, [
            'labels'             => [
                'name'          => __('Jobs', 'heyrecruit-job-sync'),
                'singular_name' => __('Job', 'heyrecruit-job-sync'),
                'menu_name'     => __('Heyrecruit Jobs', 'heyrecruit-job-sync'),
                'all_items'     => __('All Jobs', 'heyrecruit-job-sync'),
                'edit_item'     => __('Edit Job', 'heyrecruit-job-sync'),
                'view_item'     => __('View Job', 'heyrecruit-job-sync'),
                'search_items'  => __('Search Jobs', 'heyrecruit-job-sync'),
                'not_found'     => __('No jobs found', 'heyrecruit-job-sync'),
            ],
            // public => true ist die Bedingung dafuer, dass der Typ in der
            // WordPress-Core-Sitemap landet. Ohne sie muesste jede Stelle von
            // Hand oder ueber ein SEO-Plugin eingetragen werden.
            'public'             => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'show_in_rest'       => true,
            'menu_icon'          => 'dashicons-businessperson',
            'hierarchical'       => false,
            'has_archive'        => true,
            'supports'           => [
                'title',
                'editor',
                'thumbnail',
                'excerpt',
                'custom-fields',
            ],
            'taxonomies'         => [
                self::TAXONOMY_DEPARTMENT,
                self::TAXONOMY_LOCATION,
                self::TAXONOMY_EMPLOYMENT,
            ],
            'rewrite'            => [
                'slug'       => self::slug(),
                'with_front' => false,
            ],
            // Der Sync legt die Beitraege an, nicht ein Redakteur. Ein
            // "Neu hinzufuegen" im Menue erzeugte nur Stellen, die beim
            // naechsten Lauf niemandem zugeordnet sind.
            'capabilities'       => [
                'create_posts' => 'do_not_allow',
            ],
            'map_meta_cap'       => true,
            'delete_with_user'   => false,
        ]);
    }

    /**
     * Die drei Taxonomien.
     *
     * Muss vor register_post_type() laufen - die Begruendung steht dort.
     *
     * @return void
     */
    private function registerTaxonomies(): void {

        $this->registerTaxonomy(
            self::TAXONOMY_DEPARTMENT,
            __('Departments', 'heyrecruit-job-sync'),
            __('Department', 'heyrecruit-job-sync'),
            'fachabteilung'
        );

        $this->registerTaxonomy(
            self::TAXONOMY_LOCATION,
            __('Locations', 'heyrecruit-job-sync'),
            __('Location', 'heyrecruit-job-sync'),
            'standort'
        );

        $this->registerTaxonomy(
            self::TAXONOMY_EMPLOYMENT,
            __('Employment Types', 'heyrecruit-job-sync'),
            __('Employment Type', 'heyrecruit-job-sync'),
            'anstellungsart'
        );
    }

    /**
     * Der Slug des Typs.
     *
     * @return string
     */
    public static function slug(): string {

        $slug = apply_filters('heyrecruit_job_post_type_slug', self::DEFAULT_SLUG);

        $slug = sanitize_title((string)$slug);

        return $slug === '' ? self::DEFAULT_SLUG : $slug;
    }

    /**
     * Findet den Beitrag zu einer Heyrecruit-Job-Id.
     *
     * @param int $jobId
     *
     * @return int 0, wenn es noch keinen gibt
     */
    public static function findPostId(int $jobId): int {

        if ($jobId <= 0)
            return 0;

        $posts = get_posts([
            'post_type'        => self::POST_TYPE,
            // Ohne any bleiben Entwuerfe und depublizierte Stellen unsichtbar -
            // der Sync legte dann bei jedem Lauf einen zweiten Beitrag an.
            'post_status'      => 'any',
            'numberposts'      => 1,
            'fields'           => 'ids',
            // Die Job-Id ist der einzige stabile Schluessel einer Stelle. Die
            // Abfrage laeuft einmal pro Stelle und Sync-Lauf, nicht pro
            // Seitenaufruf.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_key'         => self::META_JOB_ID,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'meta_value'       => (string)$jobId,
            'suppress_filters' => false,
            'no_found_rows'    => true,
        ]);

        if (!is_array($posts) || $posts === [])
            return 0;

        return (int)$posts[0];
    }

    /**
     * Alle vom Sync angelegten Beitraege, nach Job-Id.
     *
     * Der Bestandsabgleich braucht das, um Stellen zu erkennen, die in
     * Heyrecruit verschwunden sind.
     *
     * @return array<int, int> Job-Id => Post-Id
     */
    public static function allPostIdsByJobId(): array {

        $posts = get_posts([
            'post_type'        => self::POST_TYPE,
            'post_status'      => 'any',
            'numberposts'      => -1,
            'fields'           => 'ids',
            'suppress_filters' => false,
            'no_found_rows'    => true,
        ]);

        if (!is_array($posts) || $posts === [])
            return [];

        // Ein WP_Query mit fields => ids fuellt den Meta-Cache nicht mit. Ohne
        // diesen einen Aufruf kostet die Schleife unten eine Datenbankabfrage
        // pro Stelle - bei 500 Stellen 500 Abfragen in jedem Cron-Lauf.
        update_meta_cache('post', array_map('intval', $posts));

        $byJobId = [];

        foreach ($posts as $postId) {

            $jobId = (int)get_post_meta((int)$postId, self::META_JOB_ID, true);

            if ($jobId > 0)
                $byJobId[$jobId] = (int)$postId;
        }

        return $byJobId;
    }

    /**
     * @param string $taxonomy
     * @param string $pluralLabel
     * @param string $singularLabel
     * @param string $slug
     *
     * @return void
     */
    private function registerTaxonomy(
        string $taxonomy,
        string $pluralLabel,
        string $singularLabel,
        string $slug
    ): void {

        register_taxonomy($taxonomy, [self::POST_TYPE], [
            'labels'            => [
                'name'          => $pluralLabel,
                'singular_name' => $singularLabel,
                'menu_name'     => $pluralLabel,
            ],
            'public'            => true,
            'hierarchical'      => false,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            // Die Archivseiten dieser Taxonomien sind der eigentliche
            // SEO-Gewinn - "Jobs in Frankfurt" traegt weiter als jede einzelne
            // Detailseite.
            'rewrite'           => [
                'slug'       => self::slug() . '/' . $slug,
                'with_front' => false,
            ],
        ]);
    }
}
