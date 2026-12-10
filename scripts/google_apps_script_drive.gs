/**
 * Google Apps Script para recibir archivos del Sistema de Admisión - Católica School
 * y guardarlos ordenados por postulante en una carpeta privada de Google Drive.
 *
 * Pasos de instalación:
 * 1. Crea una carpeta en tu Google Drive (ej. "Admisión Católica School").
 * 2. Copia el ID de esa carpeta desde la URL:
 *    https://drive.google.com/drive/folders/ESTE_ES_EL_ID
 * 3. Ve a https://script.google.com -> Nuevo proyecto -> pega este código.
 * 4. Reemplaza ROOT_FOLDER_ID y SECRET_TOKEN abajo.
 * 5. Haz clic en Implementar -> Nueva implementación -> Aplicación web:
 *    - Ejecutar como: Yo (tu cuenta)
 *    - Quién tiene acceso: Cualquier usuario
 * 6. Copia la URL de la aplicación web y pégala en config/drive.php
 */

const ROOT_FOLDER_ID = 'PEGA_AQUI_EL_ID_DE_TU_CARPETA_EN_DRIVE';
const SECRET_TOKEN   = 'CatolicaDrive2026!CambiaEsto';

function doPost(e) {
  try {
    const payload = JSON.parse(e.postData.contents);

    if (!payload || payload.secret !== SECRET_TOKEN) {
      return jsonOut({ ok: false, message: 'No autorizado' });
    }

    const folderName = String(payload.folderName || 'Sin_Codigo').trim();
    const fileName   = String(payload.fileName || 'archivo').trim();
    const mimeType   = String(payload.mimeType || 'application/octet-stream').trim();
    const base64Data = String(payload.base64Data || '');

    if (!base64Data) {
      return jsonOut({ ok: false, message: 'Archivo vacío' });
    }

    const rootFolder = DriveApp.getFolderById(ROOT_FOLDER_ID);
    const subFolder  = getOrCreateSubfolder(rootFolder, folderName);

    const bytes = Utilities.base64Decode(base64Data);
    const blob  = Utilities.newBlob(bytes, mimeType, fileName);
    const file  = subFolder.createFile(blob);

    return jsonOut({
      ok: true,
      fileId: file.getId(),
      url: file.getUrl(),
      folderUrl: subFolder.getUrl()
    });
  } catch (err) {
    return jsonOut({ ok: false, message: err.message || 'Error en Apps Script' });
  }
}

function getOrCreateSubfolder(parentFolder, name) {
  const folders = parentFolder.getFoldersByName(name);
  if (folders.hasNext()) {
    return folders.next();
  }
  return parentFolder.createFolder(name);
}

function jsonOut(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}
