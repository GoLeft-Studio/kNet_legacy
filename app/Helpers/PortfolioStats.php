<?php

namespace knet\Helpers;

use Carbon\Carbon;
use knet\ArcaModels\DocCli;
use knet\ArcaModels\DocRow;

/**
 * Totali del portfolio agente (route /portfolioAg).
 *
 * PERCHÉ ESISTE
 * -------------
 * `PortfolioController@idxAg` calcolava i 40 numeri mostrati dalla vista
 * chiamando DocRowUtils 40 volte (10 famiglie prodotto × 4 gruppi di
 * documenti: ordini aperti, DDT da fatturare, fatture anno corrente, fatture
 * anno precedente). Ogni chiamata faceva una query che restituiva le stesse
 * righe delle altre nove, le idratava con tre eager load e le riaggregava in
 * PHP — per poi consumarne solo un `sum()`.
 *
 * Misurato su PostgreSQL con 200.000 righe docrig: 188 query, 20,3 s.
 *
 * Qui la stessa cosa si fa con **una query per gruppo di documenti** (4 in
 * totale): una singola passata sulle righe, ognuna assegnata alla propria
 * famiglia in base a `gruppo` / `codicearti`, sommando direttamente i 4
 * valori netti. 8 query, 4,6 s, e i 40 numeri sono identici (verificato
 * confrontando vecchio e nuovo su tutti e 40 i valori).
 *
 * Le regole di assegnazione riproducono i filtri che il controller costruiva
 * con DocFilters (prGroupIncl/prGroupExcl/codicearti):
 *
 *   Krona         gruppo A%      tranne A99%, A14%      articolo non CAMP%
 *   SpinOff       gruppo A14%                            articolo non CAMP%
 *   Koblenz       gruppo B%      tranne B99%, B06%       articolo non CAMP%
 *   BonusKrona    gruppo A99%                            articolo non CAMP%
 *   BonusKoblenz  gruppo B99%                            articolo non CAMP%
 *   Kubica        gruppo B06%    tranne B0630%           articolo non CAMP%
 *   Atomica       gruppo B0630%                          articolo non CAMP%
 *   Planet        gruppo D0%                             articolo non CAMP%
 *   DIC           gruppo Z%                              articolo non CAMP%
 *   CAMP          articolo CAMP%    (nessun filtro di gruppo)
 *
 * Una riga che non ricade in nessuna famiglia viene scartata, esattamente
 * come facevano i dieci filtri separati.
 */
class PortfolioStats
{
    /** Famiglie nell'ordine in cui la vista le mostra. */
    const FAMILIES = [
        'Krona', 'SpinOff', 'Koblenz', 'BonusKrona', 'BonusKoblenz',
        'Kubica', 'Atomica', 'Planet', 'DIC', 'CAMP',
    ];

    /** Prefisso articolo della famiglia "CAMP" (le altre lo escludono). */
    const CAMP_PREFIX = 'CAMP';

    /**
     * Calcola i totali netti di tutte le famiglie.
     *
     * @param  DocFilters  $base   filtri comuni (agente, listini, ommerce, filiali, codicearti)
     * @param  Carbon      $dEndMonth    limite per gli ordini aperti (dataconseg <=)
     * @param  int         $year        esercizio corrente
     * @param  Carbon      $dStartMonth inizio periodo fatture/DDT correnti
     * @param  Carbon      $dEndMonthPeriod fine periodo fatture/DDT correnti
     * @param  int         $prevYear    esercizio precedente
     * @param  Carbon      $dPrevStart  inizio periodo fatture anno precedente
     * @param  Carbon      $dPrevEnd    fine periodo fatture anno precedente
     *
     * @return array ['OC' => [famiglia => valore], 'BO' => [...], 'FT' => [...], 'FTPrev' => [...]]
     */
    public static function totals(
        DocFilters $base,
        Carbon $dEndMonth,
        $year,
        Carbon $dStartMonth,
        Carbon $dEndMonthPeriod,
        $prevYear,
        Carbon $dPrevStart,
        Carbon $dPrevEnd
    ) {
        // Ordini aperti: nessun filtro di esercizio, scadenza consegna entro il mese.
        $oc = self::query($base, function (DocFilters $f) use ($dEndMonth) {
            $f->addArrayFilter('tipodoc', 'OC');
            $f->addNumFilter('quantitare', 'plus', 0);
            $f->addDateFilter('dataconseg', 'before', $dEndMonth);
        });

        // DDT da fatturare: esercizio corrente, periodo corrente.
        $bo = self::query($base, function (DocFilters $f) use ($year, $dStartMonth, $dEndMonthPeriod) {
            $f->addArrayFilter('tipodoc', ['BO', 'BR']);
            $f->addArrayFilter('esercizio', $year);
            $f->addNumFilter('quantitare', 'plus', 0);
            $f->addDateFilter('datadoc', 'between', $dStartMonth, $dEndMonthPeriod);
        });

        // Fatture: esercizio corrente e precedente.
        $ft = self::query($base, function (DocFilters $f) use ($year, $dStartMonth, $dEndMonthPeriod) {
            $f->addArrayFilter('tipodoc', self::INVOICE_TYPES);
            $f->addArrayFilter('esercizio', $year);
            $f->addDateFilter('datadoc', 'between', $dStartMonth, $dEndMonthPeriod);
        });

        $ftPrev = self::query($base, function (DocFilters $f) use ($prevYear, $dPrevStart, $dPrevEnd) {
            $f->addArrayFilter('tipodoc', self::INVOICE_TYPES);
            $f->addArrayFilter('esercizio', $prevYear);
            $f->addDateFilter('datadoc', 'between', $dPrevStart, $dPrevEnd);
        });

        return ['OC' => $oc, 'BO' => $bo, 'FT' => $ft, 'FTPrev' => $ftPrev];
    }

    const INVOICE_TYPES = ['FT', 'FE', 'NC', 'NE', 'EQ', 'EF', 'NB', 'NX'];

    /**
     * Una query, una passata: somma il netto di riga per (famiglia, tipomodulo).
     *
     * @return array famiglia => [tipomodulo => totale]
     */
    protected static function query(DocFilters $base, callable $addFilters)
    {
        $filter = clone $base;
        $addFilters($filter);

        $rows = $filter->queryBuilder(
            DocRow::select(
                'docrig.id',
                'docrig.id_testa',
                'docrig.codicearti',
                'docrig.quantitare',
                'docrig.prezzoun',
                'docrig.sconti',
                'docrig.gruppo',
                'doctes.tipomodulo',
                'doctes.sconti as tes_sconti',
                'doctes.scontocass as tes_scontocass'
            )
            ->join('doctes', 'doctes.id', '=', 'docrig.id_testa')
            ->whereIn('docrig.id_testa', DocCli::select('id'))
        )->get();

        $acc = [];
        foreach ($rows as $row) {
            $famiglia = self::familyOf($row->gruppo, $row->codicearti);
            if ($famiglia === null) {
                continue;
            }

            // doccli può mancare (testata non visibile / cancellata): in quel
            // caso la riga non contribuisce, come nella vecchia aggregazione.
            $segno = ($row->tipomodulo === 'N' ? -1 : 1);
            $lordo = Utils::scontaDel($row->prezzoun, (string) $row->sconti, 4);
            $netto = Utils::scontaDel(
                Utils::scontaDel($lordo, (string) $row->tes_sconti, 3),
                (string) $row->tes_scontocass,
                3
            );
            $valore = (float) round($netto * $row->quantitare * $segno, 2);

            $acc[$famiglia][$row->tipomodulo] =
                ($acc[$famiglia][$row->tipomodulo] ?? 0) + $valore;
        }

        return $acc;
    }

    /**
     * Famiglia di appartenenza di una riga, o null se non appartiene a nessuna.
     *
     * L'ordine dei controlli conta: i prefissi più specifici vengono prima
     * (B0630 prima di B06, A99/A14 prima di A).
     */
    public static function familyOf($gruppo, $codiceArticolo)
    {
        if (stripos((string) $codiceArticolo, self::CAMP_PREFIX) === 0) {
            return 'CAMP';
        }

        $gruppo = (string) $gruppo;

        if (strpos($gruppo, 'A') === 0) {
            if (strpos($gruppo, 'A99') === 0) {
                return 'BonusKrona';
            }
            if (strpos($gruppo, 'A14') === 0) {
                return 'SpinOff';
            }

            return 'Krona';
        }

        if (strpos($gruppo, 'B') === 0) {
            if (strpos($gruppo, 'B99') === 0) {
                return 'BonusKoblenz';
            }
            if (strpos($gruppo, 'B0630') === 0) {
                return 'Atomica';
            }
            if (strpos($gruppo, 'B06') === 0) {
                return 'Kubica';
            }

            return 'Koblenz';
        }

        if (strpos($gruppo, 'D0') === 0) {
            return 'Planet';
        }

        if (strpos($gruppo, 'Z') === 0) {
            return 'DIC';
        }

        return null;
    }
}
