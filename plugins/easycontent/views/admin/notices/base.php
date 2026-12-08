<?php
/**
 * @var EasyContent\WordPress\View $this
 * @var string $type
 * @var string[] $messages
 */
?>
<div class="<?= esc_attr( "notice-{$type}" ) ?> is-dismissible">
    <p>
        <?php foreach ( $messages as $message ) : ?>
            <?= esc_html( $message ) ?><br>
        <?php endforeach ?>
    </p>
</div>
