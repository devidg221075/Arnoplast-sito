<?php
// Prova della sezione Menu: importazione, ordine, visibilità, nomi, miniature, annullamento, file da pubblicare.
// Uso: php backoffice/tests/menu_test.php
declare(strict_types=1);
define('BACKOFFICE_TESTING', true);
require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Content, Menu, MenuView, Publisher};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-menu-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret', 'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite']]);
Menu::useDir($work . '/menu');

// Punto di partenza fermo, qualunque cosa sia stata pubblicata nel file vero: tutte le categorie nell'ordine del catalogo.
$all = [];
foreach (Menu::lines() as $l) {
    foreach (array_keys($l['families']) as $id) {
        $all[] = ['id' => $id];
    }
}
Menu::importSeed();
check(Content::find(Menu::KIND, Menu::ITEM) !== null && Menu::pending() === 0, 'importazione: niente in attesa');
App::db()->prepare('UPDATE content SET draft = ?, published = ? WHERE kind = ?')->execute([$j = json_encode(['categorie' => $all]), $j, Menu::KIND]);
check(count(Menu::export()) === count($all) && count($all) >= 16, count($all) . ' categorie dal catalogo');

/** Il modulo come lo manda la pagina, con le differenze volute. */
$form = static function (array $diff = []): array {
    $post = [];
    foreach (Menu::rows() as $rows) {
        foreach ($rows as $i => $r) {
            $post[$r['id']] = ['pos' => (string) ($i + 1), 'nome' => $r['nome'] ?? '', 'nome_en' => $r['nome_en'] ?? ''] + (empty($r['nascosta']) ? ['mostra' => '1'] : []);
        }
    }
    foreach ($diff as $id => $d) {
        $post[$id] = array_filter($d + $post[$id], static fn ($v): bool => $v !== null);
    }
    return $post;
};
$ids = static fn (string $line): array => array_column(Menu::rows()[$line], 'id');

check(Menu::save($form(), [], 1) === [] && Menu::pending() === 0, 'salvare senza cambiare nulla non crea una bozza');

$before = $ids('garden');
Menu::save($form([$before[4] => ['pos' => '1']]), [], 1);
$want = $before;
array_unshift($want, array_splice($want, 4, 1)[0]);
check($ids('garden') === $want, 'dal quinto al primo posto');
Menu::save($form([$want[0] => ['pos' => '5']]), [], 1);
check($ids('garden') === $before && Menu::pending() === 0, 'dal primo al quinto posto: torna com\'era');

$id = 'agricoltura/copripalo';
check(Menu::save($form([$id => ['mostra' => null, 'nome' => '  Copri  pali ', 'nome_en' => 'Post caps']]), [], 1) === [], 'nomi e visibilità salvati');
$row = array_column(Menu::export(), null, 'id')[$id];
check($row === ['id' => $id, 'nascosta' => true, 'nome' => 'Copri pali'], 'nascosta, nome ripulito, nome inglese uguale al catalogo non ripetuto');
check(Menu::pending() === 1 && isset(Publisher::pending()['Menu']), 'in attesa in «Pubblica»');
$err = Menu::save($form([$id => ['nome' => str_repeat('x', 41)]]), [], 1);
check(count($err) === 1 && str_contains($err[0], 'Copripalo') && array_column(Menu::export(), null, 'id')[$id]['nome'] === 'Copri pali', 'nome troppo lungo rifiutato, bozza intatta');

// --- Miniature
$im = imagecreatetruecolor(300, 300);
imagepng($im, $work . '/ok.png');
imagepng(imagescale($im, 50, 50), $work . '/small.png');
file_put_contents($work . '/finto.png', '<?php echo 1;');
$file = static fn (string $f): array => ['error' => [$id => UPLOAD_ERR_OK], 'size' => [$id => filesize($f)], 'tmp_name' => [$id => $f]];
check(count(Menu::save($form(), $file($work . '/small.png'), 1)) === 1 && count(Menu::save($form(), $file($work . '/finto.png'), 1)) === 1, 'miniatura piccola e file che non è un\'immagine rifiutati');
check(Menu::save($form(), $file($work . '/ok.png'), 1) === [], 'miniatura salvata');
$img = array_column(Menu::export(), null, 'id')[$id]['immagine'];
check((bool) preg_match('~^agricoltura--copripalo-[0-9a-f]{8}\.png$~', $img) && Menu::path($img) !== null, 'nome del file: categoria e contenuto');
check(Menu::path('../db.sqlite') === null && Menu::path('x/../' . $img) === null, 'percorsi strani rifiutati');
$files = Publisher::files(static fn (string $p): ?string => $p === 'data/menu.json' ? '{"_nota":"n","categorie":[]}' : null);
check(array_keys($files) === ['data/menu.json', 'backoffice/seed/menu.json', 'content/photos/menu/' . $img], 'pubblicazione: dati, copia nel pacchetto e miniatura');
$d = json_decode($files['data/menu.json'], true);
check($d['_nota'] === 'n' && $d['categorie'] === Menu::export(), 'menu.json: nota conservata, elenco della bozza');
check(str_contains(MenuView::page('t', null), 'p=menu_img') && str_contains(MenuView::page('t', null), 'Annulla le modifiche'), 'pagina con la miniatura nuova e «Annulla»');
Content::publishAll(Menu::KIND);
check(Menu::pending() === 0 && Menu::newFiles() === [], 'dopo la pubblicazione niente in attesa');
check(Menu::save($form([$id => ['togli' => '1']]), [], 1) === [] && !isset(array_column(Menu::export(), null, 'id')[$id]['immagine']) && Menu::newFiles() === [], 'torna alla miniatura di serie');
Content::revert(Menu::KIND, Menu::ITEM, 1);
check(array_column(Menu::export(), null, 'id')[$id]['immagine'] === $img, 'annullamento: torna quella pubblicata');

// --- Riallineamento con il catalogo
Content::saveDraft(Menu::KIND, Menu::ITEM, ['categorie' => array_merge([['id' => 'garden/che-non-esiste']], array_slice($all, 1))], 1);
$got = array_column(Menu::export(), 'id');
check(!in_array('garden/che-non-esiste', $got, true) && in_array($all[0]['id'], $got, true) && count($got) === count($all), 'categoria tolta dal catalogo sparisce, quella nuova si aggiunge');
check(str_contains(MenuView::page('t', [$id => ['nome' => '"><script>']]), '&quot;&gt;&lt;script&gt;'), 'valori del modulo ripresentati in sicurezza');

echo $fails === 0 ? "\nTutti i controlli superati\n" : "\n$fails controlli falliti\n";
exit($fails === 0 ? 0 : 1);
