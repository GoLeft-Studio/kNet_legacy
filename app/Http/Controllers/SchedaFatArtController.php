<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use knet\Helpers\RedisUser;
use knet\ArcaModels\Client;
use knet\ArcaModels\Agent;
use knet\ArcaModels\Product;
use knet\Exports\StatFatArtExport;
use knet\Exports\StatFatArtListCliExport;
use knet\Helpers\AgentFltUtils;
use knet\Helpers\PdfReport;
use Maatwebsite\Excel\Facades\Excel;

class SchedaFatArtController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function downloadPDF(Request $req, $codicecf = null)
    {
        $codCli = ($req->input('codicecf')) ? $req->input('codicecf') : $codicecf;
        $customer = Client::with(['agent', 'detNation', 'detZona', 'detSect', 'clasCli', 'detPag', 'detStato'])->findOrFail($codCli);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        // $settori = ($req->input('settori')) ? $req->input('settori') : null;
        $yearBack = ($req->input('yearback')) ? $req->input('yearback') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : null;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);

        $querySelect_qta = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.qta_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.qta_tot';
        $querySelect_qtaN = ($isPariPeriodo ? $querySelect_qta : 'u_statfatt_art.qta_tot');
        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->leftjoin('magart', 'magart.codice', '=', 'u_statfatt_art.codicearti')
            ->leftJoin('maggrp', 'maggrp.codice', '=', 'u_statfatt_art.gruppo')
            ->leftjoin('maggrp as macrogrp', function ($join) {
                $join->on('macrogrp.codice', '=', 'u_statfatt_art.macrogrp')
                    ->whereRaw('LENGTH(macrogrp.codice) = ?', [3]);
            })
            ->select('u_statfatt_art.codicearti')
            ->selectRaw('MAX(magart.descrizion) as "descrArt"')
            ->selectRaw('MAX(u_statfatt_art.macrogrp) as macrogrp')
            ->selectRaw('MAX(macrogrp.descrizion) as "descrMacrogrp"')
            ->selectRaw('MAX(u_statfatt_art.gruppo) as "codGruppo"')
            ->selectRaw('MAX(maggrp.descrizion) as "descrGruppo"')
            ->selectRaw('MAX(u_statfatt_art.prodotto) as "tipoProd"')
            ->selectRaw('MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN '.$querySelect_qta.' ELSE 0 END) as "qtaN"', [$thisYear])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fat. ')/('.$querySelect_qta.') ELSE 0 END, 0)) as "pmN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN1"', [$thisYear - 1])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);

        switch ($yearBack) {
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN4"', [$thisYear - 4]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN4"', [$thisYear - 4]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        $fatList->whereRaw('u_statfatt_art.codicecf = ?', [$codCli]);
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if(RedisUser::get('ditta_DB')=='kNet_es' && RedisUser::get('codag')=='A6'){
            $fatList->where('u_statfatt_art.gruppo', 'like', 'A%');
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicearti');
        if($limitVal!=null) { $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]); }
        $fatList->orderBy('codGruppo')->orderBy('codicearti');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        $title = "Scheda Confronto Anni";
        $subTitle = ($customer) ? $customer->descrizion : "NONE";
        $view = '_exports.pdf.schedaFatArtPdf';
        $data = [
            'customer' => $customer,
            'fatList' => $fatList,
            'thisYear' => $thisYear,
            'yearback' => $yearBack,
            'mese' => $meseRif,
            'onlyMese' => $onlyMese,
            'pariperiodo' => $isPariPeriodo
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title . '-' . $subTitle . '.pdf');
    }

    public function downloadXLS(Request $req, $codicecf = null)
    {
        $codCli = ($req->input('codicecf')) ? $req->input('codicecf') : $codicecf;
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $yearBack = ($req->input('yearback')) ? $req->input('yearback') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : null;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);

        $querySelect_qta = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.qta_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.qta_tot';
        $querySelect_qtaN = ($isPariPeriodo ? $querySelect_qta : 'u_statfatt_art.qta_tot');
        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->leftjoin('magart', 'magart.codice', '=', 'u_statfatt_art.codicearti')
            ->leftJoin('maggrp', 'maggrp.codice', '=', 'u_statfatt_art.gruppo')
            ->leftjoin('maggrp as macrogrp', function ($join) {
                $join->on('macrogrp.codice', '=', 'u_statfatt_art.macrogrp')
                    ->whereRaw('LENGTH(macrogrp.codice) = ?', [3]);
            })
            ->select('u_statfatt_art.codicearti')
            ->selectRaw('MAX(magart.descrizion) as "descrArt"')
            ->selectRaw('MAX(u_statfatt_art.macrogrp) as macrogrp')
            ->selectRaw('MAX(macrogrp.descrizion) as "descrMacrogrp"')
            ->selectRaw('MAX(u_statfatt_art.gruppo) as "codGruppo"')
            ->selectRaw('MAX(maggrp.descrizion) as "descrGruppo"')
            ->selectRaw('MAX(u_statfatt_art.prodotto) as "tipoProd"')
            ->selectRaw('MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qta . ' ELSE 0 END) as "qtaN"', [$thisYear])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fat . ')/(' . $querySelect_qta . ') ELSE 0 END, 0)) as "pmN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN1"', [$thisYear - 1])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN4"', [$thisYear - 4]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN4"', [$thisYear - 4]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        $fatList->whereRaw('u_statfatt_art.codicecf = ?', [$codCli]);
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicearti');
        if ($limitVal != null) {
            $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        }
        $fatList->orderBy('codGruppo')->orderBy('codicearti');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        return Excel::download(new StatFatArtExport($fatList, $thisYear, $yearBack), 'ConfrontoAnni_'.$codCli.'.xlsx');
    }

    public function downloadPDFTot(Request $req, $codAg = null)
    {

        $thisYear = Carbon::now()->year;
        $prevYear = $thisYear - 1;
        $dataFineAgente = Carbon::createFromDate( $prevYear, 1, 1);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orderBy('codice')->get();
        $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearBack')) ? $req->input('yearBack') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : null;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);

        $querySelect_qta = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.qta_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.qta_tot';
        $querySelect_qtaN = ($isPariPeriodo ? $querySelect_qta : 'u_statfatt_art.qta_tot');
        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
            ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
            ->leftjoin('magart', 'magart.codice', '=', 'u_statfatt_art.codicearti')
            ->leftJoin('maggrp', 'maggrp.codice', '=', 'u_statfatt_art.gruppo')
            ->leftjoin('maggrp as macrogrp', function ($join) {
                $join->on('macrogrp.codice', '=', 'u_statfatt_art.macrogrp')
                    ->whereRaw('LENGTH(macrogrp.codice) = ?', [3]);
            })
            ->select('u_statfatt_art.codicearti')
            ->selectRaw('MAX(magart.descrizion) as "descrArt"')
            ->selectRaw('MAX(u_statfatt_art.macrogrp) as macrogrp')
            ->selectRaw('MAX(macrogrp.descrizion) as "descrMacrogrp"')
            ->selectRaw('MAX(u_statfatt_art.gruppo) as "codGruppo"')
            ->selectRaw('MAX(maggrp.descrizion) as "descrGruppo"')
            ->selectRaw('MAX(u_statfatt_art.prodotto) as "tipoProd"')
            ->selectRaw('MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qta . ' ELSE 0 END) as "qtaN"', [$thisYear])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fat . ')/(' . $querySelect_qta . ') ELSE 0 END, 0)) as "pmN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN1"', [$thisYear - 1])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN4"', [$thisYear - 4]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN4"', [$thisYear - 4]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        $fatList->whereIn('anagrafe.agente', $fltAgents);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicearti');
        if ($limitVal != null) {
            $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        }
        $fatList->orderBy('codGruppo')->orderBy('codicearti');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        $title = "Scheda Confronto Anni";
        $subTitle = "NONE";
        $view = '_exports.pdf.schedaFatArtPdf';
        $data = [
            'customer' => null,
            'fatList' => $fatList,
            'thisYear' => $thisYear,
            'yearback' => $yearBack,
            'mese' => $meseRif,
            'onlyMese' => $onlyMese,
            'pariperiodo' => $isPariPeriodo
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title . '-' . $subTitle . '.pdf');
    }

    public function downloadPDFTotByCustomer(Request $req, $codAg = null)
    {
        $thisYear = Carbon::now()->year;
        $prevYear = $thisYear - 1;
        $dataFineAgente = Carbon::createFromDate( $prevYear, 1, 1);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orderBy('codice')->get();
        $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearBack')) ? $req->input('yearBack') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : null;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);

        $querySelect_qta = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.qta_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.qta_tot';
        $querySelect_qtaN = ($isPariPeriodo ? $querySelect_qta : 'u_statfatt_art.qta_tot');
        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
        ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
        ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
        ->leftjoin('magart', 'magart.codice', '=', 'u_statfatt_art.codicearti')
        ->leftJoin('maggrp', 'maggrp.codice', '=', 'u_statfatt_art.gruppo')
        ->leftjoin('maggrp as macrogrp', function ($join) {
            $join->on('macrogrp.codice', '=', 'u_statfatt_art.macrogrp')
            ->whereRaw('LENGTH(macrogrp.codice) = ?', [3]);
        })
            ->select('u_statfatt_art.codicearti', 'u_statfatt_art.codicecf')
            ->selectRaw('MAX(magart.descrizion) as "descrArt"')
            ->selectRaw('MAX(u_statfatt_art.macrogrp) as macrogrp')
            ->selectRaw('MAX(macrogrp.descrizion) as "descrMacrogrp"')
            ->selectRaw('MAX(u_statfatt_art.gruppo) as "codGruppo"')
            ->selectRaw('MAX(maggrp.descrizion) as "descrGruppo"')
            ->selectRaw('MAX(u_statfatt_art.prodotto) as "tipoProd"')
            ->selectRaw('MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qta . ' ELSE 0 END) as "qtaN"', [$thisYear])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fat . ')/(' . $querySelect_qta . ') ELSE 0 END, 0)) as "pmN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN1"', [$thisYear - 1])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN4"', [$thisYear - 4]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN4"', [$thisYear - 4]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        $fatList->whereIn('anagrafe.agente', $fltAgents);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy(['codicearti', 'codicecf']);
        if ($limitVal != null) {
            $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        }
        $fatList->orderBy('codGruppo')->orderBy('codicearti');
        $fatList = $fatList->get();
        
        $listCodicecf = $fatList->pluck('codicecf')->unique()->toArray();

        $fatList = $fatList->groupBy('codicecf');

        $customers = Client::whereIn('codice', $listCodicecf)->orderBy('codice')->get();
        // dd($listCodicecf);

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        $title = "Scheda Confronto Anni";
        $subTitle = "NONE";
        $view = '_exports.pdf.schedaFatArtPdfByCustomer';
        $data = [
            'customers' => $customers,
            'fatListByCustomer' => $fatList,
            'thisYear' => $thisYear,
            'yearback' => $yearBack,
            'mese' => $meseRif,
            'onlyMese' => $onlyMese,
            'pariperiodo' => $isPariPeriodo
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title . '-' . $subTitle . '.pdf');
    }

    public function downloadXLSTot(Request $req, $codAg = null)
    {
        $thisYear = Carbon::now()->year;
        $prevYear = $thisYear - 1;
        $dataFineAgente = Carbon::createFromDate( $prevYear, 1, 1);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orderBy('codice')->get();
        $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearBack')) ? $req->input('yearBack') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : null;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);

        $querySelect_qta = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.qta_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.qta_tot';
        $querySelect_qtaN = ($isPariPeriodo ? $querySelect_qta : 'u_statfatt_art.qta_tot');
        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
            ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
            ->leftjoin('magart', 'magart.codice', '=', 'u_statfatt_art.codicearti')
            ->leftJoin('maggrp', 'maggrp.codice', '=', 'u_statfatt_art.gruppo')
            ->leftjoin('maggrp as macrogrp', function ($join) {
                $join->on('macrogrp.codice', '=', 'u_statfatt_art.macrogrp')
                    ->whereRaw('LENGTH(macrogrp.codice) = ?', [3]);
            })
            ->select('u_statfatt_art.codicearti')
            ->selectRaw('MAX(magart.descrizion) as "descrArt"')
            ->selectRaw('MAX(u_statfatt_art.macrogrp) as macrogrp')
            ->selectRaw('MAX(macrogrp.descrizion) as "descrMacrogrp"')
            ->selectRaw('MAX(u_statfatt_art.gruppo) as "codGruppo"')
            ->selectRaw('MAX(maggrp.descrizion) as "descrGruppo"')
            ->selectRaw('MAX(u_statfatt_art.prodotto) as "tipoProd"')
            ->selectRaw('MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qta . ' ELSE 0 END) as "qtaN"', [$thisYear])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fat . ')/(' . $querySelect_qta . ') ELSE 0 END, 0)) as "pmN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN1"', [$thisYear - 1])
            ->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN2"', [$thisYear - 2]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END, 0)) as "pmN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN3"', [$thisYear - 3]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_qtaN . ' ELSE 0 END) as "qtaN4"', [$thisYear - 4]);
                $fatList->selectRaw('MAX(COALESCE(CASE WHEN u_statfatt_art.esercizio = ? THEN (' . $querySelect_fatN . ')/(' . $querySelect_qtaN . ') ELSE 0 END,0)) as "pmN4"', [$thisYear - 4]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        $fatList->whereIn('anagrafe.agente', $fltAgents);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicearti');
        if ($limitVal != null) {
            $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        }
        $fatList->orderBy('codGruppo')->orderBy('codicearti');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        return Excel::download(new StatFatArtExport($fatList, $thisYear, $yearBack), 'ConfrontoAnni_Tot.xlsx');
    }

    public function downloadPDFListaCli(Request $req, $codAg = null)
    {
        $thisYear = Carbon::now()->year;
        $prevYear = $thisYear - 1;
        $dataFineAgente = Carbon::createFromDate( $prevYear, 1, 1);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orderBy('codice')->get();
        $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearBack')) ? $req->input('yearBack') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : 500;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);
        // dd($req->input('limitVal'));

        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
            ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
            ->select('u_statfatt_art.codicecf')
            ->selectRaw('MAX(anagrafe.descrizion) as ragionesociale, MAX(settori.descrizion) as settore, MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        // $fatList->whereRaw('anagrafe.agente = ? AND LENGTH(anagrafe.agente) = ?', [$agente, strlen($agente)]);
        $fatList->whereIn('anagrafe.agente', $fltAgents);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicecf');
        $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        $fatList->orderBy('fatN', 'desc');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        // dd($fatList->toSql());

        $title = "Scheda Confronto Anni";
        $subTitle = "Tabella Clienti";
        $view = '_exports.pdf.schedaFatArtPdfTot';
        $data = [
            'fatList' => $fatList,
            'thisYear' => $thisYear,
            'yearback' => $yearBack,
            'mese' => $meseRif,
            'onlyMese' => $onlyMese,
            'pariperiodo' => $isPariPeriodo
        ];
        $pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

        return $pdf->stream($title . '-' . $subTitle . '.pdf');
    }

    public function downloadXLSListaCli(Request $req, $codAg = null)
    {
        $thisYear = Carbon::now()->year;
        $prevYear = $thisYear - 1;
        $dataFineAgente = Carbon::createFromDate( $prevYear, 1, 1);
        $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
        // $agentList = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orderBy('codice')->get();
        $codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
        $fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agentList->first()->codice));
        $fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);
        $thisYear = ($req->input('startYear')) ? $req->input('startYear') : (Carbon::now()->year);
        $settoreSelected = ($req->input('settoreSelected')) ? $req->input('settoreSelected') : null;
        $zoneSelected = ($req->input('zoneSelected')) ? $req->input('zoneSelected') : null;
        $yearBack = ($req->input('yearBack')) ? $req->input('yearBack') : 3; // 2->3AnniView; 3->4AnniView; 4->5AnniView
        $limitVal = ($req->input('limitVal') || $req->input('limitVal') == '0') ? $req->input('limitVal') : 500;
        $meseSelected = $req->input('mese');
        $onlyMese = $req->input('onlyMese') ? $req->input('onlyMese') : false;
        $isPariPeriodo = $onlyMese ? $onlyMese : ($req->input('pariperiodo') ? $req->input('pariperiodo') : false);
        // dd($req->input('limitVal'));

        $querySelect_fat = $meseSelected ? $this->buildQueryPeriodo('u_statfatt_art.val_', intval($meseSelected), $onlyMese) : 'u_statfatt_art.val_tot';
        $querySelect_fatN = ($isPariPeriodo ? $querySelect_fat : 'u_statfatt_art.val_tot');

        // Qui costruisco solo la tabella con il fatturato dei clienti
        $fatList = DB::connection(\knet\Support\DittaConnection::forUser())->table('u_statfatt_art')
            ->join('anagrafe', 'anagrafe.codice', '=', 'u_statfatt_art.codicecf')
            ->leftJoin('settori', 'settori.codice', '=', 'anagrafe.settore')
            ->select('u_statfatt_art.codicecf')
            ->selectRaw('MAX(anagrafe.descrizion) as ragionesociale, MAX(settori.descrizion) as settore, MIN(u_statfatt_art.mese_parz) as "meseRif"')
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) as "fatN"', [$thisYear])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1])
            ->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN1"', [$thisYear - 1]);

        switch ($yearBack) {
            case 2:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
            case 3:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                break;
            case 4:
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN2"', [$thisYear - 2]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN3"', [$thisYear - 3]);
                $fatList->selectRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fatN . ' ELSE 0 END) as "fatN4"', [$thisYear - 4]);
                break;
        }
        // $fatList->whereRaw('anagrafe.agente = ? AND LENGTH(anagrafe.agente) = ?', [$agente, strlen($agente)]);
        $fatList->whereIn('anagrafe.agente', $fltAgents);
        $fatList->whereRaw('(LEFT(u_statfatt_art.codicearti,4) != ? AND LEFT(u_statfatt_art.codicearti,4) != ?)', ['CAMP', 'NOTA']);
        $fatList->whereRaw('(LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,1) != ? AND LEFT(u_statfatt_art.gruppo,3) != ?)', ['C', '2', 'DIC']);
        $fatList->whereRaw('u_statfatt_art.esercizio >= ?', [$thisYear - $yearBack]);
        if ($settoreSelected != null) $fatList->whereIn('anagrafe.settore', $settoreSelected);
        if ($zoneSelected != null) $fatList->whereIn('anagrafe.zona', $zoneSelected);
        if ($req->input('grpPrdSelected')) {
            $fatList->whereIn('u_statfatt_art.gruppo', $req->input('grpPrdSelected'));
        }
        if (!empty($req->input('optTipoProd'))) {
            if ($req->input('optTipoProd') == 'SPINOFF') {
                $fatList = $fatList->where('u_statfatt_art.gruppo', 'LIKE', 'A14%');
            } else {
                $fatList->where('u_statfatt_art.prodotto', $req->input('optTipoProd'));
            }
            if ($req->input('optTipoProd') == 'KRONA') {
                $fatList = $fatList->where('gruppo', 'NOT LIKE', 'A14%');
            }
        }
        $fatList->groupBy('codicecf');
        $fatList->havingRaw('SUM(CASE WHEN u_statfatt_art.esercizio = ? THEN ' . $querySelect_fat . ' ELSE 0 END) >= ?', [$thisYear, $limitVal]);
        $fatList->orderBy('fatN', 'desc');
        $fatList = $fatList->get();
        // dd($fatList->toSql());

        $meseRif = $meseSelected ? $meseSelected : ($fatList->first() ? $fatList->first()->meseRif : Carbon::now()->month);

        // dd($fatList->toSql());

        return Excel::download(new StatFatArtListCliExport($fatList, $thisYear, $yearBack, $meseRif, $onlyMese, $isPariPeriodo), 'ListaCli_ConfrAnni.xlsx');
    }


    private function buildQueryPeriodo($prefColumn, $mese, $onlyMese)
    {
        $q = '';
        if ($onlyMese) {
            $q = $prefColumn . str_pad(strval($mese), 2, "0", STR_PAD_LEFT);
        } else {
            for ($i = 1; $i <= $mese; $i++) {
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
