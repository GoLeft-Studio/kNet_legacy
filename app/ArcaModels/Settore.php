<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use RedisUser;

use Auth;

class Settore extends BaseArcaModel
{
    protected $table = 'settori';
    public $timestamps = false;
    protected $primaryKey = 'codice';
    public $incrementing = false;
    public function __construct ($attributes = array())
    {
      parent::__construct();
    }

    // JOIN Tables
    public function client(){
      return $this->belongsTo('knet\ArcaModels\Client', 'codice', 'settore');
    }
}
