<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostFeaturedImageResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'featured_image';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \stdClass
    {
        $result = new \stdClass();
        $result->title = null;
        $result->alt_text = null;
        $result->caption = null;
        $result->description = null;
        $result->file_url = null;
        $result->width = null;
        $result->height = null;
        $result->sizes = [];
        foreach (wp_get_registered_image_subsizes() as $name => $attr) {
            $result->sizes[$name] = null;
        }

        if (isset($args['size'])) {
            $result->size_set = true;
        }
        if (!has_post_thumbnail($objectValue)) {
            return $result;
        }
        /** @var \WP_Post $objectValue */
        $id = get_post_thumbnail_id($objectValue);
        $result->id = $id;
        $post = get_post($id);
        if ($post instanceof \WP_Post) {
            $result->title = $post->post_title;
            $result->caption = $post->post_excerpt;
            $result->description = $post->post_content;
            $meta = get_post_meta($id, '', true);
            if (!isset($meta['_wp_attachment_metadata'])) {
                return $result;
            }
            if (isset($meta['_wp_attachment_image_alt'])) {
                $result->alt_text = $meta['_wp_attachment_image_alt'][0];
            }
            $data = unserialize($meta['_wp_attachment_metadata'][0]);
            $baseUrl = wp_get_upload_dir()['baseurl'];
            $result->file_url = sprintf(
                '%s/%s',
                $baseUrl,
                $data['file']
            );
            $result->width = $data['width'];
            $result->height = $data['height'];
            $fileFolders = explode('/', $data['file']);
            $sizeFolders = $fileFolders;
            foreach ($data['sizes'] as $size => $sizeData) {
                $sizeFolders[count($fileFolders) - 1] = $sizeData['file'];
                $result->sizes[$size] = sprintf(
                    '%s/%s',
                    $baseUrl,
                    implode('/', $sizeFolders)
                );
            }
            if (isset($args['size'])) {
                if (is_array($data['sizes']) && isset($data['sizes'][$args['size']])
                    && is_array($data['sizes'][$args['size']])) {
                    $fileFolders[count($fileFolders) - 1] = $data['sizes'][$args['size']]['file'];
                    $result->file_url = sprintf(
                        '%s/%s',
                        $baseUrl,
                        implode('/', $fileFolders)
                    );
                    $result->width = $data['sizes'][$args['size']]['width'];
                    $result->height = $data['sizes'][$args['size']]['height'];
                }
            }
        }

        return $result;
    }
}