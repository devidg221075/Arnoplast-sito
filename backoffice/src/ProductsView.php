<?php
declare(strict_types=1);

namespace Backoffice;

/** Schermate «Prodotti»: elenco con ricerca e pagina di modifica di una scheda. */
final class ProductsView
{
    /** Anteprima: immagine del sito, o un riquadro con le iniziali se manca. */
    public static function thumb(string $image, string $name, string $cls = 'pthumb', string $line = '', string $slug = ''): string
    {
        $e = App::e(...);
        $src = Products::imageUrl($image);
        if ($line !== '' && ProductPhotos::path($line, $slug) !== null) {
            $src = 'index.php?p=product_img&line=' . rawurlencode($line) . '&slug=' . rawurlencode($slug) . '&v=' . ProductPhotos::version($line, $slug);
        }
        return $src !== '' ? '<img class="' . $cls . '" src="' . $e($src) . '" alt="" loading="lazy" width="56" height="56">'
            : '<span class="' . $cls . ' none" aria-hidden="true">' . $e(mb_strtoupper(mb_substr($name, 0, 2))) . '</span>';
    }

    private static function href(string $line, string $family, string $q): string
    {
        return 'index.php?p=products' . ($line !== '' ? '&amp;line=' . rawurlencode($line) : '') . ($family !== '' ? '&amp;family=' . rawurlencode($family) : '')
            . ($q !== '' ? '&amp;q=' . rawurlencode($q) : '');
    }

    public static function list(string $q, string $line, string $family = ''): string
    {
        $e = App::e(...);
        $all = Products::all();
        $lines = [];
        $fams = [];
        foreach ($all as $p) {
            $lines[$p['line']] = ($lines[$p['line']] ?? ['name' => $p['line_name'], 'n' => 0]);
            $lines[$p['line']]['n']++;
            if ($line !== '' && $p['line'] === $line) {
                $fams[$p['family_slug']] = ($fams[$p['family_slug']] ?? ['name' => $p['family'], 'n' => 0]);
                $fams[$p['family_slug']]['n']++;
            }
        }
        if (!isset($lines[$line])) {
            $line = '';
            $family = '';
        }
        if (!isset($fams[$family])) {
            $family = '';
        }
        $h = '<p class="meta">Scegli un prodotto per correggere i testi (italiano e inglese) e le righe della tabella articoli. '
            . 'Le modifiche restano in bozza fino a «Pubblica». <a href="index.php?p=products_csv">Scarica le correzioni fatte a mano (CSV)</a>, per riportarle in InDesign.</p><nav class="chips" aria-label="Catalogo">'
            . '<a class="chip' . ($line === '' ? ' on' : '') . '" href="' . self::href('', '', $q) . '">Tutti (' . count($all) . ')</a>';
        foreach ($lines as $slug => $l) {
            $h .= ' <a class="chip' . ($slug === $line ? ' on' : '') . '" href="' . self::href($slug, '', $q) . '">' . $e($l['name']) . ' (' . $l['n'] . ')</a>';
        }
        $h .= '</nav>';
        if ($fams) {
            $h .= '<nav class="chips" aria-label="Categoria"><a class="chip' . ($family === '' ? ' on' : '') . '" href="' . self::href($line, '', $q) . '">Tutte le categorie</a>';
            foreach ($fams as $slug => $f) {
                $h .= ' <a class="chip' . ($slug === $family ? ' on' : '') . '" href="' . self::href($line, $slug, $q) . '">' . $e($f['name']) . ' (' . $f['n'] . ')</a>';
            }
            $h .= '</nav>';
        }
        $h .= '<form method="get" action="index.php" class="card inline-form"><input type="hidden" name="p" value="products">'
            . '<input type="hidden" name="line" value="' . $e($line) . '"><input type="hidden" name="family" value="' . $e($family) . '">'
            . '<label>Cerca<input type="search" name="q" value="' . $e($q) . '" placeholder="nome o codice articolo"></label> <button class="btn">Cerca</button></form>';
        $byCode = [];
        if ($q !== '') {
            [$cat] = CatalogPatch::effective();
            foreach ($cat['lines'] as $ln) {
                foreach ($ln['families'] as $fam) {
                    foreach ($fam['products'] as $p) {
                        foreach ($p['articles'] as $a) {
                            if (stripos($a['code'], $q) !== false) {
                                $byCode[$p['slug']] = true;
                            }
                        }
                    }
                }
            }
        }
        $n = 0;
        $body = '';
        $last = '';
        foreach ($all as $p) {
            if (($line !== '' && $p['line'] !== $line) || ($family !== '' && $p['family_slug'] !== $family)) {
                continue;
            }
            if ($q !== '' && stripos($p['name'], $q) === false && empty($byCode[$p['slug']])) {
                continue;
            }
            $n++;
            $group = $p['line_name'] . ' › ' . $p['family'];
            if ($group !== $last) {
                $body .= '<tr class="group"><th colspan="4">' . $e($group) . '</th></tr>';
                $last = $group;
            }
            $link = 'index.php?p=product&amp;line=' . $e($p['line']) . '&amp;slug=' . $e($p['slug']);
            $body .= '<tr><td class="pth">' . self::thumb($p['image'], $p['name'], 'pthumb', $p['line'], $p['slug']) . '</td><td><a href="' . $link . '">' . $e($p['name']) . '</a></td>'
                . '<td>' . $p['articles'] . ' articoli</td><td>' . ($p['en'] ? 'inglese ok' : '<span class="status todo">senza nome inglese</span>') . '</td></tr>';
        }
        return $h . '<section class="card"><p class="meta">' . $n . ' prodotti</p>'
            . ($n ? '<table class="list"><tbody>' . $body . '</tbody></table>' : '<p class="empty">Nessun prodotto trovato.</p>') . '</section>';
    }

    /** @param array<string,mixed>|null $raw valori scritti nel modulo se l'ultimo salvataggio non è andato a buon fine */
    public static function edit(array $cur, string $csrf, ?array $raw = null): string
    {
        $e = App::e(...);
        $p = $cur['product'];
        $slug = $p['slug'];
        $url = 'index.php?p=product&amp;line=' . $e($cur['line']) . '&amp;slug=' . $e($slug);
        $feat = $raw['features'] ?? implode("\n", $p['features'] ?? []);
        $featEn = $raw['features_en'] ?? implode("\n", $cur['en']['features_en'] ?? []);
        $nameEn = $raw['name_en'] ?? ($cur['en']['nome_en'] ?? '');
        $h = '<p class="meta"><a href="index.php?p=products">‹ Tutti i prodotti</a> · ' . $e($cur['line_name']) . ' › ' . $e($cur['family']) . '</p>'
            . '<form method="post" action="' . $url . '"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="save">'
            . '<section class="card"><div class="phead">' . self::thumb((string) ($p['image'] ?? ''), (string) ($p['name']['it'] ?? $slug), 'pthumb big', $cur['line'], $slug) . '<h2>' . $e((string) ($p['name']['it'] ?? $slug)) . '</h2></div>'
            . '<div class="grid2"><label>Nome in inglese<input name="name_en" maxlength="120" value="' . $e((string) $nameEn) . '"></label><p class="meta">Il nome italiano si cambia dal catalogo (IDML).</p></div>'
            . '<div class="grid2"><label>Caratteristiche in italiano (un punto per riga)<textarea name="features" rows="7">' . $e((string) $feat) . '</textarea></label>'
            . '<label>Caratteristiche in inglese (un punto per riga)<textarea name="features_en" rows="7">' . $e((string) $featEn) . '</textarea></label></div></section>'
            . '<section class="card"><h2>Tabella articoli</h2><p class="meta">Correggi i valori nelle caselle. Spunta «togli» per eliminare una riga; in fondo puoi aggiungerne di nuove. '
            . 'Le descrizioni inglesi vuote restano come sono.</p>'
            . '<div class="table-scroll"><table class="list qtable ptable"><thead><tr><th>Codice</th><th>Descrizione italiano</th><th>Descrizione inglese</th><th>Conf.</th><th>Box</th><th>Pallet</th><th>EAN</th><th>Tipo</th><th>Togli</th></tr></thead><tbody>';
        foreach ($p['articles'] as $a) {
            $c = $a['code'];
            $v = $raw['row'][$c] ?? null;
            $get = static fn (string $f, mixed $d): string => $e((string) ($v[$f] ?? $d));
            $h .= '<tr><td><code>' . $e($c) . '</code></td>'
                . '<td><input name="row[' . $e($c) . '][it]" value="' . $get('it', $a['description']['it'] ?? '') . '" maxlength="200" required></td>'
                . '<td><input name="row[' . $e($c) . '][en]" value="' . $get('en', $cur['art_en'][$c] ?? '') . '" maxlength="200"></td>'
                . '<td><input class="n" name="row[' . $e($c) . '][conf]" value="' . $get('conf', $a['conf'] ?? '') . '" inputmode="numeric"></td>'
                . '<td><input class="n" name="row[' . $e($c) . '][imb]" value="' . $get('imb', $a['imb'] ?? '') . '" inputmode="numeric"></td>'
                . '<td><input class="n" name="row[' . $e($c) . '][pallet]" value="' . $get('pallet', $a['pallet'] ?? '') . '" inputmode="numeric"></td>'
                . '<td><input class="n ean" name="row[' . $e($c) . '][ean]" value="' . $get('ean', $a['ean'] ?? '') . '" inputmode="numeric" maxlength="13"></td>'
                . '<td>' . self::kindSelect('row[' . $c . '][kind]', (string) ($v['kind'] ?? $a['kind'] ?? 'article')) . '</td>'
                . '<td><input type="checkbox" name="row[' . $e($c) . '][remove]" value="1" aria-label="Togli la riga ' . $e($c) . '"></td></tr>';
        }
        $h .= '</tbody></table></div><h3>Aggiungi righe</h3><div class="table-scroll"><table class="list qtable ptable"><tbody>';
        for ($i = 0; $i < Products::NEW_ROWS; $i++) {
            $v = $raw['new'][$i] ?? [];
            $get = static fn (string $f): string => $e((string) ($v[$f] ?? ''));
            $h .= '<tr><td><input name="new[' . $i . '][code]" value="' . $get('code') . '" placeholder="1234-567" maxlength="12"></td>'
                . '<td><input name="new[' . $i . '][it]" value="' . $get('it') . '" placeholder="Descrizione italiano" maxlength="200"></td>'
                . '<td><input name="new[' . $i . '][en]" value="' . $get('en') . '" placeholder="Descrizione inglese" maxlength="200"></td>'
                . '<td><input class="n" name="new[' . $i . '][conf]" value="' . $get('conf') . '" placeholder="Conf." inputmode="numeric"></td>'
                . '<td><input class="n" name="new[' . $i . '][imb]" value="' . $get('imb') . '" placeholder="Box" inputmode="numeric"></td>'
                . '<td><input class="n" name="new[' . $i . '][pallet]" value="' . $get('pallet') . '" placeholder="Pallet" inputmode="numeric"></td>'
                . '<td><input class="n ean" name="new[' . $i . '][ean]" value="' . $get('ean') . '" placeholder="EAN" inputmode="numeric" maxlength="13"></td>'
                . '<td>' . self::kindSelect('new[' . $i . '][kind]', (string) ($v['kind'] ?? 'article')) . '</td></tr>';
        }
        $h .= '</tbody></table></div><button class="btn">Salva bozza</button></section></form>'
            . self::photo($cur, $csrf, $url)
            . '<form method="post" action="' . $url . '" class="inline-form"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="revert">'
            . '<p class="meta">«Annulla le modifiche di questo prodotto» riporta testi e tabella all\'ultima versione pubblicata sul sito (se non hai mai pubblicato, a quella dei cataloghi). Cancella anche le correzioni di questo prodotto arrivate dal confronto con gli IDML e non ancora pubblicate.</p>'
            . '<button class="btn secondary">Annulla le modifiche di questo prodotto</button></form>';
        return $h;
    }

    /** Riquadro «Foto del prodotto»: foto attuale e caricamento di una nuova. */
    private static function photo(array $cur, string $csrf, string $url): string
    {
        $e = App::e(...);
        $line = $cur['line'];
        $slug = $cur['product']['slug'];
        $st = ProductPhotos::status($line, $slug);
        $own = ProductPhotos::path($line, $slug) !== null;
        $note = match (true) {
            $st === Content::NEW => 'Foto caricata, ancora in bozza: arriva sul sito con «Pubblica».',
            $st === Content::CHANGED => 'Foto sostituita, ancora in bozza: arriva sul sito con «Pubblica».',
            $own => 'Questa foto è quella caricata dal backoffice e già pubblicata.',
            default => 'Ora il sito usa la foto ricavata dal catalogo PDF.',
        };
        return '<section class="card"><h2>Foto del prodotto</h2><div class="phead">'
            . self::thumb((string) ($cur['product']['image'] ?? ''), (string) ($cur['product']['name']['it'] ?? $slug), 'pthumb huge', $line, $slug)
            . '<p class="meta">' . $e($note) . '</p></div>'
            . '<form method="post" action="' . $url . '" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="photo">'
            . '<label>Nuova foto (JPG, PNG o WebP, almeno ' . ProductPhotos::MIN_SIDE . ' pixel sul lato lungo, fino a 10 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>'
            . '<p class="meta">Usa una foto del cliente, su fondo bianco o trasparente. Viene ridotta a ' . ProductPhotos::MAX_SIDE . ' pixel al massimo e sostituisce quella dei cataloghi PDF; il sito la mostra nelle schede e nella pagina del prodotto dopo «Pubblica».</p>'
            . '<button class="btn">Carica la foto</button></form>'
            . ($st === Content::NEW ? '<form method="post" action="' . $url . '" class="inline-form"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="photo_discard">'
                . '<button class="btn secondary">Annulla la foto caricata</button></form>' : '')
            . '</section>';
    }

    private static function kindSelect(string $name, string $sel): string
    {
        $e = App::e(...);
        $o = '';
        foreach (Products::KINDS as $k => $label) {
            $o .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . $e($label) . '</option>';
        }
        return '<select name="' . $e($name) . '">' . $o . '</select>';
    }
}
