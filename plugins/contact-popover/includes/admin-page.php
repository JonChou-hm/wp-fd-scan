<?php  
/**
 * Exit if accessed directly.
 */
if ( ! defined('ABSPATH') ) {
    exit;
}
?>
<div class="wrap">
    <!-- Admin Page Heading -->
    <h1>Contact Popover Settings</h1>

    <!-- Settings Form -->
    <form action="options.php" method="post">
        <?php 
            settings_fields('contpo_contact_group');
            do_settings_sections('contpo_contact_group');
        ?>

        <table class="form-table">

            <!-- Name Field -->
            <tr>
                <th><label for="contpo_contact_name">Name</label></th>
                <td><input type="text" name="contpo_contact_name" value="<?php echo esc_attr(get_option('contpo_contact_name')); ?>" required class="regular-text" /></td>
            </tr>

            <!-- Phone Field -->
            <tr>
                <th><label for="contpo_contact_phone">Phone</label></th>
                <td><input type="number" name="contpo_contact_phone" value="<?php echo esc_attr(get_option('contpo_contact_phone')); ?>" required class="regular-text" /></td>
            </tr>

            <!-- Email Field -->
            <tr>
                <th><label for="contpo_contact_email">Email</label></th>
                <td><input type="email" name="contpo_contact_email" value="<?php echo esc_attr(get_option('contpo_contact_email')); ?>" required class="regular-text" /></td>
            </tr>

            <!-- Address Field -->
            <tr>
                <th><label for="contpo_contact_address">Address</label></th>
                <td><input type="text" name="contpo_contact_address" value="<?php echo esc_attr(get_option('contpo_contact_address')); ?>" required class="regular-text" /></td>
            </tr>

            <!-- Website Field -->
            <tr>
                <th><label for="contpo_contact_website">Website</label></th>
                <td><input type="url" name="contpo_contact_website" value="<?php echo esc_attr(get_option('contpo_contact_website')); ?>" required class="regular-text" /></td>
            </tr>

            <!-- Section Title for Button Styling -->
            <tr>
                <th><h1 style="font-size: 20px;">Button Style Area :</h1></th>
            </tr>

            <!-- Button Position Field -->
            <tr>
                <th><label for="contpo_contact_position">Button Position</label></th>
                <td>
                    <select name="contpo_contact_position">
                        <option value="top" <?php selected(get_option('contpo_contact_position'), 'top'); ?>>Top</option>
                        <option value="bottom" <?php selected(get_option('contpo_contact_position'), 'bottom'); ?>>Bottom</option>
                        <option value="left" <?php selected(get_option('contpo_contact_position'), 'left'); ?>>Left</option>
                        <option value="right" <?php selected(get_option('contpo_contact_position'), 'right'); ?>>Right</option>
                    </select>
                </td>
            </tr>

            <!-- Button Background Color Field -->
            <tr>
                <th><label for="contpo_button_color">Button Background Color</label></th>
                <td><input type="color" name="contpo_button_color" value="<?php echo esc_attr(get_option('contpo_button_color', '#0073aa')); ?>"></td>
            </tr>

            <!-- Button Text Color Field -->
            <tr>
                <th><label for="contpo_button_text_color">Button Text Color</label></th>
                <td><input type="color" name="contpo_button_text_color" value="<?php echo esc_attr(get_option('contpo_button_text_color', '#ffffff')); ?>"></td>
            </tr>

            <!-- Close Button Background Color Field -->
            <tr>
                <th><label for="contpo_close_button_color">Close Button Background Color</label></th>
                <td><input type="color" name="contpo_close_button_color" value="<?php echo esc_attr(get_option('contpo_close_button_color', '#eeeeee')); ?>"></td>
            </tr>

            <!-- Close Button Text Color Field -->
            <tr>
                <th><label for="contpo_close_button_text_color">Close Button Text Color</label></th>
                <td><input type="color" name="contpo_close_button_text_color" value="<?php echo esc_attr(get_option('contpo_close_button_text_color', '#eeeeee')); ?>"></td>
            </tr>
            
        </table>

        <!-- Submit Button -->
        <?php submit_button(); ?>

        <!-- Shortcode Display -->
        <p><strong>Use this shortcode:</strong> <code>[contpo_contact_popover]</code></p>
    </form>
</div>
