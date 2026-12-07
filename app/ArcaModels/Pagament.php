<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

class Pagament extends BaseArcaModel
{
  protected $table = 'pagament';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  public function __construct ($attributes = array())
  {
    parent::__construct();
  }

  // JOIN Tables
  public function client(){
    return $this->belongsTo('knet\ArcaModels\Client', 'pag', 'codice');
  }

  public function scadenza(){
    return $this->belongsTo('knet\ArcaModels\Scadenza', 'codpag', 'codice');
  }
}
