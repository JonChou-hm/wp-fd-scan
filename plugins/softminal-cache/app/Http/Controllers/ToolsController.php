<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Admin\AdminBarRoles;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\SettingsService;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Tools\Transfer;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** Tools tab: settings history, and moving settings between sites. */
class ToolsController extends Controller
{
    /** Entries per page of the history. */
    const PER_PAGE = 20;

    /** Newest first; the first entry is the current state unless it was undone. */
    public function history(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['page' => 'sometimes|integer|min:1|max:1000']);

        return $this->success($this->historyPayload((int) ($data['page'] ?? 1)));
    }

    /** Put the settings back as they were right after one history entry. */
    public function restore(\WP_REST_Request $request): \WP_REST_Response
    {
        $data  = $this->validated($request, ['id' => 'required|integer']);
        $entry = Snapshots::find((int) $data['id']);
        if ($entry === null || $entry['after'] === []) {
            return $this->error(__('That history entry is gone.', 'softminal-cache'), 404);
        }

        $this->apply($entry['after'], sprintf(
            /* translators: %s: name of a history entry, e.g. "Defer JS turned on" */
            __('Restored: %s', 'softminal-cache'),
            $entry['label']
        ));

        return $this->success($this->historyPayload(), __('Settings restored.', 'softminal-cache'));
    }

    /** The settings as a JSON document to keep or move to another site. */
    public function export(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['filename' => Transfer::filename(), 'document' => Transfer::export(Config::get())]);
    }

    /** Read a settings file made by Export, and apply it. */
    public function import(\WP_REST_Request $request): \WP_REST_Response
    {
        $data     = $this->validated($request, ['json' => 'required|string|max:300000']);
        $settings = Transfer::parse((string) $data['json']);
        if ($settings === null) {
            return $this->error(__('That file is not a Softminal Cache settings file.', 'softminal-cache'), 422);
        }

        $this->apply($settings, __('Imported settings from a file', 'softminal-cache'));

        return $this->success($this->historyPayload(), __('Settings imported.', 'softminal-cache'));
    }

    /**
     * Which roles besides administrators see the admin-bar Purge menu. Nothing on the site changes, so
     * nothing is purged.
     */
    public function adminBar(\WP_REST_Request $request): \WP_REST_Response
    {
        if (ConfigFile::isManaged()) {
            return $this->error(__('These settings are managed by a config file, so they can’t be changed here.', 'softminal-cache'), 409);
        }
        $data  = $this->validated($request, ['roles' => 'present|array|max:30']);
        $roles = AdminBarRoles::sanitize(is_array($data['roles']) ? $data['roles'] : []);
        $settings = Config::save(['admin_bar_roles' => $roles], __('Purge menu roles changed', 'softminal-cache'));

        return $this->success(['roles' => $settings['admin_bar_roles'], 'choices' => AdminBarRoles::choices()], __('Settings saved.', 'softminal-cache'));
    }

    /** The roles that see the admin-bar Purge menu now, and the roles the site has. */
    public function adminBarRoles(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['roles' => Config::get()['admin_bar_roles'], 'choices' => AdminBarRoles::choices()]);
    }

    /**
     * Factory reset: the settings a new install starts with (Config::fresh()), recorded in the history so
     * Undo and Restore bring the old ones back, and every stored page purged. Content is never touched, and
     * neither are the settings kept outside the main option (object cache, Cloudflare, database schedule).
     */
    public function reset(\WP_REST_Request $request): \WP_REST_Response
    {
        if (ConfigFile::isManaged()) {
            return $this->error(__('These settings are managed by a config file, so they can’t be changed here.', 'softminal-cache'), 409);
        }
        $data = $this->validated($request, ['confirm' => 'required|accepted']);
        unset($data);

        $this->apply(Config::fresh(), __('Factory reset', 'softminal-cache'));

        return $this->success($this->historyPayload(), __('Settings are back to how a new install starts. You can undo this from Settings history.', 'softminal-cache'));
    }

    /**
     * Replace the settings, keep a history entry, and do what turning the cache on or changing rules needs.
     *
     * @param array<string, mixed> $settings
     */
    private function apply(array $settings, string $label): void
    {
        SettingsService::replace($settings, $label);
    }

    /** @return array{items: list<array{id: int, label: string, at: int, current: bool, undone: bool}>, page: int, pages: int, total: int, now: int} */
    private function historyPayload(int $page = 1): array
    {
        $total = Snapshots::count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min(max(1, $page), $pages);

        $items = [];
        foreach (Snapshots::recent(self::PER_PAGE, ($page - 1) * self::PER_PAGE) as $index => $entry) {
            // The newest change is what is in effect, unless it was undone (then the settings are from before it).
            $newest  = $page === 1 && $index === 0;
            $items[] = ['id' => $entry['id'], 'label' => $entry['label'], 'at' => $entry['at'], 'current' => $newest && !$entry['undone'], 'undone' => $entry['undone']];
        }

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total, 'now' => time()];
    }
}
