<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Event\DeliverableContainingEvent;
use Builderius\Bundle\DeliverableBundle\Extraction\BuilderiusExtractionQuarantine;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldExtractReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'extractRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory,
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusExtractionQuarantine $quarantine
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        return $this->process($args);
    }

    public function process ($args): array
    {
        /*
         * A full release import is minutes of work, not seconds.
         *
         * Installing the Architecture Studio starter measured 43.6s on a local
         * machine with nothing else running: download, unzip, then create every
         * template, component and page it contains. PHP's default web limit is 30s
         * and most shared hosts set the same, so the request was killed partway —
         * surfacing as a 500 from deep inside validation rather than as a timeout,
         * with a half-imported site left behind.
         *
         * Guarded because hosts may disable set_time_limit(); where they do, the
         * import is no worse off than before.
         */
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        wp_raise_memory_limit('admin');

        $postToBeExtracted = get_post((int)$args['id']);
        if (empty($postToBeExtracted) || empty($postToBeExtracted->ID) ||
            BulderiusReleasePostType::POST_TYPE !== $postToBeExtracted->post_type) {
            throw new \Exception('Invalid Release ID.', 400);
        }
        // The before_extraction listeners park every existing template,
        // component and settings set; the extraction listeners rebuild them
        // from the release. Both halves have to succeed for the site to be in
        // a usable state, so anything thrown in between puts the originals
        // back before the error is reported.
        try {
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeExtracted),
                'builderius_release_before_extraction'
            );
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeExtracted),
                'builderius_deliverable_before_extraction'
            );

            $release = $this->releaseFromPostFactory->createRelease($postToBeExtracted);
            $this->eventDispatcher->dispatch(
                new DeliverableContainingEvent($release),
                'builderius_release_extraction'
            );
            $this->eventDispatcher->dispatch(
                new DeliverableContainingEvent($release),
                'builderius_deliverable_extraction'
            );

            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeExtracted),
                'builderius_release_extracted'
            );
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeExtracted),
                'builderius_deliverable_extracted'
            );
        } catch (\Throwable $e) {
            $this->quarantine->rollback();

            throw $e;
        }

        $this->quarantine->commit();

        // The replaced entities are only really gone once the quarantine is
        // committed — until this line they were merely parked on another post
        // type, rows still present. Anything that has to see the FINAL state
        // needs its own signal here rather than `builderius_deliverable_
        // extracted`, which fires while the originals are still around. Today
        // that is collecting the branches and commits those entities left
        // behind, now that the groups referencing them have been dropped.
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeExtracted),
            'builderius_deliverable_extraction_committed'
        );

        return ['result' => true, 'message' => 'Release was extracted successfully.'];
    }
}
