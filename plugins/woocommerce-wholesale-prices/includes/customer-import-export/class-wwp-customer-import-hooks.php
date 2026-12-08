<?php
/**
 * Extension hooks for the customer import and export (FR7).
 *
 * The one place that names every hook an add-on (for example Wholesale Lead Capture) can use to
 * extend the import and export without changing WWP. Each constant is the hook name; the sub-issue
 * that fires the hook documents it again at the call site. Add-ons check
 * {@see WWP_CUSTOMER_IMPORT_HOOKS_VERSION} before relying on these, and do nothing extra when it is
 * not defined.
 *
 * Reference (type — arguments — fired by):
 *
 * - `wwp_customer_import_columns` (filter) — `array $columns` keyed by column key, each
 *   `array{label:string, description:string, example:string}`. Added columns appear
 *   in the template, the preview and the export (FR7.1). Fired by {@see WWP_Customer_Import_Columns}.
 * - `wwp_customer_import_validate_row` (filter) — `array $errors` (column key => message),
 *   `array $row` (column key => cell value), `int $row_number` (1-based, header excluded). Return
 *   row-level errors that show in the preview and the failed-rows file (FR7.2). Fired by the
 *   preview (#1106).
 * - `wwp_customer_import_role_decision` (filter) — `string $decision` ('change'|'same'|'skip'),
 *   `WP_User $user`, `string $target_role`, `int $importer_id`. Decide how a matched user's current
 *   role is treated (FR7.3). Fired by {@see WWP_Customer_Import_Roles::decide_role()}.
 * - `wwp_customer_import_save_row` (action) — `int $user_id`, `array $row`, `bool $is_new`. Persist
 *   added columns for a created or updated user (FR7.4). Fired by the row processor (#1107).
 * - `wwp_customer_import_after_user` (action) — `int $user_id`, `array $row`, `string $result`
 *   ('created'|'updated'), `int $job_id`. Runs after each created or updated user (FR7.5). Fired
 *   by the row processor (#1107).
 * - `wwp_customer_import_completed` (action) — `int $job_id`, `array $summary` (the five counts
 *   keyed by {@see WWP_Customer_Import_Export::COUNT_KEYS}). Runs once when an import finishes
 *   (FR7.6). Fired by the import job (#1108).
 * - `wwp_customer_import_send_invitation` (filter) — `bool $send`, `int $user_id`, `array $row`,
 *   `int $job_id`. Decide whether a created user gets the invitation email (FR7.7). Fired by the
 *   invitation email (#1109).
 * - `wwp_customer_export_columns` (filter) — `array $columns`, same shape as the import columns.
 *   Add or change exported columns (FR7.8). Fired by {@see WWP_Customer_Import_Columns}.
 * - `wwp_customer_export_row` (filter) — `array $row` (column key => value), `WP_User $user`.
 *   Fill or change one user's exported values (FR7.8). Fired by the export (#1110).
 * - `wwp_customer_export_query_args` (filter) — `array $args` for `WP_User_Query`. Filter which
 *   users are exported (FR7.8). Fired by the export (#1110).
 *
 * Per-row hooks receive the row already parsed and never re-read the file, so an import stays linear
 * (NFR Scalability). `save_row` and `after_user` run only for created or updated rows.
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106), row processor (#1107), import job (#1108),
 * invitation email (#1109) and export (#1110).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Hooks' ) ) {

    /**
     * Names of the customer import/export extension hooks.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Hooks {

        /**
         * Filter: the import columns (FR7.1).
         *
         * @since 2.4.0
         */
        const IMPORT_COLUMNS = 'wwp_customer_import_columns';

        /**
         * Filter: row validation errors (FR7.2).
         *
         * @since 2.4.0
         */
        const VALIDATE_ROW = 'wwp_customer_import_validate_row';

        /**
         * Filter: the role decision for a matched user (FR7.3).
         *
         * @since 2.4.0
         */
        const ROLE_DECISION = 'wwp_customer_import_role_decision';

        /**
         * Action: save added columns for a created or updated user (FR7.4).
         *
         * @since 2.4.0
         */
        const SAVE_ROW = 'wwp_customer_import_save_row';

        /**
         * Action: after each created or updated user (FR7.5).
         *
         * @since 2.4.0
         */
        const AFTER_USER = 'wwp_customer_import_after_user';

        /**
         * Action: after the whole import finishes (FR7.6).
         *
         * @since 2.4.0
         */
        const COMPLETED = 'wwp_customer_import_completed';

        /**
         * Filter: whether a created user gets the invitation email (FR7.7).
         *
         * @since 2.4.0
         */
        const SEND_INVITATION = 'wwp_customer_import_send_invitation';

        /**
         * Filter: the export columns (FR7.8).
         *
         * @since 2.4.0
         */
        const EXPORT_COLUMNS = 'wwp_customer_export_columns';

        /**
         * Filter: one user's exported values (FR7.8).
         *
         * @since 2.4.0
         */
        const EXPORT_ROW = 'wwp_customer_export_row';

        /**
         * Filter: the export's user query arguments (FR7.8).
         *
         * @since 2.4.0
         */
        const EXPORT_QUERY_ARGS = 'wwp_customer_export_query_args';
    }
}
