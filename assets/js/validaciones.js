/**
 * validaciones.js - Validación estricta y bloqueo de caracteres en tiempo real
 * UBV Lab - Laboratorio de Programación
 */
(() => {
    'use strict';

    /* ------------------------------------------------------------
       Utilidades de ayuda DOM
       ------------------------------------------------------------ */
    const isFilterField = (input) => {
        if (!input) return false;
        if (input.type === 'search') return true;
        const form = input.closest('form');
        return Boolean(form && form.hasAttribute('data-filter-form'));
    };

    const getFeedbackTarget = (input) => {
        const wrap = input.closest('.password-wrap, .input-with-icon, .search-wrap');
        return wrap || input;
    };

    const getFeedbackElement = (input) => {
        const target = getFeedbackTarget(input);
        const parent = target.parentNode;
        const key = input.id || input.name;
        let feedback = parent.querySelector(`.invalid-feedback[data-for="${key}"]`);

        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.setAttribute('data-for', key);
            target.insertAdjacentElement('afterend', feedback);
        }

        return feedback;
    };

    const setValidity = (input, isValid, message = '') => {
        const feedback = getFeedbackElement(input);

        if (isValid) {
            input.classList.remove('is-invalid');
            if (feedback) {
                feedback.textContent = '';
                feedback.style.display = 'none';
            }
            input.setCustomValidity('');
        } else {
            input.classList.add('is-invalid');
            if (feedback) {
                feedback.textContent = message;
                feedback.style.display = 'block';
            }
            input.setCustomValidity(message);
        }
    };

    /* ------------------------------------------------------------
       Reglas de sanitización en tiempo real
       ------------------------------------------------------------ */
    const sanitizeField = (input) => {
        const name = input.name || '';
        const id = input.id || '';
        const type = input.type || '';
        const val = input.value;

        // 0. Campos de filtro / búsqueda rápida: sanitización ligera sin restringir búsquedas parciales
        if (isFilterField(input)) {
            if (id === 'f_cedula') {
                const clean = val.replace(/\D/g, '').slice(0, 9);
                if (clean !== val) input.value = clean;
                return;
            }
            const clean = val.replace(/[<>'"`;]/g, '').slice(0, 50);
            if (clean !== val) input.value = clean;
            return;
        }

        // 1. Cédula: solo números, 6 a 9 dígitos
        if (name === 'cedula' || id === 'nu_cedula' || id === 'eu_cedula') {
            const clean = val.replace(/\D/g, '').slice(0, 9);
            if (clean !== val) input.value = clean;
            return;
        }

        // 2. Teléfono: solo números, 11 dígitos
        if (name === 'telefono' || name === 'telefono_prueba' || id === 'telefono' || id === 'telefono_prueba' || id === 'nu_telefono' || id === 'eu_telefono' || id === 'pf_telefono') {
            const clean = val.replace(/\D/g, '').slice(0, 11);
            if (clean !== val) input.value = clean;
            return;
        }

        // 3. Nombre y Apellido: solo letras, tildes, ñ/Ñ y espacios simples, max 50
        if (name === 'nombre' || name === 'apellido' || id === 'nombre' || id === 'apellido' ||
            id === 'nu_nombre' || id === 'nu_apellido' || id === 'eu_nombre' || id === 'eu_apellido' ||
            id === 'pf_nombre' || id === 'pf_apellido') {
            const clean = val.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]/g, '').replace(/\s{2,}/g, ' ').slice(0, 50);
            if (clean !== val) input.value = clean;
            return;
        }

        // 4. Correo electrónico: minúsculas, sin espacios ni caracteres de inyección, max 100
        if (type === 'email' || name === 'correo' || id === 'correo' || id === 'nu_correo' || id === 'eu_correo' || id === 'pf_correo') {
            const clean = val.toLowerCase().replace(/[\s<>'"`;]/g, '').slice(0, 100);
            if (clean !== val) input.value = clean;
            return;
        }

        // 5. Códigos alfanuméricos en mayúsculas (inventario, materia, sección)
        if (name === 'codigo_inventario' || id === 'ne_codigo' || id === 'ee_codigo') {
            const clean = val.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 15);
            if (clean !== val) input.value = clean;
            return;
        }

        if (name === 'codigo_materia' || id === 'nm_codigo' || id === 'em_codigo') {
            const clean = val.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 12);
            if (clean !== val) input.value = clean;
            return;
        }

        if (name === 'codigo_seccion' || id === 'ns_codigo' || id === 'es_codigo') {
            const clean = val.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 12);
            if (clean !== val) input.value = clean;
            return;
        }

        // 6. Nombres descriptivos de equipo y materia
        if (name === 'nombre_equipo' || id === 'ne_nombre' || id === 'ee_nombre') {
            const clean = val.replace(/[^a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s.\-]/g, '').slice(0, 80);
            if (clean !== val) input.value = clean;
            return;
        }

        if (name === 'nombre_materia' || id === 'nm_nombre' || id === 'em_nombre') {
            const clean = val.replace(/[^a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s\-]/g, '').slice(0, 80);
            if (clean !== val) input.value = clean;
            return;
        }

        // 7. Código de verificación (recuperar.php correo o SMS): exactamente 6 dígitos
        if (name === 'codigo' || id === 'codigo' || name === 'codigo_telefono' || id === 'codigo_telefono') {
            const clean = val.replace(/\D/g, '').slice(0, 6);
            if (clean !== val) input.value = clean;
            return;
        }

        // 8. Respuesta de seguridad: letras, números, espacios, max 60
        if (name === 'respuesta' || id === 'respuesta' || id === 'nu_respuesta' || id === 'eu_respuesta' || id === 'sc_respuesta') {
            const clean = val.replace(/[^a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s]/g, '').slice(0, 60);
            if (clean !== val) input.value = clean;
            return;
        }

        // 8. Identificador de login / recuperación (cédula o correo): max 100, sin caracteres peligrosos
        if (name === 'identificador' || id === 'identificador') {
            const clean = val.replace(/[<>'"`;]/g, '').slice(0, 100);
            if (clean !== val) input.value = clean;
            return;
        }

        // 9. Contraseñas: límite máximo de 64 caracteres
        if (type === 'password' || name === 'clave' || name === 'clave_actual' || name === 'clave_nueva' || name === 'clave_confirmacion') {
            const clean = val.slice(0, 64);
            if (clean !== val) input.value = clean;
        }
    };

    /* ------------------------------------------------------------
       Evaluador de validez del campo
       ------------------------------------------------------------ */
    const validateField = (input, force = false) => {
        // Los campos de filtro/búsqueda no bloquean envío ni exigen longitud mínima
        if (isFilterField(input)) {
            input.setCustomValidity('');
            input.classList.remove('is-invalid');
            return true;
        }

        // No validar si no ha sido tocado aún, salvo que se fuerce al enviar
        if (!force && !input.classList.contains('is-invalid') && !input.dataset.touched) {
            return true;
        }

        const name = input.name || '';
        const id = input.id || '';
        const type = input.type || '';
        const val = (input.value || '').trim();

        // 1. Campo requerido vacío
        if (input.required && val === '') {
            setValidity(input, false, 'Este campo es obligatorio.');
            return false;
        }

        // Si es opcional y está vacío, es válido
        if (!input.required && val === '') {
            setValidity(input, true);
            return true;
        }

        // 2. Cédula
        if (name === 'cedula' || id === 'nu_cedula' || id === 'eu_cedula') {
            if (!/^[0-9]{6,9}$/.test(val)) {
                setValidity(input, false, 'La cédula debe contener entre 6 y 9 dígitos numéricos.');
                return false;
            }
        }

        // 3. Teléfono
        if (name === 'telefono' || name === 'telefono_prueba' || id === 'telefono' || id === 'telefono_prueba' || id === 'nu_telefono' || id === 'eu_telefono' || id === 'pf_telefono') {
            if (!/^(0412|0414|0424|0416|0426)[0-9]{7}$/.test(val)) {
                setValidity(input, false, 'Debe tener exactamente 11 dígitos e iniciar con 0412, 0414, 0424, 0416 o 0426.');
                return false;
            }
        }

        // 4. Nombre y Apellido
        if (name === 'nombre' || name === 'apellido' || id === 'nombre' || id === 'apellido' ||
            id === 'nu_nombre' || id === 'nu_apellido' || id === 'eu_nombre' || id === 'eu_apellido' ||
            id === 'pf_nombre' || id === 'pf_apellido') {
            if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]{2,50}$/.test(val)) {
                setValidity(input, false, 'Solo se permiten letras y espacios (entre 2 y 50 caracteres).');
                return false;
            }
        }

        // 5. Correo electrónico
        if (type === 'email' || name === 'correo' || id === 'correo' || id === 'nu_correo' || id === 'eu_correo' || id === 'pf_correo') {
            if (val.length < 6 || val.length > 100 || !/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(val)) {
                setValidity(input, false, 'Ingrese un correo electrónico válido (ej. usuario@ubv.edu.ve).');
                return false;
            }
        }

        // 6. Contraseña (nueva / registro / edición / cambio en configuración)
        if (name === 'clave' || name === 'clave_nueva' || id === 'nu_clave' || id === 'eu_clave' || id === 'sc_clave_nueva') {
            if (val !== '') {
                const rawVal = input.value;
                if (rawVal.length < 6 || rawVal.length > 64 || !/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/.test(rawVal) || !/[0-9]/.test(rawVal)) {
                    setValidity(input, false, 'Debe tener entre 6 y 64 caracteres e incluir al menos una letra y un número.');
                    return false;
                }
            }
        }

        // 7. Confirmar contraseña (compatible con clave y clave_nueva)
        if (name === 'clave_confirmacion' || id === 'clave_confirmacion' || id === 'sc_clave_confirm') {
            const form = input.closest('form');
            const pwdInput = form ? form.querySelector('input[name="clave_nueva"], input[name="clave"]') : null;
            if (pwdInput && input.value !== pwdInput.value) {
                setValidity(input, false, 'Las contraseñas no coinciden.');
                return false;
            }
        }

        // 8. Código de inventario
        if (name === 'codigo_inventario' || id === 'ne_codigo' || id === 'ee_codigo') {
            if (!/^[A-Z0-9-]{4,15}$/.test(val)) {
                setValidity(input, false, 'Debe tener entre 4 y 15 caracteres (mayúsculas, números y guion medio).');
                return false;
            }
        }

        // 9. Nombre de equipo
        if (name === 'nombre_equipo' || id === 'ne_nombre' || id === 'ee_nombre') {
            if (!/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s.\-]{3,80}$/.test(val)) {
                setValidity(input, false, 'Debe tener entre 3 y 80 caracteres permitidos.');
                return false;
            }
        }

        // 10. Código de materia y sección
        if (name === 'codigo_materia' || id === 'nm_codigo' || id === 'em_codigo') {
            if (!/^[A-Z0-9-]{4,12}$/.test(val)) {
                setValidity(input, false, 'Debe tener entre 4 y 12 caracteres (ej. PRG-201).');
                return false;
            }
        }

        if (name === 'codigo_seccion' || id === 'ns_codigo' || id === 'es_codigo') {
            if (!/^[A-Z0-9-]{4,12}$/.test(val)) {
                setValidity(input, false, 'Debe tener entre 4 y 12 caracteres (ej. SEC-01).');
                return false;
            }
        }

        // 11. Nombre de materia
        if (name === 'nombre_materia' || id === 'nm_nombre' || id === 'em_nombre') {
            if (!/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s\-]{4,80}$/.test(val)) {
                setValidity(input, false, 'Debe tener entre 4 y 80 caracteres permitidos.');
                return false;
            }
        }

        // 12. Identificador de acceso / recuperación (cédula, correo o teléfono)
        if (name === 'identificador' || id === 'identificador') {
            if (val.length < 6 || val.length > 100) {
                setValidity(input, false, 'Ingrese su cédula, correo o teléfono (entre 6 y 100 caracteres).');
                return false;
            }
        }

        // 13. Código de verificación de 6 dígitos (correo o SMS)
        if (name === 'codigo' || id === 'codigo' || name === 'codigo_telefono' || id === 'codigo_telefono') {
            if (!/^[0-9]{6}$/.test(val)) {
                setValidity(input, false, 'El código debe tener exactamente 6 dígitos numéricos.');
                return false;
            }
        }

        // 14. Respuesta de seguridad
        if (name === 'respuesta' || id === 'respuesta' || id === 'nu_respuesta' || id === 'eu_respuesta' || id === 'sc_respuesta') {
            if (val !== '') {
                if (val.length < 3 || val.length > 60 || !/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s]+$/.test(val)) {
                    setValidity(input, false, 'Debe tener entre 3 y 60 caracteres (letras, números y espacios).');
                    return false;
                }
            }
        }

        // 14. Fecha de reserva
        if (name === 'fecha_reserva' || id === 'nr_fecha' || id === 'er_fecha') {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) {
                setValidity(input, false, 'Indique una fecha válida.');
                return false;
            }

            const [year, month, day] = val.split('-').map(Number);
            const date = new Date(year, month - 1, day);
            const dayOfWeek = date.getDay(); // 0 = Domingo, 6 = Sábado

            if (dayOfWeek === 0 || dayOfWeek === 6) {
                setValidity(input, false, 'El laboratorio solo opera de Lunes a Viernes.');
                return false;
            }

            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (date < today) {
                setValidity(input, false, 'No se pueden programar reservas en fechas pasadas.');
                return false;
            }

            const maxDays = Number.parseInt(input.dataset.maxDays || '90', 10) || 90;
            const maxDate = new Date(today);
            maxDate.setDate(maxDate.getDate() + maxDays);

            if (date > maxDate) {
                setValidity(input, false, `La fecha no puede superar los ${maxDays} días en el futuro.`);
                return false;
            }
        }

        setValidity(input, true);
        return true;
    };

    /* ------------------------------------------------------------
       Inicialización global delegada
       ------------------------------------------------------------ */
    document.addEventListener('input', (event) => {
        const input = event.target;
        if (!input || !input.tagName || (input.tagName !== 'INPUT' && input.tagName !== 'TEXTAREA')) {
            return;
        }

        sanitizeField(input);

        // Si ya fue tocado o tenía error, revalidar en tiempo real
        if (input.dataset.touched || input.classList.contains('is-invalid')) {
            validateField(input, false);
        }

        // Si se modifica clave o clave_nueva, revalidar confirmación si ya tiene valor
        if (input.name === 'clave' || input.name === 'clave_nueva') {
            const form = input.closest('form');
            const confirmInput = form?.querySelector('input[name="clave_confirmacion"]');
            if (confirmInput && (confirmInput.value !== '' || confirmInput.dataset.touched)) {
                validateField(confirmInput, true);
            }
        }
    });

    document.addEventListener('blur', (event) => {
        const input = event.target;
        if (!input || !input.tagName || (input.tagName !== 'INPUT' && input.tagName !== 'TEXTAREA')) {
            return;
        }

        if (isFilterField(input)) {
            return;
        }

        input.dataset.touched = '1';
        validateField(input, true);
    }, true);

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form || form.tagName !== 'FORM') {
            return;
        }

        // Formularios de filtro o solo confirmación no se bloquean por reglas de creación
        if (form.hasAttribute('data-filter-form')) {
            return;
        }

        if (form.getAttribute('data-confirm') && !form.querySelector('input:not([type="hidden"])')) {
            return;
        }

        const inputs = Array.from(form.querySelectorAll('input:not([type="hidden"]), select, textarea'));
        let hasErrors = false;
        let firstInvalid = null;

        inputs.forEach((input) => {
            input.dataset.touched = '1';
            const valid = validateField(input, true);
            if (!valid) {
                hasErrors = true;
                if (!firstInvalid) {
                    firstInvalid = input;
                }
            }
        });

        if (hasErrors) {
            event.preventDefault();
            event.stopImmediatePropagation();
            firstInvalid?.focus();
        }
    }, true);
})();
