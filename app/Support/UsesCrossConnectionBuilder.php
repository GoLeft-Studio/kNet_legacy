<?php

namespace knet\Support;

/**
 * Usa CrossConnectionBuilder come builder Eloquent del modello.
 *
 * Va applicato a ogni modello che partecipa a relazioni fra connessioni
 * diverse (WebModels su MySQL <-> ArcaModels su PostgreSQL ERP), sia come
 * padre sia come figlio di un whereHas()/doesntHave().
 */
trait UsesCrossConnectionBuilder
{
    /**
     * {@inheritdoc}
     */
    public function newEloquentBuilder($query)
    {
        return new CrossConnectionBuilder($query);
    }
}
