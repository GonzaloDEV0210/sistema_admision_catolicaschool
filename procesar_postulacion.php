<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/drive_client.php';
require_once __DIR__ . '/includes/mailer.php';

function jsonResponse(bool $ok, int $statusCode, string $message, array $data = []): void
{
    http_response_code($statusCode);
    echo json_encode([
        'ok'      => $ok,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 405, 'Método no permitido.');
}

// 1. Recoger y limpiar campos
$postulanteNombres   = trim((string) ($_POST['postulante_nombres'] ?? ''));
$postulanteApellidos = trim((string) ($_POST['postulante_apellidos'] ?? ''));
$postulanteTipoDoc   = trim((string) ($_POST['postulante_tipo_doc'] ?? 'DNI'));
$postulanteNumDoc    = trim((string) ($_POST['postulante_num_doc'] ?? ''));
$postulanteFechaNac  = trim((string) ($_POST['postulante_fecha_nac'] ?? ''));
$postulanteGenero    = trim((string) ($_POST['postulante_genero'] ?? ''));
$nivelPostulacion    = trim((string) ($_POST['nivel_postulacion'] ?? ''));
$gradoPostulacion    = trim((string) ($_POST['grado_postulacion'] ?? ''));
$anioLectivo         = (int) ($_POST['anio_lectivo'] ?? 2027);
$provieneOtroColegio = ($_POST['proviene_otro_colegio'] ?? 'Si') === 'No' ? 'No' : 'Si';
$colegioProcedencia  = trim((string) ($_POST['colegio_procedencia'] ?? ''));

$padreNombres        = trim((string) ($_POST['padre_nombres'] ?? ''));
$padreApellidos      = trim((string) ($_POST['padre_apellidos'] ?? ''));
$padreTipoDoc        = trim((string) ($_POST['padre_tipo_doc'] ?? 'DNI'));
$padreNumDoc         = trim((string) ($_POST['padre_num_doc'] ?? ''));
$padreCelular        = trim((string) ($_POST['padre_celular'] ?? ''));
$padreEmail          = trim((string) ($_POST['padre_email'] ?? ''));

$madreNombres        = trim((string) ($_POST['madre_nombres'] ?? ''));
$madreApellidos      = trim((string) ($_POST['madre_apellidos'] ?? ''));
$madreTipoDoc        = trim((string) ($_POST['madre_tipo_doc'] ?? 'DNI'));
$madreNumDoc         = trim((string) ($_POST['madre_num_doc'] ?? ''));
$madreCelular        = trim((string) ($_POST['madre_celular'] ?? ''));
$madreEmail          = trim((string) ($_POST['madre_email'] ?? ''));

$tieneOtroApoderado  = ($_POST['tiene_otro_apoderado'] ?? 'No') === 'Si' ? 'Si' : 'No';
$apoderadoPrincipal  = trim((string) ($_POST['apoderado_principal'] ?? ''));

$otroParentesco      = trim((string) ($_POST['otro_apoderado_parentesco'] ?? ''));
$otroNombres         = trim((string) ($_POST['otro_apoderado_nombres'] ?? ''));
$otroApellidos       = trim((string) ($_POST['otro_apoderado_apellidos'] ?? ''));
$otroTipoDoc         = trim((string) ($_POST['otro_apoderado_tipo_doc'] ?? 'DNI'));
$otroNumDoc          = trim((string) ($_POST['otro_apoderado_num_doc'] ?? ''));
$otroCelular         = trim((string) ($_POST['otro_apoderado_celular'] ?? ''));
$otroEmail           = trim((string) ($_POST['otro_apoderado_email'] ?? ''));

$ppffDistrito        = trim((string) ($_POST['ppff_distrito'] ?? ''));

if ($tieneOtroApoderado === 'Si') {
    $apoderadoPrincipal = 'Otro';
    $ppffParentesco     = 'Apoderado';
    $ppffNombres        = $otroNombres;
    $ppffApellidos      = $otroApellidos;
    $ppffTipoDoc        = $otroTipoDoc;
    $ppffNumDoc         = $otroNumDoc;
    $ppffCelular        = $otroCelular;
    $ppffEmail          = $otroEmail;
} elseif ($apoderadoPrincipal === 'Padre') {
    $ppffParentesco     = 'Padre';
    $ppffNombres        = $padreNombres;
    $ppffApellidos      = $padreApellidos;
    $ppffTipoDoc        = $padreTipoDoc;
    $ppffNumDoc         = $padreNumDoc;
    $ppffCelular        = $padreCelular;
    $ppffEmail          = $padreEmail;
} elseif ($apoderadoPrincipal === 'Madre') {
    $ppffParentesco     = 'Madre';
    $ppffNombres        = $madreNombres;
    $ppffApellidos      = $madreApellidos;
    $ppffTipoDoc        = $madreTipoDoc;
    $ppffNumDoc         = $madreNumDoc;
    $ppffCelular        = $madreCelular;
    $ppffEmail          = $madreEmail;
} else {
    $ppffParentesco     = '';
    $ppffNombres        = '';
    $ppffApellidos      = '';
    $ppffTipoDoc        = 'DNI';
    $ppffNumDoc         = '';
    $ppffCelular        = '';
    $ppffEmail          = '';
}

$medioContacto       = trim((string) ($_POST['medio_contacto'] ?? ''));
$tieneHermanos       = ($_POST['tiene_hermanos'] ?? 'No') === 'Si' ? 'Si' : 'No';
$situacionLaboral    = trim((string) ($_POST['situacion_laboral'] ?? 'Planilla'));
if (!in_array($situacionLaboral, ['Planilla', 'RXH', 'Ambos', 'Otro'], true)) {
    $situacionLaboral = 'Planilla';
}
$observaciones       = trim((string) ($_POST['observaciones'] ?? ''));
$codigoReferido      = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['codigo_referido'] ?? '')));

// 2. Validar campos obligatorios de texto/selección
$required = [
    'Nombres del postulante'   => $postulanteNombres,
    'Apellidos del postulante' => $postulanteApellidos,
    'Documento del postulante' => $postulanteNumDoc,
    'Fecha de nacimiento'      => $postulanteFechaNac,
    'Género'                   => $postulanteGenero,
    'Nivel de postulación'     => $nivelPostulacion,
    'Grado de postulación'     => $gradoPostulacion,
    'Nombres del padre'        => $padreNombres,
    'Apellidos del padre'      => $padreApellidos,
    'Documento del padre'      => $padreNumDoc,
    'Celular del padre'        => $padreCelular,
    'Correo del padre'         => $padreEmail,
    'Nombres de la madre'      => $madreNombres,
    'Apellidos de la madre'    => $madreApellidos,
    'Documento de la madre'    => $madreNumDoc,
    'Celular de la madre'      => $madreCelular,
    'Correo de la madre'       => $madreEmail,
    'Apoderado Legal Principal'=> $apoderadoPrincipal,
];

if ($tieneOtroApoderado === 'Si') {
    $required['Vínculo / Parentesco del apoderado'] = $otroParentesco;
    $required['Nombres del apoderado legal']        = $otroNombres;
    $required['Apellidos del apoderado legal']      = $otroApellidos;
    $required['Documento del apoderado legal']      = $otroNumDoc;
    $required['Celular del apoderado legal']        = $otroCelular;
    $required['Correo del apoderado legal']         = $otroEmail;
}

foreach ($required as $label => $value) {
    if ($value === '') {
        jsonResponse(false, 422, "El campo '{$label}' es obligatorio.");
    }
}

if (!filter_var($padreEmail, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 422, 'El correo electrónico del padre no es válido.');
}
if (!filter_var($madreEmail, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 422, 'El correo electrónico de la madre no es válido.');
}
if ($tieneOtroApoderado === 'Si' && !filter_var($otroEmail, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 422, 'El correo electrónico del apoderado legal no es válido.');
}

// 3. Validar primer campo obligatorio especial: Check del Brochure
$aceptoBrochure = (string) ($_POST['acepto_brochure'] ?? '');
if ($aceptoBrochure !== '1') {
    jsonResponse(
        false,
        422,
        'Debe confirmar que ha leído el Brochure del Proceso de Admisión y está de acuerdo con ello.'
    );
}

// 4. Validar segundo campo obligatorio especial: Comprobante de pago
if (!isset($_FILES['comprobante_pago']) || $_FILES['comprobante_pago']['error'] === UPLOAD_ERR_NO_FILE) {
    jsonResponse(
        false,
        422,
        'Debe subir el comprobante de pago correspondiente al concepto de derecho de postulación.'
    );
}

$file = $_FILES['comprobante_pago'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(false, 422, 'Error al subir el comprobante de pago. Intente nuevamente.');
}

if ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_SIZE_BYTES) {
    jsonResponse(false, 422, 'El comprobante de pago no debe superar los 5 MB.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);
if (!isset(ALLOWED_COMPROBANTE_MIMES[$mimeType])) {
    jsonResponse(false, 422, 'Formato de comprobante no permitido. Solo se aceptan JPG, PNG o PDF.');
}

// 4b. Validar documentos del expediente según corresponda
function extractUploadedFiles(string $fieldName): array
{
    if (!isset($_FILES[$fieldName])) {
        return [];
    }
    $entry = $_FILES[$fieldName];
    if (!is_array($entry['name'])) {
        if ($entry['error'] === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        return [$entry];
    }
    $files = [];
    $count = count($entry['name']);
    for ($i = 0; $i < $count; $i++) {
        if ($entry['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name'     => $entry['name'][$i],
            'type'     => $entry['type'][$i],
            'tmp_name' => $entry['tmp_name'][$i],
            'error'    => $entry['error'][$i],
            'size'     => $entry['size'][$i],
        ];
    }
    return $files;
}

$docDefinitions = [
    'doc_dni_ppff' => [
        'label'    => 'Copia del DNI de los padres de familia o apoderados',
        'required' => true,
    ],
    'doc_dni_postulante' => [
        'label'    => 'Copia del DNI del postulante',
        'required' => true,
    ],
    'doc_historial_crediticio' => [
        'label'    => 'Reporte de historial crediticio',
        'required' => true,
    ],
    'doc_libreta_notas' => [
        'label'    => 'Libreta de notas',
        'required' => ($provieneOtroColegio === 'Si'),
    ],
    'doc_informe_conducta' => [
        'label'    => 'Informe de conducta',
        'required' => ($provieneOtroColegio === 'Si'),
    ],
    'doc_constancia_siagie' => [
        'label'    => 'Constancia de matrícula SIAGIE',
        'required' => ($provieneOtroColegio === 'Si'),
    ],
    'doc_no_adeudo' => [
        'label'    => 'Carta o constancia de no adeudo del colegio de procedencia',
        'required' => ($provieneOtroColegio === 'Si'),
    ],
    'doc_boletas_pago' => [
        'label'    => 'Las últimas tres boletas de pago',
        'required' => in_array($situacionLaboral, ['Planilla', 'Ambos'], true),
    ],
    'doc_rxh' => [
        'label'    => 'Recibos por honorarios (RXH)',
        'required' => in_array($situacionLaboral, ['RXH', 'Ambos'], true),
    ],
    'doc_sustento_economico' => [
        'label'    => 'Documentación que argumente el sustento económico',
        'required' => ($situacionLaboral === 'Otro'),
    ],
];

$validatedDocs = [];
foreach ($docDefinitions as $fieldKey => $cfg) {
    $files = extractUploadedFiles($fieldKey);
    if ($cfg['required'] && count($files) === 0) {
        jsonResponse(false, 422, "El documento '{$cfg['label']}' es obligatorio según su selección.");
    }
    foreach ($files as $docFile) {
        if ($docFile['error'] !== UPLOAD_ERR_OK) {
            jsonResponse(false, 422, "Error al subir el documento '{$cfg['label']}'. Intente nuevamente.");
        }
        if ($docFile['size'] <= 0 || $docFile['size'] > UPLOAD_MAX_SIZE_BYTES) {
            jsonResponse(false, 422, "El archivo '{$docFile['name']}' en '{$cfg['label']}' supera los 5 MB.");
        }
        $docMime = $finfo->file($docFile['tmp_name']);
        if (!isset(ALLOWED_COMPROBANTE_MIMES[$docMime])) {
            jsonResponse(false, 422, "El archivo '{$docFile['name']}' no tiene un formato permitido (JPG, PNG o PDF).");
        }
        $validatedDocs[] = [
            'tipo_documento' => $fieldKey,
            'file'           => $docFile,
            'mime'           => $docMime,
            'ext'            => ALLOWED_COMPROBANTE_MIMES[$docMime],
        ];
    }
}

$codigoSeguimiento = sprintf('CS-%s-%s', date('Y'), strtoupper(bin2hex(random_bytes(3))));
$driveFolderName   = preg_replace('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/', '', "{$codigoSeguimiento} - {$postulanteApellidos} {$postulanteNombres}");

$movedFiles = [];
$extension  = ALLOWED_COMPROBANTE_MIMES[$mimeType];
$storedDocs = [];

if (isGoogleDriveEnabled()) {
    try {
        $compDriveName = "Comprobante_Pago_{$codigoSeguimiento}.{$extension}";
        $driveComp = uploadFileToGoogleDrive($file['tmp_name'], $compDriveName, $mimeType, $driveFolderName);
        $relativePath = $driveComp['url'];

        foreach ($validatedDocs as $idx => $item) {
            $cleanOrig = preg_replace('/[^A-Za-z0-9._-]/', '_', $item['file']['name']);
            $driveDocName = sprintf('%s_%d_%s', $item['tipo_documento'], $idx + 1, $cleanOrig);
            $driveDoc = uploadFileToGoogleDrive($item['file']['tmp_name'], $driveDocName, $item['mime'], $driveFolderName);

            $storedDocs[] = [
                'tipo_documento'  => $item['tipo_documento'],
                'archivo_path'    => $driveDoc['url'],
                'nombre_original' => $item['file']['name'],
                'mime_type'       => $item['mime'],
                'tamano_bytes'    => (int) $item['file']['size'],
            ];
        }
    } catch (Throwable $e) {
        jsonResponse(false, 502, $e->getMessage());
    }
} else {
    if (!is_dir(UPLOAD_COMPROBANTES_DIR) && !mkdir(UPLOAD_COMPROBANTES_DIR, 0755, true)) {
        jsonResponse(false, 500, 'No se pudo preparar la carpeta de almacenamiento de comprobantes.');
    }

    if (!is_dir(UPLOAD_DOCUMENTOS_DIR) && !mkdir(UPLOAD_DOCUMENTOS_DIR, 0755, true)) {
        jsonResponse(false, 500, 'No se pudo preparar la carpeta de almacenamiento de documentos.');
    }

    $safeFilename = sprintf('comprobante_%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(5)), $extension);
    $destinationPath = UPLOAD_COMPROBANTES_DIR . DIRECTORY_SEPARATOR . $safeFilename;
    $relativePath = 'uploads/comprobantes/' . $safeFilename;

    if (!move_uploaded_file($file['tmp_name'], $destinationPath)) {
        jsonResponse(false, 500, 'No se pudo guardar el archivo del comprobante en el servidor.');
    }
    $movedFiles[] = $destinationPath;

    foreach ($validatedDocs as $item) {
        $docSafeName = sprintf('%s_%s_%s.%s', $item['tipo_documento'], date('Ymd_His'), bin2hex(random_bytes(4)), $item['ext']);
        $docDestPath = UPLOAD_DOCUMENTOS_DIR . DIRECTORY_SEPARATOR . $docSafeName;
        if (!move_uploaded_file($item['file']['tmp_name'], $docDestPath)) {
            foreach ($movedFiles as $pathToDelete) {
                @unlink($pathToDelete);
            }
            jsonResponse(false, 500, 'No se pudo guardar uno de los documentos adjuntos en el servidor.');
        }
        $movedFiles[] = $docDestPath;
        $storedDocs[] = [
            'tipo_documento'  => $item['tipo_documento'],
            'archivo_path'    => 'uploads/documentos/' . $docSafeName,
            'nombre_original' => $item['file']['name'],
            'mime_type'       => $item['mime'],
            'tamano_bytes'    => (int) $item['file']['size'],
        ];
    }
}

// 5. Registrar en MySQL
try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    $asesoraId = null;
    if ($codigoReferido !== '') {
        $stmtAsesora = $pdo->prepare(
            "SELECT id FROM usuarios WHERE codigo_referido = :ref AND rol = 'asesora' AND activo = 1 LIMIT 1"
        );
        $stmtAsesora->execute([':ref' => $codigoReferido]);
        $row = $stmtAsesora->fetch();
        if ($row) {
            $asesoraId = (int) $row['id'];
        }
    }

    $sql = "INSERT INTO postulaciones (
        codigo_seguimiento, asesora_id, codigo_referido_usado,
        postulante_nombres, postulante_apellidos, postulante_tipo_doc, postulante_num_doc,
        postulante_fecha_nac, postulante_genero, nivel_postulacion, grado_postulacion,
        anio_lectivo, proviene_otro_colegio, colegio_procedencia,
        ppff_parentesco, ppff_nombres, ppff_apellidos, ppff_tipo_doc, ppff_num_doc,
        ppff_celular, ppff_email, ppff_distrito,
        padre_nombres, padre_apellidos, padre_tipo_doc, padre_num_doc, padre_celular, padre_email,
        madre_nombres, madre_apellidos, madre_tipo_doc, madre_num_doc, madre_celular, madre_email,
        tiene_otro_apoderado, apoderado_principal,
        otro_apoderado_parentesco, otro_apoderado_nombres, otro_apoderado_apellidos,
        otro_apoderado_tipo_doc, otro_apoderado_num_doc, otro_apoderado_celular, otro_apoderado_email,
        medio_contacto, tiene_hermanos, situacion_laboral, observaciones,
        acepto_brochure, brochure_aceptado_at,
        comprobante_path, comprobante_nombre_original, comprobante_mime,
        estado, ip_origen
    ) VALUES (
        :codigo_seguimiento, :asesora_id, :codigo_referido_usado,
        :postulante_nombres, :postulante_apellidos, :postulante_tipo_doc, :postulante_num_doc,
        :postulante_fecha_nac, :postulante_genero, :nivel_postulacion, :grado_postulacion,
        :anio_lectivo, :proviene_otro_colegio, :colegio_procedencia,
        :ppff_parentesco, :ppff_nombres, :ppff_apellidos, :ppff_tipo_doc, :ppff_num_doc,
        :ppff_celular, :ppff_email, :ppff_distrito,
        :padre_nombres, :padre_apellidos, :padre_tipo_doc, :padre_num_doc, :padre_celular, :padre_email,
        :madre_nombres, :madre_apellidos, :madre_tipo_doc, :madre_num_doc, :madre_celular, :madre_email,
        :tiene_otro_apoderado, :apoderado_principal,
        :otro_apoderado_parentesco, :otro_apoderado_nombres, :otro_apoderado_apellidos,
        :otro_apoderado_tipo_doc, :otro_apoderado_num_doc, :otro_apoderado_celular, :otro_apoderado_email,
        :medio_contacto, :tiene_hermanos, :situacion_laboral, :observaciones,
        1, NOW(),
        :comprobante_path, :comprobante_nombre_original, :comprobante_mime,
        'pendiente_revision', :ip_origen
    )";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':codigo_seguimiento'          => $codigoSeguimiento,
        ':asesora_id'                  => $asesoraId,
        ':codigo_referido_usado'       => $codigoReferido !== '' ? $codigoReferido : null,
        ':postulante_nombres'          => $postulanteNombres,
        ':postulante_apellidos'        => $postulanteApellidos,
        ':postulante_tipo_doc'         => in_array($postulanteTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $postulanteTipoDoc : 'DNI',
        ':postulante_num_doc'          => $postulanteNumDoc,
        ':postulante_fecha_nac'        => $postulanteFechaNac,
        ':postulante_genero'           => $postulanteGenero === 'F' ? 'F' : 'M',
        ':nivel_postulacion'           => in_array($nivelPostulacion, ['Inicial', 'Primaria', 'Secundaria'], true) ? $nivelPostulacion : 'Primaria',
        ':grado_postulacion'           => $gradoPostulacion,
        ':anio_lectivo'                => $anioLectivo > 2020 ? $anioLectivo : 2027,
        ':proviene_otro_colegio'       => $provieneOtroColegio,
        ':colegio_procedencia'         => ($provieneOtroColegio === 'Si' && $colegioProcedencia !== '') ? $colegioProcedencia : null,
        ':ppff_parentesco'             => in_array($ppffParentesco, ['Padre', 'Madre', 'Apoderado'], true) ? $ppffParentesco : 'Apoderado',
        ':ppff_nombres'                => $ppffNombres,
        ':ppff_apellidos'              => $ppffApellidos,
        ':ppff_tipo_doc'               => in_array($ppffTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $ppffTipoDoc : 'DNI',
        ':ppff_num_doc'                => $ppffNumDoc,
        ':ppff_celular'                => $ppffCelular,
        ':ppff_email'                  => $ppffEmail,
        ':ppff_distrito'               => $ppffDistrito !== '' ? $ppffDistrito : null,
        ':padre_nombres'               => $padreNombres,
        ':padre_apellidos'             => $padreApellidos,
        ':padre_tipo_doc'              => in_array($padreTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $padreTipoDoc : 'DNI',
        ':padre_num_doc'               => $padreNumDoc,
        ':padre_celular'               => $padreCelular,
        ':padre_email'                 => $padreEmail,
        ':madre_nombres'               => $madreNombres,
        ':madre_apellidos'             => $madreApellidos,
        ':madre_tipo_doc'              => in_array($madreTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $madreTipoDoc : 'DNI',
        ':madre_num_doc'               => $madreNumDoc,
        ':madre_celular'               => $madreCelular,
        ':madre_email'                 => $madreEmail,
        ':tiene_otro_apoderado'        => $tieneOtroApoderado,
        ':apoderado_principal'         => in_array($apoderadoPrincipal, ['Padre', 'Madre', 'Otro'], true) ? $apoderadoPrincipal : 'Madre',
        ':otro_apoderado_parentesco'   => $tieneOtroApoderado === 'Si' ? $otroParentesco : null,
        ':otro_apoderado_nombres'      => $tieneOtroApoderado === 'Si' ? $otroNombres : null,
        ':otro_apoderado_apellidos'    => $tieneOtroApoderado === 'Si' ? $otroApellidos : null,
        ':otro_apoderado_tipo_doc'     => $tieneOtroApoderado === 'Si' ? (in_array($otroTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $otroTipoDoc : 'DNI') : null,
        ':otro_apoderado_num_doc'      => $tieneOtroApoderado === 'Si' ? $otroNumDoc : null,
        ':otro_apoderado_celular'      => $tieneOtroApoderado === 'Si' ? $otroCelular : null,
        ':otro_apoderado_email'        => $tieneOtroApoderado === 'Si' ? $otroEmail : null,
        ':medio_contacto'              => $medioContacto !== '' ? $medioContacto : null,
        ':tiene_hermanos'              => $tieneHermanos,
        ':situacion_laboral'           => $situacionLaboral,
        ':observaciones'               => $observaciones !== '' ? $observaciones : null,
        ':comprobante_path'            => $relativePath,
        ':comprobante_nombre_original' => $file['name'],
        ':comprobante_mime'            => $mimeType,
        ':ip_origen'                   => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);

    $postulacionId = (int) $pdo->lastInsertId();

    if (count($storedDocs) > 0) {
        $stmtDoc = $pdo->prepare(
            "INSERT INTO postulacion_documentos (
                postulacion_id, tipo_documento, archivo_path, nombre_original, mime_type, tamano_bytes
            ) VALUES (
                :postulacion_id, :tipo_documento, :archivo_path, :nombre_original, :mime_type, :tamano_bytes
            )"
        );
        foreach ($storedDocs as $docRow) {
            $stmtDoc->execute([
                ':postulacion_id'  => $postulacionId,
                ':tipo_documento'  => $docRow['tipo_documento'],
                ':archivo_path'    => $docRow['archivo_path'],
                ':nombre_original' => $docRow['nombre_original'],
                ':mime_type'       => $docRow['mime_type'],
                ':tamano_bytes'    => $docRow['tamano_bytes'],
            ]);
        }
    }

    $pdo->commit();

    // Enviar correo de agradecimiento y confirmación de recepción a los padres/apoderado
    try {
        enviarCorreoAgradecimientoPostulacion($pdo, $postulacionId);
    } catch (Throwable $mailErr) {
        // No interrumpir la confirmación del registro si el envío de correo falla
    }

    jsonResponse(true, 201, 'Postulación registrada correctamente.', [
        'codigo_seguimiento' => $codigoSeguimiento,
        'postulante'         => "{$postulanteNombres} {$postulanteApellidos}",
        'nivel_grado'        => "{$nivelPostulacion} - {$gradoPostulacion} ({$anioLectivo})",
        'ppff'               => "{$ppffNombres} {$ppffApellidos} ({$ppffParentesco})",
        'comprobante_nombre' => $file['name'],
        'documentos_count'   => count($storedDocs),
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($movedFiles as $pathToDelete) {
        if (is_file($pathToDelete)) {
            @unlink($pathToDelete);
        }
    }
    jsonResponse(
        false,
        500,
        'No se pudo guardar la postulación en la base de datos. Verifique que MySQL esté activo y que se haya importado database/schema.sql.'
    );
}
