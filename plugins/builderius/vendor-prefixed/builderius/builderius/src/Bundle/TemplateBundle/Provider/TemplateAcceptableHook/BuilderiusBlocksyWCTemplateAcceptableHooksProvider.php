<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateAcceptableHook;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateAcceptableHookInterface;

class BuilderiusBlocksyWCTemplateAcceptableHooksProvider implements BuilderiusTemplateAcceptableHooksProviderInterface
{
    /**
     * @var BuilderiusTemplateAcceptableHookInterface[]
     */
    private array $hooks = [];

    public function addHook(BuilderiusTemplateAcceptableHookInterface $hook): static
    {
        $this->hooks[] = $hook;

        return $this;
    }

    public function isAcceptable(): bool
    {
        $theme = wp_get_theme();

        if ( 'Blocksy' === $theme->get('Name') || 'blocksy' === $theme->template ) {
            include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
            if ( is_plugin_active( 'woocommerce/woocommerce.php') ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function getAcceptableHooks(): array
    {
        return $this->hooks;
    }
}