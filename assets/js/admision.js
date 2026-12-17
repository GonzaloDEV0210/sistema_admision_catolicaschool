document.addEventListener('DOMContentLoaded', () => {
    const GRADOS_POR_NIVEL = {
        Inicial: ['3 años', '4 años', '5 años'],
        Primaria: ['1° Primaria', '2° Primaria', '3° Primaria', '4° Primaria', '5° Primaria', '6° Primaria'],
        Secundaria: ['1° Secundaria', '2° Secundaria', '3° Secundaria', '4° Secundaria', '5° Secundaria'],
    };

    const MAX_BYTES = 5 * 1024 * 1024;
    const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    const form = document.getElementById('admisionForm');
    const nivelSelect = document.getElementById('nivel_postulacion');
    const gradoSelect = document.getElementById('grado_postulacion');
    const provieneSelect = document.getElementById('proviene_otro_colegio');
    const colegioProcedenciaGroup = document.getElementById('colegioProcedenciaGroup');
    const colegioDocsGrid = document.getElementById('colegioDocsGrid');
    const colegioDocsNote = document.getElementById('colegioDocsNote');
    const situacionLaboralSelect = document.getElementById('situacion_laboral');

    const itemBoletasPago = document.getElementById('itemBoletasPago');
    const docBoletasInput = document.getElementById('doc_boletas_pago');
    const itemRxh = document.getElementById('itemRxh');
    const docRxhInput = document.getElementById('doc_rxh');
    const docSustentoInput = document.getElementById('doc_sustento_economico');
    const titleSustento = document.getElementById('titleSustentoEconomico');
    const badgeSustento = document.getElementById('badgeSustentoEconomico');

    const uploadZone = document.getElementById('uploadZone');
    const fileInput = document.getElementById('comprobante_pago');
    const filePreviewCard = document.getElementById('filePreviewCard');
    const fileThumb = document.getElementById('fileThumb');
    const fileNameEl = document.getElementById('fileName');
    const fileSizeEl = document.getElementById('fileSize');
    const removeFileBtn = document.getElementById('removeFileBtn');

    const brochureCheck = document.getElementById('acepto_brochure');
    const brochureCard = document.getElementById('brochureCheckCard');

    const demoFillBtn = document.getElementById('demoFillBtn');
    const submitBtn = document.getElementById('submitBtn');
    const formAlert = document.getElementById('formAlert');
    const formContainer = document.getElementById('formContainer');
    const successCard = document.getElementById('successCard');
    const newSubmissionBtn = document.getElementById('newSubmissionBtn');

    const docsProgressPill = document.getElementById('docsProgressPill');
    const docsProgressCount = document.getElementById('docsProgressCount');
    const confirmModal = document.getElementById('confirmSubmitModal');
    const confirmSendBtn = document.getElementById('confirmSendBtn');
    const closeConfirmBtns = document.querySelectorAll('[data-close-confirm]');
    const uploadingModal = document.getElementById('uploadingModal');
    const uploadProgressFill = document.getElementById('uploadProgressFill');
    const uploadStatusText = document.getElementById('uploadStatusText');

    // Poblar grados dinámicamente según nivel educativo
    function updateGrados(selectedNivel, preselectGrado = '') {
        gradoSelect.innerHTML = '<option value="">Seleccione grado...</option>';
        const grados = GRADOS_POR_NIVEL[selectedNivel] || [];
        grados.forEach((grado) => {
            const opt = document.createElement('option');
            opt.value = grado;
            opt.textContent = grado;
            if (grado === preselectGrado) {
                opt.selected = true;
            }
            gradoSelect.appendChild(opt);
        });
        gradoSelect.disabled = grados.length === 0;
    }

    nivelSelect.addEventListener('change', () => {
        updateGrados(nivelSelect.value);
        clearFieldError(nivelSelect);
    });

    // Documentos condicionales: colegio de procedencia
    const COLEGIO_DOC_IDS = [
        'doc_libreta_notas',
        'doc_informe_conducta',
        'doc_constancia_siagie',
        'doc_no_adeudo',
    ];

    function syncColegioDocs() {
        const proviene = provieneSelect.value === 'Si';
        colegioDocsGrid.classList.toggle('is-hidden', !proviene);
        colegioDocsNote.classList.toggle('is-hidden', proviene);
        colegioProcedenciaGroup.classList.toggle('is-hidden', !proviene);

        COLEGIO_DOC_IDS.forEach((id) => {
            const input = document.getElementById(id);
            if (!input) return;
            input.dataset.docRequired = proviene ? 'true' : 'false';
            if (!proviene) {
                input.closest('.doc-item')?.classList.remove('is-invalid');
                input.closest('.doc-item')?.querySelector('.field-error')?.classList.remove('visible');
            }
        });
        updateDocsProgress();
    }

    provieneSelect.addEventListener('change', syncColegioDocs);

    // Documentos condicionales: situación laboral / sustento económico
    function syncSituacionLaboralDocs() {
        const sit = situacionLaboralSelect.value;
        const needBoletas = sit === 'Planilla' || sit === 'Ambos';
        const needRxh = sit === 'RXH' || sit === 'Ambos';
        const needSustento = sit === 'Otro';

        itemBoletasPago.classList.toggle('is-hidden', !needBoletas);
        docBoletasInput.dataset.docRequired = needBoletas ? 'true' : 'false';

        itemRxh.classList.toggle('is-hidden', !needRxh);
        docRxhInput.dataset.docRequired = needRxh ? 'true' : 'false';

        docSustentoInput.dataset.docRequired = needSustento ? 'true' : 'false';
        titleSustento.innerHTML = needSustento
            ? 'Documentación que argumente el sustento económico <span class="req">*</span>'
            : 'Documentación que argumente el sustento económico';
        badgeSustento.textContent = needSustento ? 'Obligatorio' : 'Opcional';
        badgeSustento.className = `doc-badge ${needSustento ? 'required' : 'optional'}`;

        [itemBoletasPago, itemRxh, document.getElementById('itemSustentoEconomico')].forEach((card) => {
            card.classList.remove('is-invalid');
            card.querySelector('.field-error')?.classList.remove('visible');
        });
        updateDocsProgress();
    }

    // Actualizar indicador amigable de documentos obligatorios listos
    function updateDocsProgress() {
        const requiredDocInputs = Array.from(document.querySelectorAll('.doc-file-input')).filter(
            (input) => input.dataset.docRequired === 'true'
        );
        const total = requiredDocInputs.length + 1; // +1 por comprobante de pago
        let ready = requiredDocInputs.filter((input) => input.files && input.files.length > 0).length;
        if (fileInput.files && fileInput.files.length > 0) {
            ready += 1;
        }
        docsProgressCount.textContent = `${ready} de ${total}`;
        docsProgressPill.classList.toggle('complete', ready === total && total > 0);
    }

    situacionLaboralSelect.addEventListener('change', syncSituacionLaboralDocs);

    // Manejo de inputs de documentos del expediente
    document.querySelectorAll('.doc-file-input').forEach((input) => {
        input.addEventListener('change', () => {
            const card = input.closest('.doc-item');
            const listEl = card.querySelector('.doc-selected-list');
            const errEl = card.querySelector('.field-error');
            card.classList.remove('is-invalid');
            if (errEl) errEl.classList.remove('visible');
            listEl.textContent = '';

            const files = Array.from(input.files || []);
            if (files.length === 0) return;

            for (const f of files) {
                if (!ALLOWED_TYPES.includes(f.type)) {
                    input.value = '';
                    card.classList.add('is-invalid');
                    if (errEl) {
                        errEl.textContent = `El archivo "${f.name}" no tiene un formato permitido (JPG, PNG o PDF).`;
                        errEl.classList.add('visible');
                    }
                    return;
                }
                if (f.size > MAX_BYTES) {
                    input.value = '';
                    card.classList.add('is-invalid');
                    if (errEl) {
                        errEl.textContent = `El archivo "${f.name}" supera el máximo de 5 MB.`;
                        errEl.classList.add('visible');
                    }
                    return;
                }
            }

            listEl.innerHTML = '';
            const row = document.createElement('div');
            row.className = 'doc-selected-row';

            const namesSpan = document.createElement('span');
            namesSpan.className = 'doc-selected-names';
            namesSpan.textContent = files
                .map((f) => `✓ ${f.name} (${formatBytes(f.size)})`)
                .join(' · ');

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'btn-clear-doc';
            clearBtn.textContent = '✕ Eliminar selección';
            clearBtn.addEventListener('click', () => {
                input.value = '';
                listEl.innerHTML = '';
                card.classList.remove('is-invalid');
                if (errEl) errEl.classList.remove('visible');
                updateDocsProgress();
            });

            row.appendChild(namesSpan);
            row.appendChild(clearBtn);
            listEl.appendChild(row);
            updateDocsProgress();
        });
    });

    syncColegioDocs();
    syncSituacionLaboralDocs();

    // Helpers de errores visuales
    function showFieldError(el, message) {
        el.classList.add('is-invalid');
        const group = el.closest('.form-group') || el.closest('.brochure-check-card');
        if (!group) return;
        const err = group.querySelector('.field-error');
        if (err) {
            if (message) err.textContent = message;
            err.classList.add('visible');
        }
    }

    function clearFieldError(el) {
        el.classList.remove('is-invalid');
        const group = el.closest('.form-group') || el.closest('.brochure-check-card');
        if (!group) return;
        const err = group.querySelector('.field-error');
        if (err) err.classList.remove('visible');
    }

    form.querySelectorAll('.form-control').forEach((input) => {
        input.addEventListener('input', () => clearFieldError(input));
        input.addEventListener('change', () => clearFieldError(input));
    });

    brochureCheck.addEventListener('change', () => {
        brochureCard.classList.remove('is-invalid');
        const err = brochureCard.querySelector('.field-error');
        if (err) err.classList.remove('visible');
    });

    // Manejo de archivo comprobante de pago
    function formatBytes(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function handleFileSelected(file) {
        uploadZone.classList.remove('is-invalid');
        const group = uploadZone.closest('.form-group');
        const err = group.querySelector('.field-error');
        if (err) err.classList.remove('visible');

        if (!file) {
            filePreviewCard.classList.remove('visible');
            return;
        }

        if (!ALLOWED_TYPES.includes(file.type)) {
            fileInput.value = '';
            filePreviewCard.classList.remove('visible');
            showFieldError(uploadZone, 'Formato no permitido. Solo JPG, PNG o PDF.');
            return;
        }

        if (file.size > MAX_BYTES) {
            fileInput.value = '';
            filePreviewCard.classList.remove('visible');
            showFieldError(uploadZone, 'El comprobante supera el máximo permitido de 5 MB.');
            return;
        }

        fileNameEl.textContent = file.name;
        fileSizeEl.textContent = formatBytes(file.size);

        if (file.type === 'application/pdf') {
            fileThumb.innerHTML = 'PDF';
            fileThumb.style.backgroundImage = 'none';
        } else {
            const reader = new FileReader();
            reader.onload = (e) => {
                fileThumb.innerHTML = '';
                const img = document.createElement('img');
                img.src = e.target.result;
                img.alt = 'Vista previa del comprobante';
                img.className = 'file-thumb';
                fileThumb.replaceWith(img);
                img.id = 'fileThumb';
            };
            reader.readAsDataURL(file);
        }

        filePreviewCard.classList.add('visible');
        updateDocsProgress();
    }

    fileInput.addEventListener('change', () => {
        handleFileSelected(fileInput.files[0]);
    });

    ['dragenter', 'dragover'].forEach((evtName) => {
        uploadZone.addEventListener(evtName, (e) => {
            e.preventDefault();
            uploadZone.classList.add('dragover');
        });
    });

    ['dragleave', 'drop'].forEach((evtName) => {
        uploadZone.addEventListener(evtName, (e) => {
            e.preventDefault();
            uploadZone.classList.remove('dragover');
        });
    });

    uploadZone.addEventListener('drop', (e) => {
        const files = e.dataTransfer?.files;
        if (files && files.length > 0) {
            fileInput.files = files;
            handleFileSelected(files[0]);
        }
    });

    removeFileBtn.addEventListener('click', () => {
        fileInput.value = '';
        filePreviewCard.classList.remove('visible');
        const currentThumb = document.getElementById('fileThumb');
        if (currentThumb && currentThumb.tagName === 'IMG') {
            const div = document.createElement('div');
            div.id = 'fileThumb';
            div.className = 'file-thumb';
            currentThumb.replaceWith(div);
        }
        updateDocsProgress();
    });

    // Botón de llenado rápido con datos de prueba
    demoFillBtn.addEventListener('click', () => {
        document.getElementById('postulante_nombres').value = 'Mateo Sebastián';
        document.getElementById('postulante_apellidos').value = 'Ramírez Mendoza';
        document.getElementById('postulante_tipo_doc').value = 'DNI';
        document.getElementById('postulante_num_doc').value = '78451236';
        if (typeof fechaNacPicker !== 'undefined' && fechaNacPicker) {
            fechaNacPicker.setDate('2019-05-14', true);
        } else {
            document.getElementById('postulante_fecha_nac').value = '2019-05-14';
            if (typeof calcPostulanteEdad === 'function') calcPostulanteEdad();
        }
        document.getElementById('postulante_genero').value = 'M';
        nivelSelect.value = 'Primaria';
        updateGrados('Primaria', '2° Primaria');
        document.getElementById('anio_lectivo').value = '2027';
        document.getElementById('postulante_direccion').value = 'Av. Benavides 1234, Dpto. 301';
        provieneSelect.value = 'Si';
        syncColegioDocs();
        document.getElementById('colegio_procedencia').value = 'I.E.P. San Agustín (Prueba)';

        document.getElementById('padre_nombres').value = 'Juan Carlos';
        document.getElementById('padre_apellidos').value = 'Ramírez Torres';
        document.getElementById('padre_tipo_doc').value = 'DNI';
        document.getElementById('padre_num_doc').value = '40123456';
        document.getElementById('padre_edad').value = '39';
        document.getElementById('padre_estado_civil').value = 'Casado';
        document.getElementById('padre_celular').value = '987111222';
        document.getElementById('padre_grado_instruccion').value = 'Superior completo';
        document.getElementById('padre_ocupacion').value = 'Ingeniero';
        document.getElementById('padre_email').value = 'juan.ramirez@ejemplo.com';

        document.getElementById('madre_nombres').value = 'Carla Patricia';
        document.getElementById('madre_apellidos').value = 'Mendoza Quispe';
        document.getElementById('madre_tipo_doc').value = 'DNI';
        document.getElementById('madre_num_doc').value = '44128975';
        document.getElementById('madre_edad').value = '36';
        document.getElementById('madre_estado_civil').value = 'Casado';
        document.getElementById('madre_celular').value = '987654321';
        document.getElementById('madre_grado_instruccion').value = 'Superior completo';
        document.getElementById('madre_ocupacion').value = 'Contadora';
        document.getElementById('madre_email').value = 'carla.mendoza@ejemplo.com';

        document.getElementById('tiene_otro_apoderado').value = 'No';
        document.getElementById('apoderado_principal').value = 'Madre';
        if (typeof syncApoderadoToggle === 'function') syncApoderadoToggle();
        document.getElementById('ppff_distrito').value = 'Santiago de Surco';
        document.getElementById('tipo_vivienda').value = 'Departamento';
        document.getElementById('tipo_propiedad').value = 'Propia';
        document.getElementById('num_miembros_hogar').value = '4';
        document.getElementById('problemas_salud_familiar').value = 'Ninguno';
        situacionLaboralSelect.value = 'Planilla';
        syncSituacionLaboralDocs();

        document.getElementById('medio_contacto').value = 'Redes sociales (Facebook / Instagram)';
        document.getElementById('tiene_hermanos').value = 'No';
        document.getElementById('eval_psicologo_previa').value = 'No';
        document.getElementById('lleva_terapias').value = 'No';
        document.getElementById('lleva_extracurriculares').value = 'No';
        document.getElementById('motivo_cambio_escuela').value = 'Búsqueda de mejor propuesta educativa y cercanía.';
        document.getElementById('acepto_declaracion_jurada').checked = true;
        if (typeof syncEncuestaCondicional === 'function') syncEncuestaCondicional();
        document.getElementById('observaciones').value = 'Ninguna observación adicional.';

        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('.field-error.visible').forEach((el) => el.classList.remove('visible'));
    });

    // Validación detallada y amigable
    function getFieldLabelText(field) {
        const group = field.closest('.form-group');
        const label = group ? group.querySelector('label') : null;
        if (!label) return 'Campo obligatorio';
        return label.textContent.replace('*', '').trim();
    }

    function getDocTitleText(docInput) {
        const card = docInput.closest('.doc-item');
        const title = card ? card.querySelector('.doc-item-title') : null;
        if (!title) return 'Documento obligatorio';
        return title.textContent.replace('*', '').trim();
    }

    const fechaNacInput = document.getElementById('postulante_fecha_nac');
    const edadInput = document.getElementById('postulante_edad');
    function calcPostulanteEdad() {
        if (!fechaNacInput || !edadInput || !fechaNacInput.value) return;
        const nac = new Date(fechaNacInput.value + 'T00:00:00');
        const hoy = new Date();
        if (isNaN(nac.getTime()) || nac > hoy) return;
        let years = hoy.getFullYear() - nac.getFullYear();
        let months = hoy.getMonth() - nac.getMonth();
        if (hoy.getDate() < nac.getDate()) months--;
        if (months < 0) { years--; }
        if (years < 0) years = 0;
        edadInput.value = `${years} ${years === 1 ? 'año' : 'años'}`;
    }
    let fechaNacPicker = null;
    if (fechaNacInput && typeof flatpickr === 'function') {
        const attachYearDropdown = (instance) => {
            const curMonthEl = instance.calendarContainer.querySelector('.flatpickr-current-month');
            const numWrap = curMonthEl ? curMonthEl.querySelector('.numInputWrapper') : null;
            if (!curMonthEl || curMonthEl.querySelector('.flatpickr-year-select')) return;
            if (numWrap) numWrap.style.display = 'none';

            const yearSel = document.createElement('select');
            yearSel.className = 'flatpickr-year-select';
            const maxY = new Date().getFullYear();
            for (let y = maxY; y >= 1990; y--) {
                const opt = document.createElement('option');
                opt.value = String(y);
                opt.textContent = String(y);
                yearSel.appendChild(opt);
            }
            yearSel.value = String(instance.currentYear);
            yearSel.addEventListener('change', () => {
                instance.changeYear(parseInt(yearSel.value, 10));
            });
            curMonthEl.appendChild(yearSel);
            instance._yearSelectEl = yearSel;
        };

        fechaNacPicker = flatpickr(fechaNacInput, {
            locale: 'es',
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            altInputClass: 'form-control date-picker-input',
            maxDate: 'today',
            allowInput: true,
            monthSelectorType: 'dropdown',
            disableMobile: true,
            onReady: (_, __, instance) => attachYearDropdown(instance),
            onYearChange: (_, __, instance) => {
                if (instance._yearSelectEl) instance._yearSelectEl.value = String(instance.currentYear);
            },
            onChange: () => {
                calcPostulanteEdad();
                clearFieldError(fechaNacInput);
            },
        });
    } else if (fechaNacInput) {
        fechaNacInput.addEventListener('change', calcPostulanteEdad);
    }

    // Filtros en tiempo real por tipo de documento, celular, dígitos y letras
    const DOC_RULES = {
        DNI: { len: 8, hint: '8 dígitos' },
        CE: { len: 9, hint: '9 dígitos' },
        PASAPORTE: { len: 9, hint: '9 dígitos' },
    };

    function syncDocInputRule(docInput) {
        const typeId = docInput.dataset.docType;
        const typeSel = typeId ? document.getElementById(typeId) : null;
        const docType = typeSel ? typeSel.value : 'DNI';
        const rule = DOC_RULES[docType] || DOC_RULES.DNI;
        docInput.maxLength = rule.len;
        docInput.placeholder = `${rule.hint}`;
        docInput.value = docInput.value.replace(/\D+/g, '').slice(0, rule.len);
    }

    document.querySelectorAll('[data-doc-type]').forEach((docInput) => {
        const typeSel = document.getElementById(docInput.dataset.docType);
        if (typeSel) {
            typeSel.addEventListener('change', () => syncDocInputRule(docInput));
        }
        docInput.addEventListener('input', () => syncDocInputRule(docInput));
        syncDocInputRule(docInput);
    });

    document.querySelectorAll('[data-filter]').forEach((inp) => {
        inp.addEventListener('input', () => {
            const f = inp.dataset.filter;
            if (f === 'digits' || f === 'phone') {
                inp.value = inp.value.replace(/\D+/g, '');
                if (f === 'phone') inp.value = inp.value.slice(0, 9);
            } else if (f === 'letters') {
                inp.value = inp.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s'-]/g, '');
            }
        });
    });

    const tieneHermanosSel = document.getElementById('tiene_hermanos');
    const grupoLugarHermanos = document.getElementById('grupoLugarHermanos');
    const evalPsicoSel = document.getElementById('eval_psicologo_previa');
    const grupoEvalPsicoObs = document.getElementById('grupoEvalPsicologoObs');
    const grupoDxClinico = document.getElementById('grupoDxClinico');
    const dxClinicoSel = document.getElementById('dx_clinico_neuro');
    const grupoDxObs = document.getElementById('grupoDxObs');
    const llevaTerapiasSel = document.getElementById('lleva_terapias');
    const grupoTerapiaDonde = document.getElementById('grupoTerapiaDonde');
    const terapiaDondeSel = document.getElementById('terapia_donde');
    const grupoTerapiaCentro = document.getElementById('grupoTerapiaCentro');
    const grupoTerapiaTipos = document.getElementById('grupoTerapiaTipos');
    const llevaExtraSel = document.getElementById('lleva_extracurriculares');
    const grupoExtra = document.getElementById('grupoExtracurriculares');
    const colegioInput = document.getElementById('colegio_procedencia');

    function syncEncuestaCondicional() {
        if (grupoLugarHermanos && tieneHermanosSel) {
            grupoLugarHermanos.style.display = tieneHermanosSel.value === 'Si' ? '' : 'none';
        }
        if (colegioInput && provieneSelect) {
            if (provieneSelect.value === 'No') {
                colegioInput.removeAttribute('data-required');
                colegioInput.classList.remove('is-invalid');
            } else {
                colegioInput.setAttribute('data-required', 'true');
            }
        }
        const evalSi = evalPsicoSel && evalPsicoSel.value === 'Si';
        if (grupoEvalPsicoObs) grupoEvalPsicoObs.style.display = evalSi ? '' : 'none';
        if (grupoDxClinico) grupoDxClinico.style.display = evalSi ? '' : 'none';
        if (grupoDxObs) {
            grupoDxObs.style.display = evalSi ? '' : 'none';
        }
        const terSi = llevaTerapiasSel && llevaTerapiasSel.value === 'Si';
        if (grupoTerapiaDonde) grupoTerapiaDonde.style.display = terSi ? '' : 'none';
        if (grupoTerapiaTipos) grupoTerapiaTipos.style.display = terSi ? '' : 'none';
        if (grupoTerapiaCentro) {
            grupoTerapiaCentro.style.display = (terSi && terapiaDondeSel && terapiaDondeSel.value === 'Atención en centro') ? '' : 'none';
        }
        if (grupoExtra && llevaExtraSel) {
            grupoExtra.style.display = llevaExtraSel.value === 'Si' ? '' : 'none';
        }
    }

    [tieneHermanosSel, provieneSelect, evalPsicoSel, dxClinicoSel, llevaTerapiasSel, terapiaDondeSel, llevaExtraSel].forEach((el) => {
        if (el) el.addEventListener('change', syncEncuestaCondicional);
    });
    syncEncuestaCondicional();

    const djCheck = document.getElementById('acepto_declaracion_jurada');
    const djCard = document.getElementById('declaracionJuradaCard');
    if (djCheck && djCard) {
        djCheck.addEventListener('change', () => {
            if (djCheck.checked) {
                djCard.classList.remove('is-invalid');
                const err = djCard.querySelector('.field-error');
                if (err) err.classList.remove('visible');
            }
        });
    }

    const tieneOtroApoderadoSel = document.getElementById('tiene_otro_apoderado');
    const grupoApoderadoPrincipal = document.getElementById('grupoApoderadoPrincipal');
    const apoderadoPrincipalSel = document.getElementById('apoderado_principal');
    const bloqueOtroApoderado = document.getElementById('bloqueOtroApoderado');
    const otroReqIds = [
        'otro_apoderado_parentesco',
        'otro_apoderado_nombres',
        'otro_apoderado_apellidos',
        'otro_apoderado_tipo_doc',
        'otro_apoderado_num_doc',
        'otro_apoderado_celular',
        'otro_apoderado_email',
    ];

    function syncApoderadoToggle() {
        if (!tieneOtroApoderadoSel) return;
        const esOtro = tieneOtroApoderadoSel.value === 'Si';
        if (bloqueOtroApoderado) bloqueOtroApoderado.style.display = esOtro ? 'block' : 'none';
        if (grupoApoderadoPrincipal) grupoApoderadoPrincipal.style.display = esOtro ? 'none' : '';
        if (apoderadoPrincipalSel) {
            if (esOtro) {
                apoderadoPrincipalSel.removeAttribute('data-required');
                apoderadoPrincipalSel.classList.remove('is-invalid');
            } else {
                apoderadoPrincipalSel.setAttribute('data-required', 'true');
            }
        }
        otroReqIds.forEach((id) => {
            const el = document.getElementById(id);
            if (!el) return;
            if (esOtro) {
                el.setAttribute('data-required', 'true');
            } else {
                el.removeAttribute('data-required');
                el.classList.remove('is-invalid');
            }
        });
    }

    if (tieneOtroApoderadoSel) {
        tieneOtroApoderadoSel.addEventListener('change', syncApoderadoToggle);
        syncApoderadoToggle();
    }

    function validateForm() {
        const missingItems = [];
        const requiredFields = form.querySelectorAll('[data-required="true"]');

        requiredFields.forEach((field) => {
            if (!field.value || !field.value.trim()) {
                showFieldError(field, 'Este campo es obligatorio.');
                missingItems.push(`Dato faltante: ${getFieldLabelText(field)}`);
            }
        });

        const emailCheckIds = ['padre_email', 'madre_email'];
        if (tieneOtroApoderadoSel && tieneOtroApoderadoSel.value === 'Si') {
            emailCheckIds.push('otro_apoderado_email');
        }
        emailCheckIds.forEach((eid) => {
            const ef = document.getElementById(eid);
            if (ef && ef.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ef.value.trim())) {
                showFieldError(ef, 'Ingrese un correo electrónico válido.');
                missingItems.push(`Correo electrónico válido (${getFieldLabelText(ef)})`);
            }
        });

        // Validar longitud exacta de documentos según tipo seleccionado
        document.querySelectorAll('[data-doc-type]').forEach((docInput) => {
            const val = docInput.value.trim();
            if (!val) return;
            const typeSel = document.getElementById(docInput.dataset.docType);
            const docType = typeSel ? typeSel.value : 'DNI';
            const rule = DOC_RULES[docType] || DOC_RULES.DNI;
            if (!/^\d+$/.test(val) || val.length !== rule.len) {
                showFieldError(docInput, `El ${docType} debe tener exactamente ${rule.len} dígitos numéricos.`);
                missingItems.push(`${getFieldLabelText(docInput)} (${rule.len} dígitos numéricos)`);
            }
        });

        // Validar celulares de 9 dígitos
        document.querySelectorAll('[data-filter="phone"]').forEach((ph) => {
            const val = ph.value.trim();
            if (!val) return;
            if (!/^\d{9}$/.test(val)) {
                showFieldError(ph, 'El celular debe tener 9 dígitos numéricos.');
                missingItems.push(`${getFieldLabelText(ph)} (9 dígitos)`);
            }
        });

        // Validar documentos del expediente según corresponda
        document.querySelectorAll('.doc-file-input').forEach((docInput) => {
            if (docInput.dataset.docRequired !== 'true') return;
            const card = docInput.closest('.doc-item');
            if (!docInput.files || docInput.files.length === 0) {
                card.classList.add('is-invalid');
                const err = card.querySelector('.field-error');
                if (err) err.classList.add('visible');
                missingItems.push(`Documento faltante: ${getDocTitleText(docInput)}`);
            }
        });

        if (djCheck && !djCheck.checked) {
            if (djCard) {
                djCard.classList.add('is-invalid');
                const err = djCard.querySelector('.field-error');
                if (err) err.classList.add('visible');
            }
            missingItems.push('Aceptar la Declaración Jurada de veracidad');
        }

        if (!brochureCheck.checked) {
            brochureCard.classList.add('is-invalid');
            const err = brochureCard.querySelector('.field-error');
            if (err) err.classList.add('visible');
            missingItems.push('Confirmar que ha leído y acepta el Brochure del Proceso de Admisión');
        }

        if (!fileInput.files || fileInput.files.length === 0) {
            showFieldError(uploadZone, 'Debe adjuntar el comprobante de pago por derecho de postulación.');
            missingItems.push('Documento faltante: Comprobante de pago (Derecho de Postulación)');
        }

        return {
            valid: missingItems.length === 0,
            missingItems,
        };
    }

    function renderMissingAlert(missingItems) {
        formAlert.innerHTML = '';
        formAlert.className = 'alert-banner error';

        const title = document.createElement('div');
        title.className = 'alert-banner-title';
        title.textContent = '¡Casi listo! Antes de enviar su postulación, por favor complete lo siguiente:';
        formAlert.appendChild(title);

        const list = document.createElement('ul');
        list.className = 'alert-banner-list';
        missingItems.forEach((item) => {
            const li = document.createElement('li');
            li.textContent = item;
            list.appendChild(li);
        });
        formAlert.appendChild(list);
    }

    function openConfirmModal() {
        const pNom = document.getElementById('postulante_nombres').value.trim();
        const pApe = document.getElementById('postulante_apellidos').value.trim();
        const nivel = nivelSelect.value;
        const grado = gradoSelect.value;
        const anio = document.getElementById('anio_lectivo').value;
        let ppffNom = '';
        let ppffApe = '';
        let ppffPar = '';
        let celular = '';
        let email = '';

        if (tieneOtroApoderadoSel && tieneOtroApoderadoSel.value === 'Si') {
            ppffNom = document.getElementById('otro_apoderado_nombres').value.trim();
            ppffApe = document.getElementById('otro_apoderado_apellidos').value.trim();
            ppffPar = document.getElementById('otro_apoderado_parentesco').value.trim() || 'Apoderado legal';
            celular = document.getElementById('otro_apoderado_celular').value.trim();
            email = document.getElementById('otro_apoderado_email').value.trim();
        } else if (apoderadoPrincipalSel && apoderadoPrincipalSel.value === 'Padre') {
            ppffNom = document.getElementById('padre_nombres').value.trim();
            ppffApe = document.getElementById('padre_apellidos').value.trim();
            ppffPar = 'Padre';
            celular = document.getElementById('padre_celular').value.trim();
            email = document.getElementById('padre_email').value.trim();
        } else {
            ppffNom = document.getElementById('madre_nombres').value.trim();
            ppffApe = document.getElementById('madre_apellidos').value.trim();
            ppffPar = 'Madre';
            celular = document.getElementById('madre_celular').value.trim();
            email = document.getElementById('madre_email').value.trim();
        }

        let totalDocs = 0;
        document.querySelectorAll('.doc-file-input').forEach((inp) => {
            if (inp.files) totalDocs += inp.files.length;
        });

        document.getElementById('confirmPostulante').textContent = `${pNom} ${pApe}`;
        document.getElementById('confirmNivelGrado').textContent = `${nivel} - ${grado} (${anio})`;
        document.getElementById('confirmPpff').textContent = `${ppffNom} ${ppffApe} (${ppffPar})`;
        document.getElementById('confirmContacto').textContent = `${celular} · ${email}`;
        document.getElementById('confirmDocsCount').textContent = `${totalDocs} archivo(s) adjunto(s)`;
        document.getElementById('confirmComprobante').textContent = fileInput.files[0]?.name || '-';

        confirmModal.classList.add('open');
    }

    closeConfirmBtns.forEach((btn) => {
        btn.addEventListener('click', () => confirmModal.classList.remove('open'));
    });

    confirmModal.addEventListener('click', (e) => {
        if (e.target === confirmModal) {
            confirmModal.classList.remove('open');
        }
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        formAlert.className = 'alert-banner';
        formAlert.innerHTML = '';

        const validation = validateForm();
        if (!validation.valid) {
            renderMissingAlert(validation.missingItems);
            formAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        openConfirmModal();
    });

    const UPLOAD_STAGES = [
        { pct: 15, text: 'Verificando los datos del postulante y del apoderado...' },
        { pct: 35, text: 'Creando su expediente digital en Católica School...' },
        { pct: 58, text: 'Subiendo comprobante de pago y documentos adjuntos...' },
        { pct: 76, text: 'Guardando respaldo seguro en la nube, casi terminamos...' },
        { pct: 90, text: 'Finalizando registro y generando código de seguimiento...' },
    ];

    let uploadStageTimer = null;

    function preventPageLeave(e) {
        e.preventDefault();
        e.returnValue = '';
    }

    function openUploadingModal() {
        let stageIdx = 0;
        uploadProgressFill.style.width = '8%';
        uploadStatusText.textContent = 'Preparando sus archivos...';
        uploadingModal.classList.add('open');
        window.addEventListener('beforeunload', preventPageLeave);

        uploadStageTimer = setInterval(() => {
            if (stageIdx < UPLOAD_STAGES.length) {
                uploadProgressFill.style.width = `${UPLOAD_STAGES[stageIdx].pct}%`;
                uploadStatusText.textContent = UPLOAD_STAGES[stageIdx].text;
                stageIdx += 1;
            }
        }, 3200);
    }

    function closeUploadingModal(success = false) {
        if (uploadStageTimer) {
            clearInterval(uploadStageTimer);
            uploadStageTimer = null;
        }
        window.removeEventListener('beforeunload', preventPageLeave);
        if (success) {
            uploadProgressFill.style.width = '100%';
            uploadStatusText.textContent = '¡Listo! Postulación registrada.';
        }
        uploadingModal.classList.remove('open');
    }

    confirmSendBtn.addEventListener('click', async () => {
        confirmSendBtn.disabled = true;
        submitBtn.disabled = true;
        const originalConfirmText = confirmSendBtn.textContent;
        confirmSendBtn.textContent = 'Enviando postulación...';

        confirmModal.classList.remove('open');
        openUploadingModal();

        try {
            const formData = new FormData(form);
            const response = await fetch('procesar_postulacion.php', {
                method: 'POST',
                body: formData,
            });

            const result = await response.json();

            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Ocurrió un error al registrar la postulación.');
            }

            closeUploadingModal(true);

            // Mostrar pantalla de éxito
            document.getElementById('resTrackingCode').textContent = result.data.codigo_seguimiento;
            document.getElementById('resPostulante').textContent = result.data.postulante;
            document.getElementById('resNivelGrado').textContent = result.data.nivel_grado;
            document.getElementById('resPpff').textContent = result.data.ppff;
            document.getElementById('resComprobante').textContent = result.data.comprobante_nombre;

            formContainer.style.display = 'none';
            successCard.classList.add('visible');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            closeUploadingModal(false);
            formAlert.className = 'alert-banner error';
            formAlert.textContent = err.message || 'No se pudo conectar con el servidor.';
            formAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } finally {
            confirmSendBtn.disabled = false;
            submitBtn.disabled = false;
            confirmSendBtn.textContent = originalConfirmText;
        }
    });

    newSubmissionBtn.addEventListener('click', () => {
        form.reset();
        updateGrados('');
        syncColegioDocs();
        syncSituacionLaboralDocs();
        document.querySelectorAll('.doc-selected-list').forEach((el) => {
            el.textContent = '';
        });
        removeFileBtn.click();
        updateDocsProgress();
        successCard.classList.remove('visible');
        formContainer.style.display = 'block';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
});
