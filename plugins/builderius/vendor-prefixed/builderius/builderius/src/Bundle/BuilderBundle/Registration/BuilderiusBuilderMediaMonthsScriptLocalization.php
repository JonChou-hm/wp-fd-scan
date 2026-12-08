<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

class BuilderiusBuilderMediaMonthsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'mediaMonths';

    /**
     * The months that have uploads, newest first, as [{year, month}]: the media library's
     * "All dates" filter (the same list WordPress's own media screen offers).
     *
     * @inheritDoc
     */
    public function getPropertyData()
    {
        global $wpdb;

        // As in core's media modal: a site can provide the months itself and skip this scan
        // of every attachment (WordPress' own filter, used by large media libraries).
        $rows = apply_filters('media_library_months_with_files', null);

        if (!is_array($rows)) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DISTINCT YEAR(post_date) AS year, MONTH(post_date) AS month
                    FROM $wpdb->posts
                    WHERE post_type = %s
                    ORDER BY post_date DESC",
                    'attachment'
                )
            );
        }

        return array_map(
            static fn($row) => ['year' => (int)$row->year, 'month' => (int)$row->month],
            $rows ?: []
        );
    }
}
