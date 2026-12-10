<?php
// no direct access
defined('ABSPATH') || die();

/** @var LSD_Shortcodes_Dashboard $dashboard */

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

$dashboard_wrapper = $dashboard->get_dashboard_wrapper([
    'attributes' => ['id' => $dashboard->form_id('lsd_dashboard_inquiries')],
]);
?>
<div class="<?php echo esc_attr($dashboard_wrapper['class']); ?>"<?php echo $dashboard_wrapper['attributes']; ?>>
    <div class="lsd-row lsd-dashboard-wrapper">
        <div class="lsd-dashboard-menus-wrapper">
            <?php echo LSD_Kses::full($dashboard->menus()); ?>
        </div>
        <div class="lsd-dashboard-inquiries-wrapper lsd-dashboard-content-wrapper">
            <div class="lsd-row lsd-dashboard-inquiries">
                <div class="lsd-col-12">
                    <?php echo do_shortcode('[listdom-received-inquiries]'); ?>
                </div>
            </div>
        </div>
    </div>
</div>
