(() => {
    'use strict';

    const app = document.getElementById('settingsApp');
    const picker = document.getElementById('colorPicker');
    const valueLabel = document.getElementById('colorValue');
    const previewHex = document.getElementById('previewHex');
    const previewFont = document.getElementById('previewFont');
    const activeFontBadge = document.getElementById('activeFontBadge');
    const saveButton = document.getElementById('saveColorBtn');

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const root = document.documentElement;

    /* ------------------------------------------------------------
       1. Color de acento y Tipografía global (Pestaña Apariencia)
       ------------------------------------------------------------ */
    if (app) {
        const saveUrl = app.dataset.saveUrl || 'api/preferencias.php';
        let savedColor = (app.dataset.currentColor || '#0d6efd').toLowerCase();
        let savedFont = app.dataset.currentFont || root.getAttribute('data-font') || 'ubuntu';
        let savingColor = false;
        let savingFont = false;

        const normalize = (value) => {
            const color = String(value || '').trim().toLowerCase();
            return /^#[0-9a-f]{6}$/.test(color) ? color : null;
        };

        const hexToRgb = (hex) => {
            const color = normalize(hex)?.slice(1);
            if (!color) {
                return '13, 110, 253';
            }

            return [
                Number.parseInt(color.slice(0, 2), 16),
                Number.parseInt(color.slice(2, 4), 16),
                Number.parseInt(color.slice(4, 6), 16),
            ].join(', ');
        };

        const contrastForHex = (hex) => {
            const color = normalize(hex)?.slice(1);
            if (!color) {
                return '#ffffff';
            }

            const linear = (channel) => {
                const c = channel / 255;
                return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
            };

            const r = linear(Number.parseInt(color.slice(0, 2), 16));
            const g = linear(Number.parseInt(color.slice(2, 4), 16));
            const b = linear(Number.parseInt(color.slice(4, 6), 16));
            const luminance = (0.2126 * r) + (0.7152 * g) + (0.0722 * b);

            return luminance > 0.42 ? '#0f172a' : '#ffffff';
        };

        const applyColor = (color) => {
            const hex = normalize(color);
            if (!hex) {
                return;
            }

            root.style.setProperty('--primary-color', hex);
            root.style.setProperty('--primary-rgb', hexToRgb(hex));
            root.style.setProperty('--on-primary', contrastForHex(hex));

            if (picker) {
                picker.value = hex;
            }

            if (valueLabel) {
                valueLabel.textContent = hex.toUpperCase();
            }

            if (previewHex) {
                previewHex.textContent = hex.toUpperCase();
            }

            document.querySelectorAll('.color-swatch').forEach((swatch) => {
                const swatchColor = normalize(swatch.closest('[data-color]')?.getAttribute('data-color') || '');
                swatch.classList.toggle('active', swatchColor === hex);
            });
        };

        const setSavingColor = (state) => {
            savingColor = state;
            if (!saveButton) {
                return;
            }

            saveButton.disabled = state;
            saveButton.innerHTML = state
                ? '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Guardando'
                : '<i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Aplicar';
        };

        const persistColor = async (color) => {
            if (savingColor) {
                return;
            }

            const previous = savedColor;
            applyColor(color);
            setSavingColor(true);

            try {
                const body = new URLSearchParams({
                    _csrf: csrf,
                    accion: 'guardar_color',
                    color,
                });

                const response = await fetch(saveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: body.toString(),
                });

                if (response.status === 401 || response.status === 419) {
                    window.location.href = 'login.php?inactivo=1';
                    return;
                }

                const data = await response.json().catch(() => null);

                if (!response.ok || !data?.ok) {
                    throw new Error(data?.mensaje || 'No fue posible guardar el color.');
                }

                savedColor = normalize(data.color) || color;
                app.dataset.currentColor = savedColor;
                applyColor(savedColor);
                window.ubvToast?.(data.mensaje || 'Color actualizado.', 'success');
            } catch (error) {
                applyColor(previous);
                window.ubvToast?.(error?.message || 'No fue posible guardar el color.', 'danger');
            } finally {
                setSavingColor(false);
            }
        };

        document.querySelectorAll('.color-swatch-form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();

                const color = normalize(form.getAttribute('data-color'));
                if (color) {
                    persistColor(color);
                }
            });
        });

        document.getElementById('colorForm')?.addEventListener('submit', (event) => {
            event.preventDefault();

            const color = normalize(picker?.value || '');
            if (color) {
                persistColor(color);
            }
        });

        picker?.addEventListener('input', () => {
            const color = normalize(picker.value);
            if (color) {
                applyColor(color);
            }
        });

        /* Selector interactivo de Tipografía global del sistema */
        const fontForms = document.querySelectorAll('.font-option-form');

        const findFontMeta = (key) => {
            const form = document.querySelector(`.font-option-form[data-font-key="${key}"]`);
            if (!form) {
                return null;
            }
            return {
                key,
                label: form.getAttribute('data-font-label') || key,
                stack: form.getAttribute('data-font-stack') || '',
                mono: form.getAttribute('data-font-mono') || '',
                baseSize: form.getAttribute('data-font-size') || '15.2px',
                lineHeight: form.getAttribute('data-font-lh') || '1.48',
                headingScale: form.getAttribute('data-font-heading') || '1',
            };
        };

        const applyFontVisual = (meta) => {
            if (!meta) {
                return;
            }
            if (meta.stack) {
                root.style.setProperty('--font-ui', meta.stack);
                root.style.setProperty('--bs-body-font-family', meta.stack);
                root.style.setProperty('--bs-font-sans-serif', meta.stack);
            }
            if (meta.mono) {
                root.style.setProperty('--font-mono', meta.mono);
            }
            if (meta.baseSize) {
                root.style.setProperty('--font-size-base', meta.baseSize);
            }
            if (meta.lineHeight) {
                root.style.setProperty('--font-lh', meta.lineHeight);
            }
            if (meta.headingScale) {
                root.style.setProperty('--font-heading-scale', meta.headingScale);
            }
            root.setAttribute('data-font', meta.key);

            if (previewFont && meta.label) {
                previewFont.textContent = meta.label;
            }
            if (activeFontBadge && meta.label) {
                activeFontBadge.textContent = meta.label;
            }

            fontForms.forEach((form) => {
                const btn = form.querySelector('.font-card');
                const matches = form.getAttribute('data-font-key') === meta.key;
                btn?.classList.toggle('active', matches);
                btn?.setAttribute('aria-pressed', matches ? 'true' : 'false');
            });
        };

        const persistFont = async (meta) => {
            if (savingFont || !meta?.key) {
                return;
            }

            const prevMeta = findFontMeta(savedFont);
            applyFontVisual(meta);
            savingFont = true;

            try {
                const body = new URLSearchParams({
                    _csrf: csrf,
                    accion: 'guardar_fuente',
                    fuente: meta.key,
                });

                const response = await fetch(saveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: body.toString(),
                });

                if (response.status === 401 || response.status === 419) {
                    window.location.href = 'login.php?inactivo=1';
                    return;
                }

                const data = await response.json().catch(() => null);
                if (!response.ok || !data?.ok) {
                    throw new Error(data?.mensaje || 'No fue posible guardar la tipografía.');
                }

                const confirmed = {
                    key: data.fuente || meta.key,
                    label: data.label || meta.label,
                    stack: data.css_stack || meta.stack,
                    mono: data.mono_stack || meta.mono,
                    baseSize: data.base_size || meta.baseSize,
                    lineHeight: data.line_height || meta.lineHeight,
                    headingScale: data.heading_scale || meta.headingScale,
                };

                savedFont = confirmed.key;
                app.dataset.currentFont = savedFont;
                applyFontVisual(confirmed);

                document.cookie = `ubv_font_family=${encodeURIComponent(savedFont)}; path=/; max-age=31536000; SameSite=Lax`;
                try {
                    window.localStorage.setItem('ubv_font_family', JSON.stringify(confirmed));
                } catch {
                    /* almacenamiento bloqueado */
                }

                window.ubvToast?.(data.mensaje || 'Tipografía actualizada.', 'success');
            } catch (error) {
                if (prevMeta) {
                    applyFontVisual(prevMeta);
                }
                window.ubvToast?.(error?.message || 'No fue posible guardar la tipografía.', 'danger');
            } finally {
                savingFont = false;
            }
        };

        fontForms.forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                const key = form.getAttribute('data-font-key') || '';
                const meta = findFontMeta(key);
                if (meta) {
                    persistFont(meta);
                }
            });
        });

        applyColor(savedColor);

        /* Vista previa inmediata al alternar densidad o formato de hora */
        const densityRadios = document.querySelectorAll('input[name="densidad_ui"]');
        const densityBadge = document.getElementById('densityActiveBadge');
        densityRadios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (!radio.checked) {
                    return;
                }
                const isCompact = radio.value === 'compacta';
                document.body.classList.toggle('ui-compact', isCompact);
                densityRadios.forEach((item) => {
                    item.closest('.radio-card')?.classList.toggle('active', item.checked);
                });
                if (densityBadge) {
                    densityBadge.textContent = isCompact ? 'Modo Consola' : 'Modo Estudio';
                }
            });
        });

        const timeRadios = document.querySelectorAll('input[name="formato_hora"]');
        const timeBadge = document.getElementById('timeFormatBadge');
        const previewTime = document.getElementById('previewTimeSample');
        timeRadios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (!radio.checked) {
                    return;
                }
                const is24 = radio.value === '24h';
                timeRadios.forEach((item) => {
                    item.closest('.radio-card')?.classList.toggle('active', item.checked);
                });
                if (timeBadge) {
                    timeBadge.textContent = is24 ? '24h (14:30)' : '12h (02:30 PM)';
                }
                if (previewTime) {
                    previewTime.textContent = is24 ? '08:00 – 10:00' : '08:00 AM – 10:00 AM';
                }
            });
        });
    }

    /* ------------------------------------------------------------
       2. Selector dinámico de campos para Canal WhatsApp / SMS
       ------------------------------------------------------------ */
    const smsProviderSelect = document.getElementById('sms_provider');
    const smsGreenapiFields = document.getElementById('smsGreenapiFields');
    const smsWhatsappDirectInfo = document.getElementById('smsWhatsappDirectInfo');
    const smsCallmebotFields = document.getElementById('smsCallmebotFields');
    const smsVonageFields = document.getElementById('smsVonageFields');
    const smsInfobipFields = document.getElementById('smsInfobipFields');
    const smsTwilioFields = document.getElementById('smsTwilioFields');
    const smsWebhookFields = document.getElementById('smsWebhookFields');

    const syncSmsFields = () => {
        if (!smsProviderSelect) {
            return;
        }
        const val = smsProviderSelect.value;
        smsGreenapiFields?.classList.toggle('d-none', val !== 'greenapi');
        smsWhatsappDirectInfo?.classList.toggle('d-none', val !== 'whatsapp_direct');
        smsCallmebotFields?.classList.toggle('d-none', val !== 'callmebot');
        smsVonageFields?.classList.toggle('d-none', val !== 'vonage');
        smsInfobipFields?.classList.toggle('d-none', val !== 'infobip');
        smsTwilioFields?.classList.toggle('d-none', val !== 'twilio');
        smsWebhookFields?.classList.toggle('d-none', val !== 'webhook');
    };

    if (smsProviderSelect) {
        smsProviderSelect.addEventListener('change', syncSmsFields);
        syncSmsFields();
    }
})();
