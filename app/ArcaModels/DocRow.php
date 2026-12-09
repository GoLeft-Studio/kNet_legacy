<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use RedisUser;

class DocRow extends BaseArcaModel
{
  protected $table = 'docrig';
  public $timestamps = false;
  protected $dates = ['dataconseg', 'u_dtpronto'];

  public function __construct ($attributes = array())
  {
    parent::__construct();
  }

  protected static function boot()
  {
      parent::boot();

      if(RedisUser::get('ditta_DB')=='kNet_es' && RedisUser::get('codag')=='A6'){
        static::addGlobalScope('agent', function (Builder $builder) {
          // qualificato: la query può essere joinata con doctes e 'gruppo'
          // esiste anche lì (PostgreSQL: 42702 Ambiguous column)
          $builder->where('docrig.gruppo', 'like', 'A%')->orWhere('docrig.gruppo', '');
        });
      } 
  }

  // JOIN Tables
  public function doccli(){
    return $this->belongsTo('knet\ArcaModels\DocCli', 'id_testa', 'id');
  }

  public function docsup(){
    return $this->belongsTo('knet\ArcaModels\DocSup', 'id_testa', 'id');
  }

  public function product(){
    return $this->belongsTo('knet\ArcaModels\Product', 'codicearti', 'codice');
  }

  public function descrLangEN()
  {
    return $this->hasOne('knet\ArcaModels\ProdLang', 'codicearti', 'codicearti')->where('codlingua', 'UK');
  }

}
