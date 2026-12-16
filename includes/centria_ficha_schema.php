<?php
declare(strict_types=1);

/**
 * Definición oficial de secciones y preguntas de la
 * FICHA PSICOPEDAGÓGICA DE ADMISIÓN 2027 (Centria - Católica School).
 * Compartida entre el formulario interactivo (centria_ficha.php) y el generador PDF.
 */
function getCentriaFichaDefinitions(): array
{
    return [
        // SECCIÓN 2: 3 años a 1.er grado
        's2_c1' => [
            ['key' => 'estimulacion', 'label' => '¿Asistió previamente a estimulación temprana, cuna o nido?', 'obs_hint' => 'Edad de inicio e institución'],
            ['key' => 'adaptacion_previa', 'label' => '¿Su adaptación inicial a experiencias educativas previas fue favorable?', 'obs_hint' => 'Tiempo y proceso de adaptación'],
            ['key' => 'cambios_ie', 'label' => '¿Presentó cambios de institución educativa o interrupciones escolares?', 'obs_hint' => 'Motivos del cambio o traslado'],
        ],
        's2_c2' => [
            ['key' => 'lenguaje_oral', 'label' => 'Comprende y utiliza lenguaje oral para expresar sus necesidades básicas', 'obs_hint' => 'Primeras palabras / claridad expresiva'],
            ['key' => 'alimentacion', 'label' => 'Se alimenta de manera independiente (uso de cubiertos y vaso)', 'obs_hint' => 'Observaciones / nivel de apoyo'],
            ['key' => 'esfinteres', 'label' => 'Presenta control de esfínteres diurno y nocturno e higiene básica', 'obs_hint' => 'Observaciones / nivel de apoyo'],
            ['key' => 'rutinas_vestir', 'label' => 'Colabora al vestirse, ordenar sus juguetes o cumplir pequeñas rutinas', 'obs_hint' => 'Observaciones / nivel de apoyo'],
            ['key' => 'sueno', 'label' => 'Mantiene horarios estables de sueño y descanso (duerme en su cama)', 'obs_hint' => 'Horario habitual de descanso'],
        ],
        's2_c3' => [
            ['key' => 'contacto_visual', 'label' => 'Establece contacto visual y responde cuando se le llama por su nombre', 'obs_hint' => 'Observaciones de la familia'],
            ['key' => 'inicia_conv', 'label' => 'Inicia conversaciones, hace preguntas o comparte sus intereses', 'obs_hint' => 'Observaciones de la familia'],
            ['key' => 'pide_ayuda', 'label' => 'Pide ayuda o expresa incomodidad cuando necesita apoyo de un adulto', 'obs_hint' => 'Observaciones de la familia'],
            ['key' => 'emociones', 'label' => 'Reconoce y expresa emociones básicas (alegría, tristeza, enojo, miedo)', 'obs_hint' => 'Observaciones de la familia'],
        ],
        's2_c4' => [
            ['key' => 'espacios_nuevos', 'label' => 'Se adapta con tranquilidad a espacios nuevos o cambios en su rutina', 'obs_hint' => 'Observaciones de la familia'],
            ['key' => 'pares', 'label' => 'Busca interactuar, jugar y compartir con niños de su misma edad', 'obs_hint' => 'Observaciones de la familia'],
            ['key' => 'frustracion', 'label' => 'Tolera situaciones de frustración sin desbordarse de forma prolongada', 'obs_hint' => 'Observaciones de la familia'],
        ],
        's2_5_2' => [
            ['key' => 'participacion_padres', 'aspecto' => 'Participación de los padres', 'pregunta' => '¿Qué funciones y responsabilidades asume cada padre?'],
            ['key' => 'rutinas_diarias', 'aspecto' => 'Rutinas diarias', 'pregunta' => 'Horarios de sueño, alimentación, higiene y actividades.'],
            ['key' => 'supervision', 'aspecto' => 'Supervisión', 'pregunta' => '¿Quién supervisa sus actividades y necesidades cotidianas?'],
            ['key' => 'normas_limites', 'aspecto' => 'Normas y límites', 'pregunta' => '¿Existen normas en casa? ¿Cómo se establecen y aplican?'],
            ['key' => 'comunicacion_fam', 'aspecto' => 'Comunicación familiar', 'pregunta' => '¿Cómo se comunican con el niño y atienden sus necesidades?'],
            ['key' => 'actividades_comp', 'aspecto' => 'Actividades compartidas', 'pregunta' => '¿Realizan juegos, actividades recreativas o espacios de interacción familiar?'],
            ['key' => 'disponibilidad_fam', 'aspecto' => 'Disponibilidad familiar', 'pregunta' => '¿Cuánto tiempo dedican los padres al acompañamiento de su hijo?'],
        ],
        's2_5_3' => [
            ['key' => 'identificacion_dif', 'aspecto' => 'Identificación de dificultades', 'pregunta' => '¿Han observado dificultades en conducta, emociones, comunicación, autonomía o aprendizaje?'],
            ['key' => 'respuesta_fam', 'aspecto' => 'Respuesta familiar', 'pregunta' => '¿Cómo actúan cuando se presenta alguna dificultad?'],
            ['key' => 'estrategias_casa', 'aspecto' => 'Estrategias en casa', 'pregunta' => '¿Qué estrategias utilizan para acompañar al niño?'],
            ['key' => 'apoyo_externo', 'aspecto' => 'Apoyo externo', 'pregunta' => '¿Ha recibido o recibe acompañamiento psicológico, terapéutico, educativo u otro?'],
            ['key' => 'continuidad_apoyo', 'aspecto' => 'Continuidad del apoyo', 'pregunta' => '¿Con qué frecuencia asiste y desde cuándo? ¿Se mantiene actualmente?'],
            ['key' => 'orientaciones_rec', 'aspecto' => 'Orientaciones recibidas', 'pregunta' => '¿Han recibido recomendaciones de especialistas? ¿Las aplican en casa?'],
            ['key' => 'participacion_fam', 'aspecto' => 'Participación familiar', 'pregunta' => '¿Qué tan involucrados están los padres en el proceso de acompañamiento?'],
            ['key' => 'coordinacion_col', 'aspecto' => 'Coordinación con el colegio', 'pregunta' => '¿Están disponibles para reuniones, seguimiento y aplicación de estrategias conjuntas?'],
        ],
        's2_c7' => [
            ['key' => 'alergia', 'label' => '¿Presenta algún tipo de alergia (alimentaria, medicamentosa o ambiental)?', 'obs_hint' => 'Detalle específico y protocolos recomendados'],
            ['key' => 'alimentacion_salud', 'label' => '¿Requiere cuidados específicos en su alimentación o rutinas de salud?', 'obs_hint' => 'Detalle específico y protocolos recomendados'],
            ['key' => 'apoyo_esp', 'label' => '¿Cuenta con algún apoyo especializado o recomendación pedagógica externa?', 'obs_hint' => 'Indicar apoyos para favorecer su inclusión en aula'],
        ],

        // SECCIÓN 3: 2.° grado a 5.° de Secundaria
        's3_c2' => [
            ['key' => 'horario_fijo', 'label' => 'Cuenta con un horario y espacio fijo en casa para realizar sus deberes', 'obs_hint' => 'Observaciones'],
            ['key' => 'organiza_tareas', 'label' => 'Organiza sus tareas y útiles escolares de manera autónoma', 'obs_hint' => 'Observaciones'],
            ['key' => 'estrategias_est', 'label' => 'Utiliza estrategias de estudio (resúmenes, esquemas, repaso anticipado)', 'obs_hint' => 'Observaciones'],
            ['key' => 'regula_pantallas', 'label' => 'Regula adecuadamente el uso de pantallas, videojuegos y redes sociales', 'obs_hint' => 'Horas diarias aproximadas'],
        ],
        's3_c5' => [
            ['key' => 'vinculos_pares', 'label' => 'Establece vínculos positivos y respetuosos con sus compañeros de aula', 'obs_hint' => 'Rol en grupo (Líder / Colaborador / Reservado) y observaciones'],
            ['key' => 'com_docentes', 'label' => 'Mantiene una comunicación respetuosa y receptiva con sus docentes', 'obs_hint' => 'Observaciones'],
            ['key' => 'dialogo_frustracion', 'label' => 'Resuelve desacuerdos mediante el diálogo y maneja adecuadamente la frustración', 'obs_hint' => 'Observaciones'],
            ['key' => 'acoso_bullying', 'label' => '¿Presentó antecedentes de acoso escolar (bullying) o conflictos graves?', 'obs_hint' => 'Si respondió SÍ, detallar abordaje'],
        ],

        // SECCIÓN 4: Observación y Valoración Psicopedagógica
        's4_1' => [
            ['key' => 'comprension_consignas', 'label' => 'Comprensión y seguimiento de consignas'],
            ['key' => 'comunicacion_verbal', 'label' => 'Comunicación funcional y expresión verbal'],
            ['key' => 'interaccion_social', 'label' => 'Interacción social y vínculo con pares/adultos'],
            ['key' => 'adaptacion_nuevas', 'label' => 'Adaptación ante situaciones nuevas'],
            ['key' => 'acompanamiento_fam', 'label' => 'Acompañamiento y compromiso familiar observado'],
            ['key' => 'regulacion_emocional', 'label' => 'Regulación emocional y tolerancia a la frustración'],
            ['key' => 'atencion_permanencia', 'label' => 'Atención y permanencia en la actividad'],
            ['key' => 'autonomia_etapa', 'label' => 'Autonomía acorde a su etapa de desarrollo'],
            ['key' => 'habitos_motivacion', 'label' => 'Hábitos de estudio y motivación (2.° grado a 5.° Sec.)'],
            ['key' => 'necesidades_apoyo', 'label' => 'Necesidades de apoyo educativo declaradas por la familia'],
        ],
        's4_2_niveles' => [
            'Nivel 1' => 'Nivel 1 – Acompañamiento regular en aula: El estudiante y su familia evidencian recursos y condiciones acordes a la etapa educativa. Se incorpora al seguimiento tutorial y psicopedagógico regular del colegio.',
            'Nivel 2' => 'Nivel 2 – Seguimiento y acompañamiento preventivo en aula: Se identifican aspectos socioemocionales, de adaptación o hábitos de estudio que requieren acompañamiento cercano del tutor y del Departamento Psicopedagógico durante el primer bimestre.',
            'Nivel 3' => 'Nivel 3 – Plan de Apoyos Educativos Individualizados (Enfoque Inclusivo): El estudiante presenta necesidades específicas de apoyo educativo o cuenta con recomendaciones especializadas externas.',
        ],

        // SECCIÓN 5: Consolidado Socioeconómico
        's5' => [
            ['key' => 'resp_economico', 'criterio' => '1. Identificación del responsable económico', 'verif' => 'DNI y nombres completos de la persona natural responsable de los pagos.', 'opts' => ['Verificado', 'Pendiente'], 'obs_hint' => 'Responsable / DNI'],
            ['key' => 'capacidad_pago', 'criterio' => '2. Capacidad de pago', 'verif' => 'Últimas 3 boletas, RXH o reporte tributario (pensión <= 20 % ingreso neto).', 'opts' => ['Cumple', 'Observado'], 'obs_hint' => 'Observaciones'],
            ['key' => 'estabilidad', 'criterio' => '3. Estabilidad y continuidad de ingresos', 'verif' => 'Sustento de continuidad laboral o económica.', 'opts' => ['Cumple', 'Observado'], 'obs_hint' => 'Observaciones'],
            ['key' => 'crediticio', 'criterio' => '4. Comportamiento crediticio', 'verif' => 'Reporte de centrales de riesgo calificación normal.', 'opts' => ['Normal', 'Observado'], 'obs_hint' => 'Observaciones'],
            ['key' => 'no_adeudo', 'criterio' => '5. Cumplimiento educativo previo', 'verif' => 'Carta o constancia de no adeudo del colegio de procedencia.', 'opts' => ['Presentó', 'No aplica'], 'obs_hint' => 'Observaciones'],
        ],
    ];
}

/**
 * Calcula edad en años y meses a partir de fecha de nacimiento YYYY-MM-DD.
 */
function calcEdadAniosMeses(?string $fechaNac): array
{
    if (!$fechaNac) {
        return ['anios' => '', 'meses' => ''];
    }
    try {
        $nac = new DateTimeImmutable($fechaNac);
        $hoy = new DateTimeImmutable('today');
        $diff = $nac->diff($hoy);
        return ['anios' => (string) $diff->y, 'meses' => (string) $diff->m];
    } catch (Throwable $e) {
        return ['anios' => '', 'meses' => ''];
    }
}
