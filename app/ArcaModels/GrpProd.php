<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use RedisUser;

class GrpProd extends BaseArcaModel
{
  protected $table = 'maggrp';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  protected static function boot()
  {
    parent::boot();

    static::addGlobalScope('gruppo', function(Builder $builder) {
        $builder->whereRaw('length(codice)=3');
      });
  }

  public function __construct ($attributes = array())
  {
    self::boot();
    parent::__construct();
  }

}
