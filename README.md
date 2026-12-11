# Sistema de Admisión — Católica School

Sistema web en **PHP + MySQL** (compatible con XAMPP) para gestionar el proceso de admisión de **Católica School**, desde la postulación pública de las familias (PPFF) hasta la evaluación psicológica de **Centria**, la evaluación financiera de **Cobranzas** y la supervisión administrativa.

---

## Estructura del proyecto

```text
sistema_admision_catolicaschool/
├── assets/
│   ├── css/
│   │   ├── admision.css                 # Estilos del formulario público PPFF
│   │   └── panel.css                    # Estilos modernos y responsive del panel interno
│   ├── js/
│   │   ├── admision.js                  # Validaciones, progreso y modal de carga PPFF
│   │   └── panel_loader.js              # Loader global, toasts y menú móvil
│   └── logo/
│       ├── CENTRIA.png
│       ├── ICON.png
│       └── LOGO HORIZONTAL AZUL.png
├── config/
│   ├── app.php                          # Constantes, brochure, límites de carga y clave AES
│   ├── database.php                     # Conexión PDO MySQL (UTF-8, puerto 3307)
│   ├── drive.php                        # Configuración del puente Google Apps Script -> Drive
│   └── mail.php                         # Configuración SMTP para recordatorios
├── database/
│   └── schema.sql                       # Esquema completo e inicialización de usuarios
├── includes/
│   ├── auth.php                         # Sesiones, roles, CSRF, estados automáticos y disponibilidad
│   ├── drive_client.php                 # Cliente cURL para subir archivos/PDF directo a Drive
│   ├── mailer.php                       # Envío de recordatorios de citas próximas por correo
│   ├── navbar.php                       # Sidebar responsive compartido
│   └── pdf_generator.php                # Generador PDF en memoria (Centria y Cobranzas)
├── scripts/
│   └── google_apps_script_drive.gs      # Código para desplegar en script.google.com
├── uploads/                             # Respaldo local (protegido con .htaccess)
│   ├── comprobantes/.htaccess
│   └── documentos/.htaccess
├── index.php                            # Formulario público para PPFF (?ref=CODIGO)
├── procesar_postulacion.php             # Validación y subida del expediente del PPFF
├── login.php / logout.php               # Acceso y cierre de sesión interno
├── panel.php                            # Panel de Asesoras, Jefa y Super Admin + Agenda
├── postulacion_detalle.php              # Ficha completa, documentos e informes PDF
├── editar_postulacion.php               # Corrección de datos del postulante / PPFF
├── centria_panel.php                    # Gestión y asignación de psicólogos (Nicole Ismodes)
├── centria_agenda.php                   # Calendario semanal estilo Google Calendar (30 min)
├── centria_ficha.php                    # Ficha psicológica con previsualización y PDF a Drive
├── descargar_centria_pdf.php            # Descarga segura del informe PDF de Centria
├── cobranzas_panel.php                  # Bandeja de evaluación financiera
├── cobranzas_ficha.php                  # Ficha financiera con previsualización y PDF a Drive
├── descargar_cobranzas_pdf.php          # Descarga segura del informe PDF de Cobranzas
├── usuarios.php                         # Gestión de cuentas, contraseñas y enlaces (Super Admin)
├── api_centria_disponibilidad.php       # API JSON de huecos disponibles de Centria
├── ver_archivo.php                      # Visor/redirección segura de archivos
└── enviar_recordatorios.php             # Script CLI para envío programado de recordatorios
```

---

## Accesos principales (XAMPP)

- **Formulario público PPFF:** `http://localhost/sistema_admision_catolicaschool/`
- **Formulario con asesora:** `http://localhost/sistema_admision_catolicaschool/?ref=MLOPEZ`
- **Acceso interno:** `http://localhost/sistema_admision_catolicaschool/login.php`

### Roles del sistema
| Rol | Acceso y permisos |
| :--- | :--- |
| `super_admin` | Acceso total, gestión de usuarios/contraseñas y edición de cualquier ficha. |
| `jefa` | Solo lectura: revisa y verifica todas las postulaciones, documentos y disponibilidad general de Centria. |
| `asesora` | Ve únicamente sus postulantes, agenda entrevistas/evaluaciones y ve informes PDF emitidos. |
| `centria` *(Nicole Ismodes)* | Gestiona el calendario de Centria, asigna psicólogos disponibles y llena solo las fichas que se asignó. |
| `psicologo_centria` | Solo lectura en su calendario; llena fichas únicamente de los postulantes asignados por la gestora. |
| `cobranzas` | Evalúa documentos financieros y emite informes PDF en Drive (bloqueado tras emitir salvo Admin). |
