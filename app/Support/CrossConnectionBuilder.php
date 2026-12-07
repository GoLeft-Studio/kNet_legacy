<?php

namespace knet\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Eloquent builder che rende sicure le relazioni fra connessioni diverse.
 *
 * Da quando i modelli ArcaModels vivono sul PostgreSQL ERP e i WebModels sul
 * MySQL applicativo, un whereHas()/doesntHave() genererebbe una sottoquery
 * EXISTS sulla connessione del PADRE con dentro il nome di una tabella che
 * vive sull'altra connessione (SQL invalido, o "table not found").
 *
 * Qui, quando le due connessioni differiscono, la relazione viene risolta con
 * una pluck() sulla connessione del figlio e tradotta in un whereIn()/
 * whereNotIn() sulla connessione del padre: nessuna sottoquery cross-database.
 *
 * Copre BelongsTo, HasOne e HasMany. HasManyThrough / BelongsToMany / Morph*
 * restano a Eloquent (non usati fra connessioni diverse in questa app).
 */
class CrossConnectionBuilder extends Builder
{
    /**
     * {@inheritdoc}
     */
    public function has($relation, $operator = '>=', $count = 1, $boolean = 'and', Closure $callback = null)
    {
        // Solo l'esistenza (whereHas/doesntHave) viene tradotta; i conteggi
        // (has con operatori/numero diversi) restano a Eloquent.
        if (strpos($relation, '.') === false && ($operator === '>=' || $operator === '<') && $count === 1) {
            $relationObject = $this->getRelationWithoutConstraints($relation);

            if ($this->isCrossConnection($relationObject)) {
                $resolved = $this->resolveRelationKeys($relationObject, $callback);

                if ($resolved !== null) {
                    list($parentColumn, $values) = $resolved;

                    if ($operator === '<') {
                        // "not exists" è vero anche quando il padre ha la chiave NULL,
                        // mentre "not in" scarterebbe quelle righe: le aggiungiamo.
                        return $this->where(function (Builder $query) use ($parentColumn, $values) {
                            $query->whereNull($parentColumn)->orWhereNotIn($parentColumn, $values);
                        }, null, null, $boolean);
                    }

                    return $this->whereIn($parentColumn, $values, $boolean);
                }
            }
        }

        return parent::has($relation, $operator, $count, $boolean, $callback);
    }

    /**
     * Connessione "propria" del modello correlato.
     *
     * NB: NON si può usare $relation->getRelated()->getConnection(): la Relation
     * costruisce il modello correlato con newRelatedInstance(), che se il modello
     * non dichiara una connessione gli assegna QUELLA DEL PADRE. Un wDdtOk
     * interrogato da DocCli risultava quindi su `arca_it` (e la sottoquery
     * finiva su PostgreSQL). Istanziando il modello da zero si ottiene invece la
     * connessione che userebbe davvero (i WebModels la ricavano in __construct
     * da RedisUser, gli ArcaModels da DittaConnection).
     *
     * @param  \Illuminate\Database\Eloquent\Relations\Relation  $relation
     * @return string
     */
    protected function relatedConnectionName(Relation $relation)
    {
        $class = get_class($relation->getRelated());

        return (new $class())->getConnection()->getName();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Relations\Relation  $relation
     * @return bool
     */
    protected function isCrossConnection(Relation $relation)
    {
        return $this->getModel()->getConnection()->getName()
            !== $this->relatedConnectionName($relation);
    }

    /**
     * Risolve i valori chiave della relazione sulla connessione del figlio.
     *
     * @param  \Illuminate\Database\Eloquent\Relations\Relation  $relation
     * @param  \Closure|null  $callback
     * @return array|null  [colonna del padre, valori del figlio], oppure null se non gestita
     */
    protected function resolveRelationKeys(Relation $relation, Closure $callback = null)
    {
        if ($relation instanceof BelongsTo) {
            $parentColumn = $relation->getForeignKey();
            $relatedColumn = $relation->getOwnerKey();
        } elseif ($relation instanceof HasOneOrMany) {
            $parentColumn = $this->unqualify($relation->getQualifiedParentKeyName());
            $relatedColumn = $relation->getForeignKeyName();
        } else {
            return null;
        }

        // Query sulla connessione PROPRIA del correlato: quella ereditata dal
        // padre (vedi relatedConnectionName) farebbe girare la pluck sul DB
        // sbagliato.
        $relatedClass = get_class($relation->getRelated());
        $query = (new $relatedClass())->newQuery();

        if ($callback) {
            $query->callScope($callback);
        }

        $values = $query->pluck($relatedColumn)->all();

        $values = array_values(array_unique(array_filter($values, function ($value) {
            return $value !== null;
        })));

        return array($parentColumn, $values);
    }

    /**
     * @param  string  $column
     * @return string
     */
    protected function unqualify($column)
    {
        $segments = explode('.', $column);

        return end($segments);
    }
}
