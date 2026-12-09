<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

use knet\ArcaModels\StatFatt;
use knet\ArcaModels\Client;
use knet\ArcaModels\Agent;
use knet\Helpers\AgentFltUtils;
use knet\Helpers\PdfReport;

class SchedaFattController extends Controller
{
    public function __construct(){
      $this->middleware('auth');
    }

    public function downloadPDF(Request $req, $codAg=null){
        // $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();
        $codAg = ($req->input('fltAgents')) ? $req->input('fltAgents') : ($codAg ? array_wrap($codAg) : $codAg);
        $codAg = AgentFltUtils::checkSpecialRules($codAg);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereIn('codice', $codAg)->orderBy('codice')->get();
        $thisYear = (string)(Carbon::now()->year);
        $prevYear = (string)((Carbon::now()->year)-1);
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
                            ->where('codicecf', 'CTOT')
                            ->whereIn('agente', $codAg)
                            ->where('esercizio', $thisYear)
                            ->where('tipologia', 'FATTURATO')
                            ->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET'])
                            ->groupBy(['tipologia'])
                            ->get();
        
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
                            ->where('codicecf', 'CTOT')
                            ->whereIn('agente', $codAg)
                            ->where('esercizio', $prevYear)
                            ->where('tipologia', 'FATTURATO')
                            ->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET'])
                            ->groupBy(['tipologia'])
                            ->get();
        $prevMonth = (Carbon::now()->month);
        $valMese = 'valore' . $prevMonth;
        if(!empty($fat_TY->first())){
            $prevMonth = ($fat_TY->first()->$valMese == 0) ? $prevMonth-1 : $prevMonth;
        }

        //FATTURATO PER ZONA 
        // (Sub-Legenda KR = KRONA, KO = KOBLENZ, KU = KUBICA, AT = ATOMIKA, PL = PLANET)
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', "!=", 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET'])
                    ->groupBy(['codicecf'])
                    ->with([ 
                        'client' => function($query){
                            $query->select('codice', 'descrizion', 'settore', 'zona')
                            ->withoutGlobalScope('agent')
                            ->withoutGlobalScope('superAgent')
                            ->withoutGlobalScope('client')
                            ->with(['detZona', 'detSect']);
                            }
                        ])
                    ->get();
        $fatZone = $fatZone->groupBy('client.zona');
        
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KRONA', 'KOBLENZ', 'KUBIKA', 'PLANET'])
                    ->groupBy(['codicecf'])->get();

        $title = "Scheda Fatturato Agente";
        $subTitle = 'Totale';
        $view = '_exports.pdf.schedaFatPdf';
        $data = [
            'agentList' => $agentList,
            'fat_TY' => $fat_TY,
            'fat_PY' => $fat_PY,
            'fatZone' => $fatZone,
            'fatTot' => $fatTot->first(),
            'prevMonth' => $prevMonth,
            'descrAg' => $subTitle,
            'thisYear' => $thisYear,
            'prevYear' => $prevYear
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title.'-'.$subTitle.'.pdf');
    }

    public function downloadZonePDF(Request $req, $codAg=null){
        // $agente = Agent::select('codice', 'descrizion', 'u_dataini')->where('codice', $codAg)->where(DB::raw('LENGTH(codice)'), strlen($codAg))->orderBy('codice')->first();
        $codAg = ($req->input('fltAgents')) ? $req->input('fltAgents') : ($codAg ? array_wrap($codAg) : $codAg);
        $codAg = AgentFltUtils::checkSpecialRules($codAg);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereIn('codice', $codAg)->orderBy('codice')->get();
        $thisYear = (string)(Carbon::now()->year);
        $prevYear = (string)((Carbon::now()->year)-1);

        
        //FATTURATO PER ZONA 
        // (Sub-Legenda KR = KRONA, KO = KOBLENZ, KU = KUBICA, AT = ATOMIKA, PL = PLANET)
        $fatZone_KR = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', "!=", 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KRONA'])
                    ->groupBy(['codicecf'])
                    ->with([ 
                        'client' => function($query){
                            $query->select('codice', 'descrizion', 'settore', 'zona')
                            ->withoutGlobalScope('agent')
                            ->withoutGlobalScope('superAgent')
                            ->withoutGlobalScope('client')
                            ->with(['detZona', 'detSect']);
                            }
                        ])
                    ->get();
        $fatZone_KR = $fatZone_KR->groupBy('client.zona');
        
        $fatTot_KR = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KRONA'])
                    ->groupBy(['codicecf'])->get();
        
        //KOBLENZ
        $fatZone_KO = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', "!=", 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KOBLENZ'])
                    ->groupBy(['codicecf'])
                    ->with([ 
                        'client' => function($query){
                            $query->select('codice', 'descrizion', 'settore', 'zona')
                            ->withoutGlobalScope('agent')
                            ->withoutGlobalScope('superAgent')
                            ->withoutGlobalScope('client')
                            ->with(['detZona', 'detSect']);
                            }
                        ])
                    ->get();
        $fatZone_KO = $fatZone_KO->groupBy('client.zona');
        
        $fatTot_KO = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KOBLENZ'])
                    ->groupBy(['codicecf'])->get();
        
        //KUBICA
        $fatZone_KU = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', "!=", 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KUBIKA'])
                    ->groupBy(['codicecf'])
                    ->with([ 
                        'client' => function($query){
                            $query->select('codice', 'descrizion', 'settore', 'zona')
                            ->withoutGlobalScope('agent')
                            ->withoutGlobalScope('superAgent')
                            ->withoutGlobalScope('client')
                            ->with(['detZona', 'detSect']);
                            }
                        ])
                    ->get();
        $fatZone_KU = $fatZone_KU->groupBy('client.zona');
        
        $fatTot_KU = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['KUBIKA'])
                    ->groupBy(['codicecf'])->get();

        // PLANET        
        $fatZone_PL = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', "!=", 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['PLANET'])
                    ->groupBy(['codicecf'])
                    ->with([ 
                        'client' => function($query){
                            $query->select('codice', 'descrizion', 'settore', 'zona')
                            ->withoutGlobalScope('agent')
                            ->withoutGlobalScope('superAgent')
                            ->withoutGlobalScope('client')
                            ->with(['detZona', 'detSect']);
                            }
                        ])
                    ->get();
        $fatZone_PL = $fatZone_PL->groupBy('client.zona');
        
        $fatTot_PL = StatFatt::select('codicecf',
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
                    ->whereIn('agente', $codAg)
                    ->whereIn('esercizio', [$thisYear, $prevYear])
                    ->where('codicecf', 'CTOT')
                    ->where('tipologia', 'FATTURATO')
                    ->whereIn('prodotto', ['PLANET'])
                    ->groupBy(['codicecf'])->get();

        $title = "Scheda Fatturato Agente";
        $subTitle = 'ZONE';
        $view = '_exports.pdf.schedaFatZonePdf';
        $data = [
            'agentList' => $agentList,
            'fatZone_KR' => $fatZone_KR,
            'fatTot_KR' => $fatTot_KR->first(),
            'fatZone_KO' => $fatZone_KO,
            'fatTot_KO' => $fatTot_KO->first(),
            'fatZone_KU' => $fatZone_KU,
            'fatTot_KU' => $fatTot_KU->first(),
            'fatZone_PL' => $fatZone_PL,
            'fatTot_PL' => $fatTot_PL->first(),
            'descrAg' => $subTitle,
            'thisYear' => $thisYear,
            'prevYear' => $prevYear
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title.'-'.$subTitle.'.pdf');
    }
}
