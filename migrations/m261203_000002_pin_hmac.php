<?php

use yii\db\Migration;

/**
 * Protección del PIN de alumno: columna pin_hash (HMAC-SHA256 en hexadecimal) con índice único para búsqueda directa.
 *
 * Esta migración SOLO crea la estructura. No calcula hashes (la clave del servidor no se lee aquí) y NO elimina el PIN anterior.
 *
 * Condiciones para activar la protección (ver PENDIENTES.md):
 *  1. Definir la variable de entorno SANITEC_PIN_KEY (mínimo 32 caracteres, fuera del repositorio) en el servidor web y en la consola.
 *  2. Ejecutar `php yii pin/hash` para calcular el hash de los PIN existentes.
 *  3. Comprobar con `php yii pin/estado` que no quedan PIN sin hash. Desde ese momento la búsqueda usa el hash automáticamente.
 *  4. Solo después de verificar la transición (y en una migración posterior) podrá retirarse el PIN en texto plano.
 * Mientras existan PIN en texto plano, el almacenamiento seguro NO está resuelto.
 */
class m261203_000002_pin_hmac extends Migration
{
    private const TABLA = '{{%alumnos_servicio_social}}';

    public function safeUp()
    {
        if ($this->db->getTableSchema(self::TABLA, true)->getColumn('pin_hash') === null) {
            $this->addColumn(self::TABLA, 'pin_hash', $this->char(64)->null()->after('pin'));
            $this->createIndex('uk_alumnos_pin_hash', self::TABLA, 'pin_hash', true);
        }
    }

    public function safeDown()
    {
        if ($this->db->getTableSchema(self::TABLA, true)->getColumn('pin_hash') !== null) {
            $this->dropIndex('uk_alumnos_pin_hash', self::TABLA);
            $this->dropColumn(self::TABLA, 'pin_hash');
        }
    }
}
