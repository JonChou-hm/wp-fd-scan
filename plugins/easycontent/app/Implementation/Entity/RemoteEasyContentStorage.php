<?php

namespace EasyContent\WordPress\Implementation\Entity;

use EasyContent\WordPress\Implementation\Form\SearchArticlesForm;
use EasyContent\WordPress\Implementation\Http\Client;
use EasyContent\WordPress\Implementation\Http\Method;
use EasyContent\WordPress\Source\Api\Entity\Category;
use EasyContent\WordPress\Source\Api\Entity\Responses\ConnectionResponse;
use EasyContent\WordPress\Source\Api\Entity\WorkflowStatus;
use EasyContent\WordPress\Source\Entity\EasyContentStorage;

final class RemoteEasyContentStorage implements EasyContentStorage
{
    /** @var Client $httpClient */
    private $httpClient;
    /** @var DbWorkflowStatusStorage $statuses */
    private $statuses;

    public function __construct(Client $httpClient, DbWorkflowStatusStorage $statuses)
    {
        $this->httpClient = $httpClient;
        $this->statuses = $statuses;
    }

    public function fetchAll($key)
    {
        $client = new Client($key);
        $response = $client->post('connect');
        $payload = json_decode($response->get_data(), true);
        return ConnectionResponse::fromState($payload);
    }

    public function getCategories()
    {
        $response = $this->httpClient->get('categories');
        $payload = json_decode($response->get_data(), true);

        return array_map(function(array $row) { return Category::fromState($row); }, $payload);
    }

    public function getArticles(SearchArticlesForm $form, $orderColumn, $order, $perPage, $offset)
    {
        $name = $form->getArticleName();
        $statusId = $form->getStatusId();
        $syncStatus = $form->getSynchronizationStatus();

        $requestParameters = [
            'articleName' => $name === '' ? null : $name,
            'statusId' => $statusId === 0 ? null : $statusId,
            'orderBy' => $orderColumn,
            'order' => $order,
            'perPage' => $perPage,
            'offset' => $offset,
            'include' => [],
            'exclude' => [],
        ];

        if ($syncStatus === 'synced') {
            $requestParameters['include'] = $this->getSyncedArticlesIds();
        } elseif ($syncStatus === 'not_synced') {
            $requestParameters['exclude'] = $this->getSyncedArticlesIds();
        }

        $response = $this->httpClient->post('articles?fetch=1', $requestParameters);
        $results = json_decode($response->get_data(), true);

        if ($results === []) {
            return [
                'items' => [],
                'total' => 0,
            ];
        }

        $stagesIds = array_unique(array_column($results, 'current_workflow_stage_id'));
        $stages = $this->statuses->findByIds($stagesIds);
        $articlesIds = array_unique(array_column($results, 'id'));
        $syncTime = $this->getSyncTime($articlesIds);

        foreach ($results as $i => $result) {
            if (isset($stages[$result['current_workflow_stage_id']])) {
                $results[$i]['color'] = $stages[$result['current_workflow_stage_id']]->getColor();
                $results[$i]['name'] = $stages[$result['current_workflow_stage_id']]->getName();
            }

            if (isset($syncTime[$result['id']])) {
                $results[$i]['sync_time'] = $syncTime[$result['id']]['sync_time'];
                $results[$i]['post_id'] = $syncTime[$result['id']]['post_id'];
            }
        }

        $headers = $response->get_headers();

        return [
            'items' => $results,
            'total' => $headers['X-Pagination-Total-Count'],
        ];
    }

    /**
     * @return int[]
     */
    private function getSyncedArticlesIds()
    {
        global $wpdb;
        $tableName = "{$wpdb->prefix}easycontent_article_post";
        $query = "SELECT `article_id` FROM `$tableName`;";
        return $wpdb->get_col($query);
    }

    /**
     * @param int[] $articlesIds
     * @return array<int, int>
     */
    private function getSyncTime(array $articlesIds)
    {
        if ($articlesIds === []) {
            return [];
        }

        global $wpdb;
        $tableName = "{$wpdb->prefix}easycontent_article_post";

        $in = implode(', ', array_unique($articlesIds));
        $query = "SELECT `article_id`, `post_id`, `sync_time` FROM `$tableName` WHERE `article_id` IN ($in);";
        $rows = $wpdb->get_results($query, ARRAY_A);

        if (!is_array($rows)) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $result[$row['article_id']] = $row;
        }

        return $result;
    }

    public function getStatuses()
    {
        $response = $this->httpClient->get('stages');
        $payload = json_decode($response->get_data(), true);

        return array_map(function(array $row) { return WorkflowStatus::fromState($row); }, $payload);
    }
}
