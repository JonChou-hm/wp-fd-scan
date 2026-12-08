<?php

namespace Builderius\Bundle\ImportExportBundle\EventListener;

use Builderius\Bundle\ImportExportBundle\Validation\ImageReferenceValidator;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;

class ImageValidationOnCommitListener
{
    public function __construct(
        private ImageReferenceValidator $imageValidator
    ) {
    }

    public function onCommitCreation(PostContainingEvent $event): void
    {
        $post = $event->getPost();
        $configJson = get_post_meta($post->ID, BuilderiusCommit::CONTENT_CONFIG_FIELD, true);

        if (empty($configJson)) {
            return;
        }

        $config = is_string($configJson) ? json_decode($configJson, true) : $configJson;
        if (!is_array($config)) {
            return;
        }

        $warnings = $this->imageValidator->validateContentConfig($config);

        if (!empty($warnings)) {
            update_post_meta($post->ID, '_image_warnings', wp_json_encode($warnings));
        } else {
            delete_post_meta($post->ID, '_image_warnings');
        }
    }
}
