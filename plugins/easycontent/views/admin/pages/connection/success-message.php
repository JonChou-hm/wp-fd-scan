<?php
/**
 * @var EasyContent\WordPress\View $this
 * @var string $userName
 * @var string $accountName
 */

echo esc_html__( 'You can', EASYCONTENT_TXTDOMAIN );
?>
<a href="<?= admin_url( 'admin.php?page=easycontent-publishing-options' ) ?>">
    <?= esc_html__( 'set up your publishing options', EASYCONTENT_TXTDOMAIN ) ?>
</a>
<?= esc_html__( 'now', EASYCONTENT_TXTDOMAIN ) ?>.
