<?php

declare(strict_types=1);

namespace app\widgets;

use Yii;
use yii\bootstrap5\Alert as BootstrapAlert;
use yii\helpers\Html;
use yii\web\View;

/**
 * Alert widget renders a message from session flash. All flash messages are displayed
 * in the sequence they were assigned using setFlash. You can set message as following:
 *
 * ```php
 * Yii::$app->session->setFlash('error', 'This is the message');
 * Yii::$app->session->setFlash('success', 'This is the message');
 * Yii::$app->session->setFlash('info', 'This is the message');
 * ```
 *
 * Multiple messages could be set as follows:
 *
 * ```php
 * Yii::$app->session->setFlash('error', ['Error 1', 'Error 2']);
 * ```
 *
 * @author Kartik Visweswaran <kartikv2@gmail.com>
 * @author Alexander Makarov <sam@rmcreative.ru>
 */
class Alert extends \yii\bootstrap5\Widget
{
    /**
     * @var array the alert types configuration for the flash messages.
     * This array is setup as $key => $value, where:
     * - key: the name of the session flash variable
     * - value: the bootstrap alert type (i.e. danger, success, info, warning)
     */
    public array $alertTypes = [
        'error'   => 'alert-danger',
        'danger'  => 'alert-danger',
        'success' => 'alert-success',
        'info'    => 'alert-info',
        'warning' => 'alert-warning'
    ];
    /**
     * @var array the options for rendering the close button tag.
     * Array will be passed to [[\yii\bootstrap\Alert::closeButton]].
     */
    public array $closeButton = [];
    /**
     * {@inheritdoc}
     */
    public function run(): void
    {
        $session = Yii::$app->session;

        if (!$session->getIsActive() && !$session->getHasSessionId()) {
            return;
        }

        $appendClass = isset($this->options['class']) ? ' ' . $this->options['class'] : '';
        $toasts = '';

        foreach (array_keys($this->alertTypes) as $type) {
            $flash = $session->getFlash($type);

            foreach ((array) $flash as $i => $message) {
                // los éxitos se muestran como toast flotante; errores, avisos e información permanecen en el contenido
                if ($type === 'success') {
                    $toasts .= $this->renderToast($this->getId() . '-' . $type . '-' . $i, (string) $message);
                    continue;
                }
                echo BootstrapAlert::widget(
                    [
                        'body' => $message,
                        'closeButton' => $this->closeButton,
                        'options' => [
                            ...$this->options,
                            'id' => $this->getId() . '-' . $type . '-' . $i,
                            'class' => $this->alertTypes[$type] . $appendClass
                        ],
                    ],
                );
            }

            $session->removeFlash($type);
        }

        if ($toasts !== '') {
            echo '<div class="sanitec-toast-container" aria-live="polite" aria-atomic="true">' . $toasts . '</div>';
            $this->getView()->registerJs(self::TOAST_JS, View::POS_END, 'sanitec-toasts');
        }
    }

    /** Duración visible de la notificación antes de cerrarse sola (ms). */
    private const TOAST_MS = 4000;

    private const TOAST_JS = <<<'JS'
document.querySelectorAll('.sanitec-toast').forEach(function (el) {
    var ms = parseInt(el.getAttribute('data-delay'), 10) || 4000;
    var cerrar = function () {
        el.classList.remove('show');
        setTimeout(function () { el.remove(); }, 250);
    };
    var timer = setTimeout(cerrar, ms);
    var btn = el.querySelector('.btn-close');
    if (btn) {
        btn.addEventListener('click', function () { clearTimeout(timer); cerrar(); });
    }
});
JS;

    private function renderToast(string $id, string $message): string
    {
        return '<div id="' . Html::encode($id) . '" class="toast sanitec-toast show" role="status" data-delay="' . self::TOAST_MS . '">'
            . '<div class="d-flex align-items-start">'
            . '<i class="bi bi-check-circle-fill sanitec-toast-icon" aria-hidden="true"></i>'
            . '<div class="toast-body">' . $message . '</div>'
            . '<button type="button" class="btn-close me-2 mt-2" aria-label="Cerrar"></button>'
            . '</div></div>';
    }
}
