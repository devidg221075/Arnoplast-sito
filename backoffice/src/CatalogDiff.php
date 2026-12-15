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
        return [
            'rows' => count($pairs), 'distinct' => count($seen), 'known' => count(array_intersect_key($seen, $known)),
            'new' => $new, 'gone' => array_map(static fn ($c) => ['code' => $c, 'product' => $known[$c][0]], $gone),
            'changed' => $changed, 'dati' => $dati, 'desc_en' => $descEn, 'desc_en_dubbi' => $descEnDubbi, 'ean' => $ean, 'no_en' => $noEn, 'problems' => $problems,
            'cards' => count($cards), 'products' => count($prods), 'feat_same' => $same,
            'feat_changed' => $featIt, 'prod_en' => $prodEn, 'feat_en' => count(array_filter($cards, static fn ($c) => $c['features_en'])), 'card_problems' => $cardProblems,
            'product_names' => array_map(static fn ($p) => (string) $p['name']['it'], $prods),
        ];
    }
}
