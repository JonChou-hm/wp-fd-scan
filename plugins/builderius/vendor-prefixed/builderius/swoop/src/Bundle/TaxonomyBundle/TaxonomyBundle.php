<?php

namespace Builderius\Swoop\Bundle\TaxonomyBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Swoop\Bundle\TaxonomyBundle\Processor\TaxonomiesProcessorInterface;
use Builderius\Swoop\Bundle\TaxonomyBundle\Registry\TaxonomiesRegistryInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class TaxonomyBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new KernelCompilerPass('wp_taxonomy', 'swoop_taxonomy.registry.taxonomies', 'addTaxonomy'));
    }
    /**
     * @inheritDoc
     */
    public function boot()
    {
        /** @var TaxonomiesRegistryInterface $restMetaFieldProvidersRegistry */
        $taxonomiesRegistry = $this->container->get('swoop_taxonomy.registry.taxonomies');
        /** @var TaxonomiesProcessorInterface $taxonomiesProcessor */
        $taxonomiesProcessor = $this->container->get('swoop_taxonomy.processor.taxonomies');
        $taxonomiesProcessor->registerTaxonomies($taxonomiesRegistry->getTaxonomies());
        parent::boot();
    }
}
