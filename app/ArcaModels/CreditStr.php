<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

class CreditStr extends BaseArcaModel
{
  protected $table = 'crediti_st';
  public $timestamps = false;
  // protected $primaryKey = 'codice';
  // public $incrementing = false;
  protected $dates = ['datareg'];

  public function __construct ($attributes = array())
  {
    parent::__construct();
  }

  public function scadenza(){
    return $this->belongsToMany('knet\ArcaModels\ScadCli', 'u_scadcre', 'id_crediti', 'id_scad', 'id', 'id');
  }
}
