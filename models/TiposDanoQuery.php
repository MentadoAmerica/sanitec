<?php

namespace app\models;

/**
 * This is the ActiveQuery class for [[TiposDano]].
 *
 * @see TiposDano
 */
class TiposDanoQuery extends \yii\db\ActiveQuery
{
    /*public function active()
    {
        return $this->andWhere('[[status]]=1');
    }*/

    /**
     * {@inheritdoc}
     * @return TiposDano[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return TiposDano|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }
}
