<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

class BuilderiusTemplateDateArchivesApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
{
    /**
     * Applicant-key prefix per granularity-specific location. Date Archives (and the
     * broader archive locations) keep the combined list.
     */
    private const LOCATION_KEY_PREFIXES = [
        'year_archives' => 'archive.date.year.',
        'month_archives' => 'archive.date.month.',
        'day_archives' => 'archive.date.day.',
    ];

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
            'post_type'      => 'post',
            'posts_per_page' => -1,
        ];

        // Apply conditions (filters will modify $args if necessary)
        if (!empty($conditions)) {
            $this->applyConditionsToQueryArgs($conditions, $args);
        }

        // Query posts
        $query = new \WP_Query($args);
        $applicants = [];

        // Generate date-based applicants (e.g., year, month, day)
        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                $post_date = get_the_date('Y-m-d', $post->ID);
                $this->addDateApplicants($post_date, $applicants);
            }
        }

        // The Year/Month/Day Archive locations are narrower than Date Archives, which
        // lists all three granularities together. Serving the full set for them would
        // offer a Day archive as an applicant of a Year Archives template.
        $granularity = self::LOCATION_KEY_PREFIXES[$location] ?? null;
        if (null !== $granularity) {
            $applicants = array_filter(
                $applicants,
                static fn(string $key): bool => str_starts_with($key, $granularity),
                ARRAY_FILTER_USE_KEY
            );
        }

        return $applicants;
    }


    /**
     * Adds date-based applicants.
     *
     * @param string $post_date
     * @param array &$applicants
     */
    private function addDateApplicants(string $post_date, array &$applicants): void
    {
        $date_parts = explode('-', $post_date);

        // Year archive
        $year_key = sprintf('archive.date.year.%s', $date_parts[0]);
        if (!isset($applicants[$year_key])) {
            $applicants[$year_key] = new BuilderiusTemplateApplicant([
                BuilderiusTemplateApplicant::LABEL_FIELD => sprintf('%s: %s', __('Year archive', 'builderius'), $date_parts[0]),
                BuilderiusTemplateApplicant::URL_FIELD => get_year_link($date_parts[0]),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => 'date_archives',
            ]);
        }

        // Month archive
        $month_key = sprintf('archive.date.month.%s-%s', $date_parts[0], $date_parts[1]);
        if (!isset($applicants[$month_key])) {
            $applicants[$month_key] = new BuilderiusTemplateApplicant([
                BuilderiusTemplateApplicant::LABEL_FIELD => sprintf('%s: %s-%s', __('Month archive', 'builderius'), $date_parts[0], $date_parts[1]),
                BuilderiusTemplateApplicant::URL_FIELD => get_month_link($date_parts[0], $date_parts[1]),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => 'date_archives',
            ]);
        }

        // Day archive
        if (isset($date_parts[2])) {
            $day_key = sprintf('archive.date.day.%s-%s-%s', $date_parts[0], $date_parts[1], $date_parts[2]);
            if (!isset($applicants[$day_key])) {
                $applicants[$day_key] = new BuilderiusTemplateApplicant([
                    BuilderiusTemplateApplicant::LABEL_FIELD => sprintf('%s: %s-%s-%s', __('Day archive', 'builderius'), $date_parts[0], $date_parts[1], $date_parts[2]),
                    BuilderiusTemplateApplicant::URL_FIELD => get_day_link($date_parts[0], $date_parts[1], $date_parts[2]),
                    BuilderiusTemplateApplicant::CATEGORY_FIELD => 'date_archives',
                ]);
            }
        }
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
        return $location === 'date_archives'
            || $location === 'archives'
            || $location === 'entire_site'
            || isset(self::LOCATION_KEY_PREFIXES[$location]);
    }
}
