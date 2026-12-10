<?php
// no direct access
defined('ABSPATH') || die();

/** @var \LSDPACCON\Shortcodes $this */

// Listdom
$listdom = new LSD_Main();

// Current User ID
$user_id = get_current_user_id();

// Guest Users cannot access
if(!$user_id)
{
    echo $listdom->alert(sprintf(esc_html__('Please %s first.', 'listdom-connect'), '<a href="'.wp_login_url().'">'.esc_html__('log in', 'listdom-connect').'</a>'), 'error');
    return;
}

// Current User
$current_user = wp_get_current_user();
$email = $current_user->user_email;

// Current Page
$paged = get_query_var('paged') ? get_query_var('paged') : 1;

// Applications
$query = new WP_Query([
    'post_type' => \LSDPACCON\Base::PTYPE_INQUIRY,
    'posts_per_page' => '1',
    'post_status' => 'any',
    'paged' => $paged,
    'meta_query' => [
        [
            'key' => 'lsd_email',
            'value' => $email
        ]
    ],
]);
?>
<div class="lsdaddcon-sent-inquiries lsdaddcon-inquiries">
    <div class="lsd-row">
        <div class="lsd-col-12 lsdaddcon-inquiries-wrapper lsd-flex lsd-flex-col lsd-gap-4 lsd-flex-items-stretch">
            <?php if($query->have_posts()): ?>
                <ul class="lsd-no-bullets lsdaddcon-inquiries-list lsd-flex lsd-flex-col lsd-gap-4 lsd-flex-items-stretch">
                    <?php while($query->have_posts()): $query->the_post(); ?>
                        <?php
                        $inquiry = get_post();

                        $listing_id = get_post_meta($inquiry->ID, 'lsd_listing', true);
                        $listing = get_post($listing_id);

                        $message = get_post_meta($inquiry->ID, 'lsd_message', true);
                        ?>
                        <li id="lsdaddcon_inquiry_<?php echo $inquiry->ID; ?>">
                            <div class="lsdaddcon-row-inquiry-info">
                                <div class="lsd-row">
                                    <div class="lsd-col-12">
                                        <h3>
                                            <a href="<?php echo get_permalink($listing); ?>" target="_blank"><?php echo esc_html($listing->post_title); ?></a>
                                            <span class="lsdaddcon-sub-heading"><?php echo sprintf(esc_html__('Inquiry Date: %s'), $listdom->datetime($inquiry->post_date)); ?></span>
                                        </h3>
                                    </div>
                                </div>
                                <div class="lsd-row">
                                    <div class="lsd-col-12">
                                        <div class="lsdaddcon-message lsd-mt-4"><?php echo wpautop($message); ?></div>
                                    </div>
                                </div>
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
