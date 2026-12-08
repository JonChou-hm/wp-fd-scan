<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;
use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;
use Builderius\Swoop\Bundle\TaxonomyBundle\Model\Term;

class BuilderiusTemplateTypeTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_template_type';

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
        foreach ($this->templateTypesProvider->getTypes() as $type) {
            $typeName = $type->getName();
            if (!array_key_exists($typeName, $terms)) {
                $terms[$typeName] = new Term(
                    [
                        Term::NAME_FIELD => $typeName,
                        Term::SLUG_FIELD => $typeName,
                        Term::TAXONOMY_FIELD => self::NAME
                    ]
                );
            }
        }

        return $terms;
    }
}
