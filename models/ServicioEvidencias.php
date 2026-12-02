<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\helpers\FileHelper;
use yii\helpers\Url;
use yii\web\UploadedFile;

/**
 * Validación, almacenamiento privado y resolución de evidencias fotográficas.
 *
 * Criterio común para ambos cuestionarios:
 *  - JPG/JPEG, PNG o WEBP verificados por contenido (no por extensión del cliente).
 *  - 5 MB por fotografía, dimensiones entre 32 y 8000 px.
 *  - Nombre aleatorio generado por el servidor y extensión derivada del contenido.
 *  - Almacenamiento fuera de web/ (privado/evidencias); se consulta solo mediante EvidenciasController.
 */
final class ServicioEvidencias
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_DIMENSION = 8000;
    public const MIN_DIMENSION = 32;
    public const MAX_FOTOS_ESPECIAL = 12;
    public const MAX_TOTAL_ESPECIAL = 40 * 1024 * 1024;

    public const PREFIJO_PRIVADO = 'privado/';

    private const TIPOS = [
        IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'ext' => 'jpg'],
        IMAGETYPE_PNG => ['mime' => 'image/png', 'ext' => 'png'],
        IMAGETYPE_WEBP => ['mime' => 'image/webp', 'ext' => 'webp'],
    ];

    /** @var string[] rutas absolutas creadas en la petición actual (para revertir) */
    private static array $creados = [];

    public static function directorioPrivado(): string
    {
        return Yii::getAlias('@app/privado/evidencias');
    }

    /**
     * Valida un archivo subido. Devuelve ['error' => string|null, 'mime', 'ext', 'ancho', 'alto'].
     */
    public static function validar(UploadedFile $archivo): array
    {
        $resultado = ['error' => null, 'mime' => null, 'ext' => null, 'ancho' => 0, 'alto' => 0];
        $nombre = $archivo->name !== '' ? $archivo->name : 'archivo';

        if ($archivo->error !== UPLOAD_ERR_OK) {
            $resultado['error'] = match ($archivo->error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "«{$nombre}» supera el tamaño permitido por el servidor.",
                UPLOAD_ERR_PARTIAL => "«{$nombre}» se subió de forma incompleta.",
                UPLOAD_ERR_NO_FILE => 'No se recibió ninguna fotografía.',
                default => "No se pudo recibir «{$nombre}».",
            };
            return $resultado;
        }

        if ($archivo->size <= 0 || $archivo->size > self::MAX_BYTES) {
            $resultado['error'] = "«{$nombre}» debe pesar como máximo 5 MB.";
            return $resultado;
        }

        $tmp = $archivo->tempName;
        if (!is_string($tmp) || $tmp === '' || !is_file($tmp) || !is_uploaded_file($tmp)) {
            $resultado['error'] = "«{$nombre}» no es un archivo subido válido.";
            return $resultado;
        }

        $info = @getimagesize($tmp);
        if ($info === false || !isset(self::TIPOS[$info[2]])) {
            $resultado['error'] = "«{$nombre}» no es una imagen JPG, PNG o WEBP válida.";
            return $resultado;
        }

        $tipo = self::TIPOS[$info[2]];
        $mimeReal = self::mimeReal($tmp);
        if ($mimeReal !== null && $mimeReal !== $tipo['mime']) {
            $resultado['error'] = "El contenido de «{$nombre}» no coincide con una imagen permitida.";
            return $resultado;
        }

        [$ancho, $alto] = [(int) $info[0], (int) $info[1]];
        if ($ancho < self::MIN_DIMENSION || $alto < self::MIN_DIMENSION
            || $ancho > self::MAX_DIMENSION || $alto > self::MAX_DIMENSION) {
            $resultado['error'] = "«{$nombre}» debe medir entre " . self::MIN_DIMENSION . ' y ' . self::MAX_DIMENSION . ' píxeles por lado.';
            return $resultado;
        }

        if (self::contieneMarcado($tmp)) {
            $resultado['error'] = "«{$nombre}» contiene código no permitido.";
            return $resultado;
        }

        $resultado['mime'] = $tipo['mime'];
        $resultado['ext'] = $tipo['ext'];
        $resultado['ancho'] = $ancho;
        $resultado['alto'] = $alto;

        return $resultado;
    }

    /** Crea el almacenamiento privado y su bloqueo de acceso web (el proyecto vive dentro de htdocs). */
    private static function asegurarDirectorio(string $dir): void
    {
        FileHelper::createDirectory($dir, 0770, true);
        $raiz = Yii::getAlias('@app/privado');
        $htaccess = $raiz . '/.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n");
        }
        if (!is_file($raiz . '/index.html')) {
            file_put_contents($raiz . '/index.html', '');
        }
    }

    /**
     * Mueve un archivo ya validado al almacenamiento privado. Devuelve la ruta relativa (privado/AAAA/MM/xxx.ext).
     */
    public static function guardar(UploadedFile $archivo, array $validacion): string
    {
        $subdir = date('Y') . '/' . date('m');
        $dir = self::directorioPrivado() . '/' . $subdir;
        self::asegurarDirectorio($dir);

        $nombre = bin2hex(random_bytes(16)) . '.' . $validacion['ext'];
        $destino = $dir . '/' . $nombre;
        if (!$archivo->saveAs($destino)) {
            throw new \RuntimeException('No se pudo almacenar la fotografía.');
        }
        self::$creados[] = $destino;

        return self::PREFIJO_PRIVADO . $subdir . '/' . $nombre;
    }

    /** Elimina los archivos creados en esta petición (usar en rollback). */
    public static function revertir(): void
    {
        foreach (self::$creados as $ruta) {
            if (is_file($ruta)) {
                @unlink($ruta);
            }
        }
        self::$creados = [];
    }

    /** Confirma los archivos creados (ya no se borrarán con revertir()). */
    public static function confirmar(): void
    {
        self::$creados = [];
    }

    /**
     * Resuelve una ruta almacenada (privada o heredada en web/uploads) a una ruta absoluta segura.
     */
    public static function rutaAbsoluta(string $ruta): ?string
    {
        $ruta = trim($ruta);
        if (preg_match('#^privado/(\d{4}/\d{2}/[a-f0-9]{32}\.(?:jpg|png|webp))$#', $ruta, $m)) {
            $base = self::directorioPrivado();
            $absoluta = $base . '/' . $m[1];
        } elseif (preg_match('#^uploads/(?:verificaciones|reportes)/\d{4}/\d{2}/[A-Za-z0-9_\-]+\.(?:jpe?g|png|webp)$#i', $ruta)) {
            $base = Yii::getAlias('@webroot/uploads');
            $absoluta = Yii::getAlias('@webroot/' . $ruta);
        } else {
            return null;
        }

        $real = realpath($absoluta);
        $baseReal = realpath($base);
        if ($real === false || $baseReal === false || !str_starts_with($real, $baseReal . DIRECTORY_SEPARATOR) || !is_file($real)) {
            return null;
        }

        return $real;
    }

    public static function esRutaInterna(?string $ruta): bool
    {
        return $ruta !== null && $ruta !== '' && !preg_match('#^https?://#i', $ruta);
    }

    /** URL protegida para mostrar una evidencia (o la URL externa tal cual, para referencias heredadas). */
    public static function url(?string $ruta): ?string
    {
        if ($ruta === null || trim($ruta) === '') {
            return null;
        }
        if (!self::esRutaInterna($ruta)) {
            return $ruta;
        }

        return Url::to(['/evidencias/ver', 'ruta' => $ruta]);
    }

    /** Límite efectivo de carga total de la petición según la configuración de PHP. */
    public static function limitePeticionBytes(): int
    {
        $post = self::iniBytes((string) ini_get('post_max_size'));
        $limite = self::MAX_TOTAL_ESPECIAL;
        if ($post > 0) {
            $limite = min($limite, $post - 512 * 1024);
        }

        return max($limite, self::MAX_BYTES);
    }

    public static function maxArchivosPeticion(): int
    {
        $max = (int) ini_get('max_file_uploads');

        return $max > 0 ? min($max - 1, self::MAX_FOTOS_ESPECIAL) : self::MAX_FOTOS_ESPECIAL;
    }

    private static function iniBytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '') {
            return 0;
        }
        $unidad = strtolower(substr($valor, -1));
        $numero = (int) $valor;

        return match ($unidad) {
            'g' => $numero * 1024 * 1024 * 1024,
            'm' => $numero * 1024 * 1024,
            'k' => $numero * 1024,
            default => (int) $valor,
        };
    }

    private static function mimeReal(string $ruta): ?string
    {
        if (!class_exists(\finfo::class)) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta);

        return is_string($mime) ? $mime : null;
    }

    /** Rechaza imágenes políglotas con marcado HTML/PHP/SVG incrustado. */
    private static function contieneMarcado(string $ruta): bool
    {
        $contenido = @file_get_contents($ruta, false, null, 0, 1024 * 1024);
        if (!is_string($contenido)) {
            return true;
        }

        return (bool) preg_match('/<\?php|<script|<html|<svg|<iframe|<body/i', $contenido);
    }
}
