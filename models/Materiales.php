<?php

namespace app\models;

use Yii;


/**
 * This is the model class for table "materiales".
 *
 * @property int $id_material
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $unidad_medida
 * @property float $stock_actual
 * @property float $stock_minimo
 * @property float|null $costo_unitario
 * @property int $estado
 *
 * @property MovimientosInventario[] $movimientosInventarios
 */
class Materiales extends \yii\db\ActiveRecord
{

/**
 * atributo temporal para el archivo subido (no va a la BD)
 * @var \yii\web\UploadedFile|null
 */
public $imagenFile;
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'materiales';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['descripcion', 'unidad_medida', 'costo_unitario'], 'default', 'value' => null],
            [['stock_minimo'], 'default', 'value' => 0.00],
            [['estado'], 'default', 'value' => 1],
            [['nombre'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
            [['nombre'], 'required'],
            [['descripcion'], 'string'],
            [['stock_actual', 'stock_minimo', 'costo_unitario'], 'number'],
            [['estado'], 'integer'],
            [['nombre'], 'string', 'max' => 100],
            [['unidad_medida'], 'string', 'max' => 30],
            [['imagen'], 'string', 'max' => 500],
[['imagenFile'], 'file',
    'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
    'maxSize' => 2 * 1024 * 1024,
    'skipOnEmpty' => true,
],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_material' => 'Id Material',
            'nombre' => 'Nombre',
            'descripcion' => 'Descripcion',
            'unidad_medida' => 'Unidad Medida',
            'stock_actual' => 'Stock Actual',
            'stock_minimo' => 'Stock Minimo',
            'costo_unitario' => 'Costo Unitario',
            'estado' => 'Estado',
        ];
    }

    /**
     * Gets query for [[MovimientosInventarios]].
     *
     * @return \yii\db\ActiveQuery|MovimientosInventarioQuery
     */
    public function getMovimientosInventarios()
    {
        return $this->hasMany(MovimientosInventario::class, ['id_material' => 'id_material']);
    }

    /**
     * {@inheritdoc}
     * @return MaterialesQuery the active query used by this AR class.
     */

    /**
 * mueve el archivo de imagen al directorio definitivo y devuelve la ruta relativa.
 * si no hay archivo nuevo, devuelve la ruta anterior (o null).
 */
public function uploadImagen(): ?string
{
    if (!$this->imagenFile) {
        return $this->imagen;
    }

    $dir = Yii::getAlias('@webroot/uploads/materiales/' . date('Y/m'));
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $nombre = Yii::$app->security->generateRandomString(16)
        . '.' . $this->imagenFile->extension;
    $rutaCompleta = $dir . '/' . $nombre;

    if ($this->imagenFile->saveAs($rutaCompleta)) {
        // borrar la imagen anterior si existe
        if (!empty($this->imagen) && !$this->isNewRecord) {
            $anterior = Yii::getAlias('@webroot/' . $this->imagen);
            if (is_file($anterior)) {
                @unlink($anterior);
            }
        }
        return 'uploads/materiales/' . date('Y/m') . '/' . $nombre;
    }

    return $this->imagen;
}

    public static function find()
    {
        return new MaterialesQuery(get_called_class());
    }

}
