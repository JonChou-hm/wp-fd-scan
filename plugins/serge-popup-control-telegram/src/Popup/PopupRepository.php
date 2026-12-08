<?php

namespace PopupControl\Popup;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Direct database access for popups. No business rules here on purpose -
 * that belongs in PopupService.
 */
class PopupRepository
{
    private function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'popup_control_popups';
    }

    /**
     * @param array $row Column => value map, already fully prepared.
     * @return int|\WP_Error Newly inserted row ID or an error.
     */
    public function insert(array $row)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table (not a core WP table); $wpdb is the only available access method.
        $result = $wpdb->insert(
            $this->table(),
            $row,
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($result === false) {
            return new \WP_Error(
                'popup_control_db_error',
                __('Could not save the popup. Please try again.', 'serge-popup-control-telegram'),
                ['status' => 500]
            );
        }

        return (int) $wpdb->insert_id;
    }

    public function find(int $id): ?array
    {
        global $wpdb;

        $table = $this->table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table (not a core WP table), so $wpdb is the only available access method; this dataset is small and admin-only, so object caching is intentionally not added to keep cache-invalidation logic simple and avoid stale-data bugs.
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * @param array $row Column => value map (only the columns to change).
     * @return true|\WP_Error
     */
    public function update(int $id, array $row)
    {
        global $wpdb;

        $formats = array_fill(0, count($row), '%s');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $result = $wpdb->update($this->table(), $row, ['id' => $id], $formats, ['%d']);

        if ($result === false) {
            return new \WP_Error(
                'popup_control_db_error',
                __('Could not update the popup. Please try again.', 'serge-popup-control-telegram'),
                ['status' => 500]
            );
        }

        return true;
    }

    /**
     * Deactivates every *other* currently-active popup, so only one popup
     * can ever have `status = 'active'` at a time - regardless of whether
     * popups are created/updated via wp-admin or the Telegram bot. Called
     * by PopupService right after a popup is saved with status=active.
     */
    public function deactivate_all_except(int $keep_id): void
    {
        global $wpdb;

        $table = $this->table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'inactive' WHERE id != %d AND status = 'active'",
                $table,
                $keep_id
            )
        );
    }

    /**
     * Flips every popup whose scheduled `disable_at` has passed from
     * `active` to `inactive` (never deleted). Called periodically by
     * WP-Cron, see Plugin::disable_expired_popups().
     *
     * @return int Number of rows affected.
     */
    public function disable_due(string $now_mysql): int
    {
        global $wpdb;

        $table = $this->table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'inactive', disable_at = NULL " .
                "WHERE disable_at IS NOT NULL AND disable_at <= %s AND status != 'inactive'",
                $table,
                $now_mysql
            )
        );

        return $result === false ? 0 : (int) $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        global $wpdb;

        $table = $this->table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $rows = $wpdb->get_results(
            $wpdb->prepare('SELECT id, name, status, title, updated_at FROM %i ORDER BY updated_at DESC', $table),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /**
     * Full rows (including content/display_rules) for every popup with
     * `status = 'active'`. Used by PopupRenderer to output popups on the
     * public-facing frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        global $wpdb;

        $table = $this->table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE status = 'active' ORDER BY updated_at DESC", $table),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /**
     * Permanently removes a popup row. Unlike disable()/toggle_status(),
     * which only ever flip `status` (popups are otherwise never deleted
     * so Telegram/`disable_at` history stays intact), this is the one
     * genuinely destructive operation - used only by the wp-admin "Delete"
     * action (see AdminMenu::handle_delete_popup()).
     *
     * @return true|\WP_Error
     */
    public function delete(int $id)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find() above for rationale.
        $result = $wpdb->delete($this->table(), ['id' => $id], ['%d']);

        if ($result === false) {
            return new \WP_Error(
                'popup_control_db_error',
                __('Could not delete the popup. Please try again.', 'serge-popup-control-telegram'),
                ['status' => 500]
            );
        }

        return true;
    }
}

