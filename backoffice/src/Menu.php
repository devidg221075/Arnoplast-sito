<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Categorie nel menu «Prodotti» del sito: ordine dentro la linea, visibilità, nome breve (italiano e inglese) e miniatura.
 * È una voce sola della tabella content: la bozza è l'elenco intero, come in data/menu.json. Le categorie vengono dal
 * catalogo: quelle che mancano dall'elenco si aggiungono in fondo alla loro linea, quelle tolte dal catalogo spariscono.
 */
final class Menu
{
    public const KIND = 'menu';
    public const ITEM = 'categorie';
    public const REPO_DIR = 'content/photos/menu/';
    public const NAME_MAX = 40;
    public const MIN_SIDE = 200;
    public const MAX_SIDE = 800;

    private static ?string $dir = null;

    /** Solo per le prove. */
    public static function useDir(?string $dir): void
    {
        self::$dir = $dir;
    }

    public static function dir(): string
    {
        return self::$dir ?? dirname(__DIR__) . '/var/content/menu';
    }

    /** File di una miniatura caricata, o null. */
    public static function path(string $name): ?string
    {
        $f = self::dir() . '/' . $name;
        return preg_match('~^[a-z0-9-]{1,200}\.png\z~', $name) && is_file($f) ? $f : null;
    }

    public static function importSeed(): void
    {
        $f = dirname(__DIR__) . '/seed/menu.json';
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
        Content::importLive(self::KIND, self::ITEM, ['categorie' => array_values($d['categorie'] ?? [])]);
    }

    /** @return array<string,array{name:string,families:array<string,array{it:string,en:string}>}> linee e categorie del catalogo */
    public static function lines(): array
    {
        [$cat] = CatalogPatch::effective();
        $out = [];
        foreach ($cat['lines'] as $ln) {
            $fams = [];
            foreach ($ln['families'] as $f) {
                $fams[$ln['slug'] . '/' . $f['slug']] = ['it' => (string) ($f['name']['it'] ?? $f['slug']), 'en' => (string) ($f['name']['en'] ?? '')];
            }
            $out[$ln['slug']] = ['name' => (string) ($ln['name']['it'] ?? $ln['slug']), 'families' => $fams];
        }
        return $out;
    }

    /** @return array<string,list<array<string,mixed>>> [linea => voci nell'ordine del menu], dalla bozza */
    public static function rows(): array
    {
        $r = Content::find(self::KIND, self::ITEM);
        $saved = [];
        foreach ($r['draft']['categorie'] ?? [] as $x) {
            $saved[(string) ($x['id'] ?? '')] = $x;
        }
        $out = [];
        foreach (self::lines() as $slug => $line) {
            $out[$slug] = array_values(array_intersect_key($saved, $line['families']));
            foreach (array_diff_key($line['families'], $saved) as $id => $_) {
                $out[$slug][] = ['id' => (string) $id];
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> elenco per data/menu.json */
    public static function export(): array
    {
        return array_merge(...array_values(self::rows()) ?: [[]]);
    }

    public static function pending(): int
    {
        return Content::pending(self::KIND);
    }

    /**
     * Salva la bozza dal modulo: $post[id] = [pos, mostra, nome, nome_en, togli]; $files = $_FILES['img'] (una per id).
     * Con un errore non salva nulla.
     * @return string[] errori
     */
    public static function save(array $post, array $files, ?int $userId): array
    {
        $errors = [];
        $new = [];
        $uploads = [];
        foreach (self::rows() as $slug => $rows) {
            $names = self::lines()[$slug]['families'];
            $sorted = [];
            foreach ($rows as $i => $row) {
                $id = $row['id'];
                $in = is_array($post[$id] ?? null) ? $post[$id] : null;
                if ($in === null) { // riga non arrivata col modulo: resta com'è
                    $sorted[] = [$i + 1, $i, $row];
                    continue;
                }
                $label = '«' . $names[$id]['it'] . '»: ';
                $item = ['id' => $id];
                if (empty($in['mostra'])) {
                    $item['nascosta'] = true;
                }
                foreach (['nome' => 'it', 'nome_en' => 'en'] as $k => $lang) {
                    $v = trim((string) preg_replace('/\s+/u', ' ', is_string($in[$k] ?? null) ? $in[$k] : ''));
                    if (mb_strlen($v) > self::NAME_MAX) {
                        $errors[] = $label . 'il nome nel menu può avere al massimo ' . self::NAME_MAX . ' caratteri.';
                    }
                    if ($v !== '' && $v !== $names[$id][$lang]) { // uguale al catalogo: non serve scriverlo
                        $item[$k] = $v;
                    }
                }
                if (isset($row['immagine']) && empty($in['togli'])) {
                    $item['immagine'] = $row['immagine'];
                }
                $file = [];
                foreach (['error', 'size', 'tmp_name'] as $k) {
                    $file[$k] = $files[$k][$id] ?? null;
                }
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $im = ProductPhotos::readUpload($file, self::MIN_SIDE, self::MAX_SIDE);
                    if (is_string($im)) {
                        $errors[] = $label . $im;
                    } else {
                        ob_start();
                        imagepng($im, null, 6);
                        $png = (string) ob_get_clean();
                        // Il nome cambia con il contenuto: annullando una bozza torna davvero la miniatura di prima.
                        $item['immagine'] = str_replace('/', '--', $id) . '-' . substr(sha1($png), 0, 8) . '.png';
                        $uploads[$item['immagine']] = $png;
                    }
                }
                $pos = max(1, min(999, (int) ($in['pos'] ?? $i + 1)));
                // Chi si sposta passa davanti (salendo) o dietro (scendendo) a chi occupa già quel numero.
                $sorted[] = [$pos + 0.5 * ($pos <=> $i + 1), $i, $item];
            }
            usort($sorted, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            array_push($new, ...array_column($sorted, 2));
        }
        if ($errors) {
            return $errors;
        }
        if ($uploads && !is_dir(self::dir()) && !@mkdir(self::dir(), 0750, true)) {
            return ['Non riesco a salvare le miniature sul server (cartella var non scrivibile).'];
        }
        foreach ($uploads as $name => $png) {
            if (@file_put_contents(self::dir() . '/' . $name, $png) !== strlen($png)) {
                return ['Non riesco a salvare le miniature sul server.'];
            }
        }
        Content::saveDraft(self::KIND, self::ITEM, ['categorie' => $new], $userId);
        return [];
    }

    /** @return array<string,string> [percorso nel repository => contenuto] delle miniature non ancora pubblicate */
    public static function newFiles(): array
    {
        $r = Content::find(self::KIND, self::ITEM);
        $live = array_column($r['published']['categorie'] ?? [], 'immagine');
        $out = [];
        foreach (array_diff(array_column(self::export(), 'immagine'), $live) as $name) {
            $f = self::path((string) $name);
            if ($f !== null) {
                $out[self::REPO_DIR . $name] = (string) file_get_contents($f);
            }
        }
        return $out;
    }
}
