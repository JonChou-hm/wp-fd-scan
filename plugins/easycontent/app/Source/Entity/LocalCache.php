<?php

namespace EasyContent\WordPress\Source\Entity;

interface LocalCache
{
    public function all();
    public function batchDelete(array $items);
    public function insert($item);
    public function update($item);
}
