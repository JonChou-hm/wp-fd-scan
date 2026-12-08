<?php

namespace Builderius\Swoop\Bundle\ShortcodeBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Swoop\Bundle\ShortcodeBundle\Processor\ShortcodesProcessorInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class ShortcodeBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        /** @var ContainerBuilder $container */
        $container->addCompilerPass(new KernelCompilerPass('wp_shortcode', 'swoop_shortcode.processor.shortcodes', 'addShortcode'));
    }
    /**
     * @inheritDoc
     */
    public function boot()
    {
        /** @var ShortcodesProcessorInterface $shortcodesProcessor */
        $shortcodesProcessor = $this->container->get('swoop_shortcode.processor.shortcodes');
        $shortcodesProcessor->registerShortcodes();
        parent::boot();
    }
}
