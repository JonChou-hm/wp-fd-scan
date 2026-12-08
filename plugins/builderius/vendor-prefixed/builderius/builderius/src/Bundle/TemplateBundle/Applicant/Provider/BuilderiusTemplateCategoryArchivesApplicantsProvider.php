<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

class BuilderiusTemplateCategoryArchivesApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
{
    public function __construct(\Traversable $filters)
    {
        parent::__construct($filters);
    }

    /**
     * Retrieves applicants based on the location and conditions.
     *
     * @param string $location
     * @param array $conditions
     * @return BuilderiusTemplateApplicantInterface[]
     */
    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $args = [
            'taxonomy'   => 'category',
            'hide_empty' => true, // Only show categories with posts
        ];

        // Apply conditions (filters will modify $args if necessary)
        if (!empty($conditions)) {
            $this->applyConditionsToQueryArgs($conditions, $args);
        }

        // Get the categories (terms)
        $categories = get_terms($args);

        // Convert terms (categories) into applicants
        $applicants = [];
        foreach ($categories as $category) {
            if ($category instanceof \WP_Term) {
                $applicants[sprintf('archive.category.%s', $category->term_id)] =
                    $this->convertTermToApplicant($category);
            }
        }

        return $applicants;
    }


    /**
     * Convert WP_Term into an applicant.
     *
     * @param \WP_Term $term
     * @return BuilderiusTemplateApplicantInterface
     */
    private function convertTermToApplicant(\WP_Term $term): BuilderiusTemplateApplicantInterface
    {
        return new BuilderiusTemplateApplicant([
            BuilderiusTemplateApplicant::LABEL_FIELD => sprintf('%s: %s', __('Category archive', 'builderius'), $term->name),
            BuilderiusTemplateApplicant::URL_FIELD => get_term_link($term),
            BuilderiusTemplateApplicant::CATEGORY_FIELD => 'category_archives'
        ]);
    }

    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location,
        array $conditions = []
    ): array
    {
        // TODO: Implement getChangeSetApplicants() method.
        return [];
    }

    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === 'category_archives' || $location === 'archives' || $location === 'entire_site';
    }
}