(() => {
    'use strict';

    const body = document.body;

    /* Control de tema visual (Modo Oscuro / Modo Claro) */
    const THEME_STORAGE_KEY = 'ubv_theme_mode';
    const rootEl = document.documentElement;
    const themeToggleBtn = document.getElementById('btnThemeToggle');
    const themeOptionInputs = document.querySelectorAll('input[data-theme-option]');

    const applyThemeMode = (mode, persist = true) => {
        const normalized = mode === 'light' ? 'light' : 'dark';
        rootEl.setAttribute('data-theme', normalized);

        if (persist) {
            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, normalized);
            } catch {
                /* almacenamiento bloqueado */
            }
            document.cookie = `ubv_theme_mode=${normalized}; path=/; max-age=31536000; SameSite=Lax`;
        }

        if (themeToggleBtn) {
            const isLight = normalized === 'light';
            const nextLabel = isLight ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro';
            themeToggleBtn.setAttribute('aria-label', nextLabel);
            themeToggleBtn.setAttribute('title', nextLabel);
            const icon = themeToggleBtn.querySelector('i');
            if (icon) {
                icon.className = isLight ? 'bi bi-moon-stars-fill' : 'bi bi-sun-fill';
            }
        }

        themeOptionInputs.forEach((input) => {
            const matches = input.getAttribute('data-theme-option') === normalized;
            input.checked = matches;
            input.closest('.radio-card')?.classList.toggle('active', matches);
        });
    };

    try {
        const storedTheme = window.localStorage.getItem(THEME_STORAGE_KEY);
        const currentAttr = rootEl.getAttribute('data-theme') || 'dark';
        if ((storedTheme === 'light' || storedTheme === 'dark') && storedTheme !== currentAttr) {
            applyThemeMode(storedTheme, true);
        } else {
            applyThemeMode(currentAttr, false);
        }
    } catch {
        applyThemeMode(rootEl.getAttribute('data-theme') || 'dark', false);
    }

    themeToggleBtn?.addEventListener('click', () => {
        const nextMode = rootEl.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        applyThemeMode(nextMode, true);
    });

    themeOptionInputs.forEach((input) => {
        input.addEventListener('change', () => {
            if (input.checked) {
                applyThemeMode(input.getAttribute('data-theme-option') || 'dark', true);
            }
        });
    });

    window.addEventListener('storage', (event) => {
        if (event.key === THEME_STORAGE_KEY && (event.newValue === 'light' || event.newValue === 'dark')) {
            applyThemeMode(event.newValue, false);
        }
        if (event.key === 'ubv_font_family' && event.newValue) {
            try {
                const payload = JSON.parse(event.newValue);
                if (payload?.key && payload?.stack) {
                    rootEl.setAttribute('data-font', payload.key);
                    rootEl.style.setProperty('--font-ui', payload.stack);
                    rootEl.style.setProperty('--bs-body-font-family', payload.stack);
                    rootEl.style.setProperty('--bs-font-sans-serif', payload.stack);
                    if (payload.mono) {
                        rootEl.style.setProperty('--font-mono', payload.mono);
                    }
                    if (payload.baseSize) {
                        rootEl.style.setProperty('--font-size-base', payload.baseSize);
                    }
                    if (payload.lineHeight) {
                        rootEl.style.setProperty('--font-lh', payload.lineHeight);
                    }
                    if (payload.headingScale) {
                        rootEl.style.setProperty('--font-heading-scale', payload.headingScale);
                    }
                }
            } catch {
                /* valor no JSON */
            }
        }
    });

    /* Utilidades de Código QR: copiar enlace, descargar PNG vectorial e imprimir cartel */
    document.addEventListener('click', async (event) => {
        const copyBtn = event.target.closest('[data-copy-text]');
        if (copyBtn) {
            event.preventDefault();
            const text = copyBtn.getAttribute('data-copy-text') || '';
            if (!text) {
                return;
            }
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const tmp = document.createElement('textarea');
                    tmp.value = text;
                    tmp.setAttribute('readonly', '');
                    tmp.style.position = 'fixed';
                    tmp.style.opacity = '0';
                    document.body.appendChild(tmp);
                    tmp.select();
                    document.execCommand('copy');
                    tmp.remove();
                }
                const successMsg = copyBtn.getAttribute('data-copy-message') || 'Enlace copiado al portapapeles.';
                window.ubvToast?.(successMsg, 'success');
            } catch {
                window.ubvToast?.('No fue posible copiar automáticamente. Seleccione y copie el texto manualmente.', 'warning');
            }
            return;
        }

        const downloadPngBtn = event.target.closest('[data-qr-download-png]');
        if (downloadPngBtn) {
            event.preventDefault();
            const containerSelector = downloadPngBtn.getAttribute('data-qr-download-png');
            const container = containerSelector ? document.querySelector(containerSelector) : null;
            const svgEl = container?.querySelector('svg');
            if (!svgEl) {
                window.ubvToast?.('No se encontró el gráfico QR para descargar.', 'warning');
                return;
            }

            try {
                const serializer = new XMLSerializer();
                const svgSource = serializer.serializeToString(svgEl);
                const svgBlob = new Blob([svgSource], { type: 'image/svg+xml;charset=utf-8' });
                const blobUrl = URL.createObjectURL(svgBlob);

                const img = new Image();
                img.onload = () => {
                    const size = 800;
                    const canvas = document.createElement('canvas');
                    canvas.width = size;
                    canvas.height = size;
                    const ctx = canvas.getContext('2d');
                    if (ctx) {
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, size, size);
                        ctx.imageSmoothingEnabled = false;
                        ctx.drawImage(img, 0, 0, size, size);
                        const pngUrl = canvas.toDataURL('image/png');
                        const link = document.createElement('a');
                        link.href = pngUrl;
                        link.download = 'ubv-lab-acceso-qr.png';
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                    }
                    URL.revokeObjectURL(blobUrl);
                };
                img.onerror = () => {
                    URL.revokeObjectURL(blobUrl);
                    window.ubvToast?.('No se pudo exportar la imagen PNG.', 'danger');
                };
                img.src = blobUrl;
            } catch {
                window.ubvToast?.('No fue posible generar el archivo PNG.', 'danger');
            }
            return;
        }

        const printQrBtn = event.target.closest('[data-qr-print]');
        if (printQrBtn) {
            event.preventDefault();
            document.body.classList.add('printing-qr-poster');
            window.setTimeout(() => {
                window.print();
            }, 60);
        }
    });

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-qr-poster');
    });

    /* Barra de progreso superior y prefetch suave para navegación fluida */
    let progressBar = null;
    let progressTimer = null;
    const prefetchedUrls = new Set();

    const startNavProgress = () => {
        if (!progressBar) {
            progressBar = document.createElement('div');
            progressBar.id = 'ubvNavProgress';
            progressBar.className = 'nav-progress';
            progressBar.setAttribute('aria-hidden', 'true');
            document.body.appendChild(progressBar);
        }
        window.clearTimeout(progressTimer);
        progressBar.classList.remove('is-done');
        progressBar.classList.add('is-active');
        progressTimer = window.setTimeout(() => {
            progressBar?.classList.remove('is-active');
        }, 12000);
    };

    const resetNavProgress = () => {
        window.clearTimeout(progressTimer);
        if (progressBar) {
            progressBar.classList.remove('is-active', 'is-done');
        }
    };

    window.addEventListener('pageshow', () => {
        resetNavProgress();
        document.querySelectorAll('form.js-submit-once button[type="submit"][disabled]').forEach((btn) => {
            btn.disabled = false;
            if (btn.dataset.originalHtml) {
                btn.innerHTML = btn.dataset.originalHtml;
                delete btn.dataset.originalHtml;
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = event.target.closest?.('a[href]');
        if (!link) {
            return;
        }
        if (link.hasAttribute('download') || link.target === '_blank' || link.dataset.bsToggle || link.hasAttribute('data-filter-status')) {
            return;
        }
        const rawHref = (link.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) {
            return;
        }
        if (rawHref.includes('exportar_reporte.php') || rawHref.includes('api/qr.php')) {
            return;
        }
        try {
            const targetUrl = new URL(link.href, window.location.href);
            if (targetUrl.origin === window.location.origin && targetUrl.href !== window.location.href) {
                startNavProgress();
            }
        } catch {
            /* URL inválida */
        }
    });

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-filter-form')) {
            return;
        }
        if (form.classList.contains('color-swatch-form') || form.classList.contains('font-option-form') || form.id === 'colorForm') {
            return;
        }
        if (form.checkValidity()) {
            startNavProgress();
        }
    });

    const canPrefetch = !navigator.connection?.saveData
        && (!navigator.connection?.effectiveType || !navigator.connection.effectiveType.includes('2g'));

    if (canPrefetch) {
        document.querySelectorAll('.app-sidebar .sidebar-link, #reportTabs .entity-tab-btn').forEach((link) => {
            const prefetchHandler = () => {
                const rawHref = (link.getAttribute('href') || '').trim();
                if (!rawHref || rawHref.includes('logout.php') || rawHref.includes('exportar_reporte.php')) {
                    return;
                }
                try {
                    const url = new URL(link.href, window.location.href);
                    if (url.origin !== window.location.origin || url.href === window.location.href || prefetchedUrls.has(url.href)) {
                        return;
                    }
                    prefetchedUrls.add(url.href);
                    const hint = document.createElement('link');
                    hint.rel = 'prefetch';
                    hint.as = 'document';
                    hint.href = url.href;
                    document.head.appendChild(hint);
                } catch {
                    /* ignorar */
                }
            };
            link.addEventListener('pointerenter', prefetchHandler, { passive: true, once: true });
            link.addEventListener('focus', prefetchHandler, { passive: true, once: true });
        });
    }

    /* Sidebar móvil */
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    const closeSidebar = () => {
        body.classList.remove('sidebar-open');
        sidebarToggle?.setAttribute('aria-expanded', 'false');
    };

    sidebarToggle?.addEventListener('click', () => {
        const open = body.classList.toggle('sidebar-open');
        sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    sidebarBackdrop?.addEventListener('click', closeSidebar);

    document.querySelectorAll('.app-sidebar .sidebar-link').forEach((link) => {
        link.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                closeSidebar();
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth >= 992) {
            closeSidebar();
        }
    });

    /* Mostrar y ocultar contraseña */
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }

            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            const icon = button.querySelector('i');
            if (icon) {
                icon.className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
            }
            button.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
        });
    });

    /* Confirmaciones de eliminación (delegado para filas cargadas por AJAX) */
    document.addEventListener('submit', (event) => {
        const form = event.target.closest?.('form[data-confirm]');
        if (!form) {
            return;
        }

        const message = form.getAttribute('data-confirm') || '¿Confirmar esta acción?';
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });

    /* Evitar doble envío */
    document.querySelectorAll('form.js-submit-once').forEach((form) => {
        form.addEventListener('submit', () => {
            if (!form.checkValidity()) {
                return;
            }

            const button = form.querySelector('button[type="submit"]');
            if (button && !button.disabled) {
                button.disabled = true;
                button.dataset.originalHtml = button.innerHTML;
                const loadingText = button.getAttribute('data-loading-text') || 'Procesando…';
                const label = button.querySelector('span');
                if (label) {
                    label.textContent = loadingText;
                } else {
                    button.innerHTML = `<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> ${loadingText}`;
                }
            }
        });
    });

    /* Completar formularios de edición desde data-record */
    document.querySelectorAll('.modal[data-edit-modal]').forEach((modal) => {
        modal.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            const form = modal.querySelector('form');
            if (!trigger || !form) {
                return;
            }

            let record = {};
            try {
                record = JSON.parse(trigger.getAttribute('data-record') || '{}');
            } catch {
                record = {};
            }

            form.reset();
            Object.entries(record).forEach(([name, value]) => {
                const field = form.elements.namedItem(name);
                if (field && typeof field !== 'undefined') {
                    field.value = value === null || typeof value === 'undefined' ? '' : String(value);
                }
            });

            const erEquipo = form.querySelector('#er_equipo');
            if (erEquipo && record.id_equipo) {
                const currentId = String(record.id_equipo);
                erEquipo.querySelectorAll('option[data-unavailable]').forEach((opt) => {
                    const baseText = opt.getAttribute('data-base-text') || opt.textContent;
                    const estado = opt.getAttribute('data-estado') || '';
                    if (opt.value === currentId) {
                        opt.disabled = false;
                        opt.textContent = `${baseText} (Actual - ${estado})`;
                    } else {
                        opt.disabled = true;
                        opt.textContent = `${baseText} (No disponible - ${estado})`;
                    }
                });
                erEquipo.value = currentId;
            }

            const erUsuario = form.querySelector('#er_usuario');
            if (erUsuario && record.id_usuario) {
                const currentUserId = String(record.id_usuario);
                erUsuario.querySelectorAll('option[data-blocked]').forEach((opt) => {
                    const baseText = opt.getAttribute('data-base-text') || opt.textContent;
                    if (opt.value === currentUserId) {
                        opt.disabled = false;
                        opt.textContent = `${baseText} (Actual - Bloqueado)`;
                    } else {
                        opt.disabled = true;
                        opt.textContent = `${baseText} (Bloqueado)`;
                    }
                });
                erUsuario.value = currentUserId;
            }

            const title = trigger.getAttribute('data-modal-title');
            const titleNode = modal.querySelector('[data-edit-title]');
            if (title && titleNode) {
                titleNode.textContent = title;
            }

            window.setTimeout(() => {
                const first = modal.querySelector('.modal-body input:not([type="hidden"]), .modal-body select, .modal-body textarea');
                first?.focus();
            }, 160);
        });
    });

    /* Búsqueda local en tablas */
    document.querySelectorAll('[data-local-filter]').forEach((input) => {
        const tableId = input.getAttribute('data-local-filter');
        const table = tableId ? document.getElementById(tableId) : null;
        if (!table) {
            return;
        }

        const countTargetId = input.getAttribute('data-count-target');
        const countTarget = countTargetId ? document.getElementById(countTargetId) : null;

        const applyFilter = () => {
            const term = input.value.trim().toLocaleLowerCase('es');
            let visible = 0;

            table.querySelectorAll('tbody tr[data-search]').forEach((row) => {
                const haystack = (row.getAttribute('data-search') || '').toLocaleLowerCase('es');
                const match = term === '' || haystack.includes(term);
                row.classList.toggle('d-none', !match);
                if (match) {
                    visible++;
                }
            });

            const empty = table.querySelector('tbody tr[data-local-empty]');
            if (empty) {
                empty.classList.toggle('d-none', visible !== 0);
            }

            if (countTarget) {
                countTarget.textContent = String(visible);
            }
        };

        input.addEventListener('input', applyFilter);
    });

    /* Persistencia visual de la pestaña activa */
    document.querySelectorAll('[data-url-tab]').forEach((tabButton) => {
        tabButton.addEventListener('shown.bs.tab', () => {
            const tab = tabButton.getAttribute('data-url-tab');
            if (!tab) {
                return;
            }

            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url);
        });
    });

    /* ------------------------------------------------------------
       Manejo Universal de Cierre y Desvanecimiento de Notificaciones y Toasts
       ------------------------------------------------------------ */
    const dismissNotification = (element) => {
        if (!element || element.dataset.dismissing) {
            return;
        }
        element.dataset.dismissing = 'true';
        element.style.transition = 'opacity .2s ease, transform .2s ease';
        element.style.opacity = '0';
        element.style.transform = 'translateX(16px)';
        window.setTimeout(() => {
            element.remove();
        }, 220);
    };

    // Delegación de clic universal para cualquier botón .btn-close en toasts y alertas
    document.addEventListener('click', (event) => {
        const closeBtn = event.target.closest('.btn-close');
        if (!closeBtn) {
            return;
        }

        const toast = closeBtn.closest('.app-toast');
        if (toast) {
            event.preventDefault();
            event.stopPropagation();
            dismissNotification(toast);
            return;
        }

        const alertEl = closeBtn.closest('.app-alert, .alert');
        if (alertEl && !closeBtn.closest('.modal')) {
            event.preventDefault();
            event.stopPropagation();
            dismissNotification(alertEl);
        }
    });

    // Auto-desvanecimiento con pausa al posar el cursor
    const initToasts = () => {
        document.querySelectorAll('.app-toast:not([data-toast-init])').forEach((toastEl) => {
            toastEl.setAttribute('data-toast-init', 'true');
            let timeoutId = window.setTimeout(() => {
                dismissNotification(toastEl);
            }, 4500);

            toastEl.addEventListener('mouseenter', () => {
                window.clearTimeout(timeoutId);
            });
            toastEl.addEventListener('mouseleave', () => {
                timeoutId = window.setTimeout(() => {
                    dismissNotification(toastEl);
                }, 2000);
            });
        });
    };

    initToasts();
    window.addEventListener('load', initToasts);

    /* Toasts reutilizables para llamadas dinámicas JS */
    window.ubvToast = (message, type = 'danger') => {
        let container = document.querySelector('.app-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'app-toast-container';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('aria-atomic', 'true');
            document.body.appendChild(container);
        }

        const iconByType = {
            success: 'bi-check2-circle',
            danger: 'bi-exclamation-octagon',
            warning: 'bi-exclamation-triangle',
            info: 'bi-info-circle',
        };

        const safeType = Object.prototype.hasOwnProperty.call(iconByType, type) ? type : 'info';

        const toastElement = document.createElement('div');
        toastElement.className = `app-toast app-toast-${safeType}`;
        toastElement.setAttribute('role', 'alert');

        const iconWrap = document.createElement('span');
        iconWrap.className = 'toast-icon';
        const icon = document.createElement('i');
        icon.className = `bi ${iconByType[safeType]}`;
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);

        const bodyWrap = document.createElement('div');
        bodyWrap.className = 'toast-body-content';
        const msgSpan = document.createElement('span');
        msgSpan.className = 'toast-message';
        msgSpan.textContent = String(message ?? '');
        bodyWrap.appendChild(msgSpan);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn-close';
        closeBtn.setAttribute('aria-label', 'Cerrar');

        toastElement.append(iconWrap, bodyWrap, closeBtn);

        container.appendChild(toastElement);
        initToasts();
    };

    /* Control de inactividad con ventana de confirmación y cronómetro regresivo */
    const heartbeatUrl = body.dataset.heartbeatUrl;
    const logoutUrl = body.dataset.logoutUrl;
    const totalSeconds = Number.parseInt(body.dataset.inactivityTotal || '120', 10);
    const graceSeconds = Number.parseInt(body.dataset.inactivityGrace || '30', 10);
    let remainingSeconds = Number.parseInt(body.dataset.inactivityRemaining || String(totalSeconds), 10);
    let idleDeadline = Date.now() + Math.max(0, remainingSeconds) * 1000;
    let graceDeadline = idleDeadline + Math.max(5, graceSeconds) * 1000;
    let lastPingAt = Date.now();
    let heartbeatInFlight = false;
    let warningOpen = false;
    let redirecting = false;

    const clock = document.getElementById('inactivityClock');
    const inactivityBox = clock?.closest('.inactivity');
    const warningModalEl = document.getElementById('modalInactividad');
    const modalClock = document.getElementById('inactivityModalClock');
    const modalBar = document.getElementById('inactivityModalBar');
    const keepSessionBtn = document.getElementById('btnMantenerSesion');
    let warningModalInstance = null;

    const formatMMSS = (sec) => {
        const safe = Math.max(0, sec);
        const minutes = Math.floor(safe / 60);
        const seconds = safe % 60;
        return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    };

    const renderClock = () => {
        if (!clock) {
            return;
        }

        clock.textContent = formatMMSS(remainingSeconds);
        inactivityBox?.classList.toggle('warning', remainingSeconds <= 30 || warningOpen);
    };

    const renderWarningModal = (graceRemaining) => {
        if (modalClock) {
            modalClock.textContent = formatMMSS(graceRemaining);
        }
        if (modalBar && graceSeconds > 0) {
            const pct = Math.max(0, Math.min(100, (graceRemaining / graceSeconds) * 100));
            modalBar.style.width = `${pct.toFixed(1)}%`;
            modalBar.classList.toggle('is-critical', graceRemaining <= 10);
        }
    };

    const openWarningModal = () => {
        if (warningOpen || redirecting) {
            return;
        }
        warningOpen = true;
        renderClock();

        if (warningModalEl && window.bootstrap?.Modal) {
            warningModalInstance = window.bootstrap.Modal.getOrCreateInstance(warningModalEl, {
                backdrop: 'static',
                keyboard: false,
            });
            warningModalInstance.show();
        }
    };

    const closeWarningModal = () => {
        warningOpen = false;
        if (warningModalInstance) {
            warningModalInstance.hide();
        }
        renderClock();
    };

    const goToLogout = () => {
        if (redirecting) {
            return;
        }
        redirecting = true;
        window.location.href = logoutUrl || 'logout.php?motivo=inactividad';
    };

    const resetDeadlines = (seconds) => {
        const safe = Math.max(1, seconds);
        idleDeadline = Date.now() + safe * 1000;
        graceDeadline = idleDeadline + Math.max(5, graceSeconds) * 1000;
        remainingSeconds = safe;
        renderClock();
    };

    const tick = () => {
        if (redirecting) {
            return;
        }

        const now = Date.now();
        remainingSeconds = Math.max(0, Math.ceil((idleDeadline - now) / 1000));
        renderClock();

        if (now >= idleDeadline) {
            const graceRemaining = Math.max(0, Math.ceil((graceDeadline - now) / 1000));

            if (!warningModalEl) {
                goToLogout();
                return;
            }

            if (!warningOpen) {
                openWarningModal();
            }

            renderWarningModal(graceRemaining);

            if (graceRemaining <= 0) {
                goToLogout();
            }
        }
    };

    if (clock && totalSeconds > 0) {
        renderClock();
        window.setInterval(tick, 500);
    }

    const sendHeartbeat = async (force = false) => {
        if (!heartbeatUrl || redirecting || (heartbeatInFlight && !force)) {
            return false;
        }

        heartbeatInFlight = true;
        try {
            const response = await fetch(heartbeatUrl, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (response.status === 401) {
                goToLogout();
                return false;
            }

            if (!response.ok) {
                return false;
            }

            const data = await response.json();
            if (data?.expirada) {
                goToLogout();
                return false;
            }

            const seconds = Number.parseInt(String(data?.restante ?? totalSeconds), 10);
            resetDeadlines(seconds);
            lastPingAt = Date.now();
            return true;
        } catch {
            /* La sesión del servidor sigue siendo la fuente de verdad. */
            return false;
        } finally {
            heartbeatInFlight = false;
        }
    };

    keepSessionBtn?.addEventListener('click', async () => {
        if (redirecting) {
            return;
        }

        const originalHtml = keepSessionBtn.innerHTML;
        keepSessionBtn.disabled = true;
        keepSessionBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Renovando…';

        const ok = await sendHeartbeat(true);

        keepSessionBtn.disabled = false;
        keepSessionBtn.innerHTML = originalHtml;

        if (ok) {
            closeWarningModal();
            window.ubvToast?.('Sesión renovada correctamente.', 'success');
        }
    });

    if (clock && heartbeatUrl) {
        const activityEvents = ['pointerdown', 'keydown', 'touchstart', 'scroll'];
        activityEvents.forEach((eventName) => {
            document.addEventListener(eventName, () => {
                // Una vez abierto el aviso de expiración, solo el botón "Mantener sesión" renueva
                if (warningOpen || redirecting) {
                    return;
                }

                // Sincroniza reloj y sesión PHP (máximo 1 ping cada 20s; 5s si está cerca de expirar)
                const minPingInterval = remainingSeconds <= 45 ? 5000 : 20000;
                if (Date.now() - lastPingAt >= minPingInterval) {
                    sendHeartbeat(false);
                }
            }, { passive: true });
        });
    }
})();
