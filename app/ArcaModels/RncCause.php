<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
// use RedisUser;

use Auth;
use knet\Helpers\RedisUser as RedisUser;

class RncCause extends BaseArcaModel
{
    protected $table = 'isocause';
    public $timestamps = false;
    protected $primaryKey = 'codice';
    public $incrementing = false;

    public function __construct($attributes = array())
    {
        parent::__construct();
    }



    public function rnc()
    {
        return $this->hasMany('knet\ArcaModels\RncIso', 'causa', 'codice');
    }
}
