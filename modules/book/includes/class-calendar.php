<?php
/**
 * Calendrier mural des anniversaires (A3 paysage) : naissances, mariages et décès des descendants d'une personne, pour l'année choisie.
 * Une seule page : douze colonnes (les mois) sur trente et une lignes (les jours), avec le jour de la semaine de l'année choisie.
 * Les lignes s'adaptent au nombre de personnes qui fêtent le même jour, la taille du texte aussi : rien ne déborde.
 *
 * Deux parties : TNGBook_Calendar_View (mise en page pure, sans WordPress : testable seule) et TNGBook_Calendar (formulaire, données TNG, téléchargement).
 */
if (!defined('ABSPATH') && !defined('TNGBOOK_CAL_TEST')) exit;

class TNGBook_Calendar_View {
    /** Modèles : couleurs et motif de l'en-tête. 'tint' = fond des samedis / dimanches ; 'months' = couleur de l'en-tête de chaque mois. */
    public static function templates() {
        return [
            'racines' => [
                'label' => 'Racines', 'desc' => 'Vert forêt et crème : un arbre aux racines nues, comme un arbre généalogique',
                'bg' => '#f6f0e4', 'ink' => '#2b2a24', 'head' => '#23402c', 'headInk' => '#f3ead4', 'sub' => '#cdd6bd',
                'b' => '#2f6b3a', 'm' => '#a8571a', 'd' => '#7a7468', 'line' => '#d8cdb4', 'sat' => '#efe6d2', 'sun' => '#e4d6b6',
                'months' => ['#2f5d3a', '#356641', '#3b6f46', '#4a7a45', '#5f8442', '#7a8a3c', '#8e8a36', '#9a7d32', '#9a6a2e', '#8b5a2b', '#74502c', '#5a4a30'],
                'art' => 'roots', 'art1' => '#e9dfc3', 'art2' => '#e9dfc3', 'font' => 'dejavuserifcondensed',
            ],
            'saisons' => [
                'label' => 'Saisons', 'desc' => 'Blanc épuré, un chêne en filigrane, une couleur par saison',
                'bg' => '#ffffff', 'ink' => '#1f2933', 'head' => '#ffffff', 'headInk' => '#1f2933', 'sub' => '#52606d',
                'b' => '#1d7a5c', 'm' => '#c2410c', 'd' => '#6b7280', 'line' => '#e3e7ea', 'sat' => '#f4f6f7', 'sun' => '#e9edef',
                'months' => ['#3b6ea5', '#3b6ea5', '#4f9d69', '#4f9d69', '#4f9d69', '#d99a12', '#d99a12', '#d99a12', '#c8642b', '#c8642b', '#c8642b', '#3b6ea5'],
                'art' => 'oak', 'art1' => '#1d7a5c', 'art2' => '#1d7a5c', 'font' => 'dejavusanscondensed', 'rule' => '#1d7a5c',
            ],
            'pedigree' => [
                'label' => 'Pedigree', 'desc' => 'Bleu nuit et or : les branches d’un arbre de descendance, lignes nettes',
                'bg' => '#f4f6fa', 'ink' => '#14213d', 'head' => '#14213d', 'headInk' => '#ffffff', 'sub' => '#c9d3ea',
                'b' => '#1d4ed8', 'm' => '#9a6a00', 'd' => '#64748b', 'line' => '#cfd6e4', 'sat' => '#e8ecf5', 'sun' => '#dbe2f0',
                'months' => ['#14213d', '#1b2a4a', '#14213d', '#1b2a4a', '#14213d', '#1b2a4a', '#14213d', '#1b2a4a', '#14213d', '#1b2a4a', '#14213d', '#1b2a4a'],
                'art' => 'pedigree', 'art1' => '#c9a227', 'art2' => '#e8d9a0', 'font' => 'dejavusanscondensed', 'rule' => '#c9a227',
            ],
            'helice' => [
                'label' => 'Hélice', 'desc' => 'Double hélice d’ADN et un dégradé de couleurs sur les douze mois',
                'bg' => '#fbfbfd', 'ink' => '#1b1530', 'head' => '#2b1b4d', 'headInk' => '#ffffff', 'sub' => '#d6cdf0',
                'b' => '#0b8a79', 'm' => '#c2255c', 'd' => '#7c7a8c', 'line' => '#e1def0', 'sat' => '#f1effa', 'sun' => '#e6e2f6',
                'months' => ['#d6334f', '#dd5a30', '#d98a1c', '#b99a00', '#7fa81f', '#2f9e50', '#12988a', '#1c82b8', '#3463c9', '#6050c9', '#8f45b8', '#b53c98'],
                'art' => 'helix', 'art1' => '#2fd0b8', 'art2' => '#ff6fa3', 'font' => 'dejavusanscondensed',
            ],
        ];
    }

    /** Textes du document (le calendrier est dans la langue du livre). */
    /** Texte par défaut de la légende (sans mise en forme), dans la langue donnée. */
    public static function legend_default($l) {
        $L = self::lang($l);
        return '* ' . $L['b'] . '   × ' . $L['m'] . '   † ' . $L['d'] . '   —   ' . $L['mile'];
    }

    public static function lang($l) {
        $t = [
            'fr' => [
                'months' => ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'],
                'days' => ['lu', 'ma', 'me', 'je', 've', 'sa', 'di'],
                'title' => 'Anniversaires de la famille', 'desc_of' => 'Descendants de', 'gens' => 'générations', 'gen' => 'génération', 'people' => 'personnes',
                'b' => 'naissance (âge atteint)', 'm' => 'mariage (années de mariage)', 'd' => 'décès (année)', 'born' => 'né(e) en', 'mile' => 'en gras sur fond coloré : anniversaires ronds',
            ],
            'en' => [
                'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                'days' => ['mo', 'tu', 'we', 'th', 'fr', 'sa', 'su'],
                'title' => 'Family birthdays', 'desc_of' => 'Descendants of', 'gens' => 'generations', 'gen' => 'generation', 'people' => 'people',
                'b' => 'birth (age reached)', 'm' => 'marriage (years married)', 'd' => 'death (year)', 'born' => 'born', 'mile' => 'bold on a coloured background: milestone anniversaries',
            ],
            'es' => [
                'months' => ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
                'days' => ['lu', 'ma', 'mi', 'ju', 'vi', 'sá', 'do'],
                'title' => 'Cumpleaños de la familia', 'desc_of' => 'Descendientes de', 'gens' => 'generaciones', 'gen' => 'generación', 'people' => 'personas',
                'b' => 'nacimiento (edad cumplida)', 'm' => 'matrimonio (años de casados)', 'd' => 'defunción (año)', 'born' => 'nacido/a en', 'mile' => 'en negrita sobre fondo de color: aniversarios redondos',
            ],
            'ca' => [
                'months' => ['Gener', 'Febrer', 'Març', 'Abril', 'Maig', 'Juny', 'Juliol', 'Agost', 'Setembre', 'Octubre', 'Novembre', 'Desembre'],
                'days' => ['dl', 'dm', 'dc', 'dj', 'dv', 'ds', 'dg'],
                'title' => 'Aniversaris de la família', 'desc_of' => 'Descendents de', 'gens' => 'generacions', 'gen' => 'generació', 'people' => 'persones',
                'b' => 'naixement (edat assolida)', 'm' => 'matrimoni (anys de casats)', 'd' => 'defunció (any)', 'born' => 'nascut/da el', 'mile' => 'en negreta sobre fons de color: aniversaris rodons',
            ],
        ];
        return isset($t[$l]) ? $t[$l] : $t['fr'];
    }

    private static function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    private static function len($s) { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s); }

    private static function sub($s, $n) {
        return function_exists('mb_substr') ? mb_substr($s, 0, max(1, $n), 'UTF-8') : substr($s, 0, max(1, $n));
    }

    /** Raccourcit à $n caractères en gardant la fin (« · 75 », « · *1887 ») : c'est l'âge ou l'année qui compte. */
    private static function cut($s, $n) {
        if (self::len($s) <= $n) return $s;
        $p = strrpos($s, ' · ');
        if ($p !== false) {
            $tail = substr($s, $p);
            $tl = self::len($tail);
            if ($tl < $n - 3) return self::sub(substr($s, 0, $p), $n - $tl - 1) . '…' . $tail;
        }
        return self::sub($s, $n - 1) . '…';
    }

    /** Largeur estimée d'un texte, en em (polices DejaVu condensées) : les majuscules et les « m » pèsent plus que les « i ». */
    public static function wid($s) {
        $w = 0.0;
        $chars = function_exists('mb_str_split') ? mb_str_split((string) $s, 1, 'UTF-8') : preg_split('//u', (string) $s, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $c) {
            if (strpos("iljtf.,;:·'!|", $c) !== false) $w += 0.30;
            elseif ($c === ' ') $w += 0.32;
            elseif ($c === 'm' || $c === 'w') $w += 0.86;
            elseif ($c === 'M' || $c === 'W') $w += 0.98;
            elseif (preg_match('/^\p{Lu}$/u', $c)) $w += 0.68;
            elseif (preg_match('/^\d$/', $c)) $w += 0.58;
            elseif (preg_match('/^[\-–—&×†*]$/u', $c)) $w += 0.50;
            else $w += 0.56;
        }
        return $w * 1.04;
    }

    /** Raccourcit à la largeur $b (mm) en gardant la fin (« · 75 », « · *1887 ») : c'est l'âge ou l'année qui compte. $mw mesure un texte en mm. */
    private static function cutw($s, $b, $mw) {
        if ($mw($s) <= $b) return $s;
        $head = $s; $tail = '';
        $p = strrpos($s, ' · ');
        if ($p !== false) { $tail = substr($s, $p); $head = substr($s, 0, $p); }
        $n = self::len($head);
        while ($n > 1 && $mw(self::sub($head, $n) . '…' . $tail) > $b) $n--;
        return self::sub($head, $n) . '…' . $tail;
    }

    /**
     * Découpe un anniversaire en une ou deux lignes de largeur $b (mm) au plus, aux espaces : le symbole reste avec le prénom,
     * l'âge ou l'année (« · 75 ») reste d'un seul bloc. Les noms de famille passent à la ligne avant d'être coupés ;
     * au-delà de deux lignes, seule la fin est raccourcie (« … · 75 »). $mw : fonction qui mesure un texte en mm.
     */
    public static function wrap($s, $b, $mw) {
        $s = (string) $s;
        if ($mw($s) <= $b) return [$s];
        $tail = '';
        $p = strrpos($s, ' · ');
        if ($p !== false) { $tail = substr($s, $p + 1); $s = substr($s, 0, $p); }
        $w = preg_split('/ +/', trim($s));
        if (count($w) > 1 && self::len($w[0]) <= 2) { $w[1] = $w[0] . ' ' . $w[1]; array_shift($w); }   // symbole + prénom
        if ($tail !== '') $w[] = $tail;
        $lines = []; $cur = '';
        foreach ($w as $x) {
            if ($cur === '') $cur = $x;
            elseif ($mw($cur . ' ' . $x) <= $b) $cur .= ' ' . $x;
            else { $lines[] = $cur; $cur = $x; }
        }
        if ($cur !== '') $lines[] = $cur;
        if (count($lines) > 2) {
            $rest = implode(' ', array_slice($lines, 1));
            $lines = [$lines[0], self::cutw($rest, $b, $mw)];
        }
        foreach ($lines as $i => $l) $lines[$i] = self::cutw($l, $b, $mw);
        return $lines;
    }

    /** Texte noir ou blanc selon la clarté du fond. */
    private static function inkOn($hex) {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2)); $g = hexdec(substr($hex, 2, 2)); $b = hexdec(substr($hex, 4, 2));
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#1b1b1b' : '#ffffff';
    }

    /* ---------- Couleurs ---------- */

    public static function hex($v, $def = '') {
        $v = trim((string) $v);
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $v, $m)) return '#' . strtolower($m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        return preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : $def;
    }

    private static function rgbOf($hex) {
        $hex = ltrim(self::hex($hex, '#808080'), '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function lum($hex) {
        list($r, $g, $b) = self::rgbOf($hex);
        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    /** Mélange : $t = 0 donne $a, $t = 1 donne $b. */
    public static function mix($a, $b, $t) {
        $x = self::rgbOf($a); $y = self::rgbOf($b);
        $o = '#';
        for ($i = 0; $i < 3; $i++) $o .= str_pad(dechex((int) round($x[$i] + ($y[$i] - $x[$i]) * $t)), 2, '0', STR_PAD_LEFT);
        return $o;
    }

    /** Couleur de texte lisible sur $bg : on fonce (ou éclaircit) $c jusqu'à un contraste suffisant. */
    public static function readable($c, $bg) {
        $c = self::hex($c, '#333333');
        $to = self::lum($bg) > 128 ? '#000000' : '#ffffff';
        for ($i = 0; $i < 10 && abs(self::lum($c) - self::lum($bg)) < 95; $i++) $c = self::mix($c, $to, 0.2);
        return $c;
    }

    /** Teinte tournée de $deg degrés (sert à trouver une couleur d'accompagnement quand le site n'en offre qu'une). */
    public static function rotate($hex, $deg) {
        list($r, $g, $b) = self::rgbOf($hex);
        $r /= 255; $g /= 255; $b /= 255;
        $mx = max($r, $g, $b); $mn = min($r, $g, $b); $l = ($mx + $mn) / 2; $d = $mx - $mn;
        if ($d == 0) return self::hex($hex);
        $sat = $l > 0.5 ? $d / (2 - $mx - $mn) : $d / ($mx + $mn);
        if ($mx == $r) $h = fmod((($g - $b) / $d) + 6, 6); elseif ($mx == $g) $h = (($b - $r) / $d) + 2; else $h = (($r - $g) / $d) + 4;
        $h = fmod(($h * 60 + $deg + 360), 360) / 360;
        $q = $l < 0.5 ? $l * (1 + $sat) : $l + $sat - $l * $sat; $p = 2 * $l - $q;
        $f = function ($t) use ($p, $q) {
            if ($t < 0) $t += 1; if ($t > 1) $t -= 1;
            if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
            if ($t < 1 / 2) return $q;
            if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
            return $p;
        };
        return sprintf('#%02x%02x%02x', round($f($h + 1 / 3) * 255), round($f($h) * 255), round($f($h - 1 / 3) * 255));
    }

    /** Remplace les couleurs du modèle par celles de $p (head, bg, ink, b, m, d : toutes facultatives) et recalcule les dérivées. */
    public static function apply_palette(array $t, array $p) {
        $bg = self::hex(isset($p['bg']) ? $p['bg'] : '', $t['bg']);
        $ink = self::hex(isset($p['ink']) ? $p['ink'] : '', $t['ink']);
        $head = self::hex(isset($p['head']) ? $p['head'] : '', $t['head']);
        $t['bg'] = $bg; $t['ink'] = $ink; $t['head'] = $head;
        $t['headInk'] = self::lum($head) > 160 ? '#1b1b1b' : '#ffffff';
        $t['sub'] = self::mix($head, $t['headInk'], 0.78);
        $t['b'] = self::readable(self::hex(isset($p['b']) ? $p['b'] : '', $t['b']), $bg);
        $t['m'] = self::readable(self::hex(isset($p['m']) ? $p['m'] : '', $t['m']), $bg);
        $t['d'] = self::readable(self::hex(isset($p['d']) ? $p['d'] : '', self::mix($ink, $bg, 0.45)), $bg);
        $t['line'] = self::mix($bg, $ink, 0.14);
        $t['sat'] = self::mix($bg, $ink, 0.05);
        $t['sun'] = self::mix($bg, $ink, 0.10);
        $base = self::lum($head) > 200 ? $t['b'] : $head;
        $t['months'] = [];
        for ($i = 0; $i < 12; $i++) $t['months'][] = $i % 2 ? self::mix($base, '#000000', 0.12) : $base;
        if (self::lum($head) < 150) { $t['art1'] = $t['headInk']; $t['art2'] = self::mix($t['headInk'], $head, 0.35); unset($t['rule']); }
        else { $t['art1'] = $t['b']; $t['art2'] = $t['m']; $t['rule'] = $t['b']; }
        return $t;
    }

    /* ---------- Motifs de l'en-tête (GD, PNG transparent) ---------- */

    private static function rgb($im, $hex, $alpha = 0) {
        $hex = ltrim((string) $hex, '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) $hex = '888888';
        return imagecolorallocatealpha($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
    }

    private static function canvas($w, $h) {
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        imagealphablending($im, true);
        return $im;
    }

    private static function png($im, $w, $h) {
        $out = self::canvas($w, $h);
        imagealphablending($out, false);
        imagecopyresampled($out, $im, 0, 0, 0, 0, $w, $h, imagesx($im), imagesy($im));
        imagesavealpha($out, true);
        imagedestroy($im);
        ob_start();
        imagepng($out, null, 7);
        $b = ob_get_clean();
        imagedestroy($out);
        return $b;
    }

    /** Branches d'un arbre de descendance : un fondateur à gauche, deux enfants, quatre petits-enfants, huit arrière-petits-enfants. */
    private static function pedigree($c1, $c2, $w = 520, $h = 260) {
        $S = 3; $W = $w * $S; $H = $h * $S;
        $im = self::canvas($W, $H);
        $a = self::rgb($im, $c1); $b = self::rgb($im, $c2);
        imagesetthickness($im, 3 * $S);
        $cols = 4; $gap = $W / ($cols + 0.35);
        $ys = [[$H / 2]];
        for ($l = 1; $l < $cols; $l++) {
            $n = 1 << $l; $row = [];
            for ($i = 0; $i < $n; $i++) $row[] = $H * (($i + 0.5) / $n);
            $ys[] = $row;
        }
        for ($l = 0; $l < $cols - 1; $l++) {
            $x0 = $gap * ($l + 0.35); $x1 = $gap * ($l + 1.35); $xm = ($x0 + $x1) / 2;
            foreach ($ys[$l] as $i => $y) {
                $ya = $ys[$l + 1][2 * $i]; $yb = $ys[$l + 1][2 * $i + 1];
                $col = $l % 2 ? $b : $a;
                imageline($im, (int) $x0, (int) $y, (int) $xm, (int) $y, $col);
                imageline($im, (int) $xm, (int) $ya, (int) $xm, (int) $yb, $col);
                imageline($im, (int) $xm, (int) $ya, (int) $x1, (int) $ya, $col);
                imageline($im, (int) $xm, (int) $yb, (int) $x1, (int) $yb, $col);
            }
        }
        for ($l = 0; $l < $cols; $l++) {
            $x = $gap * ($l + 0.35) + ($l === 0 ? 0 : 0);
            $r = (13 - 2 * $l) * $S;
            foreach ($ys[$l] as $y) {
                imagefilledellipse($im, (int) $x, (int) $y, $r * 2, $r * 2, $l % 2 ? $b : $a);
            }
        }
        return self::png($im, $w, $h);
    }

    /** Double hélice d'ADN : deux brins qui se croisent et des barreaux. */
    private static function helix($c1, $c2, $w = 560, $h = 250) {
        $S = 3; $W = $w * $S; $H = $h * $S;
        $im = self::canvas($W, $H);
        $a = self::rgb($im, $c1); $b = self::rgb($im, $c2); $r = self::rgb($im, $c2, 70);
        $mid = $H / 2; $amp = $H * 0.36; $turns = 2.5; $n = 360;
        imagesetthickness($im, 2 * $S);
        for ($i = 0; $i <= $n; $i += 9) {
            $x = $W * 0.04 + ($W * 0.92) * $i / $n; $ph = 2 * M_PI * $turns * $i / $n;
            imageline($im, (int) $x, (int) ($mid + sin($ph) * $amp), (int) $x, (int) ($mid - sin($ph) * $amp), $r);
        }
        imagesetthickness($im, 5 * $S);
        $px = [null, null];
        for ($i = 0; $i <= $n; $i++) {
            $x = $W * 0.04 + ($W * 0.92) * $i / $n; $ph = 2 * M_PI * $turns * $i / $n;
            $y1 = $mid + sin($ph) * $amp; $y2 = $mid - sin($ph) * $amp;
            if ($px[0] !== null) {
                imageline($im, (int) $px[0][0], (int) $px[0][1], (int) $x, (int) $y1, $a);
                imageline($im, (int) $px[1][0], (int) $px[1][1], (int) $x, (int) $y2, $b);
            }
            $px = [[$x, $y1], [$x, $y2]];
        }
        return self::png($im, $w, $h);
    }

    private static function art($t) {
        if (!function_exists('imagecreatetruecolor')) return '';
        try {
            if ($t['art'] === 'pedigree') $bin = self::pedigree($t['art1'], $t['art2']);
            elseif ($t['art'] === 'helix') $bin = self::helix($t['art1'], $t['art2']);
            elseif (class_exists('TNGBook_Art')) $bin = TNGBook_Art::tree($t['art1'], 420, 350, $t['art']);
            else return '';
        } catch (Throwable $e) {
            return '';
        }
        return $bin ? 'data:image/png;base64,' . base64_encode($bin) : '';
    }

    /* ---------- Mise en page ---------- */

    /**
     * @param array $entries [ ['m' => 1..12, 'd' => 1..31, 't' => b|m|d, 'text' => …, 'mile' => bool, 'dead' => bool], … ]
     * @param array $o       year, template, lang, title (facultatif), family, root, gens, people, print (bool : @page pour le navigateur)
     * @return array ['html' => …, 'font' => pt, 'line' => mm] ; le document tient toujours sur une page
     */
    public static function render(array $entries, array $o) {
        $tpls = self::templates();
        $t = isset($tpls[$o['template']]) ? $tpls[$o['template']] : $tpls['racines'];
        if (!empty($o['palette']) && is_array($o['palette'])) $t = self::apply_palette($t, $o['palette']);
        $L = self::lang(isset($o['lang']) ? $o['lang'] : 'fr');
        $Y = (int) $o['year'];
        $leap = ($Y % 4 === 0 && $Y % 100 !== 0) || $Y % 400 === 0;
        $dim = [31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        // cellules : [mois][jour] => entrées triées
        $cell = [];
        $order = ['b' => 0, 'm' => 1, 'd' => 2];
        foreach ($entries as $e) {
            $m = (int) $e['m']; $d = (int) $e['d'];
            if ($m < 1 || $m > 12 || $d < 1 || $d > $dim[$m - 1]) continue;
            $cell[$m][$d][] = $e;
        }
        foreach ($cell as $m => $days) foreach ($days as $d => $list) {
            usort($list, function ($x, $y) use ($order) {
                $c = $order[$x['t']] - $order[$y['t']];
                return $c ?: strcmp((string) $x['text'], (string) $y['text']);
            });
            $cell[$m][$d] = $list;
        }

        $pageW = 400.0; $pageH = 277.0;
        $headH = 31.0; $footH = 7.0; $monthH = 7.5; $safety = 7.0;
        $avail = $pageH - $headH - $footH - $monthH - $safety;
        $dayW = 9.0; $colW = ($pageW - 0.0) / 12; $txtW = $colW - $dayW - 0.3;

        // taille du texte : la plus grande pour laquelle tout tient. Un anniversaire occupe une ou deux lignes (jamais de prénom coupé) ;
        // une ligne de jour a la hauteur du plus grand nombre de lignes de ce jour, tous mois confondus.
        $syms = ['b' => '*', 'm' => '×', 'd' => '†'];
        $measure = (isset($o['measure']) && is_callable($o['measure'])) ? $o['measure'] : null;
        $mwFor = function ($f, $style) use ($measure, $t) {
            if ($measure) return function ($x) use ($measure, $f, $style, $t) { return $measure($x, $f, $style, $t['font']); };
            return function ($x) use ($f) { return self::wid($x) * 0.3528 * $f; };
        };
        $budget = $txtW - 1.6;   // marge de la cellule et de sécurité
        $try = function ($f) use ($cell, $syms, $mwFor, $budget, $avail) {
            $ln = []; $tx = []; $tot = 0; $tokOk = true; $cut = false;
            for ($d = 1; $d <= 31; $d++) {
                $mx = 1;
                for ($m = 1; $m <= 12; $m++) {
                    if (empty($cell[$m][$d])) continue;
                    $sum = 0;
                    foreach ($cell[$m][$d] as $k => $e) {
                        $mw = $mwFor($f, !empty($e['mile']) ? 'B' : (!empty($e['dead']) ? 'I' : ''));
                        $full = $syms[$e['t']] . ' ' . $e['text'];
                        $wl = self::wrap($full, $budget, $mw);
                        $tx[$m][$d][$k] = $wl;
                        if (strpos(implode('', $wl), '…') !== false) $cut = true;
                        $sum += count($wl);
                        $first = preg_split('/ /', $full);
                        if ($mw($first[0] . ' ' . (isset($first[1]) ? $first[1] : '')) > $budget) $tokOk = false;   // un prénom ne tient pas sur une ligne
                    }
                    $mx = max($mx, $sum);
                }
                $ln[$d] = $mx; $tot += $mx;
            }
            $u = $avail / $tot;
            return ['ok' => $tokOk && $f <= $u * 2.835 * 0.84, 'cut' => $cut, 'u' => $u, 'lines' => $ln, 'texts' => $tx];
        };
        // 1re passe : la plus grande taille pour laquelle aucun texte n'est raccourci ; sinon 2e passe en acceptant de raccourcir le nom.
        $search = function ($strict) use ($try) {
            $lo = 4.6; $hi = 9.5;
            $good = function ($r) use ($strict) { return $r['ok'] && (!$strict || !$r['cut']); };
            $best = $try($lo);
            if ($strict && !$good($best)) return null;
            $r = $try($hi);
            if ($good($r)) return [$hi, $r];
            for ($it = 0; $it < 9; $it++) {
                $mid = ($lo + $hi) / 2;
                $r = $try($mid);
                if ($good($r)) { $lo = $mid; $best = $r; } else { $hi = $mid; }
            }
            return [$lo, $best];
        };
        $res = $search(true);
        if (!$res) $res = $search(false);
        list($lo, $best) = $res;
        $fpt = $lo; $u = $best['u']; $lines = $best['lines']; $texts = $best['texts']; $cap = $budget;

        $css = 'body{margin:0;padding:0;background-color:' . $t['bg'] . ';color:' . $t['ink'] . ';font-family:' . $t['font'] . ',sans-serif;}'
            . 'table{border-collapse:collapse;}'
            . '.hd{width:' . $pageW . 'mm;background-color:' . $t['head'] . ';}'
            . '.hd td{vertical-align:middle;color:' . $t['headInk'] . ';padding:0 5mm;height:' . $headH . 'mm;}'
            . '.ttl{font-size:' . (!empty($o['logo']['src']) ? '21' : '26') . 'pt;font-weight:bold;line-height:1.05;}'
            . '.sub{font-size:12pt;color:' . $t['sub'] . ';}'
            . '.yr{font-size:70pt;font-weight:bold;text-align:right;line-height:1;}'
            . '.g{width:' . $pageW . 'mm;}'
            . '.g td{padding:0;border-bottom:0.2mm solid ' . $t['line'] . ';border-right:0.2mm solid ' . $t['line'] . ';vertical-align:top;}'
            . '.g td.mh{height:' . $monthH . 'mm;font-size:11pt;font-weight:bold;text-align:center;vertical-align:middle;border-right:0.4mm solid ' . $t['bg'] . ';}'
            . '.g td.dl{line-height:' . round($u, 3) . 'mm;width:' . $dayW . 'mm;white-space:nowrap;font-size:' . round(min(6.3, max(4.4, $fpt)), 1) . 'pt;text-align:left;padding-left:0.8mm;color:' . $t['d'] . ';}'
            . '.g td.dl b{color:' . $t['ink'] . ';}'
            . '.g td.c{line-height:' . round($u, 3) . 'mm;width:' . round($txtW, 2) . 'mm;padding-left:0.6mm;font-size:' . round($fpt, 2) . 'pt;}'
            . '.g td.x{background-color:' . $t['sun'] . ';}'
            . '.g td.sa{background-color:' . $t['sat'] . ';}'
            . '.g td.su{background-color:' . $t['sun'] . ';}'
            . '.e{line-height:' . round($u / ($fpt * 0.3528), 4) . ';white-space:nowrap;}'
            . '.eb{color:' . $t['b'] . ';}.em{color:' . $t['m'] . ';}.ed{color:' . $t['d'] . ';}'
            . '.dead{font-style:italic;}.mile{font-weight:bold;}'
            . '.mile.eb{background-color:' . self::mix($t['b'], $t['bg'], 0.82) . ';}.mile.em{background-color:' . self::mix($t['m'], $t['bg'], 0.82) . ';}.mile.ed{background-color:' . self::mix($t['d'], $t['bg'], 0.82) . ';}'
            . '.ft{width:' . $pageW . 'mm;font-size:8pt;color:' . $t['d'] . ';}.ft td{height:' . $footH . 'mm;vertical-align:bottom;}';
        if (!empty($t['rule'])) $css .= '.hd{border-bottom:1.2mm solid ' . $t['rule'] . ';}';

        // en-tête
        $art = self::art($t);
        $title = isset($o['title']) && $o['title'] !== '' ? $o['title'] : $L['title'] . (!empty($o['family']) ? ' ' . $o['family'] : '');
        $sub = $L['desc_of'] . ' ' . (isset($o['root']) ? $o['root'] : '');
        $gens = (int) (isset($o['gens']) ? $o['gens'] : 0);
        $sub .= ' · ' . $gens . ' ' . ($gens > 1 ? $L['gens'] : $L['gen']) . ' · ' . (int) (isset($o['people']) ? $o['people'] : 0) . ' ' . $L['people'];
        $logo = '';
        if (!empty($o['logo']['src'])) {
            $lw = max(1, (int) $o['logo']['w']); $lh = max(1, (int) $o['logo']['h']);
            $k = min(46.0 / $lw, 22.0 / $lh);
            $logo = '<td style="width:54mm;text-align:center"><table style="margin:0 auto;background-color:#ffffff"><tr><td style="padding:2mm;height:auto;background-color:#ffffff;vertical-align:middle">'
                . '<img src="' . $o['logo']['src'] . '" style="width:' . round($lw * $k, 2) . 'mm;height:' . round($lh * $k, 2) . 'mm"></td></tr></table></td>';
        }
        $hd = '<table class="hd"><tr>' . $logo
            . '<td style="width:' . ($logo ? 171 : 225) . 'mm"><div class="ttl">' . self::h($title) . '</div>'  . (($o['subtitle'] ?? 1) ? '<div class="sub">' . self::h($sub) . '</div>' : '') . '</td>'
            . '<td style="width:85mm;text-align:center">' . ($art ? '<img src="' . $art . '" style="height:25mm">' : '') . '</td>'
            . '<td style="width:90mm"><div class="yr">' . $Y . '</div></td>'
            . '</tr></table>';

        // grille
        $g = '<table class="g"><tr>';
        for ($m = 1; $m <= 12; $m++) {
            $bg = $t['months'][$m - 1];
            $g .= '<td class="mh" colspan="2" style="background-color:' . $bg . ';color:' . self::inkOn($bg) . '">' . self::h($L['months'][$m - 1]) . '</td>';
        }
        $g .= '</tr>';
        for ($d = 1; $d <= 31; $d++) {
            $hmm = round($lines[$d] * $u, 3);
            $g .= '<tr style="height:' . $hmm . 'mm">';
            for ($m = 1; $m <= 12; $m++) {
                if ($d > $dim[$m - 1]) { $g .= '<td class="x" colspan="2" style="height:' . $hmm . 'mm"></td>'; continue; }
                $wd = (int) gmdate('N', gmmktime(12, 0, 0, $m, $d, $Y));
                $cls = $wd === 6 ? ' sa' : ($wd === 7 ? ' su' : '');
                $g .= '<td class="dl' . $cls . '" style="height:' . $hmm . 'mm"><b>' . $d . '</b> ' . self::h($L['days'][$wd - 1]) . '</td><td class="c' . $cls . '">';
                foreach (isset($cell[$m][$d]) ? $cell[$m][$d] : [] as $k => $e) {
                    $wl = $texts[$m][$d][$k];
                    $g .= '<div class="e e' . $e['t'] . (!empty($e['mile']) ? ' mile' : '') . (!empty($e['dead']) ? ' dead' : '') . '" style="height:' . round(count($wl) * $u, 3) . 'mm">' . implode('<br>', array_map(function ($x) { return self::h($x); }, $wl)) . '</div>';
                }
                $g .= '</td>';
            }
            $g .= '</tr>';
        }
        $g .= '</table>';

        if (isset($o['legend']) && !$o['legend']) $lg = '';
        elseif (isset($o['legend_text']) && trim((string) $o['legend_text']) !== '') $lg = self::h($o['legend_text']);
        else $lg = '* ' . self::h($L['b']) . ' &nbsp; × ' . self::h($L['m']) . ' &nbsp; † ' . self::h($L['d']) . ' &nbsp; — &nbsp; <span class="mile eb">&nbsp;' . self::h(preg_replace('/:.*$/u', '', $L['mile'])) . '&nbsp;</span> : ' . self::h(preg_replace('/^[^:]*:\\s*/u', '', $L['mile']));
        $ft = '<table class="ft"><tr><td>' . $lg . '</td><td style="text-align:right">TNG Suite</td></tr></table>';

        // format A2 : tout est calculé en A3 puis agrandi d'un bloc (la mise en page et les retours à la ligne restent identiques)
        $S = (isset($o['size']) && $o['size'] === 'a2') ? 574.0 / 400.0 : 1.0;
        if ($S !== 1.0) {
            $scale = function ($x) use ($S) {
                return preg_replace_callback('/src="[^"]*"|(\d+(?:\.\d+)?)(mm|pt)\b/', function ($mm) use ($S) {
                    return !isset($mm[1]) || $mm[1] === '' ? $mm[0] : round((float) $mm[1] * $S, 3) . $mm[2];
                }, $x);
            };
            $css = $scale($css); $hd = $scale($hd); $g = $scale($g); $ft = $scale($ft);
            $pageW = round($pageW * $S, 2);
        }
        if (!empty($o['print'])) $css = '@page{size:' . ($S !== 1.0 ? 'A2' : 'A3') . ' landscape;margin:10mm;}html{background:#fff}body{width:' . $pageW . 'mm;}' . $css;

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . self::h($title . ' ' . $Y) . '</title><style>' . $css . '</style></head><body>' . $hd . $g . $ft . '</body></html>';
        return ['html' => $html, 'font' => $fpt, 'line' => $u, 'cap' => round($cap, 1), 'lines' => array_sum($lines)];
    }
}

if (defined('ABSPATH')) {
    class TNGBook_Calendar {
        const OPT = 'tngbook_calendar';

        public static function init() {
            add_action('admin_post_tngbook_calendar', [__CLASS__, 'generate']);
        }

        /** Année proposée : l'année prochaine à partir de novembre, sinon l'année en cours. */
        public static function default_year() {
            $y = (int) wp_date('Y');
            return (int) wp_date('n') >= 11 ? $y + 1 : $y;
        }

        public static function defaults() {
            $b = TNGBook::opts();
            return [
                'personID' => (string) $b['personID'], 'tree' => (string) $b['tree'], 'year' => self::default_year(),
                'down' => max(1, min(12, (int) ($b['gen_down'] ?: 6))), 'lang' => (string) $b['lang'], 'template' => 'racines', 'format' => TNGBook::mpdf_available() ? 'pdf' : 'html',
                'births' => 1, 'marriages' => 1, 'deaths' => 0, 'spouses' => 1, 'steps' => 0, 'siblings' => 0, 'subtitle' => 1, 'usual' => 'Surnom', 'legend' => 1, 'legend_texts' => [], 'size' => 'a3', 'dead' => 1, 'living' => $b['living'] === 'include' ? 1 : 0, 'names' => 'short', 'title' => '',
                'palette' => 'site', 'colors' => [], 'logo' => 'site', 'logo_id' => 0,
            ];
        }

        public static function sanitize(array $in) {
            $d = self::defaults();
            $o = [];
            $o['personID'] = preg_replace('/[^\w\-.]/u', '', (string) ($in['personID'] ?? ''));
            $o['tree'] = preg_replace('/[^\w\-.]/u', '', (string) ($in['tree'] ?? ''));
            $y = (int) ($in['year'] ?? $d['year']);
            $o['year'] = ($y >= 1583 && $y <= 2200) ? $y : $d['year'];
            $o['down'] = max(1, min(15, (int) ($in['down'] ?? $d['down'])));
            $o['lang'] = isset(TNGBook::langs()[$in['lang'] ?? '']) ? $in['lang'] : $d['lang'];
            $o['template'] = isset(TNGBook_Calendar_View::templates()[$in['template'] ?? '']) ? $in['template'] : 'racines';
            $o['format'] = ($in['format'] ?? '') === 'html' ? 'html' : 'pdf';
            $o['size'] = ($in['size'] ?? '') === 'a2' ? 'a2' : 'a3';
            $o['usual'] = function_exists('mb_substr') ? mb_substr(sanitize_text_field((string) ($in['usual'] ?? '')), 0, 80, 'UTF-8') : substr(sanitize_text_field((string) ($in['usual'] ?? '')), 0, 80);
            $o['legend_texts'] = [];
            foreach (array_keys(TNGBook::langs()) as $lc) {
                $tx = isset($in['legend_texts'][$lc]) && is_string($in['legend_texts'][$lc]) ? sanitize_text_field($in['legend_texts'][$lc]) : '';
                $tx = function_exists('mb_substr') ? mb_substr($tx, 0, 200, 'UTF-8') : substr($tx, 0, 200);
                if ($tx !== '') $o['legend_texts'][$lc] = $tx;
            }
            foreach (['births', 'marriages', 'deaths', 'spouses', 'steps', 'siblings', 'subtitle', 'legend', 'dead', 'living'] as $k) $o[$k] = empty($in[$k]) ? 0 : 1;
            $o['names'] = in_array($in['names'] ?? '', ['full', 'short', 'first'], true) ? $in['names'] : 'short';
            $o['palette'] = in_array($in['palette'] ?? '', ['template', 'site', 'custom'], true) ? $in['palette'] : 'site';
            $o['colors'] = [];
            foreach (['head', 'bg', 'ink', 'b', 'm', 'd'] as $k) {
                $c = TNGBook_Calendar_View::hex(isset($in['colors'][$k]) ? $in['colors'][$k] : '');
                if ($c !== '') $o['colors'][$k] = $c;
            }
            $o['logo'] = in_array($in['logo'] ?? '', ['none', 'site', 'custom'], true) ? $in['logo'] : 'site';
            $o['logo_id'] = absint($in['logo_id'] ?? 0);
            $o['title'] = function_exists('mb_substr') ? mb_substr(sanitize_text_field((string) ($in['title'] ?? '')), 0, 80, 'UTF-8') : substr(sanitize_text_field((string) ($in['title'] ?? '')), 0, 80);
            return $o;
        }

        /* ---------- Couleurs et logo du site ---------- */

        private static function resolve_color($v, array $pal) {
            $v = trim((string) $v);
            if (preg_match('/var\(--wp--preset--color--([a-z0-9-]+)\)/i', $v, $m) || preg_match('/^var:preset\|color\|([a-z0-9-]+)$/i', $v, $m)) return isset($pal[$m[1]]) ? $pal[$m[1]] : '';
            return TNGBook_Calendar_View::hex($v);
        }

        private static function saturated($hex) {
            $h = ltrim(TNGBook_Calendar_View::hex($hex, '#808080'), '#');
            $r = hexdec(substr($h, 0, 2)); $g = hexdec(substr($h, 2, 2)); $b = hexdec(substr($h, 4, 2));
            return (max($r, $g, $b) - min($r, $g, $b)) > 60 && TNGBook_Calendar_View::lum($hex) > 30 && TNGBook_Calendar_View::lum($hex) < 225;
        }

        /**
         * Couleurs du thème du site (palette de l'éditeur, couleurs globales, personnalisation) : fond, texte, couleur principale
         * (boutons, liens, titres, palette) et couleur d'accompagnement. Toujours un résultat : des valeurs sobres si le thème n'en donne pas.
         * @return array head, bg, ink, b, m
         */
        public static function site_palette() {
            $pal = [];
            if (function_exists('wp_get_global_settings')) {
                $set = wp_get_global_settings(['color', 'palette']);
                $lists = (is_array($set) && isset($set[0]['slug'])) ? [$set] : array_values((array) $set);
                foreach (['custom', 'theme', 'default'] as $org) {
                    $l = isset($set[$org]) && is_array($set[$org]) ? $set[$org] : [];
                    foreach ($l as $c) if (!empty($c['slug']) && !empty($c['color'])) { $h = TNGBook_Calendar_View::hex($c['color']); if ($h !== '' && !isset($pal[$c['slug']])) $pal[$c['slug']] = $h; }
                }
                if (!$pal) foreach ($lists as $l) foreach ((array) $l as $c) if (is_array($c) && !empty($c['slug']) && !empty($c['color'])) { $h = TNGBook_Calendar_View::hex($c['color']); if ($h !== '') $pal[$c['slug']] = $h; }
            }
            if (!$pal && function_exists('get_theme_support')) {
                $sup = get_theme_support('editor-color-palette');
                foreach ((array) (isset($sup[0]) ? $sup[0] : []) as $c) if (is_array($c) && !empty($c['slug']) && !empty($c['color'])) { $h = TNGBook_Calendar_View::hex($c['color']); if ($h !== '') $pal[$c['slug']] = $h; }
            }
            $gs = function ($path) { return function_exists('wp_get_global_styles') ? wp_get_global_styles($path) : null; };
            $bg = self::resolve_color($gs(['color', 'background']), $pal);
            $tx = self::resolve_color($gs(['color', 'text']), $pal);
            $cands = [
                self::resolve_color($gs(['elements', 'button', 'color', 'background']), $pal),
                self::resolve_color($gs(['elements', 'link', 'color', 'text']), $pal),
                self::resolve_color($gs(['elements', 'heading', 'color', 'text']), $pal),
            ];
            if ($bg === '' && function_exists('get_background_color')) $bg = TNGBook_Calendar_View::hex('#' . ltrim((string) get_background_color(), '#'));
            if (function_exists('get_theme_mod')) {
                $cands[] = TNGBook_Calendar_View::hex('#' . ltrim((string) get_theme_mod('link_color', ''), '#'));
                $cands[] = TNGBook_Calendar_View::hex('#' . ltrim((string) get_theme_mod('accent_color', ''), '#'));
            }
            foreach (['primary', 'accent', 'secondary', 'tertiary', 'vivid-cyan-blue', 'vivid-red'] as $slug) if (isset($pal[$slug])) $cands[] = $pal[$slug];
            foreach ($pal as $c) $cands[] = $c;
            $head = '';
            foreach ($cands as $c) if ($c !== '' && self::saturated($c)) { $head = $c; break; }
            if ($head === '') foreach ($cands as $c) if ($c !== '' && TNGBook_Calendar_View::lum($c) < 200) { $head = $c; break; }
            if ($head === '') $head = '#2b4a6f';
            $m = '';
            foreach (array_merge(array_values($pal), $cands) as $c) {
                if ($c === '' || !self::saturated($c)) continue;
                list($r1, $g1, $b1) = [hexdec(substr($head, 1, 2)), hexdec(substr($head, 3, 2)), hexdec(substr($head, 5, 2))];
                list($r2, $g2, $b2) = [hexdec(substr($c, 1, 2)), hexdec(substr($c, 3, 2)), hexdec(substr($c, 5, 2))];
                if (abs($r1 - $r2) + abs($g1 - $g2) + abs($b1 - $b2) > 220) { $m = $c; break; }
            }
            if ($m === '') $m = TNGBook_Calendar_View::rotate($head, 150);
            if ($bg === '' || TNGBook_Calendar_View::lum($bg) < 200) $bg = '#ffffff';      // un calendrier s'imprime sur fond clair
            if ($tx === '' || TNGBook_Calendar_View::lum($tx) > 110) $tx = '#1f2933';
            return ['head' => $head, 'bg' => $bg, 'ink' => $tx, 'b' => $head, 'm' => $m];
        }

        /** Numéros des images du site : logo du thème, puis icône du site. */
        private static function site_logo_ids() {
            $ids = [];
            if (function_exists('get_theme_mod')) $ids[] = (int) get_theme_mod('custom_logo');
            $ids[] = (int) get_option('site_icon');
            return array_values(array_filter($ids));
        }

        /**
         * Logo prêt pour le PDF : JPEG, PNG, GIF ou WebP de la médiathèque (dossier des téléversements), réduit à 700 px de large au plus.
         * Les SVG ne sont pas pris en charge : avec « logo du site », on essaie l'icône du site à la place.
         * @return array|null src (data:), w, h
         */
        public static function load_logo($mode, $id) {
            if ($mode === 'none') return null;
            $ids = $mode === 'custom' ? [(int) $id] : self::site_logo_ids();
            $up = wp_upload_dir();
            $root = realpath($up['basedir']);
            foreach ($ids as $aid) {
                $file = $aid ? get_attached_file($aid) : '';
                $real = $file ? realpath($file) : false;
                if (!$real || !$root || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($real) || filesize($real) > 6 * MB_IN_BYTES) continue;
                $bin = file_get_contents($real);
                $sz = $bin !== false ? @getimagesizefromstring($bin) : false;
                if (!$sz || !in_array($sz['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) continue;
                if (!function_exists('imagecreatefromstring')) return ['src' => 'data:' . $sz['mime'] . ';base64,' . base64_encode($bin), 'w' => (int) $sz[0], 'h' => (int) $sz[1]];
                $im = @imagecreatefromstring($bin);
                if (!$im) continue;
                $w = imagesx($im); $h = imagesy($im);
                if ($w > 700) { $im2 = imagescale($im, 700); if ($im2) { imagedestroy($im); $im = $im2; $w = imagesx($im); $h = imagesy($im); } }
                imagealphablending($im, false); imagesavealpha($im, true);
                ob_start(); imagepng($im, null, 7); $png = ob_get_clean(); imagedestroy($im);
                return ['src' => 'data:image/png;base64,' . base64_encode($png), 'w' => $w, 'h' => $h];
            }
            return null;
        }

        /* ---------- Formulaire ---------- */

        public static function page() {
            if (!current_user_can('manage_options')) return;
            $saved = get_option(self::OPT, []);
            $o = wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
            if ($o['personID'] === '') $o['personID'] = (string) TNGBook::opts()['personID'];
            tngs_admin_header('Livre : calendrier des anniversaires', ['module' => 'book']);
            $forced = tngs_privacy_mode('book') === 'hide';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" target="_blank" style="max-width:980px">';
            echo '<input type="hidden" name="action" value="tngbook_calendar">';
            wp_nonce_field('tngbook_calendar', 'tngbook_cal_nonce');
            echo '<p>' . esc_html(tngs_t('Un calendrier mural A3 (une page) avec les naissances, les mariages et, si vous le souhaitez, les décès des descendants d’une personne, pour l’année choisie.')) . '</p>';
            echo '<table class="form-table">';
            self::row('Identifiant de la personne', 'personID', '<input id="tngcal_personID" name="' . self::OPT . '[personID]" value="' . esc_attr($o['personID']) . '" class="regular-text" placeholder="I1"><p class="description">' . esc_html(tngs_t('La souche : ses descendants figurent au calendrier. Ex. I1239.')) . '</p>');
            self::row('Arbre', 'tree', '<input id="tngcal_tree" name="' . self::OPT . '[tree]" value="' . esc_attr($o['tree']) . '" class="regular-text"><p class="description">' . esc_html(tngs_t('Facultatif : laissez vide pour l’arbre par défaut.')) . '</p>');
            self::row('Année du calendrier', 'year', '<input id="tngcal_year" type="number" min="1583" max="2200" step="1" name="' . self::OPT . '[year]" value="' . (int) $o['year'] . '" style="width:7em"><p class="description">' . esc_html(tngs_t('Les jours de la semaine (lundi, mardi…) et les années bissextiles suivent cette année.')) . '</p>');
            self::row('Générations de descendants', 'down', '<input id="tngcal_down" type="number" min="1" max="15" name="' . self::OPT . '[down]" value="' . (int) $o['down'] . '" style="width:5em">');

            $tiles = '';
            foreach (TNGBook_Calendar_View::templates() as $k => $t) {
                $sw = '';
                foreach (array_unique([$t['head'], $t['months'][0], $t['months'][5], $t['months'][9], $t['b'], $t['m']]) as $c) $sw .= '<span style="display:inline-block;width:26px;height:26px;background:' . esc_attr($c) . '"></span>';
                $tiles .= '<label style="display:block;margin:0 0 10px;padding:8px 10px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;max-width:620px"><input type="radio" name="' . self::OPT . '[template]" value="' . esc_attr($k) . '"' . checked($o['template'], $k, false) . '> <strong>' . esc_html(tngs_t($t['label'])) . '</strong> — ' . esc_html(tngs_t($t['desc'])) . '<br><span style="display:inline-flex;margin-top:6px;border:1px solid #dcdcde">' . $sw . '</span></label>';
            }
            self::row('Modèle', 'template', $tiles);

            $site = self::site_palette();
            $sw = function ($cols) { $h = ''; foreach ($cols as $c) $h .= '<span style="display:inline-block;width:22px;height:22px;background:' . esc_attr($c) . ';border:1px solid #dcdcde"></span>'; return $h; };
            $pk = [];
            foreach (['head' => 'Couleur principale (en-tête, mois)', 'bg' => 'Fond', 'ink' => 'Texte', 'b' => 'Naissances', 'm' => 'Mariages', 'd' => 'Décès'] as $k => $l) {
                $v = !empty($o['colors'][$k]) ? $o['colors'][$k] : (isset($site[$k]) ? $site[$k] : '#808080');
                $pk[] = '<label style="display:inline-block;margin:0 14px 6px 0"><input type="color" name="' . self::OPT . '[colors][' . $k . ']" value="' . esc_attr($v) . '"> ' . esc_html(tngs_t($l)) . '</label>';
            }
            $ps = '<select name="' . self::OPT . '[palette]">';
            foreach (['site' => 'Couleurs de mon site (lues dans le thème)', 'custom' => 'Mes couleurs (ci-dessous)', 'template' => 'Couleurs du modèle'] as $v => $l) $ps .= '<option value="' . esc_attr($v) . '"' . selected($o['palette'], $v, false) . '>' . esc_html(tngs_t($l)) . '</option>';
            self::row('Couleurs', 'palette', $ps . '</select> <span style="vertical-align:middle">' . $sw([$site['head'], $site['m'], $site['bg'], $site['ink']]) . '</span>'
                . '<p class="description">' . esc_html(tngs_t('Les couleurs de votre site sont celles de son thème WordPress (couleur principale, accompagnement, fond et texte). Elles remplacent celles du modèle, qui garde son motif d’en-tête.')) . '</p><p style="margin-top:8px">' . implode('', $pk) . '</p>');

            wp_enqueue_media();
            $lid = (int) $o['logo_id'];
            $lsrc = $lid ? wp_get_attachment_image_url($lid, 'medium') : '';
            $lg = '<select name="' . self::OPT . '[logo]">';
            foreach (['site' => 'Logo de mon site', 'custom' => 'Un logo de la médiathèque', 'none' => 'Aucun logo'] as $v => $l) $lg .= '<option value="' . esc_attr($v) . '"' . selected($o['logo'], $v, false) . '>' . esc_html(tngs_t($l)) . '</option>';
            $lg .= '</select> <input type="hidden" id="tngcal_logo_id" name="' . self::OPT . '[logo_id]" value="' . $lid . '"> <button type="button" class="button" id="tngcal_logo_pick">' . esc_html(tngs_t('Choisir le logo')) . '</button> '
                . '<img id="tngcal_logo_prev" src="' . esc_url($lsrc) . '" alt="" style="max-height:40px;vertical-align:middle' . ($lsrc ? '' : ';display:none') . '">'
                . '<p class="description">' . esc_html(tngs_t('Affiché en haut à gauche sur un fond blanc. PNG, JPEG, GIF ou WebP (les SVG ne sont pas pris en charge : avec « Logo de mon site », l’icône du site est utilisée à la place).')) . '</p>';
            self::row('Logo', 'logo', $lg);
            echo '<script>(function(){var b=document.getElementById("tngcal_logo_pick");if(!b||!window.wp||!wp.media)return;var f;b.addEventListener("click",function(e){e.preventDefault();if(!f){f=wp.media({title:' . wp_json_encode(tngs_t('Choisir le logo')) . ',library:{type:"image"},multiple:false});f.on("select",function(){var a=f.state().get("selection").first().toJSON();document.getElementById("tngcal_logo_id").value=a.id;var i=document.getElementById("tngcal_logo_prev");i.src=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);i.style.display="";var s=document.querySelector("select[name=\'' . self::OPT . '[logo]\']");if(s)s.value="custom";});}f.open();});})();</script>';

            $chk = function ($k, $label) use ($o) {
                return '<label><input type="checkbox" name="' . self::OPT . '[' . $k . ']" value="1"' . checked(!empty($o[$k]), true, false) . '> ' . esc_html(tngs_t($label)) . '</label><br>';
            };
            self::row('Événements', 'ev', $chk('births', 'Naissances (avec l’âge atteint dans l’année)') . $chk('marriages', 'Mariages (avec les années de mariage)') . $chk('deaths', 'Décès (date anniversaire, en gris)'));
            self::row('Personnes', 'pp', $chk('spouses', 'Ajouter les conjoints des descendants (sans les ex-conjoints divorcés)') . $chk('siblings', 'Ajouter les frères et sœurs de la personne (demi-frères et demi-sœurs compris) et leurs descendants') . $chk('steps', 'Inclure les enfants des conjoints nés d’une autre union (beaux-enfants)') . $chk('dead', 'Inclure aussi les personnes décédées (anniversaire de naissance et de mariage, en italique)')
                . ($forced ? '<label><input type="checkbox" disabled> ' . esc_html(tngs_t('Personnes vivantes (masquées : réglage « Toujours masquer » de TNG Suite)')) . '</label>'
                    : $chk('living', 'Personnes vivantes (noms et âges : à n’imprimer que pour la famille)')));
            $names = ['short' => 'Prénom usuel + NOM', 'full' => 'Tous les prénoms + NOM', 'first' => 'Prénom usuel seulement (plus lisible)'];
            $sel = '<select name="' . self::OPT . '[names]">';
            foreach ($names as $v => $l) $sel .= '<option value="' . esc_attr($v) . '"' . selected($o['names'], $v, false) . '>' . esc_html(tngs_t($l)) . '</option>';
            self::row('Noms', 'names', $sel . '</select>');
            self::row('Prénom d’usage', 'usual', '<input name="' . self::OPT . '[usual]" value="' . esc_attr($o['usual']) . '" class="regular-text" maxlength="80"><p class="description">' . esc_html(tngs_t('Nom d’un type d’événement TNG (colonne « Type/Description » ou « Affichage »), par exemple « Surnom ». Pour les personnes qui ont cet événement, sa valeur remplace le prénom dans le calendrier. Laissez vide pour désactiver.')) . '</p>');
            $lg = '<select name="' . self::OPT . '[lang]">';
            foreach (TNGBook::langs() as $v => $l) $lg .= '<option value="' . esc_attr($v) . '"' . selected($o['lang'], $v, false) . '>' . esc_html($l) . '</option>';
            self::row('Langue', 'lang', $lg . '</select>');
            self::row('Titre', 'title', '<input name="' . self::OPT . '[title]" value="' . esc_attr($o['title']) . '" class="regular-text" maxlength="80"><p class="description">' . esc_html(tngs_t('Facultatif. Par défaut : « Anniversaires de la famille NOM ».')) . '</p>' . $chk('subtitle', 'Afficher la ligne sous le titre (« Descendants de … · générations · personnes »)'));
            $fm = '<select name="' . self::OPT . '[format]">';
            if (TNGBook::mpdf_available()) $fm .= '<option value="pdf"' . selected($o['format'], 'pdf', false) . '>' . esc_html(tngs_t('PDF paysage (téléchargement)')) . '</option>';
            $fm .= '<option value="html"' . selected($o['format'], 'html', false) . '>' . esc_html(tngs_t('Page imprimable (Imprimer → Enregistrer en PDF)')) . '</option></select>';
            $sz = '<select name="' . self::OPT . '[size]">';
            foreach (['a3' => 'A3 (420 × 297 mm)', 'a2' => 'A2 (594 × 420 mm, grande affiche)'] as $v => $l) $sz .= '<option value="' . esc_attr($v) . '"' . selected($o['size'], $v, false) . '>' . esc_html(tngs_t($l)) . '</option>';
            self::row('Papier', 'size', $sz . '</select>');
            $lgf = $chk('legend', 'Afficher la légende en bas de page') . '<p class="description">' . esc_html(tngs_t('Texte de la légende selon la langue du document (laissez vide pour le texte par défaut) :')) . '</p>';
            foreach (TNGBook::langs() as $lc => $ln) {
                $lgf .= '<p style="margin:2px 0"><label><span style="display:inline-block;min-width:90px">' . esc_html($ln) . '</span><input type="text" class="large-text" style="max-width:560px" maxlength="200" name="' . self::OPT . '[legend_texts][' . esc_attr($lc) . ']" value="' . esc_attr(isset($o['legend_texts'][$lc]) ? $o['legend_texts'][$lc] : '') . '" placeholder="' . esc_attr(TNGBook_Calendar_View::legend_default($lc)) . '"></label></p>';
            }
            self::row('Légende', 'legend', $lgf);
            self::row('Format', 'format', $fm);
            echo '</table><p class="submit"><button type="submit" class="button button-primary">' . esc_html(tngs_t('Générer le calendrier')) . '</button></p></form></div>';
        }

        private static function row($label, $id, $html) {
            echo '<tr><th scope="row">' . esc_html(tngs_t($label)) . '</th><td>' . $html . '</td></tr>';
        }

        /* ---------- Données ---------- */

        private static function ymd($tr) {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $tr, $m)) return null;
            $mo = (int) $m[2]; $d = (int) $m[3];
            if ($mo < 1 || $mo > 12 || $d < 1 || !checkdate($mo, $d, 2000)) return null;   // 2000 est bissextile : le 29 février est accepté
            return [(int) $m[1], $mo, $d];
        }

        private static function name($p, $mode) {
            $fn = trim((string) $p['firstname']);
            $first = $fn;
            $usual = trim((string) ($p['usual'] ?? ''));
            if ($mode !== 'full') {
                $parts = preg_split('/\s+/u', $fn);
                $first = (string) ($parts[0] ?? '');
                if ($first === '' && trim((string) $p['nickname']) !== '') $first = trim((string) $p['nickname']);
            }
            if ($usual !== '') $first = $usual;
            if ($mode === 'first') return $first !== '' ? $first : trim((string) $p['lastname']);
            $last = trim(trim((string) $p['lnprefix']) . ' ' . trim((string) $p['lastname']));
            $last = function_exists('mb_strtoupper') ? mb_strtoupper($last, 'UTF-8') : strtoupper($last);
            return trim($first . ' ' . $last);
        }

        /** Place l'événement dans l'année $Y ; un 29 février est affiché le 28 en année non bissextile. Retourne [mois, jour, préfixe]. */
        private static function place($mo, $d, $Y) {
            $leap = ($Y % 4 === 0 && $Y % 100 !== 0) || $Y % 400 === 0;
            if ($mo === 2 && $d === 29 && !$leap) return [2, 28, '29/2 '];
            return [$mo, $d, ''];
        }

        /** @return array [entrées, infos] ; lève une Exception lisible en cas de problème. */
        public static function collect(array $o) {
            $b = TNGBook::opts();
            $db = TNGBook::db();
            if (is_wp_error($db)) throw new Exception($db->get_error_message());
            $pid = $o['personID'];
            if ($pid === '') throw new Exception(tngs_t('Identifiant de personne manquant.'));
            $tree = $o['tree'] !== '' ? $o['tree'] : tngs_gedcom();
            if ($tree === '') {
                $found = TNGBook_Data::trees($db, $b['prefix'], $pid);
                if (count($found) === 1) $tree = $found[0];
                elseif (!$found) throw new Exception(tngs_t('Identifiant') . ' "' . $pid . '" ' . tngs_t('introuvable.'));
                else throw new Exception(tngs_t('Cet identifiant existe dans plusieurs arbres') . ' (' . implode(', ', $found) . ') : ' . tngs_t('précisez l’arbre.'));
            }
            @set_time_limit(120);
            wp_raise_memory_limit('admin');
            $data = new TNGBook_Data($db, $b['prefix'], $tree, 'include');
            $data->buildDescendants($pid, (int) $o['down']);
            if (!empty($o['siblings'])) {   // frères et sœurs (demi-frères et demi-sœurs compris) et leurs descendants, sur le même nombre de générations
                foreach ($data->siblingsOf($pid) as $sib) {
                    if (isset($data->desc[$sib]) || isset($data->listed[$sib])) continue;
                    $data->buildDescendants($sib, (int) $o['down']);
                }
            }
            $max = (int) $b['max_people'];
            $desc = array_values(array_unique(array_merge(array_keys($data->desc), array_keys($data->listed))));
            if ($max > 0 && count($desc) > $max) throw new Exception(tngs_t('Le calendrier dépasse') . ' ' . $max . ' ' . tngs_t('personnes : réduisez le nombre de générations, ou augmentez le nombre maximum de personnes dans les réglages.'));

            $spouseOf = [];   // famille => [descendant, conjoint]
            $spouses = [];
            $current = [];    // conjoints avec au moins une union non dissoute par un divorce (les ex-conjoints ne sont jamais affichés)
            if (!empty($o['spouses']) || !empty($o['marriages'])) {
                foreach ($desc as $p) {
                    foreach ($data->famsOf[$p] ?? [] as $fid) {
                        $f = $data->fams[$fid] ?? null;
                        if (!$f) continue;
                        $s = $f['husband'] === $p ? $f['wife'] : $f['husband'];
                        $spouseOf[$fid] = [$p, $s];
                        $div = (!empty($f['divdatetr']) && $f['divdatetr'] !== '0000-00-00') || !empty($f['divdate']);
                        if ($s !== '' && !$div) $current[$s] = true;
                        if ($s !== '' && !isset($data->desc[$s]) && !isset($data->listed[$s])) $spouses[] = $s;
                    }
                }
                $data->loadPeople($spouses);
            }

            $Y = (int) $o['year'];
            $showLiving = !empty($o['living']) && tngs_privacy_mode('book') !== 'hide';
            $incDead = !empty($o['dead']);
            $mode = $o['names'];
            $entries = [];
            $alive = function ($p) { $dd = self::ymd($p['deathdatetr'] ?? ''); return (int) $p['living'] === 1 && $dd === null && trim((string) ($p['deathdate'] ?? '')) === ''; };
            $visible = function ($p) use ($showLiving) { return $showLiving || (!(int) $p['living'] && !(int) $p['private']); };

            $persons = $desc;
            $spouses = array_values(array_filter($spouses, function ($s) use ($current) { return isset($current[$s]); }));   // sans les ex-conjoints
            if (!empty($o['spouses'])) $persons = array_values(array_unique(array_merge($persons, $spouses)));
            if (!empty($o['steps']) && $spouses) {   // enfants des conjoints nés d'une autre union (un seul niveau, sans leur descendance)
                $data->loadFamiliesOf($spouses);
                $step = [];
                foreach (array_unique($spouses) as $sp) {
                    foreach ($data->famsOf[$sp] ?? [] as $fid) {
                        if (isset($spouseOf[$fid])) continue;           // l'union avec le descendant : ses enfants sont déjà des descendants
                        foreach ($data->kidsOf[$fid] ?? [] as $kid) if (!isset($data->desc[$kid]) && !isset($data->listed[$kid])) $step[$kid] = true;
                    }
                }
                $step = array_keys($step);
                $data->loadPeople($step);
                $persons = array_values(array_unique(array_merge($persons, $step)));
            }
            $data->loadUsualNames($o['usual']);   // événement « Surnom » : ce prénom remplace le prénom de l'état civil
            $n = 0;
            foreach ($persons as $pid2) {
                $p = $data->people[$pid2] ?? null;
                if (!$p || !$visible($p)) continue;
                $n++;
                $live = $alive($p);
                $nm = self::name($p, $mode);
                if ($nm === '') continue;
                $nf = self::name($p, 'first');
                $bd = self::ymd($p['birthdatetr'] ?? '');
                if (!empty($o['births']) && $bd && ($live || $incDead)) {
                    list($by, $bm, $bday) = $bd;
                    if ($by === 0 || $by <= $Y) {
                        list($m, $d, $pre) = self::place($bm, $bday, $Y);
                        $age = $by > 0 ? $Y - $by : null;
                        $tail = $live ? ($age !== null ? ' · ' . $age : '') : ($by > 0 ? ' · *' . $by : '');
                        $entries[] = ['m' => $m, 'd' => $d, 't' => 'b', 'text' => $pre . $nm . $tail, 'alt' => $pre . $nf . $tail, 'mile' => $live && $age !== null && $age > 0 && $age % 10 === 0, 'dead' => !$live];
                    }
                }
                $dd = self::ymd($p['deathdatetr'] ?? '');
                if (!empty($o['deaths']) && $dd) {
                    list($dy, $dm, $dday) = $dd;
                    list($m, $d, $pre) = self::place($dm, $dday, $Y);
                    $entries[] = ['m' => $m, 'd' => $d, 't' => 'd', 'text' => $pre . $nm . ($dy > 0 ? ' · ' . $dy : ''), 'alt' => $pre . $nf . ($dy > 0 ? ' · ' . $dy : ''), 'mile' => false, 'dead' => true];
                }
            }
            if (!empty($o['marriages'])) {
                foreach ($spouseOf as $fid => $pair) {
                    $f = $data->fams[$fid];
                    $md = self::ymd($f['marrdatetr'] ?? '');
                    if (!$md) continue;
                    if (!empty($f['divdatetr']) && $f['divdatetr'] !== '0000-00-00') continue;
                    if (!empty($f['divdate'])) continue;
                    $h = $data->people[$f['husband']] ?? null; $w = $data->people[$f['wife']] ?? null;
                    if (!$h || !$w) continue;
                    if (!$showLiving && ((int) ($f['living'] ?? 0) || (int) ($f['private'] ?? 0))) continue;
                    if (!$visible($h) || !$visible($w)) continue;
                    $liv = $alive($h) || $alive($w);
                    if (!$liv && !$incDead) continue;
                    list($my, $mm, $mday) = $md;
                    if ($my > 0 && $my > $Y) continue;
                    list($m, $d, $pre) = self::place($mm, $mday, $Y);
                    $years = $my > 0 ? $Y - $my : null;
                    $hn = self::name($h, $mode); $wn = self::name($w, $mode);
                    if ($mode !== 'first' && trim((string) $h['lastname']) !== '' && strcasecmp(trim((string) $h['lastname']), trim((string) $w['lastname'])) === 0) {
                        $hf = trim(preg_split('/\s+/u', trim((string) $h['firstname']))[0] ?? '');
                        $wf = self::name($w, $mode);
                        $couple = ($hf !== '' ? $hf : $hn) . ' & ' . $wf;
                        if ($mode === 'full') $couple = trim((string) $h['firstname']) . ' & ' . $wf;
                    } else {
                        $couple = $hn . ' & ' . $wn;
                    }
                    $yt = $years !== null && $years > 0 ? ' · ' . $years : '';
                    $entries[] = ['m' => $m, 'd' => $d, 't' => 'm', 'text' => $pre . $couple . $yt, 'alt' => $pre . self::name($h, 'first') . ' & ' . self::name($w, 'first') . $yt, 'mile' => $liv && $years !== null && $years > 0 && $years % 5 === 0, 'dead' => !$liv];
                }
            }
            $root = $data->people[$pid] ?? null;
            if (!$root) throw new Exception(tngs_t('Personne introuvable.'));
            $info = [
                'family' => trim((string) $root['lastname']) !== '' ? (function_exists('mb_strtoupper') ? mb_strtoupper(trim((string) $root['lastname']), 'UTF-8') : strtoupper(trim((string) $root['lastname']))) : '',
                'root' => trim(self::name(array_diff_key($root, ['usual' => 1]), 'full')), 'people' => $n, 'gens' => ($data->desc ? max(array_column($data->desc, 'gen')) : 1) + ($data->listed ? 1 : 0),
            ];
            return [$entries, $info];
        }

        /* ---------- Téléchargement ---------- */

        public static function generate() {
            if (!current_user_can('manage_options')) wp_die(esc_html(tngs_t('Accès refusé.')), 403);
            if (!isset($_POST['tngbook_cal_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tngbook_cal_nonce'])), 'tngbook_calendar')) wp_die(esc_html(tngs_t('Jeton de sécurité invalide.')), 403);
            $in = (isset($_POST[self::OPT]) && is_array($_POST[self::OPT])) ? wp_unslash($_POST[self::OPT]) : [];
            $o = self::sanitize($in);
            update_option(self::OPT, $o, false);
            $mpdf = null;
            $measure = null;
            try {
                if ($o['format'] === 'pdf' && TNGBook::mpdf_available()) {
                    $up = wp_upload_dir();
                    $tmp = $up['basedir'] . '/tngbook-cache/mpdf';
                    wp_mkdir_p($tmp);
                    $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => $o['size'] === 'a2' ? 'A2-L' : 'A3-L', 'tempDir' => $tmp, 'default_font' => 'dejavusanscondensed',
                        'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10, 'margin_header' => 0, 'margin_footer' => 0]);
                    // Largeur réelle des textes (mm) pour que les prénoms ne soient jamais coupés.
                    $measure = function ($text, $pt, $style, $family) use ($mpdf) {
                        $mpdf->SetFont($family, $style, $pt);
                        return $mpdf->GetStringWidth($text);
                    };
                }
                list($entries, $info) = self::collect($o);
                $palette = $o['palette'] === 'site' ? self::site_palette() : ($o['palette'] === 'custom' ? $o['colors'] : []);
                $view = TNGBook_Calendar_View::render($entries, [
                    'palette' => $palette, 'logo' => self::load_logo($o['logo'], $o['logo_id']),
                    'year' => $o['year'], 'template' => $o['template'], 'lang' => $o['lang'], 'title' => $o['title'], 'subtitle' => $o['subtitle'], 'size' => $o['size'], 'legend' => $o['legend'], 'legend_text' => isset($o['legend_texts'][$o['lang']]) ? $o['legend_texts'][$o['lang']] : '',
                    'family' => $info['family'], 'root' => $info['root'], 'gens' => $info['gens'], 'people' => $info['people'], 'print' => $o['format'] === 'html', 'measure' => $measure,
                ]);
            } catch (Throwable $e) {
                wp_die(esc_html($e->getMessage()), esc_html(tngs_t('Erreur')), ['back_link' => true]);
            }
            nocache_headers();
            $name = 'calendrier-' . $o['year'] . '-' . $o['size'] . '-' . preg_replace('/[^\w\-.]/', '_', $o['personID']) . '.pdf';
            if ($mpdf) {
                try {
                    $mpdf->SetCompression(true);
                    $mpdf->SetTitle($o['title'] !== '' ? $o['title'] : 'Calendrier ' . $o['year']);
                    $mpdf->SetAutoPageBreak(false);
                    $mpdf->WriteHTML($view['html']);
                    $mpdf->Output($name, 'D');
                } catch (Throwable $e) {
                    wp_die(esc_html(tngs_t('La création du PDF a échoué :') . ' ' . $e->getMessage()), esc_html(tngs_t('Erreur')), ['back_link' => true]);
                }
                exit;
            }
            header('Content-Type: text/html; charset=utf-8');
            echo $view['html'];   // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- document complet construit avec des valeurs échappées.
            exit;
        }
    }
}
