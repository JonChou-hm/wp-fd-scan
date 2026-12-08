<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\VCSBundle\Context\BuilderiusCheckoutContext;
use Builderius\Bundle\VCSBundle\Converter\BuilderiusVCSOwnerToAttributesConverter;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Manager\BuilderiusDeletedOwnersTermMetaManager;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class DeleteBranchesAndCommitsOnBuilderiusTemplatePostDeleteHook extends AbstractAction
{
    /**
     * @var \WP_Query
     */
    private $wpQuery;

    /**
     * @var BuilderiusBranchFromPostFactory
     */
    private $branchFactory;

    /**
     * @param \WP_Query $wpQuery
     * @return $this
     */
    public function setWpQuery(\WP_Query $wpQuery)
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    /**
     * @param BuilderiusBranchFromPostFactory $branchFactory
     * @return $this
     */
    public function setBranchFactory(BuilderiusBranchFromPostFactory $branchFactory)
    {
        $this->branchFactory = $branchFactory;

        return $this;
    }

    /**
     * @var BuilderiusTemplateFromPostFactory
     */
    private $templateFactory;

    /**
     * @var BuilderiusVCSOwnerToAttributesConverter
     */
    private $ownerToAttributesConverter;

    /**
     * @var BuilderiusDeletedOwnersTermMetaManager
     */
    private $deletedOwnersTermMetaManager;

    /**
     * @return $this
     */
    public function setTemplateFactory(BuilderiusTemplateFromPostFactory $templateFactory)
    {
        $this->templateFactory = $templateFactory;

        return $this;
    }

    /**
     * @return $this
     */
    public function setOwnerToAttributesConverter(BuilderiusVCSOwnerToAttributesConverter $converter)
    {
        $this->ownerToAttributesConverter = $converter;

        return $this;
    }

    /**
     * @return $this
     */
    public function setDeletedOwnersTermMetaManager(BuilderiusDeletedOwnersTermMetaManager $manager)
    {
        $this->deletedOwnersTermMetaManager = $manager;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $postId = $args[0];
        $templatePost = $this->wpQuery->query([
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'p' => $postId,
            'post_status' => get_post_stati()
        ]);
        if ($templatePost) {
            $builderiusBranchPosts = $this->wpQuery->query([
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_parent' => $postId,
                'post_status' => get_post_stati()
            ]);
            if (!empty($builderiusBranchPosts)) {
                // Outside a checkout (trash emptied / WP trash auto-purge): if any of
                // this entity's commits belongs to a commit group, the entity is
                // DETACHED instead of destroyed — its identity is stashed on every
                // referencing group so checkout can recreate it, and its branches +
                // commits survive orphaned. During a checkout the timeline after the
                // restored point is already discarded, so destruction is final.
                if (!BuilderiusCheckoutContext::isActive()) {
                    $referencingTags = [];
                    foreach ($builderiusBranchPosts as $builderiusBranchPost) {
                        $builderiusBranch = $this->branchFactory->createBranch($builderiusBranchPost);
                        foreach ($builderiusBranch->getCommits() as $builderiusTemplateCommit) {
                            $terms = wp_get_post_terms(
                                $builderiusTemplateCommit->getId(),
                                BuilderiusVCSTagTaxonomy::NAME,
                                ['fields' => 'slugs']
                            );
                            if (is_wp_error($terms)) {
                                continue;
                            }
                            foreach ($terms as $term) {
                                if (str_starts_with($term, 'save_')) {
                                    $referencingTags[$term] = true;
                                }
                            }
                        }
                    }
                    if (!empty($referencingTags) && $this->templateFactory && $this->ownerToAttributesConverter && $this->deletedOwnersTermMetaManager) {
                        $owner = $this->templateFactory->createTemplate(reset($templatePost));
                        $attributes = $this->ownerToAttributesConverter->convert($owner);
                        foreach (array_keys($referencingTags) as $tagSlug) {
                            $this->deletedOwnersTermMetaManager->addDeletedOwner($tagSlug, $postId, $attributes);
                        }

                        return; // keep branches + commits — groups still reference them
                    }
                }
                $ids = [];
                foreach ($builderiusBranchPosts as $builderiusBranchPost) {
                    $builderiusBranch = $this->branchFactory->createBranch($builderiusBranchPost);
                    $ids[] = $builderiusBranch->getId();
                    foreach ($builderiusBranch->getCommits() as $builderiusTemplateCommit) {
                        $ids[] = $builderiusTemplateCommit->getId();
                    }
                }
                if (!empty($ids)) {
                    global $wpdb;
                    $deletePostsQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.ID IN (%3$s)',
                        $wpdb->posts,
                        $wpdb->posts,
                        join(',', $ids)
                    );
                    $deletePostsMetaQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.post_id IN (%3$s)',
                        $wpdb->postmeta,
                        $wpdb->postmeta,
                        join(',', $ids)
                    );
                    $deletePostsTermsQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.object_id IN (%3$s)',
                        $wpdb->term_relationships,
                        $wpdb->term_relationships,
                        join(',', $ids)
                    );
                    $wpdb->query($deletePostsQuery);
                    $wpdb->query($deletePostsMetaQuery);
                    $wpdb->query($deletePostsTermsQuery);
                }
            }
        }
    }
}
