<?php

namespace EasyContent\WordPress\Source\Entity;

use EasyContent\WordPress\Implementation\Form\SearchArticlesForm;
use EasyContent\WordPress\Source\Api\Entity\Category;
use EasyContent\WordPress\Source\Api\Entity\Responses\ConnectionResponse;
use EasyContent\WordPress\Source\Api\Entity\WorkflowStatus;

interface EasyContentStorage
{
    /**
     * @param string $key
     * @return ConnectionResponse
     */
    public function fetchAll($key);

    /**
     * @return array|Category[]
     */
    public function getCategories();

    /**
     * @param SearchArticlesForm $form
     * @param string $orderColumn
     * @param string $order ASC or DESC
     * @param int $perPage
     * @param int $offset
     * @return array
     */
    public function getArticles(SearchArticlesForm $form, $orderColumn, $order, $perPage, $offset);

    /**
     * @return WorkflowStatus[]
     */
    public function getStatuses();
}
