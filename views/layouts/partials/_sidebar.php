<?php
use yii\helpers\Html;
use yii\helpers\Url;

$menuItems = [];

if (Yii::$app->user->isGuest) {
    $menuItems = [
        ['label' => 'Inicio', 'url' => ['/site/index'], 'icon' => 'bi-house-door'],
        ['label' => 'Entrar', 'url' => ['/site/login'], 'icon' => 'bi-person'],
    ];
} else {
    $rol = (int) (Yii::$app->user->identity->id_rol ?? 0);

    switch ($rol) {
        case 1: // administrador
            $menuItems = [
                [
                    'label' => 'Dashboard',
                    'url' => ['/site/index'],
                    'icon' => 'bi-speedometer2',
                ],
                [
                    'label' => 'Estadísticas',
                    'url' => ['/site/estadisticas'],
                    'icon' => 'bi-bar-chart-line',
                ],
                [
                    'label' => 'Usuarios - Roles',
                    'icon' => 'bi-gear',
                    'children' => [
                        ['label' => 'Usuarios y roles', 'url' => ['/usuarios/index'], 'icon' => 'bi-people'],
                        ['label' => 'Catálogo de roles', 'url' => ['/roles/index'], 'icon' => 'bi-list'],
                    ],
                ],
                [
                    'label' => 'Operación',
                    'icon' => 'bi-clipboard-check',
                    'children' => [
                        ['label' => 'Reportes e incidencias', 'url' => ['/reportes/index'], 'icon' => 'bi-exclamation-triangle'],
                        ['label' => 'Reportes especiales', 'url' => ['/reportes-especiales/index'], 'icon' => 'bi-tools'],
                        ['label' => 'Seguimiento de servicios', 'url' => ['/servicios/index'], 'icon' => 'bi-clock-history'],
                    ],
                ],
                [
                    'label' => 'Servicio Social',
                    'icon' => 'bi-mortarboard',
                    'children' => [
                        ['label' => 'Alumnos de Servicio Social', 'url' => ['/alumnos-servicio-social/index'], 'icon' => 'bi-people'],
                        ['label' => 'Turnos de Servicio Social', 'url' => ['/horarios-servicio-social/index'], 'icon' => 'bi-calendar-week'],
                        ['label' => 'Rondas programadas', 'url' => ['/rondas-programadas/index'], 'icon' => 'bi-signpost-split'],
                        ['label' => 'Historial de rondas', 'url' => ['/rondas-programadas/historial'], 'icon' => 'bi-clock-history'],
                    ],
                ],
                [
                    'label' => 'Personal y horarios',
                    'icon' => 'bi-person-badge',
                    'children' => [
                        ['label' => 'Personal de limpieza', 'url' => ['/personal/index'], 'icon' => 'bi-person-badge'],
                     //   ['label' => 'Horarios de intendencia', 'url' => ['/horarios-personal/index'], 'icon' => 'bi-calendar-week'],
                    ],
                ],
                [
                    'label' => 'Inventario',
                    'icon' => 'bi-box-seam',
                    'children' => [
                        ['label' => 'Materiales', 'url' => ['/materiales/index'], 'icon' => 'bi-box-seam'],
                     //   ['label' => 'Solicitudes de insumos', 'url' => ['/solicitudes-abastecimiento/index'], 'icon' => 'bi-box-arrow-in-down'],
                    ],
                ],
                [
                    'label' => 'Infraestructura',
                    'icon' => 'bi-building',
                    'children' => [
                        ['label' => 'Edificios', 'url' => ['/edificios/index'], 'icon' => 'bi-building'],
                        ['label' => 'Sanitarios', 'url' => ['/sanitarios/index'], 'icon' => 'bi-door-open'],
                    ],
                ],
                [
                    'label' => 'Encuestas',
                    'icon' => 'bi-emoji-smile',
                    'children' => [
                        ['label' => 'Respuestas recibidas', 'url' => ['/evaluaciones-satisfaccion/index'], 'icon' => 'bi-chat-square-text'],
                        ['label' => 'Preguntas de satisfacción', 'url' => ['/evaluaciones-satisfaccion/preguntas'], 'icon' => 'bi-emoji-smile'],
                    ],
                ],
                [
                    'label' => 'Cuestionarios de verificación',
                    'icon' => 'bi-list-check',
                    'children' => [
                        ['label' => 'Secciones del cuestionario', 'url' => ['/secciones-verificacion/index'], 'icon' => 'bi-layout-three-columns'],
                        ['label' => 'Preguntas y opciones', 'url' => ['/preguntas-verificacion/index'], 'icon' => 'bi-list-check'],
                    ],
                ],
                [
                    'label' => 'Tipos de reporte',
                    'icon' => 'bi-tags',
                    'children' => [
                        ['label' => 'Tipos de daños especiales', 'url' => ['/tipos-dano/index'], 'icon' => 'bi-tools'],
                        ['label' => 'Tipos de reporte', 'url' => ['/tipos-reporte/index'], 'icon' => 'bi-tags'],
                    ],
                ],
            ];
            break;

        case 2: // servicio social
            $menuItems = [
                ['label' => 'Seguimiento', 'url' => ['/site/index'], 'icon' => 'bi-speedometer2'],
                ['label' => 'Rondas del día', 'url' => ['/rondas-programadas/index'], 'icon' => 'bi-signpost-split'],
                ['label' => 'Mis verificaciones', 'url' => ['/verificaciones/index'], 'icon' => 'bi-clock-history'],
                ['label' => 'Reportes', 'url' => ['/reportes/index'], 'icon' => 'bi-exclamation-triangle'],
            ];
            break;

        case 3: // intendente
            $menuItems = [
                ['label' => 'Inicio', 'url' => ['/site/index'], 'icon' => 'bi-speedometer2'],
                ['label' => 'Reportes', 'url' => ['/reportes/index'], 'icon' => 'bi-exclamation-triangle'],
                ['label' => 'Historial', 'url' => ['/reportes/index'], 'icon' => 'bi-clock-history'],
            ];
            break;

        case 4: // almacen
            $menuItems = [
                ['label' => 'Inicio', 'url' => ['/site/index'], 'icon' => 'bi-speedometer2'],
                ['label' => 'Catálogo de materiales', 'url' => ['/materiales/index'], 'icon' => 'bi-box-seam'],
                ['label' => 'Entradas', 'url' => ['/movimientos-inventario/create', 'tipo' => 'entrada'], 'icon' => 'bi-box-arrow-in-down'],
                ['label' => 'Salidas y entregas', 'url' => ['/movimientos-inventario/create-salida'], 'icon' => 'bi-box-arrow-up'],
               // ['label' => 'Solicitudes de insumos', 'url' => ['/solicitudes-abastecimiento/index'], 'icon' => 'bi-clipboard-check'],
                ['label' => 'Historial', 'url' => ['/movimientos-inventario/index'], 'icon' => 'bi-clock-history'],
            ];
            break;

        default:
            $menuItems = [
                ['label' => 'Inicio', 'url' => ['/site/index'], 'icon' => 'bi-house-door'],
            ];
    }
}

$currentController = Yii::$app->controller->id;
$currentAction     = Yii::$app->controller->action->id ?? 'index';
$currentTipo       = Yii::$app->request->get('tipo');
?>

<aside id="sanitec-sidebar" class="sanitec-sidebar">
    <div class="sidebar-logo text-center py-3">
        <?= Html::a(
            Html::img('@web/images/logo-tec.jpg', [
                'alt' => 'TecNM Matamoros',
                'class' => 'img-fluid',
                'style' => 'max-height: 110px;',
            ]),
            Url::home()
        ) ?>
        <div class="small text-muted mt-2">SANITEC</div>
    </div>

    <nav class="sidebar-nav">
        <ul class="nav flex-column px-2">
            <?php foreach ($menuItems as $item):

                // item directo
                if (empty($item['children'])) {
                    $ruta = $item['url'][0] ?? '';
                    $tipoItem = $item['url']['tipo'] ?? null;

                    $partes = explode('/', trim($ruta, '/'));
                    $ctrlItem = $partes[0] ?? '';
                    $accionItem = $partes[1] ?? 'index';

                    $isActive = ($ctrlItem === $currentController && $accionItem === $currentAction);
                    if ($tipoItem !== null) {
                        $isActive = $isActive && ($tipoItem === $currentTipo);
                    }
                    ?>
                    <li class="nav-item">
                        <?= Html::a(
                            '<i class="bi ' . ($item['icon'] ?? 'bi-circle') . ' me-2"></i> ' . Html::encode($item['label']),
                            $item['url'],
                            [
                                'class' => 'nav-link sanitec-nav-link' . ($isActive ? ' active' : ''),
                                'encode' => false,
                            ]
                        ) ?>
                    </li>
                    <?php
                    continue;
                }

                // grupo con hijos
                $hijoActivo = false;
                foreach ($item['children'] as $hijo) {
                    if (!isset($hijo['url'])) {
                        continue;
                    }
                    $partes = explode('/', trim($hijo['url'][0] ?? '', '/'));
                    $ctrlHijo = $partes[0] ?? '';
                    $accionHijo = $partes[1] ?? 'index';
                    if ($ctrlHijo === $currentController && $accionHijo === $currentAction) {
                        $hijoActivo = true;
                        break;
                    }
                }

                $grupoId = 'grupo-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $item['label']));
                ?>
                <li class="nav-item nav-group">
                    <button type="button"
                            class="nav-link sanitec-nav-link nav-group-toggle<?= $hijoActivo ? ' active-group' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#<?= $grupoId ?>"
                            aria-expanded="<?= $hijoActivo ? 'true' : 'false' ?>"
                            aria-controls="<?= $grupoId ?>">
                        <i class="bi <?= $item['icon'] ?? 'bi-circle' ?> me-2"></i>
                        <span class="nav-group-label"><?= Html::encode($item['label']) ?></span>
                        <i class="bi bi-chevron-down nav-group-arrow"></i>
                    </button>

                    <div class="collapse<?= $hijoActivo ? ' show' : '' ?>" id="<?= $grupoId ?>">
                        <ul class="nav flex-column nav-group-children">
                            <?php foreach ($item['children'] as $hijo):
                                // saltar hijos mal formados (sin url)
                                if (!isset($hijo['url'])) {
                                    continue;
                                }

                                $partes = explode('/', trim($hijo['url'][0] ?? '', '/'));
                                $ctrlHijo = $partes[0] ?? '';
                                $accionHijo = $partes[1] ?? 'index';
                                $isActive = ($ctrlHijo === $currentController && $accionHijo === $currentAction);
                                ?>
                                <li class="nav-item">
                                    <?= Html::a(
                                        '<i class="bi ' . ($hijo['icon'] ?? 'bi-circle') . ' me-2"></i> ' . Html::encode($hijo['label']),
                                        $hijo['url'],
                                        [
                                            'class' => 'nav-link sanitec-nav-link nav-child-link' . ($isActive ? ' active' : ''),
                                            'encode' => false,
                                        ]
                                    ) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
</aside>