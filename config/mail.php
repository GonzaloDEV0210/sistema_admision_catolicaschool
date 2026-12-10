<?php
/**
 * Configuración de correo SMTP para envío de recordatorios a asesoras.
 *
 * Para activar el envío real (por ejemplo con Gmail usando Contraseña de Aplicación,
 * o correo institucional):
 * 1. Cambia MAIL_ENABLED a true.
 * 2. Completa SMTP_USER y SMTP_PASS.
 */

define('MAIL_ENABLED', false);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587); // 587 (STARTTLS) o 465 (SSL)
define('SMTP_ENCRYPTION', 'tls'); // 'tls' o 'ssl'
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('SMTP_FROM_EMAIL', 'admision@catolicaschool.edu.pe');
define('SMTP_FROM_NAME', 'Sistema de Admisión - Católica School');

// Días de anticipación para recordar citas próximas (hoy + N días)
define('REMINDER_DAYS_AHEAD', 2);
