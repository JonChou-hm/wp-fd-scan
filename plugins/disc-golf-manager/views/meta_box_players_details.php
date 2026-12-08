<p>
    <label>First Name: </label>
    <input class="widefat" type="text" name="first_name" value="<?php echo esc_attr($first_name); ?>">
</p>

<p>
    <label>Last Name: </label>
    <input class="widefat" type="text" name="last_name" value="<?php echo esc_attr($last_name); ?>">
</p>

<p>
    <label>Email: </label>
    <input class="widefat" type="text" name="email" value="<?php echo esc_attr($email); ?>">
</p>

<p>
    <label>PDGA #: </label>
    <input class="widefat" type="text" name="pdga" value="<?php echo esc_attr($pdga); ?>">
</p>

<p>
    <label>Phone: </label>
    <input class="widefat" type="text" name="phone" value="<?php echo esc_attr($phone); ?>">
</p>

<p>
    <label>Address: </label>
    <input class="widefat" type="text" name="address" value="<?php echo esc_attr($address); ?>">
</p>

<p>
    <label>City: </label>
    <input class="widefat" type="text" name="city" value="<?php echo esc_attr($city); ?>">
</p>

<p>
    <label>State: </label>
    <input class="widefat" type="text" name="state" value="<?php echo esc_attr($state); ?>">
</p>

<p>
    <label>Zip: </label>
    <input class="widefat" type="text" name="zip" value="<?php echo esc_attr($zip); ?>">
</p>

<p>
    <label>Birth Year: </label>
    <input class="widefat" type="text" name="birth_year" value="<?php echo esc_attr($birth_year); ?>">
</p>

<script>
window.disc_golf_fn_ln_email = JSON.parse('<?php echo $json_fn_ln_email; ?>');
window.disc_golf_pdga = JSON.parse('<?php echo $json_pdga; ?>');
</script>
