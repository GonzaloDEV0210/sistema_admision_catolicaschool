<?php
/**
 * Configuración general del Sistema de Admisión - Católica School
 */

define('APP_NAME', 'Sistema de Admisión - Católica School');
define('SCHOOL_NAME', 'Católica School');
define('SCHOOL_SLOGAN', 'Explora, descubre, aprende');
define('BROCHURE_URL', 'https://docs.google.com/document/d/1uBQBAhL9bFbIAlTol-BMDH5GIbVf96Fgm0FZUdvddq4/edit?usp=sharing');

// Límites y tipos permitidos para comprobantes de pago y documentos
define('UPLOAD_MAX_SIZE_BYTES', 5 * 1024 * 1024); // 5 MB
define('UPLOAD_COMPROBANTES_DIR', dirname(__DIR__) . '/uploads/comprobantes');
define('UPLOAD_DOCUMENTOS_DIR', dirname(__DIR__) . '/uploads/documentos');
define('ALLOWED_COMPROBANTE_MIMES', [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf',
]);

// Zona horaria de Perú y codificación UTF-8
date_default_timezone_set('America/Lima');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

// Clave interna para cifrado reversible de contraseñas visibles para el Super Admin
define('APP_CIPHER_KEY', 'CatolicaSchool_Admision_2026_AES_Key_#9482');
