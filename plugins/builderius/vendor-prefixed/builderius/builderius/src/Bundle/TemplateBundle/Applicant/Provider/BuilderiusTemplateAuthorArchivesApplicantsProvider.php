<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

class BuilderiusTemplateAuthorArchivesApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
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
            'role__not_in' => ['Subscriber'],
        ];

        if (!empty($conditions)) {
            $this->applyConditionsToQueryArgs($conditions, $args);
        }

        $authors = get_users($args);

        $applicants = [];
        foreach ($authors as $author) {
            if ($author instanceof \WP_User) {
                $applicants[sprintf('archive.author.%s', $author->ID)] =
                    $this->convertUserToApplicant($author);
            }
        }

        return $applicants;
    }


    /**
     * Convert WP_User into an applicant.
     *
     * @param \WP_User $user
     * @return BuilderiusTemplateApplicantInterface
     */
    private function convertUserToApplicant(\WP_User $user): BuilderiusTemplateApplicantInterface
    {
        return new BuilderiusTemplateApplicant([
            BuilderiusTemplateApplicant::LABEL_FIELD => sprintf(
                '%s: %s',
                __('Author archive', 'builderius'),
                $user->display_name
            ),
            BuilderiusTemplateApplicant::URL_FIELD => get_author_posts_url($user->ID),
            BuilderiusTemplateApplicant::CATEGORY_FIELD => 'author_archives',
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
        return $location === 'author_archives' || $location === 'archives' || $location === 'entire_site';
    }
}
