<?php
namespace knet\Helpers;

use Auth;

class Utils
{
    /**
     * Cache dei fattori di sconto.
     *
     * `scontaDel($price, $discount, $round)` restituisce
     * `round($price * fattore($discount), $round)`: il fattore dipende SOLO
     * dalla stringa di sconto, che nei documenti si ripete in continuazione
     * (poche decine di valori distinti su decine di migliaia di righe).
     * Il parsing con preg_split + round() per ogni riga era una delle voci
     * più costose del calcolo del portfolio (misurato: ~0,7 s su 42k righe,
     * moltiplicato per le 10 famiglie di prodotto).
     * Il risultato è identico bit per bit: cambia solo che il fattore viene
     * calcolato una volta per stringa invece di una volta per riga.
     */
    private static $scontoFactors = [];

    public static function scontaDel($price, String $discount, $round){
        $discount = (string) $discount;

        if (!isset(static::$scontoFactors[$discount])) {
            static::$scontoFactors[$discount] = static::scontoFactor($discount);
        }

        return (float)round($price * static::$scontoFactors[$discount], $round);
    }

    /** Fattore moltiplicativo complessivo di una stringa di sconto (es. "10+5-2"). */
    protected static function scontoFactor(String $discount): float
    {
        //Prima di tutto analizzo lo sconto
        $discount = (substr($discount,0,1)!='+' ? '+'.$discount : $discount);
        $splitDiscount = preg_split("/\-|\+/", $discount, -1, PREG_SPLIT_OFFSET_CAPTURE);

        $nP = 1;
        $lenDiscount = count($splitDiscount);

        for($i=0; $i<$lenDiscount; $i++) {
            $nP1 = floatval($splitDiscount[$i][0]) / 100;
            $nP1 = (substr($discount,((integer)$splitDiscount[$i][1])-1,1)=='+' ? 1-$nP1 : 1+$nP1);
            $nP = $nP*$nP1;
        }

        return (float) $nP;
    }

}