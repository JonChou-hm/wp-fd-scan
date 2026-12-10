<?php
// no direct access
defined('ABSPATH') || die();

/** @var WP_Post $post */

$name = get_post_meta($post->ID, 'lsd_name', true);
$email = get_post_meta($post->ID, 'lsd_email', true);
$phone = get_post_meta($post->ID, 'lsd_phone', true);
$message = get_post_meta($post->ID, 'lsd_message', true);
$listing_id = get_post_meta($post->ID, 'lsd_listing', true);
$sender_id = get_post_meta($post->ID, 'lsd_sender_id', true);
$receiver_id = get_post_meta($post->ID, 'lsd_receiver_id', true);

$source = get_post_meta($post->ID, 'lsd_source', true);
if (!trim($source)) $source = 'listing';

$listing = get_post($listing_id);
$sender = $sender_id ? get_userdata($sender_id) : null;
$receiver = $receiver_id ? get_userdata($receiver_id) : null;
?>
<div class="lsd-metabox lsd-metabox-inquiry-details lsd-pt-4 lsd-pb-3">
    <ul class="lsd-mt-0 lsd-mb-5 lsd-px-4">
        <li><strong><?php esc_html_e('Name', 'listdom-connect'); ?>:</strong> <span><?php echo trim($name) ? esc_html($name) : 'N/A'; ?></span></li>
        <li><strong><?php esc_html_e('Email', 'listdom-connect'); ?>:</strong> <span><a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></span></li>
        <li>
            <strong><?php esc_html_e('Phone', 'listdom-connect'); ?>:</strong>
            <?php if (trim($phone)): ?>
                <span><a href="tel:<?php echo esc_attr($phone); ?>"><?php echo esc_html($phone); ?></a></span>
            <?php else: ?>
                <span>N/A</span>
            <?php endif; ?>
        </li>
        <li><strong><?php esc_html_e('Source', 'listdom-connect'); ?>:</strong> <span><?php echo ucfirst($source); ?></span></li>

        <?php if ($source === 'listing'): ?>
        <li><strong><?php esc_html_e('Listing', 'listdom-connect'); ?>:</strong> <span><?php echo $listing ? '<a href="'.get_permalink($listing).'" target="_blank">'.get_the_title($listing).'</a>' : 'N/A'; ?></span></li>
        <?php endif; ?>

        <?php if ($sender): ?>
        <li><strong><?php esc_html_e('Sender', 'listdom-connect'); ?>:</strong> <span><?php echo trim($sender->first_name.' '.$sender->last_name) ? esc_html($sender->first_name.' '.$sender->last_name) : 'N/A'; ?> - <?php echo esc_html($sender->user_email); ?></span></li>
        <?php endif; ?>

        <?php if ($receiver): ?>
        <li><strong><?php esc_html_e('Receiver', 'listdom-connect'); ?>:</strong> <span><?php echo trim($receiver->first_name.' '.$receiver->last_name) ? esc_html($receiver->first_name.' '.$receiver->last_name) : ($receiver->user_login ?? 'N/A'); ?> - <a href="mailto:<?php echo esc_attr($receiver->user_email); ?>"><?php echo esc_html($receiver->user_email); ?></a></span></li>
        <?php endif; ?>
    </ul>
    <div class="lsdaddcon-message"><?php echo wpautop($message); ?></div>
    <?php /* Security Nonce */ LSD_Form::nonce('lsdaddcon_inquiry_cpt', '_lsdnonce'); ?>
</div>
