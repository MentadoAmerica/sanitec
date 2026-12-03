<?php

use yii\db\Migration;

/**
 * Alumnos de Servicio Social sin cuenta de usuario individual (cuenta compartida de rol 2).
 *
 *  - alumnos_servicio_social.id_usuario pasa a admitir NULL (se conservan UNIQUE y la llave foránea:
 *    ambos admiten varios NULL, por lo que se pueden registrar varios alumnos sin cuenta).
 *  - nuevas columnas nombre y apellidos propias del alumno, recuperadas de la cuenta vinculada en los alumnos existentes.
 *
 * No elimina ni transfiere datos: identificadores, matrículas, PIN y verificaciones se conservan.
 * Compatible con MariaDB 10.x. Es idempotente.
 */
class m261203_000001_alumnos_sin_cuenta extends Migration
{
    private const TABLA = '{{%alumnos_servicio_social}}';
    private const FK = 'fk_alumnos_usuarios';

    public function safeUp()
    {
        $tabla = $this->db->getTableSchema(self::TABLA, true);
        if ($tabla->getColumn('nombre') === null) {
            $this->addColumn(self::TABLA, 'nombre', $this->string(100)->null()->after('id_usuario'));
        }
        if ($tabla->getColumn('apellidos') === null) {
            $this->addColumn(self::TABLA, 'apellidos', $this->string(100)->null()->after('nombre'));
        }

        if (!$tabla->getColumn('id_usuario')->allowNull) {
            $this->cambiarNulabilidad($this->integer()->null());
        }

        // nombres de los alumnos existentes, tomados de su cuenta vinculada
        $this->execute(
            'UPDATE {{%alumnos_servicio_social}} a
             INNER JOIN {{%usuarios}} u ON u.id_usuario = a.id_usuario
             SET a.nombre = u.nombre, a.apellidos = u.apellidos
             WHERE a.nombre IS NULL AND a.apellidos IS NULL'
        );
    }

    public function safeDown()
    {
        $sinCuenta = (new \yii\db\Query())->from(self::TABLA)->where(['id_usuario' => null])->exists($this->db);
        if ($sinCuenta) {
            echo "No se revierte: existen alumnos sin cuenta de usuario y no podrían conservarse.\n";

            return false;
        }
        $this->cambiarNulabilidad($this->integer()->notNull());
        $tabla = $this->db->getTableSchema(self::TABLA, true);
        foreach (['apellidos', 'nombre'] as $col) {
            if ($tabla->getColumn($col) !== null) {
                $this->dropColumn(self::TABLA, $col);
            }
        }

        return true;
    }

    /** MariaDB no permite cambiar una columna usada en una llave foránea: se recrea la llave con la misma definición. */
    private function cambiarNulabilidad(\yii\db\ColumnSchemaBuilder $tipo): void
    {
        $existe = (new \yii\db\Query())->from('information_schema.TABLE_CONSTRAINTS')
            ->where([
                'CONSTRAINT_SCHEMA' => new \yii\db\Expression('DATABASE()'),
                'TABLE_NAME' => $this->db->schema->getRawTableName(self::TABLA),
                'CONSTRAINT_NAME' => self::FK,
            ])->exists($this->db);
        if ($existe) {
            $this->dropForeignKey(self::FK, self::TABLA);
        }
        $this->alterColumn(self::TABLA, 'id_usuario', $tipo);
        $this->addForeignKey(self::FK, self::TABLA, 'id_usuario', '{{%usuarios}}', 'id_usuario', 'RESTRICT', 'CASCADE');
    }
}
