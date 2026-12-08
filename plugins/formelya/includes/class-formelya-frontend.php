<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Frontend {
    public static function init() {
        add_action('init', [__CLASS__, 'add_rewrite_rules']);
        add_filter('query_vars', [__CLASS__, 'query_vars']);
        add_action('template_redirect', [__CLASS__, 'template_redirect']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets']);
    }

    public static function add_rewrite_rules() {
        add_rewrite_rule('^formelya/([^/]+)/?$', 'index.php?formelya_form=$matches[1]', 'top');
        add_rewrite_rule('^formelya/([^/]+)/([a-f0-9]{64})/?$', 'index.php?formelya_form=$matches[1]&formelya_token=$matches[2]', 'top');
    }

    public static function query_vars($vars) {
        $vars[] = 'formelya_form';
        $vars[] = 'formelya_token';
        return $vars;
    }

    public static function register_assets() {
        wp_register_style('formelya-front', FORMELYA_URL . 'assets/frontend.css', [], FORMELYA_VERSION);
        wp_register_script('formelya-front', FORMELYA_URL . 'assets/frontend.js', [], FORMELYA_VERSION, true);
    }

    public static function template_redirect() {
        $slug = get_query_var('formelya_form');
        if (!$slug) {
            return;
        }

        $form = Formelya_Core::get_form_by_slug($slug);
        if (!$form || $form->status !== 'publish') {
            status_header(404);
            nocache_headers();
            wp_die(esc_html__('Questionnaire introuvable.', 'formelya'));
        }

        $entry = null;
        $token = sanitize_text_field((string) get_query_var('formelya_token'));
        if ($token !== '') {
            $entry = Formelya_Core::get_entry_by_token($token);
            if (!$entry || (int) $entry->form_id !== (int) $form->id) {
                status_header(404);
                nocache_headers();
                wp_die(esc_html__('Lien de questionnaire invalide.', 'formelya'));
            }
        }

        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow', true);

        echo '<!doctype html><html ';
        language_attributes();
        echo '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . esc_html($form->title) . '</title>';
        wp_head();
        echo '</head><body class="formelya-standalone">';
        echo self::render_form($form, $entry, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        wp_footer();
        echo '</body></html>';
        exit;
    }

    public static function render_form($form, $entry = null, $embedded = false) {
        wp_enqueue_style('formelya-front');
        wp_enqueue_script('formelya-front');

        $schema = $entry && $entry->schema_snapshot ? Formelya_Core::decode($entry->schema_snapshot) : Formelya_Core::decode($form->schema);
        $answers = $entry ? Formelya_Core::decode($entry->answers) : [];
        $files = $entry ? Formelya_Core::decode($entry->files) : [];
        $settings = Formelya_Core::form_settings($form);
        $global = Formelya_Core::settings();

        wp_localize_script('formelya-front', 'FormelyaFront', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('formelya_public'),
            'formId' => (int) $form->id,
            'token' => $entry ? $entry->token : '',
            'publicBase' => Formelya_Core::public_url($form),
            'maxUploadMb' => (int) $global['max_upload_mb'],
            'messages' => [
                'required' => __('Merci de compléter les champs obligatoires.', 'formelya'),
                'saving' => __('Enregistrement…', 'formelya'),
                'saved' => __('Enregistré', 'formelya'),
                'error' => __('Une erreur est survenue. Merci de réessayer.', 'formelya'),
            ],
        ]);

        if ($entry && $entry->status === 'completed') {
            return self::completed_html($form, $settings);
        }

        $steps = self::build_steps($schema);
        if (!$steps) {
            $steps = [['title' => '', 'questions' => $schema]];
        }

        ob_start();
        ?>
        <div class="formelya-shell<?php echo $embedded ? ' is-embedded' : ''; ?>" style="--fy-accent:<?php echo esc_attr($settings['accent']); ?>;--fy-bg:<?php echo esc_attr($settings['background']); ?>;--fy-card:<?php echo esc_attr($settings['card']); ?>;--fy-text:<?php echo esc_attr($settings['text']); ?>;">
            <div class="formelya-card">
                <header class="formelya-header">
                    <div class="formelya-brand"><?php echo esc_html($global['brand_name']); ?></div>
                    <h1><?php echo esc_html($form->title); ?></h1>
                    <?php if ($form->description) : ?><p><?php echo nl2br(esc_html($form->description)); ?></p><?php endif; ?>
                </header>

                <?php if (!empty($settings['progress']) && count($steps) > 1) : ?>
                    <div class="formelya-progress"><span></span><small><b>1</b> / <?php echo count($steps); ?></small></div>
                <?php endif; ?>

                <form id="formelya-form" novalidate enctype="multipart/form-data">
                    <input type="text" name="website" class="fy-honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
                    <input type="hidden" name="form_id" value="<?php echo absint($form->id); ?>">
                    <input type="hidden" name="token" value="<?php echo esc_attr($entry ? $entry->token : ''); ?>">

                    <div class="formelya-steps">
                        <?php foreach ($steps as $step_index => $step) : ?>
                            <section class="formelya-step<?php echo $step_index === 0 ? ' is-active' : ''; ?>" data-step="<?php echo absint($step_index); ?>">
                                <?php if ($step['title'] !== '') : ?><h2><?php echo esc_html($step['title']); ?></h2><?php endif; ?>
                                <?php foreach ($step['questions'] as $question) : ?>
                                    <?php echo self::field_html($question, $answers, $files); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php endforeach; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($global['privacy_text'] !== '') : ?>
                        <label class="fy-consent"><input type="checkbox" name="formelya_consent" value="1" required> <span><?php echo nl2br(esc_html($global['privacy_text'])); ?></span></label>
                    <?php endif; ?>

                    <div class="formelya-actions">
                        <button type="button" class="fy-btn fy-secondary" data-fy-prev hidden><?php echo esc_html__('Retour', 'formelya'); ?></button>
                        <div class="fy-save-state" aria-live="polite"></div>
                        <button type="button" class="fy-btn" data-fy-next><?php echo esc_html(count($steps) > 1 ? __('Continuer', 'formelya') : __('Valider mon questionnaire', 'formelya')); ?></button>
                        <button type="submit" class="fy-btn" data-fy-submit hidden><?php echo esc_html__('Valider mon questionnaire', 'formelya'); ?></button>
                    </div>
                </form>

                <?php if (!empty($settings['show_branding'])) : ?><div class="formelya-powered"><?php echo esc_html__('Propulsé par', 'formelya'); ?> <strong>Formelya</strong></div><?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function completed_html($form, $settings) {
        $message = $settings['success_message'] ?: __('Merci, votre questionnaire a bien été transmis.', 'formelya');
        return '<div class="formelya-shell" style="--fy-accent:' . esc_attr($settings['accent']) . ';--fy-bg:' . esc_attr($settings['background']) . ';--fy-card:' . esc_attr($settings['card']) . ';--fy-text:' . esc_attr($settings['text']) . ';"><div class="formelya-card formelya-complete"><div class="fy-check">✓</div><h1>' . esc_html__('Questionnaire transmis', 'formelya') . '</h1><p>' . nl2br(esc_html($message)) . '</p><span>' . esc_html($form->title) . '</span></div></div>';
    }

    private static function build_steps($schema) {
        $steps = [];
        $current = ['title' => '', 'questions' => []];

        foreach ($schema as $question) {
            if ($question['type'] === 'section') {
                if ($current['title'] !== '' || !empty($current['questions'])) {
                    $steps[] = $current;
                }
                $current = ['title' => $question['label'], 'questions' => []];
                continue;
            }
            $current['questions'][] = $question;
        }

        if ($current['title'] !== '' || !empty($current['questions'])) {
            $steps[] = $current;
        }

        return $steps;
    }

    private static function field_html($question, $answers, $files = []) {
        $id = $question['id'];
        $value = $answers[$id] ?? '';
        $condition = $question['condition'] ?? [];
        $condition_attr = '';
        if (!empty($condition['field'])) {
            $condition_attr = ' data-condition-field="' . esc_attr($condition['field']) . '" data-condition-operator="' . esc_attr($condition['operator']) . '" data-condition-value="' . esc_attr($condition['value']) . '"';
        }

        $has_existing_file = $question['type'] === 'file' && !empty($files[$id]);
        $required = !empty($question['required']) && !$has_existing_file ? ' required' : '';
        ob_start();
        ?>
        <div class="formelya-field" data-field-id="<?php echo esc_attr($id); ?>"<?php echo $condition_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <label class="formelya-label" for="fy-<?php echo esc_attr($id); ?>"><?php echo esc_html($question['label']); ?> <?php if (!empty($question['required'])) : ?><span class="fy-required">*</span><?php endif; ?></label>
            <?php if (!empty($question['help'])) : ?><div class="formelya-help"><?php echo esc_html($question['help']); ?></div><?php endif; ?>
            <?php
            switch ($question['type']) {
                case 'textarea':
                    echo '<textarea id="fy-' . esc_attr($id) . '" name="answers[' . esc_attr($id) . ']" rows="5"' . esc_attr($required) . '>' . esc_textarea((string) $value) . '</textarea>';
                    break;
                case 'email':
                case 'tel':
                case 'number':
                case 'date':
                case 'text':
                    echo '<input id="fy-' . esc_attr($id) . '" type="' . esc_attr($question['type']) . '" name="answers[' . esc_attr($id) . ']" value="' . esc_attr((string) $value) . '"' . esc_attr($required) . '>';
                    break;
                case 'select':
                    echo '<select id="fy-' . esc_attr($id) . '" name="answers[' . esc_attr($id) . ']"' . esc_attr($required) . '><option value="">' . esc_html__('Choisir…', 'formelya') . '</option>';
                    foreach ((array) $question['options'] as $option) {
                        echo '<option value="' . esc_attr($option) . '" ' . selected((string) $value, $option, false) . '>' . esc_html($option) . '</option>';
                    }
                    echo '</select>';
                    break;
                case 'radio':
                    echo '<div class="fy-choices">';
                    foreach ((array) $question['options'] as $i => $option) {
                        echo '<label><input type="radio" name="answers[' . esc_attr($id) . ']" value="' . esc_attr($option) . '" ' . checked((string) $value, $option, false) . ($required && $i === 0 ? ' required' : '') . '><span>' . esc_html($option) . '</span></label>';
                    }
                    echo '</div>';
                    break;
                case 'checkbox':
                    $selected = is_array($value) ? $value : [];
                    echo '<div class="fy-choices">';
                    foreach ((array) $question['options'] as $i => $option) {
                        echo '<label><input type="checkbox" name="answers[' . esc_attr($id) . '][]" value="' . esc_attr($option) . '" ' . checked(in_array($option, $selected, true), true, false) . ($required && $i === 0 ? ' data-required-group="1"' : '') . '><span>' . esc_html($option) . '</span></label>';
                    }
                    echo '</div>';
                    break;
                case 'rating':
                    echo '<div class="fy-rating">';
                    for ($rating = 0; $rating <= 10; $rating++) {
                        echo '<label><input type="radio" name="answers[' . esc_attr($id) . ']" value="' . absint($rating) . '" ' . checked((string) $value, (string) $rating, false) . ($required && $rating === 0 ? ' required' : '') . '><span>' . absint($rating) . '</span></label>';
                    }
                    echo '</div>';
                    break;
                case 'file':
                    echo '<input id="fy-' . esc_attr($id) . '" type="file" name="files[' . esc_attr($id) . ']"' . esc_attr($required) . '>';
                    if ($has_existing_file) {
                        $existing_name = $files[$id][0]['name'] ?? __('Fichier déjà envoyé', 'formelya');
                        echo '<div class="fy-file-existing">✓ ' . esc_html($existing_name) . '</div>';
                    }
                    echo '<div class="fy-file-note">' . esc_html__('JPG, PNG, WEBP, PDF, DOC ou DOCX.', 'formelya') . '</div>';
                    break;
            }
            ?>
            <div class="fy-field-error" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}
