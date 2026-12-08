<?php
/**
 * EventQora - Single Event Template (for Shortcode)
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="evqra-event-wrapper" >
    <h1 class="evqra-event-title" ><?php echo esc_html(get_the_title($event_id)); ?></h1>

    <?php if (has_post_thumbnail($event_id)) : ?>
        <div class="evqra-featured-image" >
            <?php echo get_the_post_thumbnail($event_id, 'large', ['class' => 'evqra-featured-image__img']); ?>
        </div>
    <?php endif; ?>

    <div class="evqra-event-meta" >
        <p><strong>Date:</strong> <?php echo esc_html($date); ?> | <strong>Time:</strong> <?php echo esc_html($start_time); ?> - <?php echo esc_html($end_time); ?></p>
        <p><strong>Venue:</strong> <?php echo esc_html($venue_name); ?>, <?php echo esc_html($venue_city); ?>, <?php echo esc_html($venue_country); ?></p>
        <?php if (!empty($categories)) : ?>
            <p><strong>Categories:</strong>
                <?php echo esc_html(implode(', ', wp_list_pluck($categories, 'name'))); ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="evqra-event-content" >
        <?php echo wp_kses_post(apply_filters('the_content', $event->post_content)); ?>
    </div>

    <?php if (!empty($ids)) : ?>
        <div class="evqra-event-gallery" >
            <h3>Gallery</h3>
            <div >
                
                <?php foreach ($ids as $id) : ?>
                    <a href="<?php echo esc_url(wp_get_attachment_url($id)); ?>" target="_blank">
                        <?php echo wp_get_attachment_image($id, 'medium'); ?>
                    </a>
                <?php endforeach; ?>
            
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($ticket_categories)) : ?>
        <div class="evqra-tickets-wrapper">
            <h3>Tickets</h3>
            <?php foreach ($ticket_categories as $evqra_category) : ?>
                <div class="evqra-ticket-category" >
                    <h4 ><?php echo esc_html($evqra_category['name']); ?></h4>
                    <?php if (!empty($evqra_category['types'])) : ?>
                        <table >
                            <thead>
                                <tr >
                                    <th >Type</th>
                                    <th >Price</th>
                                    <th >Availability</th>
                                    <th >Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $evqra_inventory_rows = class_exists('EVQRA_Ticket_Inventory') ? EVQRA_Ticket_Inventory::all_for_event($event_id) : [];
                                $evqra_inventory_by_key = [];
                                foreach ($evqra_inventory_rows as $evqra_inventory_row) $evqra_inventory_by_key[$evqra_inventory_row->ticket_key] = $evqra_inventory_row;
                                ?>
                                <?php foreach ($evqra_category['types'] as $type) :
                                    $evqra_ticket_key = sanitize_key($type['key'] ?? '');
                                    $evqra_row = $evqra_ticket_key && isset($evqra_inventory_by_key[$evqra_ticket_key]) ? $evqra_inventory_by_key[$evqra_ticket_key] : null;
                                    $evqra_available = $evqra_row ? max(0, (int) $evqra_row->available) : max(0, (int) ($type['qty'] ?? 0));
                                    $evqra_min_qty = $evqra_row ? max(1, (int) $evqra_row->min_qty) : max(1, (int) ($type['min_qty'] ?? 1));
                                    $evqra_max_qty = $evqra_row ? max($evqra_min_qty, (int) $evqra_row->max_qty) : max($evqra_min_qty, (int) ($type['max_qty'] ?? 10));
                                    if ($evqra_available > 0) $evqra_max_qty = min($evqra_max_qty, $evqra_available);
                                    $evqra_price = (float) ($type['price'] ?? 0);
                                    $evqra_sold_out = $evqra_available < $evqra_min_qty;
                                    /* translators: %d is the number of tickets still available. */
                                    $evqra_left_label = _n('%d left', '%d left', $evqra_available, 'eventqora');
                                ?>
                                    <tr>
                                        <td ><?php echo esc_html($type['name']); ?></td>
                                        <td ><?php echo esc_html(get_option('evqra_currency', 'USD')); ?> <?php echo esc_html(number_format($evqra_price, 2)); ?></td>
                                        <td ><?php echo esc_html($evqra_sold_out ? __('Sold out', 'eventqora') : sprintf($evqra_left_label, $evqra_available)); ?></td>
                                        <td >
                                            <button class="evqra-book-btn evqra-ticket-book-btn" type="button" data-ticket="<?php echo esc_attr($type['name']); ?>" data-ticket-key="<?php echo esc_attr($evqra_ticket_key); ?>" data-price="<?php echo esc_attr($evqra_price); ?>" data-available="<?php echo esc_attr($evqra_available); ?>" data-min="<?php echo esc_attr($evqra_min_qty); ?>" data-max="<?php echo esc_attr($evqra_max_qty); ?>" data-currency="<?php echo esc_attr(strtoupper(get_option('evqra_currency', 'USD'))); ?>" data-collect-attendees="1" <?php disabled($evqra_sold_out, true); ?>
                                                >
                                                <?php echo esc_html($evqra_sold_out ? __('Sold out', 'eventqora') : __('Book Now', 'eventqora')); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>



