<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Foto del prodotto caricata dal backoffice: sostituisce quella estratta dal catalogo PDF.
 * Ogni foto è convertita in PNG (lato lungo massimo 2000 px) e salvata come content/photos/prodotti/<linea>/<scheda>.png:
 * un nome fisso per scheda, così una nuova foto sostituisce la vecchia senza lasciare file doppi nel repository.
 */
final class ProductPhotos
{
    public const KIND = 'prodotto_foto';
    public const REPO_DIR = 'content/photos/prodotti/';
    public const MAX_BYTES = 10485760;
    public const MIN_SIDE = 600;
    public const MAX_SIDE = 2000;
    private const MAX_PIXELS = 40000000;

    private static ?string $dir = null;

    /** Solo per le prove. */
    public static function useDir(?string $dir): void
    {
        self::$dir = $dir;
    }

    public static function dir(): string
    {
        return self::$dir ?? dirname(__DIR__) . '/var/content/prodotti';
    }

    private static function valid(string $line, string $slug): bool
    {
        return (bool) preg_match('~^[a-z0-9-]{1,80}\z~', $line) && (bool) preg_match('~^[a-z0-9-]{1,120}\z~', $slug);
    }

    public static function key(string $line, string $slug): string
    {
        return $line . '--' . $slug;
    }

    /** File della foto caricata (anche già pubblicata), o null. */
    public static function path(string $line, string $slug): ?string
    {
        if (!self::valid($line, $slug)) {
            return null;
        }
        $f = self::dir() . '/' . $line . '/' . $slug . '.png';
        return is_file($f) ? $f : null;
    }

    /** Identificativo breve del contenuto, per l'indirizzo dell'anteprima (cambia a ogni nuova foto). */
    public static function version(string $line, string $slug): string
    {
        $r = Content::find(self::KIND, self::key($line, $slug));
        return $r && !$r['deleted'] ? substr((string) ($r['draft']['sha'] ?? ''), 0, 8) : '';
    }

    public static function status(string $line, string $slug): ?string
    {
        $r = Content::find(self::KIND, self::key($line, $slug));
        return $r && !$r['deleted'] ? Content::status($r) : null;
    }

    /**
     * Immagine caricata da un modulo, controllata, raddrizzata e ridotta. Restituisce il messaggio d'errore se non va bene.
     * @param array<string,mixed> $f voce di $_FILES
     */
    public static function readUpload(array $f, int $minSide, int $maxSide): \GdImage|string
    {
        $uploaded = defined('BACKOFFICE_TESTING') || is_uploaded_file((string) ($f['tmp_name'] ?? ''));
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Scegli una foto da caricare.';
        }
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !$uploaded) {
            return 'Caricamento non riuscito (file troppo grande per il server?).';
        }
        if (($f['size'] ?? 0) > self::MAX_BYTES) {
            return 'La foto è troppo grande (massimo 10 MB).';
        }
        if (!function_exists('imagecreatetruecolor')) {
            return 'Il server non può elaborare le immagini (manca l\'estensione GD di PHP).';
        }
        $tmp = (string) $f['tmp_name'];
        $info = @getimagesize($tmp);
        $type = $info[2] ?? 0;
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return 'Deve essere un file JPG, PNG o WebP.';
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if (max($w, $h) < $minSide) {
            return 'La foto è troppo piccola (almeno ' . $minSide . ' pixel sul lato lungo).';
        }
        if ($w * $h > self::MAX_PIXELS) {
            return 'La foto ha troppi pixel: riducila prima di caricarla.';
        }
        @ini_set('memory_limit', '512M');
        $im = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp), IMAGETYPE_PNG => @imagecreatefrompng($tmp), default => @imagecreatefromwebp($tmp),
        };
        if ($im === false) {
            return 'Non riesco a leggere la foto: il file potrebbe essere danneggiato.';
        }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            // Le foto da telefono portano l'orientamento nei metadati, che la conversione toglie: si ruota qui.
            $exif = @exif_read_data($tmp);
            $angle = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($angle !== 0 && ($rot = imagerotate($im, $angle, 0)) !== false) {
                $im = $rot;
                [$w, $h] = [imagesx($im), imagesy($im)];
            }
        }
        $scale = min(1.0, $maxSide / max($w, $h));
        if ($scale < 1.0) {
            $im = imagescale($im, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC) ?: $im;
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);
        return $im;
    }

    /**
     * Salva una foto caricata dal modulo. Restituisce l'errore, o null se è andata bene.
     * @param array<string,mixed> $f voce di $_FILES
     */
    public static function save(string $line, string $slug, array $f, ?int $userId): ?string
    {
        if (!self::valid($line, $slug)) {
            return 'Prodotto non valido.';
        }
        $im = self::readUpload($f, self::MIN_SIDE, self::MAX_SIDE);
        if (is_string($im)) {
            return $im;
        }
        $dir = self::dir() . '/' . $line;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            return 'Non riesco a salvare la foto sul server (cartella var non scrivibile).';
        }
        $dest = $dir . '/' . $slug . '.png';
        $part = $dest . '.part';
        if (!@imagepng($im, $part, 6) || !@rename($part, $dest)) {
            @unlink($part);
            return 'Non riesco a salvare la foto sul server.';
        }
        $sha = (string) sha1_file($dest);
        Content::saveDraft(self::KIND, self::key($line, $slug), ['line' => $line, 'slug' => $slug, 'sha' => $sha, 'w' => imagesx($im), 'h' => imagesy($im)], $userId);
        return null;
    }

    /** Annulla una foto non ancora pubblicata. Quelle già pubblicate si sostituiscono con una nuova foto. */
    public static function discard(string $line, string $slug, ?int $userId): bool
    {
        $r = Content::find(self::KIND, self::key($line, $slug));
        if (!$r || $r['published'] !== null) {
            return false;
        }
        Content::markDeleted(self::KIND, self::key($line, $slug), $userId);
        $f = self::path($line, $slug);
        if ($f !== null) {
            @unlink($f);
        }
        return true;
    }

    public static function pending(): int
    {
        return Content::pending(self::KIND);
    }

    /** @return array<string,string> [percorso nel repository => contenuto] delle foto da pubblicare */
    public static function files(): array
    {
        $out = [];
        foreach (Content::all(self::KIND) as $r) {
            if ($r['deleted'] || Content::status($r) === Content::LIVE) {
                continue;
            }
            $f = self::path((string) ($r['draft']['line'] ?? ''), (string) ($r['draft']['slug'] ?? ''));
            if ($f !== null) {
                $out[self::REPO_DIR . $r['draft']['line'] . '/' . $r['draft']['slug'] . '.png'] = (string) file_get_contents($f);
            }
        }
        return $out;
    }
}
