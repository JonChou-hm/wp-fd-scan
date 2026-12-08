<?php

namespace heyrecruit\JobSync\Admin;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\Sync\HeyrecruitJobSyncService;
use heyrecruit\JobSync\Sync\HeyrecruitSyncStatus;

/**
 * Die Seite "Job Sync" im Heyrecruit-Menue: Status und die beiden Knoepfe
 * "Vorschau" und "Jetzt synchronisieren".
 *
 * Einen Schalter fuer den Modus gibt es nicht mehr - der Sync laeuft, solange
 * die Erweiterung aktiv ist.
 */
final class HeyrecruitSyncSettingsPage {

    /**
     * Derselbe Slug wie zu der Zeit, als die Seite noch zum Basis-Plugin
     * gehoerte - Lesezeichen auf die Seite bleiben damit gueltig.
     *
     * @var string
     */
    public const PAGE_SLUG = 'heyrecruit-sync-settings';

    /**
     * Das Hauptmenue des Basis-Plugins.
     *
     * @var string
     */
    private const PARENT_SLUG = 'heyrecruit-main-settings';

    /**
     * Nonce der Sync-Aktionen. Ohne ihn koennte eine fremde Seite einen
     * angemeldeten Administrator einen Sync-Lauf ausloesen lassen.
     *
     * @var string
     */
    private const NONCE_ACTION = 'heyrecruit_sync_action';

    /**
     * @var string
     */
    private const NONCE_NAME = 'heyrecruit_sync_nonce';

    /**
     * @return void
     */
    public function boot(): void {

        // Nach dem Basis-Plugin: dessen Einstellungs-Controller entsteht auf
        // admin_menu mit Prioritaet 1 und legt das Hauptmenue auf Prioritaet
        // 10 an. Ein Untermenue vor seinem Elternmenue landete im Nichts.
        add_action('admin_menu', [$this, 'registerPage'], 20);
    }

    /**
     * @return void
     */
    public function registerPage(): void {

        add_submenu_page(
            self::PARENT_SLUG,
            __('Job Sync', 'heyrecruit-job-sync'),
            __('Job Sync', 'heyrecruit-job-sync'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render']
        );
    }

    /**
     * @return void
     */
    public function render(): void {

        // Die beiden Aktionen laufen hier im Page-Callback und nicht ueber
        // admin-post.php, damit die Meldung auf derselben Seite steht. Ein
        // Reload wiederholt die Aktion damit, und das ist vertretbar: ein
        // Sync-Tick und eine Vorschau sind beide wiederholbar, und ein
        // Redirect ginge an dieser Stelle nicht mehr, weil WordPress den
        // Admin-Header schon gesendet hat.
        $notice = $this->handleSyncRequest();

        load_template(
            HEYRECRUIT_JOB_SYNC_PLUGIN_DIR . 'templates/admin/sync_settings.php',
            true,
            [
                'settingId'   => self::PAGE_SLUG,
                'notice'      => $notice,
                'status'      => (new HeyrecruitSyncStatus())->toArray(),
                'nonceName'   => self::NONCE_NAME,
                'nonceAction' => self::NONCE_ACTION
            ]
        );
    }

    /**
     * Fuehrt "Jetzt synchronisieren" oder "Vorschau" aus, wenn die Seite mit
     * einem der beiden Knoepfe aufgerufen wurde.
     *
     * @return array<string, string> Leer, wenn nichts zu tun war
     */
    private function handleSyncRequest(): array {

        $action = isset($_POST['hr_sync_action'])
            ? sanitize_key(wp_unslash($_POST['hr_sync_action']))
            : '';

        if ($action !== 'run' && $action !== 'preview')
            return [];

        // Erst die Berechtigung, dann der Nonce: check_admin_referer() beendet
        // den Request, ein Benutzer ohne manage_options bekaeme sonst die
        // WordPress-Fehlerseite statt einer Meldung auf seiner Seite.
        if (!current_user_can('manage_options'))
            return [
                'type'    => 'error',
                'message' => __('You are not allowed to run the synchronisation.', 'heyrecruit-job-sync')
            ];

        check_admin_referer(self::NONCE_ACTION, self::NONCE_NAME);

        $service = new HeyrecruitJobSyncService();

        return $action === 'run'
            ? $this->describeRun($service->run())
            : $this->describePreview($service->plan());
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, string>
     */
    private function describeRun(array $result): array {

        if (($result['message'] ?? '') === 'busy')
            return [
                'type'    => 'info',
                'message' => __('A synchronisation is already running. Its result appears here once it has finished.', 'heyrecruit-job-sync')
            ];

        if (!empty($result['unreachable']) && ($result['created'] ?? 0) === 0)
            return [
                'type'    => 'error',
                'message' => __('The Heyrecruit API could not be reached. Nothing was changed.', 'heyrecruit-job-sync')
            ];

        return [
            'type'    => 'success',
            'message' => sprintf(
                /* translators: 1: created, 2: updated, 3: taken offline, 4: failed, 5: still pending */
                __('Sync run finished: %1$d created, %2$d updated, %3$d taken offline, %4$d failed, %5$d still pending.', 'heyrecruit-job-sync'),
                (int)($result['created'] ?? 0),
                (int)($result['updated'] ?? 0),
                (int)($result['retired'] ?? 0),
                (int)($result['failed'] ?? 0),
                (int)($result['pending'] ?? 0)
            )
        ];
    }

    /**
     * Der Dry-Run vor dem Erst-Sync: er schreibt nichts, sondern zaehlt nur,
     * was ein Lauf tun wuerde.
     *
     * @param array<string, mixed> $plan
     *
     * @return array<string, string>
     */
    private function describePreview(array $plan): array {

        if (!empty($plan['unreachable']))
            return [
                'type'    => 'error',
                'message' => __('The Heyrecruit API could not be reached. Nothing was changed.', 'heyrecruit-job-sync')
            ];

        return [
            'type'    => 'info',
            'message' => sprintf(
                /* translators: 1: jobs in Heyrecruit, 2: detail calls needed, 3: publication state only, 4: to be retired */
                __('Preview: %1$d jobs in Heyrecruit, %2$d need a detail call, %3$d only change their publication state, %4$d would be taken offline.', 'heyrecruit-job-sync'),
                (int)($plan['known'] ?? 0),
                count($plan['items'] ?? []),
                count($plan['statusOnly'] ?? []),
                count($plan['retire'] ?? [])
            )
        ];
    }
}
