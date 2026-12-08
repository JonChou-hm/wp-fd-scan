<?php
if ( !defined( 'ABSPATH' ) ) exit;
?>
<div class="wrap">
    <h2>Yeamazing Connection</h2>
    <form method="post" action="options.php">
        <?php
        settings_fields( 'yeamco_settings_group' );
        do_settings_sections( 'yeamco' );
        submit_button( 'Save Settings' );
        ?>
    </form>
</div>