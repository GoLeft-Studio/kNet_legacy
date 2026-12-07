<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use RedisUser;

use Auth;

class StatFatt extends BaseArcaModel
{
  protected $table = 'u_statfatt';
  public $timestamps = false;
  public function __construct ($attributes = array())
  {
    self::boot();
    parent::__construct();
  }

  protected static function boot() {
    parent::boot();
    if(RedisUser::get('ditta_DB')=='kNet_es' && RedisUser::get('codag')=='A6'){
      static::addGlobalScope('agent', function (Builder $builder) {
        $builder->where('gruppo', 'like', 'A%')->orWhere('gruppo', '');
      });
    } else {
      switch (RedisUser::get('role')) {
        case 'agent':
          static::addGlobalScope('agent', function(Builder $builder) {
              $builder->where('agente', RedisUser::get('codag'));
          });
          break;
        case 'superAgent':
          static::addGlobalScope('superAgent', function(Builder $builder) {
            $builder->whereHas('agent', function ($query){
                $query->where('u_capoa', RedisUser::get('codag'));
              });
          });
          break;
        case 'client':
          static::addGlobalScope('client', function(Builder $builder) {
              $builder->where('codicecf', RedisUser::get('codcli'));
          });
          break;

        default:
          break;
      }
    }
  }

  // JOIN Tables
  public function client(){
    return $this->belongsTo('knet\ArcaModels\Client', 'codicecf', 'codice');
  }

  public function agent(){
    return $this->belongsTo('knet\ArcaModels\Agent', 'agente', 'codice');
  }

  public function grpProd(){
    return $this->belongsTo('knet\ArcaModels\GrpProd', 'gruppo', 'codice');
  }
}
