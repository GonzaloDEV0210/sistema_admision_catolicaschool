<?php
declare(strict_types=1);

/**
 * Generador PDF 1.4 puro en PHP (sin dependencias externas) para fichas de Centria y Cobranzas.
 * Todo se construye en memoria y retorna el binario PDF listo para descargar o subir a Drive.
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
        $wrapped = wordwrap($p, $maxChars, "\n", true);
        foreach (explode("\n", $wrapped) as $wl) {
            $lines[] = $wl;
        }
    }
    return $lines;
}

function compilePdfFromPages(array $pages): string
{
    $pageObjIds = [];
    $extraObjs  = [];
    $nextId     = 5; // 1=Catalog, 2=Pages, 3=F1(Helvetica), 4=F2(Helvetica-Bold)

    foreach ($pages as $streamContent) {
        $pageId    = $nextId++;
        $contentId = $nextId++;
        $pageObjIds[] = "{$pageId} 0 R";

        $extraObjs[] = "{$pageId} 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentId} 0 R >> endobj\n";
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

function buildStructuredPdf(string $headerTitle, string $headerSub, string $docTitle, string $metaLine, array $sections): string
{
    $pages = [];
    $current = '';
    $y = 785;

    $addText = static function (float $x, float $yPos, int $size, string $font, string $text, array $rgb = [0.09, 0.13, 0.22]) use (&$current): void {
        $escaped = pdfEscapeText($text);
        $current .= sprintf(
            "BT /%s %d Tf %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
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

    $newPage = static function () use (&$pages, &$current, &$y, $addText, $headerTitle, $headerSub): void {
        if ($current !== '') {
            $pages[] = $current;
        }
        $current = '';
        $current .= "0.96 0.97 0.99 rg 45 770 505 42 re f\n";
        $current .= "0.07 0.33 0.94 rg 45 770 505 2 re f\n";
        $addText(55, 793, 12, 'F2', $headerTitle, [0.07, 0.33, 0.94]);
        $addText(55, 779, 9, 'F1', $headerSub, [0.35, 0.40, 0.49]);
        $y = 748;
    };

    $ensureSpace = static function (int $neededHeight) use (&$y, $newPage): void {
        if ($y - $neededHeight < 55) {
            $newPage();
        }
    };

    $addSectionTitle = static function (string $title) use (&$y, &$current, $ensureSpace, $addText): void {
        $ensureSpace(28);
        $y -= 6;
        $current .= sprintf("0.93 0.96 1.00 rg 45 %.2f 505 18 re f\n", $y - 4);
        $addText(52, $y + 1, 10, 'F2', $title, [0.04, 0.23, 0.69]);
        $y -= 20;
    };

    $addFieldBlock = static function (string $label, string $value) use (&$y, $ensureSpace, $addText): void {
        $lines = pdfWrapLines($value, 90);
        $needed = 14 + (count($lines) * 13) + 6;
        $ensureSpace($needed);
        $addText(50, $y, 9, 'F2', $label, [0.22, 0.28, 0.38]);
        $y -= 13;
        foreach ($lines as $line) {
            $addText(54, $y, 9, 'F1', $line, [0.09, 0.13, 0.22]);
            $y -= 13;
        }
        $y -= 4;
    };

    $newPage();

    $addText(50, $y, 13, 'F2', $docTitle, [0.07, 0.33, 0.94]);
    $y -= 16;
    $addText(50, $y, 9, 'F1', $metaLine, [0.35, 0.40, 0.49]);
    $y -= 18;

    foreach ($sections as $secTitle => $fields) {
        $addSectionTitle($secTitle);
        foreach ($fields as $label => $value) {
            $addFieldBlock($label, (string) $value);
        }
    }

    if ($current !== '') {
        $pages[] = $current;
    }

    return compilePdfFromPages($pages);
}

function buildCentriaFichaPdf(array $p, array $ev, string $evaluadorNombre = 'Especialista Centria'): string
{
    $fechaGen = !empty($ev['generado_at']) ? date('d/m/Y H:i', strtotime($ev['generado_at'])) : date('d/m/Y H:i');
    $sections = [
        '1. DATOS DEL POSTULANTE Y DE LA FAMILIA' => [
            'Postulante:' => ($p['postulante_nombres'] ?? '') . ' ' . ($p['postulante_apellidos'] ?? '') . ' (' . ($p['postulante_tipo_doc'] ?? 'DNI') . ' ' . ($p['postulante_num_doc'] ?? '') . ')',
            'Nivel y Grado al que postula:' => ($p['nivel_postulacion'] ?? '') . ' - ' . ($p['grado_postulacion'] ?? '') . ' (Año ' . ($p['anio_lectivo'] ?? '') . ')',
            'Colegio de procedencia:' => (string) (($p['colegio_procedencia'] ?? '') ?: 'No aplica / No indicado'),
            'Padre / Madre / Apoderado:' => ($p['ppff_nombres'] ?? '') . ' ' . ($p['ppff_apellidos'] ?? '') . ' (' . ($p['ppff_parentesco'] ?? '') . ')',
            'Contacto:' => 'Celular: ' . ($p['ppff_celular'] ?? '') . '   |   Correo: ' . ($p['ppff_email'] ?? ''),
        ],
        '2. PREGUNTAS PSICOLOGICAS Y EVALUACION FAMILIAR' => [
            '1. Dinamica familiar y convivencia en el hogar:' => (string) ($ev['pregunta_dinamica_familiar'] ?? ''),
            '2. Desarrollo socioemocional y adaptacion del postulante:' => (string) ($ev['pregunta_socioemocional'] ?? ''),
            '3. Habitos de estudio, autonomia y rutinas diarias:' => (string) ($ev['pregunta_habitos_autonomia'] ?? ''),
            '4. Expectativas de la familia respecto a Catolica School:' => (string) ($ev['pregunta_expectativas'] ?? ''),
            '5. Observaciones conductuales durante la entrevista:' => (string) (($ev['pregunta_observaciones'] ?? '') ?: 'Sin observaciones adicionales.'),
        ],
        '3. RECOMENDACION FINAL DE CENTRIA' => [
            'Resultado / Recomendacion:' => (string) ($ev['recomendacion_tipo'] ?? ''),
            'Sustento y recomendacion detallada:' => (string) ($ev['recomendacion_detalle'] ?? ''),
        ],
    ];

    return buildStructuredPdf(
        'CENTRIA - Centro de Terapia Integral',
        'Ficha de Entrevista Familiar y Evaluacion Psicologica | Catolica School',
        'INFORME DE ENTREVISTA CENTRIA - ' . ($p['codigo_seguimiento'] ?? ''),
        'Fecha de emision: ' . $fechaGen . '   |   Especialista: ' . $evaluadorNombre,
        $sections
    );
}

function buildCobranzasFichaPdf(array $p, array $ev, string $evaluadorNombre = 'Area de Cobranzas'): string
{
    $fechaGen = !empty($ev['generado_at']) ? date('d/m/Y H:i', strtotime($ev['generado_at'])) : date('d/m/Y H:i');
    $sections = [
        '1. DATOS DEL POSTULANTE Y APODERADO' => [
            'Postulante:' => ($p['postulante_nombres'] ?? '') . ' ' . ($p['postulante_apellidos'] ?? '') . ' (' . ($p['nivel_postulacion'] ?? '') . ' - ' . ($p['grado_postulacion'] ?? '') . ')',
            'Padre / Madre / Apoderado:' => ($p['ppff_nombres'] ?? '') . ' ' . ($p['ppff_apellidos'] ?? '') . ' (' . ($p['ppff_parentesco'] ?? '') . ')',
            'Documento del Apoderado:' => ($p['ppff_tipo_doc'] ?? 'DNI') . ' ' . ($p['ppff_num_doc'] ?? ''),
            'Situacion laboral declarada:' => (string) ($p['situacion_laboral'] ?? ''),
        ],
        '2. EVALUACION DE DOCUMENTOS FINANCIEROS' => [
            'Comprobante de derecho de postulacion:' => (string) ($ev['verificacion_comprobante'] ?? 'Conforme'),
            'Evaluacion de historial crediticio:' => (string) ($ev['evaluacion_historial_crediticio'] ?? ''),
            'Evaluacion de sustento economico (Boletas / RXH / Otros):' => (string) ($ev['evaluacion_sustento_ingresos'] ?? ''),
            'Constancia de no adeudo (colegio de procedencia):' => (string) (($ev['evaluacion_no_adeudo'] ?? '') ?: 'No aplica / Conforme'),
            'Observaciones financieras adicionales:' => (string) (($ev['observaciones_financieras'] ?? '') ?: 'Sin observaciones adicionales.'),
        ],
        '3. RECOMENDACION FINAL DE COBRANZAS' => [
            'Resultado de evaluacion financiera:' => (string) ($ev['recomendacion_tipo'] ?? ''),
            'Sustento y recomendacion detallada:' => (string) ($ev['recomendacion_detalle'] ?? ''),
        ],
    ];

    return buildStructuredPdf(
        'CATOLICA SCHOOL - AREA DE COBRANZAS',
        'Informe de Evaluacion Financiera y Crediticia | Proceso de Admision',
        'INFORME FINANCIERO COBRANZAS - ' . ($p['codigo_seguimiento'] ?? ''),
        'Fecha de emision: ' . $fechaGen . '   |   Evaluador: ' . $evaluadorNombre,
        $sections
    );
}
