<?php

namespace app\models;

/**
 * This is the ActiveQuery class for [[ReportesDanos]].
 *
 * @see ReportesDanos
 */
class ReportesDanosQuery extends \yii\db\ActiveQuery
{
    /*public function active()
    {
        return $this->andWhere('[[status]]=1');
    }*/

    /**
     * {@inheritdoc}
     * @return ReportesDanos[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return ReportesDanos|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }
}
