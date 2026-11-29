(() => {
    'use strict';

    const app = document.getElementById('settingsApp');
    const picker = document.getElementById('colorPicker');
    const valueLabel = document.getElementById('colorValue');
    const previewHex = document.getElementById('previewHex');
    const saveButton = document.getElementById('saveColorBtn');

    if (!app) {
        return;
    }

    const saveUrl = app.dataset.saveUrl || 'api/preferencias.php';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const root = document.documentElement;

    let savedColor = (app.dataset.currentColor || '#0d6efd').toLowerCase();
    let saving = false;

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

    const setSaving = (state) => {
        saving = state;
        if (!saveButton) {
            return;
        }

        saveButton.disabled = state;
        saveButton.innerHTML = state
            ? '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Guardando'
            : '<i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Aplicar';
    };

    const persist = async (color) => {
        if (saving) {
            return;
        }

        const previous = savedColor;
        applyColor(color);
        setSaving(true);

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
            setSaving(false);
        }
    };

    document.querySelectorAll('.color-swatch-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();

            const color = normalize(form.getAttribute('data-color'));
            if (color) {
                persist(color);
            }
        });
    });

    document.getElementById('colorForm')?.addEventListener('submit', (event) => {
        event.preventDefault();

        const color = normalize(picker?.value || '');
        if (color) {
            persist(color);
        }
    });

    picker?.addEventListener('input', () => {
        const color = normalize(picker.value);
        if (color) {
            applyColor(color);
        }
    });

    applyColor(savedColor);
})();
