<?php
declare(strict_types=1);

namespace Backoffice;

/**
 * Lettura dei file IDML di InDesign (catalogo): tabelle articoli, riquadri di testo per pagina, schede prodotto.
 * Gemello di arnoplast/extract/idml.py: le due letture devono dare gli stessi risultati (vedi tests/catalog_test.php).
 * Un IDML è uno zip di XML. Si legge senza toccare nulla: niente file scritti, niente entità esterne.
 *
 * Memoria: i file XML si leggono dallo zip uno alla volta e si scartano subito (di una storia resta solo il testo),
 * così anche il catalogo più grande (Agricoltura, ~1000 storie) sta in poche decine di MB. Il totale decompresso è limitato.
 */
final class Idml
{
    private const MAX_XML = 8_000_000;    // byte per singolo XML decompresso
    private const MAX_TOTAL = 80_000_000; // byte di XML decompressi in tutto (un catalogo vero ne ha ~60 MB al massimo)
    private const MAX_FILES = 3000;

    private \ZipArchive $zip;
    /** @var array<string,true> nomi dei file XML utili presenti nello zip */
    private array $names = [];
    private ?array $rowsCache = null;
    private ?array $framesCache = null;
    /** @var array<string, array{text:string,paras:string[],table:bool}> */
    private array $stories = [];

    private function __construct()
    {
    }

    public function __destruct()
    {
        if (isset($this->zip)) {
            @$this->zip->close();
        }
    }

    public static function open(string $path): self
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Il file non è un IDML valido (non si apre come archivio).');
        }
        if ($zip->numFiles > self::MAX_FILES) {
            $zip->close();
            throw new \RuntimeException('Il file IDML ha troppi elementi.');
        }
        $me = new self();
        $me->zip = $zip;
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (!preg_match('~^(designmap\.xml|Spreads/[^/]+\.xml|Stories/[^/]+\.xml)$~', $name)) {
                continue;
            }
            $st = $zip->statIndex($i);
            if ($st === false || $st['size'] > self::MAX_XML) {
                throw new \RuntimeException('Il file IDML contiene un elemento troppo grande.');
            }
            $total += $st['size'];
            if ($total > self::MAX_TOTAL) {
                throw new \RuntimeException('Il file IDML è troppo grande una volta aperto (oltre ' . intdiv(self::MAX_TOTAL, 1_000_000) . ' MB di testo): non sembra un catalogo.');
            }
            $me->names[$name] = true;
        }
        if (!isset($me->names['designmap.xml'])) {
            throw new \RuntimeException('Il file non sembra un IDML di InDesign (manca designmap.xml).');
        }
        return $me;
    }

    /** Legge e interpreta un XML dello zip; il chiamante lo scarta appena finito. */
    private function doc(string $name): ?\DOMDocument
    {
        if (!isset($this->names[$name])) {
            return null;
        }
        $xml = $this->zip->getFromName($name);
        if ($xml === false) {
            throw new \RuntimeException('Un elemento del file IDML non si legge (' . $name . ').');
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new \RuntimeException('Il file IDML contiene dichiarazioni non ammesse.');
        }
        $d = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $d->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok) {
            throw new \RuntimeException('Un elemento del file IDML non si legge (' . $name . ').');
        }
        return $d;
    }

    private static function text(\DOMNode $n): string
    {
        $s = '';
        foreach ((new \DOMXPath($n instanceof \DOMDocument ? $n : $n->ownerDocument))->query('.//Content', $n) as $c) {
            $s .= $c->textContent;
        }
        return trim($s);
    }

    /** Numero intero; ammessi i punti delle migliaia e il suffisso dei pezzi («6000pz», «1 pc»). */
    private static function intOrNull(string $v): ?int
    {
        $v = trim(str_replace('.', '', (string) preg_replace('~\s*(pz|pcs?|pezzi?)\.?$~i', '', trim(str_replace("\u{00A0}", ' ', $v)))));
        return ctype_digit($v) && $v !== '' ? (int) $v : null;
    }

    /** @return array{0:string,1:string} [descrizione senza l'EAN scritto nel testo («Cod ean 8025721030886»), EAN a 13 cifre o vuoto] */
    private static function splitEan(string $d): array
    {
        if (!preg_match('~\s*[-–]?\s*\bCo?d\.?\s*(?:ean\.?\s*:?\s*)?(\d{12,13})\b~iu', $d, $m, PREG_OFFSET_CAPTURE)) {
            return [$d, ''];
        }
        $cleaned = substr($d, 0, $m[0][1]) . ' ' . substr($d, $m[0][1] + strlen($m[0][0]));
        $cleaned = trim((string) preg_replace('~\s+~u', ' ', str_replace("\u{00A0}", ' ', $cleaned)));
        return [$cleaned, strlen($m[1][0]) === 13 ? $m[1][0] : ''];
    }

    /** Testo di una cella: i paragrafi (separati da <Br/>) uniti da uno spazio, spazi doppi e a capo rigido tolti. */
    private static function cellText(\DOMNode $n): string
    {
        return implode(' ', array_map(static fn (string $p): string => trim((string) preg_replace('~\s+~u', ' ', str_replace("\u{00A0}", ' ', $p))), self::paragraphs($n)));
    }

    /** @return array{0:int|null,1:int|null,2:int|null,3:int|null} codice, EAN, descrizione, confezione */
    private static function columns(array $head): array
    {
        $find = static function (array $names) use ($head): ?int {
            foreach ($head as $i => $h) {
                if (in_array(strtolower(trim($h)), $names, true)) {
                    return $i;
                }
            }
            return null;
        };
        $desc = null;
        foreach ($head as $i => $h) {
            if (str_starts_with(strtolower(trim($h)), 'descri')) {
                $desc = $i;
                break;
            }
        }
        return [
            $find(['art.', 'art', 'cod.', 'cod', 'item', 'item no.', 'code']),
            $find(['cod. ean', 'ean']),
            $desc,
            $find(['conf.', 'conf', 'pack', 'pack.']),
        ];
    }

    /**
     * Righe di tutte le tabelle articoli, in ordine di pagina e di posizione sul foglio.
     * @return array<int, array{story:string,code:string,ean:string,description:string,conf:?int,box:?int,spare:bool,pallet:?int,tab:string,pos:?array}>
     */
    public function rows(): array
    {
        if ($this->rowsCache !== null) {
            return $this->rowsCache;
        }
        $rows = [];
        $names = array_keys($this->names);
        sort($names);
        foreach ($names as $name) {
            if (!preg_match('~^Stories/Story_(.+)\.xml$~', $name, $m)) {
                continue;
            }
            $doc = $this->doc($name);
            $xp = new \DOMXPath($doc);
            $ti = -1;
            foreach ($xp->query('//Table') as $tb) {
                $ti++;
                $cols = (int) $tb->getAttribute('ColumnCount');
                $cells = [];
                foreach ($xp->query('./Cell', $tb) as $c) {
                    [$a, $b] = array_map('intval', explode(':', $c->getAttribute('Name')) + [0, 0]);
                    $cells[$a . ':' . $b] = self::cellText($c);
                }
                $head = [];
                for ($i = 0; $i < $cols; $i++) {
                    $head[$i] = $cells[$i . ':0'] ?? '';
                }
                [$ic, $ie, $id, $icf] = self::columns($head);
                if ($ic === null) {
                    // Liste di viteria senza intestazione: codice, descrizione, quantità (righe da 0, la prima può essere un titolo).
                    $n0 = (int) ($tb->getAttribute('BodyRowCount') ?: 0);
                    for ($r = 0; $r <= $n0 && $cols >= 3; $r++) {
                        $code = trim($cells['0:' . $r] ?? '');
                        if (preg_match('~^\d{4}-\d{3,4}[A-Za-z]{0,2}$~', $code)) {
                            $rows[] = ['story' => $m[1], 'code' => strtoupper($code), 'ean' => '', 'description' => $cells['1:' . $r] ?? '',
                                'conf' => self::intOrNull($cells['2:' . $r] ?? ''), 'box' => null, 'spare' => true, 'pallet' => null, 'tab' => $m[1] . '#' . $ti];
                        }
                    }
                    continue;
                }
                $ib = null;
                $ipl = null;
                foreach ($head as $i => $h) {
                    if (in_array(strtolower(trim($h)), ['box', 'imb.', 'imb', 'carton'], true)) {
                        $ib = $i;
                    }
                    if (strtolower(trim($h)) === 'pallet') {
                        $ipl = $i;
                    }
                }
                $joined = strtolower(implode(' ', $head));
                $spare = str_contains($joined, 'ricambio') || str_contains($joined, 'spare');
                $n = (int) ($tb->getAttribute('BodyRowCount') ?: 0);
                for ($r = 1; $r <= $n; $r++) {
                    $code = trim($cells[$ic . ':' . $r] ?? '');
                    if (!preg_match('~^\d{4}-\d{3,4}[A-Za-z]{0,2}$~', $code)) {
                        continue;
                    }
                    $ean = $ie !== null ? ($cells[$ie . ':' . $r] ?? '') : '';
                    [$desc, $eanInText] = self::splitEan($id !== null ? ($cells[$id . ':' . $r] ?? '') : '');
                    if (!preg_match('~^\d{13}$~', $ean)) {
                        $ean = $eanInText;
                    }
                    $rows[] = [
                        'story' => $m[1],
                        'code' => strtoupper($code),
                        'ean' => preg_match('~^\d{13}$~', $ean) ? $ean : '',
                        'description' => $desc,
                        'conf' => $icf !== null ? self::intOrNull($cells[$icf . ':' . $r] ?? '') : null,
                        'box' => $ib !== null ? self::intOrNull($cells[$ib . ':' . $r] ?? '') : null,
                        'spare' => $spare,
                        'pallet' => $ipl !== null ? self::intOrNull($cells[$ipl . ':' . $r] ?? '') : null,
                        'tab' => $m[1] . '#' . $ti,
                    ];
                }
            }
            unset($xp, $doc);
        }
        return $this->rowsCache = $this->place($rows);
    }

    /** Posizione di ogni tabella sul foglio (pagina, x, y) e righe in quell'ordine: i nomi dei file interni cambiano da un IDML all'altro. */
    private function place(array $rows): array
    {
        $where = [];
        foreach ($this->frames() as $f) {
            if ($f['table'] && !isset($where[$f['story']])) {
                $where[$f['story']] = [$f['page'], (int) round($f['x']), (int) round($f['y'])];
            }
        }
        foreach ($rows as $i => $r) {
            $rows[$i]['pos'] = $where[$r['story']] ?? null;
            $rows[$i]['idx'] = $i;
        }
        usort($rows, static function (array $a, array $b): int {
            $k = static fn (array $r): array => $r['pos'] === null ? [1000000, 0, 0, $r['idx']]
                : [ctype_digit((string) $r['pos'][0]) ? (int) $r['pos'][0] : 100000, $r['pos'][2], $r['pos'][1], $r['idx']];
            return $k($a) <=> $k($b);
        });
        return $rows;
    }

    /** @return string[] paragrafi di una storia, escluse le tabelle (i <Br/> separano i paragrafi) */
    private static function paragraphs(\DOMNode $root): array
    {
        $out = [''];
        $walk = static function (\DOMNode $e) use (&$walk, &$out): void {
            foreach ($e->childNodes as $c) {
                if (!$c instanceof \DOMElement || $c->tagName === 'Table') {
                    continue;
                }
                if ($c->tagName === 'Content') {
                    $out[count($out) - 1] .= $c->textContent;
                } elseif ($c->tagName === 'Br') {
                    $out[] = '';
                } else {
                    $walk($c);
                }
            }
        };
        $walk($root);
        return array_values(array_filter(array_map('trim', $out), static fn ($t) => $t !== ''));
    }

    /** Testo, paragrafi e presenza di tabelle di una storia (letta una volta sola; del documento XML non resta nulla). */
    private function story(string $sid): ?array
    {
        if (!array_key_exists($sid, $this->stories)) {
            $doc = $this->doc('Stories/Story_' . $sid . '.xml');
            $this->stories[$sid] = $doc === null ? null : [
                'text' => self::text($doc),
                'paras' => self::paragraphs($doc->documentElement),
                'table' => (new \DOMXPath($doc))->query('//Table')->length > 0,
            ];
        }
        return $this->stories[$sid];
    }

    /**
     * Riquadri di testo di ogni pagina, con posizione e paragrafi.
     * @return array<int, array{page:string,x:float,y:float,text:string,paras:string[],table:bool,story:string}>
     */
    public function frames(): array
    {
        if ($this->framesCache !== null) {
            return $this->framesCache;
        }
        $frames = [];
        $design = $this->doc('designmap.xml');
        $spreads = [];
        foreach ((new \DOMXPath($design))->query('//*[@src]') as $e) {
            $src = $e->getAttribute('src');
            if (str_starts_with($src, 'Spreads/') && str_ends_with($e->nodeName, 'Spread')) {
                $spreads[] = $src;
            }
        }
        unset($design);
        $nums = static fn (string $s): array => array_map('floatval', preg_split('~\s+~', trim($s)) ?: []);
        foreach ($spreads as $src) {
            $sd = $this->doc($src);
            if ($sd === null) {
                continue;
            }
            $xp = new \DOMXPath($sd);
            $sp = $xp->query('//Spread')->item(0);
            if (!$sp) {
                continue;
            }
            $pages = [];
            foreach ($xp->query('./Page', $sp) as $pg) {
                $t = $nums($pg->getAttribute('ItemTransform'));
                $b = $nums($pg->getAttribute('GeometricBounds'));
                if (count($t) < 6 || count($b) < 4) {
                    continue;
                }
                $pages[] = [$pg->getAttribute('Name'), $t[4], $t[4] + $b[3] - $b[1]];
            }
            foreach ($xp->query('.//TextFrame', $sp) as $tf) {
                $t = $nums($tf->getAttribute('ItemTransform'));
                if (count($t) < 6) {
                    continue;
                }
                $xs = [];
                $ys = [];
                foreach ($xp->query('.//PathPointType', $tf) as $p) {
                    $a = $nums($p->getAttribute('Anchor'));
                    if (count($a) >= 2) {
                        $xs[] = $a[0];
                        $ys[] = $a[1];
                    }
                }
                if (!$xs) {
                    continue;
                }
                $x = $t[4] + min($xs);
                $y = $t[5] + min($ys);
                $page = null;
                foreach ($pages as [$n, $a, $b]) {
                    if ($x >= $a - 5 && $x <= $b) {
                        $page = $n;
                        break;
                    }
                }
                $sid = $tf->getAttribute('ParentStory');
                $story = $page === null ? null : $this->story($sid);
                if ($page === null || $story === null || $story['text'] === '') {
                    continue;
                }
                $frames[] = ['page' => $page, 'x' => $x, 'y' => $y, 'text' => $story['text'], 'paras' => $story['paras'], 'table' => $story['table'], 'story' => $sid];
            }
            unset($xp, $sd);
        }
        return $this->framesCache = $frames;
    }

    /** @return array<int, array<int, array>> righe raggruppate per tabella, nell'ordine */
    private static function tables(array $rows): array
    {
        $out = [];
        foreach ($rows as $i => $r) {
            $out[$r['tab'] ?? ('?' . $i)][] = $r;
        }
        return array_values($out);
    }

    /**
     * Allinea due sequenze di codici (sottosequenza comune più lunga): uguali con uguali; tra due punti fissi, un blocco di
     * uguale lunghezza ma codici diversi (refusi) si abbina riga per riga; il resto resta senza corrispondente.
     * Stessa logica di arnoplast/extract/idml.py.
     * @return array<int, array{0:int,1:?int}>
     */
    private static function align(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $L = array_fill(0, $n + 2, array_fill(0, $m + 2, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
            }
        }
        $fixed = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $fixed[] = [$i, $j];
                $i++;
                $j++;
            } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }
        $fixed[] = [$n, $m];
        $out = [];
        $pi = $pj = 0;
        foreach ($fixed as [$fi, $fj]) {
            if ($fi - $pi === $fj - $pj) {
                for ($k = 0; $k < $fi - $pi; $k++) {
                    $out[] = [$pi + $k, $pj + $k];
                }
            } else {
                for ($k = $pi; $k < $fi; $k++) {
                    $out[] = [$k, null];
                }
            }
            if ($fi < $n) {
                $out[] = [$fi, $fj];
            }
            $pi = $fi + 1;
            $pj = $fj + 1;
        }
        return $out;
    }

    /**
     * Collega italiano e inglese riga per riga. Le posizioni dei riquadri cambiano di qualche punto da una lingua all'altra e
     * i nomi dei file interni sono diversi: si abbinano le tabelle (stessa sequenza di codici sulla stessa pagina; poi su
     * un'altra pagina; poi almeno metà dei codici in comune; infine quella che resta sulla stessa pagina) e dentro una tabella
     * le righe per codice, o per posizione dove i codici differiscono. Ogni abbinamento «per posizione» o tra tabelle diverse
     * è segnalato: può nascondere un errore dei file. Gemello di arnoplast/extract/idml.py.
     * @return array{0: array<int, array{0:array,1:?array}>, 1: string[]} coppie e problemi
     */
    public static function pair(array $it, array $en): array
    {
        $problems = [];
        $itTabs = self::tables($it);
        $enTabs = self::tables($en);
        $page = static fn (array $t): ?string => $t[0]['pos'][0] ?? null;
        $seq = static fn (array $t): array => array_column($t, 'code');
        $label = static fn (array $t): string => $t[0]['code'] . '…' . $t[count($t) - 1]['code'];
        $used = [];
        $match = [];
        $take = static function (int $i, int $j) use (&$match, &$used): void {
            $match[$i] = $j;
            $used[$j] = true;
        };
        foreach ($itTabs as $i => $t) {                         // 1) stessa sequenza, stessa pagina
            foreach ($enTabs as $j => $e) {
                if (!isset($used[$j]) && $page($e) === $page($t) && $seq($e) === $seq($t)) {
                    $take($i, $j);
                    break;
                }
            }
        }
        foreach ($itTabs as $i => $t) {                         // 2) stessa sequenza, altra pagina
            if (isset($match[$i])) {
                continue;
            }
            foreach ($enTabs as $j => $e) {
                if (!isset($used[$j]) && $seq($e) === $seq($t)) {
                    $take($i, $j);
                    $problems[] = $label($t) . ': tabella a pagina ' . ($page($t) ?? '?') . ' in italiano, a pagina ' . ($page($e) ?? '?') . ' in inglese';
                    break;
                }
            }
        }
        foreach ($itTabs as $i => $t) {                         // 3) almeno metà dei codici in comune (preferendo la stessa pagina)
            if (isset($match[$i])) {
                continue;
            }
            $best = null;
            $score = 0.0;
            foreach ($enTabs as $j => $e) {
                if (isset($used[$j])) {
                    continue;
                }
                $common = count(array_intersect(array_unique($seq($t)), array_unique($seq($e)))) / max(count($t), count($e));
                $common += $page($e) === $page($t) ? 0.01 : 0;
                if ($common > $score) {
                    $best = $j;
                    $score = $common;
                }
            }
            if ($best !== null && $score >= 0.5) {
                $take($i, $best);
            }
        }
        foreach ($itTabs as $i => $t) {                         // 4) «in ogni caso»: la tabella che resta sulla stessa pagina
            if (isset($match[$i])) {
                continue;
            }
            $free = [];
            foreach ($enTabs as $j => $e) {
                if (!isset($used[$j]) && $page($e) === $page($t)) {
                    $free[] = $j;
                }
            }
            $common = static fn (int $j): int => count(array_intersect(array_unique($seq($t)), array_unique($seq($enTabs[$j]))));
            $any = false;
            foreach ($free as $j) {
                $any = $any || $common($j) > 0;
            }
            if (count($free) === 1 || ($free && $any)) {
                $bj = $free[0];
                foreach ($free as $j) {
                    if ($common($j) > $common($bj)) {
                        $bj = $j;
                    }
                }
                $take($i, $bj);
                $problems[] = 'pagina ' . ($page($t) ?? '?') . ': tabella ' . $label($t) . ' abbinata a ' . $label($enTabs[$bj]) . ' con pochi codici in comune';
            }
        }
        $pairs = [];
        foreach ($itTabs as $i => $t) {
            if (!isset($match[$i])) {
                $problems[] = $label($t) . ' (pagina ' . ($page($t) ?? '?') . '): nessuna tabella inglese corrispondente';
                foreach ($t as $r) {
                    $pairs[] = [$r, null];
                }
                continue;
            }
            $e = $enTabs[$match[$i]];
            $al = self::align($seq($t), $seq($e));
            $seen = [];
            foreach ($al as [$a, $b]) {
                $r = $t[$a];
                if ($b === null) {
                    $problems[] = $r['code'] . ' (pagina ' . ($page($t) ?? '?') . '): riga senza corrispondente inglese';
                    $pairs[] = [$r, null];
                    continue;
                }
                $seen[$b] = true;
                $x = $e[$b];
                if ($x['code'] !== $r['code']) {
                    $problems[] = 'pagina ' . ($page($t) ?? '?') . ': ' . $r['code'] . ' in italiano abbinato per posizione a ' . $x['code'] . ' in inglese';
                }
                foreach (['ean', 'conf', 'box', 'pallet'] as $f) {
                    if ($r[$f] !== $x[$f]) {
                        $problems[] = $r['code'] . ': ' . $f . ' diverso tra le lingue (' . ($r[$f] ?? '—') . ' / ' . ($x[$f] ?? '—') . ')';
                    }
                }
                $pairs[] = [$r, $x];
            }
            foreach ($e as $b => $x) {
                if (!isset($seen[$b])) {
                    $problems[] = $x['code'] . ': riga solo nel file inglese (pagina ' . ($page($e) ?? '?') . ')';
                }
            }
        }
        foreach ($enTabs as $j => $e) {
            if (!isset($used[$j])) {
                $problems[] = $label($e) . ': tabella presente solo nel file inglese';
            }
        }
        return [$pairs, $problems];
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        return trim((string) preg_replace('~[^\p{L}\p{N}]+~u', ' ', $s));
    }

    /**
     * Scheda di ogni prodotto: titolo e caratteristiche, italiano e inglese.
     * @param array<string,string> $names codice scheda => nome italiano
     * @return array{0: array<string, array>, 1: string[]}
     */
    public static function cards(self $it, self $en, array $names): array
    {
        $fi = $it->frames();
        $fe = $en->frames();
        $twin = static function (array $f) use ($fe): ?array {
            foreach ($fe as $e) {
                if ($e['page'] === $f['page'] && abs($e['x'] - $f['x']) < 1 && abs($e['y'] - $f['y']) < 1) {
                    return $e;
                }
            }
            return null;
        };
        $out = [];
        $problems = [];
        foreach ($names as $slug => $name) {
            $hits = array_values(array_filter($fi, static fn ($f) => !$f['table'] && self::norm($f['text']) === self::norm($name)));
            if (!$hits) {
                $problems[] = $slug . ': titolo «' . $name . '» non trovato nell\'IDML';
                continue;
            }
            $t = $hits[0];
            $feats = array_values(array_filter($fi, static fn ($f) => $f['page'] === $t['page'] && !$f['table']
                && str_starts_with(strtoupper($f['text']), 'CARATTERISTICHE') && $f['y'] >= $t['y'] - 5));
            $feat = null;
            foreach ($feats as $f) {
                if ($feat === null || $f['y'] - $t['y'] < $feat['y'] - $t['y']) {
                    $feat = $f;
                }
            }
            // Pagina con più prodotti (più riquadri «CARATTERISTICHE») o titolo ripetuto: l'abbinamento per posizione può sbagliare.
            $onPage = count(array_filter($fi, static fn ($f) => $f['page'] === $t['page'] && !$f['table'] && str_starts_with(strtoupper($f['text']), 'CARATTERISTICHE')));
            $ambiguous = count($hits) > 1 || $onPage > 1;
            $te = $twin($t);
            $fet = $feat ? $twin($feat) : null;
            $a = $feat ? array_slice($feat['paras'], 1) : [];
            $b = $fet ? array_slice($fet['paras'], 1) : [];
            $aligned = $fet !== null && count($a) === count($b);
            if ($ambiguous) {
                $problems[] = $slug . ': pagina con più prodotti o titolo ripetuto: nome e caratteristiche da verificare a mano, non proposti';
            } elseif ($feat && !$aligned) {
                $problems[] = $slug . ': ' . count($a) . ' punti in italiano, ' . count($b) . ' in inglese (le lingue restano indipendenti)';
            }
            $out[$slug] = ['page' => $t['page'], 'title_en' => $te['text'] ?? null, 'features_it' => $a, 'features_en' => $b, 'aligned' => $aligned, 'ambiguous' => $ambiguous];
        }
        return [$out, $problems];
    }
}
