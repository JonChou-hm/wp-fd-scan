<?php return array(
    'root' => array(
        'name' => 'pinecast/wordpress-sync',
        'pretty_version' => 'dev-master',
        'version' => 'dev-master',
        'reference' => 'ce4a44a5407772a67c60780d920c23588ea896dd',
        'type' => 'library',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => true,
    ),
    'versions' => array(
        'php-stubs/wordpress-stubs' => array(
            'pretty_version' => 'v7.0.0',
            'version' => '7.0.0.0',
            'reference' => 'd74b963ed4f47303859bf73c741c80f554c83dc6',
            'type' => 'library',
            'install_path' => __DIR__ . '/../php-stubs/wordpress-stubs',
            'aliases' => array(),
            'dev_requirement' => true,
        ),
        'pinecast/wordpress-sync' => array(
            'pretty_version' => 'dev-master',
            'version' => 'dev-master',
            'reference' => 'ce4a44a5407772a67c60780d920c23588ea896dd',
            'type' => 'library',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
    ),
);
