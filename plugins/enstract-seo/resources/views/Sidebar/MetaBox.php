<div id="enstractSidebar">
    <Sidebar :post_id="<?php echo esc_attr(json_encode(get_the_ID())) ?>" :auth="'<?php echo esc_attr(get_option('enstractUserToken')); ?>'"></Sidebar>
</div>