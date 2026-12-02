<?php

use app\models\FechaEs;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\HorariosServicioSocial $model */
/** @var app\models\AlumnoHorariosSs[] $inscripciones */
/** @var array $rondas */
/** @var array{total:int, proximas:int} $resumenRondas */
/** @var string $hoy */

$this->title = 'Asignaciones del horario';

$rango = substr($model->hora_inicio, 0, 5) . '-' . substr($model->hora_fin, 0, 5);

$estadoInscripcion = static function ($i) use ($hoy): array {
    if (!(int) $i->estado) {
        return ['Inactiva', 'admin-badge-inactive'];
    }
    if ($i->fecha_inicio > $hoy) {
        return ['Programada', 'admin-badge-info'];
    }
    if (!empty($i->fecha_fin) && $i->fecha_fin < $hoy) {
        return ['Vencida', 'admin-badge-muted'];
    }

    return ['Vigente', 'admin-badge-active'];
};
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">
                <?= Html::encode($model->nombre_turno) ?> · <?= Html::encode($model->dia_semana) ?> · <?= Html::encode($rango) ?>
            </h1>
            <p class="admin-page-subtitle">
                <?= (int) $model->estado ? 'Horario activo' : 'Horario inactivo' ?>
            </p>
        </div>
        <div class="admin-page-actions">
            <?php if ((int) $model->estado): ?>
                <?= Html::a(
                    '<i class="bi bi-person-plus me-2"></i>Asignar alumno',
                    ['/alumno-horarios-ss/create', 'id_horario_ss' => $model->id_horario_ss, 'volver' => 'horario'],
                    ['class' => 'btn-primary-admin', 'encode' => false]
                ) ?>
            <?php endif; ?>
            <?= Html::a('Editar horario', ['update', 'id_horario_ss' => $model->id_horario_ss], ['class' => 'btn-secondary-admin']) ?>
            <?= Html::a('Volver a horarios', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="admin-card mb-3">
        <div class="admin-panel-heading">
            <h2 class="h5 mb-0">Alumnos inscritos</h2>
            <span class="admin-badge admin-badge-info"><?= count($inscripciones) ?> inscripción(es)</span>
        </div>

        <?php if (empty($inscripciones)): ?>
            <div class="admin-empty-state">
                <i class="bi bi-people" aria-hidden="true"></i>
                <span>Este horario aún no tiene alumnos inscritos.</span>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th>Alumno</th>
                            <th style="width:120px;">Inicio</th>
                            <th style="width:120px;">Fin</th>
                            <th style="width:120px;">Estado</th>
                            <th style="width:230px;text-align:right;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inscripciones as $i): ?>
                            <?php
                            $alumno = $i->alumno;
                            $nombre = $alumno && $alumno->usuario
                                ? $alumno->usuario->getNombreCompleto()
                                : 'Alumno #' . $i->id_alumno;
                            [$etiqueta, $claseEstado] = $estadoInscripcion($i);
                            ?>
                            <tr>
                                <td>
                                    <?= $alumno
                                        ? Html::a(Html::encode($nombre), ['/alumnos-servicio-social/view', 'id_alumno' => $alumno->id_alumno], ['class' => 'fw-semibold'])
                                        : Html::encode($nombre) ?>
                                    <?php if ($alumno && $alumno->matricula): ?>
                                        <br><small class="text-muted"><?= Html::encode($alumno->matricula) ?></small>
                                    <?php endif; ?>
                                    <?php if ($alumno && !(int) $alumno->estado): ?>
                                        <br><small class="text-muted">Alumno inactivo</small>
                                    <?php endif; ?>
                                </td>
                                <td><?= Html::encode(Yii::$app->formatter->asDate($i->fecha_inicio, 'php:d/m/Y')) ?></td>
                                <td>
                                    <?php if (empty($i->fecha_fin)): ?>
                                        <span class="admin-muted-count">sin fecha</span>
                                    <?php else: ?>
                                        <?= Html::encode(Yii::$app->formatter->asDate($i->fecha_fin, 'php:d/m/Y')) ?>
                                    <?php endif; ?>
                                </td>
                                <td><span class="admin-badge <?= $claseEstado ?>"><?= Html::encode($etiqueta) ?></span></td>
                                <td class="text-end">
                                    <?= Html::a(
                                        'Editar',
                                        ['/alumno-horarios-ss/update', 'id_alumno_horario' => $i->id_alumno_horario, 'volver' => 'horario'],
                                        ['class' => 'btn-action-edit']
                                    ) ?>
                                    <?= Html::a(
                                        'Quitar',
                                        ['/alumno-horarios-ss/delete', 'id_alumno_horario' => $i->id_alumno_horario, 'volver' => 'horario'],
                                        [
                                            'class' => 'btn-action-delete',
                                            'data' => [
                                                'method' => 'post',
                                                'confirm' => 'El alumno dejará de estar inscrito en este horario. Sus verificaciones anteriores no se modifican.',
                                                'confirm-title' => 'Quitar inscripción',
                                                'confirm-ok' => 'Quitar',
                                                'confirm-icon' => 'bi-person-dash',
                                                'confirm-tone' => 'danger',
                                            ],
                                        ]
                                    ) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="admin-card" id="rondas">
        <div class="admin-panel-heading">
            <h2 class="h5 mb-0">Rondas asociadas</h2>
            <span class="admin-badge admin-badge-info">
                <?= (int) $resumenRondas['total'] ?> en total · <?= (int) $resumenRondas['proximas'] ?> pendientes o futuras
            </span>
        </div>

        <?php if (empty($rondas)): ?>
            <div class="admin-empty-state">
                <i class="bi bi-signpost-split" aria-hidden="true"></i>
                <span>Este horario no tiene rondas programadas.</span>
                <?= Html::a('Programar rondas', ['/rondas-programadas/create'], ['class' => 'btn-secondary-admin mt-3']) ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th style="width:260px;">Fecha</th>
                            <th style="width:90px;">Hora</th>
                            <th>Sanitario</th>
                            <th style="width:130px;">Estado</th>
                            <th style="width:130px;">Verificación</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rondas as $r): ?>
                            <tr>
                                <td><?= Html::encode(FechaEs::larga((string) $r['fecha_programada'])) ?></td>
                                <td><?= Html::encode(substr((string) $r['hora_programada'], 0, 5)) ?></td>
                                <td>
                                    <?= Html::encode($r['sanitario']) ?>
                                    <br><small class="text-muted"><?= Html::encode($r['edificio']) ?></small>
                                </td>
                                <td><span class="admin-badge admin-badge-muted"><?= Html::encode($r['estado']) ?></span></td>
                                <td>
                                    <?php if ((int) $r['tiene_verificacion']): ?>
                                        <span class="admin-badge admin-badge-active">Registrada</span>
                                    <?php else: ?>
                                        <span class="admin-muted-count">sin verificación</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ((int) $resumenRondas['total'] > count($rondas)): ?>
                <p class="admin-muted-count mt-3 mb-0">Se muestran las <?= count($rondas) ?> rondas más recientes.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
