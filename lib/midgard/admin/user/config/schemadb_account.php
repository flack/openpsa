<?php
return [
    'default' => [
        'description' => 'account schema',
        'l10n_db' => 'midgard.admin.user',
        'validation' => [
            [
                'callback' => [new midgard_admin_user_validator, 'is_username_available'],
            ],
        ],
        'templates' => [
            'view' => '\midcom\datamanager\template\view',
            'form' => '\midcom\datamanager\template\form',
            'plaintext' => '\midcom\datamanager\template\plaintext',
            'csv' => '\midcom\datamanager\template\csv',
        ],
        'fields' => [
            'usertype' => [
                'title' => 'user type',
                'storage' => 'usertype',
                'type' => 'select',
                'widget' => 'select',
                'type_config' => [
                    'options' => [
                        0 => 'none',
                        1 => 'user',
                        2 => 'admin'
                    ]
                 ]
            ],
            'active' => [
                'title' => 'active',
                'storage' => null,
                'type' => 'boolean',
                'widget' => 'checkbox',
            ],
            'username' => [
                // COMPONENT-REQUIRED
                'title' => 'username',
                'storage' => 'username',
                'type' => 'text',
                'widget' => 'text',
                'index_method' => 'noindex',
            ],
            'password' => [
                // COMPONENT-REQUIRED
                'title' => 'password',
                'storage' => null,
                'type' => 'text',
                'widget' => 'password',
                'index_method' => 'noindex',
                'widget_config' => [
                    'require_password' => !midcom::get()->auth->admin
                 ]
            ],
            'account' => [
                // NEEDED FOR VALIDATION
                'title'    => 'account',
                'storage'  => null,
                'type'     => 'text',
                'widget'   => 'hidden',
            ],
        ]
    ]
];