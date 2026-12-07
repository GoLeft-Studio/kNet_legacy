<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

class Sollecito extends BaseArcaModel
{
  protected $table = 'sollec';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  public function __construct ($attributes = array())
  {
    parent::__construct();
  }
}
