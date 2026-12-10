<?php
// no direct access
defined('ABSPATH') || die();

/** @var int $post_id */

$networks = LSD_Options::socials();
$SN = new LSD_Socials();
$modal_id = $this->args['modal_id'] ?? $post_id;
$modal_dom_id = LSD_Element_Share::modal_dom_id($modal_id);
$modal_title_id = $modal_dom_id . '-title';
?>
<?php if ($this->layout == 'archive'): ?>
    <div class="lsd-share lsd-share-archive">
        <div class="lsd-share-icon">
            <span class="lsd-main-icon lsd-color-m-txt lsd-share-modal-button" data-id="<?php echo esc_attr($modal_id); ?>" role="button" tabindex="0" aria-label="<?php echo esc_attr__('Share', 'listdom'); ?>" aria-controls="<?php echo esc_attr($modal_dom_id); ?>" aria-haspopup="dialog">
                <i class="lsd-fe-icon fa fa-share-alt fa-lg"></i>
            </span>
        </div>

        <div id="<?php echo esc_attr($modal_dom_id); ?>" class="lsd-modal" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr($modal_title_id); ?>" tabindex="-1">
            <div class="lsd-modal-content lsd-share-modal">
                <button type="button" class="lsd-modal-close" aria-label="<?php echo esc_attr__('Close Share dialog', 'listdom'); ?>">&times;</button>
                <h3 id="<?php echo esc_attr($modal_title_id); ?>" class="lsd-modal-title lsd-m-0 lsd-fe-title">
                    <?php echo esc_html__('Share', 'listdom') . ' ' . esc_html(get_the_title($post_id)); ?>
                </h3>
                <ul class="lsd-share-list lsd-share-buttons lsd-share-modal-list lsd-color-m-brd">
                    <?php
                    foreach ($networks as $network=>$values)
                    {
                        $obj = $SN->get($network, $values);

                        // Social Network is not Enabled
                        if (!$obj || !$obj->option('archive_share')) continue;

                        $share = $obj->share($post_id);
                        if (!trim($share)) continue;

                        echo '<li class="lsd-share-list-item" data-lsd-stats-action="share_click" data-lsd-stats-listing="' . esc_attr($post_id) . '">'.$share.'</li>';
                    }
                    ?>
                </ul>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="lsd-share lsd-share-single">
        <div class="lsd-share-networks">
            <ul class="lsd-share-list lsd-share-buttons">
                <?php
                foreach ($networks as $network=>$values)
                {
                    $obj = $SN->get($network, $values);

                    // Social Network is not Enabled
                    if (!$obj || !$obj->option('single_share')) continue;

                    $share = $obj->share($post_id);
                    if (!trim($share)) continue;

                    echo '<li class="lsd-share-list-item" data-lsd-stats-action="share_click" data-lsd-stats-listing="' . esc_attr($post_id) . '">'.$share.'</li>';
                }
                ?>
            </ul>
        </div>
    </div>
<?php endif;
