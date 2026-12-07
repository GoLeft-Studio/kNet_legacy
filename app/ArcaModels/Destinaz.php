<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use knet\Helpers\RedisUser;

class Destinaz extends BaseArcaModel
{
  protected $table = 'destinaz';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  public function __construct ($attributes = array())
  {
    parent::__construct();
  }

  // JOIN Tables
  // public function docCli(){
  //   return $this->belongsTo('knet\ArcaModels\DocCli', 'codice', 'destdiv');
  // }
}
