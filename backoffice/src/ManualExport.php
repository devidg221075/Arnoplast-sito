<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Elenco delle correzioni fatte a mano dalla scheda prodotto (valori attuali), in CSV per Excel:
 * serve per riportarle nei file InDesign, così il prossimo IDML non le contraddice.
 */
final class ManualExport
{
    private const HEAD = ['Catalogo', 'Prodotto', 'Codice', 'Campo', 'Valore attuale', 'Stato'];
    private const FIELDS = ['it' => 'Descrizione italiana', 'en' => 'Descrizione inglese', 'conf' => 'Confezione', 'imb' => 'Box', 'pallet' => 'Pallet', 'ean' => 'EAN', 'kind' => 'Tipo',
        'features' => 'Caratteristiche italiane', 'features_en' => 'Caratteristiche inglesi', 'name_en' => 'Nome inglese'];

    /** @return list<list<string>> */
    public static function rows(): array
    {
        [$cat, $enP, $enA] = CatalogPatch::effective();
        $idx = [];   // codice => [articolo, scheda, nome scheda]
        $prod = [];  // slug => [scheda, nome catalogo]
        $lines = [];
        foreach ($cat['lines'] as $ln) {
            $lines[$ln['slug']] = (string) ($ln['name']['it'] ?? $ln['slug']);
            foreach ($ln['families'] as $fam) {
                foreach ($fam['products'] as $p) {
                    $prod[$p['slug']] = [$p, $lines[$ln['slug']]];
                    foreach ($p['articles'] as $a) {
                        $idx[$a['code']] = [$a, $p, $lines[$ln['slug']]];
                    }
                }
            }
        }
        $out = [];
        foreach (Content::all(CatalogPatch::KIND) as $r) {
            if ($r['deleted']) {
                continue;
            }
            $patch = $r['draft'] + CatalogPatch::empty();
            $state = Content::status($r) === Content::LIVE ? 'pubblicata' : 'in bozza';
            foreach ($patch['manual']['articles'] ?? [] as $code => $fields) {
                if (!isset($idx[$code])) {
                    continue;
                }
                [$a, $p, $line] = $idx[$code];
                foreach ($fields as $f) {
                    if ($f === 'new') {
                        $out[] = [$line, (string) ($p['name']['it'] ?? $p['slug']), (string) $code, 'Riga aggiunta alla scheda', (string) ($a['description']['it'] ?? ''), $state];
                        continue;
                    }
                    $v = match ($f) {
                        'it' => $a['description']['it'] ?? '', 'en' => $enA['tradotti_da_noi'][$code] ?? $enA['articoli'][$code] ?? '',
                        default => $a[$f] ?? '',
                    };
                    $out[] = [$line, (string) ($p['name']['it'] ?? $p['slug']), (string) $code, self::FIELDS[$f] ?? $f, (string) $v, $state];
                }
            }
            foreach ($patch['manual']['products'] ?? [] as $slug => $fields) {
                if (!isset($prod[$slug])) {
                    continue;
                }
                [$p, $line] = $prod[$slug];
                foreach ($fields as $f) {
                    $v = match ($f) {
                        'features' => implode(' / ', $p['features'] ?? []), 'features_en' => implode(' / ', $enP['prodotti'][$slug]['features_en'] ?? []),
                        default => (string) ($enP['prodotti'][$slug]['nome_en'] ?? ''),
                    };
                    $out[] = [$line, (string) ($p['name']['it'] ?? $slug), '', self::FIELDS[$f] ?? $f, $v, $state];
                }
            }
            foreach ($patch['removed'] ?? [] as $x) {
                $out[] = [$lines[$r['item_id']] ?? (string) $r['item_id'], (string) ($prod[$x['product']][0]['name']['it'] ?? $x['product']), (string) $x['code'], 'Riga tolta dalla scheda', '', $state];
            }
        }
        return $out;
    }

    /** Una cella che inizia con = + - @ sarebbe una formula in Excel: si neutralizza con un apostrofo. */
    private static function cell(string $v): string
    {
        $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $v);
        return preg_match('~^[=+\-@\t\r]~', $v) ? "'" . $v : $v;
    }

    /** CSV per Excel italiano: UTF-8 con BOM, punto e virgola. */
    public static function csv(): string
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach (array_merge([self::HEAD], self::rows()) as $row) {
            fputcsv($fh, array_map(self::cell(...), $row), ';', '"', '');
        }
        rewind($fh);
        $s = (string) stream_get_contents($fh);
        fclose($fh);
        return $s;
    }
}
