<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\PreguntasSatisfaccion $pregunta */

$this->title = 'Categorías de opciones';
$this->params['breadcrumbs'][] = ['label' => 'Encuestas', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => 'Preguntas', 'url' => ['preguntas']];
$this->params['breadcrumbs'][] = $this->title;

$categorias = $pregunta->categorias;
$usos = [];
foreach ($pregunta->opciones as $o) {
    if ($o->id_categoria !== null) {
        $usos[(int) $o->id_categoria] = ($usos[(int) $o->id_categoria] ?? 0) + 1;
    }
}
$accion = ['guardar-categoria', 'id' => $pregunta->id_pregunta];
?>
<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Encuestas</span>
            <h1 class="admin-page-title">Categorías de opciones</h1>
            <p class="admin-page-subtitle"><?= Html::encode($pregunta->pregunta) ?></p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Editar opciones', ['editar-pregunta', 'id' => $pregunta->id_pregunta], ['class' => 'btn-primary-admin']) ?>
            <?= Html::a('Volver al listado', ['preguntas'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="admin-card mb-3">
        <h2 class="h6 fw-bold mb-3">Categorías</h2>
        <?php if (!$categorias): ?>
            <p class="admin-muted-count mb-0">Aún no hay categorías. Agrega una y asígnala a las opciones desde «Editar opciones».</p>
        <?php endif; ?>
        <?php foreach ($categorias as $c): ?>
            <?= Html::beginForm($accion, 'post', ['class' => 'enc-cat-form']) ?>
                <input type="hidden" name="id_categoria" value="<?= (int) $c->id_categoria ?>">
                <div class="enc-cat-campo enc-cat-nombre">
                    <label class="form-label small mb-1">Nombre</label>
                    <input type="text" name="nombre" class="form-control" maxlength="120" value="<?= Html::encode($c->nombre) ?>" required>
                </div>
                <div class="enc-cat-campo">
                    <label class="form-label small mb-1">Icono</label>
                    <input type="text" name="icono" class="form-control" maxlength="40" placeholder="bi-tools" value="<?= Html::encode((string) $c->icono) ?>">
                </div>
                <div class="enc-cat-campo enc-cat-orden">
                    <label class="form-label small mb-1">Orden</label>
                    <input type="number" name="orden" class="form-control" min="1" value="<?= (int) $c->orden ?>">
                </div>
                <div class="enc-cat-acciones">
                    <span class="admin-badge <?= (int) $c->estado ? 'admin-badge-active' : 'admin-badge-inactive' ?>"><?= (int) $c->estado ? 'Activa' : 'Inactiva' ?></span>
                    <span class="admin-muted-count"><?= (int) ($usos[(int) $c->id_categoria] ?? 0) ?> opción(es)</span>
                    <button type="submit" class="btn-action-edit">Guardar</button>
                    <?= Html::a((int) $c->estado ? 'Desactivar' : 'Activar', ['alternar-categoria', 'id' => $c->id_categoria], [
                        'class' => 'btn-action-delete',
                        'data' => (int) $c->estado ? [
                            'method' => 'post',
                            'confirm' => 'Las opciones de esta categoría dejarán de mostrarse agrupadas y pasarán a «sin categoría».',
                            'confirm-title' => 'Desactivar categoría',
                            'confirm-ok' => 'Desactivar',
                            'confirm-icon' => 'bi-toggle-off',
                            'confirm-tone' => 'warning',
                        ] : ['method' => 'post'],
                    ]) ?>
                </div>
            <?= Html::endForm() ?>
        <?php endforeach; ?>
    </div>

    <div class="admin-card">
        <h2 class="h6 fw-bold mb-3">Nueva categoría</h2>
        <?= Html::beginForm($accion, 'post', ['class' => 'enc-cat-form']) ?>
            <div class="enc-cat-campo enc-cat-nombre">
                <label class="form-label small mb-1" for="n-nombre">Nombre</label>
                <input type="text" id="n-nombre" name="nombre" class="form-control" maxlength="120" required>
            </div>
            <div class="enc-cat-campo">
                <label class="form-label small mb-1" for="n-icono">Icono</label>
                <input type="text" id="n-icono" name="icono" class="form-control" maxlength="40" placeholder="bi-tools">
            </div>
            <div class="enc-cat-acciones">
                <button type="submit" class="btn-primary-admin">Agregar categoría</button>
            </div>
        <?= Html::endForm() ?>
    </div>
</section>
