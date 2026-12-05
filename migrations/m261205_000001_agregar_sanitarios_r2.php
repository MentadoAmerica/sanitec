<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Registra los sanitarios de la planta alta del edificio R (edificio R2 del sistema; R1 es la planta baja).
 *
 * - Solo agrega R2-01 (Hombres) y R2-02 (Mujeres), activos, con token QR único.
 * - Usa el edificio R2 existente; si no existe, se detiene sin crear edificios.
 * - Es idempotente: no inserta un sanitario que ya exista en R2 con el mismo nombre.
 * - No modifica ni elimina sanitarios existentes. Si R2 ya contiene otros sanitarios o R1 no coincide
 *   con lo esperado (2 sanitarios), informa la inconsistencia y no inserta.
 * - No es reversible automáticamente: los sanitarios pueden tener ya reportes o evaluaciones.
 */
class m261205_000001_agregar_sanitarios_r2 extends Migration
{
    private const EDIFICIO_PLANTA_ALTA = 'R2';
    private const EDIFICIO_PLANTA_BAJA = 'R1';
    private const UBICACION = 'PLANTA ALTA';

    /** nombre => tipo (valores internos usados por el sistema: Hombres / Mujeres) */
    private const SANITARIOS = [
        'R2-01' => 'Hombres',
        'R2-02' => 'Mujeres',
    ];

    public function safeUp()
    {
        $idR2 = $this->buscarEdificio(self::EDIFICIO_PLANTA_ALTA);
        if ($idR2 === null) {
            throw new \RuntimeException('No existe el edificio ' . self::EDIFICIO_PLANTA_ALTA
                . '; no se crean edificios en esta migración. Regístralo y vuelve a ejecutarla.');
        }

        $idR1 = $this->buscarEdificio(self::EDIFICIO_PLANTA_BAJA);
        $totalR1 = $idR1 === null ? 0 : $this->contarSanitarios($idR1);
        if ($totalR1 !== 2) {
            echo "    > AVISO: " . self::EDIFICIO_PLANTA_BAJA . " tiene $totalR1 sanitarios registrados (se esperaban 2). No se modifica.\n";
        }

        $existentes = (new Query())->select(['id_sanitario', 'nombre'])->from('{{%sanitarios}}')
            ->where(['id_edificio' => $idR2])->all($this->db);
        $nombresExistentes = array_map(fn ($f) => mb_strtoupper(trim((string) $f['nombre']), 'UTF-8'), $existentes);
        $ajenos = array_diff($nombresExistentes, array_keys(self::SANITARIOS));
        if ($ajenos !== []) {
            echo "    > INCONSISTENCIA: " . self::EDIFICIO_PLANTA_ALTA . " ya tiene sanitarios distintos de los previstos ("
                . implode(', ', $ajenos) . "). No se inserta nada; revisa manualmente.\n";

            return;
        }

        $insertados = 0;
        foreach (self::SANITARIOS as $nombre => $tipo) {
            if (in_array($nombre, $nombresExistentes, true)) {
                echo "    > $nombre ya existe; se omite.\n";
                continue;
            }
            $this->insert('{{%sanitarios}}', [
                'id_edificio' => $idR2,
                'nombre' => $nombre,
                'tipo' => $tipo,
                'ubicacion' => self::UBICACION,
                'codigo_qr' => $this->tokenUnico(),
                'estado' => 1,
            ]);
            $insertados++;
        }

        echo "    > sanitarios insertados: $insertados\n";
    }

    public function down()
    {
        echo "agregar_sanitarios_r2 no se revierte automáticamente: los sanitarios podrían tener reportes,\n"
            . "rondas o evaluaciones. Inactívalos desde la interfaz si es necesario.\n";

        return false;
    }

    private function buscarEdificio(string $nombre): ?int
    {
        $id = (new Query())->select('id_edificio')->from('{{%edificios}}')
            ->where(['UPPER(nombre)' => $nombre])->scalar($this->db);

        return $id === false || $id === null ? null : (int) $id;
    }

    private function contarSanitarios(int $idEdificio): int
    {
        return (int) (new Query())->from('{{%sanitarios}}')->where(['id_edificio' => $idEdificio])->count('*', $this->db);
    }

    /** Mismo formato que Sanitarios::generateUniqueQrToken(): SAN- más 12 caracteres hexadecimales. */
    private function tokenUnico(): string
    {
        do {
            $token = 'SAN-' . strtoupper(bin2hex(random_bytes(6)));
            $existe = (new Query())->from('{{%sanitarios}}')->where(['codigo_qr' => $token])->exists($this->db);
        } while ($existe);

        return $token;
    }
}
