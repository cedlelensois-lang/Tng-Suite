<?php
/** Graphiques SVG simples du livre (histogrammes, frise). Même habillage que les arbres : SVG en ligne, ou image base64 pour mPDF. */
if (!defined('ABSPATH')) exit;

class TNGBook_Charts {
    private static function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

    private static function tint($hex, $t) {
        $h = ltrim($hex, '#');
        $c = [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
        return sprintf('#%02x%02x%02x', ...array_map(function ($v) use ($t) { return (int) round($v * (1 - $t) + 255 * $t); }, $c));
    }

    public static function wrap($inner, $w, $h, $mode, $alt, $cm = 16) {
        $hcm = $cm * $h / $w;
        $font = 'font-family="Helvetica, Arial, sans-serif"';
        if ($mode === 'pdf') {
            $doc = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '">' . $inner . '</svg>';
            return '<img src="data:image/svg+xml;base64,' . base64_encode($doc) . '" style="width:' . $cm . 'cm;height:' . round($hcm, 2) . 'cm" alt="' . self::e($alt) . '">';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" style="width:' . $cm . 'cm;max-width:100%;height:auto" role="img" aria-label="' . self::e($alt) . '" ' . $font . '>' . $inner . '</svg>';
    }

    /** Histogramme : $labels et $vals de même longueur. */
    public static function bars(array $labels, array $vals, array $c, $mode, $alt) {
        $W = 480; $H = 190; $x0 = 14; $y0 = 24; $yb = 160;
        $n = max(1, count($vals));
        $max = max(1, max($vals ?: [1]));
        $slot = ($W - 2 * $x0) / $n; $bw = $slot * 0.72;
        $s = '<line x1="' . $x0 . '" y1="' . $yb . '" x2="' . ($W - $x0) . '" y2="' . $yb . '" stroke="' . $c['tree'] . '" stroke-width="1"/>';
        foreach ($vals as $i => $v) {
            $h = ($yb - $y0) * $v / $max;
            $x = $x0 + $i * $slot + ($slot - $bw) / 2;
            if ($v > 0) $s .= '<rect x="' . round($x, 2) . '" y="' . round($yb - $h, 2) . '" width="' . round($bw, 2) . '" height="' . round($h, 2) . '" fill="' . $c['head'] . '" rx="1.5"/>';
            if ($v > 0) $s .= '<text x="' . round($x + $bw / 2, 2) . '" y="' . round($yb - $h - 3, 2) . '" font-size="8" text-anchor="middle" fill="' . $c['meta'] . '">' . self::e($v) . '</text>';
            $s .= '<text x="' . round($x + $bw / 2, 2) . '" y="' . ($yb + 12) . '" font-size="' . ($n > 16 ? 7 : 8.5) . '" text-anchor="middle" fill="' . $c['text'] . '">' . self::e($labels[$i] ?? '') . '</text>';
        }
        return self::wrap($s, $W, $H, $mode, $alt);
    }

    /** Courbes : $series = [['name'=>, 'vals'=>[valeur|null…], 'color'=>], …], une valeur par étiquette. */
    public static function lines(array $labels, array $series, array $c, $mode, $alt) {
        $W = 480; $H = 210; $x0 = 34; $x1 = 466; $y0 = 22; $yb = 168;
        $all = [];
        foreach ($series as $sr) foreach ($sr['vals'] as $v) if ($v !== null) $all[] = $v;
        if (!$all) return '';
        $lo = max(0, (int) floor(min($all) / 10) * 10 - 10); $hi = (int) ceil(max($all) / 10) * 10 + 10;
        $n = max(2, count($labels));
        $X = function ($i) use ($x0, $x1, $n) { return $x0 + ($x1 - $x0) * $i / ($n - 1); };
        $Y = function ($v) use ($y0, $yb, $lo, $hi) { return $yb - ($yb - $y0) * ($v - $lo) / max(1, $hi - $lo); };
        $s = '';
        for ($g = $lo; $g <= $hi; $g += 10) {
            $s .= '<line x1="' . $x0 . '" y1="' . round($Y($g), 1) . '" x2="' . $x1 . '" y2="' . round($Y($g), 1) . '" stroke="' . self::tint($c['tree'], 0.6) . '" stroke-width="0.6"/>'
                . '<text x="' . ($x0 - 4) . '" y="' . round($Y($g) + 3, 1) . '" font-size="8" text-anchor="end" fill="' . $c['meta'] . '">' . $g . '</text>';
        }
        foreach ($labels as $i => $l) $s .= '<text x="' . round($X($i), 1) . '" y="' . ($yb + 13) . '" font-size="8" text-anchor="middle" fill="' . $c['text'] . '">' . self::e($l) . '</text>';
        foreach ($series as $k => $sr) {
            $pts = [];
            foreach ($sr['vals'] as $i => $v) if ($v !== null) $pts[] = [round($X($i), 1), round($Y($v), 1), $v];
            if (count($pts) > 1) $s .= '<polyline fill="none" stroke="' . $sr['color'] . '" stroke-width="1.6" points="' . implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $pts)) . '"/>';
            foreach ($pts as $p) $s .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="2.4" fill="' . $sr['color'] . '"/>'
                . '<text x="' . $p[0] . '" y="' . ($p[1] - 5 - ($k % 3) * 0) . '" font-size="7" text-anchor="middle" fill="' . $sr['color'] . '">' . self::e(rtrim(rtrim(number_format($p[2], 1, '.', ''), '0'), '.')) . '</text>';
        }
        $lx = $x0;
        foreach ($series as $sr) {
            $s .= '<rect x="' . $lx . '" y="190" width="9" height="4" fill="' . $sr['color'] . '"/><text x="' . ($lx + 13) . '" y="195" font-size="8.5" fill="' . $c['text'] . '">' . self::e($sr['name']) . '</text>';
            $lx += 20 + 5.2 * mb_strlen($sr['name']);
        }
        return self::wrap($s, $W, $H, $mode, $alt);
    }

    /** Pyramide : hommes à gauche, femmes à droite ; la tranche la plus jeune est en bas. */
    public static function pyramid(array $labels, array $men, array $women, array $c, $mode, $alt, $mLbl, $fLbl) {
        $W = 480; $rh = 14; $top = 22; $mid = 240; $half = 175; $gap = 17;   // $gap : colonne centrale des âges
        $n = count($labels);
        $max = max(1, max(array_merge($men, $women, [1])));
        $H = $top + $n * $rh + 22;
        $s = '<text x="' . ($mid - $gap) . '" y="12" font-size="9" text-anchor="end" fill="#1d4ed8">' . self::e($mLbl) . '</text>'
           . '<text x="' . ($mid + $gap) . '" y="12" font-size="9" text-anchor="start" fill="#c2417a">' . self::e($fLbl) . '</text>';
        for ($i = 0; $i < $n; $i++) {
            $y = $top + ($n - 1 - $i) * $rh;
            $wm = $half * $men[$i] / $max; $wf = $half * $women[$i] / $max;
            if ($men[$i] > 0) $s .= '<rect x="' . round($mid - $gap - $wm, 1) . '" y="' . ($y + 1) . '" width="' . round($wm, 1) . '" height="' . ($rh - 2) . '" fill="#1d4ed8" fill-opacity="0.8"/><text x="' . round($mid - $gap - $wm - 3, 1) . '" y="' . ($y + 10) . '" font-size="7.5" text-anchor="end" fill="' . $c['meta'] . '">' . $men[$i] . '</text>';
            if ($women[$i] > 0) $s .= '<rect x="' . ($mid + $gap) . '" y="' . ($y + 1) . '" width="' . round($wf, 1) . '" height="' . ($rh - 2) . '" fill="#f472b6" fill-opacity="0.9"/><text x="' . round($mid + $gap + $wf + 3, 1) . '" y="' . ($y + 10) . '" font-size="7.5" text-anchor="start" fill="' . $c['meta'] . '">' . $women[$i] . '</text>';
            $s .= '<text x="' . $mid . '" y="' . ($y + 10) . '" font-size="7" text-anchor="middle" fill="' . $c['text'] . '">' . self::e($labels[$i]) . '</text>';
        }
        $s .= '';
        return self::wrap($s, $W, $H, $mode, $alt);
    }

    /** Frise par génération : $rows = [['label'=>, 'min'=>année, 'max'=>année, 'med'=>année], ...] (une ligne par génération). */
    public static function genline(array $rows, array $c, $mode, $alt) {
        $lw = 92; $W = 500; $rh = 15; $top = 16;
        $ys = [];
        foreach ($rows as $r) { $ys[] = $r['min']; $ys[] = $r['max']; }
        $step = (max($ys) - min($ys)) > 600 ? 100 : 50;
        $min = (int) floor(min($ys) / $step) * $step; $max = (int) ceil(max($ys) / $step) * $step;
        if ($max <= $min) $max = $min + $step;
        $pw = $W - $lw - 12;
        $X = function ($y) use ($lw, $pw, $min, $max) { return $lw + $pw * ($y - $min) / ($max - $min); };
        $H = (int) ($top + count($rows) * $rh + 6);
        $s = '';
        for ($y = $min; $y <= $max; $y += $step) {
            $s .= '<line x1="' . round($X($y), 1) . '" y1="' . ($top - 4) . '" x2="' . round($X($y), 1) . '" y2="' . ($H - 3) . '" stroke="' . self::tint($c['tree'], 0.55) . '" stroke-width="0.6"/>'
                . '<text x="' . round($X($y), 1) . '" y="9" font-size="7" text-anchor="middle" fill="' . $c['meta'] . '">' . $y . '</text>';
        }
        foreach ($rows as $i => $r) {
            $y = $top + $i * $rh;
            $s .= '<text x="' . ($lw - 5) . '" y="' . ($y + 8.6) . '" font-size="7.4" text-anchor="end" fill="' . $c['text'] . '">' . self::e($r['label']) . '</text>';
            $x1 = $X($r['min']); $x2 = $X($r['max']);
            $s .= '<rect x="' . round($x1, 1) . '" y="' . ($y + 3) . '" width="' . round(max(2.4, $x2 - $x1), 1) . '" height="7" fill="' . $c['head'] . '" fill-opacity="0.35" rx="3"/>'
                . '<circle cx="' . round($x1, 1) . '" cy="' . ($y + 6.5) . '" r="2.4" fill="' . $c['head'] . '"/>'
                . '<circle cx="' . round($x2, 1) . '" cy="' . ($y + 6.5) . '" r="2.4" fill="' . $c['head'] . '"/>'
                . '<line x1="' . round($X($r['med']), 1) . '" y1="' . ($y + 1.5) . '" x2="' . round($X($r['med']), 1) . '" y2="' . ($y + 11.5) . '" stroke="' . $c['head'] . '" stroke-width="1.4"/>';
        }
        return self::wrap($s, $W, $H, $mode, $alt);
    }

    /** Frise : $rows = [['label'=>, 'b'=>année, 'd'=>année|null], ...] triées. */
    public static function timeline(array $rows, array $c, $mode, $alt) {
        $lw = 156; $W = 500; $rh = 9.5; $top = 16;
        $ys = [];
        foreach ($rows as $r) { $ys[] = $r['b']; if ($r['d']) $ys[] = $r['d']; }
        $min = (int) floor(min($ys) / 50) * 50; $max = (int) ceil(max($ys) / 50) * 50;
        if ($max <= $min) $max = $min + 50;
        $pw = $W - $lw - 8;
        $X = function ($y) use ($lw, $pw, $min, $max) { return $lw + $pw * ($y - $min) / ($max - $min); };
        $H = (int) ($top + count($rows) * $rh + 6);
        $s = '';
        for ($y = $min; $y <= $max; $y += 50) {
            $s .= '<line x1="' . round($X($y), 1) . '" y1="' . ($top - 4) . '" x2="' . round($X($y), 1) . '" y2="' . ($H - 3) . '" stroke="' . self::tint($c['tree'], 0.55) . '" stroke-width="0.6"/>'
                . '<text x="' . round($X($y), 1) . '" y="9" font-size="7" text-anchor="middle" fill="' . $c['meta'] . '">' . $y . '</text>';
        }
        foreach ($rows as $i => $r) {
            $y = $top + $i * $rh;
            $lab = mb_strlen($r['label']) > 34 ? mb_substr($r['label'], 0, 33) . '…' : $r['label'];
            $s .= '<text x="' . ($lw - 4) . '" y="' . ($y + 6.2) . '" font-size="6.8" text-anchor="end" fill="' . $c['text'] . '">' . self::e($lab) . '</text>';
            if ($r['d'] && $r['d'] > $r['b']) {
                $s .= '<rect x="' . round($X($r['b']), 1) . '" y="' . ($y + 1.5) . '" width="' . round(max(1.5, $X($r['d']) - $X($r['b'])), 1) . '" height="5" fill="' . $c['head'] . '" rx="1.5"/>';
            } else {
                $s .= '<circle cx="' . round($X($r['b']), 1) . '" cy="' . ($y + 4) . '" r="2.4" fill="#ffffff" stroke="' . $c['head'] . '" stroke-width="1.2"/>';
            }
        }
        return self::wrap($s, $W, $H, $mode, $alt);
    }

    /* ---------- Frise de vie d'une personne (page « Frise de vie ») ---------- */

    /** Largeur estimée d'un texte en unités du dessin (police sans empattement). */
    public static function tw($s, $fs) {
        $w = 0.0;
        $chars = function_exists('mb_str_split') ? mb_str_split((string) $s, 1, 'UTF-8') : preg_split('//u', (string) $s, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $ch) {
            if (strpos("iljtf.,;:·'!|() ", $ch) !== false) $w += 0.30;
            elseif ($ch === 'm' || $ch === 'w') $w += 0.80;
            elseif ($ch === 'M' || $ch === 'W') $w += 0.92;
            elseif (preg_match('/^\p{Lu}$/u', $ch)) $w += 0.68;
            elseif (preg_match('/^\d$/', $ch)) $w += 0.56;
            else $w += 0.52;
        }
        return $w * $fs * 1.04;
    }

    private static function cut($s, $fs, $max) {
        if (self::tw($s, $fs) <= $max) return $s;
        while ($s !== '' && self::tw($s . '…', $fs) > $max) $s = function_exists('mb_substr') ? mb_substr($s, 0, mb_strlen($s) - 1) : substr($s, 0, -1);
        return rtrim($s) . '…';
    }

    /** Échelle commune des trois dessins : année → abscisse. */
    public static function lx($y, $y0, $y1, $W = 500) {
        return 104 + ($W - 110) * ($y - $y0) / max(1, $y1 - $y0);
    }

    /** Pas des graduations (années). */
    private static function lstep($y0, $y1) {
        $span = $y1 - $y0;
        return $span > 160 ? 50 : ($span > 70 ? 20 : ($span > 30 ? 10 : 5));
    }

    /**
     * Frise : points sur un axe, légendes alignées sur des niveaux au-dessus et au-dessous.
     * $ev : [['y' => année décimale, 'label' => texte, 'k' => b|m|c|d|x|o], …] triés ; $b : année de naissance (graduation des âges) ou null.
     * Retourne [svg, nombre d'événements placés].
     */
    public static function lifeline(array $ev, $y0, $y1, $b, array $c, $mode, $alt, $ageLbl = 'ans', $W = 500) {
        $fs = 6.9; $th = 10.2; $maxT = 8;
        $col = ['b' => $c['head'], 'd' => $c['head'], 'm' => '#d58a1d', 'c' => '#5b9a3c', 'x' => '#6f6f6f', 'o' => '#3b78b8'];
        // Placement chronologique : les légendes s'étagent en escalier (les plus récentes plus haut). Si un événement essentiel ne trouve pas de place, on retente sans les « autres événements ».
        usort($ev, function ($p, $q) { return $p['y'] <=> $q['y']; });
        $run = function (array $list) use ($fs, $maxT, $y0, $y1, $W) {
            $items = ['u' => [], 'l' => []];
            $place = [];
            $ok = function ($side, $t, $x0, $x1, $cx) use (&$items) {
                foreach ($items[$side] as $e) {
                    if ($e[0] === $t && !($x1 + 5 < $e[1] || $x0 - 5 > $e[2])) return false;
                    if ($e[0] < $t && $cx >= $e[1] - 1.5 && $cx <= $e[2] + 1.5) return false;
                    if ($e[0] > $t && $e[3] >= $x0 - 1.5 && $e[3] <= $x1 + 1.5) return false;
                }
                return true;
            };
            $turn = 0; $lost = [];
            foreach ($list as $e) {
                $cx = self::lx($e['y'], $y0, $y1, $W);
                $w = self::tw($e['label'], $fs);
                $opts = [];
                if ($cx - 2 - $w >= 2) $opts[] = [$cx - 2 - $w, $cx - 2, 'end', $cx - 2];
                if ($cx + 2 + $w <= $W - 2) $opts[] = [$cx + 2, $cx + 2 + $w, 'start', $cx + 2];
                if (!$opts) $opts[] = [$W - 2 - $w, $W - 2, 'end', $W - 2];
                $best = null;
                foreach ([array_slice($opts, 0, 1), $opts] as $try) {   // d'abord la légende à gauche du point, puis (en dernier recours) à droite
                    for ($t = 1; $t <= $maxT && !$best; $t++) {
                        foreach ($turn % 2 === 0 ? ['u', 'l'] : ['l', 'u'] as $side) {
                            foreach ($try as $op) {
                                if ($ok($side, $t, $op[0], $op[1], $cx)) { $best = [$side, $t, $op]; break 2; }
                            }
                        }
                    }
                    if ($best) break;
                }
                if (!$best) { $lost[] = $e; continue; }
                $op = $best[2];
                $items[$best[0]][] = [$best[1], $op[0], $op[1], $cx];
                $place[] = [$e, $best[0], $best[1], $cx, $op[3], $op[2]];
                $turn++;
            }
            return [$place, $lost];
        };
        list($place, $lost) = $run($ev);
        if (array_filter($lost, function ($e) { return $e['k'] !== 'o'; })) {
            list($place, $lost2) = $run(array_values(array_filter($ev, function ($e) { return $e['k'] !== 'o'; })));
            $lost = array_merge($lost2, array_filter($ev, function ($e) { return $e['k'] === 'o'; }));
        }
        $dropped = count($lost);
        $tu = 0; $tl = 0;
        foreach ($place as $p) { if ($p[1] === 'u') $tu = max($tu, $p[2]); else $tl = max($tl, $p[2]); }
        $yA = 6 + max(1, $tu) * $th + 8;
        $H = $yA + 34 + max(1, $tl) * $th + 6;
        $s = '<rect x="104" y="' . ($yA - 2) . '" width="' . ($W - 110) . '" height="4" rx="2" fill="' . self::tint($c['head'], 0.72) . '"/>';
        $step = self::lstep($y0, $y1);
        for ($y = (int) ceil($y0 / $step) * $step; $y <= $y1; $y += $step) {
            $x = self::lx($y, $y0, $y1, $W);
            $s .= '<line x1="' . round($x, 1) . '" y1="' . ($yA + 2) . '" x2="' . round($x, 1) . '" y2="' . ($yA + 5) . '" stroke="' . $c['meta'] . '" stroke-width="0.6"/>'
                . '<text x="' . round($x, 1) . '" y="' . ($yA + 13) . '" font-size="6.6" text-anchor="middle" fill="' . $c['meta'] . '">' . $y . '</text>';
        }
        if ($b) {
            $as = ($y1 - $y0) > 40 ? 20 : 10;
            for ($a = $as; $b + $a <= $y1; $a += $as) {
                $x = self::lx($b + $a, $y0, $y1, $W);
                $s .= '<text x="' . round($x, 1) . '" y="' . ($yA + 23) . '" font-size="6.2" text-anchor="middle" fill="' . self::tint($c['meta'], 0.35) . '">' . $a . ' ' . self::e($ageLbl) . '</text>';
            }
        }
        foreach ($place as $p) {
            list($e, $side, $t, $cx, $tx, $anchor) = $p;
            $ty = $side === 'u' ? $yA - 6 - ($t - 1) * $th - 1 : $yA + 34 + ($t - 1) * $th + 7;
            $ly = $side === 'u' ? $ty - 2.6 : $ty - 4.4;
            $s .= '<line x1="' . round($cx, 1) . '" y1="' . ($yA) . '" x2="' . round($cx, 1) . '" y2="' . round($ly + ($side === 'u' ? 5 : 0), 1) . '" stroke="' . self::tint($col[$e['k']] ?? $c['head'], 0.45) . '" stroke-width="0.6"/>'
                . '<text x="' . round($tx, 1) . '" y="' . round($ty, 1) . '" font-size="' . $fs . '" text-anchor="' . $anchor . '" fill="' . $c['text'] . '"' . ($e['k'] === 'b' || $e['k'] === 'd' ? ' font-weight="bold"' : '') . '>' . self::e($e['label']) . '</text>';
        }
        foreach ($place as $p) $s .= '<circle cx="' . round($p[3], 1) . '" cy="' . $yA . '" r="3" fill="' . ($col[$p[0]['k']] ?? $c['head']) . '" stroke="#ffffff" stroke-width="0.8"/>';
        return [self::wrap($s, $W, (int) $H, $mode, $alt, $W * 0.032), count($place), $dropped];
    }

    /**
     * Barres de vie de la famille proche. $rows : [['label', 'b' => année, 'd' => année|null (vivant ou inconnu), 'k' => par|self|sp|kid|sib, 'txt' => texte dans la barre], …].
     */
    public static function lifebars(array $rows, $y0, $y1, array $c, $mode, $alt, $W = 500) {
        $rh = $W > 500 ? 9.4 : 11; $top = 4; $fs = 6.8; $bh = $rh - 2.6;
        $fill = ['par' => ['#8c7b6f', '#ffffff'], 'self' => [self::tint($c['head'], 0.45), '#1f2a24'], 'sp' => ['#c9962b', '#ffffff'], 'kid' => [self::tint($c['head'], 0.62), '#1f2a24'], 'sib' => ['#6f8f3a', '#ffffff']];
        $H = $top + count($rows) * $rh + 4;
        $s = '';
        $step = self::lstep($y0, $y1);
        for ($y = (int) ceil($y0 / $step) * $step; $y <= $y1; $y += $step) {
            $x = self::lx($y, $y0, $y1, $W);
            $s .= '<line x1="' . round($x, 1) . '" y1="1" x2="' . round($x, 1) . '" y2="' . ($H - 2) . '" stroke="' . self::tint($c['tree'], 0.7) . '" stroke-width="0.5"/>';
        }
        foreach ($rows as $i => $r) {
            $y = $top + $i * $rh;
            list($bg, $fg) = $fill[$r['k']] ?? $fill['kid'];
            $xa = self::lx(max($r['b'], $y0), $y0, $y1, $W);
            $xb = self::lx($r['d'] !== null ? min($r['d'], $y1) : $y1, $y0, $y1, $W);
            $xb = max($xb, $xa + 3);
            $s .= '<text x="100" y="' . ($y + $rh / 2 + 2.6) . '" font-size="' . $fs . '" text-anchor="end" fill="' . $c['text'] . '"' . ($r['k'] === 'self' ? ' font-weight="bold"' : '') . '>' . self::e(self::cut($r['label'], $fs, 98)) . '</text>'
                . '<rect x="' . round($xa, 1) . '" y="' . ($y + 1) . '" width="' . round($xb - $xa, 1) . '" height="' . $bh . '" rx="1.4" fill="' . $bg . '"/>';
            $tw = self::tw($r['txt'], 6.3);
            if ($tw + 5 <= $xb - $xa) $s .= '<text x="' . round($xa + 3, 1) . '" y="' . ($y + $rh / 2 + 2.1) . '" font-size="6.3" font-weight="bold" fill="' . $fg . '">' . self::e($r['txt']) . '</text>';
            elseif ($xb + 3 + $tw <= $W - 2) $s .= '<text x="' . round($xb + 3, 1) . '" y="' . ($y + $rh / 2 + 2.1) . '" font-size="6.3" fill="' . $c['meta'] . '">' . self::e($r['txt']) . '</text>';
        }
        return self::wrap($s, $W, (int) $H, $mode, $alt, $W * 0.032);
    }

    /** Périodes historiques : [['label' => texte, 'a' => année début, 'b' => année fin], …]. */
    public static function lifehist(array $per, $y0, $y1, array $c, $mode, $alt, $W = 500) {
        $rh = $W > 500 ? 8.6 : 10.5; $fs = 6.8;
        $H = 4 + count($per) * $rh + 3;
        $s = '';
        foreach ($per as $i => $r) {
            $y = 4 + $i * $rh;
            $xa = self::lx(max($r['a'], $y0), $y0, $y1, $W); $xb = max(self::lx(min($r['b'], $y1), $y0, $y1, $W), $xa + 3);
            if (!empty($r['pt'])) { $xb = $xa + 2.4; $s .= '<rect x="' . round($xa - 1.2, 1) . '" y="' . ($y + 1) . '" width="2.4" height="7" rx="1" fill="#b8892b"/>'; $xa -= 1.2; $xb -= 1.2; }
            else $s .= '<rect x="' . round($xa, 1) . '" y="' . ($y + 1) . '" width="' . round($xb - $xa, 1) . '" height="7" rx="1.4" fill="#ecd9a8"/>';
            $tw = self::tw($r['label'], $fs);
            if ($xb + 4 + $tw <= $W - 2) $s .= '<text x="' . round($xb + 4, 1) . '" y="' . ($y + 7) . '" font-size="' . $fs . '" fill="' . $c['text'] . '">' . self::e($r['label']) . '</text>';
            else $s .= '<text x="' . round(max($xa - 4, 4 + $tw) , 1) . '" y="' . ($y + 7) . '" font-size="' . $fs . '" text-anchor="end" fill="' . $c['text'] . '">' . self::e($r['label']) . '</text>';
        }
        return self::wrap($s, $W, (int) $H, $mode, $alt, $W * 0.032);
    }
}
