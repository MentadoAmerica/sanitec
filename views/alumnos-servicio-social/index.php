<?php

use app\models\AlumnosServicioSocial;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\ActionColumn;
use yii\grid\GridView;

/** @var yii\web\View $this */
/** @var app\models\AlumnosServicioSocialSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var int $totalActivos */
/** @var int $totalInactivos */

$this->title = 'Alumnos de servicio social';
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">Alumnos de servicio social</h1>
        </div>
        <div class="admin-page-actions">
            <?= Html::a(
                '<i class="bi bi-plus-lg me-2"></i>Registrar alumno',
                ['create'],
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
        </div>
    </header>

    <div class="admin-alert admin-alert-warning" style="margin-bottom:16px;">
        <i class="bi bi-info-circle-fill"></i>
        <div>
            Los alumnos no necesitan cuenta propia: acceden con la cuenta compartida de Servicio Social y se identifican con su PIN
            al finalizar el cuestionario.
        </div>
    </div>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-label">Activos</div>
            <div class="admin-stat-value"><?= number_format($totalActivos) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Inactivos</div>
            <div class="admin-stat-value"><?= number_format($totalInactivos) ?></div>
        </div>
    </div>

    <div class="admin-card">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => $searchModel,
            'tableOptions' => ['class' => 'table admin-table align-middle mb-0'],
            'headerRowOptions' => ['class' => 'admin-table-head'],
            'summary' => 'Mostrando {begin} a {end} de {totalCount} registros',
            'emptyText' => 'No hay alumnos de servicio social registrados.',
            'columns' => [
                [
                    'attribute' => 'id_alumno',
                    'label' => 'ID',
                    'headerOptions' => ['style' => 'width: 70px'],
                    'enableSorting' => false,
                ],
                [
                    'label' => 'Nombre completo',
                    'value' => function ($m) {
                        return $m->getNombreCompleto();
                    },
                    'contentOptions' => ['class' => 'fw-semibold'],
                    'enableSorting' => false,
                    'filter' => \app\models\Esquema::tieneColumna('alumnos_servicio_social', 'nombre')
                        ? Html::activeTextInput($searchModel, 'nombre', ['class' => 'form-control']) : false,
                ],
                [
                    'attribute' => 'matricula',
                    'label' => 'Matrícula',
                    'format' => 'raw',
                    'value' => function ($m) {
                        if (empty($m->matricula)) {
                            return '<span class="admin-muted-count">sin matrícula</span>';
                        }
                        return '<code class="admin-code-chip">' . Html::encode($m->matricula) . '</code>';
                    },
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'pin',
                    'label' => 'PIN',
                    'format' => 'raw',
                    'value' => function ($m) {
                        if (empty($m->pin)) {
                            return '<span class="admin-muted-count">sin PIN</span>';
                        }
                        return '<span class="admin-badge admin-badge-active">Asignado</span>';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Cuenta',
                    'value' => function ($m) {
                        return $m->usuario ? $m->usuario->correo : 'Cuenta compartida';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'attribute' => 'estado',
                    'label' => 'Estado',
                    'format' => 'raw',
                    'value' => function ($m) {
                        return $m->estado
                            ? '<span class="admin-badge admin-badge-active">Activo</span>'
                            : '<span class="admin-badge admin-badge-inactive">Inactivo</span>';
                    },
                    'filter' => [1 => 'Activo', 0 => 'Inactivo'],
                    'enableSorting' => false,
                ],
                [
                    'class' => ActionColumn::class,
                    'template' => '{view} {update} {delete}',
                    'header' => 'Acciones',
                    'headerOptions' => ['style' => 'width: 220px'],
                    'buttons' => [
                        'view' => function ($url) {
                            return Html::a('Ver', $url, ['class' => 'btn-action-view']);
                        },
                        'update' => function ($url) {
                            return Html::a('Editar', $url, ['class' => 'btn-action-edit']);
                        },
                        'delete' => function ($url) {
                            return Html::a('Eliminar', $url, [
                                'class' => 'btn-action-delete',
                                'data' => [
                                    'confirm' => '¿Confirmas eliminar este alumno del programa? Si ya tiene historial, se recomienda inactivarlo.',
                                    'method' => 'post',
                                ],
                            ]);
                        },
                    ],
                    'urlCreator' => function ($action, AlumnosServicioSocial $model) {
                        return Url::to([$action, 'id_alumno' => $model->id_alumno]);
                    },
                ],
            ],
        ]); ?>
    </div>
</section>