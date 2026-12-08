<?php return array(
    'root' => array(
        'pretty_version' => '1.1.1',
        'version' => '1.1.1.0',
        'type' => 'wordpress-plugin',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'reference' => NULL,
        'name' => 'easycontent/easycontent-wordpress',
        'dev' => false,
    ),
    'versions' => array(
        'easycontent/easycontent-wordpress' => array(
            'pretty_version' => '1.1.1',
            'version' => '1.1.1.0',
            'type' => 'wordpress-plugin',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'reference' => NULL,
            'dev_requirement' => false,
        ),
        'mihaoo/easycontent-html-handler' => array(
            'pretty_version' => 'dev-master',
            'version' => 'dev-master',
            'type' => 'library',
            'install_path' => __DIR__ . '/../mihaoo/easycontent-html-handler',
            'aliases' => array(
                0 => '9999999-dev',
            ),
            'reference' => '96f713f4fbda252e46f6ade18e4c90e21a583f27',
            'dev_requirement' => false,
        ),
    ),
);
