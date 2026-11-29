# Esquema de Base de Datos · UBV Lab

Base de datos: `ubv_lab` · Motores: MySQL/MariaDB y PostgreSQL.

## 1. Tablas, llaves primarias y llaves foráneas

| # | Tabla | Llave primaria | Llaves foráneas / relaciones |
|---|-------|----------------|------------------------------|
| 1 | `roles` | `id_rol` | No tiene. Catálogo de roles del sistema. |
| 2 | `usuarios` | `id_usuario` | `id_rol → roles.id_rol` (`RESTRICT`). Cédula y correo son únicos. |
| 3 | `preguntas_seguridad` | `id_pregunta` | `id_usuario → usuarios.id_usuario` (`CASCADE`). Un registro por usuario. |
| 4 | `configuracion_usuario` | `id_config` | `id_usuario → usuarios.id_usuario` (`CASCADE`). Un registro por usuario. |
| 5 | `categorias_equipo` | `id_categoria` | No tiene. Catálogo de categorías. |
| 6 | `equipos` | `id_equipo` | `id_categoria → categorias_equipo.id_categoria` (`SET NULL`). Permite equipos sin categoría. |
| 7 | `materias` | `id_materia` | No tiene. Catálogo de materias del PFG. |
| 8 | `secciones` | `id_seccion` | No tiene. Catálogo de secciones y turnos. |
| 9 | `dias_semana` | `id_dia` | No tiene. Catálogo de días. |
| 10 | `reservas_laboratorio` | `id_reserva` | `id_usuario → usuarios`, `id_equipo → equipos`, `id_materia → materias`, `id_seccion → secciones`, `id_dia → dias_semana` (todas `RESTRICT`). |

### Restricciones de integridad destacadas

- `usuarios.cedula`, `usuarios.correo`, `equipos.codigo_inventario`, `materias.codigo_materia`, `secciones.codigo_seccion`, `dias_semana.nombre_dia` y `roles.nombre_rol` son únicos.
- `preguntas_seguridad.id_usuario` y `configuracion_usuario.id_usuario` son únicos: relación 1:1 con `usuarios`.
- `reservas_laboratorio.hora_fin > hora_inicio`.
- `equipos.estado` y `reservas_laboratorio.estado_reserva` tienen listas controladas de valores.
- `equipos.id_categoria` acepta `NULL` para demostrar `LEFT JOIN` y `RIGHT JOIN` con valores no relacionados.

## 2. Justificación de las formas normales

### Primera Forma Normal (1FN)

Todas las columnas almacenan un único valor atómico. No existen grupos repetidos ni listas dentro de una columna:

- El nombre y el apellido están separados en `usuarios`.
- La materia, sección, día, equipo, usuario y estado de una reserva se almacenan como referencias independientes, no como cadenas compuestas.
- Cada usuario tiene como máximo una pregunta de seguridad y una configuración, garantizado por las restricciones `UNIQUE` sobre `id_usuario`.

### Segunda Forma Normal (2FN)

Cada tabla posee una llave primaria simple y todos los atributos no clave dependen por completo de ella; no existen dependencias parciales:

- En `reservas_laboratorio`, los datos de la reserva dependen de `id_reserva`; los datos descriptivos del usuario, equipo, materia, sección y día se consultan mediante sus llaves foráneas.
- En `equipos`, el nombre, estado y categoría dependen de `id_equipo`, no del código de inventario.
- En `usuarios`, todos los datos personales, de acceso y de rol dependen de `id_usuario`.

### Tercera Forma Normal (3FN)

No existen dependencias transitivas entre atributos no clave:

- El nombre del rol está únicamente en `roles`; `usuarios` solo guarda `id_rol`.
- El nombre de la categoría está únicamente en `categorias_equipo`; `equipos` solo guarda `id_categoria`.
- El nombre y el trayecto de la materia están únicamente en `materias`.
- El turno pertenece a `secciones`; el nombre del día pertenece a `dias_semana`.
- El color del tema depende del usuario y se aísla en `configuracion_usuario`.
- La pregunta y la respuesta de seguridad se aíslan en `preguntas_seguridad`, almacenando únicamente el hash de la respuesta.
- Los atributos calculados (por ejemplo, el total de reservas de un equipo) no se almacenan; se obtienen mediante consultas.

### Resultado

El esquema evita redundancia, anomalías de inserción, actualización y borrado, y mantiene la integridad referencial en ambos motores. Las 10 tablas son las mismas en MySQL y PostgreSQL, con diferencias únicamente de tipos nativos (`TINYINT`/`BOOLEAN`, `AUTO_INCREMENT`/`IDENTITY`).

## 3. Relaciones principales

```text
roles 1 ─── N usuarios
usuarios 1 ─── 1 preguntas_seguridad
usuarios 1 ─── 1 configuracion_usuario
usuarios 1 ─── N reservas_laboratorio
categorias_equipo 1 ─── N equipos
equipos 1 ─── N reservas_laboratorio
materias 1 ─── N reservas_laboratorio
secciones 1 ─── N reservas_laboratorio
dias_semana 1 ─── N reservas_laboratorio
```
