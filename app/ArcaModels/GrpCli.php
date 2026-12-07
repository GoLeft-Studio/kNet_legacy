<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

class GrpCli extends BaseArcaModel
{
  protected $table = 'cligrp';
  public $timestamps = false;
  protected $primaryKey = 'codice';
  public $incrementing = false;
  public function __construct ($attributes = array())
  {
    parent::__construct();
  }

  // JOIN Tables
  public function client(){
    return $this->hasMany('knet\ArcaModels\Client', 'gruppolist', 'codice');
  }

  public function listPersCli(){
    return $this->hasMany('knet\ArcaModels\Listini', 'gruppocli', 'codice');
  }
}
