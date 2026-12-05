<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\controllers\SanitariosController;
use app\models\QrSanitario;
use app\models\Sanitarios;
use app\tests\Support\EsquemaPruebas;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\LuminanceSourceAbstract;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Decoder\Decoder;
use chillerlan\QRCode\Output\QRStringText;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Codeception\Test\Unit;
use Yii;

/**
 * Token QR automático de los sanitarios y URL absoluta codificada en el QR (base SQLite de pruebas).
 */
final class SanitariosQrTest extends Unit
{
    private const BASE = 'https://sanitec.example.edu';

    private ?string $baseAnterior = null;

    protected function _before(): void
    {
        EsquemaPruebas::crear('edificios', 'sanitarios');
        Yii::$app->db->createCommand()->insert('edificios', ['nombre' => 'R1', 'estado' => 1])->execute();
        $this->baseAnterior = Yii::$app->params['urlBasePublica'] ?? null;
        Yii::$app->params['urlBasePublica'] = self::BASE;
    }

    protected function _after(): void
    {
        Yii::$app->params['urlBasePublica'] = $this->baseAnterior;
        EsquemaPruebas::eliminar('edificios', 'sanitarios');
    }

    private function crear(string $nombre, array $extra = []): Sanitarios
    {
        $s = new Sanitarios(['id_edificio' => 1, 'nombre' => $nombre, 'tipo' => 'Hombres'] + $extra);
        verify($s->save())->true();

        return $s;
    }

    /** Decodifica el QR generado para la URL (sin necesidad de GD) y devuelve el texto codificado. */
    private function decodificar(string $url): string
    {
        $opciones = new QROptions([
            'version' => Version::AUTO,
            'eccLevel' => EccLevel::M,
            'outputInterface' => QRStringText::class,
            'eol' => "\n",
        ]);
        // cada módulo son dos caracteres (██ oscuro, ░░ claro) y la salida ya incluye la zona de silencio
        $filas = array_map(
            fn (string $linea) => array_map(fn (string $m) => $m === '██', mb_str_split($linea, 2)),
            explode("\n", trim((string) (new QRCode($opciones))->render($url)))
        );
        $escala = 4;
        $lado = count($filas) * $escala;

        $fuente = new class ($lado, $filas, $escala) extends LuminanceSourceAbstract {
            public function __construct(int $lado, array $filas, int $escala)
            {
                parent::__construct($lado, $lado);
                for ($y = 0; $y < $lado; $y++) {
                    for ($x = 0; $x < $lado; $x++) {
                        $this->luminances[] = $filas[intdiv($y, $escala)][intdiv($x, $escala)] ? 0 : 255;
                    }
                }
            }

            public static function fromFile(string $path, $options = new QROptions()): static
            {
                throw new \LogicException('no utilizado');
            }

            public static function fromBlob(string $blob, $options = new QROptions()): static
            {
                throw new \LogicException('no utilizado');
            }
        };

        return (string) (new Decoder())->decode($fuente);
    }

    public function testTokenSeGeneraAutomaticamenteSinCampoManual(): void
    {
        $s = $this->crear('R1-01');

        verify($s->codigo_qr)->stringMatchesFormat('SAN-%s');
        verify(strlen($s->codigo_qr))->equals(16);
        verify($s->codigo_qr)->equals(strtoupper($s->codigo_qr));
        verify($s->isAttributeRequired('codigo_qr'))->false();
    }

    public function testElTokenNoSeAsignaDesdeFormularios(): void
    {
        $s = new Sanitarios();
        $s->load(['Sanitarios' => ['id_edificio' => 1, 'nombre' => 'R1-01', 'codigo_qr' => 'MANIPULADO']]);

        verify($s->safeAttributes())->arrayNotContains('codigo_qr');
        verify($s->codigo_qr)->null();
    }

    public function testTokensSonUnicos(): void
    {
        $tokens = [];
        for ($i = 1; $i <= 15; $i++) {
            $tokens[] = $this->crear("R1-$i")->codigo_qr;
        }

        verify(count(array_unique($tokens)))->equals(15);
    }

    public function testEditarConservaElTokenExistente(): void
    {
        $s = $this->crear('R1-01');
        $original = $s->codigo_qr;

        $s = Sanitarios::findOne($s->id_sanitario);
        $s->load(['Sanitarios' => ['nombre' => 'r1-01 b', 'ubicacion' => 'planta baja', 'codigo_qr' => 'OTRO']]);
        verify($s->save())->true();
        $s->refresh();

        verify($s->codigo_qr)->same($original);
        verify($s->nombre)->equals('R1-01 B');
        verify($s->ubicacion)->equals('PLANTA BAJA');
        verify($s->tipo)->same('Hombres');
    }

    public function testSanitarioHeredadoSinTokenRecibeUnoAlValidar(): void
    {
        Yii::$app->db->createCommand()->insert('sanitarios', ['id_edificio' => 1, 'nombre' => 'X', 'codigo_qr' => ''])->execute();
        $s = Sanitarios::findOne(['nombre' => 'X']);

        verify($s->validate())->true();
        verify($s->codigo_qr)->stringMatchesFormat('SAN-%s');
    }

    public function testUrlEncuestaEsAbsolutaYUsaLaBaseConfigurada(): void
    {
        $_SERVER['HTTP_HOST'] = 'host-no-confiable.example';
        $s = $this->crear('R1-01');
        $url = $s->getUrlEncuesta();

        verify($url)->stringStartsWith(self::BASE . '/');
        verify($url)->stringNotContainsString('host-no-confiable');
        $consulta = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $consulta);
        verify($consulta['token'])->same($s->codigo_qr);
        verify($consulta['r'] ?? 'encuestas/qr')->equals('encuestas/qr');
    }

    public function testBaseInvalidaOAusenteNoGeneraUrl(): void
    {
        foreach ([null, '', 'javascript:alert(1)', 'ftp://sanitec.example.edu', 'https://usuario:clave@sanitec.example.edu', 'https://sanitec.example.edu?x=1', '//sanitec.example.edu', 'http://'] as $base) {
            Yii::$app->params['urlBasePublica'] = $base;
            verify(QrSanitario::urlEncuesta('SAN-ABC'))->null();
        }
    }

    public function testElQrCodificaLaUrlAbsolutaYNoSoloElToken(): void
    {
        $s = $this->crear('R1-01');
        $url = $s->getUrlEncuesta();

        $decodificado = $this->decodificar($url);
        verify($decodificado)->same($url);
        verify($decodificado)->notEquals($s->codigo_qr);
    }

    public function testCadaQrApuntaAlSanitarioCorrespondiente(): void
    {
        $a = $this->crear('R1-01');
        $b = $this->crear('R1-02', ['tipo' => 'Mujeres']);

        foreach ([$a, $b] as $esperado) {
            $consulta = [];
            parse_str((string) parse_url($this->decodificar($esperado->getUrlEncuesta()), PHP_URL_QUERY), $consulta);
            $encontrado = Sanitarios::findOne(['codigo_qr' => $consulta['token'], 'estado' => 1]);

            verify($encontrado->id_sanitario)->equals($esperado->id_sanitario);
        }
        verify($a->codigo_qr)->notEquals($b->codigo_qr);
    }

    public function testElQrMostradoYLaDescargaUsanLaMismaUrl(): void
    {
        $s = $this->crear('R1-01');
        $controlador = new SanitariosController('sanitarios', Yii::$app);

        $respuesta = $controlador->actionDownloadQr($s->id_sanitario, 'svg');

        verify($respuesta->content)->same(QrSanitario::svg($s->getUrlEncuesta()));
        verify($respuesta->content)->notEquals(QrSanitario::svg($s->codigo_qr));
        verify($respuesta->content)->stringContainsString('<svg');

        if (QrSanitario::pngDisponible()) {
            $png = $controlador->actionDownloadQr($s->id_sanitario, 'png');
            verify(substr((string) $png->content, 0, 8))->same("\x89PNG\r\n\x1a\n");
        }
    }

    public function testDescargaSinBaseConfiguradaFalla(): void
    {
        $s = $this->crear('R1-01');
        Yii::$app->params['urlBasePublica'] = null;

        $this->expectException(\yii\web\ServerErrorHttpException::class);
        (new SanitariosController('sanitarios', Yii::$app))->actionDownloadQr($s->id_sanitario, 'svg');
    }

    public function testLaRutaDeLaEncuestaPublicaSigueDisponible(): void
    {
        [$controlador, $accion] = Yii::$app->createController('encuestas/qr');

        verify($controlador)->instanceOf(\app\controllers\EncuestasController::class);
        verify($accion)->same('qr');
    }
}
