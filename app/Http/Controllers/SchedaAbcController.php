<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

use knet\ArcaModels\StatABC;
use knet\ArcaModels\Client;
use knet\ArcaModels\Agent;

use knet\Helpers\PdfReport;

class SchedaAbcController extends Controller
{
    public function __construct(){
      $this->middleware('auth');
    }

    public function downloadPDF(Request $req, $codAg){
        $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();
        
        $thisYear =  Carbon::now()->year;
        $prevYear = $thisYear-1;
        $thisMonth = Carbon::now()->month;
        // (Legenda PY -> Previous Year ; TY -> This Year)
        $AbcProds = StatABC::select('articolo', 'codag',
                        DB::raw('MAX(prodotto) as prodotto'),
                        DB::raw('MAX(gruppo) as gruppo'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta ELSE 0 END) as "qta_TY"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta ELSE 0 END) as "qta_PY"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta1 ELSE 0 END) as "qta_TY_1"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta2 ELSE 0 END) as "qta_TY_2"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta3 ELSE 0 END) as "qta_TY_3"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta4 ELSE 0 END) as "qta_TY_4"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta5 ELSE 0 END) as "qta_TY_5"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta6 ELSE 0 END) as "qta_TY_6"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta7 ELSE 0 END) as "qta_TY_7"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta8 ELSE 0 END) as "qta_TY_8"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta9 ELSE 0 END) as "qta_TY_9"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta10 ELSE 0 END) as "qta_TY_10"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta11 ELSE 0 END) as "qta_TY_11"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$thisYear.'\' THEN qta12 ELSE 0 END) as "qta_TY_12"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta1 ELSE 0 END) as "qta_PY_1"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta2 ELSE 0 END) as "qta_PY_2"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta3 ELSE 0 END) as "qta_PY_3"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta4 ELSE 0 END) as "qta_PY_4"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta5 ELSE 0 END) as "qta_PY_5"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta6 ELSE 0 END) as "qta_PY_6"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta7 ELSE 0 END) as "qta_PY_7"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta8 ELSE 0 END) as "qta_PY_8"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta9 ELSE 0 END) as "qta_PY_9"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta10 ELSE 0 END) as "qta_PY_10"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta11 ELSE 0 END) as "qta_PY_11"'),
                        DB::raw('SUM(CASE WHEN esercizio=\''.$prevYear.'\' THEN qta12 ELSE 0 END) as "qta_PY_12"')
                        )
                        ->where('codag', $codAg)
                        ->where('isomaggio', false)
                        ->whereIn('esercizio', [''.$thisYear.'', ''.$prevYear.'']);

        $AbcProds = $AbcProds->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBICA', 'PLANET']);

        $AbcProds = $AbcProds->groupBy(['articolo', 'codag'])
                    ->with([
                    'agent' => function($query){
                        $query->select('codice', 'descrizion');
                    }, 
                    'grpProd' => function($query){
                        $query->select('codice', 'descrizion');
                    }, 
                    'product' => function($query){
                        $query->select('codice', 'descrizion', 'unmisura');
                    }
                    ])
                    ->orderBy('qta_TY', 'DESC')
                    ->get();

        $title = "Scheda Abc Articolo Agente";
        $subTitle = ($agente) ? $agente->descrizion : "NONE";
        $view = '_exports.pdf.schedaAbcPdf';
        $data = [
            'agente' => $agente,
            'AbcProds' => $AbcProds,
            'thisYear' => $thisYear,
            'prevYear' => $prevYear,
            'thisMonth' => $thisMonth,
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title.'-'.$subTitle.'.pdf');
    }

}
