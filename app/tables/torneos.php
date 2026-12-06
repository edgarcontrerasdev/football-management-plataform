<?php
return [
    [
        'type' => 'text',
        'field' => 'nombre',
        'title' => 'TORNEO'
    ],
    [
        'type' => 'text',
        'field' => 'liga',
        'title' => 'LIGA'
    ],
    [
        'type' => 'date',
        'field' => 'fecha_inicio',
        'title' => 'INICIO'
    ],
    [
        'type' => 'date',
        'field' => 'fecha_fin',
        'title' => 'TERMINA'
    ],
    [
        'type' => 'status',
        'field' => 'estado',
        'title' => 'ESTADO',
        'source' => 'general'
    ],
    [
        'type' => 'actions',
        'title' => 'ACCIONES',
        'actions' => [
            [
                'icon' => 'eye',
                'url' => 'index.php?page=torneos&action=detalle&id={id}',
                'title' => 'Ver torneo',
                'class' => '',
                'read_only' => true
            ]
        ]
    ]
];
