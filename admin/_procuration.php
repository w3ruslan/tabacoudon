<?php
// Procuration Logista : dates automatiques sur le modèle scanné (signé et cacheté).
// Le modèle n'est JAMAIS dans ce dépôt (public) : il est rangé hors de public_html, dans ../tabacoudon_prive/
declare(strict_types=1);
if (!defined('PROCURATION')) { http_response_code(404); exit; }

function procModele(): string {
    return dirname((string)$_SERVER['DOCUMENT_ROOT']) . '/tabacoudon_prive/procuration_logista.jpg';
}

function procAujourdhui(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Europe/Paris'));
}

/** Jours fériés français (métropole) d'une année, au format Y-m-d. */
function procFeries(int $an): array {
    // Dimanche de Pâques (calendrier grégorien)
    $a = $an % 19; $b = intdiv($an, 100); $c = $an % 100;
    $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $n = $h + $l - 7 * $m + 114;
    $paques = new DateTimeImmutable(sprintf('%d-%02d-%02d', $an, intdiv($n, 31), $n % 31 + 1));
    $jours = ["$an-01-01", "$an-05-01", "$an-05-08", "$an-07-14", "$an-08-15", "$an-11-01", "$an-11-11", "$an-12-25"];
    foreach ([1, 39, 50] as $plus) $jours[] = $paques->modify("+$plus days")->format('Y-m-d');
    return $jours;
}

function procEstOuvre(DateTimeImmutable $j): bool {
    return (int)$j->format('N') <= 5 && !in_array($j->format('Y-m-d'), procFeries((int)$j->format('Y')), true);
}

/** Dernier jour de validité : le 3e jour ouvré, le premier jour compris s'il est ouvré. */
function procFin(DateTimeImmutable $debut): DateTimeImmutable {
    $j = $debut; $n = 0;
    while (true) {
        if (procEstOuvre($j) && ++$n === 3) return $j;
        $j = $j->modify('+1 day');
    }
}

/** Premier jour demandé : aujourd'hui par défaut, jamais dans le passé, 30 jours maximum à l'avance. */
function procDebut(string $saisie): DateTimeImmutable {
    $auj = procAujourdhui();
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $saisie, new DateTimeZone('Europe/Paris'));
    if (!$d || $d->format('Y-m-d') !== $saisie || $d < $auj || $d > $auj->modify('+30 days')) return $auj;
    return $d;
}

/** Le scan A4 contenu dans un fichier envoyé (JPG, ou PDF venant d'un scanner). Null si introuvable. */
function procExtraireScan(string $octets): ?string {
    $trouve = null; $max = 0; $pos = 0;
    if (strncmp($octets, "\xFF\xD8\xFF", 3) === 0) $morceaux = [$octets];
    elseif (strncmp($octets, '%PDF', 4) === 0) {
        $morceaux = [];
        while (($d = strpos($octets, "\xFF\xD8\xFF", $pos)) !== false) {
            $f = strpos($octets, 'endstream', $d);
            if ($f === false) break;
            $morceaux[] = rtrim(substr($octets, $d, $f - $d), "\r\n");
            $pos = $f;
        }
    } else return null;
    foreach ($morceaux as $m) {
        $i = @getimagesizefromstring($m);
        if (!$i || $i[2] !== IMAGETYPE_JPEG || !in_array($i['channels'] ?? 0, [1, 3], true)) continue;
        $rapport = $i[1] / max(1, $i[0]);
        if ($i[0] < 1000 || $rapport < 1.36 || $rapport > 1.47) continue; // feuille A4 en hauteur
        if ($i[0] * $i[1] > $max) { $max = $i[0] * $i[1]; $trouve = $m; }
    }
    return $trouve;
}

/** PDF d'une page A4 : le scan en fond, les neuf cases de date par-dessus. */
function procPdf(string $jpg, DateTimeImmutable $debut, DateTimeImmutable $fin, DateTimeImmutable $fait): string {
    $i = getimagesizefromstring($jpg);
    $W = 595; $H = 842; $corps = 11;
    // Cases mesurées sur le scan de référence (2481 × 3507 px) : [x gauche, x droite, y de la ligne]
    $cases = [
        [$debut, [[538, 627, 1697], [671, 761, 1696], [805, 955, 1695]]],
        [$fin,   [[1085, 1176, 1694], [1220, 1310, 1693], [1354, 1503, 1692]]],
        [$fait,  [[868, 959, 1890], [1003, 1093, 1889], [1137, 1286, 1888]]],
    ];
    $txt = "BT /F1 $corps Tf 0 g\n";
    foreach ($cases as [$date, $trois]) {
        foreach (['d', 'm', 'Y'] as $k => $format) {
            [$g, $d, $y] = $trois[$k];
            $s = $date->format($format);
            $largeur = strlen($s) * 0.556 * $corps; // chiffres en Helvetica : tous de même largeur
            $x = ($g + $d) / 2 * $W / 2481 - $largeur / 2;
            $txt .= sprintf("1 0 0 1 %.2F %.2F Tm (%s) Tj\n", $x, $H - $y * $H / 3507 + 2.2, $s);
        }
    }
    $page = "q $W 0 0 $H 0 0 cm /Im1 Do Q\n" . $txt . "ET\n";
    $objets = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Contents 4 0 R /Resources << /XObject << /Im1 5 0 R >> /Font << /F1 6 0 R >> >> >>",
        '<< /Length ' . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
        "<< /Type /XObject /Subtype /Image /Width {$i[0]} /Height {$i[1]} /BitsPerComponent 8 /ColorSpace "
            . ($i['channels'] === 1 ? '/DeviceGray' : '/DeviceRGB') . ' /Filter /DCTDecode /Length ' . strlen($jpg) . " >>\nstream\n" . $jpg . "\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Title (Procuration Logista ' . $debut->format('d-m-Y') . ') >>',
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $table = '';
    foreach ($objets as $k => $o) {
        $table .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($k + 1) . " 0 obj\n" . $o . "\nendobj\n";
    }
    $debutTable = strlen($pdf); $n = count($objets) + 1;
    return $pdf . "xref\n0 $n\n0000000000 65535 f \n" . $table
        . "trailer\n<< /Size $n /Root 1 0 R /Info 7 0 R >>\nstartxref\n$debutTable\n%%EOF\n";
}
