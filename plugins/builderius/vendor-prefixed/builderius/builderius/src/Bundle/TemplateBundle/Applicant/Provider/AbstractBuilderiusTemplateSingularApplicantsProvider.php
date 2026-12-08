<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;
use Builderius\Bundle\TemplateBundle\Event\PostPermalinkGenerationEvent;
use WP_Post;

abstract class AbstractBuilderiusTemplateSingularApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
{
    protected function convertPostToApplicant(
        WP_Post  $post,
        ?string  $label = null,
        ?string  $category = null,
        int $sortOrder = 10
    ): BuilderiusTemplateApplicantInterface
    {
        if ($label === null) {
            $label = ucfirst($post->post_title);
        }
        
        // Generate the default permalink
        $permalink = get_permalink($post);
        
        // Dispatch event to allow modification of permalink (e.g., for WPML language context)
        if ($this->eventDispatcher) {
            $event = new PostPermalinkGenerationEvent($post, $permalink);
            $this->eventDispatcher->dispatch($event, 'builderius_post_applicant_permalink');
            $permalink = $event->getPermalink();
        }
        
        return new BuilderiusTemplateApplicant([
            BuilderiusTemplateApplicant::LABEL_FIELD => $label,
            BuilderiusTemplateApplicant::URL_FIELD => $permalink,
            BuilderiusTemplateApplicant::CATEGORY_FIELD => $category,
            BuilderiusTemplateApplicant::SORT_ORDER_FIELD => $sortOrder
        ]);
    }
}