<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Admin {
    public static function init() {
        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_formelya_save_form', [__CLASS__, 'save_form']);
        add_action('admin_post_formelya_delete_form', [__CLASS__, 'delete_form']);
        add_action('admin_post_formelya_duplicate_form', [__CLASS__, 'duplicate_form']);
        add_action('admin_post_formelya_create_invite', [__CLASS__, 'create_invite']);
        add_action('admin_post_formelya_delete_entry', [__CLASS__, 'delete_entry']);
        add_action('admin_post_formelya_save_settings', [__CLASS__, 'save_settings']);
        add_action('admin_post_formelya_export_csv', [__CLASS__, 'export_csv']);
    }

    public static function menu() {
        add_menu_page(
            'Formelya',
            'Formelya',
            'manage_options',
            'formelya',
            [__CLASS__, 'dashboard'],
            'dashicons-feedback',
            58
        );

        add_submenu_page('formelya', __('Tableau de bord', 'formelya'), __('Tableau de bord', 'formelya'), 'manage_options', 'formelya', [__CLASS__, 'dashboard']);
        add_submenu_page('formelya', __('Questionnaires', 'formelya'), __('Questionnaires', 'formelya'), 'manage_options', 'formelya-forms', [__CLASS__, 'forms']);
        add_submenu_page('formelya', __('Réponses', 'formelya'), __('Réponses', 'formelya'), 'manage_options', 'formelya-entries', [__CLASS__, 'entries']);
        add_submenu_page('formelya', __('Réglages', 'formelya'), __('Réglages', 'formelya'), 'manage_options', 'formelya-settings', [__CLASS__, 'settings_page']);
        add_submenu_page('formelya', __('Aide', 'formelya'), __('Aide', 'formelya'), 'manage_options', 'formelya-help', [__CLASS__, 'help_page']);
    }

    public static function assets($hook) {
        if (strpos($hook, 'formelya') === false) {
            return;
        }

        wp_enqueue_style('formelya-admin', FORMELYA_URL . 'assets/admin.css', [], FORMELYA_VERSION);
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_script('formelya-admin', FORMELYA_URL . 'assets/admin.js', ['jquery', 'jquery-ui-sortable'], FORMELYA_VERSION, true);
        wp_localize_script('formelya-admin', 'FormelyaAdmin', [
            'types' => Formelya_Core::field_types(),
        ]);
    }

    private static function header($title, $subtitle = '') {
        echo '<div class="wrap formelya-admin">';
        echo '<div class="fy-head">';
        echo '<img src="' . esc_url(FORMELYA_URL . 'assets/formelya-logo.png') . '" alt="Formelya">';
        echo '<div><h1>' . esc_html($title) . '</h1>';
        if ($subtitle !== '') {
            echo '<p>' . esc_html($subtitle) . '</p>';
        }
        echo '</div></div>';
    }

    public static function dashboard() {
        global $wpdb;

        self::header(
            'Formelya',
            __('Vos questionnaires professionnels, directement sur votre site internet.', 'formelya')
        );

        $forms = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i',
                Formelya_Core::forms_table()
            )
        );

        $entries = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i',
                Formelya_Core::entries_table()
            )
        );

        $completed = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE status = %s',
                Formelya_Core::entries_table(),
                'completed'
            )
        );

        $drafts = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE status = %s',
                Formelya_Core::entries_table(),
                'draft'
            )
        );

        /*
         * ---------------------------------------------------------
         * STATISTIQUES
         * ---------------------------------------------------------
         */

        echo '<div class="fy-dashboard-stats">';

        $stats = [
            [
                'icon'  => 'dashicons-feedback',
                'value' => $forms,
                'label' => __('Questionnaires', 'formelya'),
                'class' => 'forms',
            ],
            [
                'icon'  => 'dashicons-email-alt',
                'value' => $entries,
                'label' => __('Réponses', 'formelya'),
                'class' => 'entries',
            ],
            [
                'icon'  => 'dashicons-clock',
                'value' => $drafts,
                'label' => __('En cours', 'formelya'),
                'class' => 'drafts',
            ],
            [
                'icon'  => 'dashicons-yes-alt',
                'value' => $completed,
                'label' => __('Terminées', 'formelya'),
                'class' => 'completed',
            ],
        ];

        foreach ($stats as $stat) {

            echo '<div class="fy-dashboard-stat ' .
                esc_attr($stat['class']) .
                '">';

            echo '<div class="fy-dashboard-stat-icon">';
            echo '<span class="dashicons ' .
                esc_attr($stat['icon']) .
                '"></span>';
            echo '</div>';

            echo '<div class="fy-dashboard-stat-content">';

            echo '<strong>' .
                absint($stat['value']) .
                '</strong>';

            echo '<span>' .
                esc_html($stat['label']) .
                '</span>';

            echo '</div>';

            echo '</div>';
        }

        echo '</div>';

        /*
         * ---------------------------------------------------------
         * BLOC PRINCIPAL
         * ---------------------------------------------------------
         */

        echo '<div class="fy-dashboard-main-grid">';

        echo '<section class="fy-dashboard-hero">';

        echo '<div class="fy-dashboard-hero-content">';

        echo '<span class="fy-dashboard-eyebrow">';
        echo esc_html__('CRÉATION', 'formelya');
        echo '</span>';

        echo '<h2>' . esc_html__('Créez votre prochain questionnaire', 'formelya') . '</h2>';

        echo '<p>';
        echo esc_html__('Construisez un questionnaire professionnel, ajoutez vos questions, vos conditions et vos fichiers, puis partagez-le avec un lien sécurisé.', 'formelya');
        echo '</p>';

        echo '<div class="fy-dashboard-hero-actions">';

        echo '<a class="button button-primary button-hero" href="' .
            esc_url(
                admin_url(
                    'admin.php?page=formelya-forms&action=new'
                )
            ) .
            '">';

        echo '<span class="dashicons dashicons-plus-alt2"></span>';
        echo esc_html__('Créer un questionnaire', 'formelya');
        echo '</a>';

        echo '<a class="button button-hero" href="' .
            esc_url(
                admin_url(
                    'admin.php?page=formelya-forms'
                )
            ) .
            '">' . esc_html__('Voir mes questionnaires', 'formelya') . '</a>';

        echo '</div>';

        echo '</div>';

        echo '<div class="fy-dashboard-hero-visual">';
        echo '<img src="' .
            esc_url(
                FORMELYA_URL .
                'assets/formelya-logo.png'
            ) .
            '" alt="Formelya">';
        echo '</div>';

        echo '</section>';

        /*
         * Raccourcis.
         */

        echo '<aside class="fy-dashboard-shortcuts">';

        echo '<h2>' . esc_html__('Accès rapide', 'formelya') . '</h2>';

        $shortcuts = [
            [
                'icon'  => 'dashicons-feedback',
                'label' => __('Questionnaires', 'formelya'),
                'text'  => __('Créer, modifier et publier', 'formelya'),
                'url'   => admin_url(
                    'admin.php?page=formelya-forms'
                ),
            ],
            [
                'icon'  => 'dashicons-email-alt',
                'label' => __('Réponses', 'formelya'),
                'text'  => __('Consulter les participants', 'formelya'),
                'url'   => admin_url(
                    'admin.php?page=formelya-entries'
                ),
            ],
            [
                'icon'  => 'dashicons-admin-settings',
                'label' => __('Réglages', 'formelya'),
                'text'  => __('Configurer Formelya', 'formelya'),
                'url'   => admin_url(
                    'admin.php?page=formelya-settings'
                ),
            ],
        ];

        foreach ($shortcuts as $shortcut) {

            echo '<a class="fy-dashboard-shortcut" href="' .
                esc_url($shortcut['url']) .
                '">';

            echo '<span class="fy-dashboard-shortcut-icon dashicons ' .
                esc_attr($shortcut['icon']) .
                '"></span>';

            echo '<span class="fy-dashboard-shortcut-text">';

            echo '<strong>' .
                esc_html($shortcut['label']) .
                '</strong>';

            echo '<small>' .
                esc_html($shortcut['text']) .
                '</small>';

            echo '</span>';

            echo '<span class="dashicons dashicons-arrow-right-alt2 fy-dashboard-shortcut-arrow"></span>';

            echo '</a>';
        }

        echo '</aside>';

        echo '</div>';

        /*
         * ---------------------------------------------------------
         * ACTIVITÉ RÉCENTE
         * ---------------------------------------------------------
         */

        $recent_entries = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT
                    e.id,
                    e.form_id,
                    e.respondent_email,
                    e.status,
                    e.updated_at,
                    f.title AS form_title
                 FROM %i e
                 LEFT JOIN %i f
                    ON f.id = e.form_id
                 ORDER BY e.updated_at DESC
                 LIMIT 5',
                Formelya_Core::entries_table(),
                Formelya_Core::forms_table()
            )
        );

        echo '<section class="fy-dashboard-section">';

        echo '<div class="fy-dashboard-section-head">';

        echo '<div>';

        echo '<span class="fy-dashboard-eyebrow">';
        echo esc_html__('ACTIVITÉ', 'formelya');
        echo '</span>';

        echo '<h2>' . esc_html__('Dernières réponses', 'formelya') . '</h2>';

        echo '<p>';
        echo esc_html__('Suivez rapidement les derniers questionnaires commencés ou terminés.', 'formelya');
        echo '</p>';

        echo '</div>';

        echo '<a class="button" href="' .
            esc_url(
                admin_url(
                    'admin.php?page=formelya-entries'
                )
            ) .
            '">' . esc_html__('Voir toutes les réponses', 'formelya') . '</a>';

        echo '</div>';

        echo '<div class="fy-dashboard-activity">';

        if (!$recent_entries) {

            echo '<div class="fy-dashboard-empty">';

            echo '<span class="dashicons dashicons-email-alt"></span>';

            echo '<div>';
            echo '<strong>' . esc_html__('Aucune réponse pour le moment', 'formelya') . '</strong>';
            echo '<p>' . esc_html__('Les nouvelles réponses apparaîtront ici.', 'formelya') . '</p>';
            echo '</div>';

            echo '</div>';

        } else {

            foreach ($recent_entries as $row) {

                $label = __('À compléter', 'formelya');
                $badge = 'orange';

                if ($row->status === 'completed') {
                    $label = __('Complété', 'formelya');
                    $badge = 'green';
                } elseif ($row->status === 'draft') {
                    $label = __('En cours', 'formelya');
                    $badge = 'blue';
                }

                $view_url = admin_url(
                    'admin.php?page=formelya-entries&view=' .
                    absint($row->id)
                );

                echo '<a class="fy-dashboard-activity-row" href="' .
                    esc_url($view_url) .
                    '">';

                echo '<div class="fy-dashboard-activity-icon">';
                echo '<span class="dashicons dashicons-media-text"></span>';
                echo '</div>';

                echo '<div class="fy-dashboard-activity-main">';

                echo '<strong>' .
                    esc_html(
                        $row->form_title
                            ?: __('Questionnaire', 'formelya')
                    ) .
                    '</strong>';

                echo '<span>' .
                    esc_html(
                        $row->respondent_email
                            ?: __('Participant sans e-mail', 'formelya')
                    ) .
                    '</span>';

                echo '</div>';

                echo '<div class="fy-dashboard-activity-status">';

                echo '<span class="fy-badge ' .
                    esc_attr($badge) .
                    '">' .
                    esc_html($label) .
                    '</span>';

                echo '<small>' .
                    esc_html(
                        $row->updated_at
                            ? mysql2date(
                                'd/m/Y à H:i',
                                $row->updated_at
                            )
                            : '—'
                    ) .
                    '</small>';

                echo '</div>';

                echo '<span class="dashicons dashicons-arrow-right-alt2 fy-dashboard-activity-arrow"></span>';

                echo '</a>';
            }
        }

        echo '</div>';

        echo '</section>';

        /*
         * ---------------------------------------------------------
         * FONCTIONNALITÉS
         * ---------------------------------------------------------
         */

        echo '<section class="fy-dashboard-section fy-dashboard-features">';

        echo '<div class="fy-dashboard-section-head">';

        echo '<div>';

        echo '<span class="fy-dashboard-eyebrow">';
        echo 'FORMELYA';
        echo '</span>';

        echo '<h2>' . esc_html__('Tout ce qu’il faut pour gérer vos questionnaires', 'formelya') . '</h2>';

        echo '<p>';
        echo esc_html__('Les fonctions essentielles sont intégrées directement à votre site internet.', 'formelya');
        echo '</p>';

        echo '</div>';

        echo '</div>';

        echo '<div class="fy-dashboard-feature-grid">';

        $features = [
            [
                'icon' => 'dashicons-editor-ol',
                'text' => __('Questionnaires multi-étapes', 'formelya'),
            ],
            [
                'icon' => 'dashicons-randomize',
                'text' => __('Logique conditionnelle', 'formelya'),
            ],
            [
                'icon' => 'dashicons-backup',
                'text' => __('Sauvegarde et reprise', 'formelya'),
            ],
            [
                'icon' => 'dashicons-lock',
                'text' => __('Liens personnels sécurisés', 'formelya'),
            ],
            [
                'icon' => 'dashicons-format-image',
                'text' => __('Fichiers et photos', 'formelya'),
            ],
            [
                'icon' => 'dashicons-email',
                'text' => __('Notifications e-mail', 'formelya'),
            ],
            [
                'icon' => 'dashicons-yes-alt',
                'text' => __('Verrouillage après validation', 'formelya'),
            ],
            [
                'icon' => 'dashicons-media-spreadsheet',
                'text' => __('Export CSV', 'formelya'),
            ],
        ];

        foreach ($features as $feature) {

            echo '<div class="fy-dashboard-feature">';

            echo '<span class="dashicons ' .
                esc_attr($feature['icon']) .
                '"></span>';

            echo '<span>' .
                esc_html($feature['text']) .
                '</span>';

            echo '</div>';
        }

        echo '</div>';

        echo '</section>';

        echo '</div>';
    }

    public static function forms() {
        global $wpdb;

        $action = sanitize_key(wp_unslash($_GET['action'] ?? ''));
        $id = absint(wp_unslash($_GET['id'] ?? 0));

        if ($action === 'new') {
            self::form_editor(0);
            return;
        }

        if ($action === 'edit' && $id) {
            self::form_editor($id);
            return;
        }

        self::header(
            __('Questionnaires', 'formelya'),
            __('Créez, publiez, organisez et partagez vos questionnaires.', 'formelya')
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i ORDER BY updated_at DESC',
                Formelya_Core::forms_table()
            )
        );

        echo '<div class="fy-page-toolbar">';
        echo '<div>';
        echo '<span class="fy-dashboard-eyebrow">' . esc_html__('GESTION', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Vos questionnaires', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Créez et gérez vos formulaires depuis un seul espace.', 'formelya') . '</p>';
        echo '</div>';

        echo '<a class="button button-primary button-hero" href="' .
            esc_url(
                admin_url(
                    'admin.php?page=formelya-forms&action=new'
                )
            ) .
            '"><span class="dashicons dashicons-plus-alt2"></span>' . esc_html__('Nouveau questionnaire', 'formelya') . '</a>';

        echo '</div>';

        if (!$rows) {
            echo '<div class="fy-empty-state">';
            echo '<span class="dashicons dashicons-feedback"></span>';
            echo '<h2>' . esc_html__('Aucun questionnaire', 'formelya') . '</h2>';
            echo '<p>' . esc_html__('Créez votre premier questionnaire pour commencer.', 'formelya') . '</p>';
            echo '</div></div>';
            return;
        }

        echo '<div class="fy-form-grid">';

        foreach ($rows as $row) {

            $url = Formelya_Core::public_url($row);
            $edit = admin_url(
                'admin.php?page=formelya-forms&action=edit&id=' .
                absint($row->id)
            );

            $duplicate = wp_nonce_url(
                admin_url(
                    'admin-post.php?action=formelya_duplicate_form&id=' .
                    absint($row->id)
                ),
                'formelya_duplicate_' . absint($row->id)
            );

            $delete = wp_nonce_url(
                admin_url(
                    'admin-post.php?action=formelya_delete_form&id=' .
                    absint($row->id)
                ),
                'formelya_delete_' . absint($row->id)
            );

            $count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE form_id = %d',
                    Formelya_Core::entries_table(),
                    absint($row->id)
                )
            );

            $published = $row->status === 'publish';

            echo '<article class="fy-form-card">';

            echo '<div class="fy-form-card-top">';
            echo '<div class="fy-form-icon"><span class="dashicons dashicons-feedback"></span></div>';
            echo '<span class="fy-badge ' .
                ($published ? 'green' : 'gray') .
                '">' .
                ($published ? esc_html__('Publié', 'formelya') : esc_html__('Brouillon', 'formelya')) .
                '</span>';
            echo '</div>';

            echo '<div class="fy-form-card-content">';
            echo '<h2><a href="' .
                esc_url($edit) .
                '">' .
                esc_html($row->title) .
                '</a></h2>';

            echo '<div class="fy-form-meta">';
            echo '<span><strong>' .
                absint($count) .
                '</strong> ' .
                esc_html(_n('réponse', 'réponses', $count, 'formelya')) .
                '</span>';

            echo '<span>' . esc_html(
                sprintf(
                    /* translators: %s: date and time when the questionnaire was last updated. */
                    __('Mis à jour le %s', 'formelya'),
                    mysql2date('d/m/Y à H:i', $row->updated_at)
                )
            ) . '</span>';
            echo '</div>';

            echo '<div class="fy-shortcode-box">';
            echo '<span>' . esc_html__('Shortcode', 'formelya') . '</span>';
            echo '<code>[formelya id="' .
                absint($row->id) .
                '"]</code>';
            echo '</div>';

            echo '</div>';

            echo '<div class="fy-form-card-actions">';
            echo '<a class="button button-primary" href="' .
                esc_url($edit) .
                '">' . esc_html__('Modifier', 'formelya') . '</a>';

            if ($published) {
                echo '<a class="button" target="_blank" rel="noopener" href="' .
                    esc_url($url) .
                    '">' . esc_html__('Ouvrir ↗', 'formelya') . '</a>';
            }

            echo '<a class="fy-form-text-action" href="' .
                esc_url($duplicate) .
                '">' . esc_html__('Dupliquer', 'formelya') . '</a>';

            echo '<a class="fy-form-text-action fy-danger" onclick="return confirm(\'' . esc_js(__('Supprimer ce questionnaire et ses réponses ?', 'formelya')) . '\')" href="' .
                esc_url($delete) .
                '">' . esc_html__('Supprimer', 'formelya') . '</a>';

            echo '</div>';
            echo '</article>';
        }

        echo '</div></div>';
    }

    private static function form_editor($id = 0) {
        $form = $id ? Formelya_Core::get_form($id) : null;
        $schema = $form ? Formelya_Core::decode($form->schema) : [];
        $settings = $form ? Formelya_Core::form_settings($form) : Formelya_Core::form_settings(null);
        $template = sanitize_key(wp_unslash($_GET['template'] ?? ''));

        $template_data = null;

        if (!$form && $template !== '' && isset(Formelya_Core::templates()[$template])) {
            $template_data = Formelya_Core::templates()[$template];
            $schema = Formelya_Core::normalize_template_schema($template_data['schema']);
        }

        self::header(
            $form ? __('Modifier le questionnaire', 'formelya') : __('Nouveau questionnaire', 'formelya'),
            __('Construisez votre formulaire par glisser-déposer. Les sections créent automatiquement les étapes.', 'formelya')
        );

        if (!empty($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('Questionnaire enregistré.', 'formelya') . '</strong></p></div>';
        }

        if (!empty($_GET['error'])) {
            echo '<div class="notice notice-error"><p><strong>' . esc_html__('Impossible d’enregistrer le questionnaire.', 'formelya') . '</strong> ' . esc_html(sanitize_text_field(wp_unslash($_GET['error']))) . '</p></div>';
        }

        if (!$form && $template === '') {
            echo '<div class="fy-card"><h2>' . esc_html__('Choisissez un point de départ', 'formelya') . '</h2><div class="fy-template-grid">';
            foreach (Formelya_Core::templates() as $key => $data) {
                $url = admin_url('admin.php?page=formelya-forms&action=new&template=' . $key);
                echo '<a class="fy-template" href="' . esc_url($url) . '"><strong>' . esc_html($data['label']) . '</strong><span>' . esc_html($data['description']) . '</span></a>';
            }
            echo '</div></div></div>';
            return;
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="fy-builder">';
        wp_nonce_field('formelya_save_form');
        echo '<input type="hidden" name="action" value="formelya_save_form">';
        echo '<input type="hidden" name="form_id" value="' . absint($id) . '">';

        echo '<div class="fy-grid"><div class="fy-main">';
        echo '<div class="fy-card">';
        $default_title = $form->title ?? ($template_data['label'] ?? '');
        echo '<label class="fy-label">' . esc_html__('Nom du questionnaire', 'formelya') . '</label><input class="large-text" required name="title" value="' . esc_attr($default_title) . '">';
        echo '<label class="fy-label">' . esc_html__('Introduction', 'formelya') . '</label><textarea class="large-text" rows="3" name="description">' . esc_textarea($form->description ?? '') . '</textarea>';
        echo '</div>';

        echo '<div class="fy-card"><div class="fy-card-title"><h2>' . esc_html__('Questions', 'formelya') . '</h2><button type="button" class="button" id="fy-add-question">+ ' . esc_html__('Ajouter une question', 'formelya') . '</button></div>';
        echo '<div id="fy-questions" class="fy-questions">';
        foreach ($schema as $i => $question) {
            self::question_row($i, $question);
        }
        echo '</div>';
        echo '<p class="description">' . esc_html__('Ajoutez une question de type "Nouvelle étape / section" pour créer un formulaire multi-étapes. Les conditions permettent d’afficher une question selon une réponse précédente.', 'formelya') . '</p></div>';
        echo '</div>';

        echo '<aside>';
        echo '<div class="fy-card"><h2>' . esc_html__('Publication', 'formelya') . '</h2>';
        echo '<label class="fy-toggle"><input type="checkbox" name="status" value="publish" ' . checked(($form->status ?? 'draft'), 'publish', false) . '> ' . esc_html__('Publié', 'formelya') . '</label>';
        echo '<p><button class="button button-primary button-large">' . esc_html__('Enregistrer', 'formelya') . '</button></p>';
        if ($form && $form->status === 'publish') {
            echo '<p><a target="_blank" rel="noopener" href="' . esc_url(Formelya_Core::public_url($form)) . '">' . esc_html__('Voir le questionnaire ↗', 'formelya') . '</a></p>';
        }
        echo '</div>';

        echo '<div class="fy-card"><h2>' . esc_html__('Expérience', 'formelya') . '</h2>';
        echo '<label class="fy-label">' . esc_html__('Message après validation', 'formelya') . '</label><textarea name="success_message" rows="4" class="large-text">' . esc_textarea($settings['success_message']) . '</textarea>';
        echo '<label class="fy-toggle"><input type="checkbox" name="progress" value="1" ' . checked(!empty($settings['progress']), true, false) . '> ' . esc_html__('Afficher la progression', 'formelya') . '</label>';
        echo '<label class="fy-toggle"><input type="checkbox" name="show_branding" value="1" ' . checked(!empty($settings['show_branding']), true, false) . '> ' . esc_html__('Afficher "Propulsé par Formelya"', 'formelya') . '</label>';
        echo '</div>';

        echo '<div class="fy-card"><h2>' . esc_html__('Design', 'formelya') . '</h2>';
        echo '<label class="fy-label">' . esc_html__('Couleur principale', 'formelya') . '</label><input type="color" name="accent" value="' . esc_attr($settings['accent']) . '">';
        echo '<label class="fy-label">' . esc_html__('Fond', 'formelya') . '</label><input type="color" name="background" value="' . esc_attr($settings['background']) . '">';
        echo '<label class="fy-label">' . esc_html__('Carte', 'formelya') . '</label><input type="color" name="card" value="' . esc_attr($settings['card']) . '">';
        echo '<label class="fy-label">' . esc_html__('Texte', 'formelya') . '</label><input type="color" name="text" value="' . esc_attr($settings['text']) . '">';
        echo '</div>';
        echo '</aside></div></form></div>';
    }

    private static function question_row($index, $question = []) {
        $question = wp_parse_args($question, [
            'id' => 'q' . ($index + 1),
            'type' => 'text',
            'label' => '',
            'help' => '',
            'required' => 0,
            'options' => [],
            'condition' => ['field' => '', 'operator' => 'equals', 'value' => ''],
        ]);

        $options_text = implode("\n", (array) $question['options']);
        $condition = wp_parse_args((array) $question['condition'], ['field' => '', 'operator' => 'equals', 'value' => '']);

        echo '<div class="fy-question" data-index="' . absint($index) . '">';
        echo '<div class="fy-question-bar"><span class="dashicons dashicons-move fy-drag"></span><strong class="fy-question-title">' . esc_html($question['label'] ?: __('Nouvelle question', 'formelya')) . '</strong><button type="button" class="button-link-delete fy-remove">' . esc_html__('Supprimer', 'formelya') . '</button></div>';
        echo '<div class="fy-question-body">';
        echo '<input type="hidden" class="fy-id" name="schema[' . absint($index) . '][id]" value="' . esc_attr($question['id']) . '">';
        echo '<div class="fy-two">';
        echo '<label>' . esc_html__('Type', 'formelya') . '<select class="fy-type" name="schema[' . absint($index) . '][type]">';
        foreach (Formelya_Core::field_types() as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($question['type'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        echo '<label>' . esc_html__('Question / titre', 'formelya') . '<input class="fy-label-input" type="text" name="schema[' . absint($index) . '][label]" value="' . esc_attr($question['label']) . '"></label>';
        echo '</div>';
        echo '<label>' . esc_html__('Aide / précision', 'formelya') . '<textarea rows="2" name="schema[' . absint($index) . '][help]">' . esc_textarea($question['help']) . '</textarea></label>';
        echo '<label class="fy-toggle"><input type="checkbox" name="schema[' . absint($index) . '][required]" value="1" ' . checked(!empty($question['required']), true, false) . '> ' . esc_html__('Réponse obligatoire', 'formelya') . '</label>';
        echo '<div class="fy-options"><label>' . esc_html__('Choix possibles', 'formelya') . ' <span>' . esc_html__('(un par ligne)', 'formelya') . '</span><textarea rows="4" name="schema[' . absint($index) . '][options_text]">' . esc_textarea($options_text) . '</textarea></label></div>';
        echo '<details class="fy-condition"><summary>' . esc_html__('Condition d’affichage', 'formelya') . '</summary><div class="fy-condition-grid">';
        echo '<label>' . esc_html__('ID de la question', 'formelya') . '<input type="text" name="schema[' . absint($index) . '][condition][field]" value="' . esc_attr($condition['field']) . '" placeholder="' . esc_attr__('ex. q3', 'formelya') . '"></label>';
        echo '<label>' . esc_html__('Opérateur', 'formelya') . '<select name="schema[' . absint($index) . '][condition][operator]"><option value="equals" ' . selected($condition['operator'], 'equals', false) . '>' . esc_html__('est égal à', 'formelya') . '</option><option value="not_equals" ' . selected($condition['operator'], 'not_equals', false) . '>' . esc_html__('est différent de', 'formelya') . '</option><option value="contains" ' . selected($condition['operator'], 'contains', false) . '>' . esc_html__('contient', 'formelya') . '</option></select></label>';
        echo '<label>' . esc_html__('Valeur', 'formelya') . '<input type="text" name="schema[' . absint($index) . '][condition][value]" value="' . esc_attr($condition['value']) . '"></label>';
        echo '</div></details>';
        echo '</div></div>';
    }

    public static function save_form() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        check_admin_referer('formelya_save_form');

        global $wpdb;

        /*
         * Garantit que les tables existent même après
         * une mise à jour manuelle d'une extension active.
         */
        $forms_table = Formelya_Core::forms_table();

        $exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $forms_table
            )
        );

        if ($exists !== $forms_table) {
            Formelya_Install::install_tables();
        }

        $id = absint($_POST['form_id'] ?? 0);

        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        if ($title === '') {
            wp_safe_redirect(
                admin_url(
                    'admin.php?page=formelya-forms&action=' .
                    ($id ? 'edit&id=' . $id : 'new') .
                    '&error=' .
                    rawurlencode(__('Le nom du questionnaire est requis.', 'formelya'))
                )
            );
            exit;
        }

        $raw = (array) wp_unslash($_POST['schema'] ?? []);
        $schema = [];
        foreach ($raw as $question) {
            $question = wp_unslash($question);
            $question['options'] = preg_split('/\r\n|\r|\n/', (string) ($question['options_text'] ?? ''));
            unset($question['options_text']);
            $schema[] = $question;
        }
        $schema = Formelya_Core::sanitize_schema($schema);

        $status = isset($_POST['status']) ? 'publish' : 'draft';
        $now = current_time('mysql');
        $global = Formelya_Core::settings();
        $settings = [
            'success_message' => sanitize_textarea_field(wp_unslash($_POST['success_message'] ?? '')),
            'accent' => sanitize_hex_color(wp_unslash($_POST['accent'] ?? '')) ?: $global['accent'],
            'background' => sanitize_hex_color(wp_unslash($_POST['background'] ?? '')) ?: $global['background'],
            'card' => sanitize_hex_color(wp_unslash($_POST['card'] ?? '')) ?: $global['card'],
            'text' => sanitize_hex_color(wp_unslash($_POST['text'] ?? '')) ?: $global['text'],
            'progress' => isset($_POST['progress']) ? 1 : 0,
            'show_branding' => isset($_POST['show_branding']) ? 1 : 0,
        ];

        $data = [
            'title' => $title,
            'status' => $status,
            'description' => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'schema' => wp_json_encode($schema, JSON_UNESCAPED_UNICODE),
            'settings' => wp_json_encode($settings, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        $ok = false;

        if ($id) {

            $result = $wpdb->update(
                Formelya_Core::forms_table(),
                $data,
                ['id' => $id]
            );

            $ok = ($result !== false);

        } else {

            $base = sanitize_title($title) ?: 'questionnaire';
            $slug = $base;
            $n = 2;
            while (Formelya_Core::get_form_by_slug($slug)) {
                $slug = $base . '-' . $n++;
            }
            $data['slug'] = $slug;
            $data['created_at'] = $now;

            $result = $wpdb->insert(
                Formelya_Core::forms_table(),
                $data
            );

            if ($result !== false) {
                $id = (int) $wpdb->insert_id;
                $ok = $id > 0;
            }
        }

        if (!$ok) {

            $message =
                $wpdb->last_error !== ''
                    ? $wpdb->last_error
                    : __('Erreur inconnue lors de l’écriture en base de données.', 'formelya');

            wp_safe_redirect(
                admin_url(
                    'admin.php?page=formelya-forms&action=' .
                    ($id ? 'edit&id=' . $id : 'new') .
                    '&error=' .
                    rawurlencode($message)
                )
            );

            exit;
        }

        wp_safe_redirect(
            admin_url(
                'admin.php?page=formelya-forms&action=edit&id=' .
                $id .
                '&saved=1'
            )
        );
        exit;
    }

    public static function delete_form() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        $id = absint(wp_unslash($_GET['id'] ?? 0));
        check_admin_referer('formelya_delete_' . $id);
        global $wpdb;
        $entries = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE form_id = %d',
                Formelya_Core::entries_table(),
                $id
            )
        );
        foreach ($entries as $entry) {
            Formelya_Core::delete_entry_files($entry);
        }
        $wpdb->delete(Formelya_Core::entries_table(), ['form_id' => $id]);
        $wpdb->delete(Formelya_Core::forms_table(), ['id' => $id]);
        wp_safe_redirect(admin_url('admin.php?page=formelya-forms'));
        exit;
    }

    public static function duplicate_form() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        $id = absint(wp_unslash($_GET['id'] ?? 0));
        check_admin_referer('formelya_duplicate_' . $id);

        global $wpdb;
        $form = Formelya_Core::get_form($id);
        if ($form) {
            $base = $form->slug . '-copie';
            $slug = $base;
            $n = 2;
            while (Formelya_Core::get_form_by_slug($slug)) {
                $slug = $base . '-' . $n++;
            }
            $now = current_time('mysql');
            $wpdb->insert(Formelya_Core::forms_table(), [
                /* translators: %s: original questionnaire title. */
                'title' => sprintf(__('%s – copie', 'formelya'), $form->title),
                'slug' => $slug,
                'status' => 'draft',
                'description' => $form->description,
                'schema' => $form->schema,
                'settings' => $form->settings,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        wp_safe_redirect(admin_url('admin.php?page=formelya-forms'));
        exit;
    }

    public static function entries() {
        global $wpdb;

        $view = absint(wp_unslash($_GET['view'] ?? 0));

        if ($view) {
            self::entry_detail($view);
            return;
        }

        self::header(
            __('Réponses', 'formelya'),
            __('Suivez les questionnaires en cours et terminés, et créez des liens personnels sécurisés.', 'formelya')
        );

        $forms = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, title FROM %i WHERE status = %s ORDER BY title',
                Formelya_Core::forms_table(),
                'publish'
            )
        );

        echo '<section class="fy-response-create-card">';

        echo '<div class="fy-response-create-icon">';
        echo '<span class="dashicons dashicons-admin-links"></span>';
        echo '</div>';

        echo '<div class="fy-response-create-content">';
        echo '<span class="fy-dashboard-eyebrow">' . esc_html__('PARTAGE', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Créer un lien personnel sécurisé', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Générez un accès unique permettant au participant de reprendre son questionnaire plus tard.', 'formelya') . '</p>';

        echo '<form method="post" action="' .
            esc_url(admin_url('admin-post.php')) .
            '" class="fy-response-create-form">';

        wp_nonce_field('formelya_create_invite');

        echo '<input type="hidden" name="action" value="formelya_create_invite">';
        echo '<select required name="form_id"><option value="">' . esc_html__('Choisir un questionnaire…', 'formelya') . '</option>';

        foreach ($forms as $form) {
            echo '<option value="' .
                absint($form->id) .
                '">' .
                esc_html($form->title) .
                '</option>';
        }

        echo '</select>';
        echo '<input type="email" name="email" placeholder="' . esc_attr__('E-mail du destinataire (facultatif)', 'formelya') . '">';
        echo '<button class="button button-primary">' . esc_html__('Créer le lien', 'formelya') . '</button>';
        echo '</form></div></section>';

        if (!empty($_GET['invite'])) {
            $entry = Formelya_Core::get_entry_by_token(
                sanitize_text_field(wp_unslash($_GET['invite']))
            );

            if ($entry) {
                $form = Formelya_Core::get_form($entry->form_id);

                if ($form) {
                    $url = Formelya_Core::public_url(
                        $form,
                        $entry->token
                    );

                    echo '<div class="fy-created-link">';
                    echo '<span class="dashicons dashicons-yes-alt"></span>';
                    echo '<div><strong>' . esc_html__('Lien personnel créé', 'formelya') . '</strong>';
                    echo '<input readonly value="' .
                        esc_attr($url) .
                        '"></div>';
                    echo '<a class="button" target="_blank" href="' .
                        esc_url($url) .
                        '">' . esc_html__('Ouvrir ↗', 'formelya') . '</a>';
                    echo '</div>';
                }
            }
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT e.*, f.title AS form_title
                 FROM %i e
                 LEFT JOIN %i f ON f.id = e.form_id
                 ORDER BY e.updated_at DESC
                 LIMIT 1000',
                Formelya_Core::entries_table(),
                Formelya_Core::forms_table()
            )
        );

        echo '<section class="fy-list-section">';

        echo '<div class="fy-list-head">';
        echo '<div>';
        echo '<span class="fy-dashboard-eyebrow">' . esc_html__('SUIVI', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Réponses reçues', 'formelya') . '</h2>';
        $result_count = count($rows);

        /* translators: %s: number of questionnaire responses. */
        $result_format = _n(
            '%s résultat',
            '%s résultats',
            $result_count,
            'formelya'
        );

        $result_text = sprintf(
            $result_format,
            number_format_i18n($result_count)
        );

        echo '<p>' . esc_html($result_text) . '</p>';
        echo '</div>';
        echo '</div>';

        echo '<div class="fy-entry-list">';

        if (!$rows) {
            echo '<div class="fy-empty-state compact">';
            echo '<span class="dashicons dashicons-email-alt"></span>';
            echo '<h3>' . esc_html__('Aucune réponse', 'formelya') . '</h3>';
            echo '</div>';
        }

        foreach ($rows as $row) {

            $label = __('À compléter', 'formelya');
            $badge = 'orange';

            if ($row->status === 'completed') {
                $label = __('Terminé', 'formelya');
                $badge = 'green';
            } elseif ($row->status === 'draft') {
                $label = __('En cours', 'formelya');
                $badge = 'blue';
            }

            $view_url = admin_url(
                'admin.php?page=formelya-entries&view=' .
                absint($row->id)
            );

            $delete = wp_nonce_url(
                admin_url(
                    'admin-post.php?action=formelya_delete_entry&id=' .
                    absint($row->id)
                ),
                'formelya_delete_entry_' .
                absint($row->id)
            );

            echo '<div class="fy-entry-row">';

            echo '<div class="fy-entry-icon">';
            echo '<span class="dashicons dashicons-media-text"></span>';
            echo '</div>';

            echo '<div class="fy-entry-main">';
            echo '<strong>' .
                esc_html($row->form_title ?: __('Questionnaire', 'formelya')) .
                '</strong>';
            echo '<span>' .
                esc_html($row->respondent_email ?: __('Aucun e-mail renseigné', 'formelya')) .
                '</span>';
            echo '</div>';

            echo '<div class="fy-entry-status">';
            echo '<span class="fy-badge ' .
                esc_attr($badge) .
                '">' .
                esc_html($label) .
                '</span>';
            echo '</div>';

            echo '<div class="fy-entry-date">';
            echo '<span>' . esc_html__('Dernière activité', 'formelya') . '</span>';
            echo '<strong>' .
                esc_html(
                    $row->updated_at
                        ? mysql2date('d/m/Y à H:i', $row->updated_at)
                        : '—'
                ) .
                '</strong>';
            echo '</div>';

            echo '<div class="fy-entry-actions">';
            echo '<a class="button button-primary" href="' .
                esc_url($view_url) .
                '">' . esc_html__('Voir', 'formelya') . '</a>';
            echo '<a class="fy-danger" onclick="return confirm(\'' . esc_js(__('Supprimer cette réponse ?', 'formelya')) . '\')" href="' .
                esc_url($delete) .
                '">' . esc_html__('Supprimer', 'formelya') . '</a>';
            echo '</div>';

            echo '</div>';
        }

        echo '</div></section></div>';
    }

    private static function entry_detail($id) {
        $entry = Formelya_Core::get_entry($id);

        if (!$entry) {
            wp_die(esc_html__('Réponse introuvable.', 'formelya'));
        }

        $form = Formelya_Core::get_form($entry->form_id);

        if (!$form) {
            wp_die(esc_html__('Questionnaire introuvable.', 'formelya'));
        }

        $schema = $entry->schema_snapshot
            ? Formelya_Core::decode($entry->schema_snapshot)
            : Formelya_Core::decode($form->schema);

        $answers = Formelya_Core::decode($entry->answers);
        $files   = Formelya_Core::decode($entry->files);

        if (!is_array($schema)) {
            $schema = [];
        }

        if (!is_array($answers)) {
            $answers = [];
        }

        if (!is_array($files)) {
            $files = [];
        }

        $back_url = admin_url('admin.php?page=formelya-entries');

        $status_label = __('À compléter', 'formelya');
        $status_class = 'orange';

        if ($entry->status === 'completed') {
            $status_label = __('Complété', 'formelya');
            $status_class = 'green';
        } elseif ($entry->status === 'draft') {
            $status_label = __('En cours', 'formelya');
            $status_class = 'blue';
        }

        /*
         * ---------------------------------------------------------
         * EN-TÊTE
         * ---------------------------------------------------------
         */

        echo '<div class="wrap formelya-admin fy-response-page">';

        echo '<a class="fy-response-back" href="' .
            esc_url($back_url) .
            '">← ' . esc_html__('Toutes les réponses', 'formelya') . '</a>';

        echo '<div class="fy-response-head">';

        echo '<div class="fy-response-brand">';

        echo '<img src="' .
            esc_url(FORMELYA_URL . 'assets/formelya-logo.png') .
            '" alt="Formelya">';

        echo '<div>';

        echo '<span class="fy-response-brand-name">Formelya</span>';

        echo '<h1>' .
            esc_html($form->title) .
            '</h1>';

        echo '<p>' . esc_html(
            sprintf(
                /* translators: %d: questionnaire response ID. */
                __('Réponse #%d', 'formelya'),
                absint($entry->id)
            )
        ) . '</p>';

        echo '</div>';
        echo '</div>';

        echo '<div class="fy-response-head-status">';
        echo '<span class="fy-badge ' .
            esc_attr($status_class) .
            '">' .
            esc_html($status_label) .
            '</span>';
        echo '</div>';

        echo '</div>';

        /*
         * ---------------------------------------------------------
         * CARTES INFORMATIONS
         * ---------------------------------------------------------
         */

        echo '<div class="fy-response-summary-grid">';

        echo '<section class="fy-response-panel">';
        echo '<h2>' . esc_html__('Participant', 'formelya') . '</h2>';
        echo '<div class="fy-response-kv">';

        echo '<div>';
        echo '<span>' . esc_html__('E-mail', 'formelya') . '</span>';
        echo '<strong>' .
            esc_html($entry->respondent_email ?: '—') .
            '</strong>';
        echo '</div>';

        echo '<div>';
        echo '<span>' . esc_html__('Questionnaire', 'formelya') . '</span>';
        echo '<strong>' .
            esc_html($form->title) .
            '</strong>';
        echo '</div>';

        echo '</div>';
        echo '</section>';

        echo '<section class="fy-response-panel">';
        echo '<h2>' . esc_html__('Questionnaire', 'formelya') . '</h2>';
        echo '<div class="fy-response-kv">';

        echo '<div>';
        echo '<span>' . esc_html__('Statut', 'formelya') . '</span>';
        echo '<strong>' .
            esc_html($status_label) .
            '</strong>';
        echo '</div>';

        echo '<div>';
        echo '<span>' . esc_html__('Commencé le', 'formelya') . '</span>';
        echo '<strong>' .
            esc_html(
                !empty($entry->started_at) &&
                $entry->started_at !== '0000-00-00 00:00:00'
                    ? mysql2date('d/m/Y à H:i', $entry->started_at)
                    : '—'
            ) .
            '</strong>';
        echo '</div>';

        echo '<div>';
        echo '<span>' . esc_html__('Dernière activité', 'formelya') . '</span>';
        echo '<strong>' .
            esc_html(
                !empty($entry->updated_at) &&
                $entry->updated_at !== '0000-00-00 00:00:00'
                    ? mysql2date('d/m/Y à H:i', $entry->updated_at)
                    : '—'
            ) .
            '</strong>';
        echo '</div>';

        if ($entry->status === 'completed') {
            echo '<div>';
            echo '<span>' . esc_html__('Complété le', 'formelya') . '</span>';
            echo '<strong>' .
                esc_html(
                    !empty($entry->completed_at) &&
                    $entry->completed_at !== '0000-00-00 00:00:00'
                        ? mysql2date('d/m/Y à H:i', $entry->completed_at)
                        : '—'
                ) .
                '</strong>';
            echo '</div>';
        }

        echo '</div>';
        echo '</section>';

        echo '</div>';

        /*
         * ---------------------------------------------------------
         * LIEN PERSONNEL
         * ---------------------------------------------------------
         */

        echo '<section class="fy-response-panel fy-response-link-panel">';
        echo '<div class="fy-response-panel-title">';
        echo '<div>';
        echo '<h2>' . esc_html__('Lien personnel sécurisé', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Lien unique permettant au participant d’accéder à son questionnaire.', 'formelya') . '</p>';
        echo '</div>';
        echo '</div>';

        echo '<div class="fy-response-link">';
        echo '<input type="text" readonly value="' .
            esc_attr(Formelya_Core::public_url($form, $entry->token)) .
            '">';
        echo '<a class="button" target="_blank" rel="noopener" href="' .
            esc_url(Formelya_Core::public_url($form, $entry->token)) .
            '">' . esc_html__('Ouvrir ↗', 'formelya') . '</a>';
        echo '</div>';

        echo '</section>';

        /*
         * ---------------------------------------------------------
         * RÉPONSES
         * ---------------------------------------------------------
         */

        echo '<div class="fy-response-title-block">';
        echo '<h2>' . esc_html__('Réponses au questionnaire', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Retrouvez ci-dessous l’ensemble des informations transmises.', 'formelya') . '</p>';
        echo '</div>';

        $section_open  = false;
        $section_index = 0;

        foreach ($schema as $question) {

            if (!is_array($question)) {
                continue;
            }

            $type  = $question['type'] ?? 'text';
            $label = trim((string) ($question['label'] ?? ''));
            $qid   = (string) ($question['id'] ?? '');

            if ($type === 'section') {

                if ($section_open) {
                    echo '</div></section>';
                }

                $section_index++;

                echo '<section class="fy-response-panel fy-response-answer-section">';
                echo '<div class="fy-response-section-head">';
                echo '<span>' . absint($section_index) . '</span>';
                echo '<h2>' .
                    esc_html($label ?: __('Section', 'formelya')) .
                    '</h2>';
                echo '</div>';
                echo '<div class="fy-response-answers">';

                $section_open = true;
                continue;
            }

            /*
             * Si le questionnaire ne commence pas par une section,
             * créer automatiquement une section générale.
             */
            if (!$section_open) {

                $section_index++;

                echo '<section class="fy-response-panel fy-response-answer-section">';
                echo '<div class="fy-response-section-head">';
                echo '<span>' . absint($section_index) . '</span>';
                echo '<h2>' . esc_html__('Informations', 'formelya') . '</h2>';
                echo '</div>';
                echo '<div class="fy-response-answers">';

                $section_open = true;
            }

            $value = $qid !== ''
                ? ($answers[$qid] ?? '')
                : '';

            if (is_array($value)) {
                $value = implode(', ', $value);
            }

            $has_files =
                $qid !== '' &&
                !empty($files[$qid]) &&
                is_array($files[$qid]);

            echo '<div class="fy-response-answer-row">';

            echo '<div class="fy-response-question">' .
                esc_html($label ?: $qid) .
                '</div>';

            echo '<div class="fy-response-value">';

            if ((string) $value !== '') {

                echo nl2br(
                    esc_html(
                        (string) $value
                    )
                );

            } elseif (!$has_files) {

                echo '<span class="fy-response-empty">—</span>';
            }

            if ($has_files) {

                echo '<div class="fy-response-files">';

                foreach ($files[$qid] as $file) {

                    if (
                        empty($file['stored']) ||
                        empty($file['name'])
                    ) {
                        continue;
                    }

                    $url = wp_nonce_url(
                        admin_url(
                            'admin-post.php?action=formelya_download_file' .
                            '&entry_id=' . absint($entry->id) .
                            '&field=' . rawurlencode($qid) .
                            '&file=' . rawurlencode($file['stored'])
                        ),
                        'formelya_file_' .
                        absint($entry->id) .
                        '_' .
                        $qid
                    );

                    echo '<a class="fy-response-file" href="' .
                        esc_url($url) .
                        '">';

                    echo '<span class="dashicons dashicons-download"></span>';

                    echo '<span>' .
                        esc_html($file['name']) .
                        '</span>';

                    echo '</a>';
                }

                echo '</div>';
            }

            echo '</div>';
            echo '</div>';
        }

        if ($section_open) {
            echo '</div></section>';
        }

        /*
         * ---------------------------------------------------------
         * EXPORTS
         * ---------------------------------------------------------
         */

        if ($entry->status === 'completed') {

            $csv_url = wp_nonce_url(
                admin_url(
                    'admin-post.php?action=formelya_export_csv&form_id=' .
                    absint($form->id)
                ),
                'formelya_export_' .
                absint($form->id)
            );

            echo '<section class="fy-response-panel fy-response-export-panel">';

            echo '<div>';
            echo '<h2>' . esc_html__('Exporter les réponses', 'formelya') . '</h2>';
            echo '<p>' . esc_html__('Conservez ou partagez une copie du questionnaire complété.', 'formelya') . '</p>';
            echo '</div>';

            echo '<div class="fy-response-export-actions">';

            echo '<a class="button" href="' .
                esc_url($csv_url) .
                '">' . esc_html__('Exporter en CSV', 'formelya') . '</a>';

            echo '</div>';

            echo '</section>';
        }

        echo '</div>';
    }

    public static function create_invite() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        check_admin_referer('formelya_create_invite');
        global $wpdb;

        $form = Formelya_Core::get_form(absint($_POST['form_id'] ?? 0));
        if (!$form || $form->status !== 'publish') {
            wp_die(esc_html__('Questionnaire introuvable ou non publié.', 'formelya'));
        }

        $token = Formelya_Core::token();
        $now = current_time('mysql');
        $wpdb->insert(Formelya_Core::entries_table(), [
            'form_id' => $form->id,
            'token' => $token,
            'status' => 'pending',
            'respondent_email' => sanitize_email(wp_unslash($_POST['email'] ?? '')),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        wp_safe_redirect(admin_url('admin.php?page=formelya-entries&invite=' . rawurlencode($token)));
        exit;
    }

    public static function delete_entry() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        $id = absint(wp_unslash($_GET['id'] ?? 0));
        check_admin_referer('formelya_delete_entry_' . $id);
        global $wpdb;
        $entry = Formelya_Core::get_entry($id);
        Formelya_Core::delete_entry_files($entry);
        $wpdb->delete(Formelya_Core::entries_table(), ['id' => $id]);
        wp_safe_redirect(admin_url('admin.php?page=formelya-entries'));
        exit;
    }

    public static function settings_page() {
        $settings = Formelya_Core::settings();

        self::header(
            __('Réglages', 'formelya'),
            __('Personnalisez l’identité, les e-mails, les couleurs, les fichiers et la confidentialité.', 'formelya')
        );

        if (!empty($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('Réglages enregistrés.', 'formelya') . '</strong></p></div>';
        }

        echo '<form method="post" action="' .
            esc_url(admin_url('admin-post.php')) .
            '" class="fy-settings-form">';

        wp_nonce_field('formelya_save_settings');

        echo '<input type="hidden" name="action" value="formelya_save_settings">';

        echo '<section class="fy-settings-panel">';
        echo '<div class="fy-settings-panel-head">';
        echo '<div class="fy-settings-icon"><span class="dashicons dashicons-admin-customizer"></span></div>';
        echo '<div><span class="fy-dashboard-eyebrow">' . esc_html__('IDENTITÉ', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Identité et apparence', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Personnalisez le nom et les couleurs utilisées par Formelya.', 'formelya') . '</p></div>';
        echo '</div>';

        echo '<div class="fy-settings-body">';
        echo '<label class="fy-setting-field"><span>' . esc_html__('Nom affiché', 'formelya') . '</span>';
        echo '<input type="text" name="brand_name" value="' .
            esc_attr($settings['brand_name']) .
            '"></label>';

        echo '<div class="fy-settings-colors">';

        foreach ([
            'accent' => __('Couleur principale', 'formelya'),
            'background' => __('Fond', 'formelya'),
            'card' => __('Carte', 'formelya'),
            'text' => __('Texte', 'formelya'),
        ] as $key => $label) {

            echo '<label class="fy-color-setting">';
            echo '<span>' . esc_html($label) . '</span>';
            echo '<input type="color" name="' .
                esc_attr($key) .
                '" value="' .
                esc_attr($settings[$key]) .
                '">';
            echo '</label>';
        }

        echo '</div></div></section>';

        echo '<section class="fy-settings-panel">';
        echo '<div class="fy-settings-panel-head">';
        echo '<div class="fy-settings-icon email"><span class="dashicons dashicons-email-alt"></span></div>';
        echo '<div><span class="fy-dashboard-eyebrow">' . esc_html__('E-MAILS', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Notifications et confirmations', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Configurez les messages envoyés automatiquement.', 'formelya') . '</p></div>';
        echo '</div>';

        echo '<div class="fy-settings-body">';

        echo '<div class="fy-settings-two">';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Nom de l’expéditeur', 'formelya') . '</span>';
        echo '<input type="text" name="email_from_name" value="' .
            esc_attr($settings['email_from_name']) .
            '"></label>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('E-mail de l’expéditeur', 'formelya') . '</span>';
        echo '<input type="email" name="email_from_address" value="' .
            esc_attr($settings['email_from_address']) .
            '"></label>';

        echo '</div>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('E-mail recevant les notifications', 'formelya') . '</span>';
        echo '<input type="email" name="notification_email" value="' .
            esc_attr($settings['notification_email']) .
            '"></label>';

        echo '<div class="fy-setting-toggle-box">';

        echo '<label class="fy-setting-toggle">';
        echo '<input type="checkbox" name="notify_admin" value="yes" ' .
            checked($settings['notify_admin'], 'yes', false) .
            '>';
        echo '<span><strong>' . esc_html__('Notification administrateur', 'formelya') . '</strong>';
        echo '<small>' . esc_html__('Recevoir un e-mail lorsqu’un questionnaire est terminé.', 'formelya') . '</small></span>';
        echo '</label>';

        echo '<label class="fy-setting-toggle">';
        echo '<input type="checkbox" name="confirmation_email" value="yes" ' .
            checked($settings['confirmation_email'], 'yes', false) .
            '>';
        echo '<span><strong>' . esc_html__('Confirmation participant', 'formelya') . '</strong>';
        echo '<small>' . esc_html__('Envoyer automatiquement un e-mail au répondant.', 'formelya') . '</small></span>';
        echo '</label>';

        echo '</div>';

        echo '<div class="fy-email-subsection">';
        echo '<h3>' . esc_html__('E-mail administrateur', 'formelya') . '</h3>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Sujet', 'formelya') . '</span>';
        echo '<input type="text" name="admin_email_subject" value="' .
            esc_attr($settings['admin_email_subject']) .
            '">';
        echo '<small>' . esc_html__('Variables : {questionnaire}, {email}, {site}', 'formelya') . '</small></label>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Introduction', 'formelya') . '</span>';
        echo '<textarea rows="3" name="admin_email_intro">' .
            esc_textarea($settings['admin_email_intro']) .
            '</textarea></label>';

        echo '</div>';

        echo '<div class="fy-email-subsection">';
        echo '<h3>' . esc_html__('E-mail participant', 'formelya') . '</h3>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Sujet', 'formelya') . '</span>';
        echo '<input type="text" name="respondent_email_subject" value="' .
            esc_attr($settings['respondent_email_subject']) .
            '">';
        echo '<small>' . esc_html__('Variables : {questionnaire}, {email}, {site}', 'formelya') . '</small></label>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Introduction', 'formelya') . '</span>';
        echo '<textarea rows="4" name="respondent_email_intro">' .
            esc_textarea($settings['respondent_email_intro']) .
            '</textarea></label>';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Message de fin / signature', 'formelya') . '</span>';
        echo '<textarea rows="3" name="respondent_email_footer">' .
            esc_textarea($settings['respondent_email_footer']) .
            '</textarea></label>';

        echo '</div></div></section>';

        echo '<section class="fy-settings-panel">';
        echo '<div class="fy-settings-panel-head">';
        echo '<div class="fy-settings-icon"><span class="dashicons dashicons-format-image"></span></div>';
        echo '<div><span class="fy-dashboard-eyebrow">' . esc_html__('FICHIERS', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Fichiers et photos', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Définissez la taille maximale autorisée par fichier.', 'formelya') . '</p></div>';
        echo '</div>';

        echo '<div class="fy-settings-body">';
        echo '<label class="fy-setting-field fy-small-number"><span>' . esc_html__('Taille maximale', 'formelya') . '</span>';
        echo '<div><input type="number" min="1" max="50" name="max_upload_mb" value="' .
            absint($settings['max_upload_mb']) .
            '"> <strong>' . esc_html__('Mo', 'formelya') . '</strong></div></label>';
        echo '</div></section>';

        echo '<section class="fy-settings-panel">';
        echo '<div class="fy-settings-panel-head">';
        echo '<div class="fy-settings-icon privacy"><span class="dashicons dashicons-shield"></span></div>';
        echo '<div><span class="fy-dashboard-eyebrow">' . esc_html__('CONFIDENTIALITÉ', 'formelya') . '</span>';
        echo '<h2>' . esc_html__('Confidentialité et données', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Configurez le consentement RGPD et la suppression des données.', 'formelya') . '</p></div>';
        echo '</div>';

        echo '<div class="fy-settings-body">';

        echo '<label class="fy-setting-field"><span>' . esc_html__('Texte confidentialité / RGPD', 'formelya') . '</span>';
        echo '<textarea rows="5" name="privacy_text">' .
            esc_textarea($settings['privacy_text']) .
            '</textarea>';
        echo '<small>' . esc_html__('Une case obligatoire est ajoutée au questionnaire lorsque ce texte est renseigné.', 'formelya') . '</small></label>';

        echo '<div class="fy-danger-zone">';
        echo '<label class="fy-setting-toggle">';
        echo '<input type="checkbox" name="delete_data_on_uninstall" value="yes" ' .
            checked($settings['delete_data_on_uninstall'], 'yes', false) .
            '>';
        echo '<span><strong>' . esc_html__('Supprimer les données à la désinstallation', 'formelya') . '</strong>';
        echo '<small>' . esc_html__('Questionnaires, réponses et réglages seront définitivement supprimés.', 'formelya') . '</small></span>';
        echo '</label></div>';

        echo '</div></section>';

        echo '<div class="fy-settings-save">';
        echo '<div><strong>' . esc_html__('Enregistrer les modifications', 'formelya') . '</strong>';
        echo '<span>' . esc_html__('Les nouveaux réglages seront appliqués immédiatement.', 'formelya') . '</span></div>';
        echo '<button class="button button-primary button-hero">' . esc_html__('Enregistrer les réglages', 'formelya') . '</button>';
        echo '</div>';

        echo '</form></div>';
    }

    public static function help_page() {

        self::header(
            __('Aide', 'formelya'),
            __('Tout ce qu’il faut savoir pour créer, publier et suivre vos questionnaires avec Formelya.', 'formelya')
        );

        echo '<div class="fy-help-grid">';

        $sections = [

            [
                'title' => __('1. Créer un questionnaire', 'formelya'),
                'body'  => __('<p>Ouvrez <strong>Formelya → Questionnaires</strong>, puis cliquez sur <strong><span class="fy-btn-plus">+</span><span>Nouveau questionnaire</span></strong>.</p><p>Vous pouvez partir d’un questionnaire vierge ou utiliser un modèle : Onboarding client, Satisfaction client, Candidature / admission ou Audit / diagnostic.</p>', 'formelya'),
            ],

            [
                'title' => __('2. Ajouter et organiser les questions', 'formelya'),
                'body'  => __('<p>Cliquez sur <strong>+ Ajouter une question</strong>, choisissez son type puis saisissez son intitulé.</p><p>Les questions peuvent être réorganisées par glisser-déposer. Activez <strong>Réponse obligatoire</strong> lorsqu’un champ doit impérativement être complété.</p>', 'formelya'),
            ],

            [
                'title' => __('3. Créer plusieurs étapes', 'formelya'),
                'body'  => __('<p>Ajoutez une question de type <strong>Nouvelle étape / section</strong>. Chaque section démarre automatiquement une nouvelle étape du questionnaire.</p><p>L’option <strong>Afficher la progression</strong> permet au répondant de visualiser son avancement.</p>', 'formelya'),
            ],

            [
                'title' => __('4. Utiliser les conditions', 'formelya'),
                'body'  => __('<p>Ouvrez <strong>Condition d’affichage</strong> sous une question. Indiquez l’ID d’une question précédente, l’opérateur et la valeur attendue.</p><p>Exemple : afficher une précision uniquement si <code>q3</code> est égal à <code>Oui</code>.</p>', 'formelya'),
            ],

            [
                'title' => __('5. Publier le questionnaire', 'formelya'),
                'body'  => __('<p>Dans le bloc <strong>Publication</strong>, cochez <strong>Publié</strong> puis cliquez sur <strong>Enregistrer</strong>.</p><p>Une confirmation verte s’affiche après l’enregistrement.</p>', 'formelya'),
            ],

            [
                'title' => __('6. Partager un questionnaire', 'formelya'),
                'body'  => __('<p>Un questionnaire publié possède un lien public. Vous pouvez également utiliser le shortcode affiché dans la liste des questionnaires pour l’intégrer dans une page du site.</p><p>Dans <strong>Formelya → Réponses</strong>, vous pouvez créer un <strong>lien personnel sécurisé</strong>.</p>', 'formelya'),
            ],

            [
                'title' => __('7. Liens personnels sécurisés', 'formelya'),
                'body'  => __('<p>Sélectionnez le questionnaire, indiquez éventuellement l’e-mail du destinataire puis cliquez sur <strong>Créer le lien</strong>.</p><p>Le lien possède un jeton unique. Le répondant peut enregistrer sa progression et revenir plus tard avec le même lien.</p>', 'formelya'),
            ],

            [
                'title' => __('8. Réponses et statuts', 'formelya'),
                'body'  => __('<p>Les réponses sont centralisées dans <strong>Formelya → Réponses</strong>.</p><p><strong>À compléter</strong> : questionnaire non commencé. <strong>En cours</strong> : sauvegardé mais non validé. <strong>Terminé</strong> : validation définitive effectuée.</p>', 'formelya'),
            ],

            [
                'title' => __('9. Fichiers et photos', 'formelya'),
                'body'  => '<p>' .
                    esc_html__('Le type Fichier / photo permet au répondant d’envoyer un document ou une image. La taille maximale autorisée se règle dans Formelya → Réglages.', 'formelya') .
                    '</p>',
            ],

            [
                'title' => __('10. Notifications e-mail', 'formelya'),
                'body'  => __('<p>Dans <strong>Réglages</strong>, indiquez l’adresse qui doit recevoir les notifications et activez <strong>M’avertir lorsqu’un questionnaire est terminé</strong>.</p><p>Vous pouvez également envoyer un e-mail de confirmation au répondant lorsqu’une adresse e-mail est connue.</p>', 'formelya'),
            ],

            [
                'title' => __('11. Personnaliser le design', 'formelya'),
                'body'  => __('<p>Les couleurs globales se définissent dans <strong>Réglages</strong>. Chaque questionnaire peut ensuite disposer de ses propres couleurs dans le bloc <strong>Design</strong>.</p><p>Vous pouvez masquer ou afficher la mention <strong>Propulsé par Formelya</strong>.</p>', 'formelya'),
            ],

            [
                'title' => __('12. Confidentialité / RGPD', 'formelya'),
                'body'  => __('<p>Ajoutez votre texte de confidentialité dans <strong>Réglages → Texte confidentialité / RGPD</strong>.</p><p>Lorsqu’un texte est renseigné, Formelya ajoute une case de consentement obligatoire au questionnaire.</p>', 'formelya'),
            ],

            [
                'title' => __('13. Exporter les données', 'formelya'),
                'body'  => '<p>' .
                    esc_html__('Depuis les réponses, utilisez l’export CSV pour récupérer les données dans un fichier exploitable dans un tableur.', 'formelya') .
                    '</p>',
            ],

            [
                'title' => __('14. Sauvegarde et verrouillage', 'formelya'),
                'body'  => '<p>' .
                    esc_html__('Les questionnaires utilisant un lien personnel peuvent être sauvegardés et repris ultérieurement. Une fois définitivement validés, ils sont verrouillés afin d’éviter toute modification accidentelle.', 'formelya') .
                    '</p>',
            ],
        ];

        foreach ($sections as $section) {

            echo '<div class="fy-card fy-help-card">';

            echo '<h2>' .
                esc_html($section['title']) .
                '</h2>';

            echo wp_kses_post(
                $section['body']
            );

            echo '</div>';
        }

        echo '</div>';

        echo '<div class="fy-card">';
        echo '<h2>' . esc_html__('Conseil de démarrage', 'formelya') . '</h2>';
        echo '<p>' . esc_html__('Pour votre premier test, créez un questionnaire avec plusieurs types de champs, publiez-le, créez un lien personnel dans la rubrique Réponses et remplissez-le comme le ferait un vrai utilisateur.', 'formelya') . '</p>';
        echo '</div>';

        echo '</div>';
    }

    public static function save_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }

        check_admin_referer('formelya_save_settings');

        $settings = [
            'brand_name' => sanitize_text_field(
                wp_unslash($_POST['brand_name'] ?? '')
            ),

            'accent' =>
                sanitize_hex_color(wp_unslash($_POST['accent'] ?? ''))
                ?: '#5b5ff5',

            'background' =>
                sanitize_hex_color(wp_unslash($_POST['background'] ?? ''))
                ?: '#f5f7fb',

            'card' =>
                sanitize_hex_color(wp_unslash($_POST['card'] ?? ''))
                ?: '#ffffff',

            'text' =>
                sanitize_hex_color(wp_unslash($_POST['text'] ?? ''))
                ?: '#111827',

            'notification_email' =>
                sanitize_email(
                    wp_unslash($_POST['notification_email'] ?? '')
                ),

            'notify_admin' =>
                isset($_POST['notify_admin']) ? 'yes' : 'no',

            'confirmation_email' =>
                isset($_POST['confirmation_email']) ? 'yes' : 'no',

            'email_from_name' =>
                sanitize_text_field(
                    wp_unslash($_POST['email_from_name'] ?? '')
                ),

            'email_from_address' =>
                sanitize_email(
                    wp_unslash($_POST['email_from_address'] ?? '')
                ),

            'admin_email_subject' =>
                sanitize_text_field(
                    wp_unslash($_POST['admin_email_subject'] ?? '')
                ),

            'admin_email_intro' =>
                sanitize_textarea_field(
                    wp_unslash($_POST['admin_email_intro'] ?? '')
                ),

            'respondent_email_subject' =>
                sanitize_text_field(
                    wp_unslash($_POST['respondent_email_subject'] ?? '')
                ),

            'respondent_email_intro' =>
                sanitize_textarea_field(
                    wp_unslash($_POST['respondent_email_intro'] ?? '')
                ),

            'respondent_email_footer' =>
                sanitize_textarea_field(
                    wp_unslash($_POST['respondent_email_footer'] ?? '')
                ),

            'max_upload_mb' =>
                max(
                    1,
                    min(
                        50,
                        absint($_POST['max_upload_mb'] ?? 8)
                    )
                ),

            'privacy_text' =>
                sanitize_textarea_field(
                    wp_unslash($_POST['privacy_text'] ?? '')
                ),

            'delete_data_on_uninstall' =>
                isset($_POST['delete_data_on_uninstall'])
                    ? 'yes'
                    : 'no',
        ];

        update_option(
            'formelya_settings',
            $settings,
            false
        );

        wp_safe_redirect(
            admin_url(
                'admin.php?page=formelya-settings&saved=1'
            )
        );

        exit;
    }

    private static function csv_safe_cell($value) {
        if (is_array($value)) {
            $value = implode(' | ', $value);
        }

        $value = (string) $value;

        /*
         * Protection contre l'injection de formules CSV.
         * Excel, LibreOffice et d'autres tableurs peuvent interpréter
         * certaines cellules comme des formules.
         */
        if (preg_match('/^[\\x00-\\x20]*[=+\\-@]/u', $value)) {
            $value = "'" . $value;
        }

        return $value;
    }

    public static function export_csv() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }

        $id = absint(wp_unslash($_GET['form_id'] ?? 0));
        check_admin_referer('formelya_export_' . $id);
        global $wpdb;

        $form = Formelya_Core::get_form($id);
        if (!$form) {
            wp_die(esc_html__('Questionnaire introuvable.', 'formelya'));
        }

        $schema = Formelya_Core::decode($form->schema);
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE form_id = %d AND status = %s ORDER BY completed_at DESC',
                Formelya_Core::entries_table(),
                $id,
                'completed'
            )
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="formelya-' . sanitize_file_name($form->slug) . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');

        $head = [
            __('ID', 'formelya'),
            __('E-mail', 'formelya'),
            __('Complété le', 'formelya'),
        ];
        foreach ($schema as $question) {
            if ($question['type'] !== 'section') {
                $head[] = $question['label'];
            }
        }
        $head = array_map([__CLASS__, 'csv_safe_cell'], $head);
        fputcsv($out, $head, ';');

        foreach ($rows as $row) {
            $answers = Formelya_Core::decode($row->answers);

            $line = [
                $row->id,
                $row->respondent_email,
                $row->completed_at,
            ];

            foreach ($schema as $question) {
                if ($question['type'] === 'section') {
                    continue;
                }

                $value = $answers[$question['id']] ?? '';
                $line[] = self::csv_safe_cell($value);
            }

            $line = array_map([__CLASS__, 'csv_safe_cell'], $line);

            fputcsv($out, $line, ';');
        }

        exit;
    }
}
