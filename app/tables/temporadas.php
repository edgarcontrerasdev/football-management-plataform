<?php
return [
    [
        'type' => 'text',
        'field' => 'temporada',
        'title' => 'TEMPORADA'
    ],
    [
        'type' => 'text',
        'field' => 'propietario_nombre',
        'title' => 'PROPIETARIO'
    ],
    [
        'type' => 'status',
        'field' => 'estado',
        'title' => 'ESTADO',
        'source' => 'temporadas'
    ],
    [
        'type' => 'date',
        'field' => 'fecha_inicio',
        'title' => 'FECHA DE ALTA'
    ],
    [
        'type' => 'date',
        'field' => 'fecha_fin',
        'title' => 'FECHA DE FIN'
    ],
    [
        'type' => 'actions',
        'title' => 'ACCIONES',
        'actions' => [
            [
                'icon' => 'eye',
                'url' => 'index.php?page=temporadas&action=show&id={id}',
                'title' => 'Ver',
                'class' => '',
                'read_only' => true
            ],
            [
                'icon' => 'pencil',
                'url' => 'index.php?page=temporadas&action=edit&id={id}',
                'title' => 'Editar',
                'class' => 'btn-edit',
                'show_if' => [
                    'field' => 'estado',
                    'values' => ['borrador', 'planeada']
                ]
            ]
        ]
    ]
];