<?php
declare(strict_types=1);

/**
 * UserService - Módulo profundo para administración y registro de usuarios
 */
class UserService
{
    /**
     * Valida datos de entrada comunes para usuarios
     */
    private function validarDatosUsuario(
        string $cedula,
        string $name,
        string $lastName,
        string $email,
        string $phone,
        int $roleId,
        string $password,
        bool $isEdit,
        ?int $excludeUserId = null,
        ?array $actor = null
    ): array {
        if (!cedula_valida($cedula)) {
            throw new InvalidArgumentException('La cédula debe contener entre 6 y 9 dígitos numéricos.');
        }

        if (!nombre_persona_valido($name) || !nombre_persona_valido($lastName)) {
            throw new InvalidArgumentException('El nombre y el apellido solo pueden contener letras y espacios (entre 2 y 50 caracteres).');
        }

        if (!email_valido($email)) {
            throw new InvalidArgumentException('Ingrese un correo electrónico válido (entre 6 y 100 caracteres).');
        }

        if (!telefono_valido($phone)) {
            throw new InvalidArgumentException('El teléfono debe tener 11 dígitos numéricos e iniciar con 0412, 0414, 0424, 0416 o 0426.');
        }

        $role = Database::fetchOne('SELECT nombre_rol FROM roles WHERE id_rol = ?', [$roleId]);
        if (!$role) {
            throw new InvalidArgumentException('Seleccione un rol válido.');
        }

        if ($actor !== null && !RolePolicy::canManageRole((string) $role['nombre_rol'], $actor)) {
            throw new InvalidArgumentException(
                RolePolicy::isDocente($actor)
                    ? 'Solo puede crear o editar cuentas de estudiante.'
                    : 'No tiene permisos para asignar ese rol.'
            );
        }

        if (!$isEdit && !password_valida($password)) {
            throw new InvalidArgumentException('La contraseña debe tener entre 6 y 64 caracteres e incluir al menos una letra y un número.');
        }

        if ($isEdit && $password !== '' && !password_valida($password)) {
            throw new InvalidArgumentException('La nueva contraseña debe tener entre 6 y 64 caracteres e incluir al menos una letra y un número.');
        }

        // Unicidad de Cédula
        $dupCedulaSql = 'SELECT COUNT(*) FROM usuarios WHERE cedula = ?';
        $dupCedulaParams = [$cedula];
        if ($isEdit && $excludeUserId !== null) {
            $dupCedulaSql .= ' AND id_usuario <> ?';
            $dupCedulaParams[] = $excludeUserId;
        }
        if ((int) Database::fetchValue($dupCedulaSql, $dupCedulaParams) > 0) {
            throw new InvalidArgumentException('La cédula ' . $cedula . ' ya se encuentra registrada en otro usuario.');
        }

        // Unicidad de Correo
        $dupEmailSql = 'SELECT COUNT(*) FROM usuarios WHERE LOWER(correo) = LOWER(?)';
        $dupEmailParams = [$email];
        if ($isEdit && $excludeUserId !== null) {
            $dupEmailSql .= ' AND id_usuario <> ?';
            $dupEmailParams[] = $excludeUserId;
        }
        if ((int) Database::fetchValue($dupEmailSql, $dupEmailParams) > 0) {
            throw new InvalidArgumentException('El correo electrónico ' . $email . ' ya se encuentra registrado en otro usuario.');
        }

        return [
            'nombre_rol' => (string) $role['nombre_rol'],
        ];
    }

    /**
     * Inserta el usuario, su pregunta de seguridad y configuración inicial con IDs idénticos en ambos motores
     */
    private function insertarUsuarioCompleto(
        string $cedula,
        string $name,
        string $lastName,
        string $email,
        string $phone,
        int $roleId,
        string $passwordHash,
        string $question,
        string $answerHash
    ): int {
        return (int) Database::transactionDual(static function () use (
            $cedula,
            $name,
            $lastName,
            $email,
            $phone,
            $roleId,
            $passwordHash,
            $question,
            $answerHash
        ): int {
            $userId = Database::insertDual('usuarios', 'id_usuario', [
                'cedula' => $cedula,
                'nombre' => $name,
                'apellido' => $lastName,
                'correo' => $email,
                'telefono' => $phone,
                'clave_hash' => $passwordHash,
                'id_rol' => $roleId,
                'intentos_fallidos' => 0,
                'bloqueado' => false,
            ]);

            Database::insertDual('preguntas_seguridad', 'id_pregunta', [
                'id_usuario' => $userId,
                'pregunta' => $question,
                'respuesta_hash' => $answerHash,
            ]);

            Database::insertDual('configuracion_usuario', 'id_config', [
                'id_usuario' => $userId,
                'color_tema' => DEFAULT_THEME_COLOR,
                'formato_hora' => '12h',
                'densidad_ui' => 'comoda',
                'inactividad_segundos' => INACTIVITY_SECONDS,
            ]);

            return $userId;
        });
    }

    /**
     * Cuenta administradores activos (no bloqueados) excluyendo opcionalmente a un usuario
     */
    private function otrosAdministradoresActivos(int $excludeUserId): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*)
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE LOWER(r.nombre_rol) = 'administrador'
               AND u.bloqueado = FALSE
               AND u.id_usuario <> ?",
            [$excludeUserId]
        );
    }

    /**
     * Registro público exclusivo para cuentas de Estudiante
     */
    public function registrarPublico(array $input): int
    {
        $cedula = limpiar_texto($input['cedula'] ?? '', 20);
        $name = limpiar_texto($input['nombre'] ?? '', 80);
        $lastName = limpiar_texto($input['apellido'] ?? '', 80);
        $email = mb_strtolower(limpiar_texto($input['correo'] ?? '', 150));
        $phone = limpiar_texto($input['telefono'] ?? '', 25);
        $password = (string) ($input['clave'] ?? '');
        $passwordConfirmation = (string) ($input['clave_confirmacion'] ?? '');
        $question = limpiar_texto($input['pregunta'] ?? '', 255);
        $answer = trim((string) ($input['respuesta'] ?? ''));

        // Forzar siempre el rol Estudiante en registro público para impedir escalación de privilegios
        $role = Database::fetchOne(
            "SELECT id_rol, nombre_rol FROM roles WHERE LOWER(nombre_rol) = 'estudiante' LIMIT 1"
        );

        if (!$role) {
            throw new RuntimeException('No se encontró el rol Estudiante en la base de datos.');
        }

        $roleId = (int) $role['id_rol'];

        if ($password !== $passwordConfirmation) {
            throw new InvalidArgumentException('Las contraseñas no coinciden.');
        }

        if (!in_array($question, PREGUNTAS_SEGURIDAD, true)) {
            throw new InvalidArgumentException('Seleccione una pregunta de seguridad válida.');
        }

        if (!respuesta_seguridad_valida($answer)) {
            throw new InvalidArgumentException('La respuesta de seguridad debe tener entre 3 y 60 caracteres (solo letras, números y espacios).');
        }

        $this->validarDatosUsuario($cedula, $name, $lastName, $email, $phone, $roleId, $password, false);

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $answerHash = password_hash(normalizar_respuesta($answer), PASSWORD_BCRYPT);

        return $this->insertarUsuarioCompleto(
            $cedula,
            $name,
            $lastName,
            $email,
            $phone,
            $roleId,
            $passwordHash,
            $question,
            $answerHash
        );
    }

    /**
     * Crear usuario desde el panel de control
     */
    public function crear(array $input, ?array $actor = null): int
    {
        $actor ??= current_user();

        if (!RolePolicy::canManageUsers($actor)) {
            throw new InvalidArgumentException('No tiene permisos para gestionar usuarios.');
        }

        $cedula = limpiar_texto($input['cedula'] ?? '', 20);
        $name = limpiar_texto($input['nombre'] ?? '', 80);
        $lastName = limpiar_texto($input['apellido'] ?? '', 80);
        $email = mb_strtolower(limpiar_texto($input['correo'] ?? '', 150));
        $phone = limpiar_texto($input['telefono'] ?? '', 25);
        $roleId = (int) ($input['id_rol'] ?? 0);
        $password = (string) ($input['clave'] ?? '');
        $question = limpiar_texto($input['pregunta'] ?? '', 255);
        $answer = trim((string) ($input['respuesta'] ?? ''));

        if (!in_array($question, PREGUNTAS_SEGURIDAD, true) || !respuesta_seguridad_valida($answer)) {
            throw new InvalidArgumentException('Configure la pregunta y una respuesta válida (entre 3 y 60 caracteres alfanuméricos).');
        }

        $this->validarDatosUsuario($cedula, $name, $lastName, $email, $phone, $roleId, $password, false, null, $actor);

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $answerHash = password_hash(normalizar_respuesta($answer), PASSWORD_BCRYPT);

        return $this->insertarUsuarioCompleto(
            $cedula,
            $name,
            $lastName,
            $email,
            $phone,
            $roleId,
            $passwordHash,
            $question,
            $answerHash
        );
    }

    /**
     * Actualizar usuario desde el panel de control
     */
    public function actualizar(int $targetUserId, array $input, ?array $actor = null): void
    {
        $actor ??= current_user();

        if (!RolePolicy::canManageUsers($actor)) {
            throw new InvalidArgumentException('No tiene permisos para gestionar usuarios.');
        }

        if ($targetUserId <= 0) {
            throw new InvalidArgumentException('El usuario indicado no es válido.');
        }

        $targetUser = Database::fetchOne(
            'SELECT u.id_usuario, u.bloqueado, r.nombre_rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.id_usuario = ?',
            [$targetUserId]
        );

        if (!$targetUser) {
            throw new InvalidArgumentException('El usuario ya no existe.');
        }

        if (!RolePolicy::canEditUser($targetUser, $actor)) {
            throw new InvalidArgumentException('No tiene permisos para editar este usuario.');
        }

        $cedula = limpiar_texto($input['cedula'] ?? '', 20);
        $name = limpiar_texto($input['nombre'] ?? '', 80);
        $lastName = limpiar_texto($input['apellido'] ?? '', 80);
        $email = mb_strtolower(limpiar_texto($input['correo'] ?? '', 150));
        $phone = limpiar_texto($input['telefono'] ?? '', 25);
        $roleId = (int) ($input['id_rol'] ?? 0);
        $blocked = (int) ($input['bloqueado'] ?? 0) === 1;
        $password = (string) ($input['clave'] ?? '');
        $question = limpiar_texto($input['pregunta'] ?? '', 255);
        $answer = trim((string) ($input['respuesta'] ?? ''));

        if ($targetUserId === (int) ($actor['id'] ?? 0) && $blocked) {
            throw new InvalidArgumentException('No puede bloquear su propia cuenta.');
        }

        if (($question === '') !== ($answer === '')) {
            throw new InvalidArgumentException('Complete la pregunta y la respuesta para cambiarlas.');
        } elseif ($question !== '' && !in_array($question, PREGUNTAS_SEGURIDAD, true)) {
            throw new InvalidArgumentException('Seleccione una pregunta de seguridad válida.');
        } elseif ($answer !== '' && !respuesta_seguridad_valida($answer)) {
            throw new InvalidArgumentException('La respuesta debe tener entre 3 y 60 caracteres (solo letras, números y espacios).');
        }

        $roleData = $this->validarDatosUsuario($cedula, $name, $lastName, $email, $phone, $roleId, $password, true, $targetUserId, $actor);

        // Proteger que el sistema nunca quede sin al menos un Administrador activo
        $wasActiveAdmin = mb_strtolower((string) $targetUser['nombre_rol']) === 'administrador'
            && !valor_bool($targetUser['bloqueado']);
        $remainsActiveAdmin = mb_strtolower($roleData['nombre_rol']) === 'administrador' && !$blocked;

        if ($wasActiveAdmin && !$remainsActiveAdmin && $this->otrosAdministradoresActivos($targetUserId) === 0) {
            throw new InvalidArgumentException('No puede degradar ni bloquear al único administrador activo del sistema.');
        }

        $hasSecurityQuestion = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM preguntas_seguridad WHERE id_usuario = ?',
            [$targetUserId]
        ) > 0;
        $answerHash = $answer !== '' ? password_hash(normalizar_respuesta($answer), PASSWORD_BCRYPT) : null;

        Database::transactionDual(static function () use (
            $targetUserId,
            $cedula,
            $name,
            $lastName,
            $email,
            $phone,
            $roleId,
            $blocked,
            $password,
            $question,
            $answerHash,
            $hasSecurityQuestion
        ): void {
            if ($blocked) {
                Database::executeDual(
                    'UPDATE usuarios
                     SET cedula = ?, nombre = ?, apellido = ?, correo = ?, telefono = ?, id_rol = ?, bloqueado = ?
                     WHERE id_usuario = ?',
                    [$cedula, $name, $lastName, $email, $phone, $roleId, true, $targetUserId]
                );
            } else {
                // Al activar o desbloquear la cuenta, reiniciar intentos_fallidos para evitar rebloqueo inmediato
                Database::executeDual(
                    'UPDATE usuarios
                     SET cedula = ?, nombre = ?, apellido = ?, correo = ?, telefono = ?, id_rol = ?, bloqueado = ?, intentos_fallidos = 0
                     WHERE id_usuario = ?',
                    [$cedula, $name, $lastName, $email, $phone, $roleId, false, $targetUserId]
                );
            }

            if ($password !== '') {
                Database::executeDual(
                    'UPDATE usuarios SET clave_hash = ? WHERE id_usuario = ?',
                    [password_hash($password, PASSWORD_BCRYPT), $targetUserId]
                );
            }

            if ($question !== '' && $answerHash !== null) {
                if ($hasSecurityQuestion) {
                    Database::executeDual(
                        'UPDATE preguntas_seguridad SET pregunta = ?, respuesta_hash = ? WHERE id_usuario = ?',
                        [$question, $answerHash, $targetUserId]
                    );
                } else {
                    Database::insertDual('preguntas_seguridad', 'id_pregunta', [
                        'id_usuario' => $targetUserId,
                        'pregunta' => $question,
                        'respuesta_hash' => $answerHash,
                    ]);
                }
            }
        });
    }

    /**
     * Eliminar usuario (solo si no posee reservas activas ni historial)
     */
    public function eliminar(int $targetUserId, ?array $actor = null): void
    {
        $actor ??= current_user();

        if ($targetUserId <= 0) {
            throw new InvalidArgumentException('El usuario indicado no es válido.');
        }

        if ($targetUserId === (int) ($actor['id'] ?? 0)) {
            throw new InvalidArgumentException('No puede eliminar su propia cuenta.');
        }

        $targetUser = Database::fetchOne(
            'SELECT u.id_usuario, u.bloqueado, r.nombre_rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.id_usuario = ?',
            [$targetUserId]
        );

        if (!$targetUser) {
            throw new InvalidArgumentException('El usuario ya no existe.');
        }

        if (!RolePolicy::canDeleteUser($targetUser, $actor)) {
            throw new InvalidArgumentException('Solo un administrador puede eliminar usuarios.');
        }

        if (
            mb_strtolower((string) $targetUser['nombre_rol']) === 'administrador'
            && !valor_bool($targetUser['bloqueado'])
            && $this->otrosAdministradoresActivos($targetUserId) === 0
        ) {
            throw new InvalidArgumentException('No puede eliminar al único administrador activo del sistema.');
        }

        if ((int) Database::fetchValue(
            "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_usuario = ? AND estado_reserva = 'Activa'",
            [$targetUserId]
        ) > 0) {
            throw new InvalidArgumentException('No se puede eliminar el usuario porque tiene reservas activas en curso. Finalice o cancele las reservas primero.');
        }

        $totalReservas = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM reservas_laboratorio WHERE id_usuario = ?',
            [$targetUserId]
        );
        if ($totalReservas > 0) {
            throw new InvalidArgumentException(
                "No se puede eliminar el usuario porque posee {$totalReservas} reserva(s) en el historial. Para revocar su acceso conservando la trazabilidad, bloquee la cuenta en lugar de eliminarla."
            );
        }

        Database::transactionDual(static function () use ($targetUserId): void {
            Database::executeDual('DELETE FROM configuracion_usuario WHERE id_usuario = ?', [$targetUserId]);
            Database::executeDual('DELETE FROM preguntas_seguridad WHERE id_usuario = ?', [$targetUserId]);
            Database::executeDual('DELETE FROM usuarios WHERE id_usuario = ?', [$targetUserId]);
        });
    }

    /**
     * Actualizar perfil personal del usuario autenticado
     */
    public function actualizarPerfil(int $userId, array $input): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }

        $name = limpiar_texto($input['nombre'] ?? '', 80);
        $lastName = limpiar_texto($input['apellido'] ?? '', 80);
        $email = mb_strtolower(limpiar_texto($input['correo'] ?? '', 150));
        $phone = limpiar_texto($input['telefono'] ?? '', 25);

        if (!nombre_persona_valido($name)) {
            throw new InvalidArgumentException('El nombre debe tener entre 2 y 50 caracteres (solo letras y espacios).');
        }
        if (!nombre_persona_valido($lastName)) {
            throw new InvalidArgumentException('El apellido debe tener entre 2 y 50 caracteres (solo letras y espacios).');
        }
        if (!email_valido($email)) {
            throw new InvalidArgumentException('El correo electrónico no es válido.');
        }
        if (!telefono_valido($phone)) {
            throw new InvalidArgumentException('El teléfono debe tener 11 dígitos y comenzar con 0412, 0414, 0424, 0416 o 0426.');
        }

        $existing = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM usuarios WHERE LOWER(correo) = LOWER(?) AND id_usuario <> ?',
            [$email, $userId]
        );
        if ($existing > 0) {
            throw new InvalidArgumentException('El correo ya está registrado por otro usuario.');
        }

        Database::executeDual(
            'UPDATE usuarios SET nombre = ?, apellido = ?, correo = ?, telefono = ? WHERE id_usuario = ?',
            [$name, $lastName, $email, $phone, $userId]
        );
    }

    /**
     * Cambiar contraseña del usuario con validación de clave actual
     */
    public function cambiarClave(int $userId, string $claveActual, string $claveNueva, string $claveConfirmacion): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }
        if ($claveActual === '') {
            throw new InvalidArgumentException('Debe ingresar su contraseña actual.');
        }
        if (!password_valida($claveNueva)) {
            throw new InvalidArgumentException('La nueva contraseña debe tener entre 6 y 64 caracteres e incluir al menos una letra y un número.');
        }
        if ($claveNueva !== $claveConfirmacion) {
            throw new InvalidArgumentException('La nueva contraseña y su confirmación no coinciden.');
        }

        $hashActual = Database::fetchValue(
            'SELECT clave_hash FROM usuarios WHERE id_usuario = ?',
            [$userId]
        );
        if (!$hashActual || !password_verify($claveActual, (string) $hashActual)) {
            throw new InvalidArgumentException('La contraseña actual es incorrecta.');
        }

        $nuevoHash = password_hash($claveNueva, PASSWORD_BCRYPT);
        Database::executeDual(
            'UPDATE usuarios SET clave_hash = ?, intentos_fallidos = 0 WHERE id_usuario = ?',
            [$nuevoHash, $userId]
        );
    }

    /**
     * Actualizar pregunta y respuesta de seguridad del usuario
     */
    public function actualizarSeguridad(int $userId, string $pregunta, string $respuesta): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }
        $pregunta = limpiar_texto($pregunta, 255);
        $respuesta = trim($respuesta);

        if (!in_array($pregunta, PREGUNTAS_SEGURIDAD, true)) {
            throw new InvalidArgumentException('Seleccione una pregunta de seguridad oficial.');
        }
        if (!respuesta_seguridad_valida($respuesta)) {
            throw new InvalidArgumentException('La respuesta debe tener entre 3 y 60 caracteres (solo letras, números y espacios).');
        }

        $answerHash = password_hash(normalizar_respuesta($respuesta), PASSWORD_BCRYPT);
        $exists = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM preguntas_seguridad WHERE id_usuario = ?',
            [$userId]
        ) > 0;

        if ($exists) {
            Database::executeDual(
                'UPDATE preguntas_seguridad SET pregunta = ?, respuesta_hash = ? WHERE id_usuario = ?',
                [$pregunta, $answerHash, $userId]
            );
        } else {
            Database::insertDual('preguntas_seguridad', 'id_pregunta', [
                'id_usuario' => $userId,
                'pregunta' => $pregunta,
                'respuesta_hash' => $answerHash,
            ]);
        }
    }

    /**
     * Actualizar tiempo de inactividad de la sesión del usuario
     */
    public function actualizarInactividad(int $userId, int $segundos): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }
        if (!array_key_exists($segundos, OPCIONES_INACTIVIDAD)) {
            throw new InvalidArgumentException('El tiempo de inactividad seleccionado no es válido.');
        }

        $exists = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM configuracion_usuario WHERE id_usuario = ?',
            [$userId]
        ) > 0;

        if ($exists) {
            Database::executeDual(
                'UPDATE configuracion_usuario SET inactividad_segundos = ? WHERE id_usuario = ?',
                [$segundos, $userId]
            );
        } else {
            Database::insertDual('configuracion_usuario', 'id_config', [
                'id_usuario' => $userId,
                'color_tema' => DEFAULT_THEME_COLOR,
                'formato_hora' => '12h',
                'densidad_ui' => 'comoda',
                'inactividad_segundos' => $segundos,
            ]);
        }
    }

    /**
     * Actualizar únicamente el color principal del tema sin alterar densidad ni formato de hora
     */
    public function actualizarColor(int $userId, string $color): string
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }

        $color = strtolower(limpiar_texto($color, 7));
        if (!color_valido($color)) {
            throw new InvalidArgumentException('Seleccione un color hexadecimal válido.');
        }

        $exists = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM configuracion_usuario WHERE id_usuario = ?',
            [$userId]
        ) > 0;

        if ($exists) {
            Database::executeDual(
                'UPDATE configuracion_usuario SET color_tema = ? WHERE id_usuario = ?',
                [$color, $userId]
            );
        } else {
            Database::insertDual('configuracion_usuario', 'id_config', [
                'id_usuario' => $userId,
                'color_tema' => $color,
                'formato_hora' => '12h',
                'densidad_ui' => 'comoda',
                'inactividad_segundos' => INACTIVITY_SECONDS,
            ]);
        }

        return $color;
    }

    /**
     * Actualizar densidad de interfaz y formato de hora sin sobreescribir el color guardado
     */
    public function actualizarEstiloYHora(int $userId, string $densidad, string $formato): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }

        $densidad = in_array($densidad, ['comoda', 'compacta'], true) ? $densidad : 'comoda';
        $formato = in_array($formato, ['12h', '24h'], true) ? $formato : '12h';

        $exists = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM configuracion_usuario WHERE id_usuario = ?',
            [$userId]
        ) > 0;

        if ($exists) {
            Database::executeDual(
                'UPDATE configuracion_usuario SET densidad_ui = ?, formato_hora = ? WHERE id_usuario = ?',
                [$densidad, $formato, $userId]
            );
        } else {
            Database::insertDual('configuracion_usuario', 'id_config', [
                'id_usuario' => $userId,
                'color_tema' => DEFAULT_THEME_COLOR,
                'densidad_ui' => $densidad,
                'formato_hora' => $formato,
                'inactividad_segundos' => INACTIVITY_SECONDS,
            ]);
        }

        return [
            'densidad_ui' => $densidad,
            'formato_hora' => $formato,
        ];
    }
}
