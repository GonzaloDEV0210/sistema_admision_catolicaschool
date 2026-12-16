<?php
/**
 * Configuración de correo SMTP para envío de recordatorios a asesoras.
 *
 * Para activar el envío real (por ejemplo con Gmail usando Contraseña de Aplicación,
 * o correo institucional):
 * 1. Cambia MAIL_ENABLED a true.
 * 2. Completa SMTP_USER y SMTP_PASS.
 */

define('MAIL_ENABLED', true);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587); // 587 (STARTTLS) o 465 (SSL)
define('SMTP_ENCRYPTION', 'tls'); // 'tls' o 'ssl'
define('SMTP_USER', 'admision@colegiolacatolica.edu.pe');
define('SMTP_PASS', 'yjznwosgmpijptqn');
define('SMTP_FROM_EMAIL', 'admision@colegiolacatolica.edu.pe');
define('SMTP_FROM_NAME', 'Sistema de Admisión - Católica School');

// Días de anticipación para recordar citas próximas (hoy + N días)
define('REMINDER_DAYS_AHEAD', 2);
