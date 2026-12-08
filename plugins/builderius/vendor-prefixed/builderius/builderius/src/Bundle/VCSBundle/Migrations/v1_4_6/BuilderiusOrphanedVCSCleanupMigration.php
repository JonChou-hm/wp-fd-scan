<?php

namespace Builderius\Bundle\VCSBundle\Migrations\v1_4_6;

use Builderius\Bundle\VCSBundle\Manager\BuilderiusOrphanedVCSGarbageCollector;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Clears the VCS debris that accumulated before the collector existed.
 *
 * Until 1.4.6 nothing removed branches whose entity had been deleted once the
 * commit groups keeping them restorable were themselves dropped — which every
 * extraction does wholesale, and every checkout does for groups newer than the
 * restored point. The debris was therefore cumulative: one entity set's worth
 * of branches and commits per extraction, never read again by anything.
 *
 * A development site that had seen a handful of starter installs held 492
 * orphaned branches with 1,351 commits between them, only 12 of which were
 * still referenced by a group.
 *
 * The collector decides what goes; this only runs it once on upgrade so
 * existing installs do not have to wait for their next extraction to shed it.
 * Entities detached but STILL referenced by a surviving group are restorable
 * and are left exactly where they are.
 */
class BuilderiusOrphanedVCSCleanupMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    public function up(\wpdb $wpdb)
    {
        /** @var BuilderiusOrphanedVCSGarbageCollector $collector */
        $collector = $this->container->get('builderius_vcs.manager.builderius_orphaned_vcs_garbage_collector');

        $collected = $collector->collect();

        error_log(
            sprintf(
                'Builderius Migration v1.4.6: collected %d orphaned branch(es) whose entity was deleted and which no commit group still references',
                $collected
            )
        );
    }
}
