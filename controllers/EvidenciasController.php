<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\AccesoRol;
use app\models\Esquema;
use app\models\EvidenciasFotograficas;
use app\models\ObservacionesReporte;
use app\models\Reportes;
use app\models\ReportesDanos;
use app\models\ServicioEvidencias;
use app\models\Verificaciones;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Entrega evidencias fotográficas solo a usuarios autorizados para la verificación o el reporte asociado.
 * Las rutas privadas (privado/…) están fuera de web/; las heredadas (uploads/verificaciones|reportes/…)
 * quedan bloqueadas para acceso directo por web/uploads/.htaccess.
 */
class EvidenciasController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['@'], 'actions' => ['ver']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['ver' => ['GET']],
            ],
        ];
    }

    public function actionVer(string $ruta): Response
    {
        $ruta = trim($ruta);
        $absoluta = ServicioEvidencias::rutaAbsoluta($ruta);
        if ($absoluta === null || !$this->puedeVer($ruta)) {
            throw new NotFoundHttpException('La evidencia no existe o no tienes permiso para consultarla.');
        }

        $info = @getimagesize($absoluta);
        $mimes = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
        if ($info === false || !isset($mimes[$info[2]])) {
            throw new NotFoundHttpException('La evidencia no es una imagen válida.');
        }

        $respuesta = Yii::$app->response;
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");
        $respuesta->headers->set('Cache-Control', 'private, max-age=300');

        return $respuesta->sendFile($absoluta, 'evidencia.' . pathinfo($absoluta, PATHINFO_EXTENSION), [
            'mimeType' => $mimes[$info[2]],
            'inline' => true,
        ]);
    }

    private function puedeVer(string $ruta): bool
    {
        if (AccesoRol::esAdmin()) {
            return $this->rutaRegistrada($ruta);
        }

        foreach (Reportes::find()->where(['evidencia_foto' => $ruta])->all() as $r) {
            if (AccesoRol::puedeVerReporte($r)) {
                return true;
            }
        }
        foreach (ReportesDanos::find()->where(['evidencia_foto' => $ruta])->all() as $a) {
            $r = Reportes::findOne((int) $a->id_reporte);
            if ($r !== null && AccesoRol::puedeVerReporte($r)) {
                return true;
            }
        }
        foreach (Verificaciones::find()->where(['evidencia_foto' => $ruta])->all() as $v) {
            if ($this->puedeVerVerificacionOReportes($v)) {
                return true;
            }
        }

        if (Esquema::reportesEspeciales()) {
            $evidencia = EvidenciasFotograficas::findOne(['ruta' => $ruta]);
            if ($evidencia !== null) {
                $idReporte = $evidencia->id_reporte;
                if (!$idReporte && $evidencia->id_reporte_dano) {
                    $idReporte = ReportesDanos::find()->select('id_reporte')->where(['id_reporte_dano' => $evidencia->id_reporte_dano])->scalar();
                }
                if (!$idReporte && $evidencia->id_observacion) {
                    $idReporte = ObservacionesReporte::find()->select('id_reporte')->where(['id_observacion' => $evidencia->id_observacion])->scalar();
                }
                if ($idReporte) {
                    $r = Reportes::findOne((int) $idReporte);
                    if ($r !== null && AccesoRol::puedeVerReporte($r)) {
                        return true;
                    }
                }
                if ($evidencia->id_verificacion) {
                    $v = Verificaciones::findOne((int) $evidencia->id_verificacion);
                    if ($v !== null && ($idReporte ? AccesoRol::puedeVerVerificacion($v) : $this->puedeVerVerificacionOReportes($v))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Verificación propia, o al menos un reporte visible generado por ella (p. ej. Intendencia). */
    private function puedeVerVerificacionOReportes(Verificaciones $v): bool
    {
        if (AccesoRol::puedeVerVerificacion($v)) {
            return true;
        }
        foreach (Reportes::find()->where(['id_verificacion' => $v->id_verificacion])->all() as $r) {
            if (AccesoRol::puedeVerReporte($r)) {
                return true;
            }
        }

        return false;
    }

    /** Evita servir archivos sueltos que no estén vinculados a ningún registro. */
    private function rutaRegistrada(string $ruta): bool
    {
        if (Reportes::find()->where(['evidencia_foto' => $ruta])->exists()
            || ReportesDanos::find()->where(['evidencia_foto' => $ruta])->exists()
            || Verificaciones::find()->where(['evidencia_foto' => $ruta])->exists()) {
            return true;
        }

        return Esquema::reportesEspeciales() && EvidenciasFotograficas::find()->where(['ruta' => $ruta])->exists();
    }
}
