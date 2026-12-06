(() => {
    'use strict';

    /* ------------------------------------------------------------
       Filtrado en tiempo real de reservas
       ------------------------------------------------------------ */
    const form = document.getElementById('filtrosReserva');
    const tbody = document.getElementById('reservasBody');
    const counter = document.getElementById('reservasVisibleCount');
    const countLabel = document.getElementById('reservasCountLabel');
    const clearLink = document.getElementById('limpiarFiltros');
    const statusPillButtons = document.querySelectorAll('[data-filter-status]');
    const statusInput = document.getElementById('filtroEstadoInput');

    let debounceTimer = null;
    let controller = null;
    let lastQuery = '';

    const buildParams = () => {
        const params = new URLSearchParams();
        params.set('tab', 'reservas');

        if (form) {
            new FormData(form).forEach((value, key) => {
                if (key === 'tab') {
                    return;
                }
                const text = String(value).trim();
                if (text !== '') {
                    params.set(key, text);
                }
            });
        }

        const activeStatusBtn = document.querySelector('.status-pill-btn.active');
        const activeStatus = (activeStatusBtn?.getAttribute('data-filter-status') ?? statusInput?.value ?? '').trim();
        if (activeStatus !== '') {
            params.set('estado', activeStatus);
        } else {
            params.delete('estado');
        }

        return params;
    };

    const updateHistory = (params) => {
        const url = new URL(window.location.href);
        const next = params.toString();
        url.search = next;
        window.history.replaceState({}, '', url);
        lastQuery = next;
    };

    const redirectToLogin = () => {
        window.location.href = 'login.php?inactivo=1';
    };

    const render = async (params, force = false) => {
        if (!tbody || !form) {
            return;
        }

        const query = params.toString();
        if (!force && query === lastQuery) {
            return;
        }

        controller?.abort();
        const activeController = new AbortController();
        controller = activeController;

        form.classList.add('filter-loading');
        tbody.classList.add('is-loading');

        try {
            const response = await fetch(`api/reservas.php?${query}`, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: activeController.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            });

            if (response.status === 401 || response.status === 419) {
                redirectToLogin();
                return;
            }

            if (!response.ok) {
                throw new Error('Respuesta no válida del servidor.');
            }

            const html = await response.text();
            const total = Number.parseInt(response.headers.get('X-Total-Count') || '0', 10);

            tbody.innerHTML = html;

            if (counter) {
                counter.textContent = String(Number.isNaN(total) ? 0 : total);
            }

            if (countLabel) {
                const hasFilters = [...params.keys()].some((key) => key !== 'tab');
                countLabel.textContent = hasFilters ? 'coincidencias' : 'registros';
            }

            updateHistory(params);
        } catch (error) {
            if (error?.name === 'AbortError') {
                return;
            }

            window.ubvToast?.('No fue posible actualizar el listado.', 'danger');
        } finally {
            if (controller === activeController) {
                form.classList.remove('filter-loading');
                tbody.classList.remove('is-loading');
            }
        }
    };

    const schedule = () => {
        if (!form) {
            return;
        }

        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => {
            render(buildParams());
        }, 160);
    };

    statusPillButtons.forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.preventDefault();
            const status = (btn.getAttribute('data-filter-status') || '').trim();
            if (statusInput) {
                statusInput.value = status;
            }
            statusPillButtons.forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');
            window.clearTimeout(debounceTimer);
            render(buildParams(), true);
        });
    });

    if (form && tbody) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            window.clearTimeout(debounceTimer);
            render(buildParams(), true);
        });

        form.querySelectorAll('input, select').forEach((field) => {
            const eventName = field.tagName === 'SELECT' ? 'change' : 'input';
            field.addEventListener(eventName, schedule);
        });

        clearLink?.addEventListener('click', (event) => {
            event.preventDefault();
            form.reset();
            form.querySelectorAll('input, select').forEach((field) => {
                field.value = '';
            });
            if (statusInput) {
                statusInput.value = '';
            }
            statusPillButtons.forEach((b) => {
                b.classList.toggle('active', (b.getAttribute('data-filter-status') || '') === '');
            });
            window.clearTimeout(debounceTimer);
            render(buildParams(), true);
        });
    }

    /* ------------------------------------------------------------
       Botón de creación según la pestaña activa
       ------------------------------------------------------------ */
    const createButton = document.getElementById('btnCrear');
    const createIcon = document.getElementById('btnCrearIcon');
    const createLabel = document.getElementById('btnCrearLabel');

    const syncCreateButton = (tabButton) => {
        if (!createButton || !tabButton) {
            return;
        }

        if (tabButton.hasAttribute('data-create-disabled')) {
            createButton.classList.add('d-none');
            createButton.removeAttribute('data-bs-target');
            return;
        }

        const target = tabButton.getAttribute('data-create-target');
        const label = tabButton.getAttribute('data-create-label');
        const icon = tabButton.getAttribute('data-create-icon');

        createButton.classList.remove('d-none');

        if (target) {
            createButton.setAttribute('data-bs-target', target);
        }

        if (label && createLabel) {
            createLabel.textContent = label;
        }

        if (icon && createIcon) {
            createIcon.className = `bi ${icon}`;
        }
    };

    document.querySelectorAll('.entity-tabs .nav-link').forEach((tabButton) => {
        tabButton.addEventListener('shown.bs.tab', () => syncCreateButton(tabButton));
        tabButton.addEventListener('click', () => syncCreateButton(tabButton));
    });

    const activeTabButton = document.querySelector('.entity-tabs .nav-link.active');
    if (activeTabButton) {
        syncCreateButton(activeTabButton);
    }

    /* ------------------------------------------------------------
       Ajuste automático de rango horario según el Turno de la Sección
       ------------------------------------------------------------ */
    document.querySelectorAll('.js-section-select').forEach((select) => {
        const modal = select.closest('.modal');
        if (!modal) return;
        const startInput = modal.querySelector('input[name="hora_inicio"]');
        const endInput = modal.querySelector('input[name="hora_fin"]');
        const hintWrap = modal.querySelector('.js-turno-hint-wrap');
        const hintLabel = modal.querySelector('.js-turno-label');

        const updateConstraints = () => {
            const option = select.selectedOptions[0];
            if (!option || !option.value) {
                startInput?.removeAttribute('min');
                startInput?.removeAttribute('max');
                endInput?.removeAttribute('min');
                endInput?.removeAttribute('max');
                hintWrap?.classList.add('d-none');
                return;
            }

            const min = option.getAttribute('data-min');
            const max = option.getAttribute('data-max');
            const label = option.getAttribute('data-label');
            const turno = option.getAttribute('data-turno');

            if (min && max) {
                startInput?.setAttribute('min', min);
                startInput?.setAttribute('max', max);
                endInput?.setAttribute('min', min);
                endInput?.setAttribute('max', max);
            }

            if (hintWrap && hintLabel && label) {
                hintLabel.textContent = `Turno ${turno}: Horario permitido entre ${label}`;
                hintWrap.classList.remove('d-none');
            }
        };

        select.addEventListener('change', updateConstraints);
        modal.addEventListener('shown.bs.modal', updateConstraints);
    });

    /* ------------------------------------------------------------
       Cálculo automático de día laboral en tiempo real para fecha_reserva
       ------------------------------------------------------------ */
    const DIAS_SEMANA_NOMBRES = {
        1: 'Lunes',
        2: 'Martes',
        3: 'Miércoles',
        4: 'Jueves',
        5: 'Viernes',
        6: 'Sábado',
        7: 'Domingo'
    };

    document.querySelectorAll('.js-fecha-reserva').forEach((input) => {
        const modal = input.closest('.modal');
        if (!modal) return;
        const badgeWrap = modal.querySelector('.js-fecha-badge-wrap');
        const badge = modal.querySelector('.js-fecha-badge');

        const updateDayInfo = () => {
            const val = input.value;
            if (!val) {
                badgeWrap?.classList.add('d-none');
                input.setCustomValidity('');
                return;
            }

            const [year, month, day] = val.split('-').map(Number);
            const date = new Date(year, month - 1, day);
            const dayOfWeek = date.getDay() === 0 ? 7 : date.getDay(); // 1=Lunes ... 7=Domingo
            const dayName = DIAS_SEMANA_NOMBRES[dayOfWeek] || '';

            if (dayOfWeek === 6 || dayOfWeek === 7) {
                if (badge) {
                    badge.className = 'date-day-pill is-error js-fecha-badge';
                    badge.innerHTML = `<i class="bi bi-exclamation-triangle me-1"></i> ${dayName} (No laboral - elija Lunes a Viernes)`;
                }
                badgeWrap?.classList.remove('d-none');
                input.setCustomValidity('El laboratorio solo opera en días hábiles (Lunes a Viernes).');
            } else {
                if (badge) {
                    badge.className = 'date-day-pill js-fecha-badge';
                    badge.innerHTML = `<i class="bi bi-calendar-event me-1"></i> Día: <strong>${dayName}</strong>`;
                }
                badgeWrap?.classList.remove('d-none');
                input.setCustomValidity('');
            }
        };

        input.addEventListener('change', updateDayInfo);
        input.addEventListener('input', updateDayInfo);
        modal.addEventListener('shown.bs.modal', updateDayInfo);
    });
})();
