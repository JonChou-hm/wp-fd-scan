<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

class BuilderiusAdminLinksScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'adminLinks';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        global $_parent_pages;

        if (!isset($_parent_pages['builderius'])) {
            $_parent_pages['builderius'] = 'builderius';
        }
        if (!isset($_parent_pages['builderius-templates'])) {
            $_parent_pages['builderius-templates'] = 'builderius-templates';
        }
        if (!isset($_parent_pages['builderius-releases'])) {
            $_parent_pages['builderius-releases'] = 'builderius-releases';
        }
        if (!isset($_parent_pages['builderius-form-submissions'])) {
            $_parent_pages['builderius-form-submissions'] = 'builderius-form-submissions';
        }

        // The builder's Quick Access panel (logo menu) shows these in groups, in this order:
        // builderius, wordpress, fields, wpSettings. A link without a group is a Builderius one.
        $links = [
            [
                'title' => __('Builderius Home', 'builderius'),
                'url' => menu_page_url('builderius', false),
                'group' => 'builderius'
            ],
            [
                'title' => __('Templates', 'builderius'),
                'url' => menu_page_url('builderius-templates', false),
                'group' => 'builderius'
            ],
            [
                'title' => __('Releases', 'builderius'),
                'url' => menu_page_url('builderius-releases', false),
                'group' => 'builderius'
            ],
            [
                'title' => __('Form Submissions', 'builderius'),
                'url' => menu_page_url('builderius-form-submissions', false),
                'group' => 'builderius'
            ],
            [
                'title' => __('Dashboard'),
                'url' => get_dashboard_url(),
                'group' => 'wordpress'
            ],
            [
                'title' => __('Pages'),
                'url' => admin_url('edit.php?post_type=page'),
                'group' => 'wordpress',
                'cap' => 'edit_pages'
            ],
            [
                'title' => __('Posts'),
                'url' => admin_url('edit.php'),
                'group' => 'wordpress',
                'cap' => 'edit_posts'
            ],
            // the site's own post types (Products, Events, …) come here: see below
            '__custom_post_types__',
            [
                'title' => __('Media Library'),
                'url' => admin_url('upload.php'),
                'group' => 'wordpress',
                'cap' => 'upload_files'
            ],
            [
                'title' => __('Plugins'),
                'url' => admin_url('plugins.php'),
                'group' => 'wordpress',
                'cap' => 'activate_plugins'
            ],
        ];

        // Custom post types with their own admin screen, by their own name, after Posts.
        // Builderius' own and the ACF / Meta Box definitions (listed below) stay out.
        $customPostTypes = [];
        foreach (get_post_types(['_builtin' => false, 'show_ui' => true], 'objects') as $postType) {
            if (empty($postType->show_in_menu) ||
                0 === strpos($postType->name, 'builderius') ||
                preg_match('/^(acf-|mb-|meta-box$)/', $postType->name)) {
                continue;
            }
            $customPostTypes[] = [
                'title' => $postType->labels->name,
                'url' => admin_url('edit.php?post_type=' . $postType->name),
                'group' => 'wordpress',
                'cap' => $postType->cap->edit_posts ?? 'edit_posts'
            ];
        }
        $at = array_search('__custom_post_types__', $links, true);
        array_splice($links, $at, 1, $customPostTypes);

        // ACF and Meta Box: each screen is listed only when its post type exists, i.e. when
        // the plugin (and, for Meta Box, the extension that adds that screen) is active.
        $fieldScreens = [
            'acf-post-type' => __('Acf post types', 'builderius'),
            'acf-taxonomy' => __('Acf taxonomies', 'builderius'),
            'acf-field-group' => __('Acf field groups', 'builderius'),
            'mb-post-type' => __('Meta box post types', 'builderius'),
            'mb-taxonomy' => __('Meta box taxonomies', 'builderius'),
            'meta-box' => __('Meta box fields', 'builderius'),
        ];
        foreach ($fieldScreens as $postType => $title) {
            if (post_type_exists($postType)) {
                $object = get_post_type_object($postType);
                $links[] = [
                    'title' => $title,
                    'url' => admin_url('edit.php?post_type=' . $postType),
                    'group' => 'fields',
                    'cap' => $object && isset($object->cap->edit_posts) ? $object->cap->edit_posts : 'manage_options'
                ];
            }
        }

        $links = array_merge($links, [
            [
                'title' => __('Wordpress settings', 'builderius'),
                'url' => admin_url('options-general.php'),
                'group' => 'wpSettings',
                'cap' => 'manage_options'
            ],
            [
                'title' => __('Wordpress reading', 'builderius'),
                'url' => admin_url('options-reading.php'),
                'group' => 'wpSettings',
                'cap' => 'manage_options'
            ],
            [
                'title' => __('Wordpress media', 'builderius'),
                'url' => admin_url('options-media.php'),
                'group' => 'wpSettings',
                'cap' => 'manage_options'
            ],
        ]);

        // Only the screens this user can open; the capability itself is not sent.
        return array_values(array_map(
            static function (array $link): array {
                unset($link['cap']);

                return $link;
            },
            array_filter($links, static fn(array $link): bool => empty($link['cap']) || current_user_can($link['cap']))
        ));
    }
}
