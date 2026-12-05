<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Normaliza a mayúsculas (trim + mb_strtoupper UTF-8, conserva acentos y Ñ) los datos de identificación
 * y catálogos autorizados. No toca correos, contraseñas, PIN/hash, tokens QR, rutas, estados, claves internas,
 * tipos Hombres/Mujeres, descripciones, observaciones, preguntas ni opciones de cuestionarios.
 *
 * Antes de actualizar cada tabla comprueba colisiones: si dos registros distintos quedarían con el mismo valor
 * (nombre de catálogo, identificador, nombre de sanitario por edificio), esa tabla NO se actualiza y se informa;
 * nunca se fusionan ni se eliminan registros. Las columnas que no existen en la BD se omiten.
 * No es reversible (no se conserva la capitalización original).
 */
class m261205_000002_normalizar_mayusculas extends Migration
{
    /**
     * tabla => [clave primaria, columnas a normalizar, columnas que forman la clave de unicidad lógica].
     * La unicidad lógica es la que debe seguir siendo distinta tras normalizar.
     */
    private function definicion(): array
    {
        return [
            'usuarios' => ['id_usuario', ['nombre', 'apellidos'], []],
            'alumnos_servicio_social' => ['id_alumno', ['nombre', 'apellidos'], []],
            'edificios' => ['id_edificio', ['nombre'], ['nombre']],
            'sanitarios' => ['id_sanitario', ['nombre', 'ubicacion'], ['id_edificio', 'nombre']],
            'materiales' => ['id_material', ['nombre'], ['nombre']],
            'tipos_reporte' => ['id_tipo_reporte', ['nombre'], ['nombre']],
            'categorias_dano' => ['id_categoria_dano', ['nombre'], ['nombre']],
            'tipos_dano' => ['id_tipo_dano', ['nombre'], ['id_categoria_dano', 'nombre']],
            'personal' => ['id_personal', ['identificador'], ['identificador']],
        ];
    }

    public function safeUp()
    {
        $resumen = [];
        foreach ($this->definicion() as $tabla => [$pk, $columnas, $unicidad]) {
            $esquema = $this->db->getTableSchema('{{%' . $tabla . '}}', true);
            if ($esquema === null) {
                echo "    > $tabla: la tabla no existe; se omite.\n";
                continue;
            }
            $columnas = array_values(array_filter($columnas, fn ($c) => $esquema->getColumn($c) !== null));
            $unicidad = array_values(array_filter($unicidad, fn ($c) => $esquema->getColumn($c) !== null));
            if ($columnas === []) {
                continue;
            }
            $resumen[$tabla] = $this->normalizarTabla($tabla, $pk, $columnas, $unicidad);
        }

        foreach ($resumen as $tabla => $n) {
            echo "    > $tabla: " . ($n === null ? 'OMITIDA por colisiones (sin cambios)' : "$n valores actualizados") . "\n";
        }
    }

    public function down()
    {
        echo "normalizar_mayusculas no es reversible: no se conserva la capitalización original.\n";

        return false;
    }

    /** @return int|null valores actualizados, o null si la tabla se omitió por colisiones */
    private function normalizarTabla(string $tabla, string $pk, array $columnas, array $unicidad): ?int
    {
        $campos = array_values(array_unique(array_merge([$pk], $columnas, $unicidad)));
        $filas = (new Query())->select($campos)->from('{{%' . $tabla . '}}')->all($this->db);

        $cambios = [];
        foreach ($filas as $fila) {
            foreach ($columnas as $col) {
                $actual = $fila[$col];
                if ($actual === null || !is_string($actual)) {
                    continue;
                }
                $nuevo = mb_strtoupper(trim($actual), 'UTF-8');
                if ($nuevo === '' || $nuevo === $actual) {
                    continue;
                }
                $cambios[$fila[$pk]][$col] = $nuevo;
            }
        }
        if ($cambios === []) {
            return 0;
        }

        if ($unicidad !== [] && ($colisiones = $this->colisiones($filas, $pk, $unicidad, $cambios)) !== []) {
            foreach ($colisiones as $c) {
                echo "    > COLISIÓN en $tabla: registros " . implode(', ', $c) . " quedarían iguales; revisa y corrige manualmente.\n";
            }

            return null;
        }

        $total = 0;
        foreach ($cambios as $id => $valores) {
            $this->update('{{%' . $tabla . '}}', $valores, [$pk => $id]);
            $total += count($valores);
        }

        return $total;
    }

    /**
     * Grupos de registros que, tras normalizar, comparten la clave lógica sin compartirla antes.
     *
     * @return array<int, array<int|string>> listas de ids en colisión
     */
    private function colisiones(array $filas, string $pk, array $unicidad, array $cambios): array
    {
        $grupos = [];
        foreach ($filas as $fila) {
            $clave = [];
            foreach ($unicidad as $col) {
                $valor = $cambios[$fila[$pk]][$col] ?? $fila[$col];
                $clave[] = is_string($valor) ? mb_strtoupper(trim($valor), 'UTF-8') : (string) $valor;
            }
            $grupos[implode("\x1f", $clave)][] = $fila;
        }

        $resultado = [];
        foreach ($grupos as $miembros) {
            if (count($miembros) < 2) {
                continue;
            }
            $originales = [];
            foreach ($miembros as $m) {
                $originales[] = implode("\x1f", array_map(fn ($c) => (string) $m[$c], $unicidad));
            }
            // ya eran idénticos antes (duplicado previo): no lo causa la normalización
            if (count(array_unique($originales)) === 1) {
                continue;
            }
            $resultado[] = array_column($miembros, $pk);
        }

        return $resultado;
    }
}
