<?php
/**
 * Underlined page tabs. Each tab links to its own URL so every tab stays bookmarkable.
 *
 * @var array<string,array{0:string,1:string}> $maildroppaTabs      Tab key => [label, URL].
 * @var string                                 $maildroppaActiveTab
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
?>
<nav class="maildroppa-page-tabs" aria-label="<?php echo esc_attr__('Secondary menu', 'maildroppa'); ?>">
    <?php foreach ($maildroppaTabs as $tabKey => [$tabLabel, $tabUrl]) : ?>
        <a
            class="maildroppa-page-tab<?php echo $tabKey === $maildroppaActiveTab ? ' is-active' : ''; ?>"
            href="<?php echo esc_url($tabUrl); ?>"
            <?php if ($tabKey === $maildroppaActiveTab) : ?>aria-current="page"<?php endif; ?>
        ><?php echo esc_html($tabLabel); ?></a>
    <?php endforeach; ?>
</nav>
