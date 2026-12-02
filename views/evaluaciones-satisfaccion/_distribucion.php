<?php

use yii\helpers\Html;

/** @var array $dist distribución de EstadisticasSatisfaccion::distribucion() */
/** @var bool $ordenar ordenar de mayor a menor frecuencia */
/** @var bool $multiple selección múltiple (el porcentaje puede sumar más de 100 %) */

$filas = $dist['filas'];
if ($dist['base'] === 0) {
    $filas = [];
}
if (!empty($ordenar)) {
    usort($filas, static fn ($a, $b) => $b['n'] <=> $a['n']);
}
$filas = !empty($ordenar) ? array_values(array_filter($filas, static fn ($f) => $f['n'] > 0)) : $filas;
?>
<?php if (empty($filas)): ?>
    <p class="admin-muted-count mb-0"><?= $dist['base'] === 0 && empty($multiple) ? 'Sin respuestas aplicables en el periodo.' : 'Sin respuestas en el periodo.' ?></p>
<?php else: ?>
    <div class="enc-resultados">
        <?php foreach ($filas as $f): ?>
            <div class="enc-resultado-fila">
                <div class="enc-resultado-texto"><?= Html::encode($f['texto']) ?></div>
                <div class="enc-resultado-barra" role="img" aria-label="<?= Html::encode($f['pct'] . '%') ?>">
                    <span style="width: <?= min(100, (float) $f['pct']) ?>%"></span>
                </div>
                <div class="enc-resultado-valor"><strong><?= (int) $f['n'] ?></strong> · <?= number_format($f['pct'], 1) ?>%</div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<p class="admin-muted-count mt-2 mb-0">
    <?php if (!empty($multiple)): ?>
        Porcentaje sobre <?= (int) $dist['base'] ?> encuesta(s) válida(s). Cada persona puede marcar varias opciones, por lo que los porcentajes pueden sumar más de 100 %.
    <?php else: ?>
        Porcentaje sobre <?= (int) $dist['aplicables'] ?> respuesta(s) aplicable(s).
        <?php if ($dist['no_aplican'] > 0): ?>
            <?= (int) $dist['no_aplican'] ?> encuesta(s) no la contestaron porque no les aplicaba.
        <?php endif; ?>
    <?php endif; ?>
</p>
