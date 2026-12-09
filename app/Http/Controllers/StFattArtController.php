<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use knet\Helpers\RedisUser;
use knet\ArcaModels\Agent;
use knet\ArcaModels\Settore;
use knet\ArcaModels\Zona;
use knet\ArcaModels\SubGrpProd;
use knet\ArcaModels\StatFattArt;
use knet\Helpers\AgentFltUtils;

class StFattArtController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function idxAg(Request $req, $codAg = null)
    {
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') :(Carbon::now()->year);

        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', Carbon::now())->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereHas('client', function($query) use  { $query->select('codice')->whereHas('statFattArt', function($query) use ($thisYear) { $query->select('codicecf');}); })->orderBy('codice')->get();

        $codAg = ($req->input('codag')) ? $req->input('codag') : ($codAg ? array_wrap($codAg) : $codAg);
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        // $zoneList = $codAg && strpos($codAg[0], 'A')==0 ? Zona::whereRaw('LEFT(codice,1)=?', ['0'])->get() : Zona::whereRaw('LEFT(codice,1)!=?', ['0'])->get();

        $clientsInStatFat=StatFattArt::select('codicecf');
        $clientsInStatFat->whereHas('client', function($query) use ($fltAgents) {
            $query->whereIn('agente', $fltAgents);
        });
        $clientsInStatFat=$clientsInStatFat->distinct()->get();
        
        $zoneList = Zona::whereHas('client', function($query) use ($clientsInStatFat) {
            $query->whereIn('codice', $clientsInStatFat);
        })->get();

        $grpPrdList = SubGrpProd::where('codice', 'NOT LIKE', '1%')
            ->where('codice', 'NOT LIKE', 'DIC%')
            ->where('codice', 'NOT LIKE', '0%')
            ->where('codice', 'NOT LIKE', '2%')
            ->orderBy('codice')
            ->get(); 
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearback')) ? $req->input('yearback') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal')=='0') ? $req->input('limitVal') : 0;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);
        // dd($req->input('limitVal'));

        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot' );
        // dd($querySelect_fatN);
        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
            ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
            ->select('u_statfatt_art.codicecf')
            ->selectRaw('MAX(anagrafe.descrizion) as ragionesociale, MAX(settori.descrizion) as settore, MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear-1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear-2]);
        
        switch ($yearBack) {
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN '.$querySelect_fatN.' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        if(RedisUser::get('ditta_DB')=='kNet_es' && RedisUser::get('codag')=='A6'){
            $fatList->where('u_statfatt_art.gruppo', 'like', 'A%');
        } else {
            $fatList->whereIn('anagrafe.agente', $fltAgents);
        }
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        } else {
            $fatList->whereIn('u_statfatt_art.prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
        }
        $fatList->groupBy('codicecf');
        $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        $fatList=$fatList->get();

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);
        // dd($fatList->get());

        return view('stFattArt.idxAg', [
            'agentList' => $agentList,
            'fltAgents' => $fltAgents,
            'thisYear' => $thisYear,
            'yearback' => $yearBack,
            'settoriList' => Settore::all(),
            'zone' => $zoneList,
            'settoreSelected' => $settoreSelected,
            'zoneSelected' => $zoneSelected,
            'grpPrdList' => $grpPrdList,
            'grpPrdSelected' => $req->input('grpPrdSelected'),
            'optTipoProd' => $req->input('optTipoProd'),
            'limitVal' => $limitVal,
            'fatList' => $fatList,
            'mese' => $meseRif,
            'onlyMese' => $onlyMese,
            'pariperiodo' => $isPariPeriodo
        ]);
    }

    private function buildQueryPeriodo($prefColumn, $mese, $onlyMese)
    {
        $q = '';
        if($onlyMese){
            $q= $prefColumn . str_pad(strval($mese), 2, "0", STR_PAD_LEFT);
        }
        else{
            for($i=1;$i<=$mese; $i++){
                if (empty($q)) {
                    $q .= $prefColumn . str_pad(strval($i), 2, "0", STR_PAD_LEFT);
                } else {
                    $q .= '+' . $prefColumn . str_pad(strval($i), 2, "0", STR_PAD_LEFT);
                }
            }
        }
        return $q;
    }
}
