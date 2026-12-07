<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use RedisUser;

class RitEnasarco extends BaseArcaModel
{
    protected $table = 'rit_enasarco';
    public $timestamps = false;
    public function __construct ($attributes = array())
    {
        self::boot();
        parent::__construct();
    }

    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('myRit', function(Builder $builder) {
            $builder->where('fornitore', RedisUser::get('codforn'));
        });
    }

}
