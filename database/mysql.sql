-- ============================================================
-- UBV Lab · Laboratorio de Programación · Esquema MySQL / MariaDB
-- Base de datos: ubv_lab
-- Motor: InnoDB · Juego de caracteres: utf8mb4
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS reservas_laboratorio;
DROP TABLE IF EXISTS dias_semana;
DROP TABLE IF EXISTS secciones;
DROP TABLE IF EXISTS materias;
DROP TABLE IF EXISTS equipos;
DROP TABLE IF EXISTS categorias_equipo;
DROP TABLE IF EXISTS configuracion_usuario;
DROP TABLE IF EXISTS preguntas_seguridad;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
    id_rol INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_rol VARCHAR(50) NOT NULL,
    PRIMARY KEY (id_rol),
    UNIQUE KEY uq_roles_nombre (nombre_rol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE usuarios (
    id_usuario INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cedula VARCHAR(20) NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    correo VARCHAR(150) NOT NULL,
    telefono VARCHAR(25) NOT NULL,
    clave_hash VARCHAR(255) NOT NULL,
    id_rol INT UNSIGNED NOT NULL,
    intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado TINYINT(1) NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario),
    UNIQUE KEY uq_usuarios_cedula (cedula),
    UNIQUE KEY uq_usuarios_correo (correo),
    KEY idx_usuarios_rol (id_rol),
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (id_rol)
        REFERENCES roles (id_rol) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE preguntas_seguridad (
    id_pregunta INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT UNSIGNED NOT NULL,
    pregunta VARCHAR(255) NOT NULL,
    respuesta_hash VARCHAR(255) NOT NULL,
    PRIMARY KEY (id_pregunta),
    UNIQUE KEY uq_preguntas_usuario (id_usuario),
    CONSTRAINT fk_preguntas_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE configuracion_usuario (
    id_config INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT UNSIGNED NOT NULL,
    color_tema CHAR(7) NOT NULL DEFAULT '#0d6efd',
    formato_hora VARCHAR(5) NOT NULL DEFAULT '12h',
    densidad_ui VARCHAR(10) NOT NULL DEFAULT 'comoda',
    inactividad_segundos INT UNSIGNED NOT NULL DEFAULT 120,
    PRIMARY KEY (id_config),
    UNIQUE KEY uq_configuracion_usuario (id_usuario),
    CONSTRAINT fk_configuracion_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias_equipo (
    id_categoria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_categoria VARCHAR(80) NOT NULL,
    PRIMARY KEY (id_categoria),
    UNIQUE KEY uq_categorias_nombre (nombre_categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE equipos (
    id_equipo INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo_inventario VARCHAR(30) NOT NULL,
    nombre_equipo VARCHAR(120) NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'Disponible',
    id_categoria INT UNSIGNED NULL,
    PRIMARY KEY (id_equipo),
    UNIQUE KEY uq_equipos_codigo (codigo_inventario),
    KEY idx_equipos_categoria (id_categoria),
    CONSTRAINT fk_equipos_categoria FOREIGN KEY (id_categoria)
        REFERENCES categorias_equipo (id_categoria) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_equipos_estado CHECK (estado IN ('Disponible', 'En uso', 'Mantenimiento', 'Fuera de servicio'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE materias (
    id_materia INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo_materia VARCHAR(20) NOT NULL,
    nombre_materia VARCHAR(120) NOT NULL,
    trayecto VARCHAR(30) NOT NULL,
    PRIMARY KEY (id_materia),
    UNIQUE KEY uq_materias_codigo (codigo_materia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE secciones (
    id_seccion INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo_seccion VARCHAR(20) NOT NULL,
    turno VARCHAR(30) NOT NULL,
    PRIMARY KEY (id_seccion),
    UNIQUE KEY uq_secciones_codigo (codigo_seccion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dias_semana (
    id_dia INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_dia VARCHAR(20) NOT NULL,
    PRIMARY KEY (id_dia),
    UNIQUE KEY uq_dias_nombre (nombre_dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservas_laboratorio (
    id_reserva INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT UNSIGNED NOT NULL,
    id_equipo INT UNSIGNED NOT NULL,
    id_materia INT UNSIGNED NOT NULL,
    id_seccion INT UNSIGNED NOT NULL,
    id_dia INT UNSIGNED NOT NULL,
    fecha_reserva DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    estado_reserva VARCHAR(20) NOT NULL DEFAULT 'Activa',
    PRIMARY KEY (id_reserva),
    KEY idx_reservas_usuario (id_usuario),
    KEY idx_reservas_equipo (id_equipo),
    KEY idx_reservas_materia (id_materia),
    KEY idx_reservas_seccion (id_seccion),
    KEY idx_reservas_dia (id_dia),
    KEY idx_reservas_fecha (fecha_reserva),
    CONSTRAINT fk_reservas_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_equipo FOREIGN KEY (id_equipo)
        REFERENCES equipos (id_equipo) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_materia FOREIGN KEY (id_materia)
        REFERENCES materias (id_materia) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_seccion FOREIGN KEY (id_seccion)
        REFERENCES secciones (id_seccion) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_dia FOREIGN KEY (id_dia)
        REFERENCES dias_semana (id_dia) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_reservas_horario CHECK (hora_fin > hora_inicio),
    CONSTRAINT chk_reservas_estado CHECK (estado_reserva IN ('Activa', 'Finalizada', 'Cancelada'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Datos iniciales
-- ============================================================

INSERT INTO roles (nombre_rol) VALUES
('Administrador'),
('Docente'),
('Estudiante');

INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
SELECT '12345678', 'Administrador', 'UBV', 'admin@ubv.edu.ve', '04141234567', '$2y$10$hcrpVOgaFSd.OcPDYUfjV.rRhgNFUmBuVCbkb6jv/3VnmUXvOS8xm', id_rol, 0, FALSE
FROM roles WHERE nombre_rol = 'Administrador';

INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
SELECT '20345678', 'Docente', 'UBV', 'docente@ubv.edu.ve', '04247654321', '$2y$10$Dfm1prFGhd2BbmgVag6mp.tYibH75jY/q5rLZSQZNo30kPBqvFIi.', id_rol, 0, FALSE
FROM roles WHERE nombre_rol = 'Docente';

INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
SELECT '30123456', 'Víctor', 'González', 'victor.gonzalez@ubv.edu.ve', '04165550101', '$2y$10$EVIs6V/xC8m6eqJTBojRB.Dd/PfOYRxXTLBBkw6ktjqGolNkj5FV.', id_rol, 0, FALSE
FROM roles WHERE nombre_rol = 'Estudiante';

INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
SELECT '28456789', 'Pedro', 'Suárez', 'pedro.suarez@ubv.edu.ve', '04128889911', '$2y$10$EVIs6V/xC8m6eqJTBojRB.Dd/PfOYRxXTLBBkw6ktjqGolNkj5FV.', id_rol, 0, FALSE
FROM roles WHERE nombre_rol = 'Estudiante';

INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash)
SELECT id_usuario, '¿Cuál es su color favorito?', '$2y$10$aEAFG.gJ3YVigUj0Z4DeBex6dQ2M7JlW4PHLqCqM1.m9xK2wcYY7W'
FROM usuarios WHERE cedula = '12345678';

INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash)
SELECT id_usuario, '¿Cuál es su color favorito?', '$2y$10$aEAFG.gJ3YVigUj0Z4DeBex6dQ2M7JlW4PHLqCqM1.m9xK2wcYY7W'
FROM usuarios WHERE cedula = '20345678';

INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash)
SELECT id_usuario, '¿Cuál es su color favorito?', '$2y$10$aEAFG.gJ3YVigUj0Z4DeBex6dQ2M7JlW4PHLqCqM1.m9xK2wcYY7W'
FROM usuarios WHERE cedula = '30123456';

INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash)
SELECT id_usuario, '¿Cuál es su color favorito?', '$2y$10$aEAFG.gJ3YVigUj0Z4DeBex6dQ2M7JlW4PHLqCqM1.m9xK2wcYY7W'
FROM usuarios WHERE cedula = '28456789';

INSERT INTO configuracion_usuario (id_usuario, color_tema, densidad_ui, formato_hora, inactividad_segundos)
SELECT id_usuario, '#0d6efd', 'comoda', '12h', 120 FROM usuarios WHERE cedula = '12345678';

INSERT INTO configuracion_usuario (id_usuario, color_tema, densidad_ui, formato_hora, inactividad_segundos)
SELECT id_usuario, '#2563eb', 'comoda', '12h', 120 FROM usuarios WHERE cedula = '20345678';

INSERT INTO configuracion_usuario (id_usuario, color_tema, densidad_ui, formato_hora, inactividad_segundos)
SELECT id_usuario, '#7c3aed', 'comoda', '12h', 120 FROM usuarios WHERE cedula = '30123456';

INSERT INTO configuracion_usuario (id_usuario, color_tema, densidad_ui, formato_hora, inactividad_segundos)
SELECT id_usuario, '#dc2626', 'comoda', '12h', 120 FROM usuarios WHERE cedula = '28456789';

INSERT INTO categorias_equipo (nombre_categoria) VALUES
('Computación'),
('Redes'),
('Electrónica'),
('Robótica');

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'COMP-001', 'Dell OptiPlex 7090', 'Disponible', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Computación';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'COMP-002', 'HP ProDesk 400 G7', 'En uso', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Computación';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'RED-001', 'Router Cisco 2911', 'Disponible', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Redes';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'RED-002', 'Switch TP-Link TL-SG1024', 'Mantenimiento', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Redes';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'ELE-001', 'Osciloscopio Rigol DS1054Z', 'Disponible', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Electrónica';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
SELECT 'ELE-002', 'Multímetro Fluke 117', 'Disponible', id_categoria FROM categorias_equipo WHERE nombre_categoria = 'Electrónica';

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
VALUES ('COMP-003', 'Lenovo ThinkCentre M70q', 'Disponible', NULL);

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
VALUES ('COMP-004', 'Asus ExpertCenter D500', 'En uso', NULL);

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria)
VALUES ('PROY-001', 'Proyector Epson PowerLite', 'Fuera de servicio', NULL);

INSERT INTO materias (codigo_materia, nombre_materia, trayecto) VALUES
('PRG-101', 'Programación I', 'Trayecto I'),
('PRG-201', 'Programación II', 'Trayecto II'),
('BD-201', 'Base de Datos', 'Trayecto II'),
('RED-301', 'Redes de Computadoras', 'Trayecto III'),
('ISW-401', 'Ingeniería de Software', 'Trayecto IV');

INSERT INTO secciones (codigo_seccion, turno) VALUES
('SEC-01', 'Mañana'),
('SEC-02', 'Tarde'),
('SEC-03', 'Noche');

INSERT INTO dias_semana (nombre_dia) VALUES
('Lunes'),
('Martes'),
('Miércoles'),
('Jueves'),
('Viernes');

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-09', '07:00:00', '08:30:00', 'Activa'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '30123456'
  AND e.codigo_inventario = 'COMP-001'
  AND m.codigo_materia = 'PRG-101'
  AND s.codigo_seccion = 'SEC-01'
  AND d.nombre_dia = 'Lunes';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-11', '13:00:00', '14:30:00', 'Activa'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '30123456'
  AND e.codigo_inventario = 'COMP-003'
  AND m.codigo_materia = 'BD-201'
  AND s.codigo_seccion = 'SEC-02'
  AND d.nombre_dia = 'Miércoles';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-10', '18:00:00', '19:30:00', 'Activa'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '20345678'
  AND e.codigo_inventario = 'RED-001'
  AND m.codigo_materia = 'RED-301'
  AND s.codigo_seccion = 'SEC-03'
  AND d.nombre_dia = 'Martes';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-12', '14:30:00', '16:00:00', 'Finalizada'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '20345678'
  AND e.codigo_inventario = 'ELE-001'
  AND m.codigo_materia = 'ISW-401'
  AND s.codigo_seccion = 'SEC-02'
  AND d.nombre_dia = 'Jueves';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-13', '08:30:00', '10:00:00', 'Activa'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '12345678'
  AND e.codigo_inventario = 'COMP-002'
  AND m.codigo_materia = 'PRG-201'
  AND s.codigo_seccion = 'SEC-01'
  AND d.nombre_dia = 'Viernes';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-09', '18:00:00', '19:00:00', 'Cancelada'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '12345678'
  AND e.codigo_inventario = 'RED-002'
  AND m.codigo_materia = 'RED-301'
  AND s.codigo_seccion = 'SEC-03'
  AND d.nombre_dia = 'Lunes';

INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, fecha_reserva, hora_inicio, hora_fin, estado_reserva)
SELECT u.id_usuario, e.id_equipo, m.id_materia, s.id_seccion, d.id_dia, '2026-11-10', '10:00:00', '11:30:00', 'Activa'
FROM usuarios u
CROSS JOIN equipos e
CROSS JOIN materias m
CROSS JOIN secciones s
CROSS JOIN dias_semana d
WHERE u.cedula = '30123456'
  AND e.codigo_inventario = 'COMP-004'
  AND m.codigo_materia = 'PRG-201'
  AND s.codigo_seccion = 'SEC-01'
  AND d.nombre_dia = 'Martes';
