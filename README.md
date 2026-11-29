# UBV Lab · Laboratorio de Programación

Sistema web del Laboratorio de Programación del PFG de Informática, UBV Sede Zulia. Opera con escritura simultánea en MySQL/MariaDB y PostgreSQL, y permite alternar el motor de lectura desde la interfaz.

## Requisitos

- PHP 8.1 o superior con `pdo_mysql`, `pdo_pgsql`, `mbstring` y `openssl`.
- MySQL/MariaDB en `localhost:3306`.
- PostgreSQL en `localhost:5432`.
- Apache con `mod_rewrite` opcional (no se requieren rutas amigables).

Las credenciales se configuran en `config/config.php`:

| Motor | Host | Puerto | Base de datos | Usuario | Clave |
|-------|------|--------|---------------|---------|-------|
| MySQL | localhost | 3306 | ubv_lab | root | *(vacía)* |
| PostgreSQL | localhost | 5432 | ubv_lab | postgres | 12345678 |

## Instalación

1. Inicie Apache, MySQL y PostgreSQL.
2. Abra `http://localhost/victor_gonzalez/instalar.php`.
3. Pulse **Instalar en ambos motores**. El instalador crea las bases de datos, las 10 tablas y los datos iniciales en MySQL y PostgreSQL.
4. Ingrese por `login.php`.

El instalador solo acepta conexiones desde `localhost` y solicita confirmación antes de eliminar las tablas existentes.

### Credenciales iniciales

| Rol | Cédula | Correo | Clave | Respuesta de seguridad |
|-----|--------|--------|-------|------------------------|
| Administrador | 12345678 | admin@ubv.edu.ve | Admin123* | azul |
| Docente | 20345678 | docente@ubv.edu.ve | Docente123* | azul |
| Estudiante (Víctor González) | 30123456 | victor.gonzalez@ubv.edu.ve | Estudiante123* | azul |
| Estudiante | 28456789 | pedro.suarez@ubv.edu.ve | Estudiante123* | azul |

## Módulos

- `index.php`: KPIs, CRUD por modales de reservas, equipos y usuarios, filtro multicriterio en tiempo real.
- `joins.php` y `exportar_reporte.php`: módulo de Reportes (`INNER`, `LEFT`, `RIGHT` y `CROSS JOIN`) con filtrado dinámico, impresión institucional (`@media print`), exportación directa a **PDF** y **Excel (`.xlsx`)** respetando los filtros activos, vista de consulta SQL bajo demanda (solo Administrador) y badges `Sin reserva / NULL` / `Sin categoría / NULL`.
- `configuracion.php`: color principal corporativo o libre, guardado dual y aplicación inmediata.
- `login.php`, `registro.php`, `recuperar.php`: acceso por cédula o correo, bloqueo al tercer intento, registro público de estudiantes con pregunta de seguridad y recuperación en 3 pasos mediante **pregunta de seguridad** o **código de 6 dígitos enviado por SMTP real al correo electrónico** (configurable desde *Configuración → Sesión y Sistema* como Administrador o en `config/config.php`).
- `instalar.php`: creación y siembra automática de ambos motores.
- `api/reservas.php`, `api/preferencias.php`, `api/heartbeat.php`: endpoints del filtrado, color y control de inactividad.

## Matriz de permisos por rol

| Módulo / Acción | Administrador | Docente | Estudiante |
|---|---|---|---|
| **Registro público (`registro.php`)** | Bloqueado | Bloqueado *(creado por Administrador)* | Permitido *(rol único en registro público)* |
| **Agenda de reservas (Ver)** | Todas las reservas | Sus reservas + reservas de Estudiantes | Solo sus propias reservas |
| **Reservas: Crear** | Para cualquier usuario activo *(sin límite · 90 días)* | Para sí mismo o Estudiantes *(máx. 10 activas · 90 días)* | Solo para sí mismo *(máx. 2 activas · 30 días)* |
| **Reservas: Editar** | Cualquier reserva activa | Solo sus reservas activas | Solo sus reservas activas |
| **Reservas: Finalizar / Cancelar** | Cualquier reserva activa | Sus reservas activas + reservas activas de Estudiantes | Solo sus reservas activas |
| **Reservas: Eliminar historial** | Permitido | Bloqueado *(conserva trazabilidad)* | Bloqueado *(conserva trazabilidad)* |
| **Inventario de equipos** | CRUD total | Solo lectura | Solo lectura |
| **Directorio de usuarios** | Todos los roles (CRUD; no elimina su propia cuenta ni último Admin) | Solo Estudiantes (ver, crear, editar y desbloquear; sin eliminar) | Oculto y bloqueado *(privacidad PII)* |
| **Materias y Secciones** | CRUD total | Solo consulta (lectura) | Oculto y bloqueado |
| **Reportes (`joins.php`)** | 4 reportes JOIN + visor de consulta SQL | 4 reportes JOIN *(sin visor SQL)* | Oculto y bloqueado |
| **Infraestructura BD (selector `READ`, paridad 10 tablas, secuencias PG)** | Permitido | Oculto y bloqueado | Oculto y bloqueado |

- La política de autorización está centralizada en `includes/RolePolicy.php` y se valida en cada petición `GET`, `POST` y endpoint `api/*.php`.
- En la barra lateral (Sidebar) y barra superior se muestra de forma permanente el rol activo con indicador visual diferenciado (`Administrador`, `Docente` o `Estudiante`).
- Toda la persistencia mantiene la sincronización dual en tiempo real entre MySQL y PostgreSQL mediante transacciones coordinadas e inserción con paridad garantizada de llaves primarias.

## Seguridad

- Contraseñas y respuestas de seguridad con `password_hash` (bcrypt).
- Consultas preparadas en ambos motores.
- CSRF en todos los formularios y endpoints de escritura.
- Cookies `HttpOnly` y `SameSite=Lax`, regeneración de sesión al autenticar.
- Cierre por inactividad a los 120 segundos, validado en PHP y con cuenta regresiva en JavaScript.
- Bloqueo de cuenta sincronizado en MySQL y PostgreSQL al tercer intento fallido.
- `.htaccess` restringe `config`, `includes`, `database` y `storage`.

## Base de datos

- `database/mysql.sql`: esquema y datos para MySQL/MariaDB.
- `database/postgresql.sql`: esquema y datos para PostgreSQL.
- `database/ESQUEMA_BD.md`: las 10 tablas, llaves primarias/foráneas y justificación de 1FN, 2FN y 3FN.

## Estructura

```text
config/         Configuración, motor dual PDO e instalador
includes/       Sesión, utilidades, layout, repositorio y parciales
api/            Endpoints AJAX
assets/         CSS, JavaScript y dependencias locales
database/       Esquemas SQL y documentación
storage/        Marca de instalación
```
