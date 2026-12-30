<?php
declare(strict_types=1);

namespace Backoffice;

/** Schermata «Menu»: le categorie sotto «Prodotti», una tabella per linea in un solo modulo. */
final class MenuView
{
    /** @param ?array $raw valori del modulo respinto, da ripresentare */
    public static function page(string $csrf, ?array $raw): string
    {
        $e = App::e(...);
        $r = Content::find(Menu::KIND, Menu::ITEM);
        $changed = $r && Content::status($r) !== Content::LIVE;
        $h = '<p class="meta">Le categorie che si aprono sotto «Prodotti», con la loro miniatura. Una categoria nascosta sparisce solo dal menu: resta nella pagina della sua linea. '
            . 'I nomi delle voci principali (Home, Download, Agricoltura…) si cambiano in <a href="index.php?p=text_group&amp;g=footer">Testi, «Piè di pagina e menu»</a>.</p>'
            . ($changed ? '<p class="preview-notice">Ci sono modifiche in bozza: il sito cambia dopo «Pubblica».</p>' : '')
            . '<form method="post" action="index.php?p=menu" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="save">';
        $lines = Menu::lines();
        foreach (Menu::rows() as $slug => $rows) {
            $h .= '<section class="card"><h2>' . $e($lines[$slug]['name']) . '</h2><div class="table-scroll"><table class="list menu-table"><tr><th>Ordine</th><th>Miniatura</th><th>Categoria</th><th>Nome nel menu (italiano)</th><th>Nome nel menu (inglese)</th><th>Visibile</th></tr>';
            foreach ($rows as $i => $row) {
                $h .= self::row($row, $i, $lines[$slug]['families'][$row['id']], is_array($raw[$row['id']] ?? null) ? $raw[$row['id']] : null);
            }
            $h .= '</table></div></section>';
        }
        $h .= '<p class="meta">Miniature: JPG, PNG o WebP quadrati, almeno ' . Menu::MIN_SIDE . ' pixel. Con lo sfondo trasparente (PNG) l\'oggetto risalta di più. Le foto non quadrate si ritagliano al centro.</p>'
            . '<p><button class="btn">Salva bozza</button></p></form>';
        if ($changed) {
            $h .= '<details class="card narrow"><summary>Annulla le modifiche del menu</summary><form method="post" action="index.php?p=menu"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="revert">'
                . '<p>Riporta il menu com\'è adesso sul sito.</p><button class="btn dark">Sì, annulla</button></form></details>';
        }
        return $h;
    }

    private static function row(array $row, int $i, array $name, ?array $raw): string
    {
        $e = App::e(...);
        $id = (string) $row['id'];
        $custom = isset($row['immagine']);
        $v = static fn (string $k): string => $raw !== null ? (string) (is_string($raw[$k] ?? null) ? $raw[$k] : '') : (string) ($row[$k] ?? '');
        $shown = $raw !== null ? !empty($raw['mostra']) : empty($row['nascosta']);
        $pos = $raw !== null ? $v('pos') : (string) ($i + 1);
        $src = '';
        if ($custom && Menu::path($row['immagine']) !== null) {
            $src = 'index.php?p=menu_img&f=' . rawurlencode($row['immagine']);
        } elseif (!$custom && is_file(dirname(__DIR__) . '/public/assets/menu/' . str_replace('/', '--', $id) . '.webp')) {
            $src = 'assets/menu/' . str_replace('/', '--', $id) . '.webp';
        }
        $n = 'c[' . $e($id) . ']';
        $aria = static fn (string $what): string => ' aria-label="' . $e($what . ': ' . $name['it']) . '"';
        return '<tr' . ($shown ? '' : ' class="off"') . '><td><input class="pos" type="number" min="1" max="99" name="' . $n . '[pos]" value="' . $e($pos) . '"' . $aria('Ordine') . '></td>'
            . '<td>' . ($src !== '' ? '<img class="mthumb' . ($custom ? ' photo' : '') . '" src="' . $e($src) . '" alt="" width="64" height="64">' : '<span class="mthumb none" aria-hidden="true">' . $e(mb_strtoupper(mb_substr($name['it'], 0, 2))) . '</span>')
            . '<input type="file" name="img[' . $e($id) . ']" accept="image/jpeg,image/png,image/webp"' . $aria('Nuova miniatura') . '>'
            . ($custom ? '<label class="inline"><input type="checkbox" name="' . $n . '[togli]" value="1"> Torna a quella di serie</label>' : '') . '</td>'
            . '<td>' . $e($name['it']) . '</td>'
            . '<td><input name="' . $n . '[nome]" value="' . $e($v('nome')) . '" maxlength="' . Menu::NAME_MAX . '" placeholder="' . $e($name['it']) . '"' . $aria('Nome italiano') . '></td>'
            . '<td><input name="' . $n . '[nome_en]" value="' . $e($v('nome_en')) . '" maxlength="' . Menu::NAME_MAX . '" placeholder="' . $e($name['en']) . '"' . $aria('Nome inglese') . '></td>'
            . '<td><input type="checkbox" name="' . $n . '[mostra]" value="1"' . ($shown ? ' checked' : '') . $aria('Visibile') . '></td></tr>';
    }
}
