<?php
require_once __DIR__ . '/config/app.php';

// Capturar código de referido opcional (?ref=MLOPEZ) cuando una asesora comparte el link
$refCode = '';
if (!empty($_GET['ref'])) {
    $refCode = preg_replace('/[^A-Za-z0-9_-]/', '', trim($_GET['ref']));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Formulario de Postulación | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admision.css?v=3">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        .flatpickr-calendar {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
            padding: 6px;
        }
        .flatpickr-months {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            border-radius: 8px 8px 0 0;
            padding: 4px 2px;
            margin-bottom: 4px;
        }
        .flatpickr-months .flatpickr-month,
        .flatpickr-current-month .flatpickr-monthDropdown-months,
        .flatpickr-current-month input.cur-year {
            color: #0f172a;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .flatpickr-current-month {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding-top: 2px;
        }
        .flatpickr-year-select {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #ffffff;
            color: #0f172a;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            padding: 2px 6px;
            cursor: pointer;
        }
        .flatpickr-months .flatpickr-prev-month,
        .flatpickr-months .flatpickr-next-month {
            color: #475569;
            fill: #475569;
        }
        .flatpickr-months .flatpickr-prev-month:hover svg,
        .flatpickr-months .flatpickr-next-month:hover svg {
            fill: #1155f0;
        }
        span.flatpickr-weekday {
            color: #64748b;
            font-weight: 600;
            font-size: 0.75rem;
        }
        .flatpickr-day {
            border-radius: 8px;
            font-weight: 500;
            color: #1e293b;
        }
        .flatpickr-day:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
        }
        .flatpickr-day.selected,
        .flatpickr-day.selected:hover {
            background: #1155f0;
            border-color: #1155f0;
            color: #ffffff;
        }
        .flatpickr-day.today {
            border-color: #94a3b8;
        }
        .date-picker-input {
            background: #ffffff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='17' height='17' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='4' width='18' height='18' rx='2' ry='2'%3E%3C/rect%3E%3Cline x1='16' y1='2' x2='16' y2='6'%3E%3C/line%3E%3Cline x1='8' y1='2' x2='8' y2='6'%3E%3C/line%3E%3Cline x1='3' y1='10' x2='21' y2='10'%3E%3C/line%3E%3C/svg%3E") no-repeat right 12px center;
            padding-right: 38px;
        }
    </style>
</head>
<body>
    <div class="brand-ribbon"></div>

    <header class="site-header">
        <div class="header-inner">
            <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="brand-logo">
            <div class="header-badge">
                <span class="dot"></span>
                Proceso de Admisión
            </div>
        </div>
    </header>

    <main class="main-container">
        <div id="formContainer">
            <section class="hero-card">
                <div class="hero-top">
                    <div>
                        <h1>Registro de Postulación - Familias</h1>
                        <p>
                            Bienvenidos a <strong>Católica School</strong>. Complete los datos del postulante y del padre,
                            madre o apoderado para iniciar su proceso de admisión. Una asesora se pondrá en contacto
                            con ustedes a la brevedad.
                        </p>
                    </div>
                    <button type="button" class="btn-demo-fill" id="demoFillBtn" title="Autocompletar campos con información de prueba">
                        Llenar datos de prueba
                    </button>
                </div>

                <?php if ($refCode !== ''): ?>
                    <div class="ref-pill">
                        Enlace compartido por asesoría de admisión: <strong><?= htmlspecialchars($refCode) ?></strong>
                    </div>
                <?php endif; ?>
            </section>

            <div id="formAlert" class="alert-banner" role="alert"></div>

            <form id="admisionForm" enctype="multipart/form-data" novalidate>
                <input type="hidden" name="codigo_referido" value="<?= htmlspecialchars($refCode) ?>">

                <!-- SECCIÓN 1: DATOS DE FILIACIÓN -->
                <section class="form-card">
                    <div class="section-header">
                        <span class="section-number">1</span>
                        <div>
                            <h2>Datos de Filiación</h2>
                            <p>Complete la información del postulante, padres/apoderado y datos familiares. Los campos con <span class="req">*</span> son obligatorios.</p>
                        </div>
                    </div>

                    <!-- a) Datos del postulante -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Datos del postulante</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="postulante_nombres">Nombres del postulante <span class="req">*</span></label>
                                <input type="text" id="postulante_nombres" name="postulante_nombres" class="form-control" placeholder="Ej. Mateo Sebastián" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_apellidos">Apellidos del postulante <span class="req">*</span></label>
                                <input type="text" id="postulante_apellidos" name="postulante_apellidos" class="form-control" placeholder="Ej. Ramírez Mendoza" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_tipo_doc">Tipo de documento <span class="req">*</span></label>
                                <select id="postulante_tipo_doc" name="postulante_tipo_doc" class="form-control" data-required="true">
                                    <option value="DNI" selected>DNI</option>
                                    <option value="CE">Carné de Extranjería</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_num_doc">DNI / Documento del postulante <span class="req">*</span></label>
                                <input type="text" id="postulante_num_doc" name="postulante_num_doc" class="form-control" placeholder="8 dígitos (Ej. 78451236)" maxlength="8" inputmode="numeric" data-doc-type="postulante_tipo_doc" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_genero">Género <span class="req">*</span></label>
                                <select id="postulante_genero" name="postulante_genero" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="M">Masculino</option>
                                    <option value="F">Femenino</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_fecha_nac">Fecha de nacimiento <span class="req">*</span></label>
                                <input type="text" id="postulante_fecha_nac" name="postulante_fecha_nac" class="form-control date-picker-input" placeholder="dd/mm/aaaa" autocomplete="off" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="postulante_edad">Edad <span class="req">*</span></label>
                                <input type="text" id="postulante_edad" name="postulante_edad" class="form-control" placeholder="Ej. 7 años" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="anio_lectivo">Año lectivo <span class="req">*</span></label>
                                <select id="anio_lectivo" name="anio_lectivo" class="form-control" data-required="true">
                                    <option value="2026">2026</option>
                                    <option value="2027" selected>2027</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="nivel_postulacion">Vacante a postular — Nivel <span class="req">*</span></label>
                                <select id="nivel_postulacion" name="nivel_postulacion" class="form-control" data-required="true">
                                    <option value="">Seleccione nivel...</option>
                                    <option value="Inicial">Inicial</option>
                                    <option value="Primaria">Primaria</option>
                                    <option value="Secundaria">Secundaria</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="grado_postulacion">Vacante a postular — Grado <span class="req">*</span></label>
                                <select id="grado_postulacion" name="grado_postulacion" class="form-control" disabled data-required="true">
                                    <option value="">Primero seleccione un nivel...</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group full-width">
                                <label for="postulante_direccion">Dirección Actual <span class="req">*</span></label>
                                <input type="text" id="postulante_direccion" name="postulante_direccion" class="form-control" placeholder="Ej. Av. Benavides 1234, Dpto. 301" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="proviene_otro_colegio">¿Proviene de otro colegio o nido? <span class="req">*</span></label>
                                <select id="proviene_otro_colegio" name="proviene_otro_colegio" class="form-control" data-required="true">
                                    <option value="Si" selected>Sí, proviene de otra institución</option>
                                    <option value="No">No, sin escolaridad previa</option>
                                </select>
                            </div>

                            <div class="form-group" id="colegioProcedenciaGroup">
                                <label for="colegio_procedencia">I.E. de Procedencia <span class="req">*</span></label>
                                <input type="text" id="colegio_procedencia" name="colegio_procedencia" class="form-control" placeholder="Nombre de la institución de procedencia" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="ppff_distrito">Distrito <span class="req">*</span></label>
                                <input type="text" id="ppff_distrito" name="ppff_distrito" class="form-control" placeholder="Ej. Santiago de Surco" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group">
                                <label for="tiene_hermanos">¿Tiene hermanos?</label>
                                <select id="tiene_hermanos" name="tiene_hermanos" class="form-control">
                                    <option value="No" selected>No</option>
                                    <option value="Si">Sí</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupoLugarHermanos" style="display:none;">
                                <label for="lugar_hermanos">Lugar que ocupa en caso de tener hermanos</label>
                                <input type="text" id="lugar_hermanos" name="lugar_hermanos" class="form-control" placeholder="Ej. 1.° de 2 hijos">
                            </div>
                        </div>
                    </div>

                    <!-- b) Datos del padre -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Datos del padre</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="padre_nombres">Nombres del padre <span class="req">*</span></label>
                                <input type="text" id="padre_nombres" name="padre_nombres" class="form-control" placeholder="Ej. Juan Carlos" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_apellidos">Apellidos del padre <span class="req">*</span></label>
                                <input type="text" id="padre_apellidos" name="padre_apellidos" class="form-control" placeholder="Ej. Ramírez Torres" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_tipo_doc">Tipo de documento</label>
                                <select id="padre_tipo_doc" name="padre_tipo_doc" class="form-control">
                                    <option value="DNI" selected>DNI</option>
                                    <option value="CE">Carné de Extranjería</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="padre_num_doc">DNI (opcional)</label>
                                <input type="text" id="padre_num_doc" name="padre_num_doc" class="form-control" placeholder="8 dígitos (Ej. 40123456)" maxlength="8" inputmode="numeric" data-doc-type="padre_tipo_doc">
                            </div>
                            <div class="form-group">
                                <label for="padre_edad">Edad <span class="req">*</span></label>
                                <input type="text" id="padre_edad" name="padre_edad" class="form-control" placeholder="Ej. 38" maxlength="2" inputmode="numeric" data-filter="digits" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_estado_civil">Estado Civil <span class="req">*</span></label>
                                <select id="padre_estado_civil" name="padre_estado_civil" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="Casado">Casado(a)</option>
                                    <option value="Conviviente">Conviviente</option>
                                    <option value="Soltero">Soltero(a)</option>
                                    <option value="Divorciado">Divorciado(a)</option>
                                    <option value="Viudo">Viudo(a)</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_celular">Celular <span class="req">*</span></label>
                                <input type="tel" id="padre_celular" name="padre_celular" class="form-control" placeholder="9 dígitos (Ej. 987111222)" maxlength="9" inputmode="numeric" data-filter="phone" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_grado_instruccion">Grado de instrucción <span class="req">*</span></label>
                                <input type="text" id="padre_grado_instruccion" name="padre_grado_instruccion" class="form-control" placeholder="Ej. Superior completo" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_ocupacion">Ocupación <span class="req">*</span></label>
                                <input type="text" id="padre_ocupacion" name="padre_ocupacion" class="form-control" placeholder="Ej. Ingeniero / Administrador" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="padre_email">Correo electrónico del padre <span class="req">*</span></label>
                                <input type="email" id="padre_email" name="padre_email" class="form-control" placeholder="Ej. padre@ejemplo.com" data-required="true">
                                <span class="field-error">Ingrese un correo electrónico válido.</span>
                            </div>
                        </div>
                    </div>

                    <!-- c) Datos de la madre -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Datos de la madre</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="madre_nombres">Nombres de la madre <span class="req">*</span></label>
                                <input type="text" id="madre_nombres" name="madre_nombres" class="form-control" placeholder="Ej. Carla Patricia" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_apellidos">Apellidos de la madre <span class="req">*</span></label>
                                <input type="text" id="madre_apellidos" name="madre_apellidos" class="form-control" placeholder="Ej. Mendoza Quispe" data-filter="letters" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_tipo_doc">Tipo de documento <span class="req">*</span></label>
                                <select id="madre_tipo_doc" name="madre_tipo_doc" class="form-control" data-required="true">
                                    <option value="DNI" selected>DNI</option>
                                    <option value="CE">Carné de Extranjería</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="madre_num_doc">DNI <span class="req">*</span></label>
                                <input type="text" id="madre_num_doc" name="madre_num_doc" class="form-control" placeholder="8 dígitos (Ej. 44128975)" maxlength="8" inputmode="numeric" data-doc-type="madre_tipo_doc" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_edad">Edad <span class="req">*</span></label>
                                <input type="text" id="madre_edad" name="madre_edad" class="form-control" placeholder="Ej. 35" maxlength="2" inputmode="numeric" data-filter="digits" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_estado_civil">Estado civil <span class="req">*</span></label>
                                <select id="madre_estado_civil" name="madre_estado_civil" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="Casado">Casado(a)</option>
                                    <option value="Conviviente">Conviviente</option>
                                    <option value="Soltero">Soltero(a)</option>
                                    <option value="Divorciado">Divorciado(a)</option>
                                    <option value="Viudo">Viudo(a)</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_celular">Celular <span class="req">*</span></label>
                                <input type="tel" id="madre_celular" name="madre_celular" class="form-control" placeholder="9 dígitos (Ej. 987654321)" maxlength="9" inputmode="numeric" data-filter="phone" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_grado_instruccion">Grado de Instrucción <span class="req">*</span></label>
                                <input type="text" id="madre_grado_instruccion" name="madre_grado_instruccion" class="form-control" placeholder="Ej. Superior completo" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_ocupacion">Ocupación <span class="req">*</span></label>
                                <input type="text" id="madre_ocupacion" name="madre_ocupacion" class="form-control" placeholder="Ej. Contadora" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="madre_email">Correo electrónico de la madre <span class="req">*</span></label>
                                <input type="email" id="madre_email" name="madre_email" class="form-control" placeholder="Ej. madre@ejemplo.com" data-required="true">
                                <span class="field-error">Ingrese un correo electrónico válido.</span>
                            </div>
                        </div>
                    </div>

                    <!-- Apoderado Legal Principal -->
                    <div class="form-grid" style="margin-bottom:14px;">
                        <div class="form-group">
                            <label for="tiene_otro_apoderado">¿Cuenta con otro apoderado legal distinto a padre/madre? <span class="req">*</span></label>
                            <select id="tiene_otro_apoderado" name="tiene_otro_apoderado" class="form-control" data-required="true">
                                <option value="No" selected>No, el apoderado es el Padre o la Madre</option>
                                <option value="Si">Sí, tiene otro apoderado legal</option>
                            </select>
                        </div>

                        <div class="form-group" id="grupoApoderadoPrincipal">
                            <label for="apoderado_principal">¿Quién será el Apoderado Legal Principal? <span class="req">*</span></label>
                            <select id="apoderado_principal" name="apoderado_principal" class="form-control" data-required="true">
                                <option value="">Seleccione...</option>
                                <option value="Madre">La Madre</option>
                                <option value="Padre">El Padre</option>
                            </select>
                            <span class="field-error">Seleccione quién actuará como apoderado legal.</span>
                        </div>
                    </div>

                    <div id="bloqueOtroApoderado" style="display:none;background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#1e3a8a;">Datos del Otro Apoderado Legal</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="otro_apoderado_parentesco">Vínculo / Parentesco <span class="req">*</span></label>
                                <input type="text" id="otro_apoderado_parentesco" name="otro_apoderado_parentesco" class="form-control" placeholder="Ej. Tío, Abuela, Tutor legal">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="otro_apoderado_nombres">Nombres completos <span class="req">*</span></label>
                                <input type="text" id="otro_apoderado_nombres" name="otro_apoderado_nombres" class="form-control" placeholder="Ej. Luis Alberto" data-filter="letters">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="otro_apoderado_apellidos">Apellidos completos <span class="req">*</span></label>
                                <input type="text" id="otro_apoderado_apellidos" name="otro_apoderado_apellidos" class="form-control" placeholder="Ej. Quispe Vargas" data-filter="letters">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="otro_apoderado_tipo_doc">Tipo de documento <span class="req">*</span></label>
                                <select id="otro_apoderado_tipo_doc" name="otro_apoderado_tipo_doc" class="form-control">
                                    <option value="DNI" selected>DNI</option>
                                    <option value="CE">Carné de Extranjería</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="otro_apoderado_num_doc">Número de documento <span class="req">*</span></label>
                                <input type="text" id="otro_apoderado_num_doc" name="otro_apoderado_num_doc" class="form-control" placeholder="8 dígitos (Ej. 41234567)" maxlength="8" inputmode="numeric" data-doc-type="otro_apoderado_tipo_doc">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="otro_apoderado_celular">Celular / WhatsApp <span class="req">*</span></label>
                                <input type="tel" id="otro_apoderado_celular" name="otro_apoderado_celular" class="form-control" placeholder="9 dígitos (Ej. 987000111)" maxlength="9" inputmode="numeric" data-filter="phone">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group full-width">
                                <label for="otro_apoderado_email">Correo electrónico del apoderado <span class="req">*</span></label>
                                <input type="email" id="otro_apoderado_email" name="otro_apoderado_email" class="form-control" placeholder="Ej. apoderado@ejemplo.com">
                                <span class="field-error">Ingrese un correo electrónico válido.</span>
                            </div>
                        </div>
                    </div>

                    <!-- d) Datos familiares -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Datos familiares</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="tipo_vivienda">Tipo de vivienda <span class="req">*</span></label>
                                <select id="tipo_vivienda" name="tipo_vivienda" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="Casa">Casa</option>
                                    <option value="Departamento">Departamento</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="tipo_propiedad">Tipo de propiedad <span class="req">*</span></label>
                                <select id="tipo_propiedad" name="tipo_propiedad" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="Propia">Propia</option>
                                    <option value="Alquilada">Alquilada</option>
                                    <option value="Familiar">Familiar</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="num_miembros_hogar">Número de personas o miembros del hogar <span class="req">*</span></label>
                                <input type="text" id="num_miembros_hogar" name="num_miembros_hogar" class="form-control" placeholder="Ej. 4" maxlength="2" inputmode="numeric" data-filter="digits" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="problemas_salud_familiar">Problemas de salud familiar <span class="req">*</span></label>
                                <input type="text" id="problemas_salud_familiar" name="problemas_salud_familiar" class="form-control" placeholder="Ej. Ninguno / Indicar brevemente" data-required="true">
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>
                            <div class="form-group">
                                <label for="situacion_laboral">Situación laboral / Sustento económico principal <span class="req">*</span></label>
                                <select id="situacion_laboral" name="situacion_laboral" class="form-control" data-required="true">
                                    <option value="Planilla" selected>En planilla (Dependiente - Boletas de pago)</option>
                                    <option value="RXH">Independiente (Recibos por Honorarios - RXH)</option>
                                    <option value="Ambos">Ambos (Planilla y Recibos por Honorarios)</option>
                                    <option value="Otro">Otro sustento económico (Negocio propio, rentas, etc.)</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="medio_contacto">¿Cómo se enteró de Católica School?</label>
                                <select id="medio_contacto" name="medio_contacto" class="form-control">
                                    <option value="">Seleccione una opción...</option>
                                    <option value="Redes sociales (Facebook / Instagram)">Redes sociales (Facebook / Instagram)</option>
                                    <option value="Recomendación de otra familia">Recomendación de otra familia</option>
                                    <option value="Página web / Google">Página web / Google</option>
                                    <option value="Feria educativa / Volante">Feria educativa / Volante</option>
                                    <option value="Otro">Otro</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- SECCIÓN 2: INFORMACIÓN PSICOLÓGICA - NEURO -->
                <section class="form-card">
                    <div class="section-header">
                        <span class="section-number">2</span>
                        <div>
                            <h2>Información Psicológica – Neuro</h2>
                            <p>Responda con total veracidad; las preguntas complementarias se habilitarán según sus respuestas</p>
                        </div>
                    </div>

                    <!-- a) Evaluación previa -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Evaluación previa</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="eval_psicologo_previa">¿Ha sido evaluado por un psicólogo(a)? <span class="req">*</span></label>
                                <select id="eval_psicologo_previa" name="eval_psicologo_previa" class="form-control" data-required="true">
                                    <option value="">Seleccione...</option>
                                    <option value="No">No</option>
                                    <option value="Si">Sí</option>
                                </select>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group" id="grupoEvalPsicologoObs" style="display:none;">
                                <label for="eval_psicologo_obs">Observaciones del psicólogo (evaluación previa)</label>
                                <textarea id="eval_psicologo_obs" name="eval_psicologo_obs" class="form-control" rows="2" placeholder="Indique los hallazgos u observaciones recibidas..."></textarea>
                            </div>

                            <div class="form-group" id="grupoDxClinico" style="display:none;">
                                <label for="dx_clinico_neuro">¿Fue emitido un DX clínico o Neuro?</label>
                                <select id="dx_clinico_neuro" name="dx_clinico_neuro" class="form-control">
                                    <option value="">Seleccione...</option>
                                    <option value="No">No</option>
                                    <option value="Si">Sí</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupoDxObs" style="display:none;">
                                <label for="dx_clinico_obs">Observaciones del psicólogo (DX clínico o Neuro)</label>
                                <textarea id="dx_clinico_obs" name="dx_clinico_obs" class="form-control" rows="2" placeholder="Detalle el diagnóstico u observaciones clínicas..."></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- b) Información Terapéutica -->
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:16px;">
                        <h3 style="margin:0 0 12px;font-size:0.98rem;color:#0f172a;">Información Terapéutica</h3>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="lleva_terapias">¿Actualmente el postulante lleva terapias?</label>
                                <select id="lleva_terapias" name="lleva_terapias" class="form-control">
                                    <option value="No" selected>No</option>
                                    <option value="Si">Sí</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupoTerapiaDonde" style="display:none;">
                                <label for="terapia_donde">¿Dónde lleva sus terapias?</label>
                                <select id="terapia_donde" name="terapia_donde" class="form-control">
                                    <option value="">Seleccione...</option>
                                    <option value="Atención en centro">Atención en centro</option>
                                    <option value="Atención particular">Atención particular</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupoTerapiaCentro" style="display:none;">
                                <label for="terapia_centro">Especifique el centro</label>
                                <input type="text" id="terapia_centro" name="terapia_centro" class="form-control" placeholder="Nombre del centro terapéutico">
                            </div>

                            <div class="form-group full-width" id="grupoTerapiaTipos" style="display:none;">
                                <label>¿Qué tipo de terapia lleva? (seleccione todas las que correspondan)</label>
                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:8px;margin-top:6px;">
                                    <?php
                                    $tiposTerapia = [
                                        'Terapia ocupacional', 'Terapia conductual', 'Terapia de lenguaje',
                                        'Terapia psicológica', 'Terapia de habilidades sociales',
                                        'Terapia de atención y concentración', 'Terapia de aprendizaje',
                                        'Terapia emocional', 'Otros'
                                    ];
                                    foreach ($tiposTerapia as $tt):
                                    ?>
                                        <label style="display:flex;align-items:center;gap:8px;font-weight:500;font-size:0.86rem;background:#fff;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;cursor:pointer;">
                                            <input type="checkbox" name="terapia_tipos[]" value="<?= htmlspecialchars($tt) ?>">
                                            <span><?= htmlspecialchars($tt) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <input type="text" id="terapia_otros" name="terapia_otros" class="form-control" style="margin-top:8px;" placeholder="Si marcó Otros, especifique cuál...">
                            </div>

                            <div class="form-group">
                                <label for="lleva_extracurriculares">¿Lleva actividades extracurriculares?</label>
                                <select id="lleva_extracurriculares" name="lleva_extracurriculares" class="form-control">
                                    <option value="No" selected>No</option>
                                    <option value="Si">Sí</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupoExtracurriculares" style="display:none;">
                                <label for="actividades_extracurriculares">¿Cuáles son?</label>
                                <input type="text" id="actividades_extracurriculares" name="actividades_extracurriculares" class="form-control" placeholder="Ej. Natación, fútbol, música, robótica...">
                            </div>

                            <div class="form-group full-width">
                                <label for="motivo_cambio_escuela">¿Cuál es el principal motivo para el cambio de escuela? <span class="req">*</span></label>
                                <textarea id="motivo_cambio_escuela" name="motivo_cambio_escuela" class="form-control" rows="2" placeholder="Explique el principal motivo..." data-required="true"></textarea>
                                <span class="field-error">Este campo es obligatorio.</span>
                            </div>

                            <div class="form-group full-width">
                                <label for="observaciones">Observaciones adicionales (opcional)</label>
                                <textarea id="observaciones" name="observaciones" class="form-control" rows="2" placeholder="Comentario adicional que desee compartir..."></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- vii) Declaración Jurada -->
                    <div class="brochure-card" id="declaracionJuradaCard" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:14px;">
                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:0.86rem;line-height:1.5;color:#1e3a8a;margin:0;">
                            <input type="checkbox" id="acepto_declaracion_jurada" name="acepto_declaracion_jurada" value="1" style="margin-top:4px;">
                            <span>
                                <strong>Declaración Jurada <span class="req">*</span>:</strong>
                                Al completar el presente formulario, usted declara bajo juramento que toda la información consignada en el presente formulario es veraz, completa y corresponde a la realidad. Asimismo, asume plena responsabilidad legal por la exactitud de los datos proporcionados y se compromete a comunicar oportunamente cualquier modificación o actualización que corresponda.
                            </span>
                        </label>
                        <span class="field-error">Debe aceptar la Declaración Jurada para enviar la postulación.</span>
                    </div>
                </section>

                <!-- SECCIÓN 4: DOCUMENTOS DEL EXPEDIENTE DE ADMISIÓN -->
                <section class="form-card">
                    <div class="section-header">
                        <span class="section-number">3</span>
                        <div>
                            <h2>Documentos del Expediente de Admisión</h2>
                            <p>Adjunte todos los documentos requeridos según corresponda (PDF, JPG o PNG, máx. 5 MB por archivo)</p>
                        </div>
                    </div>

                    <!-- Grupo A: Documentos generales siempre obligatorios -->
                    <div class="doc-group-title">Documentos de Identidad e Historial Crediticio</div>
                    <div class="doc-grid">
                        <div class="doc-item" data-doc-wrapper="doc_dni_ppff">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Copia del DNI de los padres de familia o apoderados <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Puede subir 1 PDF con ambos DNI o hasta 2 imágenes (padre y madre/apoderado).</div>
                            <input type="file" id="doc_dni_ppff" name="doc_dni_ppff[]" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" multiple data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_dni_ppff"></div>
                            <span class="field-error">Debe adjuntar la copia del DNI de los padres o apoderados.</span>
                        </div>

                        <div class="doc-item" data-doc-wrapper="doc_dni_postulante">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Copia del DNI del postulante <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Documento legible por ambas caras en PDF o imagen.</div>
                            <input type="file" id="doc_dni_postulante" name="doc_dni_postulante" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_dni_postulante"></div>
                            <span class="field-error">Debe adjuntar la copia del DNI del postulante.</span>
                        </div>

                        <div class="doc-item" data-doc-wrapper="doc_historial_crediticio">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Reporte de historial crediticio <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Reporte actualizado (Sentinel, Infocorp, Equifax o SBS).</div>
                            <input type="file" id="doc_historial_crediticio" name="doc_historial_crediticio" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_historial_crediticio"></div>
                            <span class="field-error">Debe adjuntar el reporte de historial crediticio.</span>
                        </div>
                    </div>

                    <!-- Grupo B: Documentos del colegio de procedencia (según corresponda) -->
                    <div class="doc-group-title">Documentos del Colegio de Procedencia</div>
                    <div id="colegioDocsNote" class="doc-info-note is-hidden">
                        No aplica porque indicó que es primera matrícula sin colegio de procedencia previo.
                    </div>
                    <div class="doc-grid" id="colegioDocsGrid">
                        <div class="doc-item" data-doc-wrapper="doc_libreta_notas">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Libreta de notas <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Última libreta o boleta de calificaciones del colegio de procedencia.</div>
                            <input type="file" id="doc_libreta_notas" name="doc_libreta_notas" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_libreta_notas"></div>
                            <span class="field-error">Debe adjuntar la libreta de notas.</span>
                        </div>

                        <div class="doc-item" data-doc-wrapper="doc_informe_conducta">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Informe de conducta <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Constancia o informe de comportamiento emitido por la institución previa.</div>
                            <input type="file" id="doc_informe_conducta" name="doc_informe_conducta" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_informe_conducta"></div>
                            <span class="field-error">Debe adjuntar el informe de conducta.</span>
                        </div>

                        <div class="doc-item" data-doc-wrapper="doc_constancia_siagie">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Constancia de matrícula SIAGIE <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Ficha o constancia oficial de matrícula emitida por el SIAGIE.</div>
                            <input type="file" id="doc_constancia_siagie" name="doc_constancia_siagie" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_constancia_siagie"></div>
                            <span class="field-error">Debe adjuntar la constancia de matrícula SIAGIE.</span>
                        </div>

                        <div class="doc-item" data-doc-wrapper="doc_no_adeudo">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Carta o constancia de no adeudo del colegio de procedencia <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Documento que acredite no mantener deudas en la institución anterior.</div>
                            <input type="file" id="doc_no_adeudo" name="doc_no_adeudo" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_no_adeudo"></div>
                            <span class="field-error">Debe adjuntar la carta o constancia de no adeudo.</span>
                        </div>
                    </div>

                    <!-- Grupo C: Sustento económico (según situación laboral) -->
                    <div class="doc-group-title">Sustento Económico (según situación laboral)</div>
                    <div class="doc-grid">
                        <div class="doc-item" id="itemBoletasPago" data-doc-wrapper="doc_boletas_pago">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Las últimas tres boletas de pago (Planilla) <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Adjunte hasta 3 archivos o un solo PDF consolidado con las 3 últimas boletas.</div>
                            <input type="file" id="doc_boletas_pago" name="doc_boletas_pago[]" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" multiple data-doc-required="true">
                            <div class="doc-selected-list" id="list_doc_boletas_pago"></div>
                            <span class="field-error">Debe adjuntar las últimas tres boletas de pago.</span>
                        </div>

                        <div class="doc-item is-hidden" id="itemRxh" data-doc-wrapper="doc_rxh">
                            <div class="doc-item-header">
                                <span class="doc-item-title">Recibos por honorarios (RXH) <span class="req">*</span></span>
                                <span class="doc-badge required">Obligatorio</span>
                            </div>
                            <div class="doc-item-hint">Adjunte sus últimos recibos por honorarios (puede seleccionar varios archivos).</div>
                            <input type="file" id="doc_rxh" name="doc_rxh[]" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" multiple data-doc-required="false">
                            <div class="doc-selected-list" id="list_doc_rxh"></div>
                            <span class="field-error">Debe adjuntar sus recibos por honorarios (RXH).</span>
                        </div>

                        <div class="doc-item" id="itemSustentoEconomico" data-doc-wrapper="doc_sustento_economico">
                            <div class="doc-item-header">
                                <span class="doc-item-title" id="titleSustentoEconomico">Documentación que argumente el sustento económico</span>
                                <span class="doc-badge optional" id="badgeSustentoEconomico">Opcional</span>
                            </div>
                            <div class="doc-item-hint">Ej. PDT, declaración anual SUNAT, estados de cuenta, ficha RUC u otro respaldo.</div>
                            <input type="file" id="doc_sustento_economico" name="doc_sustento_economico[]" class="doc-file-input" accept=".jpg,.jpeg,.png,.pdf" multiple data-doc-required="false">
                            <div class="doc-selected-list" id="list_doc_sustento_economico"></div>
                            <span class="field-error">Debe adjuntar documentación que argumente el sustento económico.</span>
                        </div>
                    </div>
                </section>

                <!-- SECCIÓN 5: CAMPOS OBLIGATORIOS (BROCHURE Y COMPROBANTE DE PAGO) -->
                <section class="form-card">
                    <div class="section-header">
                        <span class="section-number">4</span>
                        <div>
                            <h2>Brochure de Admisión y Comprobante de Pago</h2>
                            <p>Requisitos indispensables para validar y registrar su postulación</p>
                        </div>
                    </div>

                    <!-- Campo obligatorio 1: Check de lectura del Brochure -->
                    <div class="brochure-check-card" id="brochureCheckCard">
                        <label class="checkbox-row">
                            <input type="checkbox" id="acepto_brochure" name="acepto_brochure" value="1" required>
                            <span class="checkbox-text">
                                He leído el Brochure del Proceso de Admisión de Católica School y estoy de acuerdo con los términos, requisitos y condiciones establecidos. <span class="req">*</span>
                            </span>
                        </label>
                        <a href="<?= htmlspecialchars(BROCHURE_URL) ?>" target="_blank" rel="noopener noreferrer" class="brochure-link-btn" style="text-decoration:none;">
                            Ver Brochure del Proceso de Admisión
                        </a>
                        <div class="field-error" style="margin-left: 32px; margin-top: 8px;">
                            Debe confirmar que ha leído y está de acuerdo con el Brochure de Admisión.
                        </div>
                    </div>

                    <!-- Información oficial de pago -->
                    <div class="payment-info-box">
                        <div class="payment-info-title">
                            <strong>Datos para el pago del Derecho de Postulación</strong>
                            <span class="payment-amount-tag">Derecho de Postulación: S/ 100.00</span>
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
                                Titular: NEGOCIOS E INVERSIONES BEGA S.A.C.<br>
                                Concepto: Derecho de Postulación
                            </div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <!-- Campo obligatorio 2: Subida del comprobante de pago -->
                        <div class="form-group full-width">
                            <label for="comprobante_pago">
                                Comprobante de pago por concepto de Derecho de Postulación <span class="req">*</span>
                            </label>
                            <div class="upload-zone" id="uploadZone">
                                <input type="file" id="comprobante_pago" name="comprobante_pago" accept=".jpg,.jpeg,.png,.pdf" required>
                                <div class="upload-icon">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                        <polyline points="17 8 12 3 7 8"/>
                                        <line x1="12" y1="3" x2="12" y2="15"/>
                                    </svg>
                                </div>
                                <div class="upload-title">Haga clic aquí o arrastre su comprobante de pago</div>
                                <div class="upload-subtitle">Formatos permitidos: JPG, PNG o PDF (máximo 5 MB)</div>
                            </div>

                            <div class="file-preview-card" id="filePreviewCard">
                                <div class="file-preview-left">
                                    <div class="file-thumb" id="fileThumb">DOC</div>
                                    <div class="file-meta">
                                        <div class="file-name" id="fileName">archivo.jpg</div>
                                        <div class="file-size" id="fileSize">0 KB</div>
                                    </div>
                                </div>
                                <button type="button" class="btn-remove-file" id="removeFileBtn">Quitar</button>
                            </div>
                            <span class="field-error">Debe adjuntar el comprobante de pago por derecho de postulación.</span>
                        </div>
                    </div>
                </section>

                <div class="submit-area">
                    <div>
                        <div class="docs-progress-pill" id="docsProgressPill">
                            Documentos obligatorios listos: <span id="docsProgressCount">0 de 0</span>
                        </div>
                        <div class="submit-note" style="margin-top: 6px;">
                            Los campos marcados con <span class="req">*</span> son obligatorios.
                        </div>
                    </div>
                    <button type="submit" class="btn-submit" id="submitBtn">
                        Enviar Postulación
                    </button>
                </div>
            </form>
        </div>

        <!-- PANTALLA DE CONFIRMACIÓN -->
        <section class="success-card" id="successCard">
            <div class="success-icon">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </div>
            <h2 style="margin: 0 0 8px;">¡Postulación registrada con éxito!</h2>
            <p style="margin: 0; color: var(--cs-text-muted);">
                Hemos recibido sus datos y el comprobante de pago por derecho de postulación.
                Nuestro equipo de admisión revisará su solicitud y se comunicará pronto con usted.
            </p>

            <div class="tracking-box">
                <div class="tracking-label">Código de seguimiento</div>
                <div class="tracking-code" id="resTrackingCode">CS-2026-0000</div>
            </div>

            <div class="summary-grid">
                <div class="summary-row">
                    <span>Postulante:</span>
                    <strong id="resPostulante">-</strong>
                </div>
                <div class="summary-row">
                    <span>Nivel y Grado:</span>
                    <strong id="resNivelGrado">-</strong>
                </div>
                <div class="summary-row">
                    <span>Padre / Apoderado:</span>
                    <strong id="resPpff">-</strong>
                </div>
                <div class="summary-row">
                    <span>Comprobante adjunto:</span>
                    <strong id="resComprobante">-</strong>
                </div>
            </div>

            <button type="button" class="btn-submit" id="newSubmissionBtn">
                Registrar otra postulación
            </button>
        </section>
    </main>

    <!-- MODAL DE CONFIRMACIÓN ANTES DE ENVIAR -->
    <div class="modal-backdrop" id="confirmSubmitModal" aria-hidden="true">
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
            <div class="modal-header">
                <h3 id="confirmModalTitle">¿Está seguro(a) de enviar su postulación?</h3>
                <button type="button" class="modal-close" data-close-confirm aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <p style="margin-top: 0; color: var(--cs-text-muted);">
                    Por favor verifique que los datos principales y sus documentos adjuntos estén completos antes de confirmar el envío.
                </p>
                <div class="confirm-summary-box">
                    <div class="confirm-summary-row">
                        <span>Postulante:</span>
                        <strong id="confirmPostulante">-</strong>
                    </div>
                    <div class="confirm-summary-row">
                        <span>Nivel y Grado:</span>
                        <strong id="confirmNivelGrado">-</strong>
                    </div>
                    <div class="confirm-summary-row">
                        <span>Padre / Apoderado:</span>
                        <strong id="confirmPpff">-</strong>
                    </div>
                    <div class="confirm-summary-row">
                        <span>Contacto:</span>
                        <strong id="confirmContacto">-</strong>
                    </div>
                    <div class="confirm-summary-row">
                        <span>Documentos adjuntos:</span>
                        <strong id="confirmDocsCount">-</strong>
                    </div>
                    <div class="confirm-summary-row">
                        <span>Comprobante de pago:</span>
                        <strong id="confirmComprobante">-</strong>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary-modal" data-close-confirm>Revisar mis datos</button>
                <button type="button" class="btn-submit" style="padding:10px 20px;font-size:0.9rem;" id="confirmSendBtn">
                    Sí, enviar postulación
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL DE CARGA DURANTE EL ENVÍO -->
    <div class="modal-backdrop" id="uploadingModal" aria-hidden="true">
        <div class="modal-dialog upload-loading-card" role="alertdialog" aria-modal="true" aria-labelledby="uploadingTitle">
            <div class="cs-spinner-wrap">
                <div class="cs-spinner-ring"></div>
            </div>
            <h3 id="uploadingTitle" style="margin:0 0 8px; font-size:1.18rem; font-weight:800;">
                Enviando su postulación...
            </h3>
            <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                Estamos guardando sus datos y subiendo sus documentos al expediente digital de <strong>Católica School</strong>.
            </p>

            <div class="upload-progress-track">
                <div class="upload-progress-fill" id="uploadProgressFill"></div>
            </div>
            <div class="upload-status-text" id="uploadStatusText">
                Preparando sus archivos...
            </div>

            <div class="upload-warning-box">
                <strong>Por favor, no cierre ni actualice esta ventana.</strong><br>
                Este proceso puede tardar unos segundos según el tamaño de sus archivos.
            </div>
        </div>
    </div>

    <footer class="site-footer">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(SCHOOL_NAME) ?> — <?= htmlspecialchars(SCHOOL_SLOGAN) ?>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/es.js"></script>
    <script src="assets/js/admision.js?v=4"></script>
</body>
</html>
