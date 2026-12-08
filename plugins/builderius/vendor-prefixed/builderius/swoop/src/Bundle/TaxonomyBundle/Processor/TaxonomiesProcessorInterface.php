<?php

namespace Builderius\Swoop\Bundle\TaxonomyBundle\Processor;

use Builderius\Swoop\Bundle\TaxonomyBundle\Model\TaxonomyInterface;
interface TaxonomiesProcessorInterface
{
    /**
     * @param TaxonomyInterface[] $taxonomies
     */
    public function registerTaxonomies(array $taxonomies);
}
