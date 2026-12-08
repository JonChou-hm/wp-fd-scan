<?php

namespace Builderius\Bundle\FormBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;

class BuilderiusFormSubmissionsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'formSubmissions';

    public function __construct(private \WP_Query $wpQuery)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $queryArgs = [
            'post_type' => BulderiusFormSubmissionPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        $posts = $this->wpQuery->query($queryArgs);
        $submissions = [];
        foreach ($posts as $post) {
            $content = json_decode($post->post_content, true) ?? [];
            $email = $content['email'] ?? 'N/A';
            $referer = $content['referer'] ?? 'Invalid referer URL';
            $submissions[] = [
                'id' => $post->ID,
                'status' => $post->post_status === 'read' ? $post->post_status : 'unread',
                'created_at' => $post->post_date,
                'title' => $post->post_title,
                'email' => $email,
                'referer' => $referer,
                'data' => $content['data'] ?? [],
                'meta' => $content['meta'] ?? []
            ];
        }

        return $submissions;
    }
}