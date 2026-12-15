-- Base de datos para el Sistema de Admisión - Católica School
CREATE DATABASE IF NOT EXISTS `sistema_admision_catolicaschool`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `sistema_admision_catolicaschool`;

-- Tabla de usuarios internos (Super Admin, Jefa de Admisión, Asesoras)
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre_completo` VARCHAR(150) NOT NULL,
  `username` VARCHAR(80) NOT NULL,
  `email` VARCHAR(150) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `password_encrypted` TEXT NULL,
  `rol` ENUM('super_admin', 'jefa', 'asesora', 'centria', 'psicologo_centria', 'cobranzas', 'pedagogico', 'director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria') NOT NULL,
  `codigo_referido` VARCHAR(40) NULL UNIQUE COMMENT 'Código usado en el link compartido al PPFF (?ref=...)',
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_usuarios_username` (`username`),
  UNIQUE KEY `uk_usuarios_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de postulaciones enviadas por PPFF desde el link público
CREATE TABLE IF NOT EXISTS `postulaciones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo_seguimiento` VARCHAR(30) NOT NULL,
  `asesora_id` INT UNSIGNED NULL COMMENT 'Asesora asociada si ingresó con link de referido',
  `codigo_referido_usado` VARCHAR(40) NULL,

  -- Datos del Postulante (Estudiante)
  `postulante_nombres` VARCHAR(120) NOT NULL,
  `postulante_apellidos` VARCHAR(120) NOT NULL,
  `postulante_tipo_doc` ENUM('DNI', 'CE', 'PASAPORTE') NOT NULL DEFAULT 'DNI',
  `postulante_num_doc` VARCHAR(25) NOT NULL,
  `postulante_fecha_nac` DATE NOT NULL,
  `postulante_genero` ENUM('M', 'F') NOT NULL,
  `nivel_postulacion` ENUM('Inicial', 'Primaria', 'Secundaria') NOT NULL,
  `grado_postulacion` VARCHAR(50) NOT NULL,
  `anio_lectivo` YEAR NOT NULL DEFAULT 2027,
  `proviene_otro_colegio` ENUM('Si', 'No') NOT NULL DEFAULT 'Si',
  `colegio_procedencia` VARCHAR(150) NULL,

  -- Datos del Padre, Madre o Apoderado (PPFF)
  `ppff_parentesco` ENUM('Padre', 'Madre', 'Apoderado') NOT NULL,
  `ppff_nombres` VARCHAR(120) NOT NULL,
  `ppff_apellidos` VARCHAR(120) NOT NULL,
  `ppff_tipo_doc` ENUM('DNI', 'CE', 'PASAPORTE') NOT NULL DEFAULT 'DNI',
  `ppff_num_doc` VARCHAR(25) NOT NULL,
  `ppff_celular` VARCHAR(25) NOT NULL,
  `ppff_email` VARCHAR(150) NOT NULL,
  `ppff_distrito` VARCHAR(100) NULL,

  -- Información adicional de prueba
  `medio_contacto` VARCHAR(80) NULL,
  `tiene_hermanos` ENUM('Si', 'No') NOT NULL DEFAULT 'No',
  `situacion_laboral` ENUM('Planilla', 'RXH', 'Ambos', 'Otro') NOT NULL DEFAULT 'Planilla',
  `observaciones` TEXT NULL,

  -- Campos obligatorios de conformidad y pago
  `acepto_brochure` TINYINT(1) NOT NULL DEFAULT 0,
  `brochure_aceptado_at` DATETIME NULL,
  `comprobante_path` VARCHAR(255) NOT NULL,
  `comprobante_nombre_original` VARCHAR(255) NOT NULL,
  `comprobante_mime` VARCHAR(80) NOT NULL,
  `numero_operacion` VARCHAR(60) NULL,

  -- Gestión interna posterior (Asesoras / Jefa)
  `estado` ENUM('pendiente_revision', 'en_proceso', 'observado', 'evaluacion_completa', 'comite_admision', 'aprobado', 'rechazado', 'no_continua') NOT NULL DEFAULT 'pendiente_revision',
  `notas_internas` TEXT NULL,

  -- Agenda de Visita Guiada y Evaluación según grado
  `visita_guiada_fecha` DATE NULL,
  `visita_guiada_hora` TIME NULL,
  `visita_guiada_hora_fin` TIME NULL,
  `visita_guiada_estado` ENUM('pendiente', 'programada', 'realizada', 'reprogramada', 'no_asistio') NOT NULL DEFAULT 'pendiente',
  `visita_guiada_notas` TEXT NULL,

  `entrevista_centria_fecha` DATE NULL,
  `entrevista_centria_hora` TIME NULL,
  `entrevista_centria_hora_fin` TIME NULL,
  `entrevista_centria_estado` ENUM('pendiente', 'programada', 'realizada', 'reprogramada', 'no_asistio') NOT NULL DEFAULT 'pendiente',
  `entrevista_centria_notas` TEXT NULL,
  `centria_psicologo_id` INT UNSIGNED NULL COMMENT 'Psicólogo asignado por Nicole Ismodes (puede ser ella misma)',

  `experiencia_examen_fecha` DATE NULL,
  `experiencia_examen_hora` TIME NULL,
  `experiencia_examen_hora_fin` TIME NULL,
  `experiencia_examen_estado` ENUM('pendiente', 'programada', 'realizada', 'reprogramada', 'no_asistio') NOT NULL DEFAULT 'pendiente',
  `experiencia_examen_notas` TEXT NULL,

  `ip_origen` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_codigo_seguimiento` (`codigo_seguimiento`),
  KEY `idx_postulaciones_estado` (`estado`),
  KEY `idx_postulaciones_asesora` (`asesora_id`),
  CONSTRAINT `fk_postulaciones_asesora` FOREIGN KEY (`asesora_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_postulaciones_psicologo` FOREIGN KEY (`centria_psicologo_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de documentos adjuntos del expediente de postulación
CREATE TABLE IF NOT EXISTS `postulacion_documentos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `tipo_documento` VARCHAR(50) NOT NULL,
  `archivo_path` VARCHAR(255) NOT NULL,
  `nombre_original` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(80) NOT NULL,
  `tamano_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_doc_postulacion` (`postulacion_id`),
  KEY `idx_doc_tipo` (`tipo_documento`),
  CONSTRAINT `fk_doc_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de recordatorios enviados a asesoras
CREATE TABLE IF NOT EXISTS `recordatorios_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `asesora_id` INT UNSIGNED NULL,
  `tipo_cita` ENUM('visita_guiada', 'entrevista_centria', 'experiencia_examen') NOT NULL,
  `fecha_cita` DATE NOT NULL,
  `anticipacion` ENUM('2_dias', '2_horas') NOT NULL DEFAULT '2_dias',
  `email_destino` VARCHAR(150) NOT NULL,
  `estado_envio` ENUM('enviado', 'pendiente_smtp', 'error') NOT NULL DEFAULT 'enviado',
  `detalle` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_recordatorio_unico` (`postulacion_id`, `tipo_cita`, `fecha_cita`, `anticipacion`),
  CONSTRAINT `fk_rec_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evaluaciones psicológicas de Centria y su PDF generado
CREATE TABLE IF NOT EXISTS `centria_evaluaciones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `evaluador_id` INT UNSIGNED NULL,
  `pregunta_dinamica_familiar` TEXT NOT NULL,
  `pregunta_socioemocional` TEXT NOT NULL,
  `pregunta_habitos_autonomia` TEXT NOT NULL,
  `pregunta_expectativas` TEXT NOT NULL,
  `pregunta_observaciones` TEXT NULL,
  `recomendacion_tipo` ENUM('Recomendado', 'Recomendado con observaciones', 'No recomendado') NOT NULL,
  `recomendacion_detalle` TEXT NOT NULL,
  `pdf_drive_url` VARCHAR(500) NULL,
  `pdf_nombre` VARCHAR(255) NULL,
  `generado_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_centria_postulacion` (`postulacion_id`),
  CONSTRAINT `fk_centria_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evaluaciones financieras de Cobranzas y su PDF generado
CREATE TABLE IF NOT EXISTS `cobranzas_evaluaciones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `evaluador_id` INT UNSIGNED NULL,
  `verificacion_comprobante` ENUM('Conforme', 'Observado') NOT NULL DEFAULT 'Conforme',
  `evaluacion_historial_crediticio` TEXT NOT NULL,
  `evaluacion_sustento_ingresos` TEXT NOT NULL,
  `evaluacion_no_adeudo` TEXT NULL,
  `observaciones_financieras` TEXT NULL,
  `recomendacion_tipo` ENUM('Aprobado financieramente', 'Aprobado con observaciones', 'No recomendado') NOT NULL,
  `recomendacion_detalle` TEXT NOT NULL,
  `pdf_drive_url` VARCHAR(500) NULL,
  `pdf_nombre` VARCHAR(255) NULL,
  `generado_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cobranzas_postulacion` (`postulacion_id`),
  CONSTRAINT `fk_cobranzas_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bloqueos manuales de horarios/días en la agenda de Centria (gestionados por Nicole Ismodes)
CREATE TABLE IF NOT EXISTS `centria_bloqueos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `psicologo_id` INT UNSIGNED NULL COMMENT 'NULL = bloqueo general de Centria; con ID = cita interna/bloqueo de ese psicólogo',
  `fecha` DATE NOT NULL,
  `hora` TIME NULL COMMENT 'NULL significa bloqueo de todo el día',
  `hora_fin` TIME NULL,
  `motivo` VARCHAR(255) NULL,
  `creado_por` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bloqueo_fecha` (`fecha`),
  KEY `idx_bloqueo_psi` (`psicologo_id`),
  CONSTRAINT `fk_bloqueo_psicologo` FOREIGN KEY (`psicologo_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bloqueo_usuario` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estado leído/no leído de notificaciones internas por usuario
CREATE TABLE IF NOT EXISTS `notificaciones_leidas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT UNSIGNED NOT NULL,
  `notif_key` VARCHAR(120) NOT NULL,
  `leida_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_notif_user` (`usuario_id`, `notif_key`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evaluaciones pedagógicas (Experiencia en aula y conocimientos) y su PDF generado
CREATE TABLE IF NOT EXISTS `pedagogico_evaluaciones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `evaluador_id` INT UNSIGNED NULL,
  `evaluacion_experiencia_aula` TEXT NOT NULL,
  `examen_1_titulo` VARCHAR(150) NULL,
  `examen_1_resultado` TEXT NULL,
  `examen_2_titulo` VARCHAR(150) NULL,
  `examen_2_resultado` TEXT NULL,
  `evaluacion_conocimientos` TEXT NOT NULL,
  `evaluacion_habilidades_comunicativas` TEXT NOT NULL,
  `observaciones_pedagogicas` TEXT NULL,
  `recomendacion_tipo` ENUM('Recomendado', 'Recomendado con observaciones', 'No recomendado') NOT NULL,
  `recomendacion_detalle` TEXT NOT NULL,
  `pdf_drive_url` VARCHAR(500) NULL,
  `pdf_nombre` VARCHAR(255) NULL,
  `generado_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pedagogico_postulacion` (`postulacion_id`),
  CONSTRAINT `fk_pedagogico_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feriados nacionales liberados manualmente por la gestora de Centria
CREATE TABLE IF NOT EXISTS `centria_feriados_liberados` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fecha` DATE NOT NULL,
  `liberado_por` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_feriado_fecha` (`fecha`),
  CONSTRAINT `fk_feriado_usuario` FOREIGN KEY (`liberado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bloqueos de horarios en Agenda Pedagógica (por nivel o general)
CREATE TABLE IF NOT EXISTS `pedagogico_bloqueos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nivel` ENUM('Todos', 'Inicial', 'Primaria', 'Secundaria') NOT NULL DEFAULT 'Todos',
  `fecha` DATE NOT NULL,
  `hora` TIME NULL,
  `hora_fin` TIME NULL,
  `motivo` VARCHAR(200) NULL,
  `creado_por` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ped_bloq_fecha` (`fecha`),
  KEY `idx_ped_bloq_nivel` (`nivel`),
  CONSTRAINT `fk_ped_bloq_usuario` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Votos del Comité de Admisión (Director Pedagógico, Coordinadora de Nivel, Jefa de Admisión)
CREATE TABLE IF NOT EXISTS `comite_votos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postulacion_id` INT UNSIGNED NOT NULL,
  `miembro_rol` ENUM('director_pedagogico', 'coordinadora_nivel', 'jefa') NOT NULL,
  `usuario_id` INT UNSIGNED NOT NULL,
  `decision` ENUM('aprobar', 'desaprobar') NOT NULL,
  `observacion` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_comite_post_rol` (`postulacion_id`, `miembro_rol`),
  CONSTRAINT `fk_comite_postulacion` FOREIGN KEY (`postulacion_id`) REFERENCES `postulaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comite_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exámenes de conocimientos (hasta 2 por grado, desde 2° Primaria a 5° Secundaria)
CREATE TABLE IF NOT EXISTS `pedagogico_examenes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nivel` ENUM('Primaria', 'Secundaria') NOT NULL,
  `grado` VARCHAR(50) NOT NULL,
  `slot_num` TINYINT UNSIGNED NOT NULL COMMENT '1 o 2 (hasta 2 exámenes por grado)',
  `titulo` VARCHAR(150) NOT NULL,
  `archivo_url` VARCHAR(500) NOT NULL,
  `archivo_nombre` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(80) NOT NULL,
  `subido_por` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_examen_grado_slot` (`grado`, `slot_num`),
  CONSTRAINT `fk_examen_usuario` FOREIGN KEY (`subido_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuarios iniciales de prueba (clave por defecto: Catolica2026! - cambiar en producción)
INSERT IGNORE INTO `usuarios` (`nombre_completo`, `username`, `email`, `password_hash`, `rol`, `codigo_referido`) VALUES
('Super Administrador', 'admin', 'admin@catolicaschool.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'super_admin', NULL),
('Jefa de Admisión', 'jefa', 'jefa.admision@catolicaschool.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'jefa', NULL),
('Asesora María López', 'mlopez', 'correoprueba3@colegiolacatolica.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'asesora', 'MLOPEZ'),
('Asesora Valeria Torres', 'vtorres', 'valeria.torres@catolicaschool.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'asesora', 'VTORRES'),
('Nicole Ismodes', 'centria', 'centria@catolicaschool.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'centria', NULL),
('Psicóloga Ana Pérez', 'aperez', 'ana.perez@centria.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'psicologo_centria', NULL),
('Psicólogo Carlos Ruiz', 'cruiz', 'carlos.ruiz@centria.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'psicologo_centria', NULL),
('Área de Cobranzas', 'cobranzas', 'cobranzas@catolicaschool.edu.pe', '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'cobranzas', NULL),
('Director Pedagógico', 'director.pedagogico', NULL, '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'director_pedagogico', NULL),
('Coordinadora Inicial', 'coord.inicial', NULL, '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'coord_inicial', NULL),
('Coordinadora Primaria', 'coord.primaria', NULL, '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'coord_primaria', NULL),
('Coordinadora Secundaria', 'coord.secundaria', NULL, '$2y$10$qTrNhevHn53Zp.GQI.L4y.F6Rovvw74qEQZuWhZ3davrMLwdDRCmO', 'coord_secundaria', NULL);
