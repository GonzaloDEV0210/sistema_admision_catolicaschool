<?php
declare(strict_types=1);

/**
 * Generador PDF 1.4 puro en PHP (sin dependencias externas) para informes de
 * Centria, Cobranzas y Área Pedagógica, con logo oficial de Católica School
 * y formato de ficha formal con tablas y casillas.
 */

function pdfEscapeText(string $text): string
{
    if (function_exists('mb_convert_encoding')) {
        $converted = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    } else {
        $converted = @iconv('UTF-8', 'Windows-1252//IGNORE', $text);
    }
    if ($converted === false) {
        $converted = $text;
    }
    $converted = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    return preg_replace('/[^\x20-\xFF]/', ' ', $converted) ?? '';
}

function pdfWrapLines(string $text, int $maxChars = 88): array
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($text === '') {
        return ['-'];
    }
    $paragraphs = explode("\n", $text);
    $lines = [];
    foreach ($paragraphs as $p) {
        $p = trim($p);
        if ($p === '') {
            $lines[] = '';
            continue;
        }

        // Envoltura multibyte segura para UTF-8 (no corta tildes ni ñ a la mitad)
        $words = preg_split('/\s+/u', $p) ?: [$p];
        $line = '';
        foreach ($words as $word) {
            $wLen = mb_strlen($word, 'UTF-8');
            if ($wLen > $maxChars) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                for ($offset = 0; $offset < $wLen; $offset += $maxChars) {
                    $chunk = mb_substr($word, $offset, $maxChars, 'UTF-8');
                    if (mb_strlen($chunk, 'UTF-8') === $maxChars) {
                        $lines[] = $chunk;
                    } else {
                        $line = $chunk;
                    }
                }
                continue;
            }

            $candidate = $line === '' ? $word : ($line . ' ' . $word);
            if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                $line = $candidate;
            } else {
                $lines[] = $line;
                $line = $word;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
    }
    return $lines;
}

/**
 * Carga un PNG (8-bit RGBA o RGB, sin entrelazado) en memoria pura PHP usando zlib,
 * componiendo transparencia sobre fondo blanco para incrustarlo como /XObject /Image.
 */
function loadPngForPdf(string $filePath): ?array
{
    if (!is_file($filePath) || !function_exists('gzuncompress') || !function_exists('gzcompress')) {
        return null;
    }
    $data = file_get_contents($filePath);
    if ($data === false || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return null;
    }

    $pos = 8;
    $len = strlen($data);
    $width = 0;
    $height = 0;
    $bitDepth = 0;
    $colorType = 0;
    $idat = '';

    while ($pos + 8 <= $len) {
        $chunkLen = unpack('N', substr($data, $pos, 4))[1];
        $chunkType = substr($data, $pos + 4, 4);
        $chunkData = substr($data, $pos + 8, $chunkLen);
        $pos += 12 + $chunkLen;

        if ($chunkType === 'IHDR') {
            $ihdr = unpack('Nw/Nh/Cd/Cc/Ccomp/Cf/Ci', $chunkData);
            $width = (int) $ihdr['w'];
            $height = (int) $ihdr['h'];
            $bitDepth = (int) $ihdr['d'];
            $colorType = (int) $ihdr['c'];
            if ($bitDepth !== 8 || !in_array($colorType, [2, 6], true) || (int) $ihdr['i'] !== 0) {
                return null;
            }
        } elseif ($chunkType === 'IDAT') {
            $idat .= $chunkData;
        } elseif ($chunkType === 'IEND') {
            break;
        }
    }

    if ($width <= 0 || $height <= 0 || $idat === '') {
        return null;
    }

    $raw = @gzuncompress($idat);
    if ($raw === false) {
        return null;
    }

    $bpp = $colorType === 6 ? 4 : 3;
    $stride = $width * $bpp;
    $prevRow = str_repeat("\x00", $stride);
    $rgbOut = '';
    $offset = 0;

    for ($y = 0; $y < $height; $y++) {
        if ($offset >= strlen($raw)) {
            return null;
        }
        $filter = ord($raw[$offset]);
        $row = substr($raw, $offset + 1, $stride);
        $offset += 1 + $stride;

        $unfiltered = '';
        for ($i = 0; $i < $stride; $i++) {
            $x = ord($row[$i]);
            $a = $i >= $bpp ? ord($unfiltered[$i - $bpp]) : 0;
            $b = ord($prevRow[$i]);
            $c = $i >= $bpp ? ord($prevRow[$i - $bpp]) : 0;

            if ($filter === 1) {
                $val = ($x + $a) & 0xFF;
            } elseif ($filter === 2) {
                $val = ($x + $b) & 0xFF;
            } elseif ($filter === 3) {
                $val = ($x + intdiv($a + $b, 2)) & 0xFF;
            } elseif ($filter === 4) {
                $p = $a + $b - $c;
                $pa = abs($p - $a);
                $pb = abs($p - $b);
                $pc = abs($p - $c);
                $pr = ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
                $val = ($x + $pr) & 0xFF;
            } else {
                $val = $x;
            }
            $unfiltered .= chr($val);
        }
        $prevRow = $unfiltered;

        if ($bpp === 3) {
            $rgbOut .= $unfiltered;
        } else {
            for ($xPos = 0; $xPos < $width; $xPos++) {
                $idx = $xPos * 4;
                $r = ord($unfiltered[$idx]);
                $g = ord($unfiltered[$idx + 1]);
                $b = ord($unfiltered[$idx + 2]);
                $a = ord($unfiltered[$idx + 3]);
                if ($a === 255) {
                    $rgbOut .= chr($r) . chr($g) . chr($b);
                } elseif ($a === 0) {
                    $rgbOut .= "\xFF\xFF\xFF";
                } else {
                    $inv = 255 - $a;
                    $rgbOut .= chr(intdiv($r * $a + 255 * $inv, 255))
                        . chr(intdiv($g * $a + 255 * $inv, 255))
                        . chr(intdiv($b * $a + 255 * $inv, 255));
                }
            }
        }
    }

    $compressed = gzcompress($rgbOut, 6);
    if ($compressed === false) {
        return null;
    }

    return [
        'width'  => $width,
        'height' => $height,
        'data'   => $compressed,
    ];
}

function compilePdfFromPages(array $pages, ?array $logoImg = null): string
{
    $pageObjIds = [];
    $extraObjs  = [];
    $nextId     = 5; // 1=Catalog, 2=Pages, 3=F1(Helvetica), 4=F2(Helvetica-Bold)

    $xObjectStr = '';
    if ($logoImg !== null) {
        $imgId = $nextId++;
        $imgLen = strlen($logoImg['data']);
        $extraObjs[] = "{$imgId} 0 obj << /Type /XObject /Subtype /Image /Width {$logoImg['width']} /Height {$logoImg['height']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length {$imgLen} >> stream\n{$logoImg['data']}\nendstream\nendobj\n";
        $xObjectStr = " /XObject << /Im1 {$imgId} 0 R >>";
    }

    foreach ($pages as $streamContent) {
        $pageId    = $nextId++;
        $contentId = $nextId++;
        $pageObjIds[] = "{$pageId} 0 R";

        $extraObjs[] = "{$pageId} 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>{$xObjectStr} >> /Contents {$contentId} 0 R >> endobj\n";
        $len = strlen($streamContent);
        $extraObjs[] = "{$contentId} 0 obj << /Length {$len} >> stream\n{$streamContent}endstream\nendobj\n";
    }

    $kidsStr   = implode(' ', $pageObjIds);
    $pageCount = count($pageObjIds);

    $ordered = array_merge([
        "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n",
        "2 0 obj << /Type /Pages /Kids [ {$kidsStr} ] /Count {$pageCount} >> endobj\n",
        "3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >> endobj\n",
        "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >> endobj\n",
    ], $extraObjs);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($ordered as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj;
    }

    $xrefOffset = strlen($pdf);
    $totalObjs = count($ordered) + 1;
    $pdf .= "xref\n0 {$totalObjs}\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i < $totalObjs; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer << /Size {$totalObjs} /Root 1 0 R >>\n";
    $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

    return $pdf;
}

/**
 * Construye un informe PDF con el formato oficial de Católica School
 * (logo superior izquierdo, fecha superior derecha, título centrado,
 * tablas con bordes negros y cabeceras grises, casillas de conclusión y detalle).
 */
function buildFormalReportPdf(string $docTitle, string $fechaHeader, array $p, array $blocks): string
{
    $logoPath = dirname(__DIR__) . '/assets/logo/LOGO HORIZONTAL AZUL.png';
    $logoImg  = loadPngForPdf($logoPath);

    $pages   = [];
    $current = '';
    $y       = 795.0;
    $pageNum = 0;

    $marginL = 45.0;
    $tableW  = 505.0; // 45 .. 550

    $addText = static function (float $x, float $yPos, float $size, string $font, string $text, array $rgb = [0.0, 0.0, 0.0]) use (&$current): void {
        $escaped = pdfEscapeText($text);
        $current .= sprintf(
            "BT /%s %.1f Tf %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
            $font,
            $size,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $yPos,
            $escaped
        );
    };

    $drawRect = static function (float $x, float $yBottom, float $w, float $h, ?array $fillRgb = null, bool $stroke = true) use (&$current): void {
        if ($fillRgb !== null) {
            $current .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f\n", $fillRgb[0], $fillRgb[1], $fillRgb[2], $x, $yBottom, $w, $h);
        }
        if ($stroke) {
            $current .= sprintf("0.000 0.000 0.000 RG 0.65 w %.2f %.2f %.2f %.2f re S\n", $x, $yBottom, $w, $h);
        }
    };

    $newPage = static function () use (&$pages, &$current, &$y, &$pageNum, $logoImg, $addText, $marginL, $tableW, $docTitle, $fechaHeader): void {
        if ($current !== '') {
            $pages[] = $current;
        }
        $current = '';
        $pageNum++;

        if ($pageNum === 1) {
            // Logo arriba izquierda + Fecha arriba derecha + Título centrado en mayúsculas
            if ($logoImg !== null) {
                $logoW = 112.0;
                $logoH = $logoW * ($logoImg['height'] / $logoImg['width']);
                $current .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q\n", $logoW, $logoH, $marginL, 766.0);
            } else {
                $addText($marginL, 788, 12, 'F2', 'CATÓLICA SCHOOL', [0.07, 0.33, 0.94]);
            }

            $addText(445.0, 786.0, 9.5, 'F1', 'Fecha: ' . $fechaHeader, [0.1, 0.1, 0.1]);

            // Centrar título principal
            $titleChars = mb_strlen($docTitle, 'UTF-8');
            $titleWidthApprox = $titleChars * 7.6;
            $titleX = max($marginL, 297.5 - ($titleWidthApprox / 2.0));
            $addText($titleX, 740.0, 13.5, 'F2', $docTitle, [0.0, 0.0, 0.0]);
            $y = 716.0;
        } else {
            if ($logoImg !== null) {
                $logoW = 72.0;
                $logoH = $logoW * ($logoImg['height'] / $logoImg['width']);
                $current .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q\n", $logoW, $logoH, $marginL, 790.0);
            }
            $addText(445.0, 802.0, 8.5, 'F1', 'Pág. ' . $pageNum, [0.35, 0.35, 0.35]);
            $y = 774.0;
        }
    };

    $ensureSpace = static function (float $needed) use (&$y, $newPage): void {
        if ($y - $needed < 48.0) {
            $newPage();
        }
    };

    $drawSectionHeading = static function (string $title) use (&$y, $ensureSpace, $addText, $marginL): void {
        $ensureSpace(26.0);
        $y -= 6.0;
        $addText($marginL, $y, 10.5, 'F2', $title, [0.0, 0.0, 0.0]);
        $y -= 10.0;
    };

    $drawGrayBanner = static function (string $text, bool $centered = false) use (&$y, $ensureSpace, $drawRect, $addText, $marginL, $tableW): void {
        $h = 18.0;
        $ensureSpace($h);
        $drawRect($marginL, $y - $h, $tableW, $h, [0.85, 0.85, 0.85], true);
        if ($centered) {
            $approxW = mb_strlen($text, 'UTF-8') * 5.0;
            $tx = max($marginL + 5.0, $marginL + ($tableW / 2.0) - ($approxW / 2.0));
            $addText($tx, $y - 12.5, 9.0, 'F2', $text);
        } else {
            $addText($marginL + 6.0, $y - 12.5, 9.0, 'F2', $text);
        }
        $y -= $h;
    };

    /**
     * Dibuja una fila de celdas de ancho proporcional:
     * cada celda es ['label' => '...', 'value' => '...', 'ratio' => 0.5, 'bold_value' => false]
     */
    $drawCellRow = static function (array $cells) use (&$y, $ensureSpace, $drawRect, $addText, $marginL, $tableW): void {
        $wrappedCells = [];
        $maxLines = 1;
        foreach ($cells as $c) {
            $colW = $tableW * (float) ($c['ratio'] ?? 1.0);
            $maxChars = max(12, (int) floor(($colW - 10.0) / 4.7));
            $fullTxt = ($c['label'] !== '' ? ($c['label'] . ' ') : '') . (string) ($c['value'] ?? '');
            $lines = pdfWrapLines($fullTxt, $maxChars);
            $wrappedCells[] = [
                'w'          => $colW,
                'label'      => (string) $c['label'],
                'lines'      => $lines,
                'bold_value' => !empty($c['bold_value']),
            ];
            if (count($lines) > $maxLines) {
                $maxLines = count($lines);
            }
        }

        $rowH = max(18.0, ($maxLines * 11.5) + 7.0);
        $ensureSpace($rowH);

        $curX = $marginL;
        foreach ($wrappedCells as $wc) {
            $drawRect($curX, $y - $rowH, $wc['w'], $rowH, null, true);
            $lineY = $y - 12.0;
            foreach ($wc['lines'] as $idx => $ln) {
                if ($idx === 0 && $wc['label'] !== '' && strpos($ln, $wc['label']) === 0) {
                    $lbl = $wc['label'];
                    $rest = substr($ln, strlen($lbl));
                    $addText($curX + 5.0, $lineY, 8.5, 'F2', $lbl);
                    $lblW = (mb_strlen($lbl, 'UTF-8') * 5.05) + 4.0;
                    if ($rest !== '') {
                        $addText($curX + 5.0 + $lblW, $lineY, 8.5, $wc['bold_value'] ? 'F2' : 'F1', $rest);
                    }
                } else {
                    $addText($curX + 5.0, $lineY, 8.5, $wc['bold_value'] ? 'F2' : 'F1', $ln);
                }
                $lineY -= 11.5;
            }
            $curX += $wc['w'];
        }
        $y -= $rowH;
    };

    /**
     * Dibuja una tabla de 2 columnas (Criterio | Observación / Respuesta) con cabecera gris.
     */
    $drawTwoColTable = static function (string $col1Header, string $col2Header, array $rows, float $r1 = 0.34) use (&$y, $ensureSpace, $drawRect, $addText, $marginL, $tableW): void {
        $r2 = 1.0 - $r1;
        $w1 = $tableW * $r1;
        $w2 = $tableW * $r2;

        // Cabecera gris
        $hdrH = 19.0;
        $ensureSpace($hdrH + 20.0);
        $drawRect($marginL, $y - $hdrH, $w1, $hdrH, [0.85, 0.85, 0.85], true);
        $drawRect($marginL + $w1, $y - $hdrH, $w2, $hdrH, [0.85, 0.85, 0.85], true);
        $addText($marginL + 6.0, $y - 13.0, 9.0, 'F2', $col1Header);
        $addText($marginL + $w1 + 6.0, $y - 13.0, 9.0, 'F2', $col2Header);
        $y -= $hdrH;

        $maxC1 = max(16, (int) floor(($w1 - 10.0) / 4.7));
        $maxC2 = max(24, (int) floor(($w2 - 10.0) / 4.6));

        foreach ($rows as $label => $val) {
            $l1 = pdfWrapLines((string) $label, $maxC1);
            $l2 = pdfWrapLines((string) $val, $maxC2);
            $nLines = max(count($l1), count($l2));
            $rowH = max(20.0, ($nLines * 11.8) + 8.0);
            $ensureSpace($rowH);

            $drawRect($marginL, $y - $rowH, $w1, $rowH, null, true);
            $drawRect($marginL + $w1, $y - $rowH, $w2, $rowH, null, true);

            $ly = $y - 12.5;
            foreach ($l1 as $ln) {
                $addText($marginL + 6.0, $ly, 8.5, 'F2', $ln);
                $ly -= 11.8;
            }
            $ly = $y - 12.5;
            foreach ($l2 as $ln) {
                $addText($marginL + $w1 + 6.0, $ly, 8.5, 'F1', $ln);
                $ly -= 11.8;
            }
            $y -= $rowH;
        }
        $y -= 6.0;
    };

    $newPage();

    // 1. DATOS DE FILIACIÓN (formato idéntico a la ficha de referencia)
    $drawSectionHeading('1. DATOS DE FILIACIÓN');
    $drawGrayBanner('DATOS DEL POSTULANTE', true);

    $postNombre = trim(($p['postulante_nombres'] ?? '') . ' ' . ($p['postulante_apellidos'] ?? ''));
    $generoStr  = ($p['postulante_genero'] ?? '') === 'M' ? 'Masculino' : (($p['postulante_genero'] ?? '') === 'F' ? 'Femenino' : '-');
    $fNac       = !empty($p['postulante_fecha_nac']) ? date('d/m/Y', strtotime((string) $p['postulante_fecha_nac'])) : '-';
    $gradoStr   = (string) ($p['grado_postulacion'] ?? '');
    $nivelStr   = (string) ($p['nivel_postulacion'] ?? '');
    $postPara   = ($nivelStr !== '' && stripos($gradoStr, $nivelStr) === false)
        ? trim($gradoStr . ' - ' . $nivelStr)
        : $gradoStr;

    $encuesta = !empty($p['encuesta_json']) ? (json_decode((string) $p['encuesta_json'], true) ?: []) : [];
    $edadStr  = trim((string) ($encuesta['postulante_edad'] ?? ''));
    if ($edadStr === '' && !empty($p['postulante_fecha_nac'])) {
        try {
            $dNac = new DateTimeImmutable((string) $p['postulante_fecha_nac']);
            $edadStr = $dNac->diff(new DateTimeImmutable('today'))->y . ' años';
        } catch (Throwable $e) {
            $edadStr = '-';
        }
    }
    $dirStr = trim((string) ($encuesta['postulante_direccion'] ?? ''));

    $drawCellRow([
        ['label' => 'Nombres y Apellidos:', 'value' => $postNombre, 'ratio' => 0.68],
        ['label' => 'Género:', 'value' => $generoStr, 'ratio' => 0.32],
    ]);
    $drawCellRow([
        ['label' => 'F. de Nacimiento:', 'value' => $fNac . ($edadStr !== '' ? " ({$edadStr})" : ''), 'ratio' => 0.38],
        ['label' => 'Código:', 'value' => (string) ($p['codigo_seguimiento'] ?? '-'), 'ratio' => 0.27],
        ['label' => 'Postulante para:', 'value' => $postPara, 'ratio' => 0.35],
    ]);
    $drawCellRow([
        ['label' => 'Documento:', 'value' => trim(($p['postulante_tipo_doc'] ?? 'DNI') . ' ' . ($p['postulante_num_doc'] ?? '-')), 'ratio' => 0.32],
        ['label' => 'I.E. de Procedencia:', 'value' => (string) (($p['colegio_procedencia'] ?? '') ?: 'No aplica / Primer ingreso'), 'ratio' => 0.68],
    ]);
    $drawCellRow([
        ['label' => '¿Tiene hermanos?:', 'value' => (string) ($p['tiene_hermanos'] ?? 'No') . (!empty($encuesta['lugar_hermanos']) ? ' (' . $encuesta['lugar_hermanos'] . ')' : ''), 'ratio' => 0.36],
        ['label' => 'Año lectivo:', 'value' => (string) ($p['anio_lectivo'] ?? '2027'), 'ratio' => 0.27],
        ['label' => 'Distrito:', 'value' => (string) (($p['ppff_distrito'] ?? '') ?: '-'), 'ratio' => 0.37],
    ]);
    if ($dirStr !== '') {
        $drawCellRow([
            ['label' => 'Dirección actual:', 'value' => $dirStr, 'ratio' => 1.0],
        ]);
    }

    $drawGrayBanner('DATOS DEL PADRE / MADRE / APODERADO', true);
    $ppffNombre = trim(($p['ppff_nombres'] ?? '') . ' ' . ($p['ppff_apellidos'] ?? ''));
    $drawCellRow([
        ['label' => 'Nombres y Apellidos:', 'value' => $ppffNombre, 'ratio' => 0.68],
        ['label' => 'Parentesco:', 'value' => (string) ($p['ppff_parentesco'] ?? '-'), 'ratio' => 0.32],
    ]);
    $drawCellRow([
        ['label' => 'Documento:', 'value' => trim(($p['ppff_tipo_doc'] ?? 'DNI') . ' ' . ($p['ppff_num_doc'] ?? '-')), 'ratio' => 0.32],
        ['label' => 'Celular:', 'value' => (string) ($p['ppff_celular'] ?? '-'), 'ratio' => 0.31],
        ['label' => 'Situación laboral:', 'value' => (string) ($p['situacion_laboral'] ?? '-'), 'ratio' => 0.37],
    ]);
    $drawCellRow([
        ['label' => 'Correo electrónico:', 'value' => (string) ($p['ppff_email'] ?? '-'), 'ratio' => 1.0],
    ]);
    $y -= 8.0;

    // Bloques dinámicos del informe
    foreach ($blocks as $blk) {
        $type = $blk['type'] ?? 'table';
        if ($type === 'table') {
            $drawSectionHeading($blk['title']);
            $drawTwoColTable($blk['col1'] ?? 'CRITERIOS', $blk['col2'] ?? 'OBSERVACIONES', $blk['rows'] ?? [], (float) ($blk['ratio1'] ?? 0.36));
        } elseif ($type === 'conclusion') {
            $drawSectionHeading($blk['title']);
            $options = $blk['options'] ?? [];
            $selected = (string) ($blk['selected'] ?? '');
            $detail = (string) ($blk['detail'] ?? '');
            $evaluator = (string) ($blk['evaluator'] ?? '');

            // Casillas de selección (estilo secciones 9 y 10 del formato de referencia)
            $boxH = 22.0;
            $ensureSpace($boxH + 45.0);
            $curX = $marginL;
            foreach ($options as $opt) {
                $isSel = ($opt === $selected);
                // Cuadradito de checkbox
                $drawRect($curX + 2.0, $y - 13.0, 10.0, 10.0, $isSel ? [0.07, 0.33, 0.94] : null, true);
                if ($isSel) {
                    $addText($curX + 4.3, $y - 11.2, 8.5, 'F2', 'X', [1.0, 1.0, 1.0]);
                }
                $addText($curX + 16.0, $y - 11.2, 9.0, $isSel ? 'F2' : 'F1', $opt);
                $curX += max(125.0, (mb_strlen($opt, 'UTF-8') * 5.2) + 34.0);
            }
            $y -= 22.0;

            // Recuadro con sustento detallado y responsable
            $detLines = pdfWrapLines($detail, 92);
            $detH = max(36.0, (count($detLines) * 12.0) + 22.0);
            $ensureSpace($detH + 22.0);
            $drawRect($marginL, $y - $detH, $tableW, $detH, null, true);
            $addText($marginL + 6.0, $y - 12.5, 8.5, 'F2', 'Sustento y recomendación detallada:');
            $ly = $y - 25.0;
            foreach ($detLines as $ln) {
                $addText($marginL + 6.0, $ly, 8.5, 'F1', $ln);
                $ly -= 12.0;
            }
            $y -= ($detH + 14.0);

            if ($evaluator !== '') {
                $ensureSpace(16.0);
                $addText($marginL, $y, 8.5, 'F2', 'Evaluador / Especialista responsable: ');
                $addText($marginL + 168.0, $y, 8.5, 'F1', $evaluator);
                $y -= 14.0;
            }
        }
    }

    if ($current !== '') {
        $pages[] = $current;
    }

    return compilePdfFromPages($pages, $logoImg);
}

function buildCentriaFichaPdf(array $p, array $ev, string $evaluadorNombre = 'Especialista Centria'): string
{
    $tsGen = !empty($ev['generado_at']) ? strtotime((string) $ev['generado_at']) : time();
    $fechaHeader = date('d / m / y', $tsGen);

    $ficha = !empty($ev['ficha_json']) ? json_decode((string) $ev['ficha_json'], true) : null;
    if (!is_array($ficha)) {
        // Compatibilidad con fichas anteriores
        $blocks = [
            [
                'type'   => 'table',
                'title'  => '2. EVALUACIÓN PSICOLÓGICA Y ENTREVISTA FAMILIAR (CENTRIA)',
                'col1'   => 'CRITERIOS EVALUADOS',
                'col2'   => 'OBSERVACIONES Y DESARROLLO',
                'ratio1' => 0.36,
                'rows'   => [
                    'Dinámica familiar y convivencia'           => (string) ($ev['pregunta_dinamica_familiar'] ?? ''),
                    'Desarrollo socioemocional y adaptación'    => (string) ($ev['pregunta_socioemocional'] ?? ''),
                    'Hábitos de estudio y autonomía'            => (string) ($ev['pregunta_habitos_autonomia'] ?? ''),
                    'Expectativas respecto a Católica School'   => (string) ($ev['pregunta_expectativas'] ?? ''),
                    'Observaciones conductuales adicionales'    => (string) (($ev['pregunta_observaciones'] ?? '') ?: 'Sin observaciones adicionales.'),
                ],
            ],
            [
                'type'      => 'conclusion',
                'title'     => '3. CONCLUSIÓN Y RECOMENDACIÓN DE CENTRIA',
                'options'   => ['Recomendado', 'Recomendado con observaciones', 'No recomendado'],
                'selected'  => (string) ($ev['recomendacion_tipo'] ?? ''),
                'detail'    => (string) ($ev['recomendacion_detalle'] ?? ''),
                'evaluator' => $evaluadorNombre . ' · Emitido el ' . date('d/m/Y H:i', $tsGen),
            ],
        ];
        return buildFormalReportPdf('FICHA PSICOPEDAGÓGICA Y ENTREVISTA CENTRIA', $fechaHeader, $p, $blocks);
    }

    require_once __DIR__ . '/centria_ficha_schema.php';
    $defs = getCentriaFichaDefinitions();
    $modalidad = ($ficha['modalidad'] ?? '') === '2do_5to' ? '2do_5to' : 'inicial_1ro';
    $fv = static fn(string $k, string $def = '-'): string => trim((string) ($ficha[$k] ?? '')) !== '' ? (string) $ficha[$k] : $def;
    $fmtBoolObs = static function (array $items, array $savedGroup): array {
        $rows = [];
        foreach ($items as $q) {
            $val = trim((string) ($savedGroup[$q['key']]['val'] ?? 'Sin marcar'));
            $obs = trim((string) ($savedGroup[$q['key']]['obs'] ?? ''));
            $rows[$q['label']] = "[{$val}]" . ($obs !== '' ? ' · ' . $obs : '');
        }
        return $rows;
    };

    $blocks = [];

    // Sección 1: Filiación, Padres y Entorno Familiar
    $blocks[] = [
        'type'   => 'table',
        'title'  => '1. DATOS DE FILIACIÓN Y ENTORNO FAMILIAR',
        'col1'   => 'CAMPO',
        'col2'   => 'INFORMACIÓN REGISTRADA',
        'ratio1' => 0.36,
        'rows'   => [
            'Fecha de entrevista / Modalidad' => $fv('fecha_entrevista') . ' | ' . ($modalidad === '2do_5to' ? '2.° grado – 5.° de Secundaria' : 'Inicial (3 años) – 1.er grado'),
            'Edad actual / Dirección'         => $fv('s1_edad') . ' | Dir.: ' . $fv('s1_direccion'),
            'Tipo de I.E. previa / Hermanos'  => $fv('s1_tipo_ie') . ' | Hermanos: ' . $fv('s1_tiene_hermanos') . ' (N.°: ' . $fv('s1_num_hermanos', '0') . ', Lugar: ' . $fv('s1_lugar_ocupa', '-') . ')',
            '1.2 Datos del Padre'             => $fv('p_nombre') . ' | DNI: ' . $fv('p_dni') . ' | Edad: ' . $fv('p_edad') . ' | Cel: ' . $fv('p_celular') . ' | Inst.: ' . $fv('p_instruccion') . ' | Ocup.: ' . $fv('p_ocupacion') . ' | Est. civil: ' . $fv('p_estado_civil') . ' | Correo: ' . $fv('p_email'),
            '1.3 Datos de la Madre'           => $fv('m_nombre') . ' | DNI: ' . $fv('m_dni') . ' | Edad: ' . $fv('m_edad') . ' | Cel: ' . $fv('m_celular') . ' | Inst.: ' . $fv('m_instruccion') . ' | Ocup.: ' . $fv('m_ocupacion') . ' | Est. civil: ' . $fv('m_estado_civil') . ' | Correo: ' . $fv('m_email'),
            '1.4 Composición del hogar'       => 'Vive con: ' . $fv('s1_con_quien_vive') . ($fv('s1_otros_fam', '') !== '' ? ' (' . $fv('s1_otros_fam') . ')' : '') . ' | Miembros: ' . $fv('s1_num_miembros') . ' | Vivienda: ' . $fv('s1_tipo_vivienda') . ' | Cuidador: ' . $fv('s1_cuidador') . ($fv('s1_cuidador_otro', '') !== '' ? ' (' . $fv('s1_cuidador_otro') . ')' : ''),
            'Horario y disponibilidad parental'=> $fv('s1_disponibilidad_parental'),
            'Declaración jurada de veracidad' => ($fv('dj_acepto', '0') === '1' ? 'Sí, aceptada' : 'No marcada') . ' — ' . ($p['ppff_nombres'] ?? '') . ' ' . ($p['ppff_apellidos'] ?? ''),
        ],
    ];

    if ($modalidad === 'inicial_1ro') {
        $blocks[] = [
            'type'   => 'table',
            'title'  => '2. ENTREVISTA FAMILIAR (3 AÑOS A 1.ER GRADO) — CRITERIOS 1 AL 4',
            'col1'   => 'INDICADOR EVALUADO',
            'col2'   => 'RESPUESTA Y OBSERVACIONES',
            'ratio1' => 0.42,
            'rows'   => array_merge(
                $fmtBoolObs($defs['s2_c1'], $ficha['s2_c1'] ?? []),
                $fmtBoolObs($defs['s2_c2'], $ficha['s2_c2'] ?? []),
                ['2.1 Rutina diaria en casa y pantallas' => $fv('s2_2_1')],
                $fmtBoolObs($defs['s2_c3'], $ficha['s2_c3'] ?? []),
                $fmtBoolObs($defs['s2_c4'], $ficha['s2_c4'] ?? []),
                ['4.1 Reacción ante frustración/berrinche' => $fv('s2_4_1')]
            ),
        ];

        $rows52 = ['5.1 Dinámica familiar en casa' => $fv('s2_5_1')];
        foreach ($defs['s2_5_2'] as $q) {
            $val = trim((string) ($ficha['s2_5_2'][$q['key']] ?? ''));
            $rows52['5.2 ' . $q['aspecto']] = $val !== '' ? $val : '-';
        }
        foreach ($defs['s2_5_3'] as $q) {
            $val = trim((string) ($ficha['s2_5_3'][$q['key']] ?? ''));
            $rows52['5.3 ' . $q['aspecto']] = $val !== '' ? $val : '-';
        }
        $rows52['6.1 Qué esperan de Católica School'] = $fv('s2_6_1');
        $rows52['6.2 Entorno educativo ideal'] = $fv('s2_6_2');
        $rows52['6.3 Acompañamiento ante dificultades'] = $fv('s2_6_3');
        $rows52 = array_merge($rows52, $fmtBoolObs($defs['s2_c7'], $ficha['s2_c7'] ?? []));

        $blocks[] = [
            'type'   => 'table',
            'title'  => '2. ENTREVISTA FAMILIAR (3 AÑOS A 1.ER GRADO) — CRITERIOS 5 AL 7',
            'col1'   => 'ASPECTO / PREGUNTA',
            'col2'   => 'RESPUESTA Y DETALLE',
            'ratio1' => 0.38,
            'rows'   => $rows52,
        ];
    } else {
        $rows3 = ['1.1 Trayectoria académica previa' => $fv('s3_1_1')];
        $rows3 = array_merge($rows3, $fmtBoolObs($defs['s3_c2'], $ficha['s3_c2'] ?? []));
        $rows3['3.1 Intereses, talentos y motivación'] = $fv('s3_3_1');
        $rows3['4.1 Adaptación a normas y colegios previos'] = $fv('s3_4_1');
        $rows3 = array_merge($rows3, $fmtBoolObs($defs['s3_c5'], $ficha['s3_c5'] ?? []));
        $rows3['6.1 Expectativas desde la voz del estudiante'] = $fv('s3_6_1');
        $rows3['7.1 Cuidado diario y supervisión parental'] = $fv('s3_7_1');
        $rows3['8.1 Expectativas familiares y valores'] = $fv('s3_8_1');
        $rows3['9.1 Acompañamiento académico y comunicación'] = $fv('s3_9_1');
        $rows3['9.2 Salud, alergias y apoyos (Leyes 29973/30797)'] = $fv('s3_9_2');

        $blocks[] = [
            'type'   => 'table',
            'title'  => '3. ENTREVISTA FAMILIAR (2.° GRADO A 5.° DE SECUNDARIA)',
            'col1'   => 'CRITERIO / INDICADOR',
            'col2'   => 'RESPUESTA Y OBSERVACIONES',
            'ratio1' => 0.42,
            'rows'   => $rows3,
        ];
    }

    // Sección 4: Valoración Psicopedagógica
    $rows4 = [];
    foreach ($defs['s4_1'] as $q) {
        $val = trim((string) ($ficha['s4_1'][$q['key']] ?? 'Sin marcar'));
        $rows4['4.1 ' . $q['label']] = $val === 'L' ? 'L (Logrado)' : ($val === 'EP' ? 'EP (En proceso)' : $val);
    }
    $nivKey = $fv('s4_nivel_acompanamiento', 'Sin seleccionar');
    $rows4['4.2 Nivel de acompañamiento sugerido'] = $defs['s4_2_niveles'][$nivKey] ?? $nivKey;
    $rows4['4.3 Síntesis y acuerdos'] = $fv('s4_sintesis');
    $rows4['Documentación complementaria sugerida'] = $fv('s4_doc_complementaria') . ($fv('s4_doc_otro', '') !== '' ? ' (' . $fv('s4_doc_otro') . ')' : '');

    $blocks[] = [
        'type'   => 'table',
        'title'  => '4. REGISTRO DE OBSERVACIÓN Y VALORACIÓN PSICOPEDAGÓGICA',
        'col1'   => 'DIMENSIÓN / INDICADOR',
        'col2'   => 'VALORACIÓN',
        'ratio1' => 0.44,
        'rows'   => $rows4,
    ];

    $blocks[] = [
        'type'      => 'conclusion',
        'title'     => 'CONCLUSIÓN Y RECOMENDACIÓN DE CENTRIA PARA COMITÉ',
        'options'   => ['Recomendado', 'Recomendado con observaciones', 'No recomendado'],
        'selected'  => (string) ($ev['recomendacion_tipo'] ?? ''),
        'detail'    => (string) ($ev['recomendacion_detalle'] ?? ''),
        'evaluator' => $evaluadorNombre . ($fv('s5_cpsp', '') !== '' ? ' (C.Ps.P. ' . $fv('s5_cpsp') . ')' : '') . ' · Emitido el ' . date('d/m/Y H:i', $tsGen),
    ];

    return buildFormalReportPdf('FICHA PSICOPEDAGÓGICA DE ADMISIÓN 2027', $fechaHeader, $p, $blocks);
}

function buildCobranzasFichaPdf(array $p, array $ev, string $evaluadorNombre = 'Área de Cobranzas'): string
{
    $tsGen = !empty($ev['generado_at']) ? strtotime((string) $ev['generado_at']) : time();
    $fechaHeader = date('d / m / y', $tsGen);

    $blocks = [
        [
            'type'   => 'table',
            'title'  => '2. EVALUACIÓN DE DOCUMENTOS FINANCIEROS Y CREDITICIOS',
            'col1'   => 'CRITERIOS FINANCIEROS',
            'col2'   => 'EVALUACIÓN Y OBSERVACIONES',
            'ratio1' => 0.36,
            'rows'   => [
                'Comprobante de derecho de postulación'          => (string) ($ev['verificacion_comprobante'] ?? 'Conforme'),
                'Evaluación de historial crediticio'             => (string) ($ev['evaluacion_historial_crediticio'] ?? ''),
                'Sustento económico (Boletas / RXH / Otros)'     => (string) ($ev['evaluacion_sustento_ingresos'] ?? ''),
                'Constancia de no adeudo (colegio procedencia)'  => (string) (($ev['evaluacion_no_adeudo'] ?? '') ?: 'No aplica / Conforme'),
                'Observaciones financieras adicionales'          => (string) (($ev['observaciones_financieras'] ?? '') ?: 'Sin observaciones adicionales.'),
            ],
        ],
        [
            'type'      => 'conclusion',
            'title'     => '3. CONCLUSIÓN Y RECOMENDACIÓN DE COBRANZAS',
            'options'   => ['Aprobado financieramente', 'Aprobado con observaciones', 'No recomendado'],
            'selected'  => (string) ($ev['recomendacion_tipo'] ?? ''),
            'detail'    => (string) ($ev['recomendacion_detalle'] ?? ''),
            'evaluator' => $evaluadorNombre . ' · Emitido el ' . date('d/m/Y H:i', $tsGen),
        ],
    ];

    return buildFormalReportPdf('INFORME DE EVALUACIÓN FINANCIERA (COBRANZAS)', $fechaHeader, $p, $blocks);
}

function buildPedagogicoFichaPdf(array $p, array $ev, string $evaluadorNombre = 'Área Pedagógica'): string
{
    $tsGen = !empty($ev['generado_at']) ? strtotime((string) $ev['generado_at']) : time();
    $fechaHeader = date('d / m / y', $tsGen);

    $fechaCita = !empty($p['experiencia_examen_fecha'])
        ? date('d/m/Y', strtotime((string) $p['experiencia_examen_fecha']))
            . (!empty($p['experiencia_examen_hora']) ? ' ' . substr((string) $p['experiencia_examen_hora'], 0, 5) : '')
        : 'Sin fecha registrada';

    $rows = [
        'Fecha de Experiencia en Aula / Examen'       => $fechaCita,
        'Desempeño en experiencia en aula'            => (string) ($ev['evaluacion_experiencia_aula'] ?? ''),
    ];
    if (!empty($ev['examen_1_resultado'])) {
        $t1 = !empty($ev['examen_1_titulo']) ? $ev['examen_1_titulo'] : 'Examen de Conocimientos 1';
        $rows["Examen 1 ({$t1})"] = (string) $ev['examen_1_resultado'];
    }
    if (!empty($ev['examen_2_resultado'])) {
        $t2 = !empty($ev['examen_2_titulo']) ? $ev['examen_2_titulo'] : 'Examen de Conocimientos 2';
        $rows["Examen 2 ({$t2})"] = (string) $ev['examen_2_resultado'];
    }
    $rows['Síntesis de evaluación de conocimientos']  = (string) ($ev['evaluacion_conocimientos'] ?? '');
    $rows['Habilidades comunicativas y participación'] = (string) ($ev['evaluacion_habilidades_comunicativas'] ?? '');
    $rows['Observaciones pedagógicas adicionales']     = (string) (($ev['observaciones_pedagogicas'] ?? '') ?: 'Sin observaciones adicionales.');

    $blocks = [
        [
            'type'   => 'table',
            'title'  => '2. EVALUACIÓN DE EXPERIENCIA EN AULA Y CONOCIMIENTOS',
            'col1'   => 'ÁREA / CRITERIO EVALUADO',
            'col2'   => 'DESEMPEÑO Y OBSERVACIONES',
            'ratio1' => 0.36,
            'rows'   => $rows,
        ],
        [
            'type'      => 'conclusion',
            'title'     => '3. CONCLUSIÓN Y RECOMENDACIÓN PEDAGÓGICA',
            'options'   => ['Recomendado', 'Recomendado con observaciones', 'No recomendado'],
            'selected'  => (string) ($ev['recomendacion_tipo'] ?? ''),
            'detail'    => (string) ($ev['recomendacion_detalle'] ?? ''),
            'evaluator' => $evaluadorNombre . ' · Emitido el ' . date('d/m/Y H:i', $tsGen),
        ],
    ];

    return buildFormalReportPdf('INFORME PEDAGÓGICO DEL ESTUDIANTE', $fechaHeader, $p, $blocks);
}
