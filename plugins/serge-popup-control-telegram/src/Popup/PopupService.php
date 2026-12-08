<?php

namespace PopupControl\Popup;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Orchestrates validation + persistence for popups. This is the single
 * entry point used by both the WP admin UI and the REST API, so both
 * access paths share one implementation.
 */
class PopupService
{
    private PopupRepository $repository;

    public function __construct(?PopupRepository $repository = null)
    {
        $this->repository = $repository ?? new PopupRepository();
    }

    /**
     * @param array $input Raw input, e.g. from a REST JSON body.
     * @return array|\WP_Error Domain representation of the created popup, or an error.
     */
    public function create(array $input)
    {
        $validated = PopupValidator::validate($input);

        if (is_wp_error($validated)) {
            return $validated;
        }

        $now = current_time('mysql', true);

        $row = [
            'uuid' => wp_generate_uuid4(),
            'name' => $validated['name'],
            'status' => $validated['status'],
            'title' => $validated['title'],
            'content' => wp_json_encode($validated['content']),
            'display_rules' => wp_json_encode($validated['display_rules']),
            'design_settings' => wp_json_encode(new \stdClass()),
            'behavior_settings' => wp_json_encode(new \stdClass()),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $id = $this->repository->insert($row);

        if (is_wp_error($id)) {
            return $id;
        }

        if ($validated['status'] === 'active') {
            // Only one popup may be active at a time, site-wide - see
            // PopupRepository::deactivate_all_except().
            $this->repository->deactivate_all_except($id);
        }

        $stored = $this->repository->find($id);

        if ($stored === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('The popup was created but could not be reloaded.', 'serge-popup-control-telegram'),
                ['status' => 500]
            );
        }

        return $this->to_domain($stored);
    }

    /**
     * Full domain representation of a single popup by id, or null if it
     * doesn't exist. Used by REST\PopupController::get_telegram_popup so
     * the Telegram Mini App can prefill its form with the current
     * title/description of the connection's single "Telegram popup".
     */
    public function find(int $id): ?array
    {
        $row = $this->repository->find($id);

        return $row === null ? null : $this->to_domain($row);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->repository->all();
    }

    /**
     * Overwrites an existing popup's content in-place (its id, uuid and
     * created_at stay the same). Used for the same validation/shape rules
     * as create().
     *
     * @return array|\WP_Error Domain representation of the updated popup, or an error.
     */
    public function update(int $id, array $input)
    {
        $validated = PopupValidator::validate($input);

        if (is_wp_error($validated)) {
            return $validated;
        }

        $row = [
            'name' => $validated['name'],
            'status' => $validated['status'],
            'title' => $validated['title'],
            'content' => wp_json_encode($validated['content']),
            'display_rules' => wp_json_encode($validated['display_rules']),
            'updated_at' => current_time('mysql', true),
        ];

        $result = $this->repository->update($id, $row);

        if (is_wp_error($result)) {
            return $result;
        }

        if ($validated['status'] === 'active') {
            // Only one popup may be active at a time, site-wide - see
            // PopupRepository::deactivate_all_except().
            $this->repository->deactivate_all_except($id);
        }

        $stored = $this->repository->find($id);

        if ($stored === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('The popup could not be found after updating.', 'serge-popup-control-telegram'),
                ['status' => 500]
            );
        }

        return $this->to_domain($stored);
    }

    /**
     * Forces a popup to `inactive` (never deleted). Unlike toggle_status(),
     * this is idempotent - disabling an already-inactive popup is a no-op
     * success rather than re-enabling it. Used by the Telegram bot's
     * `/popup disable` command (see REST\PopupController::disable_telegram_popup)
     * and available for any other "just turn it off" caller.
     *
     * @return array|\WP_Error Domain representation of the popup, or an error.
     */
    public function disable(int $id)
    {
        $row = $this->repository->find($id);

        if ($row === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('Popup not found.', 'serge-popup-control-telegram'),
                ['status' => 404]
            );
        }

        if ($row['status'] === 'inactive') {
            return $this->to_domain($row);
        }

        $input = [
            'name' => $row['name'],
            'title' => $row['title'],
            'status' => 'inactive',
            'content' => json_decode((string) $row['content'], true) ?: [],
            'display_rules' => json_decode((string) $row['display_rules'], true) ?: [],
        ];

        return $this->update($id, $input);
    }

    /**
     * Flips a popup between `active` and `inactive` (draft popups become
     * active, everything else becomes inactive). Used by the "Enable" /
     * "Disable" action on the All Popups admin list - see
     * AdminMenu::handle_toggle_popup(). Since popups can only be created
     * via Telegram (`/popup`), this is the only way to activate/deactivate
     * a popup directly from wp-admin.
     *
     * @return array|\WP_Error Domain representation of the popup, or an error.
     */
    public function toggle_status(int $id)
    {
        $row = $this->repository->find($id);

        if ($row === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('Popup not found.', 'serge-popup-control-telegram'),
                ['status' => 404]
            );
        }

        $new_status = $row['status'] === 'active' ? 'inactive' : 'active';

        $input = [
            'name' => $row['name'],
            'title' => $row['title'],
            'status' => $new_status,
            'content' => json_decode((string) $row['content'], true) ?: [],
            'display_rules' => json_decode((string) $row['display_rules'], true) ?: [],
        ];

        return $this->update($id, $input);
    }

    /**
     * Creates a new popup, unless $existing_popup_id points at a popup
     * that still exists - in that case it is overwritten instead. This is
     * exclusively used for Telegram-originated `/popup` commands (see
     * REST\PopupController::create_item), so that repeatedly sending
     * `/popup` from the bot updates the single "Telegram popup" for that
     * connection rather than piling up a new row every time. Popups
     * created through the ordinary wp-admin UI are never passed through
     * here and are therefore never touched by this logic.
     *
     * @return array|\WP_Error Domain representation (including 'id'), or an error.
     */
    public function create_or_replace(array $input, ?int $existing_popup_id)
    {
        if ($existing_popup_id !== null && $this->repository->find($existing_popup_id) !== null) {
            return $this->update($existing_popup_id, $input);
        }

        return $this->create($input);
    }

    /**
     * Schedules (or clears, when $disable_at_mysql is null) an automatic
     * deactivation for a popup. The popup is disabled, never deleted; the
     * actual flip to `inactive` happens later via WP-Cron, see
     * disable_due_popups().
     *
     * @return array|\WP_Error Domain representation of the popup, or an error.
     */
    public function schedule_disable(int $id, ?string $disable_at_mysql)
    {
        if ($this->repository->find($id) === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('Popup not found.', 'serge-popup-control-telegram'),
                ['status' => 404]
            );
        }

        $result = $this->repository->update($id, ['disable_at' => $disable_at_mysql]);

        if (is_wp_error($result)) {
            return $result;
        }

        return $this->to_domain($this->repository->find($id));
    }

    /**
     * Called periodically by WP-Cron (see Plugin::disable_expired_popups)
     * to flip any popup whose scheduled disable_at has passed from
     * `active` to `inactive`. Popups are disabled, never deleted, so all
     * content/history stays intact and can be re-enabled manually later.
     *
     * @return int Number of popups disabled in this run.
     */
    public function disable_due_popups(): int
    {
        return $this->repository->disable_due(current_time('mysql', true));
    }

    /**
     * Full domain representation (decoded content/display_rules) of every
     * currently active popup, for use by the frontend renderer.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active_for_display(): array
    {
        return array_map([$this, 'to_domain'], $this->repository->active());
    }

    /**
     * Permanently deletes a popup. Only ever called from the wp-admin
     * "Delete" action (see AdminMenu::handle_delete_popup()) - every
     * other place that turns a popup off (Telegram's `/popup disable`,
     * the wp-admin Enable/Disable toggle, the scheduled auto-disable)
     * deliberately only flips `status` to `inactive` and keeps the row.
     *
     * @return true|\WP_Error
     */
    public function delete(int $id)
    {
        if ($this->repository->find($id) === null) {
            return new \WP_Error(
                'popup_control_not_found',
                __('Popup not found.', 'serge-popup-control-telegram'),
                ['status' => 404]
            );
        }

        return $this->repository->delete($id);
    }

    private function to_domain(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'name' => $row['name'],
            'status' => $row['status'],
            'title' => $row['title'],
            'content' => json_decode((string) $row['content'], true) ?: new \stdClass(),
            'display_rules' => json_decode((string) $row['display_rules'], true) ?: new \stdClass(),
            'design_settings' => json_decode((string) $row['design_settings'], true) ?: new \stdClass(),
            'behavior_settings' => json_decode((string) $row['behavior_settings'], true) ?: new \stdClass(),
            'disable_at' => $row['disable_at'] ?? null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
