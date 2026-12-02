<?php

declare(strict_types=1);

namespace app\models;

use yii\db\Expression;
use yii\db\Query;

/**
 * Estadísticas de la encuesta pública (versión 2). Solo considera evaluaciones de la versión vigente,
 * por lo que no se mezclan con los indicadores de la encuesta anterior.
 *
 * Selección múltiple: el porcentaje usa como denominador el total de encuestas válidas (puede sumar más de 100 %).
 * Preguntas condicionales: el denominador son solo las respuestas aplicables.
 */
final class EstadisticasSatisfaccion
{
    public const CLAVE_LIMPIEZA = 'limpieza_general';
    public const CLAVE_PROBLEMAS = 'problemas_detectados';
    public const CLAVE_FRECUENCIA = 'frecuencia_problemas';
    public const CLAVE_IMPACTO = 'impacto_problemas';
    public const CLAVE_SATISFACCION = 'satisfaccion_general';
    public const CLAVES_BASE = [
        self::CLAVE_LIMPIEZA, self::CLAVE_PROBLEMAS, self::CLAVE_FRECUENCIA, self::CLAVE_IMPACTO, self::CLAVE_SATISFACCION,
    ];

    private ?int $total = null;
    /** @var array<string, PreguntasSatisfaccion|null> */
    private array $cachePreguntas = [];

    /** @param array{desde?: ?string, hasta?: ?string, id_edificio?: ?int, id_sanitario?: ?int} $filtros */
    public function __construct(private readonly array $filtros = [])
    {
    }

    /** Subconsulta con los ids de evaluaciones que cumplen los filtros. */
    public function evaluaciones(): Query
    {
        $q = (new Query())
            ->select('ev.id_evaluacion')
            ->from(['ev' => '{{%evaluaciones_satisfaccion}}'])
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = ev.id_sanitario')
            ->where(['ev.version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL]);
        if (!empty($this->filtros['desde'])) {
            $q->andWhere(['>=', 'ev.fecha_hora', $this->filtros['desde'] . ' 00:00:00']);
        }
        if (!empty($this->filtros['hasta'])) {
            $q->andWhere(['<=', 'ev.fecha_hora', $this->filtros['hasta'] . ' 23:59:59']);
        }
        if (!empty($this->filtros['id_edificio'])) {
            $q->andWhere(['s.id_edificio' => (int) $this->filtros['id_edificio']]);
        }
        if (!empty($this->filtros['id_sanitario'])) {
            $q->andWhere(['ev.id_sanitario' => (int) $this->filtros['id_sanitario']]);
        }

        return $q;
    }

    public function total(): int
    {
        return $this->total ??= (int) $this->evaluaciones()->count('*');
    }

    public function pregunta(string $clave): ?PreguntasSatisfaccion
    {
        if (!array_key_exists($clave, $this->cachePreguntas)) {
            $this->cachePreguntas[$clave] = PreguntasSatisfaccion::find()
                ->where(['clave' => $clave, 'version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])->one();
        }

        return $this->cachePreguntas[$clave];
    }

    public function promedio(int $idPregunta): ?float
    {
        $valor = (new Query())
            ->from('{{%respuestas_satisfaccion}}')
            ->where(['id_pregunta' => $idPregunta, 'aplica' => 1])
            ->andWhere(['not', ['valor_numerico' => null]])
            ->andWhere(['in', 'id_evaluacion', $this->evaluaciones()])
            ->average('valor_numerico');

        return $valor === null || $valor === false ? null : round((float) $valor, 2);
    }

    /**
     * Distribución de una pregunta por opción.
     *
     * @return array{aplicables: int, no_aplican: int, base: int, filas: array<int, array{id: int, texto: string, n: int, pct: float, categoria: ?int, valor: ?int}>}
     */
    public function distribucion(PreguntasSatisfaccion $pregunta): array
    {
        $idPregunta = (int) $pregunta->id_pregunta;
        $subconsulta = $this->evaluaciones();

        $aplicables = (int) (new Query())
            ->from('{{%respuestas_satisfaccion}}')
            ->where(['id_pregunta' => $idPregunta, 'aplica' => 1])
            ->andWhere(['not', ['id_opcion' => null]])
            ->andWhere(['in', 'id_evaluacion', $subconsulta])
            ->count(new Expression('DISTINCT id_evaluacion'));
        $noAplican = (int) (new Query())
            ->from('{{%respuestas_satisfaccion}}')
            ->where(['id_pregunta' => $idPregunta, 'aplica' => 0])
            ->andWhere(['in', 'id_evaluacion', $subconsulta])
            ->count('*');

        $multiple = $pregunta->tipo_respuesta === EncuestaNucleo::TIPO_MULTIPLE;
        $base = $multiple ? $this->total() : $aplicables;

        $filas = (new Query())
            ->select([
                'o.id_opcion', 'o.texto', 'o.estado', 'o.id_categoria', 'o.valor',
                'n' => new Expression('COUNT(DISTINCT r.id_evaluacion)'),
            ])
            ->from(['o' => '{{%opciones_satisfaccion}}'])
            ->leftJoin(
                ['r' => '{{%respuestas_satisfaccion}}'],
                'r.id_opcion = o.id_opcion AND r.aplica = 1 AND r.id_evaluacion IN (' . $this->sqlEvaluaciones($subconsulta) . ')'
            )
            ->where(['o.id_pregunta' => $idPregunta])
            ->groupBy('o.id_opcion')
            ->orderBy(['o.orden' => SORT_ASC, 'o.id_opcion' => SORT_ASC])
            ->all();

        $resultado = [];
        foreach ($filas as $f) {
            $n = (int) $f['n'];
            if ($n === 0 && (int) $f['estado'] !== 1) {
                continue;
            }
            $resultado[] = [
                'id' => (int) $f['id_opcion'],
                'texto' => (string) $f['texto'],
                'n' => $n,
                'pct' => $base > 0 ? round($n * 100 / $base, 1) : 0.0,
                'categoria' => $f['id_categoria'] !== null ? (int) $f['id_categoria'] : null,
                'valor' => $f['valor'] !== null ? (int) $f['valor'] : null,
            ];
        }

        return ['aplicables' => $aplicables, 'no_aplican' => $noAplican, 'base' => $base, 'filas' => $resultado];
    }

    /** Descripciones libres de "otro problema" más recientes. */
    public function textosLibres(int $idPregunta, int $limite = 10): array
    {
        return (new Query())
            ->select(['r.texto_libre', 'ev.fecha_hora', 's.nombre AS sanitario'])
            ->from(['r' => '{{%respuestas_satisfaccion}}'])
            ->innerJoin(['ev' => '{{%evaluaciones_satisfaccion}}'], 'ev.id_evaluacion = r.id_evaluacion')
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = ev.id_sanitario')
            ->where(['r.id_pregunta' => $idPregunta, 'r.aplica' => 1])
            ->andWhere(['not', ['r.texto_libre' => null]])
            ->andWhere(['in', 'r.id_evaluacion', $this->evaluaciones()])
            ->orderBy(['ev.fecha_hora' => SORT_DESC])
            ->limit($limite)
            ->all();
    }

    /**
     * Resultados agrupados por edificio, sanitario o periodo.
     *
     * @param 'edificio'|'sanitario'|'periodo' $agrupar
     * @return array<int, array{etiqueta: string, n: int, limpieza: ?float, satisfaccion: ?float, con_problemas: int, pct_problemas: float}>
     */
    public function agrupado(string $agrupar): array
    {
        $pLimpieza = $this->pregunta(self::CLAVE_LIMPIEZA);
        $pSatisf = $this->pregunta(self::CLAVE_SATISFACCION);
        $pProblemas = $this->pregunta(self::CLAVE_PROBLEMAS);
        if ($agrupar === 'edificio') {
            $clave = new Expression('ed.nombre');
        } elseif ($agrupar === 'sanitario') {
            $clave = new Expression("CONCAT(ed.nombre, ' · ', s.nombre)");
        } else {
            $clave = new Expression($this->rangoLargo() ? "DATE_FORMAT(ev.fecha_hora, '%Y-%m')" : 'DATE(ev.fecha_hora)');
        }

        $consulta = fn (Query $q) => $q
            ->from(['ev' => '{{%evaluaciones_satisfaccion}}'])
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = ev.id_sanitario')
            ->innerJoin(['ed' => '{{%edificios}}'], 'ed.id_edificio = s.id_edificio')
            ->where(['in', 'ev.id_evaluacion', $this->evaluaciones()])
            ->groupBy($clave)
            ->orderBy($agrupar === 'periodo' ? [$clave->expression => SORT_DESC] : [$clave->expression => SORT_ASC]);

        $q = $consulta((new Query())->select(['etiqueta' => $clave, 'n' => new Expression('COUNT(DISTINCT ev.id_evaluacion)')]));
        if ($pLimpieza !== null) {
            $q->leftJoin(['rl' => '{{%respuestas_satisfaccion}}'], 'rl.id_evaluacion = ev.id_evaluacion AND rl.aplica = 1 AND rl.id_pregunta = :pl', [':pl' => $pLimpieza->id_pregunta])
                ->addSelect(['limpieza' => new Expression('AVG(rl.valor_numerico)')]);
        }
        if ($pSatisf !== null) {
            $q->leftJoin(['rs' => '{{%respuestas_satisfaccion}}'], 'rs.id_evaluacion = ev.id_evaluacion AND rs.aplica = 1 AND rs.id_pregunta = :ps', [':ps' => $pSatisf->id_pregunta])
                ->addSelect(['satisfaccion' => new Expression('AVG(rs.valor_numerico)')]);
        }
        $filas = $q->all();

        $conProblemas = [];
        if ($pProblemas !== null) {
            $ninguno = (int) (new Query())->select('id_opcion')->from('{{%opciones_satisfaccion}}')
                ->where(['id_pregunta' => $pProblemas->id_pregunta, 'clave' => 'ninguno'])->scalar();
            $p = $consulta((new Query())->select(['etiqueta' => $clave, 'c' => new Expression('COUNT(DISTINCT ev.id_evaluacion)')]))
                ->innerJoin(['rp' => '{{%respuestas_satisfaccion}}'], 'rp.id_evaluacion = ev.id_evaluacion AND rp.aplica = 1 AND rp.id_pregunta = :pp AND rp.id_opcion IS NOT NULL AND rp.id_opcion <> :pn',
                    [':pp' => $pProblemas->id_pregunta, ':pn' => $ninguno]);
            foreach ($p->all() as $f) {
                $conProblemas[(string) $f['etiqueta']] = (int) $f['c'];
            }
        }

        $resultado = [];
        foreach ($filas as $f) {
            $n = (int) $f['n'];
            $c = $conProblemas[(string) $f['etiqueta']] ?? 0;
            $resultado[] = [
                'etiqueta' => (string) $f['etiqueta'],
                'n' => $n,
                'limpieza' => isset($f['limpieza']) && $f['limpieza'] !== null ? round((float) $f['limpieza'], 2) : null,
                'satisfaccion' => isset($f['satisfaccion']) && $f['satisfaccion'] !== null ? round((float) $f['satisfaccion'], 2) : null,
                'con_problemas' => $c,
                'pct_problemas' => $n > 0 ? round($c * 100 / $n, 1) : 0.0,
            ];
        }

        return $resultado;
    }

    /** Rangos de más de dos meses se agrupan por mes. */
    private function rangoLargo(): bool
    {
        if (empty($this->filtros['desde']) || empty($this->filtros['hasta'])) {
            return true;
        }
        $dias = (strtotime((string) $this->filtros['hasta']) - strtotime((string) $this->filtros['desde'])) / 86400;

        return $dias > 62;
    }

    private function sqlEvaluaciones(Query $q): string
    {
        return $q->createCommand()->getRawSql();
    }
}
