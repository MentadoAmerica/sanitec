<?php

use yii\helpers\Html;

/** @var array $rows */
/** @var string|null $tipo */
/** @var string|null $desde */
/** @var string|null $hasta */
/** @var callable $receptorTexto */

$titulo = 'Movimientos de inventario';
if ($tipo === 'entrada') {
    $titulo .= ' · Entradas';
} elseif ($tipo === 'salida') {
    $titulo .= ' · Salidas y entregas';
}

$periodo = '';
if (!empty($desde) || !empty($hasta)) {
    $periodo = 'Periodo: ' . ($desde ?: 'inicio') . ' — ' . ($hasta ?: 'hoy');
}

$fechaHoy = Yii::$app->formatter->asDatetime('now', 'php:d/m/Y H:i');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>SANITEC · Movimientos de inventario</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #2c1e22;
            margin: 20px;
        }
        .header {
            text-align: center;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 2px solid #7b1e2f;
        }
        .header .fecha {
            font-size: 11px;
            color: #666;
            margin-bottom: 4px;
        }
        .header h1 {
            color: #7b1e2f;
            font-size: 24px;
            font-weight: bold;
            margin: 0;
            letter-spacing: 5px;
        }
        .header .titulo-reporte {
            font-size: 13px;
            color: #5a1522;
            margin-top: 8px;
            font-weight: 600;
        }
        .periodo {
            text-align: center;
            color: #8a7a72;
            font-size: 10px;
            margin-bottom: 14px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        thead th {
            background: #f2ebe3;
            color: #5a1522;
            text-align: left;
            padding: 6px 4px;
            font-size: 10px;
            border-bottom: 1px solid #7b1e2f;
        }
        tbody td {
            padding: 5px 4px;
            border-bottom: 1px solid #f0e8e2;
            font-size: 10px;
        }
        .badge-entrada { color: #2f6b3a; font-weight: bold; }
        .badge-salida  { color: #2b4a7a; font-weight: bold; }
        .footer {
            margin-top: 18px;
            text-align: center;
            color: #8a7a72;
            font-size: 9px;
            border-top: 1px solid #e6dcd6;
            padding-top: 8px;
        }
        .vacio {
            text-align: center;
            padding: 20px;
            color: #8a7a72;
            font-size: 11px;
        }
    </style>
</head>
<body onload="setTimeout(function(){ window.print(); }, 300);">
        <div class="header">
        <div class="fecha"><?= Html::encode($fechaHoy) ?></div>
        <h1>SANITEC</h1>
        <div class="titulo-reporte"><?= Html::encode($titulo) ?></div>
    </div>

    <?php if ($periodo): ?>
        <div class="periodo"><?= Html::encode($periodo) ?></div>
    <?php endif; ?>

    <?php if (empty($rows)): ?>
        <div class="vacio">No hay movimientos en el periodo seleccionado.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Tipo</th>
                    <th>Material</th>
                    <th>Cantidad</th>
                    <th>Edificio</th>
                    <th>Receptor</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $esEntrada = stripos($r['tipo_movimiento'], 'entrada') !== false;
                    $clase = $esEntrada ? 'badge-entrada' : 'badge-salida';
                    $cantidad = rtrim(rtrim(number_format((float) $r['cantidad'], 2, '.', ','), '0'), '.');
                    ?>
                    <tr>
                        <td><?= Html::encode($r['id_movimiento']) ?></td>
                        <td><?= Html::encode(Yii::$app->formatter->asDatetime($r['fecha_hora'], 'php:d/m/Y H:i')) ?></td>
                        <td class="<?= $clase ?>"><?= Html::encode($r['tipo_movimiento']) ?></td>
                        <td><?= Html::encode($r['material']) ?></td>
                        <td><?= Html::encode($cantidad) ?> <?= Html::encode($r['unidad_medida']) ?></td>
                        <td><?= Html::encode($r['edificio'] ?: '—') ?></td>
                        <td><?= Html::encode($receptorTexto($r) ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="footer">
        SANITEC · Instituto Tecnológico de Matamoros · Generado el <?= Html::encode($fechaHoy) ?>
    </div>
</body>
</html>