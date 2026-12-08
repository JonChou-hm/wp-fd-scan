<?php
/**
 * Plugin Name: Scolist – School Supply Lists
 * Description: Create, standardize, publish, print and export school supply lists by class.
 * Version: 1.1.0
 * Author: Philippe Delbouys
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: scolist-school-supply-lists
 * Domain Path: /languages
 *
 * @package ScolistSchoolSupplyLists
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SCOLISTSSL_Plugin {
    private const VERSION = '1.1.0';
    private const CPT = 'scolistssl_sheet';
    private const OPT_SETTINGS = 'scolistssl_settings';
    private const OPT_VERSION = 'scolistssl_plugin_version';
    private const META_CLASS = '_scolistssl_class';
    private const META_YEAR = '_scolistssl_year';
    private const META_STATUS = '_scolistssl_status';
    private const META_INTRO = '_scolistssl_intro';
    private const META_COMMON = '_scolistssl_common';
    private const META_NOTES = '_scolistssl_notes';
    private const META_DATA = '_scolistssl_data';
    private const META_SNAPSHOT = '_scolistssl_published_snapshot';
    private const META_UPDATED_BY = '_scolistssl_updated_by';
    private const META_DEFAULT_MODEL = '_scolistssl_default_model';
    private const XML_FORMAT_VERSION = '1.0';
    private const XML_MAX_FILE_SIZE = 2097152;

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', [$this, 'register_post_type'], 10);
        // La migration est exécutée après l'enregistrement du type de contenu,
        // y compris si l'extension est remplacée sans être désactivée/réactivée.
        add_action('init', [$this, 'maybe_upgrade'], 30);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_notices', [$this, 'welcome_notice']);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'public_assets']);
        add_action('template_redirect', [$this, 'maybe_download_pdf'], 0);
        add_action('admin_post_scolistssl_save_sheet', [$this, 'save_sheet']);
        add_action('admin_post_scolistssl_delete_sheet', [$this, 'delete_sheet']);
        add_action('admin_post_scolistssl_duplicate_year', [$this, 'duplicate_year']);
        add_action('admin_post_scolistssl_duplicate_sheet', [$this, 'duplicate_sheet']);
        add_action('admin_post_scolistssl_save_settings', [$this, 'save_settings']);
        add_action('admin_post_scolistssl_import_xml', [$this, 'import_xml']);
        add_shortcode('scolist_school_supply_lists', [$this, 'shortcode_list']);
        add_shortcode('scolist_school_supply_list', [$this, 'shortcode_sheet']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'plugin_action_links']);
        add_filter('query_vars', static function(array $vars): array {
            $vars[] = 'scolistssl_classe';
            $vars[] = 'scolistssl_annee';
            $vars[] = 'scolistssl_pdf';
            return $vars;
        });
    }

    public static function activate(): void {
        $plugin = self::instance();
        $plugin->register_post_type();
        if (!get_option(self::OPT_SETTINGS)) {
            update_option(self::OPT_SETTINGS, $plugin->default_settings(), false);
        }
        $plugin->create_missing_default_sheets($plugin->settings()['current_year']);
        update_option(self::OPT_VERSION, self::VERSION, false);
        set_transient('scolistssl_welcome_notice', 1, DAY_IN_SECONDS);
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        flush_rewrite_rules();
    }


    public function maybe_upgrade(): void {
        $installed_version = (string) get_option(self::OPT_VERSION, '0.0.0');
        if (version_compare($installed_version, self::VERSION, '>=')) {
            return;
        }

        if (!get_option(self::OPT_SETTINGS)) {
            update_option(self::OPT_SETTINGS, $this->default_settings(), false);
        }
        $this->create_missing_default_sheets($this->settings()['current_year']);
        update_option(self::OPT_VERSION, self::VERSION, false);
    }

    public function plugin_action_links(array $links): array {
        if ($this->current_user_can_access_plugin()) {
            array_unshift(
                $links,
                '<a href="' . esc_url(admin_url('admin.php?page=scolistssl-sheets')) . '">' . esc_html__( 'Lists', 'scolist-school-supply-lists' ) . '</a>'
            );
        }
        if ($this->current_user_is_secretariat()) {
            array_unshift(
                $links,
                '<a href="' . esc_url(admin_url('admin.php?page=scolistssl-settings')) . '">' . esc_html__( 'Settings', 'scolist-school-supply-lists' ) . '</a>'
            );
        }
        if ($this->current_user_can_access_plugin()) {
            array_unshift(
                $links,
                '<a href="' . esc_url(admin_url('admin.php?page=scolistssl-help')) . '">' . esc_html__( 'Help', 'scolist-school-supply-lists' ) . '</a>'
            );
        }
        return $links;
    }

    public function register_post_type(): void {
        register_post_type(self::CPT, [
            'labels' => [
                'name' => __( 'School supply lists', 'scolist-school-supply-lists' ),
                'singular_name' => __( 'School supply list', 'scolist-school-supply-lists' ),
            ],
            'public' => false,
            'show_ui' => false,
            'show_in_menu' => false,
            'supports' => ['title'],
            'capability_type' => 'post',
            'map_meta_cap' => true,
        ]);
    }

    private function suggested_school_year(): string {
        $year = (int) wp_date('Y');
        $month = (int) wp_date('n');
        $start = $month >= 5 ? $year : $year - 1;
        return $start . '-' . ($start + 1);
    }


    private function default_settings(): array {
        $site_name = trim((string) get_bloginfo('name'));
        return [
            'establishment_name' => $site_name !== '' ? $site_name : __( 'School', 'scolist-school-supply-lists' ),
            'public_title' => __( 'School supplies', 'scolist-school-supply-lists' ),
            'public_intro' => __( 'View the school supply lists for the {annee} school year.', 'scolist-school-supply-lists' ),
            'current_year' => $this->suggested_school_year(),
            'secretariat_users' => [],
            'assignments' => [],
            'delete_data_on_uninstall' => false,
            'classes' => [
                ['slug' => '6e', 'label' => '6e', 'group' => __( 'Middle school', 'scolist-school-supply-lists' )],
                ['slug' => '5e', 'label' => '5e', 'group' => __( 'Middle school', 'scolist-school-supply-lists' )],
                ['slug' => '4e', 'label' => '4e', 'group' => __( 'Middle school', 'scolist-school-supply-lists' )],
                ['slug' => '3e', 'label' => '3e', 'group' => __( 'Middle school', 'scolist-school-supply-lists' )],
                ['slug' => '2nde', 'label' => '2de', 'group' => __( 'High school', 'scolist-school-supply-lists' )],
                ['slug' => '1ere', 'label' => '1re', 'group' => __( 'High school', 'scolist-school-supply-lists' )],
                ['slug' => 'terminale', 'label' => 'Terminale', 'group' => __( 'High school', 'scolist-school-supply-lists' )],
                ['slug' => 'bts1', 'label' => __( 'Post-secondary – Year 1', 'scolist-school-supply-lists' ), 'group' => __( 'Post-secondary education', 'scolist-school-supply-lists' )],
                ['slug' => 'bts2', 'label' => __( 'Post-secondary – Year 2', 'scolist-school-supply-lists' ), 'group' => __( 'Post-secondary education', 'scolist-school-supply-lists' )],
            ],
        ];
    }

    private function default_sheet_template(): array {
        $discipline_names = [
            __( 'Language arts', 'scolist-school-supply-lists' ),
            __( 'Mathematics', 'scolist-school-supply-lists' ),
            __( 'History and geography', 'scolist-school-supply-lists' ),
            __( 'English', 'scolist-school-supply-lists' ),
            __( 'Spanish', 'scolist-school-supply-lists' ),
            __( 'Physics and chemistry', 'scolist-school-supply-lists' ),
            __( 'Biology and ecology', 'scolist-school-supply-lists' ),
            __( 'Computing', 'scolist-school-supply-lists' ),
            __( 'Social and cultural education', 'scolist-school-supply-lists' ),
            __( 'Physical education', 'scolist-school-supply-lists' ),
        ];

        return [
            'intro' => '',
            'common' => __( 'Blue, black, red and green pens
1 pencil
1 eraser
1 correction pen or tape
1 set of highlighters
1 glue stick
1 pair of scissors
1 ruler
Large-format ruled single and double sheets
1 rough notebook
1 planner
1 USB drive', 'scolist-school-supply-lists' ),
            'notes' => '',
            'data' => array_map(
                static fn(string $name): array => ['name' => $name, 'items' => []],
                $discipline_names
            ),
        ];
    }

    private function create_missing_default_sheets(string $year): int {
        if (!preg_match('/^\d{4}-\d{4}$/', $year)) {
            return 0;
        }

        $template = $this->default_sheet_template();
        $class_map = $this->class_map();
        $count = 0;

        foreach ($class_map as $class_slug => $class) {
            if ($this->find_sheet_id($class_slug, $year)) {
                continue;
            }

            $post_id = wp_insert_post([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'post_title' => ($class['label'] ?? $class_slug) . ' – ' . $year,
            ]);
            if (!$post_id || is_wp_error($post_id)) {
                continue;
            }

            update_post_meta($post_id, self::META_CLASS, $class_slug);
            update_post_meta($post_id, self::META_YEAR, $year);
            update_post_meta($post_id, self::META_STATUS, 'draft');
            update_post_meta($post_id, self::META_INTRO, $template['intro']);
            update_post_meta($post_id, self::META_COMMON, $template['common']);
            update_post_meta($post_id, self::META_NOTES, $template['notes']);
            update_post_meta($post_id, self::META_DATA, wp_slash(wp_json_encode($template['data'], JSON_UNESCAPED_UNICODE)));
            update_post_meta($post_id, self::META_DEFAULT_MODEL, '1');
            update_post_meta($post_id, self::META_UPDATED_BY, get_current_user_id());
            $count++;
        }

        return $count;
    }

    private function settings(): array {
        $settings = get_option(self::OPT_SETTINGS, []);
        return wp_parse_args(is_array($settings) ? $settings : [], $this->default_settings());
    }

    private function current_user_is_admin(): bool {
        return current_user_can('manage_options');
    }

    private function current_user_is_secretariat(): bool {
        if ($this->current_user_is_admin()) {
            return true;
        }
        $settings = $this->settings();
        return in_array(get_current_user_id(), array_map('intval', $settings['secretariat_users'] ?? []), true);
    }

    private function current_user_classes(): array {
        if ($this->current_user_is_secretariat()) {
            return array_column($this->settings()['classes'], 'slug');
        }
        $user_id = get_current_user_id();
        $allowed = [];
        foreach (($this->settings()['assignments'] ?? []) as $class_slug => $user_ids) {
            if (in_array($user_id, array_map('intval', (array) $user_ids), true)) {
                $allowed[] = sanitize_key($class_slug);
            }
        }
        return $allowed;
    }

    private function current_user_can_access_plugin(): bool {
        return is_user_logged_in() && ($this->current_user_is_secretariat() || !empty($this->current_user_classes()));
    }

    private function current_user_can_edit_class(string $class_slug): bool {
        return $this->current_user_is_secretariat() || in_array($class_slug, $this->current_user_classes(), true);
    }

    private function class_map(): array {
        $map = [];
        foreach ($this->settings()['classes'] as $class) {
            $map[$class['slug']] = $class;
        }
        return $map;
    }

    /**
     * Read a scalar GET value without touching the request superglobal directly.
     *
     * These values are used only for read-only navigation and filtering. Any
     * operation that changes data is protected separately by a WordPress nonce.
     */
    private function query_scalar(string $name): string {
        $value = filter_input(INPUT_GET, $name, FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR);

        return is_string($value) ? wp_unslash($value) : '';
    }

    /**
     * Read the current admin page slug from the query string.
     */
    private function query_admin_page(): string {
        return sanitize_key($this->query_scalar('page'));
    }

    /**
     * Read an admin notice key from the query string.
     */
    private function query_notice(): string {
        return sanitize_key($this->query_scalar('scolistssl_notice'));
    }

    /**
     * Read the school-year filter from the query string.
     */
    private function query_year(): string {
        return sanitize_text_field($this->query_scalar('year'));
    }

    /**
     * Read a sheet ID from the query string.
     */
    private function query_sheet_id(): int {
        return absint($this->query_scalar('sheet'));
    }

    /**
     * Read a source sheet ID from the query string.
     */
    private function query_source_id(): int {
        return absint($this->query_scalar('source'));
    }

    /**
     * Read the target class slug from the query string.
     */
    private function query_target_class(): string {
        return sanitize_key($this->query_scalar('target_class'));
    }

    /**
     * Read the target school year from the query string.
     */
    private function query_target_year(): string {
        return sanitize_text_field($this->query_scalar('target_year'));
    }

    /**
     * Determine whether draft source sheets should be displayed.
     */
    private function query_show_drafts(): bool {
        return '1' === sanitize_text_field($this->query_scalar('show_drafts'));
    }

    /**
     * Read the public class slug from the registered WordPress query variables.
     */
    private function query_public_class(): string {
        return sanitize_key((string) get_query_var('scolistssl_classe'));
    }

    /**
     * Read the public school year from the registered WordPress query variables.
     */
    private function query_public_year(): string {
        return sanitize_text_field((string) get_query_var('scolistssl_annee'));
    }

    /**
     * Format public dates according to the site language.
     * French sites use the unambiguous day/month/year format.
     */
    private function format_public_date(string $mysql_date): string {
        if ($mysql_date === '') {
            return '';
        }

        $locale = get_locale();
        $format = ($locale === 'fr' || strpos($locale, 'fr_') === 0)
            ? 'd/m/Y'
            : get_option('date_format');

        return mysql2date($format, $mysql_date);
    }

    public function admin_menu(): void {
        if (!$this->current_user_can_access_plugin()) {
            return;
        }

        add_menu_page(
            __( 'School supplies', 'scolist-school-supply-lists' ),
            __( 'School supplies', 'scolist-school-supply-lists' ),
            'read',
            'scolistssl-sheets',
            [$this, 'render_list_page'],
            'dashicons-welcome-write-blog',
            81
        );
        add_submenu_page('scolistssl-sheets', __( 'All lists', 'scolist-school-supply-lists' ), __( 'All lists', 'scolist-school-supply-lists' ), 'read', 'scolistssl-sheets', [$this, 'render_list_page']);
        add_submenu_page('scolistssl-sheets', __( 'Create a list', 'scolist-school-supply-lists' ), __( 'Create a list', 'scolist-school-supply-lists' ), 'read', 'scolistssl-edit', [$this, 'render_edit_page']);
        add_submenu_page('scolistssl-sheets', __( 'Duplicate a list', 'scolist-school-supply-lists' ), __( 'Duplicate a list', 'scolist-school-supply-lists' ), 'read', 'scolistssl-duplicate-sheet', [$this, 'render_duplicate_sheet_page']);
        add_submenu_page('scolistssl-sheets', __( 'Import an XML list', 'scolist-school-supply-lists' ), __( 'Import an XML list', 'scolist-school-supply-lists' ), 'read', 'scolistssl-import-xml', [$this, 'render_import_xml_page']);
        add_submenu_page('scolistssl-sheets', __( 'Help and getting started', 'scolist-school-supply-lists' ), __( 'Help / Getting started', 'scolist-school-supply-lists' ), 'read', 'scolistssl-help', [$this, 'render_help_page']);
        if ($this->current_user_is_secretariat()) {
            add_submenu_page('scolistssl-sheets', __( 'Prepare a school year', 'scolist-school-supply-lists' ), __( 'Prepare a school year', 'scolist-school-supply-lists' ), 'read', 'scolistssl-duplicate-year', [$this, 'render_duplicate_page']);
            add_submenu_page('scolistssl-sheets', __( 'Settings', 'scolist-school-supply-lists' ), __( 'Settings', 'scolist-school-supply-lists' ), 'read', 'scolistssl-settings', [$this, 'render_settings_page']);
        }
    }

    public function admin_assets(string $hook): void {
        if (strpos($hook, 'scolistssl') === false) {
            return;
        }
        wp_enqueue_style('scolistssl-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', [], self::VERSION);
        wp_enqueue_script('scolistssl-admin', plugin_dir_url(__FILE__) . 'assets/admin.js', [], self::VERSION, true);
        wp_localize_script('scolistssl-admin', 'SCOLISTSSL_I18N', [
            'emptySubjects' => __( 'No subjects yet. Click “Add a subject”.', 'scolist-school-supply-lists' ),
            'designationPlaceholder' => __( 'Notebook, binder…', 'scolist-school-supply-lists' ),
            'detailsPlaceholder' => __( 'Format, dimensions, color…', 'scolist-school-supply-lists' ),
            'required' => __( 'Required', 'scolist-school-supply-lists' ),
            'recommended' => __( 'Recommended', 'scolist-school-supply-lists' ),
            'provided' => __( 'Provided', 'scolist-school-supply-lists' ),
            'buyLater' => __( 'Buy later', 'scolist-school-supply-lists' ),
            'referencePlaceholder' => __( 'ISBN or reference', 'scolist-school-supply-lists' ),
            'delete' => __( 'Delete', 'scolist-school-supply-lists' ),
            'subjectName' => __( 'Subject name', 'scolist-school-supply-lists' ),
            'moveUp' => __( 'Move up', 'scolist-school-supply-lists' ),
            'moveDown' => __( 'Move down', 'scolist-school-supply-lists' ),
            'duplicate' => __( 'Duplicate', 'scolist-school-supply-lists' ),
            'deleteSubject' => __( 'Delete subject', 'scolist-school-supply-lists' ),
            'quantity' => __( 'Qty', 'scolist-school-supply-lists' ),
            'designation' => __( 'Designation', 'scolist-school-supply-lists' ),
            'details' => __( 'Details', 'scolist-school-supply-lists' ),
            'status' => __( 'Status', 'scolist-school-supply-lists' ),
            'reference' => __( 'Reference', 'scolist-school-supply-lists' ),
            'addSupply' => __( 'Add a supply', 'scolist-school-supply-lists' ),
            'newSubject' => __( 'New subject', 'scolist-school-supply-lists' ),
            'copySuffix' => __( ' (copy)', 'scolist-school-supply-lists' ),
            'confirmDeleteSubject' => __( 'Delete this subject and all its supplies?', 'scolist-school-supply-lists' ),
            'confirmDeleteList' => __( 'Permanently delete this list?', 'scolist-school-supply-lists' ),
            'noCoordinator' => __( 'No coordinator', 'scolist-school-supply-lists' ),
            'selected' => __( 'selected user', 'scolist-school-supply-lists' ),
            'selectedPlural' => __( 'selected users', 'scolist-school-supply-lists' ),
            'identifier' => __( 'identifier', 'scolist-school-supply-lists' ),
            'className' => __( 'Class name', 'scolist-school-supply-lists' ),
            'group' => __( 'Group', 'scolist-school-supply-lists' ),
            'searchUsers' => __( 'Search users…', 'scolist-school-supply-lists' ),
            'searchCoordinators' => __( 'Search coordinators', 'scolist-school-supply-lists' ),
            'selectAll' => __( 'Select all', 'scolist-school-supply-lists' ),
            'clearAll' => __( 'Clear all', 'scolist-school-supply-lists' ),
            'newList' => __( 'New list', 'scolist-school-supply-lists' ),
            'noTargetList' => __( 'No list exists yet for this class and school year.', 'scolist-school-supply-lists' ),
            /* translators: %s: current status of the target list. */
            'existingTarget' => __( 'Existing target list: %s', 'scolist-school-supply-lists' ),
            /* translators: %s: date and time of the last update. */
            'lastUpdated' => __( 'Last updated: %s', 'scolist-school-supply-lists' ),
            /* translators: %s: display name of the last editor. */
            'lastEditor' => __( 'Last editor: %s', 'scolist-school-supply-lists' ),
            'defaultTemplate' => __( 'This list only contains the automatic starter template.', 'scolist-school-supply-lists' ),
            'willReplace' => __( 'Its working content will be replaced.', 'scolist-school-supply-lists' ),
        ]);

        $admin_page = $this->query_admin_page();
        if ($admin_page === 'scolistssl-duplicate-sheet') {
            wp_localize_script('scolistssl-admin', 'SCOLISTSSL_DUPLICATE_TARGETS', $this->duplicate_target_records());
        }
        if ($admin_page === 'scolistssl-settings' && $this->current_user_is_secretariat()) {
            $user_data = [];
            foreach (get_users(['orderby' => 'display_name', 'order' => 'ASC']) as $user) {
                $user_data[] = [
                    'id' => (int) $user->ID,
                    'label' => $user->display_name !== '' ? $user->display_name : $user->user_login,
                    'login' => $user->user_login,
                ];
            }
            wp_localize_script('scolistssl-admin', 'SCOLISTSSL_USERS', $user_data);
        }
    }

    public function public_assets(): void {
        wp_register_style('scolistssl-public', plugin_dir_url(__FILE__) . 'assets/public.css', [], self::VERSION);
        wp_register_script('scolistssl-public', plugin_dir_url(__FILE__) . 'assets/public.js', [], self::VERSION, true);
    }

    private function duplicate_target_token(int $post_id): string {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== self::CPT) {
            return '';
        }
        $status = (string) get_post_meta($post_id, self::META_STATUS, true);
        $payload = implode('|', [
            (string) $post_id,
            (string) $post->post_modified_gmt,
            $status,
            (string) get_post_meta($post_id, self::META_UPDATED_BY, true),
        ]);
        return wp_hash($payload, 'nonce');
    }

    private function duplicate_target_records(): array {
        if (!$this->current_user_can_access_plugin()) {
            return [];
        }
        $records = [];
        foreach ($this->current_user_classes() as $class_slug) {
            $query = new WP_Query([
                'post_type' => self::CPT,
                'post_status' => 'any',
                'posts_per_page' => -1,
                'fields' => 'ids',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The plugin stores class assignments as post metadata; the data set is limited to school-list records.
                'meta_query' => [
                    ['key' => self::META_CLASS, 'value' => $class_slug],
                ],
            ]);
            foreach ($query->posts as $post_id) {
                $year = (string) get_post_meta($post_id, self::META_YEAR, true);
                if ($year === '') {
                    continue;
                }
                $status = (string) get_post_meta($post_id, self::META_STATUS, true);
                if (!in_array($status, ['draft', 'review', 'validated', 'published'], true)) {
                    $status = 'draft';
                }
                $updated_by = (int) get_post_meta($post_id, self::META_UPDATED_BY, true);
                $user = $updated_by ? get_userdata($updated_by) : null;
                $records[$class_slug . '|' . $year] = [
                    'id' => (int) $post_id,
                    'status' => $status,
                    'statusLabel' => [
                        'draft' => __( 'Draft', 'scolist-school-supply-lists' ),
                        'review' => __( 'Needs review', 'scolist-school-supply-lists' ),
                        'validated' => __( 'Validated', 'scolist-school-supply-lists' ),
                        'published' => __( 'Published', 'scolist-school-supply-lists' ),
                    ][$status],
                    'modified' => get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $post_id),
                    'updatedBy' => $user ? $user->display_name : '—',
                    'isDefault' => get_post_meta($post_id, self::META_DEFAULT_MODEL, true) === '1',
                    'token' => $this->duplicate_target_token((int) $post_id),
                ];
            }
        }
        return $records;
    }

    public function welcome_notice(): void {
        if (!get_transient('scolistssl_welcome_notice')) {
            return;
        }
        if (!current_user_can('activate_plugins') && !$this->current_user_is_secretariat()) {
            return;
        }

        delete_transient('scolistssl_welcome_notice');
        $help_url = admin_url('admin.php?page=scolistssl-help');
        $settings_url = admin_url('admin.php?page=scolistssl-settings');

        echo '<div class="notice notice-success is-dismissible"><p><strong>';
        esc_html_e( 'Scolist – School Supply Lists is active.', 'scolist-school-supply-lists' );
        echo '</strong> ';
        esc_html_e( 'Configure your classes, then create a WordPress page containing the following shortcode:', 'scolist-school-supply-lists' );
        echo ' <code>[scolist_school_supply_lists]</code></p><p>';
        echo '<a class="button button-primary" href="' . esc_url($help_url) . '">' . esc_html__( 'Open the getting started guide', 'scolist-school-supply-lists' ) . '</a> ';
        if ($this->current_user_is_secretariat()) {
            echo '<a class="button" href="' . esc_url($settings_url) . '">' . esc_html__( 'Configure the plugin', 'scolist-school-supply-lists' ) . '</a>';
        }
        echo '</p></div>';
    }

    private function admin_notice(): void {
        $xml_notice_key = 'scolistssl_xml_notice_' . get_current_user_id();
        $xml_notice = get_transient($xml_notice_key);
        if (is_array($xml_notice) && !empty($xml_notice['message'])) {
            delete_transient($xml_notice_key);
            $type = in_array(($xml_notice['type'] ?? ''), ['success', 'warning', 'error', 'info'], true)
                ? $xml_notice['type']
                : 'info';
            printf(
                '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
                esc_attr($type),
                esc_html((string) $xml_notice['message'])
            );
        }

        $notice = $this->query_notice();
        $messages = [
            'saved' => ['success', __( 'The list has been saved.', 'scolist-school-supply-lists' )],
            'deleted' => ['success', __( 'The list has been deleted.', 'scolist-school-supply-lists' )],
            'settings_saved' => ['success', __( 'The settings have been saved.', 'scolist-school-supply-lists' )],
            'duplicated' => ['success', __( 'The lists have been duplicated for the new school year.', 'scolist-school-supply-lists' )],
            'duplicate_none' => ['warning', __( 'No list could be duplicated.', 'scolist-school-supply-lists' )],
            'sheet_duplicated' => ['success', __( 'The list has been duplicated. Review it, then publish it when the content is ready.', 'scolist-school-supply-lists' )],
            'duplicate_target_exists' => ['warning', __( 'The target list already contains data. Confirm the replacement to continue.', 'scolist-school-supply-lists' )],
            'duplicate_invalid' => ['error', __( 'The list could not be duplicated. Check the source list, target class and school year.', 'scolist-school-supply-lists' )],
            'duplicate_same' => ['warning', __( 'The source and target lists are identical. Choose another class or school year.', 'scolist-school-supply-lists' )],
            'duplicate_source_unpublished' => ['error', __( 'The selected source list is no longer available.', 'scolist-school-supply-lists' )],
            'duplicate_published_confirm' => ['warning', __( 'The target list is published. Explicit confirmation is required before replacing its working content.', 'scolist-school-supply-lists' )],
            'duplicate_target_changed' => ['warning', __( 'The target list has changed since it was displayed. Reload the page and review it before trying again.', 'scolist-school-supply-lists' )],
        ];
        if (isset($messages[$notice])) {
            [$type, $message] = $messages[$notice];
            printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($type), esc_html($message));
        }
    }

    public function render_list_page(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        $this->admin_notice();
        $allowed_classes = $this->current_user_classes();
        $class_map = $this->class_map();
        $year_filter = $this->query_year();

        $meta_query = [];
        if (!$this->current_user_is_secretariat()) {
            $meta_query[] = ['key' => self::META_CLASS, 'value' => $allowed_classes, 'compare' => 'IN'];
        }
        if ($year_filter !== '') {
            $meta_query[] = ['key' => self::META_YEAR, 'value' => $year_filter];
        }

        $query = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'any',
            'posts_per_page' => -1,
            'orderby' => 'modified',
            'order' => 'DESC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to filter the small internal school-list data set by class and year.
            'meta_query' => $meta_query,
        ]);

        echo '<div class="wrap scolistssl-admin-wrap">';
        echo '<div class="scolistssl-admin-header"><div><h1>' . esc_html__( 'School supply lists', 'scolist-school-supply-lists' ) . '</h1><p>' . esc_html__( 'Create, validate and publish lists by class.', 'scolist-school-supply-lists' ) . '</p></div>';
        echo '<div class="scolistssl-header-actions"><a class="button" href="' . esc_url(admin_url('admin.php?page=scolistssl-duplicate-sheet')) . '">' . esc_html__( 'Duplicate a list', 'scolist-school-supply-lists' ) . '</a> ';
        echo '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=scolistssl-edit')) . '">' . esc_html__( 'Create a list', 'scolist-school-supply-lists' ) . '</a></div></div>';

        echo '<form method="get" class="scolistssl-filter-bar"><input type="hidden" name="page" value="scolistssl-sheets">';
        echo '<label for="scolistssl-year-filter">' . esc_html__( 'School year', 'scolist-school-supply-lists' ) . '</label>';
        echo '<input id="scolistssl-year-filter" type="text" name="year" value="' . esc_attr($year_filter) . '" placeholder="2026-2027">';
        echo '<button class="button">' . esc_html__( 'Filter', 'scolist-school-supply-lists' ) . '</button>';
        if ($year_filter !== '') {
            echo '<a class="button button-link" href="' . esc_url(admin_url('admin.php?page=scolistssl-sheets')) . '">' . esc_html__( 'Reset', 'scolist-school-supply-lists' ) . '</a>';
        }
        echo '</form>';

        echo '<div class="scolistssl-table-card"><table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Class', 'scolist-school-supply-lists' ) . '</th>';
        echo '<th>' . esc_html__( 'Year', 'scolist-school-supply-lists' ) . '</th>';
        echo '<th>' . esc_html__( 'Status', 'scolist-school-supply-lists' ) . '</th>';
        echo '<th>' . esc_html__( 'Last updated', 'scolist-school-supply-lists' ) . '</th>';
        echo '<th>' . esc_html__( 'Last editor', 'scolist-school-supply-lists' ) . '</th>';
        echo '<th>' . esc_html__( 'Actions', 'scolist-school-supply-lists' ) . '</th>';
        echo '</tr></thead><tbody>';
        if (!$query->have_posts()) {
            echo '<tr><td colspan="6">' . esc_html__( 'No lists yet.', 'scolist-school-supply-lists' ) . '</td></tr>';
        }
        while ($query->have_posts()) {
            $query->the_post();
            $post_id = get_the_ID();
            $class_slug = (string) get_post_meta($post_id, self::META_CLASS, true);
            if (!$this->current_user_can_edit_class($class_slug)) {
                continue;
            }
            $class_label = $class_map[$class_slug]['label'] ?? $class_slug;
            $year = (string) get_post_meta($post_id, self::META_YEAR, true);
            $status = (string) get_post_meta($post_id, self::META_STATUS, true);
            $updated_by = (int) get_post_meta($post_id, self::META_UPDATED_BY, true);
            $user = $updated_by ? get_userdata($updated_by) : null;
            $edit_url = admin_url('admin.php?page=scolistssl-edit&sheet=' . $post_id);
            $delete_url = wp_nonce_url(admin_url('admin-post.php?action=scolistssl_delete_sheet&sheet=' . $post_id), 'scolistssl_delete_sheet_' . $post_id);
            echo '<tr>';
            echo '<td><strong>' . esc_html($class_label) . '</strong></td>';
            echo '<td>' . esc_html($year) . '</td>';
            echo '<td>' . wp_kses_post($this->status_badge($status)) . '</td>';
            echo '<td>' . esc_html(get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $post_id)) . '</td>';
            echo '<td>' . esc_html($user ? $user->display_name : '—') . '</td>';
            echo '<td class="scolistssl-actions"><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__( 'Edit', 'scolist-school-supply-lists' ) . '</a>';
            if ($this->current_user_is_secretariat()) {
                echo '<a class="button button-small scolistssl-delete-link" href="' . esc_url($delete_url) . '">' . esc_html__( 'Delete', 'scolist-school-supply-lists' ) . '</a>';
            }
            echo '</td></tr>';
        }
        wp_reset_postdata();
        echo '</tbody></table></div></div>';
    }

    private function status_badge(string $status): string {
        $labels = [
            'draft' => __( 'Draft', 'scolist-school-supply-lists' ),
            'review' => __( 'Needs review', 'scolist-school-supply-lists' ),
            'validated' => __( 'Validated', 'scolist-school-supply-lists' ),
            'published' => __( 'Published', 'scolist-school-supply-lists' ),
        ];
        $label = $labels[$status] ?? __( 'Draft', 'scolist-school-supply-lists' );
        return '<span class="scolistssl-status scolistssl-status-' . esc_attr($status ?: 'draft') . '">' . esc_html($label) . '</span>';
    }

    public function render_edit_page(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        $this->admin_notice();
        $post_id = $this->query_sheet_id();
        $class_map = $this->class_map();
        $allowed_classes = $this->current_user_classes();

        $sheet = [
            'class' => '',
            'year' => $this->settings()['current_year'],
            'status' => 'draft',
            'intro' => '',
            'common' => '',
            'notes' => '',
            'data' => [],
            'is_default_model' => false,
        ];

        if ($post_id) {
            $post = get_post($post_id);
            if (!$post || $post->post_type !== self::CPT) {
                wp_die(esc_html__( 'List not found.', 'scolist-school-supply-lists' ));
            }
            $sheet['class'] = (string) get_post_meta($post_id, self::META_CLASS, true);
            if (!$this->current_user_can_edit_class($sheet['class'])) {
                wp_die(esc_html__( 'You are not allowed to edit this class.', 'scolist-school-supply-lists' ));
            }
            $sheet['year'] = (string) get_post_meta($post_id, self::META_YEAR, true);
            $sheet['status'] = (string) get_post_meta($post_id, self::META_STATUS, true);
            $sheet['intro'] = (string) get_post_meta($post_id, self::META_INTRO, true);
            $sheet['common'] = (string) get_post_meta($post_id, self::META_COMMON, true);
            $sheet['notes'] = (string) get_post_meta($post_id, self::META_NOTES, true);
            $sheet['data'] = $this->decode_data((string) get_post_meta($post_id, self::META_DATA, true));
            $sheet['is_default_model'] = get_post_meta($post_id, self::META_DEFAULT_MODEL, true) === '1';
        }

        echo '<div class="wrap scolistssl-admin-wrap">';
        echo '<div class="scolistssl-admin-header"><div><h1>' . esc_html($post_id ? __( 'Edit the list', 'scolist-school-supply-lists' ) : __( 'Create a list', 'scolist-school-supply-lists' )) . '</h1><p>' . esc_html__( 'The public layout will be generated automatically.', 'scolist-school-supply-lists' ) . '</p></div>';
        echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=scolistssl-sheets')) . '">' . esc_html__( 'Back to lists', 'scolist-school-supply-lists' ) . '</a></div>';

        if ($sheet['is_default_model']) {
            echo '<div class="notice notice-info inline scolistssl-default-model-notice"><p><strong>' . esc_html__( 'A starter list was created automatically.', 'scolist-school-supply-lists' ) . '</strong> ' . esc_html__( 'Review the common supplies, remove unused subjects and complete the list before publishing.', 'scolist-school-supply-lists' ) . '</p></div>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="scolistssl-sheet-form">';
        wp_nonce_field('scolistssl_save_sheet', 'scolistssl_nonce');
        echo '<input type="hidden" name="action" value="scolistssl_save_sheet"><input type="hidden" name="sheet_id" value="' . esc_attr((string) $post_id) . '">';

        echo '<div class="scolistssl-grid">';
        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Identification', 'scolist-school-supply-lists' ) . '</h2><div class="scolistssl-form-grid">';
        echo '<div><label for="scolistssl-class">' . esc_html__( 'Class', 'scolist-school-supply-lists' ) . '</label><select id="scolistssl-class" name="class" required><option value="">' . esc_html__( 'Select a class', 'scolist-school-supply-lists' ) . '</option>';
        foreach ($class_map as $slug => $class) {
            if (!in_array($slug, $allowed_classes, true)) {
                continue;
            }
            echo '<option value="' . esc_attr($slug) . '" ' . selected($sheet['class'], $slug, false) . '>' . esc_html($class['label']) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label for="scolistssl-year">' . esc_html__( 'School year', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-year" type="text" name="year" value="' . esc_attr($sheet['year']) . '" pattern="[0-9]{4}-[0-9]{4}" placeholder="2026-2027" required></div>';
        echo '</div></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'General information', 'scolist-school-supply-lists' ) . '</h2>';
        echo '<label for="scolistssl-intro">' . esc_html__( 'Introduction', 'scolist-school-supply-lists' ) . '</label><textarea id="scolistssl-intro" name="intro" rows="4" placeholder="' . esc_attr__( 'Example: textbooks and professional clothing are supplied by the school.', 'scolist-school-supply-lists' ) . '">' . esc_textarea($sheet['intro']) . '</textarea>';
        echo '<label for="scolistssl-common">' . esc_html__( 'Supplies shared by all subjects', 'scolist-school-supply-lists' ) . '</label><textarea id="scolistssl-common" name="common" rows="6" placeholder="' . esc_attr__( 'One supply per line.', 'scolist-school-supply-lists' ) . '">' . esc_textarea($sheet['common']) . '</textarea>';
        echo '</div>';

        echo '<div class="scolistssl-card scolistssl-disciplines-card"><div class="scolistssl-card-title-row"><div><h2>' . esc_html__( 'Supplies by subject', 'scolist-school-supply-lists' ) . '</h2><p>' . esc_html__( 'Add subjects, then list the required supplies.', 'scolist-school-supply-lists' ) . '</p></div><button type="button" class="button button-primary" id="scolistssl-add-discipline">' . esc_html__( 'Add a subject', 'scolist-school-supply-lists' ) . '</button></div>';
        echo '<div id="scolistssl-disciplines"></div>';
        echo '<textarea name="disciplines_json" id="scolistssl-disciplines-json" hidden>' . esc_textarea(wp_json_encode($sheet['data'], JSON_UNESCAPED_UNICODE)) . '</textarea>';
        echo '</div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Additional information', 'scolist-school-supply-lists' ) . '</h2><label for="scolistssl-notes">' . esc_html__( 'Notes displayed at the bottom of the list', 'scolist-school-supply-lists' ) . '</label><textarea id="scolistssl-notes" name="notes" rows="5">' . esc_textarea($sheet['notes']) . '</textarea></div>';

        echo '<div class="scolistssl-card scolistssl-publish-card"><h2>' . esc_html__( 'Review and publication', 'scolist-school-supply-lists' ) . '</h2><div class="scolistssl-form-grid">';
        echo '<div><label for="scolistssl-status">' . esc_html__( 'List status', 'scolist-school-supply-lists' ) . '</label><select id="scolistssl-status" name="status">';
        $statuses = [
            'draft' => __( 'Draft', 'scolist-school-supply-lists' ),
            'review' => __( 'Needs review', 'scolist-school-supply-lists' ),
            'validated' => __( 'Validated', 'scolist-school-supply-lists' ),
            'published' => __( 'Published', 'scolist-school-supply-lists' ),
        ];
        foreach ($statuses as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($sheet['status'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="scolistssl-help-box"><strong>' . esc_html__( 'Simple workflow', 'scolist-school-supply-lists' ) . '</strong><br>' . esc_html__( 'A coordinator can validate and publish the list for an assigned class. School managers and administrators retain the same rights for all lists.', 'scolist-school-supply-lists' ) . '</div>';
        echo '</div></div>';

        echo '<div class="scolistssl-submit-bar"><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Save list', 'scolist-school-supply-lists' ) . '</button></div>';
        echo '</div></form></div>';
    }

    public function save_sheet(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        check_admin_referer('scolistssl_save_sheet', 'scolistssl_nonce');

        $post_id = isset($_POST['sheet_id']) ? absint($_POST['sheet_id']) : 0;
        $class_slug = isset($_POST['class']) ? sanitize_key(wp_unslash($_POST['class'])) : '';
        $year = isset($_POST['year']) ? sanitize_text_field(wp_unslash($_POST['year'])) : '';
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'draft';
        $intro = isset($_POST['intro']) ? wp_kses_post(wp_unslash($_POST['intro'])) : '';
        $common = isset($_POST['common']) ? sanitize_textarea_field(wp_unslash($_POST['common'])) : '';
        $notes = isset($_POST['notes']) ? wp_kses_post(wp_unslash($_POST['notes'])) : '';
        $data_json = isset($_POST['disciplines_json']) ? sanitize_textarea_field(wp_unslash($_POST['disciplines_json'])) : '[]';
        $data = $this->sanitize_disciplines($data_json);

        if (!$this->current_user_can_edit_class($class_slug)) {
            wp_die(esc_html__( 'You are not allowed to edit this class.', 'scolist-school-supply-lists' ));
        }
        if (!preg_match('/^\d{4}-\d{4}$/', $year)) {
            wp_die(esc_html__( 'The school year format is invalid.', 'scolist-school-supply-lists' ));
        }
        $allowed_statuses = ['draft', 'review', 'validated', 'published'];
        if (!in_array($status, $allowed_statuses, true)) {
            $status = 'review';
        }

        $class_map = $this->class_map();
        $title = ($class_map[$class_slug]['label'] ?? $class_slug) . ' – ' . $year;

        if ($post_id) {
            $existing = get_post($post_id);
            if (!$existing || $existing->post_type !== self::CPT) {
                wp_die(esc_html__( 'List not found.', 'scolist-school-supply-lists' ));
            }
            $existing_class = (string) get_post_meta($post_id, self::META_CLASS, true);
            if (!$this->current_user_can_edit_class($existing_class)) {
                wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
            }
            wp_update_post(['ID' => $post_id, 'post_title' => $title]);
        } else {
            $existing_id = $this->find_sheet_id($class_slug, $year);
            if ($existing_id) {
                $post_id = $existing_id;
                wp_update_post(['ID' => $post_id, 'post_title' => $title]);
            } else {
                $post_id = wp_insert_post([
                    'post_type' => self::CPT,
                    'post_status' => 'publish',
                    'post_title' => $title,
                ]);
            }
        }

        if (is_wp_error($post_id) || !$post_id) {
            wp_die(esc_html__( 'The list could not be saved.', 'scolist-school-supply-lists' ));
        }

        update_post_meta($post_id, self::META_CLASS, $class_slug);
        update_post_meta($post_id, self::META_YEAR, $year);
        update_post_meta($post_id, self::META_STATUS, $status);
        update_post_meta($post_id, self::META_INTRO, $intro);
        update_post_meta($post_id, self::META_COMMON, $common);
        update_post_meta($post_id, self::META_NOTES, $notes);
        update_post_meta($post_id, self::META_DATA, wp_slash(wp_json_encode($data, JSON_UNESCAPED_UNICODE)));
        update_post_meta($post_id, self::META_UPDATED_BY, get_current_user_id());
        delete_post_meta($post_id, self::META_DEFAULT_MODEL);

        if ($status === 'published') {
            $snapshot = [
                'class' => $class_slug,
                'year' => $year,
                'intro' => $intro,
                'common' => $common,
                'notes' => $notes,
                'data' => $data,
                'published_at' => current_time('mysql'),
            ];
            update_post_meta($post_id, self::META_SNAPSHOT, wp_slash(wp_json_encode($snapshot, JSON_UNESCAPED_UNICODE)));
        } else {
            // A list is public only while its workflow status is "published".
            delete_post_meta($post_id, self::META_SNAPSHOT);
        }

        wp_safe_redirect(admin_url('admin.php?page=scolistssl-edit&sheet=' . $post_id . '&scolistssl_notice=saved'));
        exit;
    }

    private function sanitize_disciplines(string $json): array {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $clean = [];
        foreach ($decoded as $discipline) {
            if (!is_array($discipline)) {
                continue;
            }
            $name = sanitize_text_field($discipline['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $items = [];
            foreach (($discipline['items'] ?? []) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $designation = sanitize_text_field($item['designation'] ?? '');
                if ($designation === '') {
                    continue;
                }
                $type = sanitize_key($item['type'] ?? 'obligatoire');
                if (!in_array($type, ['obligatoire', 'conseille', 'fourni', 'differer'], true)) {
                    $type = 'obligatoire';
                }
                $items[] = [
                    'quantity' => sanitize_text_field($item['quantity'] ?? ''),
                    'designation' => $designation,
                    'details' => sanitize_text_field($item['details'] ?? ''),
                    'type' => $type,
                    'reference' => sanitize_text_field($item['reference'] ?? ''),
                ];
            }
            $clean[] = ['name' => $name, 'items' => $items];
        }
        return $clean;
    }

    private function decode_data(string $json): array {
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }

    public function delete_sheet(): void {
        if (!$this->current_user_is_secretariat()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        $post_id = $this->query_sheet_id();
        check_admin_referer('scolistssl_delete_sheet_' . $post_id);
        $post = get_post($post_id);
        if ($post && $post->post_type === self::CPT) {
            wp_delete_post($post_id, true);
        }
        wp_safe_redirect(admin_url('admin.php?page=scolistssl-sheets&scolistssl_notice=deleted'));
        exit;
    }

    public function render_duplicate_sheet_page(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }

        $this->admin_notice();
        $class_map = $this->class_map();
        $allowed_classes = $this->current_user_classes();
        $selected_source = $this->query_source_id();
        $selected_target = $this->query_target_class();
        $selected_year = $this->query_target_year();
        if ($selected_year === '') {
            $selected_year = $this->settings()['current_year'];
        }
        $show_drafts = $this->query_show_drafts();

        $query = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'any',
            'posts_per_page' => -1,
            'orderby' => 'modified',
            'order' => 'DESC',
        ]);

        $status_labels = [
            'published' => __( 'Published', 'scolist-school-supply-lists' ),
            'validated' => __( 'Validated', 'scolist-school-supply-lists' ),
            'review' => __( 'Needs review', 'scolist-school-supply-lists' ),
            'draft' => __( 'Draft', 'scolist-school-supply-lists' ),
        ];
        $status_order = [
            'published' => 0,
            'validated' => 1,
            'review' => 2,
            'draft' => 3,
        ];

        $sources = [];
        foreach ($query->posts as $post) {
            $status = (string) get_post_meta($post->ID, self::META_STATUS, true);
            if (!isset($status_labels[$status])) {
                $status = 'draft';
            }
            if ($status === 'draft' && !$show_drafts && (int) $post->ID !== $selected_source) {
                continue;
            }

            $source_class = sanitize_key((string) get_post_meta($post->ID, self::META_CLASS, true));
            $source_year = sanitize_text_field((string) get_post_meta($post->ID, self::META_YEAR, true));
            if ($source_class === '' || $source_year === '') {
                continue;
            }

            $sources[] = [
                'id' => (int) $post->ID,
                'class' => $source_class,
                'class_label' => $class_map[$source_class]['label'] ?? $source_class,
                'year' => $source_year,
                'status' => $status,
                'status_label' => $status_labels[$status],
                'modified' => get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $post->ID),
            ];
        }

        usort($sources, static function(array $a, array $b) use ($status_order): int {
            $year_compare = strcmp((string) $b['year'], (string) $a['year']);
            if ($year_compare !== 0) {
                return $year_compare;
            }
            $class_compare = strcasecmp((string) $a['class_label'], (string) $b['class_label']);
            if ($class_compare !== 0) {
                return $class_compare;
            }
            return ($status_order[$a['status']] ?? 9) <=> ($status_order[$b['status']] ?? 9);
        });

        $selected_source_data = [];
        if ($selected_source) {
            $selected_post = get_post($selected_source);
            if ($selected_post && $selected_post->post_type === self::CPT) {
                $selected_status = (string) get_post_meta($selected_source, self::META_STATUS, true);
                if (!isset($status_labels[$selected_status])) {
                    $selected_status = 'draft';
                }
                $selected_class = sanitize_key((string) get_post_meta($selected_source, self::META_CLASS, true));
                $selected_source_data = [
                    'id' => $selected_source,
                    'class' => $selected_class,
                    'class_label' => $class_map[$selected_class]['label'] ?? $selected_class,
                    'year' => sanitize_text_field((string) get_post_meta($selected_source, self::META_YEAR, true)),
                    'status' => $selected_status,
                    'status_label' => $status_labels[$selected_status],
                    'modified' => get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $selected_source),
                    'intro' => (string) get_post_meta($selected_source, self::META_INTRO, true),
                    'common' => (string) get_post_meta($selected_source, self::META_COMMON, true),
                    'notes' => (string) get_post_meta($selected_source, self::META_NOTES, true),
                    'data' => $this->decode_data((string) get_post_meta($selected_source, self::META_DATA, true)),
                ];
            }
        }

        echo '<div class="wrap scolistssl-admin-wrap">';
        echo '<div class="scolistssl-admin-header"><div><h1>' . esc_html__( 'Duplicate a list', 'scolist-school-supply-lists' ) . '</h1><p>' . esc_html__( 'Preview an existing list in read-only mode, then use it as a starting point for a class assigned to you.', 'scolist-school-supply-lists' ) . '</p></div><a class="button" href="' . esc_url(admin_url('admin.php?page=scolistssl-sheets')) . '">' . esc_html__( 'Back to lists', 'scolist-school-supply-lists' ) . '</a></div>';

        echo '<div class="scolistssl-card scolistssl-duplicate-card">';
        echo '<div class="scolistssl-help-box"><strong>' . esc_html__( 'How it works', 'scolist-school-supply-lists' ) . '</strong><br>' . esc_html__( 'Published, validated and review-pending lists are available. Drafts can also be displayed. The source list is never changed and the copy is always created as a draft.', 'scolist-school-supply-lists' ) . '</div>';

        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" class="scolistssl-source-preview-form">';
        echo '<input type="hidden" name="page" value="scolistssl-duplicate-sheet">';
        echo '<label for="scolistssl-source-sheet"><strong>' . esc_html__( 'Source list', 'scolist-school-supply-lists' ) . '</strong></label>';
        echo '<select id="scolistssl-source-sheet" name="source"><option value="">' . esc_html__( 'Select a list', 'scolist-school-supply-lists' ) . '</option>';
        foreach ($sources as $source) {
            $option_label = $source['year'] . ' — ' . $source['class_label'] . ' — ' . $source['status_label'];
            echo '<option value="' . esc_attr((string) $source['id']) . '" ' . selected($selected_source, $source['id'], false) . '>' . esc_html($option_label) . '</option>';
        }
        echo '</select>';
        echo '<label class="scolistssl-confirm-line"><input type="checkbox" name="show_drafts" value="1" ' . checked($show_drafts, true, false) . '> ' . esc_html__( 'Also show drafts', 'scolist-school-supply-lists' ) . '</label>';
        echo '<input type="hidden" name="target_class" value="' . esc_attr($selected_target) . '">';
        echo '<input type="hidden" name="target_year" value="' . esc_attr($selected_year) . '">';
        echo '<p><button type="submit" class="button">' . esc_html__( 'Refresh / preview', 'scolist-school-supply-lists' ) . '</button></p>';
        echo '<p class="description">' . esc_html__( 'The list refreshes automatically when drafts are shown or hidden.', 'scolist-school-supply-lists' ) . '</p>';
        echo '</form>';

        if (empty($sources)) {
            echo '<p>' . esc_html__( 'No list is currently available as a template.', 'scolist-school-supply-lists' ) . '</p></div></div>';
            return;
        }

        if (!empty($selected_source_data)) {
            $preview = $selected_source_data;
            echo '<section class="scolistssl-source-preview">';
            echo '<div class="scolistssl-source-preview-heading"><div><h2>' . esc_html($preview['class_label']) . '</h2><p>';
            printf(
                /* translators: 1: school year, 2: last updated date and time. */
                esc_html__( 'Year %1$s · Last updated: %2$s', 'scolist-school-supply-lists' ),
                esc_html($preview['year']),
                esc_html($preview['modified'])
            );
            echo '</p></div>' . wp_kses_post($this->status_badge($preview['status'])) . '</div>';

            if ($preview['status'] === 'review') {
                echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Warning:', 'scolist-school-supply-lists' ) . '</strong> ' . esc_html__( 'This list still needs review. Check its content carefully after duplication.', 'scolist-school-supply-lists' ) . '</p></div>';
            } elseif ($preview['status'] === 'validated') {
                echo '<div class="notice notice-info inline"><p>' . esc_html__( 'This list is validated but has not yet been published.', 'scolist-school-supply-lists' ) . '</p></div>';
            } elseif ($preview['status'] === 'draft') {
                echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Warning:', 'scolist-school-supply-lists' ) . '</strong> ' . esc_html__( 'This list is a draft. Its content may be incomplete or provisional.', 'scolist-school-supply-lists' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-success inline"><p>' . esc_html__( 'This list is currently published.', 'scolist-school-supply-lists' ) . '</p></div>';
            }

            if (trim($preview['intro']) !== '') {
                echo '<div class="scolistssl-preview-section"><h3>' . esc_html__( 'Introduction', 'scolist-school-supply-lists' ) . '</h3><p>' . nl2br(esc_html($preview['intro'])) . '</p></div>';
            }

            $common_lines = preg_split('/\R/u', (string) $preview['common']);
            $common_lines = array_values(array_filter(array_map('trim', is_array($common_lines) ? $common_lines : []), static fn(string $line): bool => $line !== ''));
            if (!empty($common_lines)) {
                echo '<div class="scolistssl-preview-section"><h3>' . esc_html__( 'Common supplies', 'scolist-school-supply-lists' ) . '</h3><ul class="scolistssl-preview-common">';
                foreach ($common_lines as $line) {
                    echo '<li>' . esc_html($line) . '</li>';
                }
                echo '</ul></div>';
            }

            $type_labels = [
                'obligatoire' => __( 'Required', 'scolist-school-supply-lists' ),
                'conseille' => __( 'Recommended', 'scolist-school-supply-lists' ),
                'fourni' => __( 'Provided', 'scolist-school-supply-lists' ),
                'differer' => __( 'Buy later', 'scolist-school-supply-lists' ),
            ];
            if (!empty($preview['data'])) {
                echo '<div class="scolistssl-preview-section"><h3>' . esc_html__( 'Subjects', 'scolist-school-supply-lists' ) . '</h3><div class="scolistssl-preview-disciplines">';
                foreach ($preview['data'] as $discipline) {
                    $items = is_array($discipline['items'] ?? null) ? $discipline['items'] : [];
                    $item_count = count($items);
                    echo '<details class="scolistssl-preview-discipline"><summary><strong>' . esc_html((string) ($discipline['name'] ?? __( 'Subject', 'scolist-school-supply-lists' ))) . '</strong><span>';
                    printf(
                        /* translators: %s: number of supply items. */
                        esc_html(_n( '%s supply item', '%s supply items', $item_count, 'scolist-school-supply-lists' )),
                        esc_html(number_format_i18n($item_count))
                    );
                    echo '</span></summary>';
                    if (empty($items)) {
                        echo '<p>' . esc_html__( 'No supplies entered.', 'scolist-school-supply-lists' ) . '</p>';
                    } else {
                        echo '<div class="scolistssl-preview-table-wrap"><table class="widefat striped"><thead><tr>';
                        echo '<th>' . esc_html__( 'Qty', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Supply', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Details', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Status', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Reference', 'scolist-school-supply-lists' ) . '</th>';
                        echo '</tr></thead><tbody>';
                        foreach ($items as $item) {
                            $type = (string) ($item['type'] ?? 'obligatoire');
                            echo '<tr><td>' . esc_html((string) ($item['quantity'] ?? '')) . '</td><td><strong>' . esc_html((string) ($item['designation'] ?? '')) . '</strong></td><td>' . esc_html((string) ($item['details'] ?? '')) . '</td><td>' . esc_html($type_labels[$type] ?? __( 'Required', 'scolist-school-supply-lists' )) . '</td><td>' . esc_html((string) ($item['reference'] ?? '')) . '</td></tr>';
                        }
                        echo '</tbody></table></div>';
                    }
                    echo '</details>';
                }
                echo '</div></div>';
            }

            if (trim(wp_strip_all_tags($preview['notes'])) !== '') {
                echo '<div class="scolistssl-preview-section"><h3>' . esc_html__( 'Additional information', 'scolist-school-supply-lists' ) . '</h3><div class="scolistssl-preview-notes">' . wp_kses_post(wpautop($preview['notes'])) . '</div></div>';
            }

            echo '</section><hr class="scolistssl-preview-separator">';
            echo '<h2>' . esc_html__( 'Create the copy', 'scolist-school-supply-lists' ) . '</h2>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('scolistssl_duplicate_sheet', 'scolistssl_nonce');
            echo '<input type="hidden" name="action" value="scolistssl_duplicate_sheet"><input type="hidden" name="source_sheet" value="' . esc_attr((string) $selected_source) . '"><input type="hidden" name="show_drafts" value="' . ($show_drafts ? '1' : '0') . '">';

            echo '<label for="scolistssl-target-class"><strong>' . esc_html__( 'Target class', 'scolist-school-supply-lists' ) . '</strong></label>';
            echo '<select id="scolistssl-target-class" name="target_class" required><option value="">' . esc_html__( 'Select a class', 'scolist-school-supply-lists' ) . '</option>';
            foreach ($allowed_classes as $class_slug) {
                echo '<option value="' . esc_attr($class_slug) . '" ' . selected($selected_target, $class_slug, false) . '>' . esc_html($class_map[$class_slug]['label'] ?? $class_slug) . '</option>';
            }
            echo '</select>';

            echo '<label for="scolistssl-target-year"><strong>' . esc_html__( 'School year for the copy', 'scolist-school-supply-lists' ) . '</strong></label>';
            echo '<input id="scolistssl-target-year" type="text" name="target_year" value="' . esc_attr($selected_year) . '" pattern="[0-9]{4}-[0-9]{4}" placeholder="2026-2027" required>';
            echo '<input id="scolistssl-target-token" type="hidden" name="target_token" value=""><div id="scolistssl-target-status-box" class="scolistssl-target-status-box" hidden></div>';

            echo '<label class="scolistssl-confirm-line"><input id="scolistssl-confirm-replace" type="checkbox" name="confirm_replace" value="1"> ' . esc_html__( 'I confirm that the target list working content may be replaced.', 'scolist-school-supply-lists' ) . '</label>';
            echo '<label id="scolistssl-confirm-published-line" class="scolistssl-confirm-line scolistssl-confirm-published" hidden><input id="scolistssl-confirm-published" type="checkbox" name="confirm_published_replace" value="1"> ' . esc_html__( 'I understand that this list is currently published and confirm its replacement.', 'scolist-school-supply-lists' ) . '</label>';
            echo '<p class="description">' . esc_html__( 'An empty starter list can be replaced without confirmation. When the target list is published, its public version remains visible until the new copy is published.', 'scolist-school-supply-lists' ) . '</p>';
            echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Duplicate this list', 'scolist-school-supply-lists' ) . '</button></p></form>';
        } else {
            echo '<p class="description">' . esc_html__( 'Select a list, then preview it before duplicating its content.', 'scolist-school-supply-lists' ) . '</p>';
        }

        echo '</div></div>';
    }

    public function duplicate_sheet(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        check_admin_referer('scolistssl_duplicate_sheet', 'scolistssl_nonce');

        $source_id = isset($_POST['source_sheet']) ? absint($_POST['source_sheet']) : 0;
        $target_class = isset($_POST['target_class']) ? sanitize_key(wp_unslash($_POST['target_class'])) : '';
        $target_year = isset($_POST['target_year']) ? sanitize_text_field(wp_unslash($_POST['target_year'])) : '';
        $confirm_replace = !empty($_POST['confirm_replace']);
        $confirm_published_replace = !empty($_POST['confirm_published_replace']);
        $target_token = isset($_POST['target_token']) ? sanitize_text_field(wp_unslash($_POST['target_token'])) : '';
        $show_drafts = !empty($_POST['show_drafts']);

        $redirect_args = [
            'page' => 'scolistssl-duplicate-sheet',
            'source' => $source_id,
            'target_class' => $target_class,
            'target_year' => $target_year,
        ];
        if ($show_drafts) {
            $redirect_args['show_drafts'] = '1';
        }

        if (!$source_id || !$this->current_user_can_edit_class($target_class) || !preg_match('/^\d{4}-\d{4}$/', $target_year)) {
            $redirect_args['scolistssl_notice'] = 'duplicate_invalid';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        $source_post = get_post($source_id);
        if (!$source_post || $source_post->post_type !== self::CPT) {
            $redirect_args['scolistssl_notice'] = 'duplicate_invalid';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        $source_status = (string) get_post_meta($source_id, self::META_STATUS, true);
        if (!in_array($source_status, ['draft', 'review', 'validated', 'published'], true)) {
            $source_status = 'draft';
        }
        $source_data = [
            'class' => sanitize_key((string) get_post_meta($source_id, self::META_CLASS, true)),
            'year' => sanitize_text_field((string) get_post_meta($source_id, self::META_YEAR, true)),
            'intro' => (string) get_post_meta($source_id, self::META_INTRO, true),
            'common' => (string) get_post_meta($source_id, self::META_COMMON, true),
            'notes' => (string) get_post_meta($source_id, self::META_NOTES, true),
            'data' => $this->decode_data((string) get_post_meta($source_id, self::META_DATA, true)),
            'status' => $source_status,
        ];
        if ($source_data['class'] === '' || $source_data['year'] === '') {
            $redirect_args['scolistssl_notice'] = 'duplicate_source_unpublished';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        if ($source_data['class'] === $target_class && $source_data['year'] === $target_year) {
            $redirect_args['scolistssl_notice'] = 'duplicate_same';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        $class_map = $this->class_map();
        if (!isset($class_map[$target_class])) {
            $redirect_args['scolistssl_notice'] = 'duplicate_invalid';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        $target_id = $this->find_sheet_id($target_class, $target_year);
        if ($target_id) {
            $is_default_model = get_post_meta($target_id, self::META_DEFAULT_MODEL, true) === '1';
            $current_token = $this->duplicate_target_token($target_id);
            if ($target_token === '' || !hash_equals($current_token, $target_token)) {
                $redirect_args['scolistssl_notice'] = 'duplicate_target_changed';
                wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
                exit;
            }
            if (!$is_default_model && !$confirm_replace) {
                $redirect_args['scolistssl_notice'] = 'duplicate_target_exists';
                wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
                exit;
            }
            $target_status = (string) get_post_meta($target_id, self::META_STATUS, true);
            if ($target_status === 'published' && !$confirm_published_replace) {
                $redirect_args['scolistssl_notice'] = 'duplicate_published_confirm';
                wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
                exit;
            }
        } elseif ($target_token !== '') {
            $redirect_args['scolistssl_notice'] = 'duplicate_target_changed';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        } else {
            $target_id = wp_insert_post([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'post_title' => $class_map[$target_class]['label'] . ' – ' . $target_year,
            ]);
            if (!$target_id || is_wp_error($target_id)) {
                $redirect_args['scolistssl_notice'] = 'duplicate_invalid';
                wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
                exit;
            }
        }

        wp_update_post([
            'ID' => $target_id,
            'post_title' => $class_map[$target_class]['label'] . ' – ' . $target_year,
        ]);
        update_post_meta($target_id, self::META_CLASS, $target_class);
        update_post_meta($target_id, self::META_YEAR, $target_year);
        update_post_meta($target_id, self::META_STATUS, 'draft');
        update_post_meta($target_id, self::META_INTRO, $source_data['intro']);
        update_post_meta($target_id, self::META_COMMON, $source_data['common']);
        update_post_meta($target_id, self::META_NOTES, $source_data['notes']);
        update_post_meta($target_id, self::META_DATA, wp_slash(wp_json_encode($source_data['data'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($target_id, self::META_UPDATED_BY, get_current_user_id());
        delete_post_meta($target_id, self::META_DEFAULT_MODEL);

        wp_safe_redirect(admin_url('admin.php?page=scolistssl-edit&sheet=' . $target_id . '&scolistssl_notice=sheet_duplicated'));
        exit;
    }

    public function render_duplicate_page(): void {
        if (!$this->current_user_is_secretariat()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        $settings = $this->settings();
        echo '<div class="wrap scolistssl-admin-wrap"><h1>' . esc_html__( 'Prepare a new school year', 'scolist-school-supply-lists' ) . '</h1>';
        echo '<div class="scolistssl-card scolistssl-narrow-card"><p>' . esc_html__( 'This operation duplicates all lists from the source school year to the target school year. New lists are created as drafts and retain all supplies.', 'scolist-school-supply-lists' ) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scolistssl_duplicate_year', 'scolistssl_nonce');
        echo '<input type="hidden" name="action" value="scolistssl_duplicate_year">';
        echo '<label for="scolistssl-source-year">' . esc_html__( 'Source school year', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-source-year" type="text" name="source_year" value="' . esc_attr($settings['current_year']) . '" pattern="[0-9]{4}-[0-9]{4}" required>';
        echo '<label for="scolistssl-target-year">' . esc_html__( 'New school year', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-target-year" type="text" name="target_year" value="" placeholder="2027-2028" pattern="[0-9]{4}-[0-9]{4}" required>';
        echo '<p><button class="button button-primary">' . esc_html__( 'Duplicate lists', 'scolist-school-supply-lists' ) . '</button></p></form></div></div>';
    }

    public function duplicate_year(): void {
        if (!$this->current_user_is_secretariat()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        check_admin_referer('scolistssl_duplicate_year', 'scolistssl_nonce');
        $source = isset($_POST['source_year']) ? sanitize_text_field(wp_unslash($_POST['source_year'])) : '';
        $target = isset($_POST['target_year']) ? sanitize_text_field(wp_unslash($_POST['target_year'])) : '';
        if (!preg_match('/^\d{4}-\d{4}$/', $source) || !preg_match('/^\d{4}-\d{4}$/', $target) || $source === $target) {
            wp_die(esc_html__( 'Invalid school years.', 'scolist-school-supply-lists' ));
        }

        $query = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'any',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- School year is intentionally stored as metadata for this internal post type.
            'meta_key' => self::META_YEAR,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The query is limited to the plugin's internal school-list records.
            'meta_value' => $source,
        ]);
        $count = 0;
        foreach ($query->posts as $post) {
            $class_slug = (string) get_post_meta($post->ID, self::META_CLASS, true);
            if ($this->find_sheet_id($class_slug, $target)) {
                continue;
            }
            $new_id = wp_insert_post([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'post_title' => preg_replace('/\d{4}-\d{4}$/', $target, $post->post_title),
            ]);
            if (!$new_id || is_wp_error($new_id)) {
                continue;
            }
            foreach ([self::META_CLASS, self::META_INTRO, self::META_COMMON, self::META_NOTES, self::META_DATA] as $meta_key) {
                $meta_value = get_post_meta($post->ID, $meta_key, true);
                if ($meta_key === self::META_DATA) {
                    $meta_value = wp_slash((string) $meta_value);
                }
                update_post_meta($new_id, $meta_key, $meta_value);
            }
            update_post_meta($new_id, self::META_YEAR, $target);
            update_post_meta($new_id, self::META_STATUS, 'draft');
            update_post_meta($new_id, self::META_UPDATED_BY, get_current_user_id());
            $count++;
        }

        $settings = $this->settings();
        $settings['current_year'] = $target;
        update_option(self::OPT_SETTINGS, $settings, false);
        $count += $this->create_missing_default_sheets($target);

        wp_safe_redirect(admin_url('admin.php?page=scolistssl-sheets&scolistssl_notice=' . ($count ? 'duplicated' : 'duplicate_none')));
        exit;
    }


    public function render_import_xml_page(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }

        $this->admin_notice();
        $allowed_classes = $this->current_user_classes();
        $class_map = $this->class_map();
        $template_url = plugin_dir_url(__FILE__) . 'examples/modele-fiche-fournitures.xml';

        echo '<div class="wrap scolistssl-admin-wrap">';
        echo '<div class="scolistssl-admin-header"><div><h1>' . esc_html__( 'Import an XML list', 'scolist-school-supply-lists' ) . '</h1><p>' . esc_html__( 'Add or update list content without updating the plugin.', 'scolist-school-supply-lists' ) . '</p></div></div>';

        echo '<div class="scolistssl-card scolistssl-narrow-card"><h2>' . esc_html__( 'Choose a file', 'scolist-school-supply-lists' ) . '</h2>';
        echo '<p>' . esc_html__( 'The XML file must specify the class identifier and school year. You can only import classes assigned to you.', 'scolist-school-supply-lists' ) . '</p><ul class="ul-disc">';
        echo '<li>' . esc_html__( 'An existing list keeps its current status.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'If it is published, the public version and PDF are updated immediately.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'A new list is created as a draft.', 'scolist-school-supply-lists' ) . '</li></ul>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
        wp_nonce_field('scolistssl_import_xml', 'scolistssl_nonce');
        echo '<input type="hidden" name="action" value="scolistssl_import_xml">';
        echo '<label for="scolistssl-xml-file"><strong>' . esc_html__( 'XML file', 'scolist-school-supply-lists' ) . '</strong></label>';
        echo '<input id="scolistssl-xml-file" type="file" name="xml_file" accept=".xml,text/xml,application/xml" required>';
        echo '<p class="description">' . esc_html__( 'Maximum size: 2 MB.', 'scolist-school-supply-lists' ) . '</p>';
        echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Import list', 'scolist-school-supply-lists' ) . '</button></p></form></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Reference files', 'scolist-school-supply-lists' ) . '</h2>';
        echo '<p><a class="button" href="' . esc_url($template_url) . '" download>' . esc_html__( 'Download a blank XML template', 'scolist-school-supply-lists' ) . '</a></p>';
        echo '<p><strong>' . esc_html__( 'Classes available to your account:', 'scolist-school-supply-lists' ) . '</strong></p><ul class="ul-disc">';
        foreach ($allowed_classes as $class_slug) {
            echo '<li><code>' . esc_html($class_slug) . '</code> — ' . esc_html($class_map[$class_slug]['label'] ?? $class_slug) . '</li>';
        }
        echo '</ul></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Expected format', 'scolist-school-supply-lists' ) . '</h2>';
        echo '<p>' . esc_html__( 'Each item can contain a quantity, designation, details, status and reference. Accepted status values are:', 'scolist-school-supply-lists' ) . ' <code>obligatoire</code>, <code>conseille</code>, <code>fourni</code> ' . esc_html__( 'and', 'scolist-school-supply-lists' ) . ' <code>differer</code>.</p>';
        $xml_example = sprintf(
            '<fiche_fournitures version="1.0">
  <classe slug="example_class" />
  <annee>2026-2027</annee>
  <fournitures_communes>
    <fourniture>%1$s</fourniture>
  </fournitures_communes>
  <disciplines>
    <discipline nom="%2$s">
      <article>
        <quantite>1</quantite>
        <designation>%3$s</designation>
        <precisions />
        <statut>obligatoire</statut>
        <reference />
      </article>
    </discipline>
  </disciplines>
</fiche_fournitures>',
            __( '1 planner', 'scolist-school-supply-lists' ),
            __( 'Language arts', 'scolist-school-supply-lists' ),
            __( 'Binder', 'scolist-school-supply-lists' )
        );
        echo '<pre class="scolistssl-xml-example">' . esc_html($xml_example) . '</pre>';
        echo '</div></div>';
    }

    public function import_xml(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        check_admin_referer('scolistssl_import_xml', 'scolistssl_nonce');

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Uploaded-file metadata is validated field-by-field below before the temporary file is read.
        if (empty($_FILES['xml_file']) || !is_array($_FILES['xml_file'])) {
            $this->set_xml_notice('error', __( 'No XML file was provided.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $file = $_FILES['xml_file'];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            $this->set_xml_notice('error', __( 'The XML upload failed.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if ($size <= 0 || $size > self::XML_MAX_FILE_SIZE) {
            $this->set_xml_notice('error', __( 'The XML file is empty or exceeds the 2 MB size limit.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $filename = isset($file['name']) ? sanitize_file_name((string) $file['name']) : '';
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'xml') {
            $this->set_xml_notice('error', __( 'The file must use the .xml extension.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $tmp_name = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
        if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
            $this->set_xml_notice('error', __( 'The uploaded file could not be found.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $parsed = $this->parse_xml_sheet($tmp_name);
        if (is_wp_error($parsed)) {
            $this->set_xml_notice('error', $parsed->get_error_message());
            $this->redirect_xml_import();
        }

        $class_slug = $parsed['class'];
        $year = $parsed['year'];
        if (!$this->current_user_can_edit_class($class_slug)) {
            $this->set_xml_notice('error', __( 'You are not allowed to edit the class specified in the XML file.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $class_map = $this->class_map();
        if (!isset($class_map[$class_slug])) {
            $this->set_xml_notice('error', __( 'The class identifier specified in the XML file does not exist in the settings.', 'scolist-school-supply-lists' ));
            $this->redirect_xml_import();
        }

        $post_id = $this->find_sheet_id($class_slug, $year);
        $is_new = !$post_id;
        $status = 'draft';
        if ($post_id) {
            $status = (string) get_post_meta($post_id, self::META_STATUS, true);
            if (!in_array($status, ['draft', 'review', 'validated', 'published'], true)) {
                $status = 'draft';
            }
        } else {
            $post_id = wp_insert_post([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'post_title' => $class_map[$class_slug]['label'] . ' – ' . $year,
            ]);
            if (!$post_id || is_wp_error($post_id)) {
                $this->set_xml_notice('error', __( 'The list could not be created from the XML file.', 'scolist-school-supply-lists' ));
                $this->redirect_xml_import();
            }
        }

        update_post_meta($post_id, self::META_CLASS, $class_slug);
        update_post_meta($post_id, self::META_YEAR, $year);
        update_post_meta($post_id, self::META_STATUS, $status);
        update_post_meta($post_id, self::META_INTRO, $parsed['intro']);
        update_post_meta($post_id, self::META_COMMON, $parsed['common']);
        update_post_meta($post_id, self::META_NOTES, $parsed['notes']);
        update_post_meta($post_id, self::META_DATA, wp_slash(wp_json_encode($parsed['data'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($post_id, self::META_UPDATED_BY, get_current_user_id());
        delete_post_meta($post_id, self::META_DEFAULT_MODEL);
        delete_post_meta($post_id, '_scolistssl_model_revision');
        wp_update_post([
            'ID' => $post_id,
            'post_title' => $class_map[$class_slug]['label'] . ' – ' . $year,
        ]);

        if ($status === 'published') {
            $snapshot = [
                'class' => $class_slug,
                'year' => $year,
                'intro' => $parsed['intro'],
                'common' => $parsed['common'],
                'notes' => $parsed['notes'],
                'data' => $parsed['data'],
                'published_at' => current_time('mysql'),
            ];
            update_post_meta($post_id, self::META_SNAPSHOT, wp_slash(wp_json_encode($snapshot, JSON_UNESCAPED_UNICODE)));
        } else {
            // Importing a non-published workflow state must also remove public access.
            delete_post_meta($post_id, self::META_SNAPSHOT);
        }

        $status_labels = [
            'draft' => __( 'Draft', 'scolist-school-supply-lists' ),
            'review' => __( 'Needs review', 'scolist-school-supply-lists' ),
            'validated' => __( 'Validated', 'scolist-school-supply-lists' ),
            'published' => __( 'Published', 'scolist-school-supply-lists' ),
        ];
        $message = sprintf(
            $is_new
                ? /* translators: 1: class label, 2: school year, 3: workflow status. */ __( 'The list was created for %1$s (%2$s). Preserved status: %3$s.', 'scolist-school-supply-lists' )
                : /* translators: 1: class label, 2: school year, 3: workflow status. */ __( 'The list was updated for %1$s (%2$s). Preserved status: %3$s.', 'scolist-school-supply-lists' ),
            $class_map[$class_slug]['label'],
            $year,
            $status_labels[$status] ?? __( 'Draft', 'scolist-school-supply-lists' )
        );
        $this->set_xml_notice('success', $message);
        $this->redirect_xml_import();
    }

    private function parse_xml_sheet(string $path) {
        $content = file_get_contents($path);
        if ($content === false || trim($content) === '') {
            return new WP_Error('scolistssl_xml_empty', __( 'The XML file is empty or unreadable.', 'scolist-school-supply-lists' ));
        }
        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            return new WP_Error('scolistssl_xml_doctype', __( 'DOCTYPE and ENTITY declarations are not allowed.', 'scolist-school-supply-lists' ));
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!preg_match('~^\s*(?:<\?xml[^>]*>\s*)?<fiche_fournitures\b([^>]*)>(.*)</fiche_fournitures>\s*$~su', $content, $root_match)) {
            return new WP_Error('scolistssl_xml_root', __( 'The XML file must use fiche_fournitures as its root element.', 'scolist-school-supply-lists' ));
        }

        $version = sanitize_text_field($this->xml_attribute((string) $root_match[1], 'version'));
        if ($version !== self::XML_FORMAT_VERSION) {
            return new WP_Error(
                'scolistssl_xml_version',
                sprintf(
                    /* translators: %s: supported XML format version. */
                    __( 'The XML format version must be %s.', 'scolist-school-supply-lists' ),
                    self::XML_FORMAT_VERSION
                )
            );
        }

        $body = (string) $root_match[2];
        if (!preg_match('~<classe\b([^>]*)/?>~su', $body, $class_match)) {
            return new WP_Error('scolistssl_xml_class', __( 'The class identifier is missing from the XML file.', 'scolist-school-supply-lists' ));
        }
        $class_slug = sanitize_key($this->xml_attribute((string) $class_match[1], 'slug'));
        $year = sanitize_text_field($this->xml_text($body, 'annee'));
        if ($class_slug === '') {
            return new WP_Error('scolistssl_xml_class', __( 'The class identifier is missing from the XML file.', 'scolist-school-supply-lists' ));
        }
        if (!preg_match('/^\d{4}-\d{4}$/', $year)) {
            return new WP_Error('scolistssl_xml_year', __( 'The school year in the XML file must use the 2026-2027 format.', 'scolist-school-supply-lists' ));
        }

        $intro = wp_kses_post($this->xml_text($body, 'introduction'));
        $notes = wp_kses_post($this->xml_text($body, 'informations_complementaires'));

        $common_lines = [];
        $common_section = $this->xml_inner($body, 'fournitures_communes');
        if ($common_section !== '') {
            preg_match_all('~<fourniture\b[^>]*>(.*?)</fourniture>~su', $common_section, $common_matches);
            foreach (($common_matches[1] ?? []) as $raw_common) {
                $line = sanitize_text_field($this->xml_decode((string) $raw_common));
                if ($line !== '') {
                    $common_lines[] = $line;
                }
                if (count($common_lines) >= 250) {
                    break;
                }
            }
        }

        $data = [];
        $item_count = 0;
        $disciplines_section = $this->xml_inner($body, 'disciplines');
        if ($disciplines_section !== '') {
            preg_match_all('~<discipline\b([^>]*)>(.*?)</discipline>~su', $disciplines_section, $discipline_matches, PREG_SET_ORDER);
            foreach ($discipline_matches as $discipline_match) {
                if (count($data) >= 100 || $item_count >= 1000) {
                    break;
                }
                $name = sanitize_text_field($this->xml_attribute((string) $discipline_match[1], 'nom'));
                if ($name === '') {
                    continue;
                }
                $items = [];
                preg_match_all('~<article\b[^>]*>(.*?)</article>~su', (string) $discipline_match[2], $article_matches);
                foreach (($article_matches[1] ?? []) as $article_body) {
                    if ($item_count >= 1000) {
                        break;
                    }
                    $designation = sanitize_text_field($this->xml_text((string) $article_body, 'designation'));
                    if ($designation === '') {
                        continue;
                    }
                    $items[] = [
                        'quantity' => sanitize_text_field($this->xml_text((string) $article_body, 'quantite')),
                        'designation' => $designation,
                        'details' => sanitize_text_field($this->xml_text((string) $article_body, 'precisions')),
                        'type' => $this->normalize_xml_item_type($this->xml_text((string) $article_body, 'statut')),
                        'reference' => sanitize_text_field($this->xml_text((string) $article_body, 'reference')),
                    ];
                    $item_count++;
                }
                $data[] = ['name' => $name, 'items' => $items];
            }
        }

        if (empty($data)) {
            return new WP_Error('scolistssl_xml_disciplines', __( 'The XML file does not contain any valid subject.', 'scolist-school-supply-lists' ));
        }

        return [
            'class' => $class_slug,
            'year' => $year,
            'intro' => $intro,
            'common' => implode("\n", $common_lines),
            'notes' => $notes,
            'data' => $data,
        ];
    }

    private function xml_inner(string $xml, string $tag): string {
        $quoted_tag = preg_quote($tag, '~');
        if (preg_match('~<' . $quoted_tag . '\b[^>]*>(.*?)</' . $quoted_tag . '>~su', $xml, $match)) {
            return (string) $match[1];
        }
        return '';
    }

    private function xml_text(string $xml, string $tag): string {
        $quoted_tag = preg_quote($tag, '~');
        if (preg_match('~<' . $quoted_tag . '\b[^>]*>(.*?)</' . $quoted_tag . '>~su', $xml, $match)) {
            return trim($this->xml_decode((string) $match[1]));
        }
        if (preg_match('~<' . $quoted_tag . '\b[^>]*/>~su', $xml)) {
            return '';
        }
        return '';
    }

    private function xml_attribute(string $attributes, string $name): string {
        $quoted_name = preg_quote($name, '~');
        if (preg_match('~\b' . $quoted_name . '\s*=\s*(["\'])(.*?)\1~su', $attributes, $match)) {
            return trim($this->xml_decode((string) $match[2]));
        }
        return '';
    }

    private function xml_decode(string $value): string {
        $value = trim($value);
        if (preg_match('~^<!\[CDATA\[(.*)\]\]>$~su', $value, $match)) {
            $value = (string) $match[1];
        }
        return html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function normalize_xml_item_type(string $type): string {
        $type = sanitize_key(remove_accents(trim($type)));
        $aliases = [
            'obligatoire' => 'obligatoire',
            'conseille' => 'conseille',
            'conseillee' => 'conseille',
            'fourni' => 'fourni',
            'fournie' => 'fourni',
            'differer' => 'differer',
            'differe' => 'differer',
            'achat_a_differer' => 'differer',
        ];
        return $aliases[$type] ?? 'obligatoire';
    }

    private function set_xml_notice(string $type, string $message): void {
        set_transient(
            'scolistssl_xml_notice_' . get_current_user_id(),
            ['type' => $type, 'message' => $message],
            120
        );
    }

    private function redirect_xml_import(): void {
        wp_safe_redirect(admin_url('admin.php?page=scolistssl-import-xml'));
        exit;
    }


    public function render_help_page(): void {
        if (!$this->current_user_can_access_plugin()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }

        $settings = $this->settings();
        $example_class = '';
        if (!empty($settings['classes'][0]['slug'])) {
            $example_class = (string) $settings['classes'][0]['slug'];
        }
        if ($example_class === '') {
            $example_class = '2nde';
        }

        echo '<div class="wrap scolistssl-admin-wrap">';
        echo '<div class="scolistssl-admin-header"><div><h1>' . esc_html__( 'Help and getting started', 'scolist-school-supply-lists' ) . '</h1><p>' . esc_html__( 'Configure the plugin, publish lists and display them on your site.', 'scolist-school-supply-lists' ) . '</p></div></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( '1. Configure the school', 'scolist-school-supply-lists' ) . '</h2><p>' . esc_html__( 'A school manager prepares the school year, configures classes and assigns coordinators.', 'scolist-school-supply-lists' ) . '</p>';
        if ($this->current_user_is_secretariat()) {
            echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=scolistssl-settings')) . '">' . esc_html__( 'Open settings', 'scolist-school-supply-lists' ) . '</a></p>';
        } else {
            echo '<p class="description">' . esc_html__( 'General settings are restricted to administrators and designated school managers.', 'scolist-school-supply-lists' ) . '</p>';
        }
        echo '</div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( '2. Display lists on a WordPress page', 'scolist-school-supply-lists' ) . '</h2><ol>';
        echo '<li>' . esc_html__( 'Open Pages → Add New.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'Give the page a title, for example “School supplies”.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'Add the Gutenberg Shortcode block or the Shortcode widget in Elementor.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'Paste the following code, then publish the page:', 'scolist-school-supply-lists' ) . '</li></ol>';
        echo '<p><code class="scolistssl-help-shortcode">[scolist_school_supply_lists]</code></p>';
        echo '<p>' . esc_html__( 'This shortcode automatically displays all published lists for the active school year.', 'scolist-school-supply-lists' ) . '</p>';
        echo '<p><strong>' . esc_html__( 'To display a single class:', 'scolist-school-supply-lists' ) . '</strong></p>';
        echo '<p><code class="scolistssl-help-shortcode">[scolist_school_supply_list class="' . esc_attr($example_class) . '"]</code></p>';
        echo '<p class="description">' . esc_html__( 'The class value is the class identifier defined in settings.', 'scolist-school-supply-lists' ) . '</p></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( '3. Other available shortcodes', 'scolist-school-supply-lists' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Use', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Shortcode', 'scolist-school-supply-lists' ) . '</th></tr></thead><tbody>';
        echo '<tr><td>' . esc_html__( 'All lists for the active school year', 'scolist-school-supply-lists' ) . '</td><td><code>[scolist_school_supply_lists]</code></td></tr>';
        echo '<tr><td>' . esc_html__( 'All lists for a specific school year', 'scolist-school-supply-lists' ) . '</td><td><code>[scolist_school_supply_lists year="2026-2027"]</code></td></tr>';
        echo '<tr><td>' . esc_html__( 'One class for the active school year', 'scolist-school-supply-lists' ) . '</td><td><code>[scolist_school_supply_list class="' . esc_html($example_class) . '"]</code></td></tr>';
        echo '<tr><td>' . esc_html__( 'One class and a specific school year', 'scolist-school-supply-lists' ) . '</td><td><code>[scolist_school_supply_list class="' . esc_html($example_class) . '" year="2026-2027"]</code></td></tr>';
        echo '</tbody></table></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( '4. List workflow', 'scolist-school-supply-lists' ) . '</h2><p><strong>' . esc_html__( 'Draft → Needs review → Validated → Published', 'scolist-school-supply-lists' ) . '</strong></p><p>' . esc_html__( 'A list appears on the public page only after publication. Coordinators can edit and publish lists for their assigned classes.', 'scolist-school-supply-lists' ) . '</p></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( '5. Useful features', 'scolist-school-supply-lists' ) . '</h2><ul>';
        echo '<li><strong>' . esc_html__( 'Duplicate a list', 'scolist-school-supply-lists' ) . '</strong>: ' . esc_html__( 'Reuse a similar class or school year without changing the source list.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Import an XML list', 'scolist-school-supply-lists' ) . '</strong>: ' . esc_html__( 'Add or update a list without updating the plugin.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Print / PDF', 'scolist-school-supply-lists' ) . '</strong>: ' . esc_html__( 'Available from every published list.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Prepare a school year', 'scolist-school-supply-lists' ) . '</strong>: ' . esc_html__( 'Managers can create lists for the next school year.', 'scolist-school-supply-lists' ) . '</li></ul></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'If the public page is empty', 'scolist-school-supply-lists' ) . '</h2><ul>';
        echo '<li>' . esc_html__( 'Check that at least one list has Published status.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'Check the active school year in settings.', 'scolist-school-supply-lists' ) . '</li>';
        echo '<li>' . esc_html__( 'Clear the site cache or reload the page with Ctrl + F5.', 'scolist-school-supply-lists' ) . '</li></ul></div>';
        echo '</div>';
    }

    public function render_settings_page(): void {
        if (!$this->current_user_is_secretariat()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        $this->admin_notice();
        $settings = $this->settings();
        $users = get_users(['orderby' => 'display_name', 'order' => 'ASC']);

        echo '<div class="wrap scolistssl-admin-wrap"><h1>' . esc_html__( 'School supply list settings', 'scolist-school-supply-lists' ) . '</h1>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scolistssl_save_settings', 'scolistssl_nonce');
        echo '<input type="hidden" name="action" value="scolistssl_save_settings">';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'General settings', 'scolist-school-supply-lists' ) . '</h2><div class="scolistssl-form-grid">';
        echo '<div><label for="scolistssl-establishment-name">' . esc_html__( 'School name', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-establishment-name" type="text" name="establishment_name" value="' . esc_attr($settings['establishment_name']) . '" required><p class="description">' . esc_html__( 'Used in the PDF footer.', 'scolist-school-supply-lists' ) . '</p></div>';
        echo '<div><label for="scolistssl-current-year">' . esc_html__( 'Active school year', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-current-year" type="text" name="current_year" value="' . esc_attr($settings['current_year']) . '" pattern="[0-9]{4}-[0-9]{4}" required></div>';
        echo '<div><label for="scolistssl-public-title">' . esc_html__( 'Public page title', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-public-title" type="text" name="public_title" value="' . esc_attr($settings['public_title']) . '" required></div>';
        echo '<div><label for="scolistssl-public-intro">' . esc_html__( 'Public introduction', 'scolist-school-supply-lists' ) . '</label><input id="scolistssl-public-intro" type="text" name="public_intro" value="' . esc_attr($settings['public_intro']) . '"><p class="description">' . esc_html__( 'The {annee} placeholder is replaced with the displayed school year.', 'scolist-school-supply-lists' ) . '</p></div>';
        echo '<div><label>' . esc_html__( 'School managers', 'scolist-school-supply-lists' ) . '</label><div class="scolistssl-user-selector" data-scolistssl-user-selector>';
        echo '<input type="search" class="scolistssl-user-search" placeholder="' . esc_attr__( 'Search users…', 'scolist-school-supply-lists' ) . '" aria-label="' . esc_attr__( 'Search school managers', 'scolist-school-supply-lists' ) . '">';
        echo '<div class="scolistssl-user-selector-toolbar"><button type="button" class="button-link scolistssl-select-all-users">' . esc_html__( 'Select all', 'scolist-school-supply-lists' ) . '</button><span aria-hidden="true">·</span><button type="button" class="button-link scolistssl-clear-users">' . esc_html__( 'Clear all', 'scolist-school-supply-lists' ) . '</button></div><div class="scolistssl-user-checklist">';
        foreach ($users as $user) {
            $selected = in_array((int) $user->ID, array_map('intval', $settings['secretariat_users']), true);
            $user_label = $user->display_name !== '' ? $user->display_name : $user->user_login;
            echo '<label class="scolistssl-user-option"><input type="checkbox" name="secretariat_users[]" value="' . esc_attr((string) $user->ID) . '" ' . checked($selected, true, false) . '><span><strong>' . esc_html($user_label) . '</strong><small>' . esc_html($user->user_login) . '</small></span></label>';
        }
        echo '</div><p class="description">' . esc_html__( 'Select the users allowed to manage and publish all school lists.', 'scolist-school-supply-lists' ) . '</p></div></div></div></div>';

        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Display lists on the site', 'scolist-school-supply-lists' ) . '</h2><p>' . esc_html__( 'Create a WordPress page, add a Shortcode block, then paste:', 'scolist-school-supply-lists' ) . '</p><p><code class="scolistssl-help-shortcode">[scolist_school_supply_lists]</code></p><p><a class="button" href="' . esc_url(admin_url('admin.php?page=scolistssl-help')) . '">' . esc_html__( 'View the full guide', 'scolist-school-supply-lists' ) . '</a></p></div>';
        echo '<div class="scolistssl-card"><h2>' . esc_html__( 'Uninstallation', 'scolist-school-supply-lists' ) . '</h2><label class="scolistssl-confirm-line"><input type="checkbox" name="delete_data_on_uninstall" value="1" ' . checked(!empty($settings['delete_data_on_uninstall']), true, false) . '> ' . esc_html__( 'Permanently delete lists and settings when the plugin is uninstalled.', 'scolist-school-supply-lists' ) . '</label><p class="description"><strong>' . esc_html__( 'Warning:', 'scolist-school-supply-lists' ) . '</strong> ' . esc_html__( 'This option only applies when the plugin is deleted from WordPress.', 'scolist-school-supply-lists' ) . '</p></div>';

        echo '<div class="scolistssl-card"><div class="scolistssl-card-title-row"><div><h2>' . esc_html__( 'Classes and coordinators', 'scolist-school-supply-lists' ) . '</h2><p>' . esc_html__( 'Edit class labels and groups, and assign multiple coordinators to each class.', 'scolist-school-supply-lists' ) . '</p></div><button type="button" class="button" id="scolistssl-add-class">' . esc_html__( 'Add a class', 'scolist-school-supply-lists' ) . '</button></div><div id="scolistssl-classes-settings">';
        foreach ($settings['classes'] as $index => $class) {
            $assigned = array_map('intval', (array) ($settings['assignments'][$class['slug']] ?? []));
            $assigned_names = [];
            foreach ($users as $user) {
                if (in_array((int) $user->ID, $assigned, true)) {
                    $assigned_names[] = $user->display_name !== '' ? $user->display_name : $user->user_login;
                }
            }
            $assigned_count = count($assigned_names);
            if ($assigned_count === 0) {
                $summary_text = __( 'No coordinator', 'scolist-school-supply-lists' );
            } else {
                $summary_text = sprintf(
                    /* translators: 1: number of coordinators, 2: coordinator names. */
                    _n( '%1$d coordinator selected: %2$s', '%1$d coordinators selected: %2$s', $assigned_count, 'scolist-school-supply-lists' ),
                    $assigned_count,
                    implode(', ', $assigned_names)
                );
            }

            echo '<div class="scolistssl-class-row">';
            echo '<input type="text" name="classes[' . esc_attr((string) $index) . '][slug]" value="' . esc_attr($class['slug']) . '" placeholder="' . esc_attr__( 'identifier', 'scolist-school-supply-lists' ) . '" required>';
            echo '<input type="text" name="classes[' . esc_attr((string) $index) . '][label]" value="' . esc_attr($class['label']) . '" placeholder="' . esc_attr__( 'Class name', 'scolist-school-supply-lists' ) . '" required>';
            echo '<input type="text" name="classes[' . esc_attr((string) $index) . '][group]" value="' . esc_attr($class['group']) . '" placeholder="' . esc_attr__( 'Group', 'scolist-school-supply-lists' ) . '" required>';
            echo '<details class="scolistssl-user-picker" data-scolistssl-user-selector><summary><span class="scolistssl-user-summary">' . esc_html($summary_text) . '</span></summary>';
            echo '<div class="scolistssl-user-picker-panel"><input type="search" class="scolistssl-user-search" placeholder="' . esc_attr__( 'Search users…', 'scolist-school-supply-lists' ) . '" aria-label="' . esc_attr__( 'Search coordinators', 'scolist-school-supply-lists' ) . '">';
            echo '<div class="scolistssl-user-selector-toolbar"><button type="button" class="button-link scolistssl-select-all-users">' . esc_html__( 'Select all', 'scolist-school-supply-lists' ) . '</button><span aria-hidden="true">·</span><button type="button" class="button-link scolistssl-clear-users">' . esc_html__( 'Clear all', 'scolist-school-supply-lists' ) . '</button></div><div class="scolistssl-user-checklist">';
            foreach ($users as $user) {
                $user_label = $user->display_name !== '' ? $user->display_name : $user->user_login;
                echo '<label class="scolistssl-user-option"><input type="checkbox" name="assignments_by_index[' . esc_attr((string) $index) . '][]" value="' . esc_attr((string) $user->ID) . '" data-user-label="' . esc_attr($user_label) . '" ' . checked(in_array((int) $user->ID, $assigned, true), true, false) . '><span><strong>' . esc_html($user_label) . '</strong><small>' . esc_html($user->user_login) . '</small></span></label>';
            }
            echo '</div></div></details><button type="button" class="button-link-delete scolistssl-remove-class">' . esc_html__( 'Delete', 'scolist-school-supply-lists' ) . '</button></div>';
        }
        echo '</div></div><p><button class="button button-primary button-hero">' . esc_html__( 'Save settings', 'scolist-school-supply-lists' ) . '</button></p></form></div>';
    }

    public function save_settings(): void {
        if (!$this->current_user_is_secretariat()) {
            wp_die(esc_html__( 'Access denied.', 'scolist-school-supply-lists' ));
        }
        check_admin_referer('scolistssl_save_settings', 'scolistssl_nonce');

        $current_year = isset($_POST['current_year']) ? sanitize_text_field(wp_unslash($_POST['current_year'])) : '';
        if (!preg_match('/^\d{4}-\d{4}$/', $current_year)) {
            wp_die(esc_html__( 'Invalid school year.', 'scolist-school-supply-lists' ));
        }
        $establishment_name = isset($_POST['establishment_name']) ? sanitize_text_field(wp_unslash($_POST['establishment_name'])) : '';
        $public_title = isset($_POST['public_title']) ? sanitize_text_field(wp_unslash($_POST['public_title'])) : '';
        $public_intro = isset($_POST['public_intro']) ? sanitize_text_field(wp_unslash($_POST['public_intro'])) : '';
        if ($establishment_name === '' || $public_title === '') {
            wp_die(esc_html__( 'The school name and public title are required.', 'scolist-school-supply-lists' ));
        }
        $secretariat_input = isset($_POST['secretariat_users']) && is_array($_POST['secretariat_users'])
            ? map_deep(wp_unslash($_POST['secretariat_users']), 'absint')
            : [];
        $secretariat = array_values(array_unique(array_map('absint', $secretariat_input)));
        $classes_input = isset($_POST['classes']) && is_array($_POST['classes'])
            ? map_deep(wp_unslash($_POST['classes']), 'sanitize_text_field')
            : [];
        $assignments_by_index = isset($_POST['assignments_by_index']) && is_array($_POST['assignments_by_index'])
            ? map_deep(wp_unslash($_POST['assignments_by_index']), 'absint')
            : [];

        $classes = [];
        $assignments = [];
        foreach ($classes_input as $index => $class) {
            $slug = sanitize_key($class['slug'] ?? '');
            $label = sanitize_text_field($class['label'] ?? '');
            $group = sanitize_text_field($class['group'] ?? '');
            if ($slug === '' || $label === '' || $group === '') {
                continue;
            }
            $classes[] = ['slug' => $slug, 'label' => $label, 'group' => $group];
            $assignments[$slug] = array_values(array_unique(array_map('absint', (array) ($assignments_by_index[$index] ?? []))));
        }
        update_option(self::OPT_SETTINGS, [
            'establishment_name' => $establishment_name,
            'public_title' => $public_title,
            'public_intro' => $public_intro,
            'current_year' => $current_year,
            'secretariat_users' => $secretariat,
            'delete_data_on_uninstall' => !empty($_POST['delete_data_on_uninstall']),
            'classes' => $classes,
            'assignments' => $assignments,
        ], false);
        $this->create_missing_default_sheets($current_year);
        wp_safe_redirect(admin_url('admin.php?page=scolistssl-settings&scolistssl_notice=settings_saved'));
        exit;
    }

    public function maybe_download_pdf(): void {
        $download = sanitize_key((string) get_query_var('scolistssl_pdf'));
        if ($download !== '1') {
            return;
        }

        $class_slug = sanitize_key((string) get_query_var('scolistssl_classe'));
        $year = sanitize_text_field((string) get_query_var('scolistssl_annee'));
        if ($class_slug === '' || !preg_match('/^\d{4}-\d{4}$/', $year)) {
            status_header(400);
            wp_die(esc_html__( 'The requested list is invalid.', 'scolist-school-supply-lists' ));
        }

        $sheet_id = $this->find_published_sheet_id($class_slug, $year);
        $snapshot = $sheet_id ? $this->get_snapshot($sheet_id) : [];
        if (!$snapshot) {
            status_header(404);
            wp_die(esc_html__( 'This list has not been published yet.', 'scolist-school-supply-lists' ));
        }

        $class_map = $this->class_map();
        $class_label = $class_map[$class_slug]['label'] ?? $class_slug;
        $updated_date = !empty($snapshot['published_at'])
            ? $this->format_public_date((string) $snapshot['published_at'])
            : '';

        require_once plugin_dir_path(__FILE__) . 'includes/class-scolistssl-pdf.php';
        $document = new SCOLISTSSL_PDF_Document($class_label, $year, $updated_date, (string) $this->settings()['establishment_name']);
        $pdf = $document->build($snapshot);

        $filename = sanitize_title('fournitures-' . $class_label . '-' . $year) . '.pdf';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        nocache_headers();
        status_header(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF response.
        echo $pdf;
        exit;
    }

    private function pdf_url(string $class_slug, string $year): string {
        return add_query_arg([
            'scolistssl_pdf' => '1',
            'scolistssl_classe' => $class_slug,
            'scolistssl_annee' => $year,
        ], home_url('/'));
    }

    public function shortcode_list(array $atts = []): string {
        wp_enqueue_style('scolistssl-public');
        wp_enqueue_script('scolistssl-public');
        $atts = shortcode_atts(['year' => '', 'annee' => ''], $atts, 'scolist_school_supply_lists');
        $year_attribute = $atts['year'] !== '' ? $atts['year'] : $atts['annee'];
        $year = $year_attribute !== '' ? sanitize_text_field($year_attribute) : $this->settings()['current_year'];
        $class_from_query = $this->query_public_class();
        if ($class_from_query !== '') {
            $query_year = $this->query_public_year();
            return $this->render_public_sheet($class_from_query, $query_year !== '' ? $query_year : $year, true);
        }

        $settings = $this->settings();
        $groups = [];
        foreach ($settings['classes'] as $class) {
            $sheet_id = $this->find_published_sheet_id($class['slug'], $year);
            if (!$sheet_id) {
                continue;
            }
            $snapshot = $this->get_snapshot($sheet_id);
            if (!$snapshot) {
                continue;
            }
            $groups[$class['group']][] = [
                'slug' => $class['slug'],
                'label' => $class['label'],
                'updated' => $snapshot['published_at'] ?? '',
            ];
        }

        $public_title = (string) ($settings['public_title'] ?? __( 'School supplies', 'scolist-school-supply-lists' ));
        $public_intro = str_replace('{annee}', $year, (string) ($settings['public_intro'] ?? ''));
        ob_start();
        echo '<section class="scolistssl-public-list"><div class="scolistssl-public-heading"><div><h2>' . esc_html($public_title) . '</h2>';
        if ($public_intro !== '') {
            echo '<p>' . esc_html($public_intro) . '</p>';
        }
        echo '</div></div>';
        if (!$groups) {
            echo '<div class="scolistssl-empty">' . esc_html__( 'No published list is available for this school year.', 'scolist-school-supply-lists' ) . '</div>';
        }
        foreach ($groups as $group => $classes) {
            echo '<div class="scolistssl-public-group"><h3>' . esc_html($group) . '</h3><div class="scolistssl-public-cards">';
            foreach ($classes as $class) {
                $url = add_query_arg(['scolistssl_classe' => $class['slug'], 'scolistssl_annee' => $year]);
                $date = $class['updated'] ? $this->format_public_date((string) $class['updated']) : '';
                echo '<article class="scolistssl-public-card"><div><h4>' . esc_html($class['label']) . '</h4><p>';
                printf(
                    /* translators: %s: school year. */
                    esc_html__( 'School year %s', 'scolist-school-supply-lists' ),
                    esc_html($year)
                );
                echo '</p>';
                if ($date) {
                    printf(
                        '<small>%s</small>',
                        esc_html(sprintf(
                            /* translators: %s: last update date. */
                            __( 'Updated: %s', 'scolist-school-supply-lists' ),
                            $date
                        ))
                    );
                }
                $pdf_url = $this->pdf_url($class['slug'], $year);
                echo '</div><div class="scolistssl-card-actions"><a class="scolistssl-button" href="' . esc_url($url) . '">' . esc_html__( 'View', 'scolist-school-supply-lists' ) . '</a><a class="scolistssl-button scolistssl-button-secondary" href="' . esc_url($pdf_url) . '">PDF</a></div></article>';
            }
            echo '</div></div>';
        }
        echo '</section>';
        return (string) ob_get_clean();
    }

    public function shortcode_sheet(array $atts = []): string {
        wp_enqueue_style('scolistssl-public');
        wp_enqueue_script('scolistssl-public');
        $atts = shortcode_atts(['class' => '', 'year' => '', 'classe' => '', 'annee' => ''], $atts, 'scolist_school_supply_list');
        $class_attribute = $atts['class'] !== '' ? $atts['class'] : $atts['classe'];
        $year_attribute = $atts['year'] !== '' ? $atts['year'] : $atts['annee'];
        $class = sanitize_key($class_attribute);
        $year = $year_attribute !== '' ? sanitize_text_field($year_attribute) : $this->settings()['current_year'];
        if ($class === '') {
            return '<div class="scolistssl-empty">' . esc_html__( 'No class was specified.', 'scolist-school-supply-lists' ) . '</div>';
        }
        return $this->render_public_sheet($class, $year, false);
    }

    private function render_public_sheet(string $class_slug, string $year, bool $with_back): string {
        $sheet_id = $this->find_published_sheet_id($class_slug, $year);
        if (!$sheet_id) {
            return '<div class="scolistssl-empty">' . esc_html__( 'This list has not been published yet.', 'scolist-school-supply-lists' ) . '</div>';
        }
        $snapshot = $this->get_snapshot($sheet_id);
        if (!$snapshot) {
            return '<div class="scolistssl-empty">' . esc_html__( 'This list has not been published yet.', 'scolist-school-supply-lists' ) . '</div>';
        }
        $class_map = $this->class_map();
        $class_label = $class_map[$class_slug]['label'] ?? $class_slug;
        $type_labels = [
            'obligatoire' => __( 'Required', 'scolist-school-supply-lists' ),
            'conseille' => __( 'Recommended', 'scolist-school-supply-lists' ),
            'fourni' => __( 'Provided', 'scolist-school-supply-lists' ),
            'differer' => __( 'Buy later', 'scolist-school-supply-lists' ),
        ];
        ob_start();
        echo '<article class="scolistssl-sheet">';
        if ($with_back) {
            $back_url = remove_query_arg(['scolistssl_classe', 'scolistssl_annee']);
            echo '<a class="scolistssl-back" href="' . esc_url($back_url) . '">' . esc_html__( '← Back to classes', 'scolist-school-supply-lists' ) . '</a>';
        }
        $pdf_url = $this->pdf_url($class_slug, $year);
        $public_title = (string) ($this->settings()['public_title'] ?? __( 'School supplies', 'scolist-school-supply-lists' ));
        echo '<header class="scolistssl-sheet-header"><div><p class="scolistssl-eyebrow">' . esc_html($public_title) . '</p><h2>' . esc_html($class_label) . '</h2><p class="scolistssl-year">';
        printf(
            /* translators: %s: school year. */
            esc_html__( 'School year %s', 'scolist-school-supply-lists' ),
            esc_html($year)
        );
        echo '</p></div><div class="scolistssl-sheet-actions"><a class="scolistssl-pdf" href="' . esc_url($pdf_url) . '">' . esc_html__( 'Download PDF', 'scolist-school-supply-lists' ) . '</a><button class="scolistssl-print" type="button">' . esc_html__( 'Print', 'scolist-school-supply-lists' ) . '</button></div></header>';
        if (!empty($snapshot['intro'])) {
            echo '<div class="scolistssl-intro">' . wp_kses_post(wpautop(wp_kses_post($snapshot['intro']))) . '</div>';
        }
        if (!empty($snapshot['common'])) {
            echo '<section class="scolistssl-common"><h3>' . esc_html__( 'Common supplies', 'scolist-school-supply-lists' ) . '</h3><ul>';
            foreach (preg_split('/\R+/', (string) $snapshot['common']) as $line) {
                $line = trim($line);
                if ($line !== '') {
                    echo '<li>' . esc_html($line) . '</li>';
                }
            }
            echo '</ul></section>';
        }
        echo '<section class="scolistssl-disciplines-public"><h3>' . esc_html__( 'Supplies by subject', 'scolist-school-supply-lists' ) . '</h3>';
        foreach (($snapshot['data'] ?? []) as $discipline) {
            echo '<div class="scolistssl-discipline-public"><h4>' . esc_html($discipline['name'] ?? '') . '</h4><div class="scolistssl-table-scroll"><table><thead><tr>';
            echo '<th>' . esc_html__( 'Qty', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Supply', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Details', 'scolist-school-supply-lists' ) . '</th><th>' . esc_html__( 'Status', 'scolist-school-supply-lists' ) . '</th>';
            echo '</tr></thead><tbody>';
            foreach (($discipline['items'] ?? []) as $item) {
                echo '<tr><td>' . esc_html($item['quantity'] ?? '') . '</td><td><strong>' . esc_html($item['designation'] ?? '') . '</strong>';
                if (!empty($item['reference'])) {
                    echo '<small>';
                    printf(
                        /* translators: %s: item reference. */
                        esc_html__( 'Ref: %s', 'scolist-school-supply-lists' ),
                        esc_html($item['reference'])
                    );
                    echo '</small>';
                }
                echo '</td><td>' . esc_html($item['details'] ?? '') . '</td><td><span class="scolistssl-item-type scolistssl-item-' . esc_attr($item['type'] ?? 'obligatoire') . '">' . esc_html($type_labels[$item['type'] ?? 'obligatoire'] ?? __( 'Required', 'scolist-school-supply-lists' )) . '</span></td></tr>';
            }
            echo '</tbody></table></div></div>';
        }
        echo '</section>';
        if (!empty($snapshot['notes'])) {
            echo '<section class="scolistssl-notes"><h3>' . esc_html__( 'Additional information', 'scolist-school-supply-lists' ) . '</h3>' . wp_kses_post(wpautop(wp_kses_post($snapshot['notes']))) . '</section>';
        }
        if (!empty($snapshot['published_at'])) {
            echo '<footer class="scolistssl-sheet-footer">';
            printf(
                /* translators: %s: last update date. */
                esc_html__( 'Last updated: %s', 'scolist-school-supply-lists' ),
                esc_html($this->format_public_date((string) $snapshot['published_at']))
            );
            echo '</footer>';
        }
        echo '</article>';
        return (string) ob_get_clean();
    }

    private function find_sheet_id(string $class_slug, string $year): int {
        $query = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact lookup in the plugin's small internal data set by class and year metadata.
            'meta_query' => [
                ['key' => self::META_CLASS, 'value' => $class_slug],
                ['key' => self::META_YEAR, 'value' => $year],
            ],
        ]);
        return !empty($query->posts) ? (int) $query->posts[0] : 0;
    }

    private function find_published_sheet_id(string $class_slug, string $year): int {
        $id = $this->find_sheet_id($class_slug, $year);
        if (!$id) {
            return 0;
        }
        return get_post_meta($id, self::META_SNAPSHOT, true) ? $id : 0;
    }

    private function get_snapshot(int $post_id): array {
        $raw = (string) get_post_meta($post_id, self::META_SNAPSHOT, true);
        $snapshot = json_decode($raw, true);
        if (!is_array($snapshot)) {
            return [];
        }
        return $snapshot;
    }

}

register_activation_hook(__FILE__, ['SCOLISTSSL_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['SCOLISTSSL_Plugin', 'deactivate']);
SCOLISTSSL_Plugin::instance();
