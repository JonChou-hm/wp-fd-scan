<?php

namespace heyrecruit\JobSync;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\Admin\HeyrecruitSyncSettingsPage;
use heyrecruit\JobSync\Frontend\HeyrecruitJobPage;
use heyrecruit\JobSync\Frontend\HeyrecruitJobStructuredData;
use heyrecruit\JobSync\Frontend\HeyrecruitJobTemplate;
use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;
use heyrecruit\JobSync\Sync\HeyrecruitJobRouter;
use heyrecruit\JobSync\Sync\HeyrecruitJobSyncService;
use heyrecruit\JobSync\Sync\HeyrecruitSyncScheduler;

/**
 * Verdrahtet die Erweiterung mit WordPress und mit dem Basis-Plugin.
 *
 * Frueher war der Sync ein Modus des Basis-Plugins und hing an der Option
 * IntegrationMode. Jetzt entscheidet allein, ob diese Erweiterung aktiv ist -
 * es gibt keinen Schalter mehr, der mit dem Plugin-Status auseinanderlaufen
 * kann.
 */
final class HeyrecruitJobSyncPlugin {

    /**
     * Marker fuer das einmalige Neuschreiben der Rewrite-Rules.
     *
     * @var string
     */
    public const OPTION_REWRITE_VERSION = 'SyncRewriteVersion';

    /**
     * Bringt das Basis-Plugin alles mit, worauf die Erweiterung aufsetzt?
     *
     * Geprueft wird die Schnittstelle selbst und keine Versionsnummer: der
     * Header "Requires Plugins" sorgt ab WordPress 6.5 dafuer, dass das
     * Basis-Plugin aktiv ist, sagt aber nichts ueber dessen Version. Ein
     * Basis-Plugin ohne hr_render_application_form() ist zu alt.
     *
     * @return bool
     */
    public static function baseIsReady(): bool {

        return defined('HEYRECRUIT_URL')
            && class_exists('heyrecruit\Controller\HeyrecruitRestApiController')
            && function_exists('hr_render_application_form')
            && function_exists('hr_enqueue_core_assets');
    }

    /**
     * @return void
     */
    public static function boot(): void {

        if (!self::baseIsReady()) {

            // Kein einziger Hook ohne das Basis-Plugin: der Sync-Lauf baut auf
            // dessen API-Zugang auf, und die Stellenseite auf dessen Formular.
            // Ein Cron-Eintrag feuert dann ins Leere, bis das Basis-Plugin
            // wieder da ist - das ist harmlos.
            add_action('init', [self::class, 'loadTextdomain']);
            add_action('init', [self::class, 'flushRewriteRulesWithoutPostType'], 11);
            add_action('admin_notices', [self::class, 'renderMissingBaseNotice']);

            return;
        }

        // Vor der Registrierung des Post Types (Prioritaet 10), dessen
        // Beschriftungen schon uebersetzt sein muessen.
        add_action('init', [self::class, 'loadTextdomain'], 5);

        $scheduler = new HeyrecruitSyncScheduler();

        // Der Hook wird bei jedem Request registriert. Ein geplanter
        // Cron-Eintrag ohne Callback feuert ins Leere, und WordPress raeumt ihn
        // irgendwann ab - danach stuende der Sync still.
        $scheduler->boot();

        add_action('init', [new HeyrecruitJobPostType(), 'register']);

        // Die alten ?jobId=-Adressen der Detailseite zeigen auf die neuen
        // Permalinks.
        (new HeyrecruitJobRouter())->boot();

        (new HeyrecruitJobPage())->boot();

        // Die Google-for-Jobs-Auszeichnung der Stellenseite.
        (new HeyrecruitJobStructuredData())->boot();

        // Eine eigene Block-Vorlage, damit Block-Themes die Stelle nicht wie
        // einen Blogbeitrag mit Autor, Kategorien und Kommentaren zeigen.
        (new HeyrecruitJobTemplate())->boot();

        // Nach der Registrierung des Post Types.
        add_action('init', [self::class, 'flushRewriteRulesOnce'], 11);

        // Nur im Backend: ein Seitenaufbau im Frontend soll dafuer keine Option
        // schreiben.
        if (!is_admin())
            return;

        (new HeyrecruitSyncSettingsPage())->boot();

        // Stellt einen verlorenen Cron-Eintrag wieder her. Erst auf init, nicht
        // schon beim Laden des Plugins: wp_next_scheduled() fragt die
        // Intervalle ab, dabei feuert cron_schedules, und dort wird die
        // Beschriftung uebersetzt - vor init ist der Katalog nicht geladen, und
        // seit WordPress 6.7 steht dann "Translation loading was triggered too
        // early" im Debug-Log.
        add_action('init', [$scheduler, 'schedule'], 12);
    }

    /**
     * @return void
     */
    public static function loadTextdomain(): void {

        load_plugin_textdomain(
            'heyrecruit-job-sync',
            false,
            dirname(plugin_basename(HEYRECRUIT_JOB_SYNC_PLUGIN_FILE)) . '/languages'
        );
    }

    /**
     * Schreibt die Rewrite-Rules einmal neu, nachdem der Post Type dazugekommen
     * ist.
     *
     * flush_rewrite_rules() bei jedem Request ist teuer. Beim Aktivieren selbst
     * geht es nicht: dort ist init schon vorbei, der Post Type also in diesem
     * Request nicht registriert. Das Aktivieren loescht deshalb nur den Marker,
     * und der naechste Request schreibt neu.
     *
     * @return void
     */
    public static function flushRewriteRulesOnce(): void {

        $option = HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_REWRITE_VERSION;

        if (get_option($option) === HEYRECRUIT_JOB_SYNC_VERSION)
            return;

        flush_rewrite_rules(false);

        update_option($option, HEYRECRUIT_JOB_SYNC_VERSION, 'no');
    }

    /**
     * Nimmt die Regeln des Post Types heraus, solange das Basis-Plugin fehlt.
     *
     * Ueber die Oberflaeche laesst WordPress das Basis-Plugin nicht
     * deaktivieren, solange die Erweiterung aktiv ist - per WP-CLI oder durch
     * Loeschen des Ordners aber schon. Der Post Type ist dann nicht
     * registriert, seine Regeln stehen aber noch in rewrite_rules: in einer
     * echten Installation antwortete /stellen/<slug>/ danach mit 200 und der
     * Startseite, fuer Google ein Soft-404 auf jeder Stellenadresse.
     *
     * Der Marker traegt das "nur einmal": er wird hier geloescht, und sobald
     * das Basis-Plugin zurueck ist, schreibt flushRewriteRulesOnce() die Regeln
     * mit dem Post Type neu.
     *
     * @return void
     */
    public static function flushRewriteRulesWithoutPostType(): void {

        $option = HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_REWRITE_VERSION;

        if (get_option($option) === false)
            return;

        delete_option($option);

        flush_rewrite_rules(false);
    }

    /**
     * @return void
     */
    public static function activate(): void {

        // Vor WordPress 6.5 kennt der Kern "Requires Plugins" nicht und
        // aktiviert die Erweiterung auch ohne Basis-Plugin.
        if (!self::baseIsReady()) {

            deactivate_plugins(plugin_basename(HEYRECRUIT_JOB_SYNC_PLUGIN_FILE));

            wp_die(
                esc_html__('Heyrecruit Job Sync needs the Heyrecruit plugin, version 1.4.2 or later. Please install and activate it first.', 'heyrecruit-job-sync'),
                '',
                ['back_link' => true]
            );
        }

        delete_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_REWRITE_VERSION);

        // boot() lief in diesem Request nicht - plugins_loaded war schon vorbei,
        // als WordPress die Datei zum Aktivieren geladen hat. Ohne das eigene
        // Intervall scheiterte wp_schedule_event() still.
        $scheduler = new HeyrecruitSyncScheduler();
        $scheduler->boot();
        $scheduler->schedule();
    }

    /**
     * @return void
     */
    public static function deactivate(): void {

        // Ohne das bliebe der Cron-Eintrag stehen und feuerte gegen einen Hook,
        // den niemand mehr registriert.
        (new HeyrecruitSyncScheduler())->unschedule();

        // Eine halb abgearbeitete Liste ist nach dem Wiedereinschalten
        // wertlos - der Bestandsabgleich soll dann frisch beginnen.
        delete_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . HeyrecruitJobSyncService::OPTION_QUEUE);

        delete_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_REWRITE_VERSION);

        // In diesem Request ist der Post Type noch registriert. Ohne das
        // Abmelden schriebe flush_rewrite_rules() seine Regeln gleich wieder
        // hinein, und /stellen/ zeigte nach dem Deaktivieren weiter ins Leere
        // statt auf eine gleichnamige Seite.
        foreach (HeyrecruitJobPostType::TAXONOMIES as $taxonomy) {
            if (taxonomy_exists($taxonomy))
                unregister_taxonomy($taxonomy);
        }

        if (post_type_exists(HeyrecruitJobPostType::POST_TYPE))
            unregister_post_type(HeyrecruitJobPostType::POST_TYPE);

        flush_rewrite_rules(false);
    }

    /**
     * @return void
     */
    public static function renderMissingBaseNotice(): void {

        if (!current_user_can('activate_plugins'))
            return;

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html__('Heyrecruit Job Sync is inactive: it needs the Heyrecruit plugin, version 1.4.2 or later.', 'heyrecruit-job-sync')
        );
    }
}
