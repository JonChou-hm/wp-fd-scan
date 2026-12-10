<?php
// no direct access
defined('ABSPATH') || die();

/** @var \LSDPACCON\Shortcodes $this */

// Listdom
$listdom = new LSD_Main();

// Current User ID
$user_id = get_current_user_id();

// Guest Users cannot access
if (!$user_id)
{
    echo $listdom->alert(sprintf(esc_html__('Please %s first.', 'listdom-connect'), '<a href="' . wp_login_url() . '">' . esc_html__('log in', 'listdom-connect') . '</a>'), 'error');
    return;
}

// Refine Form
$refine = !isset($atts['display-refine']) || $atts['display-refine'];

// Filter
$text = isset($_GET['text']) && trim($_GET['text']) ? sanitize_text_field($_GET['text']) : '';

// Current Page
$paged = get_query_var('paged') ? get_query_var('paged') : 1;

// Get Applications
$args = [
    'post_type' => \LSDPACCON\Base::PTYPE_INQUIRY,
    'posts_per_page' => 20,
    'paged' => $paged,
];

// Filter by Author
if (!current_user_can('edit_others_posts')) $args['author'] = $user_id;

// Filter by Text
if ($text)
{
    $args['meta_query'] = [
        'relation' => 'OR',
        [
            'key' => 'lsd_name',
            'value' => $text,
            'compare' => 'LIKE',
        ],
        [
            'key' => 'lsd_message',
            'value' => $text,
            'compare' => 'LIKE',
        ],
        [
            'key' => 'lsd_phone',
            'value' => $text,
            'compare' => '=',
        ],
        [
            'key' => 'lsd_email',
            'value' => $text,
            'compare' => 'LIKE',
        ],
    ];
}

$query = new WP_Query($args);
?>
<div class="lsdaddcon-received-inquiries lsdaddcon-inquiries">
    <div class="lsd-row">
        <div class="lsd-col-12 lsdaddcon-inquiries-wrapper lsd-flex lsd-flex-col lsd-gap-4 lsd-flex-items-stretch">

            <?php if ($refine): ?>
                <div class="lsd-inquiries-refine">
                    <form action="<?php echo $listdom->current_url(); ?>" method="get">
                        <div class="lsd-row">
                            <div class="lsd-col-9">
                                <input type="hidden" name="mode" value="inquiries">
                                <input type="search" title="<?php esc_attr_e('Search', 'listdom-connect'); ?>"
                                       placeholder="<?php esc_attr_e('Search ...', 'listdom-connect'); ?>" name="text"
                                       value="<?php echo esc_attr($text); ?>">
                            </div>
                            <div class="lsd-col-3">
                                <button type="submit" class="lsd-general-button"><?php esc_html_e('Filter', 'listdom-connect'); ?></button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($query->have_posts()): ?>
                <ul class="lsd-no-bullets lsdaddcon-inquiries-list lsd-flex lsd-flex-col lsd-gap-4 lsd-flex-items-stretch">
                    <?php while ($query->have_posts()): $query->the_post(); ?>
                        <?php
                        $inquiry = get_post();

                        $name = get_post_meta($inquiry->ID, 'lsd_name', true);
                        $phone = get_post_meta($inquiry->ID, 'lsd_phone', true);
                        $email = get_post_meta($inquiry->ID, 'lsd_email', true);
                        $message = get_post_meta($inquiry->ID, 'lsd_message', true);

                        $listing_id = get_post_meta($inquiry->ID, 'lsd_listing', true);
                        $listing = get_post($listing_id);
                        ?>
                        <li id="lsdaddcon_inquiry_<?php echo esc_attr($inquiry->ID); ?>">
                            <div class="lsdaddcon-row-inquiry-info">
                                <div class="lsd-row">
                                    <div class="lsd-col-12">
                                        <h3>
                                            <a href="<?php echo get_permalink($listing); ?>" target="_blank"><?php echo esc_html($listing->post_title); ?></a>
                                            <span class="lsdaddcon-sub-heading"><?php echo sprintf(esc_html__('Inquiry Date: %s'), $listdom->datetime($inquiry->post_date)); ?></span>
                                        </h3>
                                    </div>
                                </div>

                                <div class="lsd-row lsd-my-3">
                                    <div class="lsd-col-12 lsd-flex lsd-flex-row lsd-gap-4 lsd-flex-content-start">
                                        <div><?php echo esc_html($name); ?></div>
                                        <div><a href="tel:<?php echo esc_attr($phone); ?>"><?php echo esc_html($phone); ?></a></div>
                                        <div><a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></div>
                                    </div>
                                </div>

                                <?php if ($message): ?>
                                    <div class="lsdaddcon-message lsd-mt-4"><?php echo wpautop($message); ?></div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endwhile; ?>
                </ul>
                <div class="pagination lsd-pagination">
                    <?php
                    $base = str_replace(999999999, '%#%', get_pagenum_link(999999999));
                    $base = explode('?', $base);

                    echo paginate_links([
                        'base' => $base[0],
                        'total' => $query->max_num_pages,
                        'current' => max(1, get_query_var('paged')),
                        'format' => '?paged=%#%',
                        'type' => 'list',
                        'prev_next' => true,
                    ]);

                    wp_reset_postdata();
                    ?>
                </div>
            <?php else: echo $listdom->alert(esc_html__('No inquiries found.', 'listdom-connect')); ?>
            <?php endif; ?>
        </div>
    </div>
</div>
