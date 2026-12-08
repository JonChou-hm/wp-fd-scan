<?php
if (! defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="fields">
    <h1 class="wp-heading-inline"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></h1>
    <hr class="wp-header-end" />
    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/subscribers-tabs.php'; ?>

    <div id="maildroppa-fields-result" class="maildroppa-result" aria-live="polite"></div>

    <div class="maildroppa-layout-form-table">
        <div class="maildroppa-layout-form-table__form">
            <div class="maildroppa-box" id="maildroppa-field-editor-panel">
                <div class="maildroppa-box__body">
                    <h2 class="maildroppa-audience-form-title" id="maildroppa-field-editor-title"><?php echo esc_html__('Add New Field', 'maildroppa'); ?></h2>
                    <p class="maildroppa-box__intro"><?php echo esc_html__('Store extra information about subscribers, like a birthday or customer number.', 'maildroppa'); ?></p>

                    <form id="maildroppa-field-editor-form" class="maildroppa-audience-form" aria-labelledby="maildroppa-field-editor-title">
                        <input type="hidden" name="id" value="" />

                        <div class="maildroppa-audience-form__field">
                            <label for="maildroppa-field-name"><?php echo esc_html__('Name', 'maildroppa'); ?></label>
                            <input type="text" name="name" id="maildroppa-field-name" class="widefat" placeholder="<?php echo esc_attr__('e.g. Birthday', 'maildroppa'); ?>" required />
                            <p class="maildroppa-audience-form__help" id="maildroppa-field-personalization" hidden>
                                <?php echo esc_html__('Personalization tag:', 'maildroppa'); ?>
                                <code class="maildroppa-code" id="maildroppa-field-personalization-tag"></code>
                            </p>
                        </div>

                        <div class="maildroppa-audience-form__field">
                            <label for="maildroppa-field-data-type"><?php echo esc_html__('Type', 'maildroppa'); ?></label>
                            <select name="fieldType" id="maildroppa-field-data-type" class="widefat" aria-describedby="maildroppa-field-type-help" required>
                                <option value="TEXT" data-help="<?php echo esc_attr__('One line of text, e.g. a company name.', 'maildroppa'); ?>"><?php echo esc_html__('Text', 'maildroppa'); ?></option>
                                <option value="LONG_TEXT" data-help="<?php echo esc_attr__('Several lines, e.g. notes.', 'maildroppa'); ?>"><?php echo esc_html__('Long text', 'maildroppa'); ?></option>
                                <option value="NUMBER" data-help="<?php echo esc_attr__('Numbers only, e.g. a customer value.', 'maildroppa'); ?>"><?php echo esc_html__('Number', 'maildroppa'); ?></option>
                                <option value="EMAIL" data-help="<?php echo esc_attr__('Must be a valid email address.', 'maildroppa'); ?>"><?php echo esc_html__('Email', 'maildroppa'); ?></option>
                                <option value="DATE" data-help="<?php echo esc_attr__('A calendar date, e.g. a birthday.', 'maildroppa'); ?>"><?php echo esc_html__('Date', 'maildroppa'); ?></option>
                                <option value="BOOLEAN" data-help="<?php echo esc_attr__('A single yes/no checkbox.', 'maildroppa'); ?>"><?php echo esc_html__('Yes / No', 'maildroppa'); ?></option>
                                <option value="SINGLE_CHOICE" data-help="<?php echo esc_attr__('Subscribers pick one option from a list.', 'maildroppa'); ?>"><?php echo esc_html__('Dropdown', 'maildroppa'); ?></option>
                                <option value="MULTI_CHOICE" data-help="<?php echo esc_attr__('Subscribers can tick several options.', 'maildroppa'); ?>"><?php echo esc_html__('Checkboxes', 'maildroppa'); ?></option>
                            </select>
                            <p class="maildroppa-audience-form__help" id="maildroppa-field-type-help">
                                <span id="maildroppa-field-type-description"></span>
                                <span id="maildroppa-field-type-locked" hidden><?php echo esc_html__('The type can’t be changed after the field is created.', 'maildroppa'); ?></span>
                            </p>
                        </div>

                        <div id="maildroppa-field-options-wrap" class="maildroppa-audience-form__field maildroppa-option-editor" role="group" aria-labelledby="maildroppa-field-options-label" hidden>
                            <span class="maildroppa-audience-form__label" id="maildroppa-field-options-label"><?php echo esc_html__('Options', 'maildroppa'); ?></span>
                            <div id="maildroppa-field-options-list" class="maildroppa-option-list" aria-live="polite"></div>
                            <button type="button" class="button-link maildroppa-audience-add-link" id="maildroppa-field-option-add">
                                <?php echo esc_html__('+ Add option', 'maildroppa'); ?>
                            </button>
                        </div>

                        <label class="maildroppa-audience-check">
                            <input type="checkbox" name="required" value="1" aria-describedby="maildroppa-required-field-help" />
                            <span>
                                <span class="maildroppa-audience-check__title"><?php echo esc_html__('Required', 'maildroppa'); ?></span>
                                <span class="maildroppa-audience-check__text" id="maildroppa-required-field-help"><?php echo esc_html__('Subscribers must complete this field when it appears on a signup form.', 'maildroppa'); ?></span>
                            </span>
                        </label>

                        <label class="maildroppa-audience-check">
                            <input type="checkbox" name="internal" value="1" aria-describedby="maildroppa-internal-field-help" />
                            <span>
                                <span class="maildroppa-audience-check__title"><?php echo esc_html__('Internal field', 'maildroppa'); ?></span>
                                <span class="maildroppa-audience-check__text" id="maildroppa-internal-field-help"><?php echo esc_html__('Hidden from signup forms and subscriber profiles, so subscribers can’t see or change it. You can still manage it yourself and use it as a variable in emails; recipients then see the value. Useful, for example, for storing a unique customer ID.', 'maildroppa'); ?></span>
                            </span>
                        </label>

                        <div class="maildroppa-audience-form__actions">
                            <button type="submit" class="button button-primary"><?php echo esc_html__('Add New Field', 'maildroppa'); ?></button>
                            <button type="button" class="button-link maildroppa-audience-cancel" id="maildroppa-field-editor-cancel" hidden><?php echo esc_html__('Cancel', 'maildroppa'); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="maildroppa-audience-list">
            <div class="maildroppa-audience-list__top">
                <label>
                    <span class="screen-reader-text"><?php echo esc_html__('Status', 'maildroppa'); ?></span>
                    <select id="maildroppa-field-status" aria-controls="maildroppa-fields-table-body">
                        <option value="active"><?php echo esc_html__('Active', 'maildroppa'); ?></option>
                        <option value="archived"><?php echo esc_html__('Archived', 'maildroppa'); ?></option>
                    </select>
                </label>
                <span class="maildroppa-items-count" id="maildroppa-fields-count" aria-live="polite"></span>
            </div>
            <table class="wp-list-table widefat fixed striped table-view-list maildroppa-audience-table">
                <caption class="screen-reader-text" id="maildroppa-fields-table-caption" tabindex="-1"><?php echo esc_html__('Subscriber fields list', 'maildroppa'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="column-primary"><?php echo esc_html__('Name', 'maildroppa'); ?></th>
                        <th scope="col" class="maildroppa-audience-table__type"><?php echo esc_html__('Type', 'maildroppa'); ?></th>
                        <th scope="col"><?php echo esc_html__('Personalization tag', 'maildroppa'); ?></th>
                    </tr>
                </thead>
                <tbody id="maildroppa-fields-table-body">
                    <tr class="no-items">
                        <td colspan="3"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
