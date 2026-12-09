<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use knet\Helpers\RedisUser;
use Illuminate\Support\Facades\DB;

use knet\ArcaModels\Client;
use knet\ArcaModels\Agent;
use knet\ArcaModels\ScadCli;
use knet\Helpers\AgentFltUtils;
use knet\Helpers\PdfReport;

class SchedaScadController extends Controller
{
    public function __construct(){
      $this->middleware('auth');
    }

    public function downloadProvPDF(Request $req, $codAg, $year){
      //Let's Set the Date
      $thisYear = Carbon::now()->year;
      $startDate = Carbon::createFromDate($year, 1, 1);
      if($year==$thisYear){
        $endDateFT = new Carbon('last day of last month');
      } else {
        $endDateFT = Carbon::createFromDate($year, 12, 31);
      }
      $endDateScad = new Carbon('last day of last month');

      $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();

      $provv_TY = ScadCli::select('id', 'id_doc', 'numfatt', 
                'datafatt', 'datascad', 'codcf', 'tipomod', 
                'tipo', 'insoluto', 'u_insoluto', 'pagato', 
                'impeffval', 'importopag', 'idragg', 'tipoacc',
                'impprovlit', 'impprovliq', 'liquidate', DB::raw('extract(month from datafatt) as "Mese"')
              )
              ->whereBetween('datafatt', array($startDate, $endDateFT))
              ->where(function ($q) use ($startDate, $endDateScad) {
                $q->whereBetween('datapag', array($startDate, $endDateScad))
                ->orWhere(function ($query) use ($startDate, $endDateScad) {
                  $query->whereBetween('datascad', array($startDate, $endDateScad))->where('pagato', false);
                });
              })
              ->where('codag', $codAg)->where(DB::raw('LENGTH(codag)'), strlen($codAg))
              ->where('tipomod', '!=', 'PP')
              ->whereIn('tipoacc', ['F', ''])
              ->with(array('client' => function($query) {
                $query->select('codice', 'descrizion')
                ->withoutGlobalScope('agent')
                ->withoutGlobalScope('superAgent')
                ->withoutGlobalScope('client');
              }))
              ->orderBy('datafatt', 'asc')->orderBy('datascad', 'asc')->orderBy('id', 'desc')
              ->get();
      $provv_TY = $provv_TY->groupBy('Mese');
      // dd($provv_TY);
              // ->whereRaw("`pagato` = 1")
              // ->where('datapag', '<=', $endDate)

      $title = "Scheda Provvigioni Agente - ".(string)$year;
      $subTitle = $agente->descrizion;
      $view = '_exports.pdf.schedaProvPdf';
      $data = [
          'agente' => $agente,
          'descrAg' => $subTitle,
          'thisYear' => $thisYear,
          'provv_TY' => $provv_TY,
          'ditta' => RedisUser::get('ditta_DB'),
          'provvPP_TY' => null
      ];
      $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

      return $pdf->stream($title.'-'.$subTitle.'.pdf');
    }

    public function downloadProvPP_PDF(Request $req, $codAg, $year)
    {
      //Let's Set the Date
      $thisYear = Carbon::now()->year;
      $startDate = Carbon::createFromDate($year, 1, 1);
      if ($year == $thisYear) {
        $endDateFT = new Carbon('last day of last month');
      } else {
        $endDateFT = Carbon::createFromDate($year, 12, 31);
      }
      $endDateScad = new Carbon('last day of last month');

      $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();

      if($year<2021){
        $provv_TY = DB::connection(\knet\Support\DittaConnection::forUser())->table('doctes')
          ->leftjoin('docrig', 'docrig.id_testa', '=', 'doctes.id')
          ->leftJoin('anagrafe', 'anagrafe.codice', '=', 'doctes.codicecf')
          ->selectRaw('doctes.id as id')
          ->selectRaw('MAX(doctes.id) as id_doc')
          ->selectRaw('MAX(doctes.numerodoc) as numfatt')
          ->selectRaw('to_char(doctes.datadoc, \'DD-MM-YYYY\') as datafatt')
          ->selectRaw('to_char(doctes.datadoc, \'DD-MM-YYYY\') as datascad')
          ->selectRaw('MAX(doctes.codicecf) as codcf')
          ->selectRaw('MAX(anagrafe.descrizion) as ragione_sociale')
          ->selectRaw('MIN(doctes.tipodoc) as tipomod')
          ->selectRaw('MIN(0) as insoluto')
          ->selectRaw('MIN(0) as u_insoluto')
          ->selectRaw('MIN(1) as pagato')
          ->selectRaw('SUM(docrig.prezzotot) as impeffval')
          // MySQL castava implicitamente '' → 0: su PG serve un cast esplicito (e '' non è un numeric valido)
          ->selectRaw('SUM(ROUND(((docrig.prezzotot*(NULLIF(TRIM(docrig.provv), \'\')::numeric))/100)::numeric, 2)) as impprovlit')
          ->selectRaw('MAX(CASE WHEN doctes.numrighepr = 0 THEN 1 ELSE 0 END) as liquidate')
          ->selectRaw('MAX(extract(month from doctes.datadoc)) as "Mese"')
          ->whereBetween('doctes.datadoc', array($startDate, $endDateFT))
          ->whereRaw('doctes.tipodoc = \'PP\'')
          ->whereRaw('doctes.agente = ?', [$codAg])
          ->whereRaw('LENGTH(doctes.agente) = ?', [strlen($codAg)])
          ->groupBy('doctes.id')
          ->orderBy('id', 'asc')
          ->get();
        $provv_TY = $provv_TY->groupBy('Mese');
        // dd($provv_TY);
      } else {
        $provv_TY = ScadCli::select(
          'id',
          'id_doc',
          'numfatt',
          'datafatt',
          'datascad',
          'codcf',
          'tipomod',
          'tipo',
          'insoluto',
          'u_insoluto',
          'pagato',
          'impeffval',
          'importopag',
          'idragg',
          'tipoacc',
          'impprovlit',
          'impprovliq',
          'liquidate',
          DB::raw('extract(month from datafatt) as "Mese"')
        )
          ->whereBetween('datafatt', array($startDate, $endDateFT))
          ->where(function ($q) use ($startDate, $endDateScad) {
            $q->whereBetween('datapag', array($startDate, $endDateScad))
              ->orWhere(function ($query) use ($startDate, $endDateScad) {
                $query->whereBetween('datascad', array($startDate, $endDateScad))->where('pagato', false);
              });
          })
          ->where('codag', $codAg)->where(DB::raw('LENGTH(codag)'), strlen($codAg))
          ->where('tipomod', 'PP')
          ->whereIn('tipoacc', ['F', ''])
          ->with(array('client' => function ($query) {
            $query->select('codice', 'descrizion')
            ->withoutGlobalScope('agent')
              ->withoutGlobalScope('superAgent')
              ->withoutGlobalScope('client');
          }))
          ->orderBy('datafatt', 'asc')->orderBy('datascad', 'asc')->orderBy('id', 'desc')
          ->get();
        $provv_TY = $provv_TY->groupBy('Mese');
      }
      // dd($provv_TY);
      // ->whereRaw("`pagato` = 1")
      // ->where('datapag', '<=', $endDate)

      $title = "Scheda Provvigioni Supplementari Agente - " . (string) $year;
      $subTitle = $agente->descrizion;
      $view = '_exports.pdf.schedaProvPdf';
      if ($year < 2021) {
        $data = [
          'agente' => $agente,
          'descrAg' => $subTitle,
          'thisYear' => $thisYear,
          'provvPP_TY' => $provv_TY,
          'ditta' => RedisUser::get('ditta_DB'),
          'provv_TY' => null
        ];
      } else {
        $data = [
          'agente' => $agente,
          'descrAg' => $subTitle,
          'thisYear' => $thisYear,
          'provvPP_TY' => null,
          'ditta' => RedisUser::get('ditta_DB'),
          'provv_TY' => $provv_TY
        ];
      }
      $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

      return $pdf->stream($title . '-' . $subTitle . '.pdf');
    }

    public function downloadScadPDF(Request $req, $codAg=null){
      $thisYear = Carbon::now()->year;
      if($codAg){
        $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();
      }
      $agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', Carbon::now())->orderBy('codice')->get();
      $fltAgents = $agents->pluck('codice')->toArray(); //$agents->pluck('codice')->toArray();
      $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);

      $startDate = Carbon::createFromDate($thisYear, 1, 1);
      $endDate = Carbon::now();

      $scads_TY = ScadCli::select('id', 'id_doc', 'numfatt', 
                'datafatt', 'datascad', 'codcf', 'tipomod', 
                'tipo', 'insoluto', 'u_insoluto', 'pagato', 
                'impeffval', 'importopag', 'idragg', 'tipoacc',
                'impprovlit', 'impprovliq', 'liquidate', DB::raw('extract(month from datascad) as "Mese"')
              )
              ->whereBetween('datascad', array($startDate, $endDate));
    // if($codAg){
    //   $scads_TY->where('codag', $codAg)->where(DB::raw('LENGTH(codag)'), strlen($codAg));
    // }
      if ($fltAgents) {
        $scads_TY->whereIn('codag', $fltAgents);
      }
      $scads_TY = $scads_TY->whereIn('tipoacc', ['F', ''])
              ->whereRaw("pagato = false")
              ->with(array('client' => function($query) {
                $query->select('codice', 'descrizion')
                ->withoutGlobalScope('agent')
                ->withoutGlobalScope('superAgent')
                ->withoutGlobalScope('client');
              }, 'agent', 'storia'))
              ->orderBy('datascad', 'asc')->orderBy('id', 'desc')
              ->get();
      $scads_TY = $scads_TY->groupBy('Mese');
      // dd($provv_TY);
      
      //ANNO PRECEDENTE
      $startDate = Carbon::createFromDate($thisYear-1, 1, 1);
      $endDate = Carbon::createFromDate($thisYear-1, 12, 31);

      $scads_PY = ScadCli::select('id', 'id_doc', 'numfatt', 
                'datafatt', 'datascad', 'codcf', 'tipomod', 
                'tipo', 'insoluto', 'u_insoluto', 'pagato', 
                'impeffval', 'importopag', 'idragg', 'tipoacc',
                'impprovlit', 'impprovliq', 'liquidate', DB::raw('extract(month from datascad) as "Mese"')
              )
              ->whereBetween('datascad', array($startDate, $endDate));
      if($codAg){
        $scads_PY->where('codag', $codAg)->where(DB::raw('LENGTH(codag)'), strlen($codAg));
      }
      $scads_PY = $scads_PY->whereIn('tipoacc', ['F', ''])
              ->whereRaw("pagato = false")
              ->with(array('client' => function($query) {
                $query->select('codice', 'descrizion')
                ->withoutGlobalScope('agent')
                ->withoutGlobalScope('superAgent')
                ->withoutGlobalScope('client');
              }, 'agent', 'storia'))
              ->orderBy('datascad', 'asc')->orderBy('id', 'desc')
              ->get();
      $scads_PY = $scads_PY->groupBy('Mese');

      $title = "Scheda Scadenze";
      if($codAg){
        $subTitle = $agente->descrizion;
      } else {
        $subTitle = "Generale";
      }
      $view = '_exports.pdf.schedaScadPdf';
      $data = [
          'descrAg' => $subTitle,
          'thisYear' => $thisYear,
          'scads_TY' => $scads_TY,
          'scads_PY' => $scads_PY
      ];
      $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

      return $pdf->stream($title.'-'.$subTitle.'.pdf');
    }
}
