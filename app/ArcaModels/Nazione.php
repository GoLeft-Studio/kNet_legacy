<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

class Nazione extends BaseArcaModel
{
  protected $table = 'nazioni';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  public function __construct ($attributes = array())
  {
    parent::__construct();
  }


  // JOIN Tables
  public function client(){
    return $this->belongsTo('knet\ArcaModels\Client', 'codice', 'codnazione');
  }
}
