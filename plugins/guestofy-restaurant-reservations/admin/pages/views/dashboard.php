<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Reservations
 * @subpackage Reservations/admin/partials
 */

defined( 'ABSPATH' ) || exit;

?>

<div class="bg-white mt-12 rounded-3xl mr-6 p-8 shadow">
    <h1 class="m-0 mb-10"><?php _e( 'Welcome to Guestofy', 'guestofy-restaurant-reservations' ); ?></h1>
    <div class="grid grid-cols-2">
        <div>
            <h2 class="m-0 mb-5"><?php _e( 'Checklist', 'guestofy-restaurant-reservations' ); ?></h2>
            <ol class="m-0 space-y-5 list-inside">
                <li class="shadow p-5 rounded"><a class="font-medium no-underline" href="<?php echo esc_url( admin_url( 'admin.php?page=rv-settings' ) ); ?>"><?php _e( 'Configure your timeslots', 'guestofy-restaurant-reservations' ); ?></a></li>
                <li class="shadow p-5 rounded"><a class="font-medium no-underline" href="<?php echo esc_url( admin_url( 'edit.php?post_type=room' ) ); ?>"><?php _e( 'Create a room', 'guestofy-restaurant-reservations' ); ?></a></li>
                <li class="shadow p-5 rounded"><a class="font-medium no-underline" href="<?php echo esc_url( admin_url( 'admin.php?page=rv-settings' ) ); ?>"><?php _e( 'Customize email content', 'guestofy-restaurant-reservations' ); ?></a></li>
                <li class="shadow p-5 rounded"><a class="font-medium no-underline" href="<?php echo esc_url( admin_url( 'admin.php?page=rv-settings' ) ); ?>"><?php _e( 'Create a page and add the [email_reservation] shortcode.', 'guestofy-restaurant-reservations' ); ?></a></li>
            </ol>
        </div>
        <div class="self-end justify-self-end">
            <img class="w-10" src="<?php echo GUESTOFY_ASSETS_DIR . 'img/guestofy-logo.jpeg' ?>">
        </div>
    </div>
</div>