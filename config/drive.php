<?php
/**
 * Configuración de almacenamiento en Google Drive (vía Google Apps Script).
 *
 * Mientras GOOGLE_DRIVE_ENABLED sea false, los archivos se guardan localmente
 * en uploads/comprobantes y uploads/documentos.
 * Cuando configures tu Web App en scripts/google_apps_script_drive.gs,
 * pega aquí la URL y cambia GOOGLE_DRIVE_ENABLED a true.
 */

define('GOOGLE_DRIVE_ENABLED', true);
define('GOOGLE_DRIVE_WEBHOOK_URL', 'https://script.google.com/macros/s/AKfycbyKmoNmXEcmnX-pew2kAWrSYzrFrsnLrvsn9V6MqsYLtHx58RrnzXrgOhDjgjOBbaBMjg/exec');
define('GOOGLE_DRIVE_SECRET', 'soporte123');
