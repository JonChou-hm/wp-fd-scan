<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

?>
<div id="evqra-tab-tickets" class="evqra-settings-tab evqra-tickets-tab">
    <div class="evqra-ticket-editor-header">
        <div>
            <span class="evqra-card-eyebrow"><?php esc_html_e('Registration', 'eventqora'); ?></span>
            <h3><?php esc_html_e('Tickets & inventory', 'eventqora'); ?></h3>
            <p><?php esc_html_e('Create ticket categories and define price, quantity, sales window and visibility for each ticket type.', 'eventqora'); ?></p>
        </div>
        <button type="button" class="button button-primary evqra-add-ticket-category">
            <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
            <?php esc_html_e('Add category', 'eventqora'); ?>
        </button>
    </div>

    <div class="evqra-ticket-category-wrapper">
        <?php if (!empty($ticket_data)) : ?>
            <?php foreach ($ticket_data as $evqra_cat_index => $evqra_category) : ?>
                <div class="evqra-ticket-category">
                    <div class="evqra-ticket-category-head">
                        <div class="evqra-ticket-category-name">
                            <label for="evqra-ticket-category-<?php echo esc_attr($evqra_cat_index); ?>"><?php esc_html_e('Ticket category', 'eventqora'); ?></label>
                            <input
                                id="evqra-ticket-category-<?php echo esc_attr($evqra_cat_index); ?>"
                                type="text"
                                name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][category_name]"
                                value="<?php echo esc_attr($evqra_category['category_name']); ?>"
                                placeholder="<?php esc_attr_e('e.g. General admission', 'eventqora'); ?>"
                            />
                        </div>
                        <button type="button" class="button-link-delete evqra-remove-category">
                            <?php esc_html_e('Remove category', 'eventqora'); ?>
                        </button>
                    </div>

                    <div class="evqra-ticket-type-header" aria-hidden="true">
                        <span><?php esc_html_e('Name', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Price', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Capacity', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Min / Max', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Sales start', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Sales end', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Visibility', 'eventqora'); ?></span>
                        <span><?php esc_html_e('Attendees', 'eventqora'); ?></span>
                        <span></span>
                    </div>

                    <div class="evqra-ticket-types">
                        <?php if (!empty($evqra_category['types'])) : ?>
                            <?php foreach ($evqra_category['types'] as $evqra_type_index => $type) : ?>
                                <?php $type = is_array($type) ? $type : []; $evqra_ticket_start = isset($type['start']) && is_scalar($type['start']) ? (string) $type['start'] : ''; $evqra_ticket_end = isset($type['end']) && is_scalar($type['end']) ? (string) $type['end'] : ''; ?>
                                <div class="evqra-ticket-type">
                                    <label class="screen-reader-text" for="evqra-ticket-name-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket name', 'eventqora'); ?></label>
                                    <input
                                        id="evqra-ticket-name-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"
                                        type="text"
                                        name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][name]"
                                        value="<?php echo esc_attr($type['name']); ?>"
                                        placeholder="<?php esc_attr_e('Ticket name', 'eventqora'); ?>"
                                    />
                                    <label class="screen-reader-text" for="evqra-ticket-price-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket price', 'eventqora'); ?></label>
                                    <input
                                        id="evqra-ticket-price-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][price]"
                                        value="<?php echo esc_attr($type['price']); ?>"
                                        placeholder="0.00"
                                    />
                                    <label class="screen-reader-text" for="evqra-ticket-qty-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket capacity', 'eventqora'); ?></label>
                                    <input
                                        id="evqra-ticket-qty-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"
                                        type="number"
                                        min="0"
                                        name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][qty]"
                                        value="<?php echo esc_attr($type['qty']); ?>"
                                        placeholder="Capacity"
                                    />
                                    <div class="evqra-ticket-minmax" role="group" aria-label="<?php esc_attr_e('Minimum and maximum quantity', 'eventqora'); ?>">
                                        <label class="screen-reader-text" for="evqra-ticket-min-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Minimum quantity', 'eventqora'); ?></label>
                                        <input id="evqra-ticket-min-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>" type="number" min="1" name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][min_qty]" value="<?php echo esc_attr($type['min_qty'] ?? 1); ?>" placeholder="Min" />
                                        <label class="screen-reader-text" for="evqra-ticket-max-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Maximum quantity', 'eventqora'); ?></label>
                                        <input id="evqra-ticket-max-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>" type="number" min="1" name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][max_qty]" value="<?php echo esc_attr($type['max_qty'] ?? 10); ?>" placeholder="Max" />
                                    </div>
                                    <label class="screen-reader-text" for="evqra-ticket-start-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket sales start', 'eventqora'); ?></label>
                                    <input
                                        id="evqra-ticket-start-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"
                                        type="datetime-local"
                                        name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][start]"
                                        value="<?php echo esc_attr($evqra_ticket_start); ?>"
                                    />
                                    <label class="screen-reader-text" for="evqra-ticket-end-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket sales end', 'eventqora'); ?></label>
                                    <input
                                        id="evqra-ticket-end-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"
                                        type="datetime-local"
                                        name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][end]"
                                        value="<?php echo esc_attr($evqra_ticket_end); ?>"
                                    />
                                    <label class="screen-reader-text" for="evqra-ticket-visibility-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>"><?php esc_html_e('Ticket visibility', 'eventqora'); ?></label>
                                    <select id="evqra-ticket-visibility-<?php echo esc_attr($evqra_cat_index . '-' . $evqra_type_index); ?>" name="evqra_tickets[<?php echo esc_attr($evqra_cat_index); ?>][types][<?php echo esc_attr($evqra_type_index); ?>][visibility]">
                                        <option value="always_visible" <?php selected($type['visibility'], 'always_visible'); ?>><?php esc_html_e('Always visible', 'eventqora'); ?></option>
                                        <option value="logged_in_users" <?php selected($type['visibility'], 'logged_in_users'); ?>><?php esc_html_e('Logged-in users only', 'eventqora'); ?></option>
                                        <option value="guests_only" <?php selected($type['visibility'], 'guests_only'); ?>><?php esc_html_e('Guests only', 'eventqora'); ?></option>
                                        <option value="admin_only" <?php selected($type['visibility'], 'admin_only'); ?>><?php esc_html_e('Admins only', 'eventqora'); ?></option>
                                        <option value="sales_open_only" <?php selected($type['visibility'], 'sales_open_only'); ?>><?php esc_html_e('Only while sales are open', 'eventqora'); ?></option>
                                        <option value="before_event_start" <?php selected($type['visibility'], 'before_event_start'); ?>><?php esc_html_e('Before event start', 'eventqora'); ?></option>
                                        <option value="after_event_end" <?php selected($type['visibility'], 'after_event_end'); ?>><?php esc_html_e('After event end', 'eventqora'); ?></option>
                                    </select>
                                    <span class="evqra-ticket-attendee-required"><?php esc_html_e('Required', 'eventqora'); ?></span>
                                    <button type="button" class="button-link-delete evqra-remove-ticket-type"><?php esc_html_e('Remove', 'eventqora'); ?></button>
                                </div>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <div class="evqra-ticket-empty">
                                <span class="dashicons dashicons-tickets-alt" aria-hidden="true"></span>
                                <p><?php esc_html_e('No ticket types yet. Add one when you are ready to sell or register attendees.', 'eventqora'); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="button evqra-add-ticket-type">
                        <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                        <?php esc_html_e('Add ticket type', 'eventqora'); ?>
                    </button>
                </div>
            <?php endforeach; ?>
        <?php else : ?>
            <div class="evqra-ticket-empty evqra-ticket-empty-large">
                <span class="dashicons dashicons-tickets-alt" aria-hidden="true"></span>
                <h4><?php esc_html_e('No ticket categories yet', 'eventqora'); ?></h4>
                <p><?php esc_html_e('Start with a category such as General Admission, VIP or Early Bird.', 'eventqora'); ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>
