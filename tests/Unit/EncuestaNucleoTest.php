<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\models\AbusoEncuesta;
use app\models\EncuestaNucleo;
use app\models\EncuestaPublica;
use Codeception\Test\Unit;

/**
 * Reglas de la encuesta pública de satisfacción: condiciones, exclusividad y validación del servidor.
 */
final class EncuestaNucleoTest extends Unit
{
    private const NINGUNO = 110;
    private const OTRO = 111;

    private function esquema(): array
    {
        $escala = static fn (int $base) => array_map(
            static fn (int $v) => ['id' => $base + $v, 'texto' => 'Nivel ' . $v, 'valor' => $v, 'excluyente' => false, 'requiere_texto' => false],
            [1, 2, 3, 4, 5]
        );
        $indexar = static function (array $lista): array {
            $r = [];
            foreach ($lista as $o) {
                $r[$o['id']] = $o;
            }

            return $r;
        };
        $problemas = [];
        foreach ([101, 102, 103, 104] as $id) {
            $problemas[$id] = ['id' => $id, 'texto' => 'Problema ' . $id, 'valor' => null, 'excluyente' => false, 'requiere_texto' => false];
        }
        $problemas[self::NINGUNO] = ['id' => self::NINGUNO, 'texto' => 'No encontré ningún problema', 'valor' => null, 'excluyente' => true, 'requiere_texto' => false];
        $problemas[self::OTRO] = ['id' => self::OTRO, 'texto' => 'Otro problema', 'valor' => null, 'excluyente' => false, 'requiere_texto' => true];
        $condicion = ['origen' => 2, 'operador' => EncuestaNucleo::OP_ALGUNA_EXCEPTO, 'opciones' => [self::NINGUNO]];
        $simple = static fn (int $base) => [
            $base + 1 => ['id' => $base + 1, 'texto' => 'A', 'valor' => null, 'excluyente' => false, 'requiere_texto' => false],
            $base + 2 => ['id' => $base + 2, 'texto' => 'B', 'valor' => null, 'excluyente' => false, 'requiere_texto' => false],
        ];

        return [
            ['id' => 1, 'clave' => 'limpieza_general', 'texto' => 'Limpieza', 'tipo' => 'escala', 'obligatoria' => true, 'condicion' => null, 'opciones' => $indexar($escala(10))],
            ['id' => 2, 'clave' => 'problemas', 'texto' => 'Problemas', 'tipo' => 'multiple', 'obligatoria' => true, 'condicion' => null, 'opciones' => $problemas],
            ['id' => 3, 'clave' => 'frecuencia', 'texto' => 'Frecuencia', 'tipo' => 'unica', 'obligatoria' => true, 'condicion' => $condicion, 'opciones' => $simple(30)],
            ['id' => 4, 'clave' => 'impacto', 'texto' => 'Impacto', 'tipo' => 'unica', 'obligatoria' => true, 'condicion' => $condicion, 'opciones' => $simple(40)],
            ['id' => 5, 'clave' => 'satisfaccion', 'texto' => 'Satisfacción', 'tipo' => 'escala', 'obligatoria' => true, 'condicion' => null, 'opciones' => $indexar($escala(50))],
        ];
    }

    public function testOperadoresDeCondicion(): void
    {
        $alguna = ['operador' => EncuestaNucleo::OP_ALGUNA_DE, 'opciones' => [1, 2]];
        $this->assertTrue(EncuestaNucleo::cumpleCondicion($alguna, [2, 9]));
        $this->assertFalse(EncuestaNucleo::cumpleCondicion($alguna, [9]));
        $this->assertFalse(EncuestaNucleo::cumpleCondicion($alguna, []));

        $ninguna = ['operador' => EncuestaNucleo::OP_NINGUNA_DE, 'opciones' => [1]];
        $this->assertTrue(EncuestaNucleo::cumpleCondicion($ninguna, [2]));
        $this->assertFalse(EncuestaNucleo::cumpleCondicion($ninguna, [1, 2]));
        $this->assertFalse(EncuestaNucleo::cumpleCondicion($ninguna, []), 'sin respuesta de origen no se cumple');

        $excepto = ['operador' => EncuestaNucleo::OP_ALGUNA_EXCEPTO, 'opciones' => [self::NINGUNO]];
        $this->assertTrue(EncuestaNucleo::cumpleCondicion($excepto, [self::NINGUNO, 101]));
        $this->assertFalse(EncuestaNucleo::cumpleCondicion($excepto, [self::NINGUNO]));
    }

    public function testSinProblemasOcultaPreguntasCondicionalesYDescartaSusRespuestas(): void
    {
        $r = EncuestaNucleo::validar($this->esquema(), ['p' => [
            1 => '13', 2 => [(string) self::NINGUNO], 3 => '31', 4 => '41', 5 => '55',
        ]]);

        $this->assertSame([], $r['errores']);
        $this->assertFalse($r['respuestas'][3]['aplica']);
        $this->assertFalse($r['respuestas'][4]['aplica']);
        $this->assertSame([], $r['respuestas'][3]['opciones'], 'la respuesta enviada a una pregunta oculta se descarta');
        $this->assertTrue($r['respuestas'][5]['aplica']);
    }

    public function testConProblemasLasCondicionalesSonObligatorias(): void
    {
        $r = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => '13', 2 => ['101'], 5 => '55']]);

        $this->assertArrayHasKey(3, $r['errores']);
        $this->assertArrayHasKey(4, $r['errores']);

        $ok = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => '13', 2 => ['101'], 3 => '31', 4 => '42', 5 => '55']]);
        $this->assertSame([], $ok['errores']);
        $this->assertSame([31], $ok['respuestas'][3]['opciones']);
        $this->assertTrue($ok['respuestas'][4]['aplica']);
    }

    public function testNingunProblemaEsExcluyente(): void
    {
        $r = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => '13', 2 => [(string) self::NINGUNO, '101'], 3 => '31', 4 => '41', 5 => '55']]);

        $this->assertArrayHasKey(2, $r['errores']);
    }

    public function testOtroProblemaExigeDescripcionBreve(): void
    {
        $base = ['p' => [1 => '13', 2 => [(string) self::OTRO], 3 => '31', 4 => '41', 5 => '55']];

        $sin = EncuestaNucleo::validar($this->esquema(), $base);
        $this->assertArrayHasKey(2, $sin['errores']);

        $largo = EncuestaNucleo::validar($this->esquema(), $base + ['otro' => [self::OTRO => str_repeat('x', EncuestaNucleo::MAX_TEXTO_LIBRE + 1)]]);
        $this->assertArrayHasKey(2, $largo['errores']);

        $ok = EncuestaNucleo::validar($this->esquema(), $base + ['otro' => [self::OTRO => '  Regadera   rota ']]);
        $this->assertSame([], $ok['errores']);
        $this->assertSame('Regadera rota', $ok['respuestas'][2]['textos'][self::OTRO]);
    }

    public function testRechazaOpcionesAjenasOFormatosInvalidos(): void
    {
        $ajena = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => '31', 2 => ['101'], 3 => '31', 4 => '41', 5 => '55']]);
        $this->assertArrayHasKey(1, $ajena['errores'], 'una opción de otra pregunta no es válida');

        $arreglo = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => ['11'], 2 => ['101'], 3 => '31', 4 => '41', 5 => '55']]);
        $this->assertArrayHasKey(1, $arreglo['errores'], 'una pregunta de selección única no acepta varias opciones');

        $escalar = EncuestaNucleo::validar($this->esquema(), ['p' => [1 => '11', 2 => '101', 5 => '55']]);
        $this->assertArrayHasKey(2, $escalar['errores'], 'una pregunta múltiple exige una lista');
    }

    public function testFaltantesObligatorias(): void
    {
        $r = EncuestaNucleo::validar($this->esquema(), []);

        $this->assertArrayHasKey(1, $r['errores']);
        $this->assertArrayHasKey(2, $r['errores']);
        $this->assertArrayHasKey(5, $r['errores']);
        $this->assertArrayNotHasKey(3, $r['errores'], 'las condicionales no se exigen si no se cumplió la condición');
    }

    public function testPreguntaNoAplicableNoGuardaCalificacionDeCero(): void
    {
        $pregunta = $this->esquema()[2];
        $filas = EncuestaPublica::filas($pregunta, ['aplica' => false, 'opciones' => [], 'textos' => []]);

        $this->assertCount(1, $filas);
        $this->assertSame(0, $filas[0]['aplica']);
        $this->assertNull($filas[0]['valor_numerico']);
        $this->assertNull($filas[0]['id_opcion']);
        $this->assertNull($filas[0]['respuesta']);
    }

    public function testRespuestaGuardaCopiaDelTextoYValor(): void
    {
        $pregunta = $this->esquema()[0];
        $filas = EncuestaPublica::filas($pregunta, ['aplica' => true, 'opciones' => [14], 'textos' => []]);

        $this->assertSame('Nivel 4', $filas[0]['respuesta']);
        $this->assertSame(4, $filas[0]['valor_numerico']);
        $this->assertSame(14, $filas[0]['id_opcion']);
    }

    public function testVentanaDeLimitesDescartaMarcasAntiguas(): void
    {
        $ahora = 10000;
        $vigentes = AbusoEncuesta::marcasVigentes([$ahora - 5000, $ahora - 10, $ahora - 599, $ahora - 601], $ahora, 600);

        $this->assertSame([$ahora - 10, $ahora - 599], $vigentes);
    }
}
