<?php

class SideBarMetaBox {

    private $display;
    private $mine_entities;

    function __construct ($display, $mine_entities) {
        // Construct
        $this->display = $display;
        $this->mine_entities = $mine_entities;
    }

     public function init() {
        
        switch ($this->mine_entities) {
            case '1':
              $include = ['post','page'];
             break;

            case '2':
              $include = ['post'];
            break;

            case '3':
             $include = ['page'];
            break;
        }

        return array(
            'Enstract',
            'Enstract',
            array($this->display, 'render'),
            array($include),
            'side',
            'high'
        );
    }
}