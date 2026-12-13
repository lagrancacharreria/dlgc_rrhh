// Página "Gestión de Vacaciones": consulta de saldo por ciclo aniversario y ajustes manuales.
(function () {
    let empleadosDisponibles = [];

    document.addEventListener('DOMContentLoaded', () => {
        const idEmpleadoInput = document.getElementById('vacaciones-empleado');
        const buscarEmpleado = document.getElementById('vacaciones-empleado-buscar');
        const resultadosEmpleados = document.getElementById('vacaciones-empleado-resultados');
        const contenedorBusqueda = buscarEmpleado ? buscarEmpleado.closest('.vac-empleado-selectores') : null;
        const form = document.getElementById('vacaciones-ajuste-form');
        if (!idEmpleadoInput || !buscarEmpleado || !resultadosEmpleados) return;

        cargarEmpleados();

        buscarEmpleado.addEventListener('input', () => {
            if (idEmpleadoInput.value) {
                idEmpleadoInput.value = '';
                idEmpleadoInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            renderizarOpcionesEmpleados(buscarEmpleado.value);
        });

        buscarEmpleado.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' && !resultadosEmpleados.hidden) {
                const primeraOpcion = resultadosEmpleados.querySelector('.vac-empleado-opcion');
                if (primeraOpcion) {
                    event.preventDefault();
                    primeraOpcion.focus();
                }
            } else if (event.key === 'Escape') {
                ocultarResultadosEmpleados(buscarEmpleado, resultadosEmpleados);
            }
        });

        resultadosEmpleados.addEventListener('click', (event) => {
            const opcion = event.target.closest('.vac-empleado-opcion');
            if (!opcion) return;
            seleccionarEmpleado(opcion.dataset.id, buscarEmpleado, idEmpleadoInput, resultadosEmpleados);
        });

        resultadosEmpleados.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                ocultarResultadosEmpleados(buscarEmpleado, resultadosEmpleados);
                buscarEmpleado.focus();
                return;
            }

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            const opciones = Array.from(resultadosEmpleados.querySelectorAll('.vac-empleado-opcion'));
            const indiceActual = opciones.indexOf(document.activeElement);
            const siguiente = event.key === 'ArrowDown'
                ? Math.min(indiceActual + 1, opciones.length - 1)
                : Math.max(indiceActual - 1, 0);
            if (event.key === 'ArrowUp' && indiceActual === 0) {
                event.preventDefault();
                buscarEmpleado.focus();
            } else if (opciones[siguiente]) {
                event.preventDefault();
                opciones[siguiente].focus();
            }
        });

        idEmpleadoInput.addEventListener('change', () => {
            actualizarEnlacesExportacion(idEmpleadoInput.value);
            if (idEmpleadoInput.value) {
                cargarSaldo(idEmpleadoInput.value);
            } else {
                limpiarSeleccionEmpleado();
            }
        });

        document.addEventListener('click', (event) => {
            if (contenedorBusqueda && !contenedorBusqueda.contains(event.target)) {
                ocultarResultadosEmpleados(buscarEmpleado, resultadosEmpleados);
            }
        });

        limpiarSeleccionEmpleado();

        if (form) {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                registrarAjuste();
            });
        }
    });

    function formatearFechaDisplay(iso) {
        if (!iso) return '';
        const partes = String(iso).split('-');
        if (partes.length !== 3) return '';
        return partes[2] + '/' + partes[1] + '/' + partes[0];
    }

    function actualizarLimitesFechaAjuste(saldo) {
        const wrapper = document.querySelector('.date-picker[data-target="vacaciones-fecha-ajuste"]');
        const inputFecha = document.getElementById('vacaciones-fecha-ajuste');
        const inputFechaDisplay = document.getElementById('vacaciones-fecha-ajuste-display');
        const ayuda = document.getElementById('vacaciones-fecha-ajuste-ayuda');
        if (!inputFecha || !inputFechaDisplay) return;

        if (!saldo) {
            inputFecha.disabled = true;
            inputFechaDisplay.disabled = true;
            if (wrapper) {
                wrapper.removeAttribute('data-min');
                wrapper.removeAttribute('data-max');
            }
            if (ayuda) ayuda.textContent = 'Sin ciclo vigente: este empleado aún no puede recibir ajustes.';
            inputFechaDisplay.value = formatearFechaDisplay(inputFecha.value);
            return;
        }

        inputFecha.disabled = false;
        inputFechaDisplay.disabled = false;
        if (wrapper) {
            wrapper.setAttribute('data-min', saldo.periodo_inicio);
            wrapper.setAttribute('data-max', saldo.periodo_fin);
        }
        if (inputFecha.value < saldo.periodo_inicio || inputFecha.value > saldo.periodo_fin) {
            const hoy = new Date().toISOString().slice(0, 10);
            inputFecha.value = (hoy >= saldo.periodo_inicio && hoy <= saldo.periodo_fin) ? hoy : saldo.periodo_inicio;
        }
        inputFechaDisplay.value = formatearFechaDisplay(inputFecha.value);
        if (ayuda) ayuda.textContent = `Debe estar dentro del ciclo vigente: ${saldo.periodo_inicio} a ${saldo.periodo_fin}.`;
    }

    function actualizarEnlacesExportacion(idEmpleado) {
        const enlaceExcel = document.getElementById('vacaciones-exportar-empleado-excel');
        const enlacePdf = document.getElementById('vacaciones-exportar-empleado-pdf');
        if (!enlaceExcel || !enlacePdf) return;

        if (!idEmpleado) {
            enlaceExcel.hidden = true;
            enlacePdf.hidden = true;
            return;
        }

        enlaceExcel.href = '/app/vacaciones_reporte.php?formato=excel&id_empleado=' + encodeURIComponent(idEmpleado);
        enlacePdf.href = '/app/vacaciones_reporte.php?formato=pdf&id_empleado=' + encodeURIComponent(idEmpleado);
        enlaceExcel.hidden = false;
        enlacePdf.hidden = false;
    }

    function normalizarBusqueda(texto) {
        return String(texto)
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase('es');
    }

    function renderizarOpcionesEmpleados(filtro) {
        const buscarEmpleado = document.getElementById('vacaciones-empleado-buscar');
        const estadoResultados = document.getElementById('vacaciones-empleado-resultados');
        if (!buscarEmpleado || !estadoResultados) return;

        const termino = normalizarBusqueda(filtro.trim());
        estadoResultados.replaceChildren();
        if (!termino) {
            ocultarResultadosEmpleados(buscarEmpleado, estadoResultados);
            return;
        }

        const empleadosFiltrados = empleadosDisponibles.filter((emp) => {
            const nombre = `${emp.primer_nombre} ${emp.primer_apellido}`;
            return normalizarBusqueda(`${nombre} ${emp.id_usuario}`).includes(termino);
        });

        if (!empleadosFiltrados.length) {
            const vacio = document.createElement('div');
            vacio.className = 'vac-empleado-sin-resultados';
            vacio.textContent = 'No se encontraron empleados con ese nombre o documento.';
            estadoResultados.appendChild(vacio);
        } else {
            empleadosFiltrados.forEach((emp) => {
                const opcion = document.createElement('button');
                opcion.type = 'button';
                opcion.className = 'vac-empleado-opcion';
                opcion.setAttribute('role', 'option');
                opcion.dataset.id = emp.id_usuario;

                const nombre = document.createElement('span');
                nombre.textContent = `${emp.primer_nombre} ${emp.primer_apellido}`;
                const documento = document.createElement('small');
                documento.textContent = emp.id_usuario;
                opcion.append(nombre, documento);
                estadoResultados.appendChild(opcion);
            });
        }

        estadoResultados.hidden = false;
        buscarEmpleado.setAttribute('aria-expanded', 'true');
    }

    function seleccionarEmpleado(idEmpleado, buscarEmpleado, idEmpleadoInput, resultadosEmpleados) {
        const empleado = empleadosDisponibles.find((emp) => emp.id_usuario === idEmpleado);
        if (!empleado) return;

        buscarEmpleado.value = `${empleado.primer_nombre} ${empleado.primer_apellido} (${empleado.id_usuario})`;
        idEmpleadoInput.value = empleado.id_usuario;
        ocultarResultadosEmpleados(buscarEmpleado, resultadosEmpleados);
        idEmpleadoInput.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function ocultarResultadosEmpleados(buscarEmpleado, resultadosEmpleados) {
        resultadosEmpleados.hidden = true;
        buscarEmpleado.setAttribute('aria-expanded', 'false');
    }

    function limpiarSeleccionEmpleado() {
        const resumen = document.getElementById('vacaciones-saldo-resumen');
        const listaAjustes = document.getElementById('vacaciones-ajustes-lista');
        const wrapper = document.querySelector('.date-picker[data-target="vacaciones-fecha-ajuste"]');
        const inputFecha = document.getElementById('vacaciones-fecha-ajuste');
        const inputFechaDisplay = document.getElementById('vacaciones-fecha-ajuste-display');
        const ayuda = document.getElementById('vacaciones-fecha-ajuste-ayuda');

        if (resumen) resumen.innerHTML = '';
        if (listaAjustes) listaAjustes.innerHTML = '';
        if (inputFecha) inputFecha.disabled = true;
        if (inputFechaDisplay) inputFechaDisplay.disabled = true;
        if (wrapper) {
            wrapper.removeAttribute('data-min');
            wrapper.removeAttribute('data-max');
        }
        if (ayuda) ayuda.textContent = 'Selecciona un empleado para habilitar la fecha.';
    }

    function cargarEmpleados() {
        fetch('/app/vacaciones_saldo.php?accion=empleados', { credentials: 'same-origin' })
            .then((response) => response.json())
            .then((data) => {
                if (!data.success) {
                    alert(data.message || 'No se pudo cargar la lista de empleados.');
                    return;
                }
                if (!data.empleados.length) {
                    alert('No hay empleados con ficha activa en t_empleados (créalos desde el módulo Empleados).');
                    return;
                }
                empleadosDisponibles = data.empleados;
                renderizarOpcionesEmpleados('');
            })
            .catch(() => {
                alert('Error de conexión al cargar la lista de empleados.');
            });
    }

    function cargarSaldo(idEmpleado) {
        const resumen = document.getElementById('vacaciones-saldo-resumen');
        const listaAjustes = document.getElementById('vacaciones-ajustes-lista');
        resumen.innerHTML = '<p class="vac-cycle">Cargando...</p>';
        listaAjustes.innerHTML = '';

        fetch('/app/vacaciones_saldo.php?id_empleado=' + encodeURIComponent(idEmpleado), {
            credentials: 'same-origin'
        })
            .then((response) => response.json())
            .then((data) => {
                if (!data.success) {
                    resumen.innerHTML = '<div class="vac-empty">' + (data.message || 'No se pudo cargar el saldo.') + '</div>';
                    return;
                }
                renderSaldo(resumen, data.saldo);
                renderAjustes(listaAjustes, data.ajustes || []);
            })
            .catch(() => {
                resumen.innerHTML = '<div class="vac-empty">Error de conexión al consultar el saldo.</div>';
            });
    }

    function renderSaldo(resumen, saldo) {
        if (!saldo || saldo.anios_servicio < 1) {
            resumen.innerHTML = '<div class="vac-empty">Este empleado aún no cumple su primer año de servicio; no ha causado vacaciones todavía.</div>';
            actualizarLimitesFechaAjuste(null);
            return;
        }

        actualizarLimitesFechaAjuste(saldo);

        const alerta = saldo.alerta_vencimiento_proximo
            ? `<div class="vac-alert">⚠ Le quedan ${saldo.dias_para_vencer} día(s) antes de perder el saldo no disfrutado en el próximo aniversario.</div>`
            : '';

        resumen.innerHTML = `
            <div class="vac-stats-grid">
                <div class="vac-stat">
                    <span class="vac-stat-label">Días causados</span>
                    <span class="vac-stat-value">${saldo.dias_causados}</span>
                </div>
                <div class="vac-stat">
                    <span class="vac-stat-label">Días disfrutados</span>
                    <span class="vac-stat-value">${saldo.dias_disfrutados}</span>
                </div>
                <div class="vac-stat vac-stat--highlight">
                    <span class="vac-stat-label">Saldo disponible</span>
                    <span class="vac-stat-value">${saldo.saldo_disponible}</span>
                </div>
            </div>
            <p class="vac-cycle">Ciclo vigente: ${saldo.periodo_inicio} a ${saldo.periodo_fin}</p>
            ${alerta}
        `;
    }

    function renderAjustes(contenedor, ajustes) {
        if (!ajustes.length) {
            contenedor.innerHTML = '<div class="vac-empty">Sin ajustes registrados para este empleado.</div>';
            return;
        }

        const puedeEliminar = document.body.dataset.puedeEliminar === '1';
        const puedeRestaurar = document.body.dataset.puedeRestaurar === '1';

        contenedor.innerHTML = '';
        ajustes.forEach((aj) => {
            const card = document.createElement('div');
            card.className = 'vac-item';
            const botonAccion = aj.activo
                ? (puedeEliminar ? `<button type="button" class="vac-btn vac-btn-outline btn-anular-ajuste" data-id="${aj.id_ajuste}">Anular</button>` : '')
                : (puedeRestaurar ? `<button type="button" class="vac-btn vac-btn-outline btn-restaurar-ajuste" data-id="${aj.id_ajuste}">Restaurar</button>` : '');
            card.innerHTML = `
                <div class="vac-item-header">
                    <span class="vac-item-dias">${aj.dias_ajuste > 0 ? '+' : ''}${aj.dias_ajuste} día(s) · ${aj.fecha_ajuste}</span>
                    <span class="vac-badge ${aj.activo ? 'vac-badge--activo' : 'vac-badge--anulado'}">${aj.activo ? 'Activo' : 'Anulado'}</span>
                </div>
                <p class="vac-item-motivo">${aj.motivo}</p>
                <div class="vac-item-meta">
                    <span>Registrado por: ${aj.usr_insert}</span>
                    <span>Fecha registro: ${aj.fec_insert}</span>
                </div>
                ${botonAccion ? `<div class="vac-item-actions">${botonAccion}</div>` : ''}
            `;
            contenedor.appendChild(card);
        });

        contenedor.querySelectorAll('.btn-anular-ajuste').forEach((btn) => {
            btn.addEventListener('click', () => anularAjuste(btn));
        });
        contenedor.querySelectorAll('.btn-restaurar-ajuste').forEach((btn) => {
            btn.addEventListener('click', () => restaurarAjuste(btn));
        });
    }

    function restaurarAjuste(btn) {
        const idEmpleadoInput = document.getElementById('vacaciones-empleado');
        const formData = new FormData();
        formData.append('id_ajuste', btn.dataset.id);
        formData.append('csrf_token', document.body.dataset.csrf);

        btn.disabled = true;
        fetch('/app/vacaciones_ajuste_restaurar.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then((response) => response.json())
            .then((data) => {
                if (!data.success) {
                    alert(data.message || 'No se pudo restaurar el ajuste.');
                    btn.disabled = false;
                    return;
                }
                cargarSaldo(idEmpleadoInput.value);
            })
            .catch(() => {
                alert('Error de conexión al restaurar el ajuste.');
                btn.disabled = false;
            });
    }

    function anularAjuste(btn) {
        if (!window.confirm('¿Anular este ajuste?')) return;

        const idEmpleadoInput = document.getElementById('vacaciones-empleado');
        const formData = new FormData();
        formData.append('id_ajuste', btn.dataset.id);
        formData.append('csrf_token', document.body.dataset.csrf);

        btn.disabled = true;
        fetch('/app/vacaciones_ajuste_anular.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then((response) => response.json())
            .then((data) => {
                if (!data.success) {
                    alert(data.message || 'No se pudo anular el ajuste.');
                    btn.disabled = false;
                    return;
                }
                cargarSaldo(idEmpleadoInput.value);
            })
            .catch(() => {
                alert('Error de conexión al anular el ajuste.');
                btn.disabled = false;
            });
    }

    function registrarAjuste() {
        const idEmpleadoInput = document.getElementById('vacaciones-empleado');
        const feedback = document.getElementById('vacaciones-ajuste-feedback');
        const idEmpleado = idEmpleadoInput.value;

        feedback.textContent = '';
        feedback.className = 'vac-feedback';

        if (!idEmpleado) {
            feedback.textContent = 'Selecciona un empleado primero.';
            feedback.className = 'vac-feedback error';
            return;
        }

        const diasARestar = Number(document.getElementById('vacaciones-dias-ajuste').value);

        const formData = new FormData();
        formData.append('id_empleado', idEmpleado);
        // El usuario ingresa cuántos días restar (positivo); el backend guarda el ajuste en negativo.
        formData.append('dias_ajuste', String(-Math.abs(diasARestar)));
        formData.append('fecha_ajuste', document.getElementById('vacaciones-fecha-ajuste').value);
        formData.append('motivo', document.getElementById('vacaciones-motivo').value);
        formData.append('csrf_token', document.body.dataset.csrf);

        fetch('/app/vacaciones_ajuste_insertar.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then((response) => response.json())
            .then((data) => {
                feedback.textContent = data.message || '';
                feedback.className = 'vac-feedback ' + (data.success ? 'success' : 'error');
                if (data.success) {
                    document.getElementById('vacaciones-ajuste-form').reset();
                    document.getElementById('vacaciones-fecha-ajuste').value = new Date().toISOString().slice(0, 10);
                    const inputFechaDisplay = document.getElementById('vacaciones-fecha-ajuste-display');
                    if (inputFechaDisplay) {
                        inputFechaDisplay.value = formatearFechaDisplay(document.getElementById('vacaciones-fecha-ajuste').value);
                    }
                    cargarSaldo(idEmpleado);
                }
            })
            .catch(() => {
                feedback.textContent = 'Error de conexión al registrar el ajuste.';
                feedback.className = 'vac-feedback error';
            });
    }
})();
