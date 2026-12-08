<div class="wrap">
    <h1>Temple</h1>
    <?php settings_errors(); ?>
    <form name="temple-lock-settings" method="POST" action="options.php">
        <?php
        settings_fields('setting_options_group');
        do_settings_sections('temple');
        ?>
        You can find your API Token on your <a href="<?php echo TEMPLE_WEB_URL ?>dashboard" target="_blank">Temple Dashboard</a>.
        <?php submit_button(); ?>
    </form>
</div>
