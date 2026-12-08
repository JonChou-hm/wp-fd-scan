<?php

namespace Builderius\Swoop\Bundle\TaxonomyBundle\Model;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
abstract class AbstractTaxonomy implements TaxonomyInterface, ConditionAwareInterface
{
    use ConditionAwareTrait;
    /**
     * @var TermInterface[]
     */
    protected $terms = [];
    /**
     * @inheritDoc
     */
    public function addTerm(TermInterface $term)
    {
        $term->setTaxonomy($this->getName());
        $this->terms[$term->getName()] = $term;
        return $this;
    }
    /**
     * @inheritDoc
     */
    public function getTerms()
    {
        return $this->terms;
    }
}
