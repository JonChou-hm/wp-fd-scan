<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;
use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;
use Builderius\Swoop\Bundle\TaxonomyBundle\Model\Term;

class BuilderiusTemplateTechnologyTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_template_technology';

    public function __construct(private BuilderiusTemplateTypesProviderInterface $templateTypesProvider)
    {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @inheritDoc
     */
    public function getObjectType(): array|string
    {
        return BuilderiusTemplatePostType::POST_TYPE;
    }

    /**
     * @inheritDoc
     */
    public function getArguments(): array
    {
        return [
            'hierarchical' => false,
            'show_ui' => false,
            'show_in_nav_menus' => false,
            'show_admin_column' => false,
            'show_in_rest' => false,
            'query_var' => is_admin(),
            'rewrite' => false,
            'public' => false,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getTerms(): array
    {
        $terms = parent::getTerms();
        foreach ($this->templateTypesProvider->getTechnologies() as $technology) {
            $technologyName = $technology->getName();
            if (!array_key_exists($technologyName, $terms)) {
                $terms[$technologyName] = new Term(
                    [
                        Term::NAME_FIELD => $technologyName,
                        Term::SLUG_FIELD => $technologyName,
                        Term::TAXONOMY_FIELD => self::NAME
                    ]
                );
            }
        }

        return $terms;
    }
}
