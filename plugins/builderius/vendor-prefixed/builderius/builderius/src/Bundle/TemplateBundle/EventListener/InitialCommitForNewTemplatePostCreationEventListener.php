<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class InitialCommitForNewTemplatePostCreationEventListener
{
    public function __construct(
        private \WP_Query $wpQuery,
        private ConfigVersions $configVersions,
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function onTemplateCreation(PostContainingEvent $event): void
    {
        $templatePost = $event->getPost();
        if ($templatePost->post_type === BuilderiusTemplatePostType::POST_TYPE) {
            $templatePostId = $templatePost->ID;
            $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
            $builderiusBranchPosts = $this->wpQuery->query([
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_parent' => $templatePostId,
                'post_status' => get_post_stati(),
                'posts_per_page' => 1,
                'name' => 'master',
            ]);
            if (empty($builderiusBranchPosts)) {
                $time = current_time('mysql');
                $branchArguments = [
                    'post_name' => 'master',
                    'post_parent' => $templatePostId,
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
                        $template = $this->templateFromPostFactory->createTemplate($templatePost);
                        $versions = $this->configVersions->current();

                        $config = [
                            'version' => $versions,
                            'modules' => [
                                'u6d4f539da' => [
                                    'id' => 'u6d4f539da',
                                    'name' => 'Component',
                                    'label' => 'Site Header',
                                    'parent' => '',
                                    'settings' => [
                                        [
                                            'name' => 'componentName',
                                            'value' => 'site_header'
                                        ]
                                    ]
                                ],
                                'ub11b2af14' => [
                                    'id' => 'ub11b2af14',
                                    'name' => 'HtmlElement',
                                    'label' => 'main',
                                    'settings' => [
                                        [
                                            'name' => 'tag',
                                            'value' => 'main'
                                        ],
                                        [
                                            'name' => 'tagClass',
                                            'value' => [
                                                'page-content'
                                            ]
                                        ],
                                        [
                                            'name' => 'htmlAttribute',
                                            'value' => [
                                                [
                                                    'name' => 'id',
                                                    'value' => 'content'
                                                ]
                                            ]
                                        ]
                                    ],
                                    'parent' => ''
                                ],
                                'u40a88d39f' => [
                                    'id' => 'u40a88d39f',
                                    'name' => 'Component',
                                    'label' => 'Site Footer',
                                    'parent' => '',
                                    'settings' => [
                                        [
                                            'name' => 'componentName',
                                            'value' => 'site_footer'
                                        ]
                                    ]
                                ]
                            ],
                            'indexes' => [
                                'root' => [
                                    'u6d4f539da',
                                    'ub11b2af14',
                                    'u40a88d39f'
                                ],
                                'ub11b2af14' => []
                            ],
                            'template' => [
                                'technology' => $template->getTechnology(),
                                'settings' => [
                                    [
                                        'name' => 'dataVars',
                                        'value' => [
                                            [
                                                'a1' => 'graphQLQuery',
                                                'b1' => 'wp',
                                                'c1' => <<<'EOF'
query {
    post {
        title: post_title
        content: post_content
    }
}
EOF
                                            ]
                                        ]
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