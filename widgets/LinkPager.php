<?php

namespace app\widgets;

use yii\bootstrap5\LinkPager as BootstrapLinkPager;

/**
 * Paginación institucional de SANITEC. Se aplica a todos los GridView/ListView mediante la configuración
 * del contenedor (config/web.php), por lo que no hace falta declararla en cada vista.
 * Oculta la paginación cuando solo hay una página y conserva los parámetros de la solicitud (filtros, orden).
 */
class LinkPager extends BootstrapLinkPager
{
    public $maxButtonCount = 5;
    public $hideOnSinglePage = true;
    public $prevPageLabel = '<i class="bi bi-chevron-left" aria-hidden="true"></i><span class="visually-hidden">Anterior</span>';
    public $nextPageLabel = '<i class="bi bi-chevron-right" aria-hidden="true"></i><span class="visually-hidden">Siguiente</span>';
    public $options = ['class' => 'sanitec-pager', 'aria-label' => 'Paginación'];
    public $listOptions = ['class' => ['pagination', 'sanitec-pagination']];
}
