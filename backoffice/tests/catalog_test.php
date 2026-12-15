<?php
// Prova del confronto con gli IDML del catalogo: lettura tabelle, schede prodotto, differenze, file non validi.
// Uso: php backoffice/tests/catalog_test.php
declare(strict_types=1);
define('BACKOFFICE_TESTING', true);
require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, CatalogDiff, CatalogPatch, CatalogView, Content, Idml, Publisher};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-cat-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret', 'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite']]);

function story(array $rows, array $head = ['Cod. EAN', 'Art.', 'Descrizione', 'Conf.', 'Box']): string
{
    $c = '';
    foreach ($head as $i => $h) {
        $c .= '<Cell Name="' . $i . ':0"><Content>' . $h . '</Content></Cell>';
    }
    foreach ($rows as $r => $row) {
        foreach ($row as $i => $v) {
            $c .= '<Cell Name="' . $i . ':' . ($r + 1) . '"><Content>' . $v . '</Content></Cell>';
        }
    }
    return '<Story><Table ColumnCount="' . count($head) . '" BodyRowCount="' . count($rows) . '">' . $c . '</Table></Story>';
}
function frame(string $story, int $x, int $y): string
{
    return '<TextFrame ParentStory="' . $story . '" ItemTransform="1 0 0 1 ' . $x . ' ' . $y . '"><Properties><PathGeometry><GeometryPathType><PathPointArray>'
        . '<PathPointType Anchor="0 0"/><PathPointType Anchor="100 50"/></PathPointArray></GeometryPathType></PathGeometry></Properties></TextFrame>';
}
function paras(string ...$p): string
{
    return '<Story><CharacterStyleRange><Content>' . implode('</Content><Br/><Content>', $p) . '</Content></CharacterStyleRange></Story>';
}
/** IDML finto: una pagina con titolo, caratteristiche e una tabella articoli. */
function makeIdml(string $path, string $title, array $feats, array $rows): string
{
    $z = new ZipArchive();
    $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('designmap.xml', '<Document><idPkg:Spread xmlns:idPkg="x" src="Spreads/Spread_a.xml"/></Document>');
    $z->addFromString('Spreads/Spread_a.xml', '<idPkg:Spread xmlns:idPkg="x"><Spread><Page Name="9" ItemTransform="1 0 0 1 0 0" GeometricBounds="0 0 800 600"/>'
        . frame('t1', 10, 10) . frame('f1', 10, 100) . frame('tb', 10, 200) . '</Spread></idPkg:Spread>');
    $z->addFromString('Stories/Story_t1.xml', paras($title));
    $z->addFromString('Stories/Story_f1.xml', paras(...$feats));
    $z->addFromString('Stories/Story_tb.xml', story($rows));
    $z->close();
    return $path;
}

// --- Lettura di un IDML
$it = makeIdml($work . '/it.idml', 'Testina Stilo', ['CARATTERISTICHE', 'Resistente', 'Leggera'],
    [['8025721033412', '1104-0501', 'Testina Stilo blister', '', '12'], ['', '1704-0115C', 'Clip', '250', '3000']]);
$en = makeIdml($work . '/en.idml', 'STILO HEAD', ['FEATURES', 'Strong', 'Light'],
    [['8025721033412', '1104-0501', 'STILO HEAD BLISTER', '', '12'], ['', '1704-0115C', 'CLIP', '250', '3000']]);
$a = Idml::open($it);
$rows = $a->rows();
check(count($rows) === 2 && $rows[0]['code'] === '1104-0501' && $rows[0]['ean'] === '8025721033412' && $rows[0]['box'] === 12 && $rows[0]['conf'] === null, 'tabella: codice, EAN, box, conf vuota');
check($rows[1]['code'] === '1704-0115C' && $rows[1]['ean'] === '' && $rows[1]['conf'] === 250 && $rows[1]['box'] === 3000, 'codice con suffisso C, conf e box numerici');
$fr = $a->frames();
check(count($fr) === 3 && $fr[1]['paras'] === ['CARATTERISTICHE', 'Resistente', 'Leggera'] && $fr[2]['table'] === true, 'riquadri: paragrafi separati dai Br, tabella riconosciuta');

// --- Abbinamento italiano/inglese e schede
[$pairs, $problems] = Idml::pair($rows, Idml::open($en)->rows());
check($problems === [] && $pairs[0][1]['description'] === 'STILO HEAD BLISTER', 'abbinamento riga per riga');
[$bad, $pb] = Idml::pair($rows, array_reverse(Idml::open($en)->rows()));
check($bad[0][1] === null && count($pb) >= 1, 'ordine diverso: segnalato, nessun abbinamento a caso');
[$cards, $cp] = Idml::cards($a, Idml::open($en), ['stilo' => 'Testina Stilo']);
check($cards['stilo']['title_en'] === 'STILO HEAD' && $cards['stilo']['features_en'] === ['Strong', 'Light'] && $cards['stilo']['aligned'] && $cp === [], 'scheda: titolo inglese e caratteristiche per posizione');
$en2 = makeIdml($work . '/en2.idml', 'STILO HEAD', ['FEATURES', 'Strong'], []);
[$c2, $p2] = Idml::cards($a, Idml::open($en2), ['stilo' => 'Testina Stilo']);
check($c2['stilo']['aligned'] === false && str_contains($p2[0], '2 punti in italiano, 1 in inglese') && $c2['stilo']['features_en'] === ['Strong'], 'punti diversi: le lingue restano indipendenti');
[$c3, $p3] = Idml::cards($a, $a, ['x' => 'Prodotto che non c\'è']);
check($c3 === [] && str_contains($p3[0], 'non trovato'), 'titolo mancante: problema segnalato');

// --- File non validi e sicurezza
file_put_contents($work . '/no.idml', 'non sono uno zip');
try {
    Idml::open($work . '/no.idml');
    check(false, 'file non zip rifiutato');
} catch (RuntimeException $ex) {
    check(str_contains($ex->getMessage(), 'non è un IDML'), 'file non zip rifiutato con messaggio chiaro');
}
$z = new ZipArchive();
$z->open($work . '/evil.idml', ZipArchive::CREATE);
$z->addFromString('designmap.xml', '<!DOCTYPE d [<!ENTITY x SYSTEM "file:///etc/passwd">]><Document>&x;</Document>');
$z->close();
try {
    Idml::open($work . '/evil.idml')->frames();
    check(false, 'DOCTYPE/entità esterne rifiutate');
} catch (RuntimeException $ex) {
    check(str_contains($ex->getMessage(), 'non ammesse'), 'DOCTYPE/entità esterne rifiutate');
}

// --- Confronto con il catalogo del sito (seed)
$lines = CatalogDiff::lines();
check(isset($lines['garden']) && isset($lines['agricoltura']) && isset($lines['olive']), 'linee del catalogo: ' . implode(', ', array_keys($lines)));
$cat = CatalogDiff::catalog();
$gs = array_values(array_filter($cat['lines'], fn($l) => $l['slug'] === 'garden'))[0];
$p0 = $gs['families'][0]['products'][0];
$a0 = $p0['articles'][0];
$mk = static fn(string $dir, array $rows, string $title, array $feats) => makeIdml($work . '/' . $dir . '.idml', $title, $feats, $rows);
$itRows = [['8025721000001', $a0['code'], $a0['description']['it'] . ' nuovo testo', (string) ($a0['conf'] ?? ''), (string) $a0['imb']],
    ['', '9999-0001', 'ARTICOLO NUOVO', '', '5']];
$enRows = [['8025721000001', $a0['code'], 'ENGLISH TEXT', (string) ($a0['conf'] ?? ''), (string) $a0['imb']], ['', '9999-0001', 'NEW ITEM', '', '5']];
$r = CatalogDiff::compare(Idml::open($mk('c-it', $itRows, $p0['name']['it'], ['CARATTERISTICHE', 'Punto uno'])), Idml::open($mk('c-en', $enRows, 'EN TITLE', ['FEATURES', 'Point one'])), 'garden');
check(count($r['new']) === 1 && $r['new'][0]['code'] === '9999-0001' && $r['new'][0]['en'] === 'NEW ITEM', 'articolo nuovo riconosciuto, con l\'inglese');
check(count($r['changed']) === 1 && $r['changed'][0]['field'] === 'descrizione' && $r['changed'][0]['code'] === $a0['code'], 'descrizione cambiata segnalata, dati uguali no');
check($r['ean'] === 1 && $r['cards'] === 1 && count($r['gone']) > 300, 'EAN contati; gli articoli non presenti nel file risultano «tolti»');
try {
    CatalogDiff::compare(Idml::open($it), Idml::open($en), 'inesistente');
    check(false, 'linea sconosciuta rifiutata');
} catch (InvalidArgumentException) {
    check(true, 'linea sconosciuta rifiutata');
}


// --- Agricoltura: intestazioni «Cod./Imb./Pallet», codici con due lettere, liste di viteria senza intestazione
$z = new ZipArchive();
$z->open($work . '/agr.idml', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('designmap.xml', '<Document><idPkg:Spread xmlns:idPkg="x" src="Spreads/Spread_a.xml"/></Document>');
$z->addFromString('Spreads/Spread_a.xml', '<idPkg:Spread xmlns:idPkg="x"><Spread><Page Name="9" ItemTransform="1 0 0 1 0 0" GeometricBounds="0 0 800 600"/>'
    . frame('ta', 10, 10) . frame('tv', 10, 300) . '</Spread></idPkg:Spread>');
$z->addFromString('Stories/Story_ta.xml', story([['1807-0108gr', 'Prova', '40', '640', '10240']], ['Cod.', 'Descrizione', 'Conf.', 'Imb.', 'Pallet']));
$z->addFromString('Stories/Story_tv.xml', '<Story><Table ColumnCount="3" BodyRowCount="2"><Cell Name="0:0"><Content>VITERIA per CP Reno</Content></Cell>'
    . '<Cell Name="0:1"><Content>2008-0009</Content></Cell><Cell Name="1:1"><Content>Dado M10</Content></Cell><Cell Name="2:1"><Content>10</Content></Cell></Table></Story>');
$z->close();
$ar = Idml::open($work . '/agr.idml')->rows();
check(count($ar) === 2 && $ar[0]['code'] === '1807-0108GR' && $ar[0]['conf'] === 40 && $ar[0]['box'] === 640 && $ar[0]['pallet'] === 10240, 'Agricoltura: Cod./Imb./Pallet e codice con due lettere (in maiuscolo)');
check($ar[1]['code'] === '2008-0009' && $ar[1]['conf'] === 10 && $ar[1]['spare'] === true && $ar[1]['pallet'] === null, 'lista di viteria senza intestazione: codice, descrizione, quantità');

// --- Raccolta olive: quantità con «pz», EAN scritto nella descrizione, EAN a 12 cifre ignorato
$z = new ZipArchive();
$z->open($work . '/olive.idml', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('designmap.xml', '<Document><idPkg:Spread xmlns:idPkg="x" src="Spreads/Spread_a.xml"/></Document>');
$z->addFromString('Spreads/Spread_a.xml', '<idPkg:Spread xmlns:idPkg="x"><Spread><Page Name="9" ItemTransform="1 0 0 1 0 0" GeometricBounds="0 0 800 600"/>' . frame('to', 10, 10) . '</Spread></idPkg:Spread>');
$z->addFromString('Stories/Story_to.xml', story([
    ['1705-0202', 'Chiodo cuci-rete in PP nero (conf. 250pz.)Cod ean 8025721030886', '6000pz'],
    ['2803-0008', 'Telo 6x50mt - Cod ean 8025721034228 (rotolo)', '1 pc'],
    ['2801-0404', 'Agevolatore EXCELSO Cod. 802572103357', '2pz'],
], ['Cod.', 'Descrizione', 'Imb.']));
$z->close();
[$o1, $o2, $o3] = Idml::open($work . '/olive.idml')->rows();
check($o1['box'] === 6000 && $o1['ean'] === '8025721030886' && $o1['description'] === 'Chiodo cuci-rete in PP nero (conf. 250pz.)', 'olive: «6000pz» e EAN dentro la descrizione');
check($o2['box'] === 1 && $o2['ean'] === '8025721034228' && $o2['description'] === 'Telo 6x50mt (rotolo)', 'olive: «1 pc», EAN tolto dal testo');
check($o3['box'] === 2 && $o3['ean'] === '' && $o3['description'] === 'Agevolatore EXCELSO', 'olive: EAN a 12 cifre non valido, tolto dal testo e non inserito');

// --- Abbinamento per tabelle, anche con nomi interni delle storie diversi e posizioni spostate di poco
function makeTwo(string $path, string $s1, string $s2, array $a, array $b, int $dy): string
{
    $z = new ZipArchive();
    $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('designmap.xml', '<Document><idPkg:Spread xmlns:idPkg="x" src="Spreads/Spread_a.xml"/></Document>');
    $z->addFromString('Spreads/Spread_a.xml', '<idPkg:Spread xmlns:idPkg="x"><Spread><Page Name="9" ItemTransform="1 0 0 1 0 0" GeometricBounds="0 0 800 600"/>'
        . frame($s1, 10, 10 + $dy) . frame($s2, 10, 300 + $dy) . '</Spread></idPkg:Spread>');
    $z->addFromString("Stories/Story_$s1.xml", story($a));
    $z->addFromString("Stories/Story_$s2.xml", story($b));
    $z->close();
    return $path;
}
$ti = makeTwo($work . '/ti.idml', 'a1', 'b1', [['', '1103-0301', 'Testina', '', '12']], [['', '2411-0302', 'Semiguscio', '', '1']], 0);
$te = makeTwo($work . '/te.idml', 'zz', 'aa', [['', '1103-0301', 'Head', '', '12']], [['', '2411-0302', 'Half shell', '', '1']], 7);
[$pp, $pb2] = Idml::pair(Idml::open($ti)->rows(), Idml::open($te)->rows());
check($pb2 === [] && $pp[0][1]['description'] === 'Head' && $pp[1][1]['description'] === 'Half shell', 'tabelle abbinate per codici anche con nomi diversi e posizioni spostate di 7 punti');
$tr = makeTwo($work . '/tr.idml', 'a1', 'b1', [['', '1807-1518', 'Rondella', '', '10']], [['', '2411-0302', 'Semiguscio', '', '1']], 0);
$te2 = makeTwo($work . '/te2.idml', 'a1', 'b1', [['', '1808-1518', 'Washer', '', '10']], [['', '2411-0302', 'Half shell', '', '1']], 3);
[$p3, $pr3] = Idml::pair(Idml::open($tr)->rows(), Idml::open($te2)->rows());
check($p3[0][1] !== null && $p3[0][1]['description'] === 'Washer' && $p3[1][1]['description'] === 'Half shell' && count(array_filter($pr3, fn($x) => str_contains($x, 'per posizione'))) === 1, 'codice con refuso: abbinato per posizione e segnalato');

// --- Correzione 1: l'inglese con numeri diversi dall'italiano non entra nei gruppi
$cx = static fn (string $it, string $en) => CatalogDiff::compare(
    Idml::open(makeIdml($work . '/x-it.idml', $p0['name']['it'], ['CARATTERISTICHE', 'a'], [['', $a0['code'], $it, (string) ($a0['conf'] ?? ''), (string) $a0['imb']]])),
    Idml::open(makeIdml($work . '/x-en.idml', 'T', ['FEATURES', 'a'], [['', $a0['code'], $en, (string) ($a0['conf'] ?? ''), (string) $a0['imb']]])), 'garden');
$rOk = $cx('GOMITOLO PVC VERDE 6 MM', 'PVC green ball 6.0 MM');
$rBad = $cx('GOMITOLO PVC VERDE 6 MM', 'PVC Belt-hanging disposable bag 2,0MM');
check(count($rOk['desc_en']) === 1 && $rOk['desc_en_dubbi'] === [], 'inglese con gli stessi numeri (6 MM / 6.0 MM): nel gruppo');
check($rBad['desc_en'] === [] && count($rBad['desc_en_dubbi']) === 1 && $rBad['desc_en_dubbi'][0]['code'] === $a0['code'], 'inglese con numeri diversi (6 MM / 2,0MM): fuori dal gruppo, in «da controllare»');
check(CatalogPatch::fromReport($rBad, array_keys(CatalogPatch::GROUPS))['articles'] === [] || !isset(CatalogPatch::fromReport($rBad, array_keys(CatalogPatch::GROUPS))['articles'][$a0['code']]['en']), 'l\'inglese dubbio non finisce nemmeno nella bozza con tutti i gruppi accettati');

// --- Correzione 2: descrizioni italiane che tolgono informazioni o creano doppioni
$old = $a0['description']['it'];
$rSafe = $cx($old . '  ', $old);   // solo spazi in più nel file: nessuna correzione da fare
check($rSafe['changed'] === [], 'differenza di soli spazi: nessuna correzione proposta');
$tokens = new ReflectionMethod(CatalogDiff::class, 'tokens');
$tokens->setAccessible(true);
check(array_values(array_diff($tokens->invoke(null, 'CORDINO PET 3,5MM BOB. 500MT'), $tokens->invoke(null, 'CORDINO PET 3,5MM'))) === ['bob', '500mt'], 'togliere «BOB. 500MT» perde due parole');
check(array_values(array_diff($tokens->invoke(null, 'TUBO 25MM'), $tokens->invoke(null, 'TUBO 25 MM'))) === [], '«25MM» e «25 MM» sono la stessa cosa');
$g = CatalogPatch::fromReport(['changed' => [['code' => 'A', 'field' => 'descrizione', 'new' => 'sicura', 'risk' => false], ['code' => 'B', 'field' => 'descrizione', 'new' => 'rischiosa', 'risk' => true]],
    'dati' => [], 'desc_en' => [], 'desc_en_dubbi' => [], 'new' => [], 'feat_changed' => [], 'prod_en' => [], 'product_names' => []], ['desc_it']);
check(isset($g['articles']['A']) && !isset($g['articles']['B']), 'gruppo «descrizioni corrette»: solo quelle che non tolgono nulla');
$g2 = CatalogPatch::fromReport(['changed' => [['code' => 'A', 'field' => 'descrizione', 'new' => 'sicura', 'risk' => false], ['code' => 'B', 'field' => 'descrizione', 'new' => 'rischiosa', 'risk' => true]],
    'dati' => [], 'desc_en' => [], 'desc_en_dubbi' => [], 'new' => [], 'feat_changed' => [], 'prod_en' => [], 'product_names' => []], ['desc_it_perde']);
check(!isset($g2['articles']['A']) && $g2['articles']['B']['it'] === 'rischiosa', 'gruppo «che tolgono informazioni»: solo quelle a rischio, solo se scelto');
$htmlRisk = CatalogView::report(array_merge($rBad, ['changed' => [['code' => 'X1', 'product' => 'p', 'field' => 'descrizione', 'old' => 'A BOB. 1KG', 'new' => 'A', 'lost' => ['bob', '1kg'], 'dup' => false, 'risk' => true]]]), 't', 'garden');
check(str_contains($htmlRisk, 'perde: bob, 1kg') && preg_match('~value="desc_it_perde"(?! checked)~', $htmlRisk) === 1, 'schermata: il gruppo a rischio mostra cosa perde e non è spuntato in partenza');
check(preg_match('~value="dati" checked~', CatalogView::report(array_merge($rBad, ['dati' => [['code' => 'X', 'field' => 'pallet', 'old' => '1', 'new' => '2', 'val' => 2]]]), 't', 'garden')) === 1, 'schermata: gli altri gruppi restano spuntati');

// --- Correzione 3: memoria. 50 storie da 1 MB (50 MB totali) si leggono senza tenerle tutte in memoria
$z = new ZipArchive();
$z->open($work . '/grande.idml', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('designmap.xml', '<Document/>');
$filler = '<Story>' . str_repeat('<CharacterStyleRange><Content>riempimento del testo di prova</Content></CharacterStyleRange>', 12000) . '</Story>';
file_put_contents($work . '/riempimento.xml', $filler);
for ($i = 0; $i < 50; $i++) {
    $z->addFile($work . '/riempimento.xml', "Stories/Story_$i.xml");
}
$z->close();
gc_collect_cycles();
if (function_exists('memory_reset_peak_usage')) {
    memory_reset_peak_usage();
}
$before = memory_get_usage();
$big = Idml::open($work . '/grande.idml');
$bigRows = $big->rows();
$delta = (memory_get_peak_usage() - $before) / 1e6;
check($bigRows === [] && $delta < 40, 'file da 50 MB di XML: letto con ' . round($delta) . ' MB di memoria in più (limite 40)');

// --- Correzione 4: limite sulla dimensione totale decompressa
$z = new ZipArchive();
$z->open($work . '/bomba.idml', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('designmap.xml', '<Document/>');
file_put_contents($work . '/sette.xml', '<Story>' . str_repeat('a', 7_900_000) . '</Story>');
for ($i = 0; $i < 40; $i++) {
    $z->addFile($work . '/sette.xml', "Stories/Story_$i.xml");
}
$z->close();
$t0 = microtime(true);
try {
    Idml::open($work . '/bomba.idml');
    check(false, 'zip che si espande a 316 MB rifiutato');
} catch (RuntimeException $ex) {
    check(str_contains($ex->getMessage(), 'troppo grande una volta aperto') && microtime(true) - $t0 < 2, 'zip che si espande a 316 MB: rifiutato subito con un messaggio chiaro (' . round(filesize($work . '/bomba.idml') / 1024) . ' KB compressi)');
}

// --- Approvazione: dai gruppi alla bozza, e dalla bozza ai file del repository
$repo = dirname(__DIR__, 2);
$read = static fn (string $path): ?string => is_file($repo . '/' . $path) ? (string) file_get_contents($repo . '/' . $path) : null;
check(Publisher::files($read) === [] && CatalogPatch::pendingCount() === 0, 'senza bozze del catalogo, «Pubblica» non scrive nulla');

$report = CatalogDiff::compare(Idml::open($work . '/c-it.idml'), Idml::open($work . '/c-en.idml'), 'garden');
check(count($report['dati']) === 0 && count($report['desc_en']) >= 1 && count($report['new']) === 1, 'proposta: descrizioni inglesi e articolo nuovo');
$sugg = $report['new'][0]['product'];
check($sugg === '' || isset($report['product_names'][$sugg]), 'scheda proposta per il nuovo articolo: ' . ($sugg !== '' ? $sugg : 'nessuna'));
$target = $p0['slug'];
$patch = CatalogPatch::fromReport($report, ['desc_it', 'new', 'desc_en'], ['9999-0001' => $target]);
check(($patch['articles'][$a0['code']]['it'] ?? '') === $itRows[0][2] && ($patch['articles'][$a0['code']]['en'] ?? '') === 'ENGLISH TEXT'
    && $patch['new'][0]['product'] === $target && !isset($patch['products']['x']), 'patch dai gruppi scelti (con la scheda scelta per il nuovo articolo)');
check(CatalogPatch::fromReport($report, [], [])['articles'] === [], 'nessun gruppo scelto: nessuna modifica');
$bad = CatalogPatch::fromReport($report, ['new'], ['9999-0001' => 'scheda-che-non-esiste']);
check($bad['new'] === [], 'scheda di destinazione inesistente: articolo non aggiunto');

// patch idempotente e unione di bozze
[$c1, $p1, $e1] = CatalogPatch::apply(...[...CatalogPatch::base(), 'garden', $patch]);
[$c2, $p2, $e2] = CatalogPatch::apply($c1, $p1, $e1, 'garden', $patch);
check($c1 === $c2 && $p1 === $p2 && $e1 === $e2, 'applicare due volte la patch dà lo stesso risultato');
$added = null;
foreach ($c1['lines'] as $l) {
    foreach ($l['families'] as $f) {
        foreach ($f['products'] as $p) {
            foreach ($p['articles'] as $a) {
                if ($a['code'] === '9999-0001') {
                    $added = [$p['slug'], $a];
                }
            }
        }
    }
}
check($added !== null && $added[0] === $target && $added[1]['description']['it'] === 'ARTICOLO NUOVO' && $added[1]['kind'] === 'article' && $added[1]['pallet'] === null, 'articolo nuovo aggiunto alla scheda scelta');
check(($e1['articoli']['9999-0001'] ?? '') === 'NEW ITEM' && ($e1['articoli'][$a0['code']] ?? '') === 'ENGLISH TEXT', 'inglese scritto in en_articoli');
$withTrad = ['articoli' => [], 'tradotti_da_noi' => [$a0['code'] => 'OLD'], 'mancanti' => [$a0['code'], 'altro']];
[, , $e3] = CatalogPatch::apply(['lines' => []], [], $withTrad, 'garden', ['articles' => [$a0['code'] => ['en' => 'NEW']]]);
check($e3['articoli'][$a0['code']] === 'NEW' && !isset($e3['tradotti_da_noi'][$a0['code']]) && $e3['mancanti'] === ['altro'], 'il testo del cliente sostituisce quello «tradotto da noi» (che altrimenti lo coprirebbe)');
$m = CatalogPatch::merge(['articles' => ['A' => ['it' => 'x']], 'new' => [], 'products' => []], ['articles' => ['A' => ['en' => 'y'], 'B' => ['it' => 'z']], 'new' => [], 'products' => []]);
check($m['articles']['A'] === ['en' => 'y', 'it' => 'x'] && isset($m['articles']['B']), 'unione di bozze: valori nuovi sopra i vecchi, il resto resta');

// bozza → Content → Pubblica
Content::saveDraft(CatalogPatch::KIND, 'garden', $patch, 1);
check(CatalogPatch::pendingCount() === count($patch['articles']) + 1 && array_key_exists('Catalogo', Publisher::pending()), 'bozza contata tra le modifiche in attesa');
$eff = CatalogPatch::effective();
check(count(array_filter(CatalogDiff::catalog()['lines'], fn($l) => $l['slug'] === 'garden')) === 1 && $eff[2]['articoli']['9999-0001'] === 'NEW ITEM', 'il confronto parte dallo stato con le bozze');
$files = Publisher::files($read);
check(isset($files['data/catalog.json'], $files['data/en_articoli.json'], $files['backoffice/seed/catalogo.json']) && !isset($files['data/fiere.json']), 'Pubblica scrive catalogo, inglese e copie nel pacchetto, nient\'altro');
$out = json_decode($files['data/catalog.json'], true);
$orig = json_decode((string) $read('data/catalog.json'), true);
check(count($out['lines']) === count($orig['lines']) && $out['lines'][0] === $orig['lines'][0] && $out['lines'][2] === $orig['lines'][2], 'le altre linee non cambiano');
check($files['data/catalog.json'] === $files['backoffice/seed/catalogo.json'] && !isset($files['data/en_prodotti.json']), 'solo i file che cambiano; copia nel pacchetto uguale');
// formato byte per byte: una patch senza effetto non cambia nessun file
Content::saveDraft(CatalogPatch::KIND, 'garden', ['articles' => ['0000-0000' => ['it' => 'x']], 'new' => [], 'products' => []], 1);
check(Publisher::files($read) === [], 'patch senza effetto: i tre file escono identici byte per byte (formato del sito mantenuto)');
Content::publishAll(CatalogPatch::KIND);
check(CatalogPatch::pendingCount() === 0, 'dopo la pubblicazione la bozza non è più in attesa');

// --- Permessi: solo l'amministratore
check(Auth::canOpen(['role' => 'admin'], 'catalog') && !Auth::canOpen(['role' => 'redattore'], 'catalog'), 'pagina «Catalogo» solo per l\'amministratore');

echo $fails === 0 ? "\nTutti i controlli superati\n" : "\n$fails controlli falliti\n";
exit($fails === 0 ? 0 : 1);
