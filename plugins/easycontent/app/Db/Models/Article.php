<?php

namespace EasyContent\WordPress\Db\Models;

use EasyContent\WordPress\Db\BaseModel;
use EasyContent\WordPress\Implementation\Form\SearchArticlesForm;
use EasyContent\WordPress\Plugin;

/**
 * @property integer $id Identical to remote article's ID
 * @property integer $current_workflow_stage_id
 * @property string $topic_name
 * @property string $title
 * @property integer $updated Timestamp that represents when remote article was updated last time
 */
class Article extends BaseModel
{
    public static function getByPostId($postId)
    {
        $postId = (int)$postId;

        $wpdb = static::getWpdb();
        $tableName = static::tableName();
        $junctionTableName = ArticlePost::tableName();

        $query = "SELECT `{$tableName}`.`id`, `current_workflow_stage_id`, `topic_name`, `title`, `updated`
            FROM `{$tableName}`
            RIGHT JOIN `{$junctionTableName}` ON `{$junctionTableName}`.`article_id` = `{$tableName}`.`id`
            WHERE `post_id` = {$postId}
            AND `{$tableName}`.`id` IS NOT NULL
            LIMIT 1;";

        $row = $wpdb->get_row( $query, ARRAY_A );

        return $row ? static::create( $row ) : null;
    }

    public static function getFieldNames()
    {
        return ['id', 'current_workflow_stage_id', 'topic_name', 'title', 'updated'];
    }

    public function getEditRemoteArticleUrl()
    {
        $plugin = Plugin::getInstance();
        $base = $plugin->getMisc()->editUrlBase;

        return ! $base ? '#' : "{$base}{$this->id}";
    }

    /**
     * @return null|WorkflowStage
     */
    public function getCurrentWorkflowStage()
    {
        try {
            return WorkflowStage::findByKey( $this->current_workflow_stage_id );
        } catch ( \Exception $e ) {
            return null;
        }
    }
}
