<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Confronto tra un catalogo IDML (italiano + inglese) e il catalogo del sito (seed/catalogo.json, copia di data/catalog.json).
 * Sola lettura: non scrive nulla. Gemello di tools/idml_diff.py.
 * Le lingue restano indipendenti: i punti delle caratteristiche non si abbinano uno a uno (decisione del 25 novembre 2026).
 */
final class CatalogDiff
{
    /** Il catalogo del sito con le bozze già approvate (seed + patch). */
    public static function catalog(): array
    {
        return CatalogPatch::effective()[0];
    }

    /** @return array<string,string> slug => nome della linea */
    public static function lines(): array
    {
        $out = [];
        foreach (self::catalog()['lines'] as $l) {
            $out[$l['slug']] = (string) ($l['name']['it'] ?? $l['slug']);
        }
        return $out;
    }

    private static function norm(string $s): string
    {
        return implode(' ', preg_split('~\s+~u', mb_strtolower(trim($s), 'UTF-8')) ?: []);
    }

    /** Parole e numeri di un testo, per confrontare cosa toglie una correzione («25 MM» e «25MM» sono la stessa cosa). */
    private static function tokens(string $s): array
    {
        $s = (string) preg_replace('~(\d)\s+([a-z])~u', '$1$2', mb_strtolower($s, 'UTF-8'));
        preg_match_all('~[\p{L}\p{N}]+~u', $s, $m);
        return array_values(array_unique($m[0]));
    }

    /** Numeri di un testo (virgola e punto decimali equivalenti), in ordine: due descrizioni dello stesso articolo li hanno uguali. */
    private static function numbers(string $s): array
    {
        preg_match_all('~\d+(?:[.,]\d+)?~', $s, $m);
        $n = array_map(static fn (string $v): string => rtrim(rtrim(number_format((float) str_replace(',', '.', $v), 6, '.', ''), '0'), '.'), $m[0]);
        sort($n);
        return $n;
    }

    /**
     * Confronto e proposta di modifiche (gruppi da approvare).
     * @return array<string,mixed>
     */
    public static function compare(Idml $it, Idml $en, string $line): array
    {
        [$catalog, $enP, $enA] = CatalogPatch::effective();
        $ln = null;
        foreach ($catalog['lines'] as $l) {
            if ($l['slug'] === $line) {
                $ln = $l;
            }
        }
        if ($ln === null) {
            throw new \InvalidArgumentException('Linea sconosciuta.');
        }
        $known = [];
        $prods = [];
        $family = [];   // prime 4 cifre del codice => [slug => quanti articoli], per proporre la scheda dei nuovi
        foreach ($ln['families'] as $fam) {
            foreach ($fam['products'] as $p) {
                $prods[$p['slug']] = $p;
                foreach ($p['articles'] as $a) {
                    $known[$a['code']] ??= [$p['slug'], $a];
                    $k = substr($a['code'], 0, 4);
                    $family[$k][$p['slug']] = ($family[$k][$p['slug']] ?? 0) + 1;
                }
            }
        }
        [$pairs, $problems] = Idml::pair($it->rows(), $en->rows());
        $enNow = static fn (string $code): string => (string) ($enA['articoli'][$code] ?? $enA['tradotti_da_noi'][$code] ?? '');

        $new = [];
        $changed = [];
        $dati = [];
        $descEn = [];
        $descEnDubbi = [];
        $seen = [];
        $ean = 0;
        $noEn = 0;
        foreach ($pairs as [$r, $e]) {
            $noEn += $e === null ? 1 : 0;
            $ean += $r['ean'] !== '' ? 1 : 0;
            if (isset($seen[$r['code']])) {
                continue;
            }
            $seen[$r['code']] = true;
            $enText = $e['description'] ?? '';
            if (!isset($known[$r['code']])) {
                $fam = $family[substr($r['code'], 0, 4)] ?? [];
                arsort($fam);
                $enNew = $e['description'] ?? null;
                if ($enNew !== null && $enNew !== '' && self::numbers($r['description']) !== self::numbers($enNew)) {
                    $descEnDubbi[] = ['code' => $r['code'], 'it' => $r['description'], 'old' => '', 'new' => $enNew];
                    $enNew = null; // un testo inglese con numeri diversi dall'italiano non entra nemmeno come articolo nuovo
                }
                $new[] = ['code' => $r['code'], 'it' => $r['description'], 'en' => $enNew, 'conf' => $r['conf'], 'imb' => $r['box'],
                    'ean' => $r['ean'], 'kind' => $r['spare'] ? 'spare' : 'article', 'product' => (string) (array_key_first($fam) ?? '')];
                continue;
            }
            [$slug, $a] = $known[$r['code']];
            if (self::norm($a['description']['it'] ?? '') !== self::norm($r['description'])) {
                $changed[] = ['code' => $r['code'], 'product' => $slug, 'field' => 'descrizione', 'old' => $a['description']['it'] ?? '', 'new' => $r['description']];
            }
            $cmp = [['conf', $a['conf'] ?? null, $r['conf']], ['imb', $a['imb'] ?? null, $r['box']]];
            if ($r['pallet'] !== null) {
                $cmp[] = ['pallet', $a['pallet'] ?? null, $r['pallet']];
            }
            foreach ($cmp as [$f, $old, $cur]) {
                if (($old ?: null) !== $cur) {
                    $dati[] = ['code' => $r['code'], 'product' => $slug, 'field' => $f, 'old' => (string) ($old ?? '—'), 'new' => (string) ($cur ?? '—'), 'val' => $cur];
                }
            }
            if ($enText !== '' && self::norm($enNow($r['code'])) !== self::norm($enText)) {
                $item = ['code' => $r['code'], 'it' => $r['description'], 'old' => $enNow($r['code']), 'new' => $enText];
                // Il testo inglese deve avere gli stessi numeri dell'italiano: altrimenti descrive un'altra misura o un altro articolo.
                if (self::numbers($r['description']) === self::numbers($enText)) {
                    $descEn[] = $item;
                } else {
                    $descEnDubbi[] = $item;
                }
            }
        }
        // Descrizioni italiane: una correzione «sicura» non toglie parole o numeri e non rende uguali due articoli della stessa scheda.
        $after = [];   // scheda => [codice => descrizione normalizzata dopo le correzioni]
        foreach ($prods as $slug => $p) {
            foreach ($p['articles'] as $a) {
                if (($a['kind'] ?? 'article') !== 'spare') {
                    $after[$slug][$a['code']] = self::norm($a['description']['it'] ?? '');
                }
            }
        }
        foreach ($changed as $c) {
            if (isset($after[$c['product']][$c['code']])) {
                $after[$c['product']][$c['code']] = self::norm($c['new']);
            }
        }
        foreach ($changed as $i => $c) {
            $lost = array_values(array_diff(self::tokens($c['old']), self::tokens($c['new'])));
            $dup = isset($after[$c['product']][$c['code']])
                && count(array_keys($after[$c['product']], $after[$c['product']][$c['code']], true)) > 1;
            $changed[$i]['lost'] = $lost;
            $changed[$i]['dup'] = $dup;
            $changed[$i]['risk'] = $lost !== [] || $dup;
        }
        $gone = array_values(array_diff(array_keys($known), array_keys($seen)));
        sort($gone);

        $names = [];
        foreach ($prods as $slug => $p) {
            $names[$slug] = (string) $p['name']['it'];
        }
        [$cards, $cardProblems] = Idml::cards($it, $en, $names);
        $same = 0;
        $featIt = [];
        $prodEn = [];
        foreach ($cards as $slug => $c) {
            if ($c['ambiguous']) {
                continue; // pagina con più prodotti: non si propone nulla in automatico
            }
            $old = $prods[$slug]['features'] ?? [];
            if (array_map([self::class, 'norm'], $old) === array_map([self::class, 'norm'], $c['features_it'])) {
                $same++;
            } else {
                $featIt[] = ['product' => $slug, 'old' => $old, 'new' => $c['features_it']];
            }
            $cur = $enP['prodotti'][$slug] ?? [];
            $nameNew = (string) ($c['title_en'] ?? '');
            $nameDiff = $nameNew !== '' && self::norm((string) ($cur['nome_en'] ?? '')) !== self::norm($nameNew);
            $featDiff = $c['features_en'] && array_map([self::class, 'norm'], $cur['features_en'] ?? []) !== array_map([self::class, 'norm'], $c['features_en']);
            if ($nameDiff || $featDiff) {
                $prodEn[] = ['product' => $slug, 'name_old' => (string) ($cur['nome_en'] ?? ''), 'name_new' => $nameDiff ? $nameNew : null,
                    'feat_old' => $cur['features_en'] ?? [], 'feat_new' => $featDiff ? $c['features_en'] : null];
            }
        }
        $report = [
            'rows' => count($pairs), 'distinct' => count($seen), 'known' => count(array_intersect_key($seen, $known)),
            'new' => $new, 'gone' => array_map(static fn ($c) => ['code' => $c, 'product' => $known[$c][0]], $gone),
            'changed' => $changed, 'dati' => $dati, 'desc_en' => $descEn, 'desc_en_dubbi' => $descEnDubbi, 'ean' => $ean, 'no_en' => $noEn, 'problems' => $problems,
            'cards' => count($cards), 'products' => count($prods), 'feat_same' => $same,
            'feat_changed' => $featIt, 'prod_en' => $prodEn, 'feat_en' => count(array_filter($cards, static fn ($c) => $c['features_en'])), 'card_problems' => $cardProblems,
            'product_names' => array_map(static fn ($p) => (string) $p['name']['it'], $prods),
        ];
        return self::conflicts($report, CatalogPatch::draft($line));
    }

    private static function plain(mixed $v): string
    {
        return is_array($v) ? implode(' / ', array_map('strval', $v)) : (string) $v;
    }

    /**
     * Le correzioni fatte a mano dalla scheda prodotto prevalgono sull'IDML: quello che l'IDML propone di diverso su quei campi
     * esce dai gruppi da approvare e finisce nell'elenco dei conflitti (con il valore attuale e quello dell'IDML).
     * @param array<string,mixed> $r report del confronto
     * @param array<string,mixed> $draft bozza (patch) della linea
     */
    private static function conflicts(array $r, array $draft): array
    {
        $mA = $draft['manual']['articles'] ?? [];
        $mP = $draft['manual']['products'] ?? [];
        $removed = [];
        foreach ($draft['removed'] ?? [] as $x) {
            $removed[$x['code']] = $x['product'];
        }
        $manual = static fn (array $m, string $key, string $f): bool => in_array($f, $m[$key] ?? [], true);
        $out = [];
        $add = static function (string $code, string $product, string $what, string $mine, string $idml) use (&$out): void {
            $out[] = ['code' => $code, 'product' => $product, 'what' => $what, 'mine' => $mine, 'idml' => $idml];
        };
        $r['changed'] = array_values(array_filter($r['changed'], static function ($c) use ($manual, $mA, $add): bool {
            if ($c['field'] === 'descrizione' && $manual($mA, $c['code'], 'it')) {
                $add($c['code'], $c['product'], 'Descrizione italiana', $c['old'], $c['new']);
                return false;
            }
            return true;
        }));
        $label = ['conf' => 'Confezione', 'imb' => 'Box', 'pallet' => 'Pallet'];
        $r['dati'] = array_values(array_filter($r['dati'], static function ($d) use ($manual, $mA, $add, $label): bool {
            if ($manual($mA, $d['code'], $d['field'])) {
                $add($d['code'], $d['product'], $label[$d['field']] ?? $d['field'], $d['old'], $d['new']);
                return false;
            }
            return true;
        }));
        $r['desc_en'] = array_values(array_filter($r['desc_en'], static function ($d) use ($manual, $mA, $add): bool {
            if ($manual($mA, $d['code'], 'en')) {
                $add($d['code'], '', 'Descrizione inglese', $d['old'], $d['new']);
                return false;
            }
            return true;
        }));
        $r['new'] = array_values(array_filter($r['new'], static function ($n) use ($removed, $add): bool {
            if (isset($removed[$n['code']])) {
                $add($n['code'], $removed[$n['code']], 'Riga tolta a mano dalla scheda', '(tolta)', $n['it']);
                return false;
            }
            return true;
        }));
        $r['feat_changed'] = array_values(array_filter($r['feat_changed'], function ($f) use ($manual, $mP, $add): bool {
            if ($manual($mP, $f['product'], 'features')) {
                $add('', $f['product'], 'Caratteristiche italiane', self::plain($f['old']), self::plain($f['new']));
                return false;
            }
            return true;
        }));
        $prodEn = [];
        foreach ($r['prod_en'] as $c) {
            if ($c['name_new'] !== null && $manual($mP, $c['product'], 'name_en')) {
                $add('', $c['product'], 'Nome inglese', $c['name_old'], $c['name_new']);
                $c['name_new'] = null;
            }
            if ($c['feat_new'] !== null && $manual($mP, $c['product'], 'features_en')) {
                $add('', $c['product'], 'Caratteristiche inglesi', self::plain($c['feat_old']), self::plain($c['feat_new']));
                $c['feat_new'] = null;
            }
            if ($c['name_new'] !== null || $c['feat_new'] !== null) {
                $prodEn[] = $c;
            }
        }
        $r['prod_en'] = $prodEn;
        $r['conflicts'] = $out;
        return $r;
    }
}
