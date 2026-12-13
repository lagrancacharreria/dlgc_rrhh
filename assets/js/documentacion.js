// Módulo Documentación (31): registro y listado de documentos del empleado en sesión.
// Solo VER e INSERTAR: el frontend no ofrece edición ni eliminación.
(function () {
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById('doc-modal');
        const btnNuevo = document.getElementById('doc-btn-nuevo');
        const btnCerrar = document.getElementById('doc-modal-cerrar');
        const btnCancelar = document.getElementById('doc-modal-cancelar');
        const btnGuardar = document.getElementById('doc-btn-guardar');
        const form = document.getElementById('doc-form');
        const alertas = document.getElementById('doc-alertas');
        const alertasModal = document.getElementById('doc-modal-alertas');
        const listaAprobados = document.getElementById('doc-aprobados-lista');
        const contadorAprobados = document.getElementById('doc-aprobados-contador');
        const carga = document.getElementById('doc-carga');
        const cargaPanel = carga ? carga.querySelector('.doc-carga-panel') : null;
        const cargaTitulo = document.getElementById('doc-carga-titulo');
        const cargaMensaje = document.getElementById('doc-carga-mensaje');
        const cargaArchivo = document.getElementById('doc-carga-archivo');
        const cargaEstado = document.getElementById('doc-carga-estado');
        const cargaPorcentaje = document.getElementById('doc-carga-porcentaje');
        const cargaProgreso = document.getElementById('doc-carga-progreso');
        const cargaBarra = document.getElementById('doc-carga-progreso-barra');
        const cargaSpinner = carga ? carga.querySelector('.doc-carga-spinner') : null;
        const cargaCheck = document.getElementById('doc-carga-check');
        const dashboard = document.querySelector('.dashboard-container');

        const csrf = document.body.dataset.csrf || '';
        const duracionMinimaCarga = 650;
        let subidaEnCurso = false;
        let inicioCarga = 0;

        if (!modal || !btnNuevo || !form) {
            return;
        }

        btnNuevo.addEventListener('click', abrirModal);
        [btnCerrar, btnCancelar].forEach((btn) => {
            if (btn) btn.addEventListener('click', cerrarModal);
        });

        modal.addEventListener('click', (event) => {
            if (event.target === modal) cerrarModal();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) cerrarModal();
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            guardarDocumento();
        });

        if (listaAprobados) {
            listaAprobados.addEventListener('click', (event) => {
                const boton = event.target.closest('.doc-carpeta-toggle');
                if (!boton) return;

                const carpeta = boton.closest('.doc-carpeta');
                const contenido = carpeta ? carpeta.querySelector('.doc-carpeta-contenido') : null;
                if (!contenido) return;

                const abierta = boton.getAttribute('aria-expanded') === 'true';
                boton.setAttribute('aria-expanded', abierta ? 'false' : 'true');
                contenido.hidden = abierta;
            });
        }

        cargarLista();

        function abrirModal() {
            form.reset();
            limpiarAlertasModal();
            modal.hidden = false;
            const titulo = document.getElementById('doc-titulo');
            if (titulo) titulo.focus();
        }

        function cerrarModal() {
            if (subidaEnCurso) return;
            modal.hidden = true;
        }

        function mostrarAlerta(mensaje, ok) {
            const mostrarEnModal = !modal.hidden && alertasModal;
            const contenedor = mostrarEnModal ? alertasModal : alertas;
            if (!contenedor) return;
            contenedor.hidden = false;
            contenedor.textContent = '';
            const div = document.createElement('div');
            div.className = 'doc-alerta ' + (ok ? 'doc-alerta-ok' : 'doc-alerta-error');
            div.textContent = mensaje;
            contenedor.appendChild(div);
            if (mostrarEnModal) return;
            window.setTimeout(() => {
                div.remove();
                if (contenedor.children.length === 0) contenedor.hidden = true;
            }, 6000);
        }

        function limpiarAlertasModal() {
            if (!alertasModal) return;
            alertasModal.textContent = '';
            alertasModal.hidden = true;
        }

        function guardarDocumento() {
            const archivoInput = document.getElementById('doc-archivo');

            if (subidaEnCurso) return;
            limpiarAlertasModal();
            const campoInvalido = Array.from(form.elements).find((campo) =>
                typeof campo.checkValidity === 'function' && !campo.checkValidity()
            );
            if (campoInvalido) {
                mostrarAlerta(campoInvalido.validationMessage || 'Revisa los campos obligatorios.', false);
                campoInvalido.focus();
                return;
            }

            if (!archivoInput || !archivoInput.files || archivoInput.files.length === 0) {
                mostrarAlerta('Adjunta el archivo del documento (JPG, PNG, WebP o PDF, máximo 10 MB).', false);
                return;
            }

            if (archivoInput.files[0].size > 10 * 1024 * 1024) {
                mostrarAlerta('El archivo supera el tamaño máximo permitido (10 MB).', false);
                archivoInput.focus();
                return;
            }

            const datos = new FormData(form);
            if (csrf) datos.set('csrf_token', csrf);
            const archivo = archivoInput.files[0];
            const xhr = new XMLHttpRequest();

            iniciarCarga(archivo);
            if (btnGuardar) btnGuardar.disabled = true;
            [btnCerrar, btnCancelar].forEach((btn) => {
                if (btn) btn.disabled = true;
            });

            xhr.open('POST', '/app/doc_guardar.php');
            xhr.withCredentials = true;
            xhr.upload.addEventListener('progress', (event) => {
                if (!event.lengthComputable) return;
                actualizarProgreso(Math.round((event.loaded / event.total) * 100));
            });
            xhr.upload.addEventListener('load', mostrarProcesamiento);
            xhr.addEventListener('load', () => {
                let data;
                try {
                    data = JSON.parse(xhr.responseText);
                } catch (error) {
                    esperarCargaMinima(() => {
                        finalizarCarga();
                        mostrarAlerta('Respuesta inválida del servidor. Inténtalo de nuevo.', false);
                    });
                    return;
                }

                if (data.success) {
                    esperarCargaMinima(() => {
                        mostrarCargaCompletada();
                        window.setTimeout(() => {
                            finalizarCarga();
                            cerrarModal();
                            mostrarAlerta(data.message || 'Documento registrado correctamente y enviado a aprobación.', true);
                            btnNuevo.focus();
                            cargarLista();
                        }, 900);
                    });
                } else {
                    esperarCargaMinima(() => {
                        finalizarCarga();
                        mostrarAlerta(data.message || 'No se pudo registrar el documento.', false);
                        // El token de Turnstile es de un solo uso; se reinicia para reintentar.
                        if (typeof window.turnstile !== 'undefined' && typeof window.turnstile.reset === 'function') {
                            window.turnstile.reset();
                        }
                        if (btnGuardar) btnGuardar.focus();
                    });
                }
            });
            xhr.addEventListener('error', () => {
                esperarCargaMinima(() => {
                    finalizarCarga();
                    mostrarAlerta('No se pudo conectar con el servidor. Verifica tu conexión e inténtalo de nuevo.', false);
                    if (btnGuardar) btnGuardar.focus();
                });
            });
            xhr.addEventListener('abort', () => {
                esperarCargaMinima(() => {
                    finalizarCarga();
                    mostrarAlerta('La subida se interrumpió antes de completarse. Inténtalo de nuevo.', false);
                    if (btnGuardar) btnGuardar.focus();
                });
            });
            xhr.send(datos);
        }

        function iniciarCarga(archivo) {
            subidaEnCurso = true;
            inicioCarga = Date.now();
            carga.hidden = false;
            cargaTitulo.textContent = 'Subiendo tu documento';
            cargaSpinner.hidden = false;
            cargaCheck.hidden = true;
            cargaArchivo.textContent = archivo.name + ' · ' + formatearTamano(archivo.size);
            cargaMensaje.textContent = 'Estamos enviando el archivo. Mantén esta página abierta.';
            cargaEstado.textContent = 'Subiendo archivo...';
            cargaPorcentaje.textContent = '0%';
            cargaProgreso.setAttribute('aria-valuenow', '0');
            cargaProgreso.removeAttribute('aria-valuetext');
            cargaProgreso.classList.remove('doc-carga-progreso-indeterminado');
            cargaBarra.style.width = '0%';
            cargaPanel.focus();
            if (dashboard) dashboard.inert = true;
            modal.inert = true;
            window.addEventListener('beforeunload', protegerCargaActiva);
        }

        function esperarCargaMinima(callback) {
            const restante = Math.max(0, duracionMinimaCarga - (Date.now() - inicioCarga));
            window.setTimeout(callback, restante);
        }

        function mostrarCargaCompletada() {
            cargaTitulo.textContent = '¡Documento recibido!';
            cargaMensaje.textContent = 'Se registró correctamente y quedó pendiente de aprobación.';
            cargaEstado.textContent = 'Registro completado';
            cargaPorcentaje.textContent = 'Listo';
            cargaProgreso.classList.remove('doc-carga-progreso-indeterminado');
            cargaProgreso.classList.add('doc-carga-progreso-completado');
            cargaProgreso.setAttribute('aria-valuenow', '100');
            cargaProgreso.setAttribute('aria-valuetext', 'Registro completado');
            cargaBarra.style.width = '100%';
            cargaSpinner.hidden = true;
            cargaCheck.hidden = false;
        }

        function actualizarProgreso(porcentaje) {
            cargaBarra.style.width = porcentaje + '%';
            cargaPorcentaje.textContent = porcentaje + '%';
            cargaProgreso.setAttribute('aria-valuenow', String(porcentaje));
            cargaEstado.textContent = 'Subiendo archivo...';
            cargaProgreso.setAttribute('aria-valuetext', porcentaje + '% enviado');
        }

        function mostrarProcesamiento() {
            cargaMensaje.textContent = 'El archivo llegó. Ahora lo estamos validando, optimizando y guardando.';
            cargaEstado.textContent = 'Procesando documento en el servidor...';
            cargaPorcentaje.textContent = 'En proceso';
            cargaProgreso.classList.add('doc-carga-progreso-indeterminado');
            cargaProgreso.removeAttribute('aria-valuenow');
            cargaProgreso.setAttribute('aria-valuetext', 'Archivo recibido; procesamiento en curso');
        }

        function finalizarCarga() {
            subidaEnCurso = false;
            carga.hidden = true;
            if (dashboard) dashboard.inert = false;
            modal.inert = false;
            window.removeEventListener('beforeunload', protegerCargaActiva);
            cargaProgreso.classList.remove('doc-carga-progreso-completado');
            if (btnGuardar) btnGuardar.disabled = false;
            [btnCerrar, btnCancelar].forEach((btn) => {
                if (btn) btn.disabled = false;
            });
        }

        function protegerCargaActiva(event) {
            if (!subidaEnCurso) return;
            event.preventDefault();
            event.returnValue = '';
        }

        function formatearTamano(bytes) {
            if (bytes < 1024 * 1024) return Math.max(1, Math.round(bytes / 1024)) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        function cargarLista() {
            fetch('/app/doc_listar.php', { credentials: 'same-origin', cache: 'no-store' })
                .then((r) => r.json().catch(() => ({ success: false, message: 'Respuesta inválida del servidor.' })))
                .then((data) => {
                    if (!data.success) {
                        mostrarEstadoAprobados('No se pudieron cargar tus archivos aprobados.');
                        mostrarAlerta(data.message || 'No se pudo cargar la lista.', false);
                        return;
                    }
                    renderizarLista(data.documentos || []);
                })
                .catch(() => {
                    mostrarEstadoAprobados('No se pudieron cargar tus archivos aprobados.');
                    mostrarAlerta('No se pudo conectar con el servidor.', false);
                });
        }

        function renderizarLista(documentos) {
            const tbody = document.getElementById('doc-tbody');
            const contador = document.getElementById('doc-contador');
            renderizarAprobados(documentos);
            if (!tbody) return;

            tbody.textContent = '';
            if (contador) contador.textContent = documentos.length + ' registro(s)';

            if (documentos.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 5;
                td.className = 'doc-empty';
                td.textContent = 'Aún no tienes documentos registrados.';
                tr.appendChild(td);
                tbody.appendChild(tr);
                return;
            }

            documentos.forEach((doc) => {
                const tr = document.createElement('tr');

                tr.appendChild(celda(doc.tipo_documento || 'N/A'));
                tr.appendChild(celda(doc.titulo || 'N/A'));

                const tdEstado = celda('');
                const badge = document.createElement('span');
                const estadoArchivo = doc.ultima_version_estado || doc.estado || 'ACTIVO';
                badge.className = 'doc-badge doc-badge-' + String(estadoArchivo).toLowerCase();
                badge.textContent = estadoArchivo === 'PENDIENTE'
                    ? 'PENDIENTE DE APROBACIÓN'
                    : estadoArchivo;
                tdEstado.appendChild(badge);
                tr.appendChild(tdEstado);

                const tdArchivo = celda('');
                if (doc.archivo_actual) {
                    const cont = document.createElement('span');
                    cont.className = 'doc-archivo';
                    if (doc.id_version) {
                        const enlace = document.createElement('a');
                        enlace.className = 'doc-archivo-nombre doc-archivo-enlace';
                        enlace.href = '/app/gestor_descargar.php?id_version=' + encodeURIComponent(doc.id_version);
                        enlace.textContent = doc.archivo_actual;
                        enlace.title = doc.archivo_actual;
                        cont.appendChild(enlace);
                    } else {
                        const nombre = document.createElement('span');
                        nombre.className = 'doc-archivo-nombre';
                        nombre.textContent = doc.archivo_actual;
                        nombre.title = doc.archivo_actual;
                        cont.appendChild(nombre);
                    }
                    if (doc.numero_version != null) {
                        const bv = document.createElement('span');
                        bv.className = 'doc-badge doc-badge-vers';
                        bv.textContent = 'v' + doc.numero_version;
                        cont.appendChild(bv);
                    }
                    tdArchivo.appendChild(cont);
                }
                if (doc.ultima_version_estado === 'PENDIENTE' || doc.ultima_version_estado === 'RECHAZADO') {
                    const detalle = document.createElement('div');
                    detalle.className = 'doc-version-estado';
                    const archivo = document.createElement('span');
                    archivo.className = 'text-muted';
                    archivo.textContent = (doc.ultima_version_estado === 'RECHAZADO' ? 'Archivo rechazado: ' : 'Archivo enviado: ')
                        + (doc.ultima_version_archivo || '');
                    detalle.appendChild(archivo);
                    if (doc.ultima_version_estado === 'RECHAZADO' && doc.ultima_version_motivo_rechazo) {
                        const motivo = document.createElement('span');
                        motivo.className = 'doc-version-motivo';
                        motivo.textContent = 'Motivo: ' + doc.ultima_version_motivo_rechazo;
                        detalle.appendChild(motivo);
                    }
                    tdArchivo.appendChild(detalle);
                } else if (!doc.archivo_actual) {
                    const s = document.createElement('span');
                    s.className = 'text-muted';
                    s.textContent = 'Sin archivo';
                    tdArchivo.appendChild(s);
                }
                tr.appendChild(tdArchivo);

                tr.appendChild(celda(formatearFecha(doc.documento_fecha)));

                tbody.appendChild(tr);
            });
        }

        function renderizarAprobados(documentos) {
            if (!listaAprobados) return;

            const aprobados = documentos.filter((doc) =>
                doc.estado_aprobacion === 'APROBADO' && doc.id_version && doc.archivo_actual
            );
            if (contadorAprobados) {
                contadorAprobados.textContent = aprobados.length + (aprobados.length === 1 ? ' archivo' : ' archivos');
            }
            listaAprobados.textContent = '';

            if (aprobados.length === 0) {
                mostrarEstadoAprobados('Aún no tienes archivos aprobados. Aparecerán aquí cuando se aprueben.');
                return;
            }

            const grupos = new Map();
            aprobados.forEach((doc) => {
                const categoria = doc.tipo_documento || 'Sin categoría';
                if (!grupos.has(categoria)) grupos.set(categoria, []);
                grupos.get(categoria).push(doc);
            });

            Array.from(grupos.keys()).sort((a, b) => a.localeCompare(b, 'es')).forEach((categoria) => {
                const documentosCategoria = grupos.get(categoria).sort((a, b) =>
                    String(a.titulo || '').localeCompare(String(b.titulo || ''), 'es')
                );
                const carpeta = document.createElement('section');
                carpeta.className = 'doc-carpeta';

                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'doc-carpeta-toggle';
                boton.setAttribute('aria-expanded', 'true');
                const icono = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                icono.setAttribute('viewBox', '0 0 24 24');
                icono.setAttribute('aria-hidden', 'true');
                const iconoRuta = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                iconoRuta.setAttribute('d', 'M3 6.5A1.5 1.5 0 0 1 4.5 5H10l2 2h7.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z');
                iconoRuta.setAttribute('fill', 'currentColor');
                icono.appendChild(iconoRuta);
                boton.appendChild(icono);

                const nombre = document.createElement('span');
                nombre.className = 'doc-carpeta-nombre';
                nombre.textContent = categoria;
                boton.appendChild(nombre);

                const total = document.createElement('span');
                total.className = 'doc-carpeta-total';
                total.textContent = documentosCategoria.length + (documentosCategoria.length === 1 ? ' archivo' : ' archivos');
                boton.appendChild(total);
                carpeta.appendChild(boton);

                const contenido = document.createElement('div');
                contenido.className = 'doc-carpeta-contenido';
                documentosCategoria.forEach((doc) => {
                    const archivo = document.createElement('article');
                    archivo.className = 'doc-aprobado';

                    const detalle = document.createElement('div');
                    detalle.className = 'doc-aprobado-detalle';
                    const titulo = document.createElement('h4');
                    titulo.textContent = doc.titulo || 'Documento sin título';
                    const nombreArchivo = document.createElement('p');
                    nombreArchivo.className = 'doc-aprobado-nombre';
                    nombreArchivo.textContent = doc.archivo_actual;
                    const metadata = document.createElement('p');
                    metadata.className = 'doc-aprobado-meta';
                    metadata.textContent = (doc.numero_version != null ? 'Versión ' + doc.numero_version + ' · ' : '')
                        + 'Aprobado · ' + formatearFecha(doc.archivo_fecha || doc.documento_fecha);
                    detalle.append(titulo, nombreArchivo, metadata);
                    archivo.appendChild(detalle);

                    const descargar = document.createElement('a');
                    descargar.className = 'doc-btn doc-btn-outline doc-aprobado-descargar';
                    descargar.href = '/app/gestor_descargar.php?id_version=' + encodeURIComponent(doc.id_version);
                    descargar.textContent = 'Descargar';
                    descargar.setAttribute('aria-label', 'Descargar ' + (doc.archivo_actual || doc.titulo || 'documento'));
                    archivo.appendChild(descargar);
                    contenido.appendChild(archivo);
                });
                carpeta.appendChild(contenido);
                listaAprobados.appendChild(carpeta);
            });
        }

        function mostrarEstadoAprobados(mensaje) {
            if (!listaAprobados) return;
            listaAprobados.textContent = '';
            const estado = document.createElement('p');
            estado.className = 'doc-empty';
            estado.textContent = mensaje;
            listaAprobados.appendChild(estado);
            if (contadorAprobados) contadorAprobados.textContent = '0 archivos';
        }

        function celda(texto) {
            const td = document.createElement('td');
            td.textContent = texto;
            return td;
        }

        function formatearFecha(iso) {
            if (!iso) return 'N/A';
            const dt = new Date(String(iso).replace(' ', 'T'));
            if (Number.isNaN(dt.getTime())) return String(iso);
            return dt.toLocaleDateString('es-CO', { day: '2-digit', month: '2-digit', year: 'numeric' }) +
                ' ' +
                dt.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit', hour12: false });
        }
    });
})();
