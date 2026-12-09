<?php

namespace knet\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use knet\ArcaModels\Agent;
use knet\ArcaModels\DocCli;
use knet\ArcaModels\DocRow;
use knet\Helpers\AgentFltUtils;
use knet\Helpers\PdfReport;
use knet\Helpers\Utils;
use knet\Helpers\RedisUser;
use knet\Helpers\DocFilters;
use knet\Helpers\DocRowUtils;
use knet\Helpers\PortfolioStats;
use knet\Helpers\DocTesUtils as DocUtils;

class PortfolioController extends Controller
{
	protected $thisYear;
	protected $prevYear;
	protected $dStartMonth;
	protected $dEndMonth;
	protected $arrayIDOC;
	protected $arrayIDBO;
	protected $arrayIDFT;
	protected $arrayIDprevFT;

	public function __construct()
	{
		$this->middleware('auth');
	}

	public function idxAg(Request $req, $codAg = null)
	{
		// Costruisco i filtri
		$this->thisYear = (!$req->input('year') ? Carbon::now()->year : $req->input('year'));
		$this->prevYear = $this->thisYear - 1;
		$this->dStartMonth = new Carbon('first day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$this->dEndMonth = new Carbon('last day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$mese = (!$req->input('mese') ? Carbon::now()->month : $req->input('mese'));
		if ($mese) {
			$this->dStartMonth = new Carbon('first day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
			$this->dEndMonth = new Carbon('last day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
		}
		if ($req->input('cumulativo')) {
			$this->dStartMonth = new Carbon('first day of january ' . ((string)$this->thisYear));
		}

		$dataFineAgente = Carbon::createFromDate($this->prevYear, 1, 1);
		$agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
		$codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
		$fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice)); //$agents->pluck('codice')->toArray();
		$fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);


		$defaultDocFilter = new DocFilters();
		$defaultDocFilter->addArrayFilter('agente', $fltAgents);
		$defaultDocFilter->addBoolFilter('u_artlis&u_perslis', 1);
		$defaultDocFilter->addBoolFilter('ommerce', 0);
		$defaultDocFilter->addBoolFilter('filiali', 0);
		$defaultDocFilter->addStringFilter('codicearti', 'notEql', '');
		
		// Le 10 famiglie prodotto non hanno più un DocFilters ciascuna: i totali
		// vengono calcolati in un'unica passata da PortfolioStats, che assegna
		// ogni riga alla sua famiglia con le stesse regole di questi filtri.

		$dPrevStartMonth = (clone $this->dStartMonth)->subYear();
		$dPrevEndMonth = (clone $this->dEndMonth)->subYear();

		// Un'unica passata per gruppo di documenti invece di 40 chiamate a
		// DocRowUtils (una per famiglia prodotto): stessi numeri, ~4x più veloce.
		// Vedi knet\Helpers\PortfolioStats per la logica di assegnazione.
		$pt = PortfolioStats::totals(
			$defaultDocFilter,
			$this->dEndMonth,
			$this->thisYear,
			$this->dStartMonth,
			$this->dEndMonth,
			$this->prevYear,
			$dPrevStartMonth,
			$dPrevEndMonth
		);
		$ocTot = $pt['OC'];
		$boTot = $pt['BO'];
		$ftTot = $pt['FT'];
		$ftPrevTot = $pt['FTPrev'];

		// Planet è visibile solo per la ditta spagnola (comportamento storico).
		$isEs = (RedisUser::get('ditta_DB') == 'kNet_es');

		$OCKrona = $ocTot['Krona']['O'] ?? 0;
		$OCSpinOff = $ocTot['SpinOff']['O'] ?? 0;
		$OCKoblenz = $ocTot['Koblenz']['O'] ?? 0;
		$OCBonusKrona = $ocTot['BonusKrona']['O'] ?? 0;
		$OCBonusKoblenz = $ocTot['BonusKoblenz']['O'] ?? 0;
		$OCKubica = $ocTot['Kubica']['O'] ?? 0;
		$OCAtomika = $ocTot['Atomica']['O'] ?? 0;
		$OCPlanet = $isEs ? ($ocTot['Planet']['O'] ?? 0) : 0;
		$OCDIC = $ocTot['DIC']['O'] ?? 0;
		$OCCAMP = $ocTot['CAMP']['O'] ?? 0;

		$BOKrona = $boTot['Krona']['B'] ?? 0;
		$BOSpinOff = $boTot['SpinOff']['B'] ?? 0;
		$BOKoblenz = $boTot['Koblenz']['B'] ?? 0;
		$BOBonusKrona = $boTot['BonusKrona']['B'] ?? 0;
		$BOBonusKoblenz = $boTot['BonusKoblenz']['B'] ?? 0;
		$BOKubica = $boTot['Kubica']['B'] ?? 0;
		$BOAtomika = $boTot['Atomica']['B'] ?? 0;
		$BOPlanet = $isEs ? ($boTot['Planet']['B'] ?? 0) : 0;
		$BODIC = $boTot['DIC']['B'] ?? 0;
		$BOCAMP = $boTot['CAMP']['B'] ?? 0;

		// Le fatture sommano fatturato (F) e note di credito (N).
		$ftVal = function ($tot, $fam) {
			return ($tot[$fam]['F'] ?? 0) + ($tot[$fam]['N'] ?? 0);
		};
		$FTKrona = $ftVal($ftTot, 'Krona');
		$FTSpinOff = $ftVal($ftTot, 'SpinOff');
		$FTKoblenz = $ftVal($ftTot, 'Koblenz');
		$FTBonusKrona = $ftVal($ftTot, 'BonusKrona');
		$FTBonusKoblenz = $ftVal($ftTot, 'BonusKoblenz');
		$FTKubica = $ftVal($ftTot, 'Kubica');
		$FTAtomika = $ftVal($ftTot, 'Atomica');
		$FTPlanet = $isEs ? $ftVal($ftTot, 'Planet') : 0;
		$FTDIC = $ftVal($ftTot, 'DIC');
		$FTCAMP = $ftVal($ftTot, 'CAMP');

		$FTPrevKrona = $ftVal($ftPrevTot, 'Krona');
		$FTPrevSpinOff = $ftVal($ftPrevTot, 'SpinOff');
		$FTPrevKoblenz = $ftVal($ftPrevTot, 'Koblenz');
		$FTPrevBonusKrona = $ftVal($ftPrevTot, 'BonusKrona');
		$FTPrevBonusKoblenz = $ftVal($ftPrevTot, 'BonusKoblenz');
		$FTPrevKubica = $ftVal($ftPrevTot, 'Kubica');
		$FTPrevAtomika = $ftVal($ftPrevTot, 'Atomica');
		$FTPrevPlanet = $isEs ? $ftVal($ftPrevTot, 'Planet') : 0;
		$FTPrevDIC = $ftVal($ftPrevTot, 'DIC');
		$FTPrevCAMP = $ftVal($ftPrevTot, 'CAMP');

		return view('portfolio.idxAg', [
			'agents' => $agents,
			'mese' => $mese,
			'cumulativo' => $req->input('cumulativo'),
			'thisYear' => $this->thisYear,
			'prevYear' => $this->prevYear,
			'fltAgents' => $fltAgents,
			'OCKrona' => $OCKrona,
			'OCSpinOff' => $OCSpinOff,
			'OCKoblenz' => $OCKoblenz,
			'OCBonusKrona' => $OCBonusKrona,
			'OCBonusKoblenz' => $OCBonusKoblenz,
			'OCKubica' => $OCKubica,
			'OCAtomika' => $OCAtomika,
			'OCPlanet' => $OCPlanet,
			'OCDIC' => $OCDIC,
			'OCCAMP' => $OCCAMP,
			'BOKrona' => $BOKrona,
			'BOSpinOff' => $BOSpinOff,
			'BOKoblenz' => $BOKoblenz,
			'BOBonusKrona' => $BOBonusKrona,
			'BOBonusKoblenz' => $BOBonusKoblenz,
			'BOKubica' => $BOKubica,
			'BOAtomika' => $BOAtomika,
			'BOPlanet' => $BOPlanet,
			'BODIC' => $BODIC,
			'BOCAMP' => $BOCAMP,
			'FTKrona' => $FTKrona,
			'FTSpinOff' => $FTSpinOff,
			'FTKoblenz' => $FTKoblenz,
			'FTBonusKrona' => $FTBonusKrona,
			'FTBonusKoblenz' => $FTBonusKoblenz,
			'FTKubica' => $FTKubica,
			'FTAtomika' => $FTAtomika,
			'FTPlanet' => $FTPlanet,
			'FTDIC' => $FTDIC,
			'FTCAMP' => $FTCAMP,
			'FTPrevKrona' => $FTPrevKrona,
			'FTPrevSpinOff' => $FTPrevSpinOff,
			'FTPrevKoblenz' => $FTPrevKoblenz,
			'FTPrevBonusKrona' => $FTPrevBonusKrona,
			'FTPrevBonusKoblenz' => $FTPrevBonusKoblenz,
			'FTPrevKubica' => $FTPrevKubica,
			'FTPrevAtomika' => $FTPrevAtomika,
			'FTPrevPlanet' => $FTPrevPlanet,
			'FTPrevDIC' => $FTPrevDIC,
			'FTPrevCAMP' => $FTPrevCAMP,
			'urlOrders' => action('DocCliController@showOrderDispachMonth', ['fltAgents' => $fltAgents, 'mese' => $mese, 'year' => $this->thisYear]),
			'urlDdts' => action('DocCliController@showDdtToInvoice', ['fltAgents' => $fltAgents]),
			'urlInvoices' => action('DocCliController@showInvoiceMonth', ['fltAgents' => $fltAgents, 'mese' => $mese, 'year' => $this->thisYear]),
			'urlInvoicesPrec' => action('DocCliController@showInvoiceMonth', ['fltAgents' => $fltAgents, 'mese' => $mese, 'year' => $this->prevYear]),
		]);
	}

	public function portfolioAgByCustomer(Request $req, $codAg = null)
	{
		// Costruisco i filtri
		$this->thisYear = (!$req->input('year') ? Carbon::now()->year : $req->input('year'));
		$this->prevYear = $this->thisYear - 1;
		$this->dStartMonth = new Carbon('first day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$this->dEndMonth = new Carbon('last day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$mese = (!$req->input('mese') ? Carbon::now()->month : $req->input('mese'));
		if ($mese) {
			$this->dStartMonth = new Carbon('first day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
			$this->dEndMonth = new Carbon('last day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
		}
		if ($req->input('cumulativo')) {
			$this->dStartMonth = new Carbon('first day of january ' . ((string)$this->thisYear));
		}

		$dataFineAgente = Carbon::createFromDate($this->prevYear, 1, 1);
		$agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
		$codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
		$fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice)); //$agents->pluck('codice')->toArray();
		$fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);

		$defaultDocFilter = new DocFilters();
		$defaultDocFilter->addArrayFilter('prGroupIncl', ['A', 'B', 'D0']);
		$defaultDocFilter->addArrayFilter('prGroupExcl', ['Z']);
		$defaultDocFilter->addArrayFilter('agente', $fltAgents);
		$defaultDocFilter->addBoolFilter('u_artlis&u_perslis', 1);
		$defaultDocFilter->addBoolFilter('ommerce', 0);
		$defaultDocFilter->addBoolFilter('filiali', 0);
		$defaultDocFilter->addStringFilter('codicearti', 'notEql', '');

		$ordUtils = (new DocRowUtils($defaultDocFilter));
		$ord = $ordUtils->getOrderToShip($this->dEndMonth);
		$ddtUtils = (new DocRowUtils($defaultDocFilter));
		$ddt = $ddtUtils->getDdtNotInvoiced($this->thisYear, $this->dStartMonth, $this->dEndMonth);
		$fattUtils = (new DocRowUtils($defaultDocFilter));
		$fatt = $fattUtils->getInvoice($this->thisYear, $this->dStartMonth, $this->dEndMonth);

		$portfolio = DocRowUtils::buildDocsPortfolio($ord, $ddt, $fatt);
		// dd($portfolio);
		return view('portfolio.portfolioAgByCustomer', [
			'agents' => $agents,
			'mese' => $mese,
			'cumulativo' => $req->input('cumulativo'),
			'thisYear' => $this->thisYear,
			'prevYear' => $this->prevYear,
			'fltAgents' => $fltAgents,
			'portfolio' => $portfolio
		]);
	}

	public function portfolioAgByCustomerPDF(Request $req, $codAg = null)
	{
		// Costruisco i filtri
		$this->thisYear = (!$req->input('year') ? Carbon::now()->year : $req->input('year'));
		$this->prevYear = $this->thisYear - 1;
		$this->dStartMonth = new Carbon('first day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$this->dEndMonth = new Carbon('last day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$mese = (!$req->input('mese') ? Carbon::now()->month : $req->input('mese'));
		if ($mese) {
			$this->dStartMonth = new Carbon('first day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
			$this->dEndMonth = new Carbon('last day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
		}
		if ($req->input('cumulativo')) {
			$this->dStartMonth = new Carbon('first day of january ' . ((string)$this->thisYear));
		}

		$dataFineAgente = Carbon::createFromDate($this->prevYear, 1, 1);
		$agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
		$codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
		$fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice)); //$agents->pluck('codice')->toArray();
		$fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);

		$defaultDocFilter = new DocFilters();
		$defaultDocFilter->addArrayFilter('prGroupIncl', ['A', 'B', 'D0']);
		$defaultDocFilter->addArrayFilter('prGroupExcl', ['Z']);
		$defaultDocFilter->addArrayFilter('agente', $fltAgents);
		$defaultDocFilter->addBoolFilter('u_artlis&u_perslis', 1);
		$defaultDocFilter->addBoolFilter('ommerce', 0);
		$defaultDocFilter->addBoolFilter('filiali', 0);
		$defaultDocFilter->addStringFilter('codicearti', 'notEql', '');

		$ordUtils = (new DocRowUtils($defaultDocFilter));
		$ord = $ordUtils->getOrderToShip($this->dEndMonth);
		$ddtUtils = (new DocRowUtils($defaultDocFilter));
		$ddt = $ddtUtils->getDdtNotInvoiced($this->thisYear, $this->dStartMonth, $this->dEndMonth);
		$fattUtils = (new DocRowUtils($defaultDocFilter));
		$fatt = $fattUtils->getInvoice($this->thisYear, $this->dStartMonth, $this->dEndMonth);

		$portfolio = (DocRowUtils::buildDocsPortfolio($ord, $ddt, $fatt))->sortByDesc('totNetVal.F');
		// dd($portfolio['C05900']);

		$title = "Portafoglio Clienti";
		$subTitle = "";
		$view = '_exports.pdf.portfolioCliPdf';
		$data = [
			'agents' => $agents,
			'mese' => $mese,
			'cumulativo' => $req->input('cumulativo'),
			'thisYear' => $this->thisYear,
			'prevYear' => $this->prevYear,
			'fltAgents' => $fltAgents,
			'portfolio' => $portfolio,
			'ordFilter' => $ordUtils->getDocFilter()->toString(),
			'ddtFilter' => $ddtUtils->getDocFilter()->toString(),
			'fatfFilter' => $fattUtils->getDocFilter()->toString(),
		];
		$pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

		return $pdf->stream($title . '-' . $subTitle . '.pdf');
	}

	public function portfolioCliDocPDF(Request $req, $codAg = null)
	{
		// Costruisco i filtri
		$this->thisYear = (!$req->input('year') ? Carbon::now()->year : $req->input('year'));
		$this->prevYear = $this->thisYear - 1;
		$this->dStartMonth = new Carbon('first day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$this->dEndMonth = new Carbon('last day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$mese = (!$req->input('mese') ? Carbon::now()->month : $req->input('mese'));
		if ($mese) {
			$this->dStartMonth = new Carbon('first day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
			$this->dEndMonth = new Carbon('last day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
		}
		if ($req->input('cumulativo')) {
			$this->dStartMonth = new Carbon('first day of january ' . ((string)$this->thisYear));
		}

		$dataFineAgente = Carbon::createFromDate($this->prevYear, 1, 1);
		$agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
		$codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
		$fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice)); //$agents->pluck('codice')->toArray();
		$fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);

		$defaultDocFilter = new DocFilters();
		$defaultDocFilter->addArrayFilter('prGroupIncl', ['A', 'B', 'D0']);
		$defaultDocFilter->addArrayFilter('prGroupExcl', ['Z']);
		$defaultDocFilter->addArrayFilter('agente', $fltAgents);
		$defaultDocFilter->addBoolFilter('u_artlis&u_perslis', 1);
		$defaultDocFilter->addBoolFilter('ommerce', 0);
		$defaultDocFilter->addBoolFilter('filiali', 0);
		$defaultDocFilter->addStringFilter('codicearti', 'notEql', '');

		$ordUtils = (new DocRowUtils($defaultDocFilter));
		$ord = $ordUtils->getOrderToShip($this->dEndMonth);
		$ddtUtils = (new DocRowUtils($defaultDocFilter));
		$ddt = $ddtUtils->getDdtNotInvoiced($this->thisYear, $this->dStartMonth, $this->dEndMonth);
		$fattUtils = (new DocRowUtils($defaultDocFilter));
		$fatt = $fattUtils->getInvoice($this->thisYear, $this->dStartMonth, $this->dEndMonth);

		$portfolio = DocRowUtils::buildDocsPortfolio($ord, $ddt, $fatt);
		// dd($portfolio['C05900']);

		$title = "Portafoglio Lista Documenti Clienti";
		$subTitle = "";
		$view = '_exports.pdf.portfolioCliDocPdf';
		$data = [
			'agents' => $agents,
			'mese' => $mese,
			'cumulativo' => $req->input('cumulativo'),
			'thisYear' => $this->thisYear,
			'prevYear' => $this->prevYear,
			'fltAgents' => $fltAgents,
			'portfolio' => $portfolio,
			'ordFilter' => $ordUtils->getDocFilter()->toString(),
			'ddtFilter' => $ddtUtils->getDocFilter()->toString(),
			'fatfFilter' => $fattUtils->getDocFilter()->toString(),
		];
		$pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

		return $pdf->stream($title . '-' . $subTitle . '.pdf');
	}

	public function portfolioListOCandXC(Request $req, $codAg = null)
	{
		// Costruisco i filtri
		$this->thisYear = (!$req->input('year') ? Carbon::now()->year : $req->input('year'));
		$this->prevYear = $this->thisYear - 1;
		$this->dStartMonth = new Carbon('first day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$this->dEndMonth = new Carbon('last day of ' . Carbon::now()->format('F') . ' ' . ((string)$this->thisYear));
		$mese = (!$req->input('mese') ? Carbon::now()->month : $req->input('mese'));
		if ($mese) {
			$this->dStartMonth = new Carbon('first day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
			$this->dEndMonth = new Carbon('last day of ' . Carbon::createFromDate(null, $mese, null)->format('F') . ' ' . ((string)$this->thisYear));
		}
		if ($req->input('cumulativo')) {
			$this->dStartMonth = new Carbon('first day of january ' . ((string)$this->thisYear));
		}

		$dataFineAgente = Carbon::createFromDate($this->prevYear, 1, 1);
		$agents = Agent::select('codice', 'descrizion', 'u_dataini')->whereNull('u_dataini')->orWhere('u_dataini', '>=', $dataFineAgente)->orderBy('codice')->get();
		$codAg = ($req->input('codag')) ? $req->input('codag') : $codAg;
		$fltAgents = (!empty($codAg)) ? $codAg : array_wrap((!empty(RedisUser::get('codag')) ? RedisUser::get('codag') : $agents->first()->codice)); //$agents->pluck('codice')->toArray();
		$fltAgents = AgentFltUtils::checkSpecialRules($fltAgents);

		// $listOC = $this->getListDoc(['OC'], $fltAgents)->groupBy('agente');
		// $listXC = $this->getListDoc(['XC'], $fltAgents)->groupBy('agente');


		$defaultDocFilter = new DocFilters();
		$defaultDocFilter->addArrayFilter('prGroupIncl', ['A', 'B', 'D0']);
		$defaultDocFilter->addArrayFilter('prGroupExcl', ['Z']);
		$defaultDocFilter->addArrayFilter('agente', $fltAgents);
		$defaultDocFilter->addBoolFilter('u_artlis&u_perslis', 1);
		$defaultDocFilter->addBoolFilter('ommerce', 0);
		$defaultDocFilter->addBoolFilter('filiali', 0);
		$defaultDocFilter->addStringFilter('codicearti', 'notEql', '');
		$defaultDocFilter->addNumFilter('quantitare', 'plus', 0);
		$defaultDocFilter->addDateFilter('dataconseg', 'before', $this->dEndMonth);

		$OCFilter = clone $defaultDocFilter;
		$OCFilter->addArrayFilter('tipodoc', 'OC');
		$XCFilter = clone $defaultDocFilter;
		$XCFilter->addArrayFilter('tipodoc', 'XC');

		$listOC = (new DocRowUtils($OCFilter))->getDocs();
		$listOC = DocRowUtils::collectByAgentTipoModulo($listOC);
		$listXC = (new DocRowUtils($XCFilter))->getDocs();
		$listXC = DocRowUtils::collectByAgentTipoModulo($listXC);

		// dd($listOC);

		$title = "Portafoglio";
		$subTitle = "Dettaglio Documenti";
		$view = '_exports.pdf.portfolioDocPdf';
		$data = [
			'agents' => $agents,
			'mese' => $mese,
			'cumulativo' => $req->input('cumulativo'),
			'thisYear' => $this->thisYear,
			'prevYear' => $this->prevYear,
			'fltAgents' => $fltAgents,
			'listOC' => $listOC,
			'listXC' => $listXC,
			'xcFilter' => $XCFilter->toString(),
			'ocFilter' => $OCFilter->toString(),
		];
		$pdf = PdfReport::A4Landscape($view, $data, $title, $subTitle);

		return $pdf->stream($title . '-' . $subTitle . '.pdf');
	}
	
}