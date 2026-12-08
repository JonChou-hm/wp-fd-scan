<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

class BuilderiusTemplateTagArchivesApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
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
            'taxonomy'   => 'post_tag', // For tag archives
            'hide_empty' => true, // Only show tags with posts
        ];

        // Apply conditions (filters will modify $args if necessary)
        if (!empty($conditions)) {
            $this->applyConditionsToQueryArgs($conditions['rules'] ?? [], $args);
        }

        // Get the tags (terms)
        $tags = get_terms($args);

        // Convert terms (tags) into applicants
        $applicants = [];
        foreach ($tags as $tag) {
            if ($tag instanceof \WP_Term) {
                $applicants[sprintf('archive.tag.%s', $tag->term_id)] =
                    $this->convertTermToApplicant($tag);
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
            BuilderiusTemplateApplicant::LABEL_FIELD => sprintf('%s: %s', __('Tag archive', 'builderius'), $term->name),
            BuilderiusTemplateApplicant::URL_FIELD => get_term_link($term),
            BuilderiusTemplateApplicant::CATEGORY_FIELD => 'tag_archives'
        ]);
    }

    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location,
        array $conditions = []
    ): array
    {
        return [];
    }

    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === 'tag_archives' || $location === 'archives' || $location === 'entire_site';
    }
}