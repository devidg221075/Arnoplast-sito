<?php
// Prova delle schede prodotto: elenco, modifica di testi e righe, righe nuove e tolte, errori, annulla, pubblicazione.
// Uso: php backoffice/tests/products_test.php
declare(strict_types=1);
define('BACKOFFICE_TESTING', true);
require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, CatalogPatch, Content, ProductPhotos, Products, ProductsView, Publisher};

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

// Togliere una riga nuova ancora in bozza: sparisce senza lasciare tracce.
$g = $form($z);
$g['row']['9999-001']['remove'] = '1';
[$n, $err] = Products::save($line, $slug, $g, 1);
$d = CatalogPatch::draft($line);
check(!$err && !in_array('9999-001', array_column($d['new'], 'code'), true) && !in_array('9999-001', array_column(Products::find($line, $slug)['product']['articles'], 'code'), true)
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

echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
