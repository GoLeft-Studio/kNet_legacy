<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use knet\Helpers\RedisUser;

class AnagNote extends BaseArcaModel
{
    protected $table = 'u_anagnote';
    public $timestamps = false;
    protected $primaryKey = 'id';
    public $incrementing = false;
    public function __construct($attributes = array())
    {
        parent::__construct();
    }
}
