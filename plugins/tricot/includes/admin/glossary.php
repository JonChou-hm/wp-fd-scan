<?php

if (!defined('ABSPATH')) {
    exit;
}

class Tricot_Admin_Glossary
{
    /** @var Tricot */
    private $tricot;

    /** @var int */
    const PER_PAGE = 20;

    public function __construct(&$tricot)
    {
        $this->tricot = &$tricot;
    }

    /**
     * Query args (filters + pagination) to carry across redirects so the
     * user lands back on the same filtered page after an action.
     *
     * @since 3.7.0
     */
    private function get_list_state_from_post()
    {
        $args = array('page' => 'tricot-glossary');

        if (isset($_POST['glossary_s']) && $_POST['glossary_s'] !== '') {
            $args['s'] = sanitize_text_field(wp_unslash($_POST['glossary_s']));
        }
        if (isset($_POST['glossary_lang']) && $_POST['glossary_lang'] !== '') {
            $args['glossary_lang'] = sanitize_text_field(wp_unslash($_POST['glossary_lang']));
        }
        if (isset($_POST['glossary_paged']) && absint(wp_unslash($_POST['glossary_paged'])) > 1) {
            $args['paged'] = absint(wp_unslash($_POST['glossary_paged']));
        }

        return $args;
    }

    public function save()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (!$this->tricot->license->can('glossary')) {
            return;
        }

        $action = isset($_POST['tricot_glossary_action']) ? sanitize_key(wp_unslash($_POST['tricot_glossary_action'])) : '';
        if ($action === '') {
            return;
        }

        check_admin_referer('tricot_glossary_action', 'tricot_glossary_nonce');

        $redirect_args = $this->get_list_state_from_post();

        if ($action === 'add' || $action === 'update') {
            $entry_id = isset($_POST['entry_id']) ? absint(wp_unslash($_POST['entry_id'])) : 0;
            $source_lang = isset($_POST['source_lang']) ? sanitize_text_field(wp_unslash($_POST['source_lang'])) : '';
            $target_lang = isset($_POST['target_lang']) ? sanitize_text_field(wp_unslash($_POST['target_lang'])) : '';
            $source_term = isset($_POST['source_term']) ? sanitize_text_field(wp_unslash($_POST['source_term'])) : '';
            $target_term = isset($_POST['target_term']) ? sanitize_text_field(wp_unslash($_POST['target_term'])) : '';
            $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '';

            // Glossary matching only supports the site default language as
            // source — never store another value, it would create an entry
            // that silently never matches anything.
            $source_lang = $this->tricot->default_language;

            if ($source_lang && $target_lang && $source_term && $target_term) {
                if ($this->tricot->glossary->entry_exists($source_lang, $target_lang, $source_term, $entry_id)) {
                    $redirect_args['notice'] = 'duplicate';
                } elseif ($action === 'update' && $entry_id > 0) {
                    $updated = $this->tricot->glossary->update_entry($entry_id, $source_lang, $target_lang, $source_term, $target_term, $notes);
                    $redirect_args['notice'] = $updated ? 'updated' : 'error';
                } else {
                    $added = $this->tricot->glossary->add_entry($source_lang, $target_lang, $source_term, $target_term, $notes, 0);
                    $redirect_args['notice'] = $added ? 'added' : 'error';
                }
            } else {
                $redirect_args['notice'] = 'error';
            }

            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        if ($action === 'delete') {
            $entry_id = isset($_POST['entry_id']) ? absint(wp_unslash($_POST['entry_id'])) : 0;
            if ($entry_id > 0) {
                $this->tricot->glossary->delete_entry($entry_id);
            }
            $redirect_args['notice'] = 'deleted';
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        // Fallback sans JavaScript : le parcours normal passe par l'AJAX
        // `tricot_glossary_force_apply` (barre de progression, enchaînement
        // automatique des lots), mais le POST reste fonctionnel si le JS
        // ne se charge pas.
        if ($action === 'force_apply') {
            // No-JS fallback: chain several chunks server-side (time-budgeted)
            // so a single click drains a typical site — same behaviour the
            // JavaScript provides, without needing multiple manual clicks.
            $result = $this->tricot->glossary->force_apply_run(true);
            $args = array(
                'page'    => 'tricot-glossary',
                'notice'  => 'force_applied',
                'updated' => (int) $result['updated_count'],
                'more'    => !empty($result['more_pending']) ? 1 : 0,
            );
            wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
            exit;
        }

        // L'action `clean_placeholders` a été déplacée en Paramètres avancés
        // depuis 3.6.7 — c'est un outil de maintenance (et d'urgence) qui
        // ne dépend pas de la gestion du glossaire au quotidien. Handler
        // dans `tricot/includes/admin/advanced-settings-page.php`.

        wp_safe_redirect(add_query_arg($redirect_args + array('notice' => 'saved'), admin_url('admin.php')));
        exit;
    }

    private function render_notice()
    {
        $notice = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
        if ($notice === '') {
            return;
        }

        $messages = array(
            'saved'     => array('success', __('Glossary updated successfully.', 'tricot')),
            'added'     => array('success', __('Term added to the glossary.', 'tricot')),
            'updated'   => array('success', __('Term updated successfully.', 'tricot')),
            'deleted'   => array('success', __('Term deleted.', 'tricot')),
            'duplicate' => array('error', __('This term already exists for this language pair.', 'tricot')),
            'error'     => array('error', __('The term could not be saved. Please check the fields and try again.', 'tricot')),
        );

        if (isset($messages[$notice])) {
            printf(
                '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
                esc_attr($messages[$notice][0]),
                esc_html($messages[$notice][1])
            );
            return;
        }

        if ($notice === 'force_applied') {
            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <?php
                    printf(
                        esc_html__('%d existing translations updated from the glossary.', 'tricot'),
                        isset($_GET['updated']) ? absint(wp_unslash($_GET['updated'])) : 0
                    );
                    if (!empty($_GET['more'])) {
                        echo ' ';
                        esc_html_e('More translations remain — click the button again to process the next batch.', 'tricot');
                    }
                    ?>
                </p>
            </div>
            <?php
        }
    }

    public function render()
    {
        $languages = $this->tricot->langues_actives();
        $default_language = $this->tricot->default_language;
        $default_target_language = '';

        foreach ($languages as $code => $language) {
            if ($code !== $default_language) {
                $default_target_language = $code;
                break;
            }
        }

        // Filtres et pagination de la liste.
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $filter_lang = isset($_GET['glossary_lang']) ? sanitize_text_field(wp_unslash($_GET['glossary_lang'])) : '';
        $paged = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;

        $list = $this->tricot->glossary->get_entries_admin(array(
            'search'      => $search,
            'target_lang' => $filter_lang,
            'paged'       => $paged,
            'per_page'    => self::PER_PAGE,
        ));
        $entries = $list['entries'];

        // Mode édition : le lien « Edit » recharge la page avec ?edit={id}
        // et préremplit le formulaire principal.
        $editing = null;
        if (isset($_GET['edit'])) {
            $editing = $this->tricot->glossary->get_entry(absint(wp_unslash($_GET['edit'])));
        }

        $default_language_label = isset($languages[$default_language]['name'])
            ? $languages[$default_language]['name']
            : strtoupper($default_language);

        $list_url = add_query_arg(array_filter(array(
            'page'          => 'tricot-glossary',
            's'             => $search,
            'glossary_lang' => $filter_lang,
            'paged'         => $paged > 1 ? $paged : '',
        )), admin_url('admin.php'));
        ?>
        <div class="wrap tricot-wrap tricot-glossary-page">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Glossary', 'tricot'); ?></h1>
            </div>

            <?php $this->render_notice(); ?>

            <div class="tricot-glossary-grid">
                <div class="tricot-card">
                    <div class="card-content">
                        <?php if ($editing) : ?>
                            <h2><?php esc_html_e('Edit glossary term', 'tricot'); ?></h2>
                        <?php else : ?>
                            <h2><?php esc_html_e('Add a glossary term', 'tricot'); ?></h2>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e('Use this glossary to impose preferred translations and feed suggestions in the validation table.', 'tricot'); ?></p>

                        <form method="post" class="tricot-glossary-form">
                            <?php wp_nonce_field('tricot_glossary_action', 'tricot_glossary_nonce'); ?>
                            <input type="hidden" name="tricot_glossary_action" value="<?php echo $editing ? 'update' : 'add'; ?>">
                            <?php if ($editing) : ?>
                                <input type="hidden" name="entry_id" value="<?php echo esc_attr($editing['id']); ?>">
                            <?php endif; ?>
                            <input type="hidden" name="glossary_s" value="<?php echo esc_attr($search); ?>">
                            <input type="hidden" name="glossary_lang" value="<?php echo esc_attr($filter_lang); ?>">
                            <input type="hidden" name="glossary_paged" value="<?php echo esc_attr($paged); ?>">

                            <div class="tricot-glossary-fields">
                                <label>
                                    <span><?php esc_html_e('Source language', 'tricot'); ?></span>
                                    <select name="source_lang">
                                        <option value="<?php echo esc_attr($default_language); ?>" selected>
                                            <?php echo esc_html($default_language_label); ?> (<?php echo esc_html($default_language); ?>)
                                        </option>
                                    </select>
                                </label>

                                <label>
                                    <span><?php esc_html_e('Target language', 'tricot'); ?></span>
                                    <select name="target_lang" required>
                                        <?php
                                        $selected_target = $editing ? $editing['target_lang'] : $default_target_language;
                                        foreach ($languages as $code => $language) : ?>
                                            <option value="<?php echo esc_attr($code); ?>" <?php disabled($code, $default_language); ?> <?php selected($code, $selected_target); ?>>
                                                <?php echo esc_html($language['name']); ?> (<?php echo esc_html($code); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>

                                <label>
                                    <span><?php esc_html_e('Source term', 'tricot'); ?></span>
                                    <input type="text" name="source_term" required value="<?php echo $editing ? esc_attr($editing['source_term']) : ''; ?>">
                                </label>

                                <label>
                                    <span><?php esc_html_e('Preferred translation', 'tricot'); ?></span>
                                    <input type="text" name="target_term" required value="<?php echo $editing ? esc_attr($editing['target_term']) : ''; ?>">
                                </label>

                                <label class="full">
                                    <span><?php esc_html_e('Notes', 'tricot'); ?></span>
                                    <textarea name="notes" rows="3"><?php echo $editing ? esc_textarea($editing['notes']) : ''; ?></textarea>
                                </label>

                            </div>

                            <p class="description"><?php esc_html_e('The source language is always the default language of the site.', 'tricot'); ?></p>

                            <div class="tricot-glossary-form-actions">
                                <button type="submit" class="tricot-button primary">
                                    <?php $editing ? esc_html_e('Update term', 'tricot') : esc_html_e('Add term', 'tricot'); ?>
                                </button>
                                <?php if ($editing) : ?>
                                    <a class="tricot-button secondary" href="<?php echo esc_url(remove_query_arg('edit', $list_url)); ?>">
                                        <?php esc_html_e('Cancel', 'tricot'); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="tricot-card">
                    <div class="card-content">
                        <h2><?php esc_html_e('How it works', 'tricot'); ?></h2>
                        <ul class="tricot-glossary-help">
                            <li><?php esc_html_e('Exact glossary matches are proposed automatically and can be used even before a machine translation is available.', 'tricot'); ?></li>
                            <li><?php esc_html_e('Validated translations with the exact same source string are reused as translation memory suggestions.', 'tricot'); ?></li>
                            <li><?php esc_html_e('Suggestions appear in the validation table so your team can keep terminology consistent.', 'tricot'); ?></li>
                        </ul>

                        <div class="tricot-glossary-actions">
                            <form method="post" class="tricot-glossary-force-apply-form">
                                <?php wp_nonce_field('tricot_glossary_action', 'tricot_glossary_nonce'); ?>
                                <input type="hidden" name="tricot_glossary_action" value="force_apply">
                                <button type="submit" class="tricot-button secondary">
                                    <?php esc_html_e('Force replace existing translations', 'tricot'); ?>
                                </button>
                            </form>
                            <div class="tricot-glossary-progress" hidden>
                                <div class="tricot-glossary-progress-track">
                                    <div class="tricot-glossary-progress-bar" style="width: 0%"></div>
                                </div>
                                <p class="tricot-glossary-progress-status"></p>
                            </div>
                            <p class="description">
                                <?php esc_html_e('Apply the glossary terms again on already translated strings in the validation table.', 'tricot'); ?>
                            </p>

                        </div>
                    </div>
                </div>
            </div>

            <div class="tricot-card tricot-glossary-table-card">
                <div class="card-content">
                    <h2>
                        <?php esc_html_e('Glossary entries', 'tricot'); ?>
                        <span class="tricot-glossary-count">
                            <?php
                            printf(
                                /* translators: %d: number of glossary terms matching the current filters. */
                                esc_html(_n('%d term', '%d terms', $list['total'], 'tricot')),
                                (int) $list['total']
                            );
                            ?>
                        </span>
                    </h2>

                    <form method="get" class="tricot-glossary-filters">
                        <input type="hidden" name="page" value="tricot-glossary">
                        <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search terms…', 'tricot'); ?>">
                        <select name="glossary_lang">
                            <option value=""><?php esc_html_e('All languages', 'tricot'); ?></option>
                            <?php foreach ($languages as $code => $language) :
                                if ($code === $default_language) {
                                    continue;
                                } ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($code, $filter_lang); ?>>
                                    <?php echo esc_html($language['name']); ?> (<?php echo esc_html($code); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="tricot-button secondary"><?php esc_html_e('Filter', 'tricot'); ?></button>
                        <?php if ($search !== '' || $filter_lang !== '') : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-glossary')); ?>" class="tricot-glossary-reset">
                                <?php esc_html_e('Reset', 'tricot'); ?>
                            </a>
                        <?php endif; ?>
                    </form>

                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                        <tr>
                            <th><?php esc_html_e('Source', 'tricot'); ?></th>
                            <th><?php esc_html_e('Target', 'tricot'); ?></th>
                            <th><?php esc_html_e('Languages', 'tricot'); ?></th>
                            <th><?php esc_html_e('Notes', 'tricot'); ?></th>
                            <th><?php esc_html_e('Actions', 'tricot'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($entries)) : ?>
                            <tr>
                                <td colspan="5">
                                    <?php
                                    if ($search !== '' || $filter_lang !== '') {
                                        esc_html_e('No glossary terms match your filters.', 'tricot');
                                    } else {
                                        esc_html_e('No glossary terms yet.', 'tricot');
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($entries as $entry) : ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html($entry['source_term']); ?></strong>
                                    </td>
                                    <td><?php echo esc_html($entry['target_term']); ?></td>
                                    <td>
                                        <?php echo esc_html(strtoupper($entry['source_lang']) . ' -> ' . strtoupper($entry['target_lang'])); ?>
                                        <?php if ($entry['source_lang'] !== $default_language) : ?>
                                            <span class="tricot-glossary-badge-inactive" title="<?php esc_attr_e('This entry is never applied because its source language is not the default language of the site. Edit it to fix the language pair.', 'tricot'); ?>">
                                                <?php esc_html_e('Inactive', 'tricot'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo esc_html($entry['notes']); ?></td>
                                    <td class="tricot-glossary-row-actions">
                                        <a href="<?php echo esc_url(add_query_arg('edit', (int) $entry['id'], $list_url)); ?>" class="tricot-glossary-edit-link">
                                            <?php esc_html_e('Edit', 'tricot'); ?>
                                        </a>
                                        <form method="post">
                                            <?php wp_nonce_field('tricot_glossary_action', 'tricot_glossary_nonce'); ?>
                                            <input type="hidden" name="tricot_glossary_action" value="delete">
                                            <input type="hidden" name="entry_id" value="<?php echo esc_attr($entry['id']); ?>">
                                            <input type="hidden" name="glossary_s" value="<?php echo esc_attr($search); ?>">
                                            <input type="hidden" name="glossary_lang" value="<?php echo esc_attr($filter_lang); ?>">
                                            <input type="hidden" name="glossary_paged" value="<?php echo esc_attr($paged); ?>">
                                            <button type="submit" class="button-link-delete">
                                                <?php esc_html_e('Delete', 'tricot'); ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>

                    <?php if ($list['pages'] > 1) : ?>
                        <div class="tricot-glossary-pagination tablenav-pages">
                            <?php
                            echo paginate_links(array( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                'base'      => remove_query_arg(array('notice', 'updated', 'more', 'edit'), add_query_arg('paged', '%#%')),
                                'format'    => '',
                                'current'   => $paged,
                                'total'     => $list['pages'],
                                'prev_text' => '&laquo;',
                                'next_text' => '&raquo;',
                            ));
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}
