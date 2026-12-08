<?php

namespace heyrecruit\JobSync\Frontend;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;

/**
 * Das Bewerbungsformular auf der synchronisierten Stellenseite.
 *
 * Die Stellenseite ersetzt die Detailseite des Basis-Plugins. Ohne diese Klasse
 * zeigt sie Titel, Text und Video - und der Bewerber kann nichts tun, weil
 * Formular und Assets dort an den Shortcodes der Bestandsseiten haengen.
 *
 * Gerendert wird mit dem Formular des Basis-Plugins
 * (hr_render_application_form()), nicht mit einer Kopie: Templates, Absenden
 * und AJAX-Handler gibt es damit nur einmal.
 */
final class HeyrecruitJobPage {

    /**
     * Handle des Stylesheets mit der Grundformatierung des Formulars.
     *
     * @var string
     */
    public const STYLE_HANDLE = 'heyrecruit-job-sync-job-page';

    /**
     * @return void
     */
    public function boot(): void {

        add_filter('the_content', [$this, 'appendApplicationForm'], 20);

        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    /**
     * Die Stellenseite braucht dieselben Assets wie die Detailseite. Dort
     * kommen sie ueber [hr_css_files] und [hr_js_files] - auf einem Permalink
     * gibt es keine Shortcodes, und ohne main.js tut das Bewerbungsformular
     * nichts: es hat kein action, und abgesendet wird ueber einen Button.
     *
     * Dazu kommt eine Grundformatierung des Formulars. main.css setzt nur das
     * Raster und ueberlaesst Rahmen, Abstaende und den Absende-Knopf dem
     * Theme - auf der Stellenseite eines Kunden stand das Formular damit
     * ungestaltet unter dem Text. Die Begruendung der einzelnen Regeln steht
     * in css/job-page.css.
     *
     * @return void
     */
    public function enqueueAssets(): void {

        if (!is_singular(HeyrecruitJobPostType::POST_TYPE))
            return;

        hr_enqueue_core_assets();

        /**
         * Filter heyrecruit_job_page_styles
         *
         * Abschalten fuer Seiten, die das Formular vollstaendig selbst
         * gestalten. Die Regeln von main.css aus dem Basis-Plugin bleiben.
         *
         * @param bool $enqueue
         * @param int $postId
         */
        if (!apply_filters('heyrecruit_job_page_styles', true, get_queried_object_id()))
            return;

        // Direkt nach main.css eingereiht und damit danach ausgegeben: bei
        // gleicher Spezifitaet gewinnt so die Grundformatierung. Bewusst ohne
        // Abhaengigkeit auf das Handle von main.css - das ist Interna des
        // Basis-Plugins, und mit einem unbekannten Handle als Abhaengigkeit
        // gibt WordPress das Stylesheet gar nicht aus.
        wp_enqueue_style(
            self::STYLE_HANDLE,
            plugins_url('css/job-page.css', HEYRECRUIT_JOB_SYNC_PLUGIN_FILE),
            [],
            HEYRECRUIT_JOB_SYNC_VERSION
        );
    }

    /**
     * Haengt Standort-Waehler und Bewerbungsformular an den Beitragstext.
     *
     * Beides kommt aus Post-Meta und nicht aus der API: ein Aufruf pro
     * Seitenaufruf waere genau die Last, die der Sync abschaffen soll. Die
     * Definition wird bei jedem Cron-Lauf erneuert, ist also hoechstens einen
     * Takt alt - und keine eingefrorene Kopie, wie Abschnitt 7 des Konzepts
     * sie ablehnt.
     *
     * @param mixed $content
     *
     * @return string
     */
    public function appendApplicationForm($content): string {

        $content = (string)$content;

        if (!is_singular(HeyrecruitJobPostType::POST_TYPE) || !in_the_loop() || !is_main_query())
            return $content;

        /**
         * Filter heyrecruit_append_application_form
         *
         * Abschalten fuer Seiten, die das Formular selbst platzieren wollen.
         *
         * @param bool $append
         * @param int $postId
         */
        if (!apply_filters('heyrecruit_append_application_form', true, get_the_ID()))
            return $content;

        $job = $this->jobFromPost((int)get_the_ID());

        if ($job === null)
            return $content;

        $form = hr_render_application_form($job);

        if ($form === '')
            return $content;

        // Der Rahmen grenzt die Grundformatierung auf die Stellenseite ein -
        // die Detailseite des Basis-Plugins rendert dasselbe Formular.
        return $content . '<div class="hr_job_application">' . $form . '</div>';
    }

    /**
     * Baut aus dem Post-Meta genau den Ausschnitt einer jobs/view-Antwort, den
     * der Formular-Renderer des Basis-Plugins liest. Die Umbenennung passiert
     * schon beim Schreiben (HeyrecruitJob::activeLocationOptions()), damit die
     * Renderer unveraendert bleiben.
     *
     * @param int $postId
     *
     * @return array<string, mixed>|null null, wenn es nichts anzuhaengen gibt
     */
    public function jobFromPost(int $postId): ?array {

        $jobId = (int)get_post_meta($postId, HeyrecruitJobPostType::META_JOB_ID, true);
        $definition = get_post_meta($postId, HeyrecruitJobPostType::META_FORM_DEFINITION, true);

        if ($jobId <= 0 || !is_array($definition) || $definition === [])
            return null;

        // Der Renderer erwartet an dieser Stelle JSON - so wie die API es
        // liefert. Im Meta liegt das Dekodierte, weil update_metadata() die
        // Escapes eines JSON-Strings zerstoert.
        $definition = (string)wp_json_encode($definition);

        $locations = get_post_meta($postId, HeyrecruitJobPostType::META_LOCATION_OPTIONS, true);

        if (!is_array($locations) || $locations === []) {

            // Ohne Standort kann keine Bewerbung zugeordnet werden. Der
            // primaere aus dem Meta ist dann die einzige Auskunft.
            $primary = (int)get_post_meta($postId, HeyrecruitJobPostType::META_PRIMARY_LOCATION_ID, true);

            if ($primary <= 0)
                return null;

            $locations = [[
                'company_location_id' => $primary,
                'company_location'    => ['id' => $primary],
            ]];
        }

        return [
            'id'                           => $jobId,
            'company_location_jobs'        => $locations,
            'active_company_location_jobs' => $locations,
            'job_sections'                 => [
                [
                    'section_type'         => 'form',
                    'job_section_elements' => [
                        [
                            'element_type'                => 'form',
                            'job_section_element_strings' => [['text' => $definition]],
                        ],
                    ],
                ],
            ],
        ];
    }
}
