<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var array $porTurno */
/** @var array $turnos */
/** @var array<int, int> $inscritos */
/** @var array<int, array{total:int, proximas:int}> $rondas */

$this->title = 'Horarios y asignaciones';
$this->params['breadcrumbs'][] = $this->title;

$ordenDia = ['Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3, 'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6, 'Domingo' => 7];
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Administración</span>
            <h1 class="admin-page-title">Horarios y asignaciones</h1>
        </div>
    </header>

    <nav class="admin-tabs" aria-label="Tipo de horario">
        <?= Html::a('Intendencia', ['horarios-personal/index'], ['class' => 'btn-tab-admin']) ?>
        <?= Html::a('Servicio Social', ['horarios-servicio-social/index'], ['class' => 'btn-tab-admin active']) ?>
    </nav>

    <header class="admin-subheader">
        <h2 class="admin-subtitle">Horarios de Servicio Social</h2>
        <div class="admin-page-actions">
            <?= Html::a(
                '<i class="bi bi-person-plus me-2"></i>Asignar alumnos',
                ['/alumno-horarios-ss/create', 'volver' => 'horario'],
                ['class' => 'btn-secondary-admin', 'encode' => false]
            ) ?>
            <?= Html::a(
                '<i class="bi bi-plus-lg me-2"></i>Nuevo horario',
                ['create'],
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
        </div>
    </header>

    <?php if (empty($turnos)): ?>
        <div class="admin-card">
            <div class="admin-empty-state">
                <i class="bi bi-mortarboard" aria-hidden="true"></i>
                <span>Aún no hay horarios de Servicio Social definidos.</span>
                <?= Html::a('Crear el primero', ['create'], ['class' => 'btn-secondary-admin mt-3']) ?>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($turnos as $turno): ?>
            <?php
            $lista = $porTurno[$turno] ?? [];
            // ordenar por día y hora (ya vienen ordenados del controlador, pero reforzamos)
            usort($lista, function ($a, $b) use ($ordenDia) {
                $da = $ordenDia[$a->dia_semana] ?? 99;
                $db = $ordenDia[$b->dia_semana] ?? 99;
                if ($da !== $db) return $da - $db;
                return strcmp($a->hora_inicio, $b->hora_inicio);
            });
            ?>
            <div class="admin-card mb-3">
                <div class="admin-panel-heading">
                    <div>
                        <span class="admin-eyebrow">Turno</span>
                        <h2 class="h5 mb-0"><?= Html::encode($turno) ?></h2>
                    </div>
                    <span class="admin-badge admin-badge-info">
                        <?= count($lista) ?> bloque(s)
                    </span>
                </div>

                <?php if (empty($lista)): ?>
                    <p class="admin-muted-count mb-0">Sin bloques en este turno.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table admin-table align-middle mb-0">
                            <thead class="admin-table-head">
                                <tr>
                                    <th style="width:140px;">Día</th>
                                    <th style="width:120px;">Inicio</th>
                                    <th style="width:120px;">Término</th>
                                    <th>Duración</th>
                                    <th style="width:120px;">Alumnos</th>
                                    <th style="width:100px;">Estado</th>
                                    <th style="width:300px;text-align:right;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lista as $h): ?>
                                    <?php
                                    $min = max(0, (int) floor((strtotime($h->hora_fin) - strtotime($h->hora_inicio)) / 60));
                                    $duracion = $min . ' min';
                                    if ($min >= 60) {
                                        $hh = intdiv($min, 60);
                                        $mm = $min % 60;
                                        $duracion = $hh . ' h' . ($mm > 0 ? ' ' . $mm . ' min' : '');
                                    }
                                    $idH = (int) $h->id_horario_ss;
                                    $nAlumnos = $inscritos[$idH] ?? 0;
                                    $totalRondas = $rondas[$idH]['total'] ?? 0;
                                    $rondasProximas = $rondas[$idH]['proximas'] ?? 0;
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= Html::encode($h->dia_semana) ?></td>
                                        <td>
                                            <span class="admin-code-chip">
                                                <?= Html::encode(substr($h->hora_inicio, 0, 5)) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="admin-code-chip">
                                                <?= Html::encode(substr($h->hora_fin, 0, 5)) ?>
                                            </span>
                                        </td>
                                        <td class="text-muted"><?= Html::encode($duracion) ?></td>
                                        <td>
                                            <?= Html::a(
                                                $nAlumnos > 0 ? $nAlumnos . ' inscrito(s)' : 'Ninguno',
                                                ['asignaciones', 'id_horario_ss' => $idH],
                                                ['class' => 'admin-text-link']
                                            ) ?>
                                        </td>
                                        <td>
                                            <?php if ($h->estado): ?>
                                                <span class="admin-badge admin-badge-active">Activo</span>
                                            <?php else: ?>
                                                <span class="admin-badge admin-badge-inactive">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($h->estado): ?>
                                                <?= Html::a(
                                                    'Asignar',
                                                    ['/alumno-horarios-ss/create', 'id_horario_ss' => $idH, 'volver' => 'horario'],
                                                    ['class' => 'btn-action-view', 'title' => 'Asignar alumnos a este horario']
                                                ) ?>
                                            <?php endif; ?>
                                            <?= Html::a(
                                                'Editar',
                                                ['update', 'id_horario_ss' => $h->id_horario_ss],
                                                ['class' => 'btn-action-edit']
                                            ) ?>
                                            <?php if ($totalRondas > 0): ?>
                                                <?php
                                                $mensaje = "Este horario tiene {$totalRondas} ronda(s) asociada(s)";
                                                if ($rondasProximas > 0) {
                                                    $mensaje .= ", {$rondasProximas} pendiente(s) o futura(s)";
                                                }
                                                $mensaje .= '. Para conservar el historial no se puede eliminar.';
                                                if ($h->estado) {
                                                    $mensaje .= ' Si lo desactivas no se borra ninguna ronda, verificación ni reporte'
                                                        . ($rondasProximas > 0 ? ', y las rondas pendientes o futuras seguirán disponibles para los alumnos inscritos.' : '.');
                                                }
                                                ?>
                                                <?= Html::a(
                                                    'Eliminar',
                                                    ['asignaciones', 'id_horario_ss' => $idH, '#' => 'rondas'],
                                                    [
                                                        'class' => 'btn-action-delete',
                                                        'data' => array_filter([
                                                            'bloqueo' => $mensaje,
                                                            'bloqueo-titulo' => 'Horario con rondas asociadas',
                                                            'bloqueo-ver-url' => Url::to(['asignaciones', 'id_horario_ss' => $idH, '#' => 'rondas']),
                                                            'bloqueo-ver-texto' => 'Ver rondas asociadas',
                                                            'bloqueo-accion-url' => $h->estado ? Url::to(['desactivar', 'id_horario_ss' => $idH]) : null,
                                                            'bloqueo-accion-texto' => 'Desactivar horario',
                                                        ]),
                                                    ]
                                                ) ?>
                                            <?php else: ?>
                                                <?= Html::a(
                                                    'Eliminar',
                                                    ['delete', 'id_horario_ss' => $h->id_horario_ss],
                                                    [
                                                        'class' => 'btn-action-delete',
                                                        'data' => [
                                                            'confirm' => '¿Eliminar este bloque de horario?',
                                                            'confirm-title' => 'Eliminar horario',
                                                            'method' => 'post',
                                                        ],
                                                    ]
                                                ) ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>