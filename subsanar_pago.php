<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';

startSecureSession();
$pdo = getDbConnection();

$token = preg_replace('/[^a-f0-9]/', '', strtolower(trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''))));
$errorMsg = '';
$successMsg = '';
$registro = null;

if ($token !== '') {
    $stmt = $pdo->prepare(
        'SELECT ps.*, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                p.nivel_postulacion, p.grado_postulacion, p.ppff_nombres, p.ppff_apellidos
         FROM pago_subsanaciones ps
         INNER JOIN postulaciones p ON p.id = ps.postulacion_id
         WHERE ps.token = :tok
         LIMIT 1'
    );
    $stmt->execute([':tok' => $token]);
    $registro = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $registro && $registro['estado'] === 'pendiente') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } elseif (!isset($_FILES['voucher_diferencia']) || $_FILES['voucher_diferencia']['error'] === UPLOAD_ERR_NO_FILE) {
        $errorMsg = 'Debe seleccionar el archivo del comprobante de la diferencia.';
    } else {
        $file = $_FILES['voucher_diferencia'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = 'Error al subir el archivo. Intente nuevamente.';
        } elseif ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_SIZE_BYTES) {
            $errorMsg = 'El comprobante no debe superar los 5 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);
            if (!isset(ALLOWED_COMPROBANTE_MIMES[$mimeType])) {
                $errorMsg = 'Formato no permitido. Solo se aceptan JPG, PNG o PDF.';
            } else {
                $ext = ALLOWED_COMPROBANTE_MIMES[$mimeType];
                try {
                    if (isGoogleDriveEnabled()) {
                        $driveFolder = preg_replace(
                            '/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/',
                            '',
                            "{$registro['codigo_seguimiento']} - {$registro['postulante_apellidos']} {$registro['postulante_nombres']}"
                        );
                        $cleanOrig = preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']);
                        $driveName = 'comprobante_diferencia_' . date('Ymd_His') . '_' . $cleanOrig;
                        $driveRes = uploadFileToGoogleDrive($file['tmp_name'], $driveName, $mimeType, $driveFolder);
                        $archivoPath = $driveRes['url'];
                    } else {
                        if (!is_dir(UPLOAD_COMPROBANTES_DIR) && !mkdir(UPLOAD_COMPROBANTES_DIR, 0755, true)) {
                            throw new RuntimeException('No se pudo preparar la carpeta de almacenamiento.');
                        }
                        $safeFilename = sprintf('comprobante_dif_%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(5)), $ext);
                        $destPath = UPLOAD_COMPROBANTES_DIR . DIRECTORY_SEPARATOR . $safeFilename;
                        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                            throw new RuntimeException('No se pudo guardar el archivo en el servidor.');
                        }
                        $archivoPath = 'uploads/comprobantes/' . $safeFilename;
                    }

                    $pdo->beginTransaction();
                    $insDoc = $pdo->prepare(
                        'INSERT INTO postulacion_documentos (
                            postulacion_id, tipo_documento, archivo_path, nombre_original, mime_type, tamano_bytes
                         ) VALUES (
                            :pid, :tipo, :path, :orig, :mime, :size
                         )'
                    );
                    $insDoc->execute([
                        ':pid'  => (int) $registro['postulacion_id'],
                        ':tipo' => 'comprobante_diferencia',
                        ':path' => $archivoPath,
                        ':orig' => $file['name'],
                        ':mime' => $mimeType,
                        ':size' => (int) $file['size'],
                    ]);

                    $upd = $pdo->prepare(
                        "UPDATE pago_subsanaciones
                         SET estado = 'completado', completado_at = NOW()
                         WHERE id = :id"
                    );
                    $upd->execute([':id' => (int) $registro['id']]);
                    $pdo->commit();

                    $registro['estado'] = 'completado';
                    $successMsg = '¡Gracias! Su comprobante de diferencia fue recibido correctamente y ya se encuentra adjunto en el expediente del postulante.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMsg = 'No se pudo procesar el comprobante: ' . $e->getMessage();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subsanar Diferencia de Pago | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admision.css?v=3">
</head>
<body>
    <div class="brand-ribbon"></div>
    <header class="site-header">
        <div class="header-inner">
            <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="brand-logo">
            <div class="header-badge">
                <span class="dot"></span>
                Regularización de Pago
            </div>
        </div>
    </header>

    <main class="main-container" style="max-width:720px;">
        <section class="form-card">
            <?php if (!$registro): ?>
                <h2 style="margin-top:0;color:#dc2626;">Enlace no válido o expirado</h2>
                <p style="color:#475569;">El enlace de subsanación de pago no existe o es incorrecto. Por favor comuníquese con su asesora de admisión para solicitar un nuevo enlace.</p>
            <?php elseif ($successMsg !== '' || $registro['estado'] === 'completado'): ?>
                <div style="text-align:center;padding:16px 8px;">
                    <div style="width:56px;height:56px;border-radius:50%;background:#dcfce7;color:#166534;display:inline-flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:800;margin-bottom:12px;">&#10003;</div>
                    <h2 style="margin:0 0 8px;color:#166534;">Comprobante de diferencia recibido</h2>
                    <p style="color:#334155;margin:0 0 12px;">
                        <?= htmlspecialchars($successMsg !== '' ? $successMsg : 'Este enlace ya fue completado anteriormente y el comprobante se encuentra registrado.') ?>
                    </p>
                    <p style="font-size:0.86rem;color:#64748b;margin:0;">
                        Código de postulación: <strong><?= htmlspecialchars($registro['codigo_seguimiento']) ?></strong> — <?= htmlspecialchars($registro['postulante_nombres'] . ' ' . $registro['postulante_apellidos']) ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="section-header" style="margin-bottom:18px;">
                    <span class="section-number">S/</span>
                    <div>
                        <h2>Subir comprobante de diferencia de pago</h2>
                        <p>Código <?= htmlspecialchars($registro['codigo_seguimiento']) ?> · <?= htmlspecialchars($registro['postulante_nombres'] . ' ' . $registro['postulante_apellidos']) ?></p>
                    </div>
                </div>

                <?php if ($errorMsg !== ''): ?>
                    <div class="alert-banner error" style="margin-bottom:16px;"><?= htmlspecialchars($errorMsg) ?></div>
                <?php endif; ?>

                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:18px;display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;">
                    <div>
                        <small style="color:#64748b;display:block;">Derecho de postulación</small>
                        <strong style="font-size:1.05rem;">S/ 100.00</strong>
                    </div>
                    <div>
                        <small style="color:#64748b;display:block;">Monto ya pagado</small>
                        <strong style="font-size:1.05rem;">S/ <?= number_format((float) $registro['monto_pagado'], 2) ?></strong>
                    </div>
                    <div>
                        <small style="color:#b45309;display:block;">Diferencia pendiente</small>
                        <strong style="font-size:1.15rem;color:#b45309;">S/ <?= number_format((float) $registro['monto_faltante'], 2) ?></strong>
                    </div>
                </div>

                <?php if (!empty($registro['observacion'])): ?>
                    <div style="background:#eff6ff;border-left:4px solid #1155f0;border-radius:8px;padding:12px 14px;margin-bottom:18px;font-size:0.88rem;color:#1e3a8a;">
                        <strong>Detalle indicado:</strong> <?= htmlspecialchars($registro['observacion']) ?>
                    </div>
                <?php endif; ?>

                <div class="payment-info-box" style="margin-bottom:18px;">
                    <div class="payment-info-title">
                        <strong>Cuentas disponibles para regularizar el pago</strong>
                    </div>
                    <div class="payment-accounts">
                        <div class="payment-account-item">
                            <strong>BCP Soles:</strong><br>
                            Cuenta: 19195528754088<br>
                            CCI: 00219119552875408858<br>
                            Titular: NEGOCIOS E INVERSIONES BEGA S.A.C.
                        </div>
                        <div class="payment-account-item">
                            <strong>Yape:</strong><br>
                            Celular: 993 894 667<br>
                            Titular: NEGOCIOS E INVERSIONES BEGA S.A.C.
                        </div>
                    </div>
                </div>

                <form method="POST" action="subsanar_pago.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <div class="form-group" style="margin-bottom:18px;">
                        <label for="voucher_diferencia">Adjuntar comprobante de la diferencia (JPG, PNG o PDF, máx. 5 MB) <span class="req">*</span></label>
                        <input type="file" id="voucher_diferencia" name="voucher_diferencia" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>
                    </div>

                    <button type="submit" class="btn-submit" style="width:100%;">
                        Enviar comprobante de diferencia
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
