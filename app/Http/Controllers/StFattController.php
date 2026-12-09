<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Collection;

use knet\Http\Requests;
use knet\Helpers\RedisUser;

use knet\ArcaModels\StatFatt;
use knet\ArcaModels\Client;
use knet\ArcaModels\Agent;
use knet\ArcaModels\SuperAgent;
use knet\ArcaModels\Nazione;
use knet\ArcaModels\GrpProd;
use knet\ArcaModels\TargetAg;
use knet\ArcaModels\BudgetPerc;
use knet\ArcaModels\Zona;
use knet\Helpers\AgentFltUtils;

class StFattController extends Controller
{

    public function __construct(){
      $this->middleware('auth');
    }

    public function idxAg (Request $req, $codAg=null) {
      $thisYear = (string)(Carbon::now()->year);
      $prevYear = (string)((Carbon::now()->year)-1);
      
      $dataFineAgente = Carbon::createFromDate($prevYear, 1, 1);
      $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
      $agentListWithFact = Agent::select('codice', 'descrizion', 'u_dataini')
        ->whereHas('statFatt', function($query) use ($thisYear, $prevYear) {
          $query->whereIn('esercizio', [$thisYear, $prevYear]);
      })->orderBy('codice')->get();
      $agentList = $agentList->merge($agentListWithFact)->unique();
      // dd($agentList);
      $codAg = ($req->input('codag')) ? $req->input('codag') : ($codAg ? array_wrap($codAg) : $codAg);
      $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
      //$descrAg = (!empty($agents->whereStrict('codice', $agente)->first()) ? $agents->whereStrict('codice', $agente)->first()->descrizion : "");
      $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
      // dd($fltAgents);

      // GESTIONE TARGET!
      $showTarget = false;
      $agentHasTarget = TargetAg::where('codage', RedisUser::get('codag'))->exists();
      if ($agentHasTarget) {
        if(count($fltAgents)>=count($agentList)) {
          $showTarget = true;
        }
      }

      
      $clientsInStatFat=StatFatt::select('codicecf');
      $clientsInStatFat->whereHas('client', function($query) use ($fltAgents) {
          $query->whereIn('agente', $fltAgents);
      });
      $clientsInStatFat=$clientsInStatFat->distinct()->get();
      
      $zoneList = Zona::whereHas('client', function($query) use ($clientsInStatFat) {
          $query->whereIn('codice', $clientsInStatFat);
      })->get();
      $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;

      // (Legenda PY -> Previous Year ; TY -> This Year)
      $fat_TY = StatFatt::select('tipologia',
                                  DB::raw('ROUND(SUM(valore1)::numeric, 2) as valore1'),
                                  DB::raw('ROUND(SUM(valore2)::numeric, 2) as valore2'),
                                  DB::raw('ROUND(SUM(valore3)::numeric, 2) as valore3'),
                                  DB::raw('ROUND(SUM(valore4)::numeric, 2) as valore4'),
                                  DB::raw('ROUND(SUM(valore5)::numeric, 2) as valore5'),
                                  DB::raw('ROUND(SUM(valore6)::numeric, 2) as valore6'),
                                  DB::raw('ROUND(SUM(valore7)::numeric, 2) as valore7'),
                                  DB::raw('ROUND(SUM(valore8)::numeric, 2) as valore8'),
                                  DB::raw('ROUND(SUM(valore9)::numeric, 2) as valore9'),
                                  DB::raw('ROUND(SUM(valore10)::numeric, 2) as valore10'),
                                  DB::raw('ROUND(SUM(valore11)::numeric, 2) as valore11'),
                                  DB::raw('ROUND(SUM(valore12)::numeric, 2) as valore12'),
                                  DB::raw('ROUND(SUM(fattmese)::numeric, 2) as fattmese')
                                )
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereIn('agente', $fltAgents)
                          ->where('esercizio', $thisYear)
                          ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fat_TY = $fat_TY->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {
        if($req->input('optTipoProd')=='SPINOFF'){
          $fat_TY = $fat_TY->where('gruppo', 'LIKE', 'A14%');
        } else {
          $fat_TY = $fat_TY->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fat_TY = $fat_TY->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fat_TY = $fat_TY->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      if ($zoneSelected != null) {
        $fat_TY = $fat_TY->whereHas('client', function($query) use ($zoneSelected) {
            $query->whereIn('zona', $zoneSelected);
        });
      }
      // 2024-2025 ESCLUSO GRUPPO SPINOFF
      // if ($thisYear=="2025") {
      //   $fat_TY = $fat_TY->whereNotIn('gruppo', ['A14']);
      // }

      $fat_TY = $fat_TY->groupBy(['tipologia'])
                          ->get();
      // ->with([
      //   'agent' => function($query){
      //     $query->select('codice', 'descrizion');
      //   }
      //   ])
      // dd($fatTot);
      
      $fat_PY = StatFatt::select('tipologia',
                                  DB::raw('ROUND(SUM(valore1)::numeric, 2) as valore1'),
                                  DB::raw('ROUND(SUM(valore2)::numeric, 2) as valore2'),
                                  DB::raw('ROUND(SUM(valore3)::numeric, 2) as valore3'),
                                  DB::raw('ROUND(SUM(valore4)::numeric, 2) as valore4'),
                                  DB::raw('ROUND(SUM(valore5)::numeric, 2) as valore5'),
                                  DB::raw('ROUND(SUM(valore6)::numeric, 2) as valore6'),
                                  DB::raw('ROUND(SUM(valore7)::numeric, 2) as valore7'),
                                  DB::raw('ROUND(SUM(valore8)::numeric, 2) as valore8'),
                                  DB::raw('ROUND(SUM(valore9)::numeric, 2) as valore9'),
                                  DB::raw('ROUND(SUM(valore10)::numeric, 2) as valore10'),
                                  DB::raw('ROUND(SUM(valore11)::numeric, 2) as valore11'),
                                  DB::raw('ROUND(SUM(valore12)::numeric, 2) as valore12'),
                                  DB::raw('ROUND(SUM(fattmese)::numeric, 2) as fattmese')
                                )
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereIn('agente', $fltAgents)
                          ->where('esercizio', $prevYear)
                          ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fat_PY = $fat_PY->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {
        if($req->input('optTipoProd')=='SPINOFF'){
          $fat_PY = $fat_PY->where('gruppo', 'LIKE', 'A14%');
        } else {
          $fat_PY = $fat_PY->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fat_PY = $fat_PY->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fat_PY = $fat_PY->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      if ($zoneSelected != null) {
        $fat_PY = $fat_PY->whereHas('client', function($query) use ($zoneSelected) {
            $query->whereIn('zona', $zoneSelected);
        });
      }

      // 2024-2025 ESCLUSO GRUPPO SPINOFF
      // if ($prevYear == "2025") {
      //   $fat_PY = $fat_PY->whereNotIn('gruppo', ['A14']);
      // }

      $fat_PY = $fat_PY->groupBy(['tipologia'])
                          ->get();
      if ($showTarget) {
        $target = TargetAg::where('esercizio', $thisYear)->where('codage', RedisUser::get('codag'))->get();
        $perc_mese = BudgetPerc::where('anno', string($thisYear))->get();
      }
      // dd($target->sum('targetko'));

      $gruppi = GrpProd::where('codice', 'NOT LIKE', '1%')
                ->where('codice', 'NOT LIKE', 'DIC%')
                ->where('codice', 'NOT LIKE', '0%')
                ->where('codice', 'NOT LIKE', '2%')
                ->orderBy('codice')
                ->get();

      $prevMonth = (Carbon::now()->month);
      $valMese = 'valore' . $prevMonth;
      if(!empty($fat_TY->first())){
        $prevMonth = ($fat_TY->first()->$valMese == 0) ? $prevMonth-1 : $prevMonth;
      }
      // dd($stats);dd($prevYear);
      
      if ($showTarget && $target->count()>0) {
        $stats = $this->makeFatTgtJson($fat_TY, $fat_PY, $target, $perc_mese, $prevMonth);
        // dd($stats);
        return view('stFatt.idxAgTarget', [
          'agentList' => $agentList,
          'fltAgents' => $fltAgents,
          'zone' => $zoneList,
          'zoneSelected' => $zoneSelected,
          'fat_TY' => $fat_TY,
          //'fatDet' => $fatDet,
          'fat_PY' => $fat_PY,
          'target' => $target,
          'perc_mese' => $perc_mese,
          'stats' => $stats,
          'prevMonth' => $prevMonth,
          'gruppi' => $gruppi,
          'grpSelected' => $req->input('gruppo'),
          'descrAg' => '',
          'thisYear' => $thisYear,
          'prevYear' => $prevYear
        ]);
      } else {
        $stats = $this->makeFatTgtJson($fat_TY, $fat_PY, collect(), collect(), $prevMonth);
        return view('stFatt.idxAg', [
          'agentList' => $agentList,
          'fltAgents' => $fltAgents,
          'zone' => $zoneList,
          'zoneSelected' => $zoneSelected,
          'fat_TY' => $fat_TY,
          //'fatDet' => $fatDet,
          'fat_PY' => $fat_PY,
          'stats' => $stats,
          'prevMonth' => $prevMonth,
          'gruppi' => $gruppi,
          'grpSelected' => $req->input('gruppo'),
          'descrAg' => '',
          'thisYear' => $thisYear,
          'prevYear' => $prevYear
        ]);
      }
    }

    public function idxCli (Request $req, $codCli=null) {
      $clients = StatFatt::select('codicecf')
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereHas('client')
                          ->with([
                            'client' => function($query){
                              $query->select('codice', 'descrizion')
                              ->withoutGlobalScope('agent')
                              ->withoutGlobalScope('superAgent')
                              ->withoutGlobalScope('client');
                            }
                          ])
                          ->groupBy('codicecf')
                          ->get();
      $codCli = ($req->input('codcli')) ? $req->input('codcli') : $codCli;
      $cliente = (!empty($codCli)) ? $codCli : $clients->first()->codicecf;

      $thisYear = (string)(Carbon::now()->year);
      // (Legenda PY -> Previous Year ; TY -> This Year)
      $fat_TY = StatFatt::select('codicecf', 'tipologia',
                                  DB::raw('ROUND(SUM(valore1)::numeric, 2) as valore1'),
                                  DB::raw('ROUND(SUM(valore2)::numeric, 2) as valore2'),
                                  DB::raw('ROUND(SUM(valore3)::numeric, 2) as valore3'),
                                  DB::raw('ROUND(SUM(valore4)::numeric, 2) as valore4'),
                                  DB::raw('ROUND(SUM(valore5)::numeric, 2) as valore5'),
                                  DB::raw('ROUND(SUM(valore6)::numeric, 2) as valore6'),
                                  DB::raw('ROUND(SUM(valore7)::numeric, 2) as valore7'),
                                  DB::raw('ROUND(SUM(valore8)::numeric, 2) as valore8'),
                                  DB::raw('ROUND(SUM(valore9)::numeric, 2) as valore9'),
                                  DB::raw('ROUND(SUM(valore10)::numeric, 2) as valore10'),
                                  DB::raw('ROUND(SUM(valore11)::numeric, 2) as valore11'),
                                  DB::raw('ROUND(SUM(valore12)::numeric, 2) as valore12'),
                                  DB::raw('ROUND(SUM(fattmese)::numeric, 2) as fattmese')
                                )
                          ->where('codicecf', $cliente)
                          ->where('esercizio', $thisYear)
                          ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fat_TY = $fat_TY->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {        
        if($req->input('optTipoProd')=='SPINOFF'){
          $fat_TY = $fat_TY->where('gruppo', 'LIKE', 'A14%');
        } else {
          $fat_TY = $fat_TY->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fat_TY = $fat_TY->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fat_TY = $fat_TY->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      $fat_TY = $fat_TY->groupBy(['codicecf', 'tipologia'])
                          ->with([
                            'client' => function($query){
                              $query->select('codice', 'descrizion')
                              ->withoutGlobalScope('agent')
                              ->withoutGlobalScope('superAgent')
                              ->withoutGlobalScope('client');
                            }
                            ])
                          ->get();

      $prevYear = (string)((Carbon::now()->year)-1);
      $fat_PY = StatFatt::select('codicecf', 'tipologia',
                                  DB::raw('ROUND(SUM(valore1)::numeric, 2) as valore1'),
                                  DB::raw('ROUND(SUM(valore2)::numeric, 2) as valore2'),
                                  DB::raw('ROUND(SUM(valore3)::numeric, 2) as valore3'),
                                  DB::raw('ROUND(SUM(valore4)::numeric, 2) as valore4'),
                                  DB::raw('ROUND(SUM(valore5)::numeric, 2) as valore5'),
                                  DB::raw('ROUND(SUM(valore6)::numeric, 2) as valore6'),
                                  DB::raw('ROUND(SUM(valore7)::numeric, 2) as valore7'),
                                  DB::raw('ROUND(SUM(valore8)::numeric, 2) as valore8'),
                                  DB::raw('ROUND(SUM(valore9)::numeric, 2) as valore9'),
                                  DB::raw('ROUND(SUM(valore10)::numeric, 2) as valore10'),
                                  DB::raw('ROUND(SUM(valore11)::numeric, 2) as valore11'),
                                  DB::raw('ROUND(SUM(valore12)::numeric, 2) as valore12'),
                                  DB::raw('ROUND(SUM(fattmese)::numeric, 2) as fattmese')
                                )
                          ->where('codicecf', $cliente)
                          ->where('esercizio', $prevYear)
                          ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fat_PY = $fat_PY->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {
        if($req->input('optTipoProd')=='SPINOFF'){
          $fat_PY = $fat_PY->where('gruppo', 'LIKE', 'A14%');
        } else {
          $fat_PY = $fat_PY->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fat_PY = $fat_PY->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fat_PY = $fat_PY->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      $fat_PY = $fat_PY->groupBy(['codicecf', 'tipologia'])
                          ->with([
                            'client' => function($query){
                              $query->select('codice', 'descrizion')
                              ->withoutGlobalScope('agent')
                              ->withoutGlobalScope('superAgent')
                              ->withoutGlobalScope('client');
                            }
                            ])
                          ->withoutGlobalScope('agent')
                          ->withoutGlobalScope('superAgent')
                          ->get();
      
      $gruppi = GrpProd::where('codice', 'NOT LIKE', '1%')
                ->where('codice', 'NOT LIKE', 'DIC%')
                ->where('codice', 'NOT LIKE', '0%')
                ->where('codice', 'NOT LIKE', '2%')
                ->orderBy('codice')
                ->get();

      $prevMonth = (Carbon::now()->month);
      $valMese = 'valore' . $prevMonth;
      $prevMonth = $fat_TY->isEmpty() ? $prevMonth : (($fat_TY->first()->$valMese == 0) ? $prevMonth-1 : $prevMonth);
      // $stats = $this->makeFatTgtJson($fat_TY, $fat_PY, null, null, $prevMonth);
      $stats = $this->makeFatTgtJson($fat_TY, $fat_PY, collect(), collect(), $prevMonth);
      // dd($stats);
      // dd($clients->first());
      return view('stFatt.idxCli', [
        'clients' => $clients,
        'cliente' => $cliente,
        'fat_TY' => $fat_TY,
        'fat_PY' => $fat_PY,
        'stats' => $stats,
        'prevMonth' => $prevMonth,
        'gruppi' => $gruppi,
        'grpSelected' => $req->input('gruppo'),
        'thisYear' => $thisYear,
        'prevYear' => $prevYear
      ]);
    }

    public function idxManager (Request $req, $codManager=null) {
      $managers = SuperAgent::distinct()->select('codice', 'descrizion')
                          ->get();
      $codManager = ($req->input('manager')) ? $req->input('manager') : $codManager;
      $manager = (!empty($codManager)) ? $codManager : $managers->first()->codice;
      $fatDet = StatFatt::select('tipologia', 'gruppo',
                                  DB::raw('MAX(prodotto) as prodotto'),
                                  DB::raw('MAX(LEFT(gruppo,1)) as grp'),
                                  DB::raw('SUM(valore1) as valore1'),
                                  DB::raw('SUM(valore2) as valore2'),
                                  DB::raw('SUM(valore3) as valore3'),
                                  DB::raw('SUM(valore4) as valore4'),
                                  DB::raw('SUM(valore5) as valore5'),
                                  DB::raw('SUM(valore6) as valore6'),
                                  DB::raw('SUM(valore7) as valore7'),
                                  DB::raw('SUM(valore8) as valore8'),
                                  DB::raw('SUM(valore9) as valore9'),
                                  DB::raw('SUM(valore10) as valore10'),
                                  DB::raw('SUM(valore11) as valore11'),
                                  DB::raw('SUM(valore12) as valore12')
                                )
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereHas('agent', function ($query) use ($manager) {
                              $query->where('u_capoa', $manager);
                            })
                          ->where('tipologia', 'FATTURATO')
                          ->where('esercizio', '2017')
                          ->groupBy(['tipologia', 'gruppo'])
                          ->with([
                            'grpProd' => function($query){
                              $query->select('codice', 'descrizion');
                            }
                            ])
                          ->get();
      $fatTot = StatFatt::select('tipologia',
                                  DB::raw('ROUND(SUM(valore1)::numeric, 2) as valore1'),
                                  DB::raw('ROUND(SUM(valore2)::numeric, 2) as valore2'),
                                  DB::raw('ROUND(SUM(valore3)::numeric, 2) as valore3'),
                                  DB::raw('ROUND(SUM(valore4)::numeric, 2) as valore4'),
                                  DB::raw('ROUND(SUM(valore5)::numeric, 2) as valore5'),
                                  DB::raw('ROUND(SUM(valore6)::numeric, 2) as valore6'),
                                  DB::raw('ROUND(SUM(valore7)::numeric, 2) as valore7'),
                                  DB::raw('ROUND(SUM(valore8)::numeric, 2) as valore8'),
                                  DB::raw('ROUND(SUM(valore9)::numeric, 2) as valore9'),
                                  DB::raw('ROUND(SUM(valore10)::numeric, 2) as valore10'),
                                  DB::raw('ROUND(SUM(valore11)::numeric, 2) as valore11'),
                                  DB::raw('ROUND(SUM(valore12)::numeric, 2) as valore12'),
                                  DB::raw('ROUND(SUM(fattmese)::numeric, 2) as fattmese')
                                )
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereHas('agent', function ($query) use ($manager) {
                              $query->where('u_capoa', $manager);
                            })
                          ->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET'])
                          ->where('tipologia', 'FATTURATO')
                          ->groupBy(['tipologia'])
                          ->get();
      $target = StatFatt::select(
                                  'tipologia', 'gruppo',
                                  DB::raw('SUM(valore1) as valore1'),
                                  DB::raw('SUM(valore2) as valore2'),
                                  DB::raw('SUM(valore3) as valore3'),
                                  DB::raw('SUM(valore4) as valore4'),
                                  DB::raw('SUM(valore5) as valore5'),
                                  DB::raw('SUM(valore6) as valore6'),
                                  DB::raw('SUM(valore7) as valore7'),
                                  DB::raw('SUM(valore8) as valore8'),
                                  DB::raw('SUM(valore9) as valore9'),
                                  DB::raw('SUM(valore10) as valore10'),
                                  DB::raw('SUM(valore11) as valore11'),
                                  DB::raw('SUM(valore12) as valore12')
                                )
                          ->where('codicecf', '!=', 'CTOT')
                          ->whereHas('agent', function ($query) use ($manager) {
                              $query->where('u_capoa', $manager);
                            })
                          ->where('tipologia', 'TARGET')
                          ->where('esercizio', '2017')
                          ->groupBy(['tipologia'])
                          ->with(['grpProd' => function($query){
                              $query->select('codice', 'descrizion');
                            }
                            ])
                          ->get();
      // dd($target);
      $prevMonth = (Carbon::now()->month);
      $valMese = 'valore' . $prevMonth;
      $prevMonth = $fatTot->isEmpty() ? $prevMonth : (($fatTot->first()->$valMese == 0) ? $prevMonth-1 : $prevMonth);
      // $stats = $this->makeFatTgtJson($fatTot, $target, $prevMonth);
      // $stats = $this->makeFatTgtJson($fatTot, $target, null, null, $prevMonth);
      $stats = $this->makeFatTgtJson($fatTot, $target, collect(), collect(), $prevMonth);
      // dd($stats);
      // dd($clients->first());
      return view('stFatt.idxManager', [
        'agents' => $managers,
        'agente' => $manager,
        'fatTot' => $fatTot,
        'fatDet' => $fatDet,
        'target' => $target,
        'stats' => $stats,
        'prevMonth' => $prevMonth,
      ]);
    }

    public function idxZone (Request $req, $codAg=null) {
      $agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', Carbon::now())->orderBy('codice')->get();
      $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
      $agente = (string)(!empty($codAg)) ? $codAg : (!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice);
      $descrAg = (!empty($agents->whereStrict('agente', $agente)->first()->agent) ? $agents->whereStrict('agente', $agente)->first()->agent->descrizion : "");
      $thisYear = (string)(Carbon::now()->year);
      $prevYear = (string)((Carbon::now()->year)-1);

      // PRENDO FATTURATO dell'Anno in corso 
      // (Legenda PY -> Previous Year ; TY -> This Year)
      $fatZone = StatFatt::select('codicecf',
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore1::numeric, 2) ELSE 0 END) as "val_TY_1"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore2::numeric, 2) ELSE 0 END) as "val_TY_2"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore3::numeric, 2) ELSE 0 END) as "val_TY_3"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore4::numeric, 2) ELSE 0 END) as "val_TY_4"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore5::numeric, 2) ELSE 0 END) as "val_TY_5"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore6::numeric, 2) ELSE 0 END) as "val_TY_6"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore7::numeric, 2) ELSE 0 END) as "val_TY_7"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore8::numeric, 2) ELSE 0 END) as "val_TY_8"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore9::numeric, 2) ELSE 0 END) as "val_TY_9"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore10::numeric, 2) ELSE 0 END) as "val_TY_10"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore11::numeric, 2) ELSE 0 END) as "val_TY_11"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore12::numeric, 2) ELSE 0 END) as "val_TY_12"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore1::numeric, 2) ELSE 0 END) as "val_PY_1"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore2::numeric, 2) ELSE 0 END) as "val_PY_2"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore3::numeric, 2) ELSE 0 END) as "val_PY_3"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore4::numeric, 2) ELSE 0 END) as "val_PY_4"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore5::numeric, 2) ELSE 0 END) as "val_PY_5"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore6::numeric, 2) ELSE 0 END) as "val_PY_6"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore7::numeric, 2) ELSE 0 END) as "val_PY_7"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore8::numeric, 2) ELSE 0 END) as "val_PY_8"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore9::numeric, 2) ELSE 0 END) as "val_PY_9"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore10::numeric, 2) ELSE 0 END) as "val_PY_10"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore11::numeric, 2) ELSE 0 END) as "val_PY_11"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore12::numeric, 2) ELSE 0 END) as "val_PY_12"')               
                  )
                  ->where('agente', $agente)->where(DB::raw('LENGTH(agente)'), strlen($agente))
                  ->whereIn('esercizio', [$thisYear, $prevYear])
                  ->where('codicecf', "!=", 'CTOT')
                  ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fatZone = $fatZone->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {
        if ($req->input('optTipoProd') == 'SPINOFF') {
          $fatZone = $fatZone->where('gruppo', 'LIKE', 'A14%');
        } else {
          $fatZone = $fatZone->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fatZone = $fatZone->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fatZone = $fatZone->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      $fatZone = $fatZone->groupBy(['codicecf'])
                  ->with([ 
                    'client' => function($query){
                      $query->select('codice', 'descrizion', 'settore', 'zona')
                      ->with(['detZona', 'detSect']);
                    }
                    ])
                  ->get();
      $fatZone = $fatZone->groupBy('client.zona');
      // dd($fatTot); , 'client.settore'
      
      $fatTot = StatFatt::select('codicecf',
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore1::numeric, 2) ELSE 0 END) as "val_TY_1"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore2::numeric, 2) ELSE 0 END) as "val_TY_2"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore3::numeric, 2) ELSE 0 END) as "val_TY_3"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore4::numeric, 2) ELSE 0 END) as "val_TY_4"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore5::numeric, 2) ELSE 0 END) as "val_TY_5"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore6::numeric, 2) ELSE 0 END) as "val_TY_6"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore7::numeric, 2) ELSE 0 END) as "val_TY_7"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore8::numeric, 2) ELSE 0 END) as "val_TY_8"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore9::numeric, 2) ELSE 0 END) as "val_TY_9"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore10::numeric, 2) ELSE 0 END) as "val_TY_10"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore11::numeric, 2) ELSE 0 END) as "val_TY_11"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN ROUND(valore12::numeric, 2) ELSE 0 END) as "val_TY_12"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore1::numeric, 2) ELSE 0 END) as "val_PY_1"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore2::numeric, 2) ELSE 0 END) as "val_PY_2"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore3::numeric, 2) ELSE 0 END) as "val_PY_3"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore4::numeric, 2) ELSE 0 END) as "val_PY_4"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore5::numeric, 2) ELSE 0 END) as "val_PY_5"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore6::numeric, 2) ELSE 0 END) as "val_PY_6"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore7::numeric, 2) ELSE 0 END) as "val_PY_7"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore8::numeric, 2) ELSE 0 END) as "val_PY_8"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore9::numeric, 2) ELSE 0 END) as "val_PY_9"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore10::numeric, 2) ELSE 0 END) as "val_PY_10"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore11::numeric, 2) ELSE 0 END) as "val_PY_11"'),
                  DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN ROUND(valore12::numeric, 2) ELSE 0 END) as "val_PY_12"')               
                  )
                  ->where('agente', $agente)->where(DB::raw('LENGTH(agente)'), strlen($agente))
                  ->whereIn('esercizio', [$thisYear, $prevYear])
                  ->where('codicecf', 'CTOT')
                  ->where('tipologia', 'FATTURATO');
      if($req->input('gruppo')) {
        $fatTot = $fatTot->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoProd'))) {
        if ($req->input('optTipoProd') == 'SPINOFF') {
          $fatTot = $fatTot->where('gruppo', 'LIKE', 'A14%');
        } else {  
          $fatTot = $fatTot->where('prodotto', $req->input('optTipoProd'));
        }
        if ($req->input('optTipoProd') == 'KRONA') {
          $fatTot = $fatTot->where('gruppo', 'NOT LIKE', 'A14%');
        }
      } else {
        $fatTot = $fatTot->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET']);
      }          
      $fatTot = $fatTot->groupBy(['codicecf'])->get();

      $gruppi = GrpProd::where('codice', 'NOT LIKE', '1%')
                ->where('codice', 'NOT LIKE', 'DIC%')
                ->where('codice', 'NOT LIKE', '0%')
                ->where('codice', 'NOT LIKE', '2%')
                ->orderBy('codice')
                ->get();

      return view('stFatt.idxZone', [
        'agents' => $agents,
        'agente' => $agente,
        'fatZone' => $fatZone,
        'fatTot' => $fatTot->first(),
        'thisYear' => $thisYear,
        'prevYear' => $prevYear,
        'gruppi' => $gruppi,
        'grpSelected' => $req->input('gruppo'),
        'descrAg' => $descrAg,
      ]);
    }



    //Costruisce Collection JSON per Grafico.
    protected function makeFatTgtJson($fat, $fatPY, $target, $perc_mese, $FTmese){
      $mese=12;
      $collect = collect([]);
      $fatM = 0;
      $fatPY_M = 0;
      $tgtM = 0;
      for($i=1; $i<=$mese; $i++){
        $valMese = 'valore' . $i;
        $fatM += round($fat->isEmpty() ? 0 : $fat->first()->$valMese, 0);
        $fatPY_M += round($fatPY->isEmpty() ? 0 : $fatPY->first()->$valMese, 0);
        $tgtM += round($target->isEmpty() ? 0 : $target->sum('targetko')*($perc_mese->where('mese',$i)->first()->perc/100), 0);
        $dt = Carbon::createFromDate(null, $i, 1);
        $data = [
          'm' => $dt->year.'-'.$dt->month,
          'a' => ($FTmese>=$i) ? $fatM : 0 ,
          'b' => $fatPY_M,
          'c' => $tgtM,
        ];
        $collect->push($data);
      }
      // dd($collect);
      return $collect->toJSON();
    }

}


/* $fatDet = StatFatt::select('agente', 'tipologia', 'gruppo',
                                  DB::raw('MAX(prodotto) as prodotto'),
                                  DB::raw('MAX(LEFT(gruppo,1)) as grp'),
                                  DB::raw('SUM(valore1) as valore1'),
                                  DB::raw('SUM(valore2) as valore2'),
                                  DB::raw('SUM(valore3) as valore3'),
                                  DB::raw('SUM(valore4) as valore4'),
                                  DB::raw('SUM(valore5) as valore5'),
                                  DB::raw('SUM(valore6) as valore6'),
                                  DB::raw('SUM(valore7) as valore7'),
                                  DB::raw('SUM(valore8) as valore8'),
                                  DB::raw('SUM(valore9) as valore9'),
                                  DB::raw('SUM(valore10) as valore10'),
                                  DB::raw('SUM(valore11) as valore11'),
                                  DB::raw('SUM(valore12) as valore12')
                                )
                          ->where('codicecf', 'CTOT')
                          ->where('agente', $agente)
                          ->where('esercizio', $thisYear);
      if($req->input('gruppo')) {
        $fatDet = $fatDet->whereIn('gruppo', $req->input('gruppo'));
      }
      if(!empty($req->input('optTipoDoc'))) {
        $fatDet = $fatDet->where('prodotto', $req->input('optTipoDoc'));
      } else {
        $fatDet = $fatDet->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA']);
      }                   
      $fatDet = $fatDet->where('tipologia', 'FATTURATO')
                          ->groupBy(['agente', 'tipologia', 'gruppo'])
                          ->with([
                            'agent' => function($query){
                              $query->select('codice', 'descrizion');
                            }, 'grpProd' => function($query){
                              $query->select('codice', 'descrizion');
                            }
                            ])
                          ->get(); */
/* $target = StatFatt::where('codicecf', 'CTOT')
                          ->where('agente', $agente)
                          ->where('esercizio', '2017')
                          ->where('tipologia', 'TARGET')
                          ->groupBy(['agente', 'tipologia', 'gruppo'])
                          ->with([
                            'agent' => function($query){
                              $query->select('codice', 'descrizion');
                            }, 'grpProd' => function($query){
                              $query->select('codice', 'descrizion');
                            }
                            ])
                          ->get(); */