<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\models\CategoriasDano;
use app\models\Edificios;
use app\models\EdificiosSearch;
use app\models\Materiales;
use app\models\NormalizaTexto;
use app\models\Personal;
use app\models\Sanitarios;
use app\models\SanitariosSearch;
use app\models\TiposDano;
use app\models\TiposReporte;
use app\models\Usuarios;
use app\tests\Support\EsquemaPruebas;
use Codeception\Test\Unit;
use Yii;

/**
 * Normalización en servidor (trim + mb_strtoupper UTF-8) de los campos autorizados y conservación de los excluidos.
 */
final class NormalizacionMayusculasTest extends Unit
{
    private const TABLAS = ['roles', 'edificios', 'sanitarios', 'tipos_reporte', 'categorias_dano', 'tipos_dano', 'materiales', 'personal'];

    protected function _before(): void
    {
        EsquemaPruebas::crear(...self::TABLAS);
        $db = Yii::$app->db;
        $db->createCommand()->insert('roles', ['id_rol' => 1, 'nombre' => 'Administrador'])->execute();
        $db->createCommand()->insert('tipos_reporte', ['nombre' => 'Fuga', 'estado' => 1])->execute();
        $db->createCommand()->insert('edificios', ['id_edificio' => 99, 'nombre' => 'BASE', 'estado' => 1])->execute();
    }

    protected function _after(): void
    {
        EsquemaPruebas::eliminar(...self::TABLAS);
    }

    public function testFiltroConservaAcentosYEnieYRecortaEspacios(): void
    {
        verify(NormalizaTexto::mayusculas('  añejo pérez núñez ¡ó! '))->same('AÑEJO PÉREZ NÚÑEZ ¡Ó!');
        verify(NormalizaTexto::mayusculas('   '))->null();
        verify(NormalizaTexto::mayusculas(null))->null();
        verify(NormalizaTexto::mayusculas(['x']))->null();
    }

    public function testUsuariosNormalizaNombreYApellidosPeroNoElCorreo(): void
    {
        $u = new Usuarios(['id_rol' => 1, 'nombre' => ' maría josé ', 'apellidos' => 'peña', 'correo' => 'Maria.Pena@Example.com']);

        verify($u->validate())->true();
        verify($u->nombre)->same('MARÍA JOSÉ');
        verify($u->apellidos)->same('PEÑA');
        verify($u->correo)->same('Maria.Pena@Example.com');
    }

    public function testUsuariosRechazaNombreVacioTrasRecortar(): void
    {
        $u = new Usuarios(['id_rol' => 1, 'nombre' => '   ', 'apellidos' => 'x', 'correo' => 'a@example.com']);

        verify($u->validate())->false();
        verify($u->hasErrors('nombre'))->true();
    }

    public function testEdificiosMaterialesYTiposDeReporte(): void
    {
        $e = new Edificios(['nombre' => ' gimnasio ', 'descripcion' => 'Auditorio de usos Múltiples', 'ubicacion' => 'Zona Este']);
        verify($e->save())->true();
        verify($e->nombre)->same('GIMNASIO');
        verify($e->descripcion)->same('Auditorio de usos Múltiples');
        verify($e->ubicacion)->same('Zona Este');

        $m = new Materiales(['nombre' => 'jabón líquido', 'descripcion' => 'Para manos', 'imagen' => 'uploads/Foto.png', 'unidad_medida' => 'litro']);
        verify($m->save())->true();
        verify($m->nombre)->same('JABÓN LÍQUIDO');
        verify($m->descripcion)->same('Para manos');
        verify($m->imagen)->same('uploads/Foto.png');

        $t = new TiposReporte(['nombre' => 'obstrucción del wc', 'categoria' => 'mantenimiento', 'area_responsable' => 'recursos_materiales', 'prioridad' => 'alta']);
        verify($t->save())->true();
        verify($t->nombre)->same('OBSTRUCCIÓN DEL WC');
        verify($t->categoria)->same('mantenimiento');
        verify($t->area_responsable)->same('recursos_materiales');
        verify($t->prioridad)->same('alta');
    }

    public function testCategoriasYTiposDeDanoEspeciales(): void
    {
        $c = new CategoriasDano(['nombre' => ' mobiliario ', 'descripcion' => 'Descripción larga']);
        verify($c->save())->true();
        verify($c->nombre)->same('MOBILIARIO');
        verify($c->descripcion)->same('Descripción larga');

        $d = new TiposDano(['nombre' => 'lavabo roto', 'id_tipo_reporte' => 1, 'id_categoria_dano' => $c->id_categoria_dano, 'prioridad_default' => 'alta']);
        verify($d->save())->true();
        verify($d->nombre)->same('LAVABO ROTO');
        verify($d->prioridad_default)->same('alta');
    }

    public function testPersonalNormalizaElIdentificadorYConservaElTipoInterno(): void
    {
        $p = new Personal(['tipo_personal' => 'intendente', 'identificador' => ' int-007 ']);

        verify($p->save())->true();
        verify($p->identificador)->same('INT-007');
        verify($p->tipo_personal)->same('intendente');

        $otro = new Personal(['tipo_personal' => 'intendente', 'identificador' => 'int-007']);
        verify($otro->validate())->false();
        verify($otro->hasErrors('identificador'))->true();
    }

    public function testSanitariosNormalizaNombreYUbicacionPeroConservaTipoInterno(): void
    {
        $s = new Sanitarios(['id_edificio' => 99, 'nombre' => 'r2-01', 'tipo' => 'Hombres', 'ubicacion' => ' planta alta ']);

        verify($s->save())->true();
        verify($s->nombre)->same('R2-01');
        verify($s->ubicacion)->same('PLANTA ALTA');
        verify($s->tipo)->same('Hombres');
    }

    public function testBusquedasYFiltrosSiguenFuncionandoSinImportarMayusculas(): void
    {
        (new Edificios(['nombre' => 'Biblioteca']))->save();
        (new Sanitarios(['id_edificio' => 99, 'nombre' => 'bib-01', 'tipo' => 'Hombres', 'ubicacion' => 'Planta baja']))->save();

        $porNombre = (new SanitariosSearch())->search(['SanitariosSearch' => ['nombre' => 'bib', 'tipo' => 'hombres']])->getModels();
        $edificios = (new EdificiosSearch())->search(['EdificiosSearch' => ['nombre' => 'biblio']])->getModels();

        verify($porNombre)->arrayCount(1);
        verify($edificios)->arrayCount(1);
        verify($edificios[0]->nombre)->same('BIBLIOTECA');
    }
}
