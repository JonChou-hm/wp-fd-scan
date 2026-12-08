<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Provider\BuilderiusCSSFrameworkProvider;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use WP_Query;

class GlobalSettingsSetPostCreationOnNewTemplatePostCreationEventListener
{
    public function __construct(
        private WP_Query $wpQuery,
        private PluginsVersionsProvider $pluginsVersionsProvider,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    /**
     * @noinspection PhpUnused
     * @throws Exception
     */
    public function onTemplateCreation(PostContainingEvent $event): void
    {
        $templatePost = $event->getPost();
        if ($templatePost->post_type === BuilderiusTemplatePostType::POST_TYPE) {
            $templatePostId = $templatePost->ID;
            $technologyTerms = get_the_terms($templatePostId, BuilderiusTemplateTechnologyTaxonomy::NAME);
            if (!empty($technologyTerms)) {
                $technologyTerm = reset($technologyTerms);
                $technology = $technologyTerm->slug;
                $this->createGlobalSettingsSetPost($technology);
            }
        }
    }

    /**
     * @throws Exception
     */
    private function createGlobalSettingsSetPost(string $technology): void
    {
        $existingGlobalSettingsSetPosts = $this->wpQuery->query([
            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'name' => $technology,
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (empty($existingGlobalSettingsSetPosts)) {
            $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
            $time = current_time('mysql');
            $globalSettingsSetArguments = [
                'post_name' => $technology,
                'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
                'post_author' => $currUserId,
                'post_date' => $time,
                'post_date_gmt' => get_gmt_from_date($time),
            ];
            $globalSettingsSetPostId = wp_insert_post(wp_slash($globalSettingsSetArguments), true);
            if (!is_wp_error($globalSettingsSetPostId)) {
                $branchArguments = [
                    'post_name' => 'master',
                    'post_parent' => $globalSettingsSetPostId,
                    'post_type' => BuilderiusBranchPostType::POST_TYPE,
                    'post_author' => $currUserId,
                    'post_date' => $time,
                    'post_date_gmt' => get_gmt_from_date($time),
                ];
                $branchPostId = wp_insert_post(wp_slash($branchArguments), true);
                if (!is_wp_error($branchPostId)) {
                    $commitArguments = [
                        'post_name' => bin2hex(random_bytes(10)),
                        'post_parent' => $branchPostId,
                        'post_type' => BuilderiusCommitPostType::POST_TYPE,
                        'post_author' => $currUserId,
                        'post_date' => $time,
                        'post_date_gmt' => get_gmt_from_date($time),
                        'post_status' => 'draft'
                    ];
                    $commitPostId = wp_insert_post(wp_slash($commitArguments), true);
                    if (!is_wp_error($commitPostId)) {
                        $config = [
                            'version' => [
                                'builderius' => $this->pluginsVersionsProvider->getPluginVersion('builderius')
                            ],
                            'template' => [
                                'technology' => $technology,
                                'settings' => [
                                    [
                                        'name' => 'responsiveStrategy',
                                        'value' => 'desktop-first'
                                    ],
                                    [
                                        'name' => 'breakpoints',
                                        'value' => [
                                            [
                                                'label' => 'Desktop',
                                                'name' => '--desktop',
                                                'width' => 1279,
                                                'width_builder' => 1279,
                                                'icon' => 'desktop',
                                                'deletable' => false
                                            ],
                                            [
                                                'label' => 'Tablet',
                                                'name' => '--tablet',
                                                'width' => 991,
                                                'width_builder' => 991,
                                                'icon' => 'tablet',
                                                'deletable' => false
                                            ],
                                            [
                                                'label' => 'Mobile',
                                                'name' => '--mobile',
                                                'width' => 478,
                                                'width_builder' => 478,
                                                'icon' => 'mobile',
                                                'deletable' => false
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'css',
                                        'value' => BuilderiusCSSFrameworkProvider::getCSS()
                                    ]
                                ]
                            ]
                        ];
                        update_post_meta(
                            $commitPostId,
                            BuilderiusCommit::CONTENT_CONFIG_FIELD,
                            wp_slash(json_encode($config))
                        );
                        $this->eventDispatcher->dispatch(
                            new PostContainingEvent(get_post($commitPostId)),
                            'builderius_commit_created'
                        );
                    }
                }
            }
        }
    }
}