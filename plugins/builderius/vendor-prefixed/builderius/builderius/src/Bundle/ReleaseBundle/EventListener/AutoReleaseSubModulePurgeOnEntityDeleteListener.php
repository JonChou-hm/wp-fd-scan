<?php

namespace Builderius\Bundle\ReleaseBundle\EventListener;

use Builderius\Bundle\ReleaseBundle\Manager\BuilderiusAutoReleaseSubModulesManager;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Deleting a template or component used to leave its published sub-module behind, so
 * the front end went on rendering the deleted entity — and, because that stray still
 * matched the same apply rule, it could outrank whatever replaced it, which is what
 * made autopublish look like it had stopped working.
 *
 * Only the rolling "auto" release is pruned. Tagged releases are snapshots; a deletion
 * today must not rewrite what 1.0.0 shipped.
 */
class AutoReleaseSubModulePurgeOnEntityDeleteListener
{
    public function __construct(
        private BuilderiusAutoReleaseSubModulesManager $manager,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function onEntityDeletion(object $event): void
    {
        $post = method_exists($event, 'getPost') ? $event->getPost() : null;
        if (!$post) {
            return;
        }
        // The title is the fallback key for sub-modules written before the owner id
        // was recorded, and it has to be the one the entity is being deleted under.
        $removed = $this->manager->removeSubModulesForOwner((int)$post->ID, $post->post_title);
        if ($removed) {
            // The published CSS still carries the removed entity's rules.
            $this->eventDispatcher->dispatch(
                new ConfigContainingEvent([]),
                'builderius_generate_prod_css_assets'
            );
        }
    }
}
