<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Schede prodotto: elenco e modifica di un singolo prodotto (testi italiano e inglese, righe della tabella articoli).
 * Le modifiche non toccano i file: diventano una patch del catalogo (CatalogPatch) in bozza, pubblicata con «Pubblica».
 */
final class Products
{
    public const KINDS = ['article' => 'Articolo', 'spare' => 'Ricambio', 'optional' => 'Optional'];
    public const NEW_ROWS = 3;
    private const CODE = '~^\d{4}-\d{3,4}[A-Za-z]{0,2}$~';

    /** @return list<array<string,mixed>> tutti i prodotti, con le bozze applicate */
    public static function all(): array
    {
        [$cat, $enP] = CatalogPatch::effective();
        $out = [];
        foreach ($cat['lines'] as $ln) {
            foreach ($ln['families'] as $fam) {
                foreach ($fam['products'] as $p) {
                    $out[] = [
                        'line' => $ln['slug'], 'line_name' => (string) ($ln['name']['it'] ?? $ln['slug']),
                        'family' => (string) ($fam['name']['it'] ?? ''), 'family_slug' => (string) ($fam['slug'] ?? ''), 'image' => (string) ($p['image'] ?? ''), 'slug' => $p['slug'], 'name' => (string) ($p['name']['it'] ?? $p['slug']),
                        'articles' => count($p['articles'] ?? []), 'en' => ($enP['prodotti'][$p['slug']]['nome_en'] ?? '') !== '',
                    ];
                }
            }
        }
        return $out;
    }

    /** Indirizzo dell'immagine del prodotto sul sito (vuoto se non c'è o se assets_url non è impostato). */
    public static function imageUrl(string $image): string
    {
        $base = rtrim((string) App::config('assets_url', ''), '/');
        return $base !== '' && $image !== '' ? $base . '/' . ltrim($image, '/') : '';
    }

    public static function count(): int
    {
        return count(self::all());
    }

    /**
     * Un prodotto con le bozze applicate.
     * @return array{product:array<string,mixed>,line:string,line_name:string,family:string,en:array<string,mixed>,art_en:array<string,string>}|null
     */
    public static function find(string $line, string $slug): ?array
    {
        [$cat, $enP, $enA] = CatalogPatch::effective();
        foreach ($cat['lines'] as $ln) {
            if ($ln['slug'] !== $line) {
                continue;
            }
            foreach ($ln['families'] as $fam) {
                foreach ($fam['products'] as $p) {
                    if ($p['slug'] === $slug) {
                        $art = [];
                        foreach ($p['articles'] as $a) {
                            $c = $a['code'];
                            $art[$c] = (string) ($enA['tradotti_da_noi'][$c] ?? $enA['articoli'][$c] ?? '');
                        }
                        return ['product' => $p, 'line' => $line, 'line_name' => (string) ($ln['name']['it'] ?? $line), 'family' => (string) ($fam['name']['it'] ?? ''),
                            'en' => $enP['prodotti'][$slug] ?? [], 'art_en' => $art];
                    }
                }
            }
        }
        return null;
    }

    /** @return string[] testo → righe non vuote */
    private static function lines(mixed $v): array
    {
        $out = [];
        foreach (preg_split('~\R~u', (string) $v) ?: [] as $l) {
            $l = trim((string) preg_replace('~\s+~u', ' ', $l));
            if ($l !== '') {
                $out[] = $l;
            }
        }
        return $out;
    }

    private static function num(mixed $v, string $label, array &$err): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (!preg_match('~^\d{1,7}$~', $v)) {
            $err[] = $label . ': scrivi un numero intero, senza segni.';
            return null;
        }
        return (int) $v;
    }

    /** Cifra di controllo di un EAN-13. */
    public static function eanValid(string $ean): bool
    {
        if (!preg_match('~^\d{13}$~', $ean)) {
            return false;
        }
        $s = 0;
        for ($i = 0; $i < 12; $i++) {
            $s += (int) $ean[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return (10 - $s % 10) % 10 === (int) $ean[12];
    }

    /** Una riga di tabella dal modulo. @return array<string,mixed> */
    private static function row(array $in, string $code, array &$err): array
    {
        $it = trim((string) preg_replace('~\s+~u', ' ', (string) ($in['it'] ?? '')));
        $en = trim((string) preg_replace('~\s+~u', ' ', (string) ($in['en'] ?? '')));
        $ean = preg_replace('~\s+~', '', (string) ($in['ean'] ?? ''));
        $kind = (string) ($in['kind'] ?? 'article');
        if ($it === '') {
            $err[] = $code . ': la descrizione italiana è obbligatoria.';
        }
        if (mb_strlen($it) > 200 || mb_strlen($en) > 200) {
            $err[] = $code . ': descrizione troppo lunga (massimo 200 caratteri).';
        }
        if ($ean !== '' && !self::eanValid((string) $ean)) {
            $err[] = $code . ': il codice EAN deve avere 13 cifre e una cifra di controllo corretta (oppure lascia vuoto).';
        }
        if (!isset(self::KINDS[$kind])) {
            $err[] = $code . ': tipo non valido.';
            $kind = 'article';
        }
        return ['it' => $it, 'en' => $en, 'conf' => self::num($in['conf'] ?? '', $code . ' confezione', $err), 'imb' => self::num($in['imb'] ?? '', $code . ' box', $err),
            'pallet' => self::num($in['pallet'] ?? '', $code . ' pallet', $err), 'ean' => (string) $ean, 'kind' => $kind];
    }

    /**
     * Salva nel modulo della scheda: confronta con lo stato attuale (con le bozze) e mette in bozza solo quello che è cambiato.
     * @return array{0:int,1:string[]} [modifiche, errori]
     */
    public static function save(string $line, string $slug, array $post, ?int $userId): array
    {
        $cur = self::find($line, $slug);
        if (!$cur) {
            return [0, ['Prodotto non trovato.']];
        }
        $p = $cur['product'];
        $err = [];
        $patch = CatalogPatch::empty();
        $draft = CatalogPatch::draft($line);
        $pubNew = self::publishedNew($line);
        $manual = ['articles' => [], 'products' => []];

        // Testi della scheda.
        $feat = self::lines($post['features'] ?? '');
        $featEn = self::lines($post['features_en'] ?? '');
        $nameEn = trim((string) preg_replace('~\s+~u', ' ', (string) ($post['name_en'] ?? '')));
        if (count($feat) > 40 || count($featEn) > 40 || array_filter(array_merge($feat, $featEn), static fn ($l) => mb_strlen($l) > 300)) {
            $err[] = 'Caratteristiche: al massimo 40 punti di 300 caratteri ciascuno.';
        }
        if (mb_strlen($nameEn) > 120) {
            $err[] = 'Il nome inglese è troppo lungo (massimo 120 caratteri).';
        }
        $pc = [];
        if ($feat !== array_values($p['features'] ?? [])) {
            $pc['features'] = $feat;
            $manual['products'][$slug][] = 'features';
        }
        if ($featEn !== array_values($cur['en']['features_en'] ?? [])) {
            $pc['features_en'] = $featEn;
            $manual['products'][$slug][] = 'features_en';
        }
        if ($nameEn !== (string) ($cur['en']['nome_en'] ?? '')) {
            $pc['name_en'] = $nameEn;
            $manual['products'][$slug][] = 'name_en';
        }
        if ($pc) {
            $patch['products'][$slug] = $pc;
        }

        // Righe esistenti.
        $rows = is_array($post['row'] ?? null) ? $post['row'] : [];
        $seen = [];
        foreach ($p['articles'] as $a) {
            $code = $a['code'];
            $seen[$code] = true;
            $in = $rows[$code] ?? null;
            if (!is_array($in)) {
                continue;   // riga non nel modulo: non si tocca
            }
            if (!empty($in['remove'])) {
                $patch['removed'][] = ['product' => $slug, 'code' => $code];
                continue;
            }
            $r = self::row($in, $code, $err);
            $chg = [];
            foreach (['conf', 'imb', 'pallet'] as $f) {
                if ($r[$f] !== ($a[$f] ?? null)) {
                    $chg[$f] = $r[$f];
                }
            }
            if ($r['it'] !== (string) ($a['description']['it'] ?? '')) {
                $chg['it'] = $r['it'];
            }
            if ($r['en'] !== '' && $r['en'] !== ($cur['art_en'][$code] ?? '')) {
                $chg['en'] = $r['en'];
            }
            if ($r['ean'] !== (string) ($a['ean'] ?? '')) {
                $chg['ean'] = $r['ean'];
            }
            if ($r['kind'] !== ($a['kind'] ?? 'article')) {
                $chg['kind'] = $r['kind'];
            }
            if ($chg) {
                $di = array_search($code, array_column($draft['new'], 'code'), true);
                if ($di !== false && !in_array($code, $pubNew, true)) {
                    // Riga aggiunta e non ancora pubblicata: si aggiorna la riga nuova stessa (le correzioni in `articles` non la raggiungerebbero).
                    $n = $draft['new'][$di];
                    foreach (['conf', 'imb', 'pallet', 'kind', 'ean'] as $f) {
                        if (array_key_exists($f, $chg)) {
                            $n[$f] = $chg[$f];
                        }
                    }
                    foreach (['it', 'en'] as $f) {
                        if (isset($chg[$f])) {
                            $n[$f] = $chg[$f];
                        }
                    }
                    if (($n['ean'] ?? '') === '') {
                        unset($n['ean']);
                    }
                    $patch['new'][] = $n;
                    $manual['articles'][$code] = ['new'];
                } else {
                    $patch['articles'][$code] = $chg;
                    $manual['articles'][$code] = array_keys($chg);
                }
            }
        }

        // Righe nuove.
        [$cat] = CatalogPatch::effective();
        $exists = [];
        foreach ($cat['lines'] as $ln) {
            foreach ($ln['families'] as $fam) {
                foreach ($fam['products'] as $pp) {
                    foreach ($pp['articles'] as $a) {
                        $exists[$a['code']] = $pp['slug'];
                    }
                }
            }
        }
        $added = [];
        foreach (is_array($post['new'] ?? null) ? $post['new'] : [] as $in) {
            if (!is_array($in)) {
                continue;
            }
            $code = strtoupper(trim((string) ($in['code'] ?? '')));
            if ($code === '' && trim((string) ($in['it'] ?? '')) === '') {
                continue;   // riga vuota
            }
            if (!preg_match(self::CODE, $code)) {
                $err[] = 'Riga nuova «' . $code . '»: il codice deve essere come 1234-567 (quattro cifre, trattino, tre o quattro cifre).';
                continue;
            }
            if (isset($exists[$code]) || isset($added[$code])) {
                $err[] = 'Il codice ' . $code . ' esiste già' . (isset($exists[$code]) ? ' (scheda «' . $exists[$code] . '»)' : '') . '.';
                continue;
            }
            $r = self::row($in, $code, $err);
            $added[$code] = true;
            $n = ['code' => $code, 'product' => $slug, 'it' => $r['it'], 'conf' => $r['conf'], 'imb' => $r['imb'], 'pallet' => $r['pallet'], 'kind' => $r['kind']];
            if ($r['en'] !== '') {
                $n['en'] = $r['en'];
            }
            if ($r['ean'] !== '') {
                $n['ean'] = $r['ean'];
            }
            $patch['new'][] = $n;
            $manual['articles'][$code] = ['new'];
        }
        if ($err) {
            return [0, array_values(array_unique($err))];
        }

        // Togliere una riga che era stata solo aggiunta in bozza: si cancella dalla bozza invece di segnarla «tolta».
        $draftNew = array_column($draft['new'], 'code');
        $droppedNew = 0;
        foreach ($patch['removed'] as $i => $r) {
            if (in_array($r['code'], $draftNew, true)) {
                // Già pubblicata: serve il segno «tolta» perché il sito la perda; solo la riga mai pubblicata sparisce senza tracce.
                $published = in_array($r['code'], $pubNew, true);
                $droppedNew++;
                $draft['new'] = array_values(array_filter($draft['new'], static fn ($n) => $n['code'] !== $r['code']));
                unset($draft['articles'][$r['code']], $draft['manual']['articles'][$r['code']]);
                if (!$published) {
                    unset($patch['removed'][$i]);
                }
            }
        }
        $patch['removed'] = array_values($patch['removed']);
        $patch['manual'] = $manual;
        $n = count($patch['articles']) + count($patch['new']) + count($patch['removed']) + (isset($patch['products'][$slug]) ? 1 : 0) + $droppedNew;
        if ($n === 0 && $draft === CatalogPatch::draft($line)) {
            return [0, []];
        }
        Content::saveDraft(CatalogPatch::KIND, $line, CatalogPatch::merge($draft, $patch), $userId);
        return [$n, []];
    }

    /** Codici delle righe aggiunte dal backoffice e già pubblicate (restano nell'elenco `new` della bozza). */
    private static function publishedNew(string $line): array
    {
        $row = Content::find(CatalogPatch::KIND, $line);
        $pub = $row && $row['published'] !== null ? $row['published'] + CatalogPatch::empty() : CatalogPatch::empty();
        return array_column($pub['new'], 'code');
    }

    /** Annulla tutte le modifiche in bozza di una scheda (i valori tornano a quelli pubblicati). */
    public static function revert(string $line, string $slug, ?int $userId): bool
    {
        $cur = self::find($line, $slug);
        if (!$cur) {
            return false;
        }
        $codes = array_column($cur['product']['articles'], 'code');
        $row = Content::find(CatalogPatch::KIND, $line);
        $published = $row && $row['published'] !== null ? $row['published'] + CatalogPatch::empty() : CatalogPatch::empty();
        $dr = CatalogPatch::draft($line);
        $codes = array_merge($codes, array_column(array_filter($dr['removed'], static fn ($r) => $r['product'] === $slug), 'code'));
        $pubCodes = array_merge($codes, array_column($published['new'], 'code'), array_column(array_filter($published['removed'], static fn ($r) => $r['product'] === $slug), 'code'));
        $draft = CatalogPatch::withoutProduct(CatalogPatch::draft($line), $slug, array_unique($pubCodes));
        // Quello che è già sul sito resta: si torna all'ultima versione pubblicata, non al catalogo originale.
        $draft = CatalogPatch::merge($draft, CatalogPatch::onlyProduct($published, $slug, $pubCodes));
        Content::saveDraft(CatalogPatch::KIND, $line, $draft, $userId);
        return true;
    }
}
