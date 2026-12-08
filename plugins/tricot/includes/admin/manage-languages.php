<?php
if (!defined('ABSPATH')) {
    exit;
}


/**
 * Gère le tableau de bord principal pour la gestion des traductions
 */
class Tricot_Admin_Manage_Languages
{

    private $switcher_options;
    private $automatic_options;

    /**
     * Constructeur
     */
    public function __construct()
    {

        global $tricot;

        $this->automatic_options = $tricot->automatic_options();
    }

    private function validate_automatic_options($input)
    {
        global $tricot;
        $auto = $tricot->license->can("auto");

        $validated = array();

        $validated["post_type"]["post"] = isset($input["post_type"]) && in_array("post", $input["post_type"]) && $auto;
        $validated["post_type"]["page"] = isset($input["post_type"]) && in_array("page", $input["post_type"]) && $auto;

        $custom_post_types = get_post_types(array(
                'public' => true,
                '_builtin' => false
        ), 'names');

        global $tricot;
        foreach ($tricot->ui_excluded_post_types() as $excluded) {
            unset($custom_post_types[$excluded]);
        }
        foreach ($custom_post_types as $post_type) {
            $validated["post_type"][$post_type] = isset($input["post_type"]) && in_array($post_type, $input["post_type"]) && $auto;
        }
        $validated["seo"] = isset($input['seo']) && $auto;
        $validated["media_meta"] = isset($input['media_meta']) && $auto;


        return $validated;
    }


    /**
     * Affiche le tableau de bord
     */
    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'tricot'));
        }
        $this->get_html();
    }

    public function save()
    {

        global $tricot;
        $has_updated = false;
        $languages_supported = $tricot->languages_supported();
        $auto = $tricot->license->can("auto");

        $succes = "";
        if (isset($_POST['tricot_automatic_options_submit']) && check_admin_referer('tricot_automatic_options_nonce', 'tricot_automatic_options_nonce')) {
            //Sanitized only in_array check
            // phpcs:ignore
            $this->automatic_options = $this->validate_automatic_options($_POST["automatic_options"]);
            update_option('tricot_automatic_options', $this->automatic_options);
        }
        if (isset($_POST['tricot_manage_languages_submit']) && check_admin_referer('tricot_manage_languages_nonce', 'tricot_manage_languages_nonce')) {

            // phpcs:ignore
            if (isset($_POST['active_languages'])) {
                $active_languages = $tricot->langues_actives();
                $save_active_languages = [];
                $save_active_languages[$tricot->default_language] = $active_languages[$tricot->default_language];
                $new_language = false;
                // phpcs:ignore
                foreach ($_POST['active_languages'] as $code => $fields) {
                    $code = sanitize_text_field(wp_unslash($code));
                    $new_language = $new_language || !isset($active_languages[$code]);
                    $save_active_languages[$code] = array("name" => "", "locale" => "", "date_format" => "", "time_format" => "", "code_type" => "", "public" => false, "auto" => false);
                    foreach ($fields as $field => $value) {
                        if (in_array($field, array("name", "locale", "date_format", "time_format", "code_type", "public", "auto"))) {
                            $save_active_languages[$code][sanitize_text_field(wp_unslash($field))] = sanitize_text_field(wp_unslash($value));
                        }
                    }

                    if (isset($save_active_languages[$code]["code_type"]) && isset($languages_supported[$save_active_languages[$code]["code_type"]])) {
                        $save_active_languages[$code]["native_name"] = $languages_supported[$save_active_languages[$code]["code_type"]]["name"];
                        if (!$auto) {
                            $save_active_languages[$code]["auto"] = false;
                        }
                    } else {
                        $save_active_languages[$code]["native_name"] = $save_active_languages[$code]["name"];
                        $save_active_languages[$code]["auto"] = false;
                    }

                }
            }

            update_option('tricot_active_languages', $save_active_languages);
            $tricot->langues_actives(true);
            flush_rewrite_rules(false);
            $tricot->api->send_active_languages();
            $tricot->admin->install_language_and_load_textdomain();
            // add_action('after_setup_theme', array($this, 'install_language_and_load_textdomain'));

            wp_safe_redirect(admin_url("/admin.php?page=tricot-manage-languages&notice=save" . (($new_language) ? "&new" : "")));
            exit;

            $has_updated = true;
        }
    }

    /**
     * Retourne le HTML du dashboard
     *
     * @return string HTML du tableau de bord
     */
    private
    function get_html()
    {

        global $tricot;
        $auto = $tricot->license->can("auto");
        $languages_supported = $tricot->languages_supported();
        $active_languages = $tricot->langues_actives(true);

        ?>

        <div class="tricot-dashboard tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Language management', 'tricot'); ?></h1>
                <div class="right"></div>
            </div>

            <div class="tricot-header-fill"></div>
            <?php
            $tricot->dom->warning_dom_missing();
            ?>
            <?php
            if (isset($notice)) {
                ?>
                <div class="notice notice-<?php echo $has_updated ? "success" : "danger" ?>">
                    <?php echo esc_html($notice); ?>
                </div><br/><br/>
                <?php
            }
            ?>

            <h1><?php echo esc_html__('Website languages', 'tricot'); ?></h1>
            <div class="tricot-settings-box">

                <form method="post" action="">
                    <?php wp_nonce_field('tricot_manage_languages_nonce', 'tricot_manage_languages_nonce'); ?>

                    <div class="tricot-table-container">
                        <table class="tricot-table">
                            <thead>
                            <tr>
                                <th scope="row" style="width: 200px"><?php esc_html_e('Language', 'tricot'); ?></th>
                                <th scope="row" style="width: 50px"><?php esc_html_e('Code', 'tricot'); ?></th>
                                <th scope="row" style="width: 200px"><?php esc_html_e('Name displayed', 'tricot'); ?></th>

                                <th scope="row"  style="width: 80px"><?php esc_html_e('Locale', 'tricot'); ?></th>
                                <th scope="row" style="width: 250px"><?php esc_html_e('Date format', 'tricot'); ?></th>
                                <th scope="row" style="width: 150px"><?php esc_html_e('Time format', 'tricot'); ?></th>

                                <th scope="row"  style="width: 80px"><?php esc_html_e('Public', 'tricot'); ?></th>
                                <th scope="row"  style="width: 80px"><?php esc_html_e('Automatic translation', 'tricot'); ?></th>
                                <th class="column-actions"  style="width: 50px"></th>
                            </tr>
                            </thead>
                            <tbody id="tricot-active-languages-body">
                            <?php foreach ($active_languages as $key => $langue) {
                                if ($key == $tricot->default_language) {
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html($langue["native_name"]); ?>
                                            (<?php esc_html_e('default', 'tricot'); ?>)
                                        </td>
                                        <td><?php echo esc_html($key); ?></td>
                                        <td><input type="text"
                                                   name="active_languages[<?php echo esc_html($key) ?>][name]"
                                                   value="<?php echo esc_attr($langue["name"]); ?>"></td>

                                        <td><input type="text" value="<?php echo esc_attr($langue["locale"]); ?>"
                                                   class="disabled" disabled></td>
                                        <td>
                                            <select class="disabled" disabled>
                                                <!-- Formats textuels avec nom de mois -->
                                                <option value="j F Y" <?php selected($langue["date_format"] == "j F Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j F Y")); ?> (j F Y)
                                                </option>
                                                <option value="F j, Y" <?php selected($langue["date_format"] == "F j, Y"); ?>>
                                                    <?php echo esc_html(date_i18n("F j, Y")); ?> (F j, Y)
                                                </option>
                                                <option value="j. F Y" <?php selected($langue["date_format"] == "j. F Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j. F Y")); ?> (j. F Y)
                                                </option>
                                                <option value="Y. F j." <?php selected($langue["date_format"] == "Y. F j."); ?>>
                                                    <?php echo esc_html(date_i18n("Y. F j.")); ?> (Y. F j.)
                                                </option>
                                                <option value="j F, Y" <?php selected($langue["date_format"] == "j F, Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j F, Y")); ?> (j F, Y)
                                                </option>
                                                <!-- Formats numériques -->
                                                <option value="Y-m-d" <?php selected($langue["date_format"] == "Y-m-d"); ?>>
                                                    <?php echo esc_html(date_i18n("Y-m-d")); ?> (Y-m-d)
                                                </option>
                                                <option value="d-m-Y" <?php selected($langue["date_format"] == "d-m-Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d-m-Y")); ?> (d-m-Y)
                                                </option>
                                                <option value="d/m/Y" <?php selected($langue["date_format"] == "d/m/Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d/m/Y")); ?> (d/m/Y)
                                                </option>
                                                <option value="m/d/Y" <?php selected($langue["date_format"] == "m/d/Y"); ?>>
                                                    <?php echo esc_html(date_i18n("m/d/Y")); ?> (m/d/Y)
                                                </option>
                                                <option value="Y/m/d" <?php selected($langue["date_format"] == "Y/m/d"); ?>>
                                                    <?php echo esc_html(date_i18n("Y/m/d")); ?> (Y/m/d)
                                                </option>
                                                <option value="d.m.Y" <?php selected($langue["date_format"] == "d.m.Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d.m.Y")); ?> (d.m.Y)
                                                </option>
                                                <option value="j. n. Y" <?php selected($langue["date_format"] == "j. n. Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j. n. Y")); ?> (j. n. Y)
                                                </option>
                                                <option value="j.n.Y" <?php selected($langue["date_format"] == "j.n.Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j.n.Y")); ?> (j.n.Y)
                                                </option>
                                                <!-- Formats asiatiques -->
                                                <option value="Y年n月j日" <?php selected($langue["date_format"] == "Y年n月j日"); ?>>
                                                    <?php echo esc_html(date_i18n("Y年n月j日")); ?> (Y年n月j日)
                                                </option>
                                                <option value="Y년 n월 j일" <?php selected($langue["date_format"] == "Y년 n월 j일"); ?>>
                                                    <?php echo esc_html(date_i18n("Y년 n월 j일")); ?> (Y년 n월 j일)
                                                </option>
                                            </select>
                                        </td>
                                        <td>
                                        <select class="disabled" disabled>
                                            <option value="H:i" <?php selected($langue["time_format"] == "H:i"); ?>>
                                                <?php echo esc_html(date_i18n("H:i")); ?> (H:i)
                                            </option>
                                            <option value="G\hi" <?php selected($langue["time_format"] == "G\hi"); ?>>
                                                <?php echo esc_html(date_i18n("G\hi")); ?> (G\hi)
                                            </option>
                                            <option value="g:i A" <?php selected($langue["time_format"] == "g:i A"); ?>>
                                                <?php echo esc_html(date_i18n("g:i A")); ?> (g:i A)
                                            </option>
                                        </select></td>
                                        <td></td>
                                        <td class="autotranslation  <?php if (!$auto) echo "section-disabled" ?>">
                                            <?php if (!$auto) { ?>
                                                <div class="pro_only">
                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                         xmlns:xlink="http://www.w3.org/1999/xlink"
                                                         width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                                                        <g>
                                                            <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                                  transform="translate(0)" fill="#141443"/>
                                                            <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                                  transform="translate(-127.787 -250.141)"
                                                                  fill="#cbe2fe"/>
                                                        </g>
                                                    </svg>
                                                    <a href="<?php echo esc_url(TRICOT_WP_URL . "/changementdelicence/") ?>"
                                                       target="_blank"><?php esc_html_e('Upgrade to a PRO or PREMIUM subscription', 'tricot'); ?></a>
                                                </div>
                                            <?php } ?>
                                        </td>
                                        <td></td>
                                    </tr>
                                    <?php
                                } else {

                                    ?>
                                    <tr id="row-<?php echo esc_attr($key) ?>">
                                        <td><?php echo esc_html($langue["native_name"]); ?>
                                            <input type="hidden"
                                                   name="active_languages[<?php echo esc_attr($key) ?>][code_type]"
                                                   value="<?php echo esc_attr($langue["code_type"]) ?>">
                                        </td>
                                        <td><?php echo esc_html($key) ?></td>
                                        <td><input type="text"
                                                   name="active_languages[<?php echo esc_attr($key) ?>][name]"
                                                   value="<?php echo esc_attr($langue["name"]) ?>" required></td>

                                        <td><input type="text"
                                                   name="active_languages[<?php echo esc_attr($key) ?>][locale]"
                                                   value="<?php echo esc_attr($langue["locale"]) ?>" required></td>
                                        <td>
                                            <select name="active_languages[<?php echo esc_attr($key) ?>][date_format]">
                                                <!-- Formats textuels avec nom de mois -->
                                                <option value="j F Y" <?php selected($langue["date_format"] == "j F Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j F Y")); ?> (j F Y)
                                                </option>
                                                <option value="F j, Y" <?php selected($langue["date_format"] == "F j, Y"); ?>>
                                                    <?php echo esc_html(date_i18n("F j, Y")); ?> (F j, Y)
                                                </option>
                                                <option value="j. F Y" <?php selected($langue["date_format"] == "j. F Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j. F Y")); ?> (j. F Y)
                                                </option>
                                                <option value="Y. F j." <?php selected($langue["date_format"] == "Y. F j."); ?>>
                                                    <?php echo esc_html(date_i18n("Y. F j.")); ?> (Y. F j.)
                                                </option>
                                                <option value="j F, Y" <?php selected($langue["date_format"] == "j F, Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j F, Y")); ?> (j F, Y)
                                                </option>
                                                <!-- Formats numériques -->
                                                <option value="Y-m-d" <?php selected($langue["date_format"] == "Y-m-d"); ?>>
                                                    <?php echo esc_html(date_i18n("Y-m-d")); ?> (Y-m-d)
                                                </option>
                                                <option value="d-m-Y" <?php selected($langue["date_format"] == "d-m-Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d-m-Y")); ?> (d-m-Y)
                                                </option>
                                                <option value="d/m/Y" <?php selected($langue["date_format"] == "d/m/Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d/m/Y")); ?> (d/m/Y)
                                                </option>
                                                <option value="m/d/Y" <?php selected($langue["date_format"] == "m/d/Y"); ?>>
                                                    <?php echo esc_html(date_i18n("m/d/Y")); ?> (m/d/Y)
                                                </option>
                                                <option value="Y/m/d" <?php selected($langue["date_format"] == "Y/m/d"); ?>>
                                                    <?php echo esc_html(date_i18n("Y/m/d")); ?> (Y/m/d)
                                                </option>
                                                <option value="d.m.Y" <?php selected($langue["date_format"] == "d.m.Y"); ?>>
                                                    <?php echo esc_html(date_i18n("d.m.Y")); ?> (d.m.Y)
                                                </option>
                                                <option value="j. n. Y" <?php selected($langue["date_format"] == "j. n. Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j. n. Y")); ?> (j. n. Y)
                                                </option>
                                                <option value="j.n.Y" <?php selected($langue["date_format"] == "j.n.Y"); ?>>
                                                    <?php echo esc_html(date_i18n("j.n.Y")); ?> (j.n.Y)
                                                </option>
                                                <!-- Formats asiatiques -->
                                                <option value="Y年n月j日" <?php selected($langue["date_format"] == "Y年n月j日"); ?>>
                                                    <?php echo esc_html(date_i18n("Y年n月j日")); ?> (Y年n月j日)
                                                </option>
                                                <option value="Y년 n월 j일" <?php selected($langue["date_format"] == "Y년 n월 j일"); ?>>
                                                    <?php echo esc_html(date_i18n("Y년 n월 j일")); ?> (Y년 n월 j일)
                                                </option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="active_languages[<?php echo esc_attr($key) ?>][time_format]">
                                                <option value="H:i" <?php selected($langue["time_format"] == "H:i"); ?>>
                                                    <?php echo esc_html(date_i18n("H:i")); ?> (H:i)
                                                </option>
                                                <option value="G\hi" <?php selected($langue["time_format"] == "G\hi"); ?>>
                                                    <?php echo esc_html(date_i18n("G\hi")); ?> (G\hi)
                                                </option>
                                                <option value="g:i A" <?php selected($langue["time_format"] == "g:i A"); ?>>
                                                    <?php echo esc_html(date_i18n("g:i A")); ?> (g:i A)
                                                </option>
                                            </select></td>

                                        <td><label class="tricot-switch">
                                                <input type="checkbox"
                                                       name="active_languages[<?php echo esc_attr($key) ?>][public]"
                                                       value="1"
                                                        <?php checked(isset($langue['public']) ? $langue['public'] : true); ?> >
                                                <span class="slider round"></span>
                                            </label></td>

                                        <td class="autotranslation  <?php if (!$auto) echo "section-disabled" ?>">
                                            <?php if (!$auto) { ?>
                                                <div class="pro_only">
                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                         xmlns:xlink="http://www.w3.org/1999/xlink"
                                                         width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                                                        <g>
                                                            <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                                  transform="translate(0)" fill="#141443"/>
                                                            <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                                  transform="translate(-127.787 -250.141)"
                                                                  fill="#cbe2fe"/>
                                                        </g>
                                                    </svg>
                                                </div>
                                            <?php } ?>
                                            <?php if (isset($languages_supported[$langue["code_type"]])) { ?>
                                                <label
                                                        class="tricot-switch">
                                                <input type="checkbox"
                                                       name="active_languages[<?php echo esc_attr($key) ?>][auto]"
                                                       value="1" <?php if (!$auto) echo "disabled checked" ?>
                                                        <?php checked(isset($langue['auto']) && $auto ? $langue['auto'] : $auto); ?> >
                                                <span class="slider round"></span>
                                                </label><?php } ?></td>

                                        <td class="column-actions">
                                            <div class="action-buttons">
                                                <button type="button" class="action-button delete-langue"
                                                        data-lang="<?php echo esc_attr($key) ?>"
                                                        title="<?php esc_html_e('Delete', 'tricot'); ?>">
                                                    <i class="material-icons">delete</i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>

                            <?php } ?>
                            </tbody>
                        </table>
                        <!-- Template pour les lignes du tableau (utilisé par JavaScript) -->
                        <script type="text/template" id="tricot-add-lang-row-template">
                            <tr id="row-{{lang_code}}">
                                <td>{{lang_code_name}} <input type="hidden"
                                                              name="active_languages[{{lang_code}}][code_type]"
                                                              value="{{lang_code_type}}"></td>
                                <td>{{lang_code}}</td>
                                <td><input type="text" name="active_languages[{{lang_code}}][name]"
                                           value="{{lang_name}}" required>
                                </td>
                                <td><input type="text" name="active_languages[{{lang_code}}][locale]"
                                           value="{{lang_locale}}" required></td>
                                <td><select class="{{lang_code}}_date_format"  name="active_languages[{{lang_code}}][date_format]">
                                        <!-- Formats textuels avec nom de mois -->
                                        <option value="j F Y">
                                            <?php echo esc_html(date_i18n("j F Y")); ?> (j F Y)
                                        </option>
                                        <option value="F j, Y">
                                            <?php echo esc_html(date_i18n("F j, Y")); ?> (F j, Y)
                                        </option>
                                        <option value="j. F Y">
                                            <?php echo esc_html(date_i18n("j. F Y")); ?> (j. F Y)
                                        </option>
                                        <option value="Y. F j.">
                                            <?php echo esc_html(date_i18n("Y. F j.")); ?> (Y. F j.)
                                        </option>
                                        <option value="j F, Y">
                                            <?php echo esc_html(date_i18n("j F, Y")); ?> (j F, Y)
                                        </option>
                                        <!-- Formats numériques -->
                                        <option value="Y-m-d">
                                            <?php echo esc_html(date_i18n("Y-m-d")); ?> (Y-m-d)
                                        </option>
                                        <option value="d-m-Y">
                                            <?php echo esc_html(date_i18n("d-m-Y")); ?> (d-m-Y)
                                        </option>
                                        <option value="d/m/Y">
                                            <?php echo esc_html(date_i18n("d/m/Y")); ?> (d/m/Y)
                                        </option>
                                        <option value="m/d/Y">
                                            <?php echo esc_html(date_i18n("m/d/Y")); ?> (m/d/Y)
                                        </option>
                                        <option value="Y/m/d">
                                            <?php echo esc_html(date_i18n("Y/m/d")); ?> (Y/m/d)
                                        </option>
                                        <option value="d.m.Y">
                                            <?php echo esc_html(date_i18n("d.m.Y")); ?> (d.m.Y)
                                        </option>
                                        <option value="j. n. Y">
                                            <?php echo esc_html(date_i18n("j. n. Y")); ?> (j. n. Y)
                                        </option>
                                        <option value="j.n.Y">
                                            <?php echo esc_html(date_i18n("j.n.Y")); ?> (j.n.Y)
                                        </option>
                                        <!-- Formats asiatiques -->
                                        <option value="Y年n月j日">
                                            <?php echo esc_html(date_i18n("Y年n月j日")); ?> (Y年n月j日)
                                        </option>
                                        <option value="Y년 n월 j일">
                                            <?php echo esc_html(date_i18n("Y년 n월 j일")); ?> (Y년 n월 j일)
                                        </option>
                                    </select>
                                </td>
                                <td><select class="{{lang_code}}_time_format" name="active_languages[{{lang_code}}][time_format]">
                                        <option value="H:i">
                                            <?php echo esc_html(date_i18n("H:i")); ?> (H:i)
                                        </option>
                                        <option value="G\hi">
                                            <?php echo esc_html(date_i18n("G\hi")); ?> (G\hi)
                                        </option>
                                        <option value="g:i A">
                                            <?php echo esc_html(date_i18n("g:i A")); ?> (g:i A)
                                        </option>
                                    </select></td>
                                <td><label class="tricot-switch">
                                        <input type="checkbox"
                                               name="active_languages[{{lang_code}}][public]"
                                               value="1" checked>
                                        <span class="slider round"></span>
                                    </label></td>
                                <td class="autotranslation <?php if (!$auto) echo "section-disabled" ?>">
                                    <?php if (!$auto) { ?>
                                        <div class="pro_only">
                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                 xmlns:xlink="http://www.w3.org/1999/xlink"
                                                 width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                                                <g>
                                                    <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                          transform="translate(0)" fill="#141443"/>
                                                    <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                                          transform="translate(-127.787 -250.141)"
                                                          fill="#cbe2fe"/>
                                                </g>
                                            </svg>
                                        </div>
                                    <?php } ?>
                                    <label class="tricot-switch"
                                           {{lang_auto}}>
                                        <input type="checkbox"
                                               name="active_languages[{{lang_code}}][auto]"
                                               value="1" <?php echo (!$auto) ? "disabled checked" : "checked"; ?>>
                                        <span class="slider round"></span>
                                    </label></td>
                                <td class="column-actions">
                                    <div class="action-buttons">
                                        <button type="button" class="action-button delete-langue"
                                                data-id="{{lang_code}}"
                                                title="<?php esc_html_e('Delete', 'tricot'); ?>">
                                            <i class="material-icons">delete</i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </script>
                    </div>
                    <div class="langue-btns">
                        <a href="javscript:void(0);" class="add_langue btn-modal" data-modal="tricot-add-lang-modal"
                           id="add_langue"><?php esc_html_e('Add a language', 'tricot'); ?> +</a>

                        <input type="submit" name="tricot_manage_languages_submit" class="tricot-button primary"
                               value="<?php esc_html_e('Save', 'tricot'); ?>">
                    </div>
                </form>
            </div>

            <div style="height: 50px"></div>
            <div class="flex-content">
                <div class="col-content">
                    <h1><?php echo esc_html__('AI-powered machine translation', 'tricot'); ?></h1>
                    <div class="tricot-settings-box <?php if (!$auto) echo "section-disabled" ?>">
                        <?php if (!$auto) { ?>
                            <div class="pro_only">
                                <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                     width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                                    <g>
                                        <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                              transform="translate(0)" fill="#141443"/>
                                        <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                              transform="translate(-127.787 -250.141)" fill="#cbe2fe"/>
                                    </g>
                                </svg>
                                <p><?php esc_html_e('Enjoy the full power of Tricot by upgrading to a paid subscription', 'tricot'); ?></p>
                                <a href="<?php echo esc_url(TRICOT_WP_URL . "/changementdelicence/") ?>"
                                   target="_blank"><?php esc_html_e('Upgrade to a PRO or PREMIUM subscription', 'tricot'); ?></a>
                            </div>
                        <?php } ?>
                        <form method="post" action="">

                            <?php wp_nonce_field('tricot_automatic_options_nonce', 'tricot_automatic_options_nonce'); ?>
                            <div class="flex-content">
                                <div class="col-content">
                                    <div class="card-bulle card-bulle-jaune">
                                        <p>
                                            <b><?php echo esc_html__('Automatic translation', 'tricot'); ?></b><br/><?php esc_html_e('With the PRO and PREMIUM subscriptions, Tricot generates an automatic translation of your content as soon as it is detected.', 'tricot'); ?>
                                        </p>
                                        <p><?php esc_html_e('The translation will be performed instantly for the selected content and languages.', 'tricot'); ?></p>
                                        <p>
                                            <b><?php echo esc_html__('This feature uses your credits.', 'tricot'); ?></b>
                                        </p>

                                    </div>
                                </div>

                                <div class="col-content">
                                    <h3><?php esc_html_e('Type of content to be translated automatically', 'tricot'); ?></h3>

                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="checkbox" name="automatic_options[post_type][]"
                                                   class="tricot-checkbox tricot-post-type"
                                                   value="post" <?php if (!$auto) echo "disabled checked" ?>
                                                    <?php checked(isset($this->automatic_options['post_type']['post']) && $auto && $this->automatic_options['post_type']['post'], true); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Articles', 'tricot'); ?></span>
                                    </div>

                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="checkbox" name="automatic_options[post_type][]"
                                                   class="tricot-checkbox tricot-post-type"
                                                   value="page" <?php if (!$auto) echo "disabled checked" ?>
                                                    <?php checked(isset($this->automatic_options['post_type']['page']) && $auto && $this->automatic_options['post_type']['page'], true); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Pages', 'tricot'); ?></span>
                                    </div>
                                    <?php
                                    global $tricot;
                                    $custom_post_types = get_post_types(array(
                                            'public' => true,
                                            '_builtin' => false
                                    ), 'names');

                                    foreach ($tricot->ui_excluded_post_types() as $excluded) {
                                        unset($custom_post_types[$excluded]);
                                    }
                                    foreach ($custom_post_types as $post_type) {
                                        $postType = get_post_type_object($post_type);


                                        if ($postType) {
                                            $type = esc_html($postType->labels->name);
                                        } else {
                                            $type = esc_html($post_type);
                                        }
                                        ?>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="checkbox" name="automatic_options[post_type][]"
                                                       class="tricot-checkbox tricot-post-type"
                                                       value="<?php echo esc_attr($post_type) ?>" <?php if (!$auto) echo "disabled checked" ?>
                                                        <?php checked(isset($this->automatic_options['post_type'][$post_type]) && $auto && $this->automatic_options['post_type'][$post_type], true); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php echo esc_html($type) ?></span>
                                        </div>
                                    <?php } ?>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="checkbox" name="automatic_options[seo]"
                                                   class="tricot-checkbox tricot-post-type"
                                                   value="seo" <?php if (!$auto) echo "disabled checked" ?>
                                                    <?php checked($this->automatic_options['seo'] && $auto, true); ?>
                                            >
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('SEO content', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="checkbox" name="automatic_options[media_meta]"
                                                   class="tricot-checkbox tricot-post-type"
                                                   value="media_meta" <?php if (!$auto) echo "disabled" ?>
                                                    <?php checked(!empty($this->automatic_options['media_meta']) && $auto, true); ?>
                                            >
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Media metadata (title, alt, caption, description)', 'tricot'); ?></span>
                                    </div>
                                </div>

                            </div>

                            <div class="">
                                <input type="submit" name="tricot_automatic_options_submit"
                                       class="tricot-button primary"
                                       value="<?php esc_html_e('Save', 'tricot'); ?>">
                            </div>
                        </form>
                    </div>
                </div>
                <div class="col-content">
                    <h1><?php echo esc_html__('Content detection', 'tricot'); ?></h1>
                    <div class="tricot-settings-box">
                        <div class="card-bulle card-bulle-bleu">
                            <p>
                                <b><?php echo esc_html__('Manual detection process', 'tricot'); ?></b><br/><?php esc_html_e('To translate your existing website, Tricot must first analyze and catalog all of your current content. This initial discovery process will identify the pages, articles, and elements to be translated, which will then appear in your validation table. ', 'tricot'); ?>
                            </p>
                            <p><?php esc_html_e('You can manually restart this analysis at any time from this utility—particularly useful when adding a new language, after adding credits to your account, or simply to ensure that all your content is detected. ', 'tricot'); ?></p>
                            <p>
                                <b><?php echo esc_html__('Automatic detection', 'tricot'); ?></b><br/><?php esc_html_e('Once the configuration is complete, any new content will be automatically detected and added to the translation system. No manual intervention is required—your validation table will always remain up to date with your latest publications.', 'tricot'); ?>
                            </p>
                        </div>
                        <div id="indexation-options">
                            <i class="material-icons tricot-rotate">rotate_right</i>
                            <span id="indexation-pourcentage"></span>
                            <button type="button" id="indexation-start"
                                    class="tricot-button primary"> <?php echo esc_html__('Start the detection process', 'tricot'); ?></button>
                        </div>
                    </div>

                </div>
            </div>
            <div style="height: 50px"></div>


            <!-- Tableau des résultats d'indexation -->
            <div class="tricot-card translation-status-card">
                <div class="card-content">
                    <h3><?php esc_html_e('Translation status by page', 'tricot'); ?></h3>

                    <div class="tricot-table-container">
                        <table class="tricot-table" id="translation-status-table">
                            <thead>
                            <tr>
                                <th class="column-url sortable"
                                    data-column="url"><?php esc_html_e('URL', 'tricot'); ?></th>
                                <th class="column-language sortable"
                                    data-column="language"><?php esc_html_e('Language', 'tricot'); ?></th>
                                <th class="column-type sortable"
                                    data-column="type"><?php esc_html_e('Type', 'tricot'); ?></th>
                                <th class="column-status sortable"
                                    data-column="status"><?php esc_html_e('Status', 'tricot'); ?></th>
                                <th class="column-percentage sortable"
                                    data-column="percentage"><?php esc_html_e('Validation', 'tricot'); ?></th>
                                <th class="column-strings"><?php esc_html_e('Validated/Total', 'tricot'); ?></th>
                                <th class="column-date sortable"
                                    data-column="date"><?php esc_html_e('Latest analysis', 'tricot'); ?></th>
                                <th class="column-actions"><?php esc_html_e('Actions', 'tricot'); ?></th>
                            </tr>
                            </thead>
                            <tbody id="translation-status-body">
                            <tr>
                                <td colspan="8" class="no-results">
                                    <div class="empty-state">
                                        <i class="material-icons">info</i>
                                        <p><?php esc_html_e('No data available. Run an analysis to see the status of translations.', 'tricot'); ?></p>
                                    </div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="tricot-pagination-container">
                        <div class="items-count" id="status-count-display"></div>
                        <div class="pagination" id="status-pagination"></div>
                    </div>
                </div>
            </div>

            <!-- Template pour les lignes du tableau d'état -->
            <script type="text/template" id="status-row-template">
                <tr data-url="{{url}}" data-lang="{{language}}" data-type="{{type}}" class="{{row_class}}">
                    <td class="column-url">
                        <div class="url-cell">{{url_display}}</div>
                    </td>
                    <td class="column-language">
                        <span class="lang-tag">{{language}}</span>
                    </td>
                    <td class="column-type">
                        <span class="type-tag">{{type_display}}</span>
                    </td>
                    <td class="column-status">
                        <span class="status-tag {{status_class}}">{{status_display}}</span>
                    </td>
                    <td class="column-percentage">
                        <div class="percentage-bar-container">
                            <div class="percentage-bar" style="width: {{percentage}}%"></div>
                            <span class="percentage-text">{{percentage}}%</span>
                        </div>
                    </td>
                    <td class="column-strings">
                        <span class="strings-count">{{validated_strings}}/{{total_strings}}</span>
                    </td>
                    <td class="column-date">
                        <span class="date-display">{{date_display}}</span>
                    </td>
                    <td class="column-actions">
                        <div class="action-buttons">
                            <a href="{{url}}" target="_blank" class="action-icon"
                               title="<?php esc_html_e('Visit page', 'tricot'); ?>">
                                <i class="material-icons">visibility</i>
                            </a>
                            <button type="button" class="action-icon reindex-url" data-source="{{source_id}}"
                                    title="<?php esc_html_e('Reanalyze this page', 'tricot'); ?>">
                                <i class="material-icons">refresh</i>
                            </button>
                        </div>
                    </td>
                </tr>
            </script>

        </div>


        <div id="tricot-add-lang-modal" class="tricot-modal">
            <div class="tricot-modal-content">
                <span class="tricot-modal-close"><img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg"
                                                      class="close"/>
                             </span>
                <div class="tricot-modal-body">
                    <h3><?php esc_html_e('Add a language', 'tricot'); ?></h3>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Language', 'tricot'); ?></th>
                            <td>
                                <select id="predifined_lang"></select>
                            </td>
                        </tr>
                        <tr id="other_lang" style="display: none">
                            <th scope="row"><?php esc_html_e('Language code (2&nbsp;to&nbsp;3 characters)', 'tricot'); ?></th>
                            <td>
                                <input id="code_lang" type="text" placeholder="fr" minlength="2" maxlength="3">
                                <p><?php esc_html_e('Please note that a customized language cannot benefit from automatic translation features.', 'tricot'); ?></p>
                            </td>
                        </tr>
                    </table>

                    <p class="message_add_langue" style="color:#f00"></p>
                </div>
                <div class="tricot-modal-footer">
                    <button class="tricot-button primary tricot-modal-button-ok">
                        <?php echo esc_html__("Add language", "tricot") ?>
                    </button>
                </div>
            </div>
        </div>

        <div id="tricot-indexafterchange-modal" class="tricot-modal">
            <div class="tricot-modal-content">
                        <span class="tricot-modal-close"><img
                                    src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg"
                                    class="close"/>
                                     </span>
                <div class="tricot-modal-body">
                    <h3><?php esc_html_e('Have you configured a new language?', 'tricot'); ?></h3>
                    <p>
                        <b><?php echo esc_html__('Remember to run a content detection!', 'tricot'); ?></b><br/><?php esc_html_e('Content detection allows Tricot to update your validation table. This step is also necessary to generate an automatic translation when the feature is enabled.', 'tricot'); ?>
                    </p>
                </div>
                <div class="tricot-modal-footer">
                    <button type="button" id="indexation-start-afterchange"
                            class="tricot-button primary"> <?php echo esc_html__('Start the detection process', 'tricot'); ?></button>
                </div>
            </div>
        </div>

        <!-- Template pour la notification -->
        <div id="tricot-notification" class="tricot-notification" style="display: none;">
            <div class="notification-content">
                <i class="material-icons notification-icon">check_circle</i>
                <span class="notification-message"></span>
            </div>
            <button class="close-notification">
                <i class="material-icons">close</i>
            </button>
        </div>
        <?php

    }

}
