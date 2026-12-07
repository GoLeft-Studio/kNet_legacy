<?php

namespace knet;


use knet\ArcaModels\BaseArcaModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use RedisUser;

class DocSup extends BaseArcaModel
{
  protected $table = 'doctes';
  public $timestamps = false;
  // protected $primaryKey = 'codice';
  // public $incrementing = false;
  public function __construct ($attributes = array())
  {
    self::boot();
    parent::__construct();
  }

  // Scope that garante to find only Supplier from anagrafe
  protected static function boot()
  {
      parent::boot();

      static::addGlobalScope('doccli', function(Builder $builder) {
          $builder->where('codicecf', 'LIKE', 'F%');
      });
  }

  // JOIN Tables
  public function supplier(){
    return $this->belongsTo('knet\Supplier', 'codicecf', 'codice');
  }

  public function docrow(){
    return $this->hasMany('knet\DocRow', 'id_testa', 'id');
  }

}
