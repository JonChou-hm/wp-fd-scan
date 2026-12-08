<?php return array(
    'root' => array(
        'name' => 'atl/aec-kiosque',
        'pretty_version' => '1.0.0+no-version-set',
        'version' => '1.0.0.0',
        'reference' => null,
        'type' => 'library',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => true,
    ),
    'versions' => array(
        'atl-software/kiosque-component' => array(
            'pretty_version' => 'dev-master',
            'version' => 'dev-master',
            'reference' => '0e3b4f009090b975e1f78144e7c6c81a26030076',
            'type' => 'library',
            'install_path' => __DIR__ . '/../atl-software/kiosque-component',
            'aliases' => array(
                0 => '9999999-dev',
            ),
            'dev_requirement' => false,
        ),
        'atl/aec-kiosque' => array(
            'pretty_version' => '1.0.0+no-version-set',
            'version' => '1.0.0.0',
            'reference' => null,
            'type' => 'library',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
    ),
);
