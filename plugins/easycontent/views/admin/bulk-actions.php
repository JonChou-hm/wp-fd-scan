<?php
/**
 * @var EasyContent\WordPress\View $this
 */
?>
<div class="submit inline-edit-save">
    <button type="submit" name="ec-action" value="pull" class="button button-secondary">
        <?= esc_html__( 'Pull from EasyContent', EASYCONTENT_TXTDOMAIN ) ?>
    </button>
    <button type="submit" name="ec-action" value="push" class="button button-secondary">
        <?= esc_html__( 'Push to EasyContent', EASYCONTENT_TXTDOMAIN ) ?>
    </button>
</div>
