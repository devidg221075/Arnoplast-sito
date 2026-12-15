<?php
// Prova delle schede prodotto: elenco, modifica di testi e righe, righe nuove e tolte, errori, annulla, pubblicazione.
// Uso: php backoffice/tests/products_test.php
declare(strict_types=1);
define('BACKOFFICE_TESTING', true);
require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, CatalogDiff, CatalogPatch, ManualExport, Content, ProductPhotos, Products, ProductsView, Publisher};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-prod-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret', 'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite']]);

$all = Products::all();
check(count($all) > 100 && Products::count() === count($all), count($all) . ' prodotti in elenco');
check(Auth::canOpen(['role' => 'admin'], 'product') && !Auth::canOpen(['role' => 'redattore'], 'products') && !Auth::canOpen(['role' => 'redattore'], 'product'), 'solo l\'amministratore apre i prodotti');

$p0 = null;
foreach ($all as $x) {
    if ($x['articles'] >= 3 && $x['en']) {
        $p0 = $x;
        break;
    }
}
$line = $p0['line'];
$slug = $p0['slug'];
$cur = Products::find($line, $slug);
$arts = $cur['product']['articles'];
$c1 = $arts[0]['code'];
$c2 = $arts[1]['code'];
$form = static function (array $cur): array {
    $row = [];
    foreach ($cur['product']['articles'] as $a) {
        $row[$a['code']] = ['it' => $a['description']['it'], 'en' => $cur['art_en'][$a['code']] ?? '', 'conf' => (string) ($a['conf'] ?? ''), 'imb' => (string) ($a['imb'] ?? ''),
            'pallet' => (string) ($a['pallet'] ?? ''), 'ean' => (string) ($a['ean'] ?? ''), 'kind' => $a['kind'] ?? 'article'];
    }
    return ['features' => implode("\n", $cur['product']['features'] ?? []), 'features_en' => implode("\n", $cur['en']['features_en'] ?? []),
        'name_en' => $cur['en']['nome_en'] ?? '', 'row' => $row, 'new' => []];
};

// Modulo non cambiato: niente bozza.
[$n, $err] = Products::save($line, $slug, $form($cur), 1);
check($n === 0 && !$err && Content::find(CatalogPatch::KIND, $line) === null, 'modulo invariato: nessuna bozza');

// Modifiche di testo e di una riga.
$f = $form($cur);
$f['features'] .= "\nPunto nuovo di prova";
$f['name_en'] = 'Prova inglese';
$f['row'][$c1]['it'] = 'Descrizione corretta a mano';
$f['row'][$c1]['en'] = 'Hand corrected description';
$f['row'][$c1]['pallet'] = '1234';
$f['row'][$c2]['kind'] = 'spare';
[$n, $err] = Products::save($line, $slug, $f, 1);
check($n === 3 && !$err, 'tre modifiche in bozza (scheda e due righe)');
$new = Products::find($line, $slug);
$a1 = $new['product']['articles'][0];
check(in_array('Punto nuovo di prova', $new['product']['features'], true) && $new['en']['nome_en'] === 'Prova inglese', 'testi della scheda applicati');
check($a1['description']['it'] === 'Descrizione corretta a mano' && $a1['pallet'] === 1234 && $new['art_en'][$c1] === 'Hand corrected description', 'riga corretta: italiano, inglese, pallet');
check($new['product']['articles'][1]['kind'] === 'spare', 'tipo cambiato');
$d = CatalogPatch::draft($line);
check(isset($d['manual']['articles'][$c1]) && in_array('pallet', $d['manual']['articles'][$c1], true) && in_array('features', $d['manual']['products'][$slug], true), 'campi corretti a mano segnati');

// Errori: niente viene salvato.
$bad = $form($new);
$bad['row'][$c1]['ean'] = '1234567890123';
$bad['row'][$c2]['conf'] = '-5';
$bad['row'][$arts[2]['code']]['it'] = '';
$bad['new'][0] = ['code' => $c1, 'it' => 'doppio', 'kind' => 'article'];
$bad['new'][1] = ['code' => 'abc', 'it' => 'codice storto', 'kind' => 'article'];
$before = CatalogPatch::draft($line);
[$n, $err] = Products::save($line, $slug, $bad, 1);
check($n === 0 && count($err) >= 5 && CatalogPatch::draft($line) === $before, count($err) . ' errori e bozza invariata');

// EAN valido, riga nuova, riga tolta.
$ok = $form($new);
$ean = '8056106290001';
$s = 0;
for ($i = 0; $i < 12; $i++) {
    $s += (int) $ean[$i] * ($i % 2 === 0 ? 1 : 3);
}
$ean = substr($ean, 0, 12) . ((10 - $s % 10) % 10);
check(Products::eanValid($ean) && !Products::eanValid('1234567890123'), 'controllo EAN');
$ok['row'][$c1]['ean'] = $ean;
$ok['row'][$arts[2]['code']]['remove'] = '1';
$ok['new'][0] = ['code' => '9999-001', 'it' => 'Riga nuova di prova', 'en' => 'New test row', 'conf' => '10', 'imb' => '20', 'pallet' => '', 'ean' => '', 'kind' => 'article'];
$ok['new'][1] = ['code' => '', 'it' => '', 'kind' => 'article'];
[$n, $err] = Products::save($line, $slug, $ok, 1);
check(!$err && $n >= 3, 'EAN, riga nuova e riga tolta salvati');
$z = Products::find($line, $slug);
$codes = array_column($z['product']['articles'], 'code');
check(!in_array($arts[2]['code'], $codes, true) && end($codes) === '9999-001' && $z['art_en']['9999-001'] === 'New test row', 'riga tolta sparita, riga nuova in fondo con l\'inglese');
check($z['product']['articles'][0]['ean'] === $ean, 'EAN scritto');

// Correggere una riga nuova non ancora pubblicata: la modifica non si perde.
$g = $form($z);
$g['row']['9999-001']['it'] = 'Riga nuova corretta';
$g['row']['9999-001']['pallet'] = '77';
[$n, $err] = Products::save($line, $slug, $g, 1);
$z2 = Products::find($line, $slug);
$nr = array_values(array_filter($z2['product']['articles'], static fn ($a) => $a['code'] === '9999-001'))[0] ?? [];
check(!$err && $n >= 1 && ($nr['description']['it'] ?? '') === 'Riga nuova corretta' && ($nr['pallet'] ?? null) === 77 && count(CatalogPatch::draft($line)['new']) === 1, 'riga nuova non pubblicata: la correzione si applica');

// Togliere una riga nuova ancora in bozza: sparisce senza lasciare tracce.
$g = $form($z);
$g['row']['9999-001']['remove'] = '1';
[$n, $err] = Products::save($line, $slug, $g, 1);
$d = CatalogPatch::draft($line);
check(!$err && $n >= 1 && !in_array('9999-001', array_column($d['new'], 'code'), true) && !in_array('9999-001', array_column(Products::find($line, $slug)['product']['articles'], 'code'), true)
    && !in_array(['product' => $slug, 'code' => '9999-001'], $d['removed'], true), 'riga nuova tolta: cancellata dalla bozza');

// Il codice di un'altra scheda non si può riusare.
$other = null;
foreach ($all as $x) {
    if ($x['slug'] !== $slug) {
        $other = Products::find($x['line'], $x['slug']);
        break;
    }
}
$h = $form(Products::find($line, $slug));
$h['new'][0] = ['code' => $other['product']['articles'][0]['code'], 'it' => 'x', 'kind' => 'article'];
[$n, $err] = Products::save($line, $slug, $h, 1);
check($n === 0 && $err && str_contains($err[0], 'esiste già'), 'codice già usato da un\'altra scheda rifiutato');

// Pubblicazione: la patch finisce nei file.
[$cat, $enP, $enA] = CatalogPatch::apply(...CatalogPatch::base(), ...[$line, CatalogPatch::draft($line)]);
$found = null;
foreach ($cat['lines'] as $ln) {
    foreach ($ln['families'] as $fam) {
        foreach ($fam['products'] as $pp) {
            if ($pp['slug'] === $slug) {
                $found = $pp;
            }
        }
    }
}
check($found && count($found['articles']) === count($arts) - 1 && $enP['prodotti'][$slug]['nome_en'] === 'Prova inglese' && $enA['articoli'][$c1] === 'Hand corrected description', 'patch applicata ai file: righe, nome inglese, descrizione inglese');
check(CatalogPatch::apply($cat, $enP, $enA, $line, CatalogPatch::draft($line)) == [$cat, $enP, $enA], 'applicare due volte non cambia nulla');

// Vista.
$html = ProductsView::edit(Products::find($line, $slug), 'tok');
check(str_contains($html, 'pthumb big'), 'anteprima nella scheda');
check(str_contains($html, 'name="row[' . $c1 . '][it]"') && substr_count($html, 'name="new[') >= Products::NEW_ROWS * 7 && str_contains($html, 'Salva bozza'), 'pagina della scheda con tabella e righe nuove');
check(str_contains(ProductsView::list('', $line), $slug) && !str_contains(ProductsView::list('zzzzzz-nessuno', ''), 'index.php?p=product&amp;line='), 'elenco e ricerca');
check(str_contains(ProductsView::list($c1, ''), 'slug=' . $slug), 'ricerca per codice articolo');

// Schede per catalogo e per categoria, anteprima.
$byLine = ProductsView::list('', 'garden');
check(str_contains($byLine, 'Garden (56)') && str_contains($byLine, 'Tutte le categorie') && !str_contains($byLine, 'copripalo-prisma') && str_contains($byLine, 'Testine'), 'filtro per catalogo: solo Garden, con le sue categorie');
$byFam = ProductsView::list('', 'agricoltura', 'copripalo');
check(str_contains($byFam, 'slug=copripalo-prisma') && !str_contains($byFam, 'slug=moschettone') && substr_count($byFam, 'Placchette') === 1, 'filtro per categoria');
check(str_contains(ProductsView::list('', 'olive'), 'Raccolta olive (9)') && str_contains(ProductsView::list('', 'inesistente'), 'Tutti (168)'), 'catalogo sconosciuto: torna a tutti');
check(str_contains(ProductsView::thumb('', 'Copripalo'), 'none') && Products::imageUrl('images/a.jpg') === '' , 'senza assets_url: riquadro con le iniziali');

// --- Conflitti con un nuovo IDML e CSV delle correzioni a mano
// Stato della bozza: corretto a mano c1 (it, pallet), c2 (tipo), scheda (nome inglese, caratteristiche); riga tolta e riga nuova più sotto.
$draftNow = CatalogPatch::draft($line);
$ok2 = $form(Products::find($line, $slug));
$ok2['row'][$arts[2]['code']]['remove'] = '1';
$ok2['new'][0] = ['code' => '9999-002', 'it' => 'Riga aggiunta a mano', 'kind' => 'article'];
check(Products::save($line, $slug, $ok2, 1)[1] === [], 'riga tolta e riga aggiunta per il controllo dei conflitti');
$draftNow = CatalogPatch::draft($line);
$rep = [
    'changed' => [['code' => $c1, 'product' => $slug, 'field' => 'descrizione', 'old' => 'Descrizione corretta a mano', 'new' => 'Descrizione IDML'],
        ['code' => $arts[3]['code'], 'product' => $slug, 'field' => 'descrizione', 'old' => 'a', 'new' => 'b']],
    'dati' => [['code' => $c1, 'product' => $slug, 'field' => 'pallet', 'old' => '1234', 'new' => '640', 'val' => 640], ['code' => $c1, 'product' => $slug, 'field' => 'conf', 'old' => '40', 'new' => '50', 'val' => 50]],
    'desc_en' => [['code' => $c1, 'it' => 'x', 'old' => 'Hand corrected description', 'new' => 'IDML english']],
    'new' => [['code' => $arts[2]['code'], 'it' => 'riga tolta di nuovo nell\'IDML', 'en' => null, 'conf' => 1, 'imb' => 1, 'ean' => '', 'kind' => 'article', 'product' => $slug],
        ['code' => '7777-777', 'it' => 'davvero nuova', 'en' => null, 'conf' => 1, 'imb' => 1, 'ean' => '', 'kind' => 'article', 'product' => $slug]],
    'feat_changed' => [['product' => $slug, 'old' => ['a'], 'new' => ['b']]],
    'prod_en' => [['product' => $slug, 'name_old' => 'Prova inglese', 'name_new' => 'Nome IDML', 'feat_old' => [], 'feat_new' => null]],
];
$m = new ReflectionMethod(CatalogDiff::class, 'conflicts');
$res = $m->invoke(null, $rep, $draftNow);
$what = array_column($res['conflicts'], 'what');
check(count($res['changed']) === 1 && $res['changed'][0]['code'] === $arts[3]['code'], 'descrizione corretta a mano: conflitto; l\'altra proposta resta');
check(count($res['dati']) === 1 && $res['dati'][0]['field'] === 'conf', 'pallet corretto a mano: conflitto; la confezione no');
check($res['desc_en'] === [] && in_array('Descrizione inglese', $what, true) && in_array('Riga tolta a mano dalla scheda', $what, true), 'inglese a mano e riga tolta a mano: conflitti');
check(count($res['new']) === 1 && $res['new'][0]['code'] === '7777-777', 'articolo davvero nuovo resta proposto');
check($res['feat_changed'] === [] && $res['prod_en'] === [] && in_array('Nome inglese', $what, true) && in_array('Caratteristiche italiane', $what, true), 'scheda: nome inglese e caratteristiche a mano in conflitto');
check(count($res['conflicts']) === 6, count($res['conflicts']) . ' conflitti in tutto');
$none = $m->invoke(null, $rep, CatalogPatch::empty());
check($none['conflicts'] === [] && count($none['changed']) === 2 && count($none['new']) === 2, 'senza correzioni a mano: nessun conflitto, tutto come prima');
check(str_contains(Backoffice\CatalogView::report($res + ['rows' => 1, 'distinct' => 1, 'known' => 1, 'gone' => [], 'ean' => 0, 'cards' => 0, 'products' => 1, 'feat_same' => 0, 'problems' => [], 'card_problems' => [], 'product_names' => [$slug => 'Prodotto']], 'tok', $line), 'Conflitti con le tue correzioni a mano (6)'), 'schermata del confronto con i conflitti');

$csv = ManualExport::csv();
check(str_starts_with($csv, "\xEF\xBB\xBFCatalogo;Prodotto;Codice;Campo;\"Valore attuale\";Stato") && str_contains($csv, 'Descrizione corretta a mano') && str_contains($csv, 'Riga aggiunta alla scheda') && str_contains($csv, 'Riga tolta dalla scheda') && str_contains($csv, 'in bozza'), 'CSV: intestazione, descrizione, riga aggiunta, riga tolta');
$f2 = $form(Products::find($line, $slug));
$f2['row'][$c2]['it'] = '=SOMMA(A1:A2)';
Products::save($line, $slug, $f2, 1);
check(str_contains(ManualExport::csv(), "'=SOMMA(A1:A2)") && !str_contains(ManualExport::csv(), ";=SOMMA"), 'CSV: le formule sono neutralizzate');
check(Auth::canOpen(['role' => 'admin'], 'products_csv') && !Auth::canOpen(['role' => 'redattore'], 'products_csv'), 'CSV solo per l\'amministratore');
Products::revert($line, $slug, 1);

// --- Foto del prodotto
ProductPhotos::useDir($work . '/foto');
$mk = static function (int $w, int $h, string $type, string $name) use ($work): array {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
    $f = $work . '/' . $name;
    match ($type) { 'jpg' => imagejpeg($im, $f), 'png' => imagepng($im, $f), 'webp' => imagewebp($im, $f), default => file_put_contents($f, 'non sono un\'immagine') };
    return ['name' => $name, 'tmp_name' => $f, 'size' => filesize($f), 'error' => UPLOAD_ERR_OK];
};
check(ProductPhotos::save($line, $slug, ['error' => UPLOAD_ERR_NO_FILE], 1) !== null, 'nessun file: errore');
check(str_contains((string) ProductPhotos::save($line, $slug, $mk(300, 300, 'jpg', 'piccola.jpg'), 1), 'piccola'), 'foto troppo piccola rifiutata');
check(str_contains((string) ProductPhotos::save($line, $slug, $mk(10, 10, 'txt', 'falsa.jpg'), 1), 'JPG, PNG o WebP'), 'file che non è un\'immagine rifiutato');
check(ProductPhotos::save('../x', $slug, $mk(800, 800, 'jpg', 'a.jpg'), 1) === 'Prodotto non valido.', 'nome di linea non valido rifiutato');
check(ProductPhotos::pending() === 0 && ProductPhotos::path($line, $slug) === null, 'dopo gli errori nessuna foto in bozza');
check(ProductPhotos::save($line, $slug, $mk(3000, 1500, 'jpg', 'grande.jpg'), 1) === null, 'foto JPG caricata');
$png = ProductPhotos::path($line, $slug);
$info = getimagesize($png);
check($info[2] === IMAGETYPE_PNG && $info[0] === 2000 && $info[1] === 1000, 'convertita in PNG e ridotta a 2000 px');
check(ProductPhotos::status($line, $slug) === Content::NEW && Publisher::pending()['Foto prodotti'] === 1, 'foto in bozza e tra le cose da pubblicare');
$v1 = ProductPhotos::version($line, $slug);
check(ProductPhotos::save($line, $slug, $mk(900, 900, 'webp', 'nuova.webp'), 1) === null && ProductPhotos::version($line, $slug) !== $v1 && getimagesize($png)[0] === 900, 'sostituzione con WebP: stesso file, versione nuova');
$thumb = ProductsView::thumb('images/x.jpg', 'Prova', 'pthumb', $line, $slug);
check(str_contains($thumb, 'p=product_img') && str_contains($thumb, 'v=' . ProductPhotos::version($line, $slug)), 'anteprima dalla foto caricata');
check(str_contains(ProductsView::edit(Products::find($line, $slug), 'tok'), 'Carica la foto') && str_contains(ProductsView::edit(Products::find($line, $slug), 'tok'), 'Annulla la foto caricata'), 'riquadro foto nella scheda');
$readRepo = static fn (string $p): ?string => is_file(dirname(__DIR__, 2) . '/' . $p) ? (string) file_get_contents(dirname(__DIR__, 2) . '/' . $p) : null;
$files = Publisher::files($readRepo);
$repo = 'content/photos/prodotti/' . $line . '/' . $slug . '.png';
check(isset($files[$repo]) && $files[$repo] === file_get_contents($png), 'Pubblica scrive la foto nel repository, un nome fisso per scheda');
Content::publishAll(ProductPhotos::KIND);
check(ProductPhotos::pending() === 0 && !isset(Publisher::files($readRepo)[$repo]) && !ProductPhotos::discard($line, $slug, 1), 'dopo la pubblicazione: niente da pubblicare, la foto pubblicata non si annulla');
$other = $all[1];
ProductPhotos::save($other['line'], $other['slug'], $mk(800, 800, 'png', 'b.png'), 1);
check(ProductPhotos::discard($other['line'], $other['slug'], 1) && ProductPhotos::path($other['line'], $other['slug']) === null && ProductPhotos::pending() === 0, 'foto non pubblicata: annullabile, file e bozza spariscono');
check(Auth::canOpen(['role' => 'admin'], 'product_img') && !Auth::canOpen(['role' => 'redattore'], 'product_img'), 'anteprima foto solo per l\'amministratore');

// Annulla le modifiche del prodotto.
check(Products::revert($line, $slug, 1), 'annulla');
$r = Products::find($line, $slug);
check(count($r['product']['articles']) === count($arts) && $r['product']['articles'][0]['description']['it'] === $arts[0]['description']['it'] && ($r['en']['nome_en'] ?? '') === ($cur['en']['nome_en'] ?? ''), 'dopo l\'annulla la scheda è com\'era');

// Annulla dopo una pubblicazione: si torna alla versione pubblicata, non al catalogo.
$f = $form($cur);
$f['row'][$c1]['it'] = 'Versione pubblicata';
Products::save($line, $slug, $f, 1);
Content::publishAll(CatalogPatch::KIND);
$f['row'][$c1]['it'] = 'Versione solo in bozza';
Products::save($line, $slug, $f, 1);
Products::revert($line, $slug, 1);
$r = Products::find($line, $slug);
check($r['product']['articles'][0]['description']['it'] === 'Versione pubblicata', 'annulla dopo la pubblicazione: resta la versione pubblicata');

// Righe aggiunte e già pubblicate: le modifiche successive vanno come correzioni normali, la rimozione lascia il segno «tolta».
$f = $form(Products::find($line, $slug));
$f['new'] = [['code' => '9999-002', 'it' => 'Riga da pubblicare', 'en' => '', 'conf' => '1', 'imb' => '1', 'pallet' => '1', 'ean' => '', 'kind' => 'article']];
[$n, $err] = Products::save($line, $slug, $f, 1);
check(!$err && $n >= 1, 'riga nuova aggiunta');
Content::publishAll(CatalogPatch::KIND);
$g = $form(Products::find($line, $slug));
$g['row']['9999-002']['it'] = 'Riga pubblicata corretta';
[$n, $err] = Products::save($line, $slug, $g, 1);
$d = CatalogPatch::draft($line);
check(!$err && ($d['articles']['9999-002']['it'] ?? '') === 'Riga pubblicata corretta', 'riga già pubblicata: la correzione va in `articles`, dove il sito la applica');
[$cat, $enP, $enA] = [json_decode(file_get_contents(dirname(__DIR__, 2) . '/data/catalog.json'), true), json_decode(file_get_contents(dirname(__DIR__, 2) . '/data/en_prodotti.json'), true), json_decode(file_get_contents(dirname(__DIR__, 2) . '/data/en_articoli.json'), true)];
$base = CatalogPatch::apply($cat, $enP, $enA, $line, ['new' => $d['new']] + CatalogPatch::empty());      // la riga è ormai nel repository
$after = CatalogPatch::apply($base[0], $base[1], $base[2], $line, $d);
$txt = '';
foreach ($after[0]['lines'] as $ln) { foreach ($ln['families'] as $fam) { foreach ($fam['products'] as $pp) { foreach ($pp['articles'] as $a) { if ($a['code'] === '9999-002') { $txt = $a['description']['it']; } } } } }
check($txt === 'Riga pubblicata corretta', 'sul sito la riga pubblicata mostra la correzione');
$g = $form(Products::find($line, $slug));
$g['row']['9999-002']['remove'] = '1';
Products::save($line, $slug, $g, 1);
$d = CatalogPatch::draft($line);
check(in_array('9999-002', array_column($d['removed'], 'code'), true), 'riga già pubblicata tolta: resta il segno «tolta»');
Products::revert($line, $slug, 1);
$back = array_values(array_filter(Products::find($line, $slug)['product']['articles'], static fn ($a) => $a['code'] === '9999-002'));
check(count($back) === 1 && $back[0]['description']['it'] === 'Riga da pubblicare', 'annulla: la riga tolta torna, con il testo pubblicato (non la correzione in bozza)');

echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
