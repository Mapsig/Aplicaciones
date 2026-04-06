# Manual de Implementacion y Migracion a PHP + MySQL (mapsig.cl)

## 1) Objetivo del manual
Este manual documenta el proceso completo aplicado para consolidar las apps en una plataforma unificada, con foco principal en la conexion y operacion sobre PHP + MySQL.

Incluye:
- Conexion a MySQL desde PHP.
- Instalacion inicial en hosting cPanel.
- Migracion de datos de apps locales a MySQL.
- Verificaciones para evitar pantallas vacias.
- Solucion de errores reales detectados (Cloudflare 1001, HTTP 500, datos no visibles).
- Estado final con modulo de administracion (usuarios y accesos) solo para Admin.

---

## 2) Arquitectura final implementada

### 2.1 Aplicacion unificada
- Entrada principal: `public/index.php`
- Plantillas: `templates/`
- Capa de datos: `src/`
- Configuracion de entorno: `config/config.php` + `.env`

### 2.2 Modulos internos migrados a MySQL
- Control Gastos:
  - UI: `public/control-gastos/`
  - API: `public/control-gastos/api/`
  - Tablas: `control_gastos_state`, `control_gastos_entities`, `control_gastos_meta`, `control_gastos_state_history`

- Gestion de Empalmes Electricos:
  - UI: `public/empalmes-electricos/`
  - API: `public/empalmes-electricos/api/`
  - Tablas: `empalmes_state`, `empalmes_state_history`

- Zener FTTH PMO:
  - UI: `public/zener-ftth-pmo/`
  - API: `public/zener-ftth-pmo/api/`
  - Tablas: `zener_ftth_state`, `zener_ftth_state_history`

- Construccion diaria:
  - Integrada en `public/index.php` (accion del modulo)
  - Tablas: `construction_daily_*`, `construction_project_*`

### 2.3 Seguridad y administracion
- Usuarios, roles y permisos por modulo/scope en MySQL.
- Bitacora de accesos (`user_access_logs`) con:
  - IP
  - navegador
  - sistema/dispositivo
  - georreferencia (lat/lng)
- Modulo `Admin` separado (solo administrador) para:
  - Gestion de usuarios
  - Vista de accesos

---

## 3) Conexion PHP -> MySQL (nucleo principal)

### 3.1 Variables de entorno
Archivo base: `.env.example`

Variables obligatorias:
- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASSWORD`

### 3.2 Carga de configuracion
Archivo: `config/config.php`

- Lee `.env`.
- Entrega configuracion `db` a la app.

### 3.3 Conexion PDO
Archivo: `src/Database.php`

DSN utilizado:
`mysql:host=<host>;port=<port>;dbname=<db>;charset=utf8mb4`

Opciones criticas:
- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
- `PDO::ATTR_EMULATE_PREPARES => false`

Mensaje controlado ante falla:
- `No fue posible conectar con MySQL. Revisa .env y permisos de base de datos.`

---

## 4) Preparacion en cPanel (PHPMySQL)

### 4.1 Crear BD y usuario
En cPanel -> **MySQL Databases**:
1. Crear base de datos (ej. `mapsicl_aplicaciones`).
2. Crear usuario MySQL.
3. Asignar usuario a la BD con privilegios **ALL PRIVILEGES**.

### 4.2 Configurar `.env`
Ejemplo:

```env
APP_NAME=Aplicaciones
DB_HOST=localhost
DB_PORT=3306
DB_NAME=mapsicl_aplicaciones
DB_USER=mapsigcl_tu_usuario
DB_PASSWORD=tu_password
```

### 4.3 Subir archivos
Opciones:
- cPanel File Manager
- FTP/SFTP
- API de cPanel (`Fileman/upload_files`)

Ejemplo (con placeholders):

```bash
curl -sk -u 'CPANEL_USER:CPANEL_PASS' \
  'https://TU_DOMINIO:2083/execute/Fileman/upload_files?dir=/home/CPANEL_USER/public_html/aplicaciones&overwrite=1' \
  -F 'file-1=@/ruta/local/public/index.php'
```

---

## 5) Instalacion inicial y migraciones

### 5.1 Instalacion inicial
Abrir en navegador:
- `/aplicaciones/install.php`

Este paso:
- Crea tablas principales desde `database/schema.sql`.
- Crea usuario admin inicial.
- Inserta modulos base si no existen.

### 5.2 Migracion incremental
Abrir:
- `/aplicaciones/migrate.php`

Este script:
- Agrega columnas faltantes (roles, avatar, etc.).
- Crea tablas nuevas si faltan (permisos, accesos, estados).
- Agrega indices para rendimiento.

Recomendacion post-ejecucion:
- Proteger o eliminar `install.php` y `migrate.php`.

---

## 6) Migracion de datos locales a MySQL (sin perdida)

### 6.1 Respaldo obligatorio previo
Antes de cualquier importacion:
- Exportar backup SQL completo.
- Exportar JSON de estado local por modulo.

Backups registrados en este proyecto (`exports/`):
- `mapsigcl_Aplicaciones_full_*.sql(.gz)`
- `control_gastos_state_local_source_*.json`
- `empalmes_state_local_source_*.json`
- `zener_ftth_state_local_source_*.json`

### 6.2 Control Gastos
Problema real observado:
- La UI quedaba vacia aun con migracion parcial.

Causa principal:
- Datos escritos solo en una estructura y lectura esperando otra.

Correccion aplicada:
- Escritura y lectura sincronizada en:
  - blob (`control_gastos_state`)
  - normalizado (`control_gastos_entities`, `control_gastos_meta`)
- Historial en `control_gastos_state_history`.
- Validacion de payload para evitar sobreescritura vacia.

### 6.3 Empalmes
- Persistencia en `empalmes_state` por claves (`state_key`).
- Soporte de semilla inicial (`seed-state.json`) si BD vacia.
- Historial en `empalmes_state_history`.

### 6.4 Zener
- Persistencia principal en `zener_ftth_state` (`id=1`).
- Historial en `zener_ftth_state_history`.
- Endpoint de estado de BD (`/api/db/status`) para diagnostico rapido.

---

## 7) Verificacion post-migracion (evitar “sigue vacio”)

### 7.1 Verificacion tecnica API
- Control Gastos: `/aplicaciones/control-gastos/api/health`
- Empalmes: `/aplicaciones/empalmes-electricos/api/health`
- Zener: `/aplicaciones/zener-ftth-pmo/api/health`
- Zener DB: `/aplicaciones/zener-ftth-pmo/api/db/status`

### 7.2 Verificacion SQL minima
Ejecutar en MySQL:

```sql
SELECT COUNT(*) AS users_total FROM users;
SELECT COUNT(*) AS modules_total FROM modules;
SELECT COUNT(*) AS cg_blob FROM control_gastos_state;
SELECT COUNT(*) AS cg_entities FROM control_gastos_entities;
SELECT COUNT(*) AS empalmes_keys FROM empalmes_state;
SELECT COUNT(*) AS zener_blob FROM zener_ftth_state;
```

### 7.3 Verificacion funcional UI
- Entrar a cada modulo.
- Confirmar que listas/KPI muestran datos.
- Si no refleja cambios: hard refresh (`Ctrl/Cmd + Shift + R`).

---

## 8) Errores reales y solucion aplicada

### 8.1 Cloudflare Error 1001 (Ray ID)
Sintoma:
- Error 1001 al acceder al sitio.

Acciones recomendadas:
1. Verificar DNS del subdominio y origen correcto.
2. Verificar disponibilidad del servidor web.
3. Validar acceso directo a cPanel y estado de cuenta hosting.

### 8.2 HTTP 500
Sintoma:
- Pagina no funciona, error 500.

Checklist tecnico:
1. Revisar `error_log` de cPanel.
2. Confirmar rutas de bootstrap/autoload/config.
3. Confirmar `.env` correcto y credenciales DB validas.
4. Probar endpoint `health` del modulo.

### 8.3 Pantalla vacia sin datos
Sintoma:
- Modulo abre pero KPI/listas en cero.

Causas frecuentes:
1. Importacion incompleta.
2. Estructura de datos no alineada con lo que consume la UI.
3. Caché del navegador.

Correccion aplicada:
- Migracion completa de estado + tablas normalizadas + historial.

---

## 9) Politica de acceso implementada

### 9.1 Roles
- `Admin`: acceso total sistema + modulo Admin.
- `Super usuario`: acceso operativo amplio en modulos, sin gestion de administracion global.
- `Usuario`: acceso restringido por modulo y scopes.

### 9.2 Modulo Admin separado
Se implemento modulo aparte para:
- Usuarios y permisos
- Accesos (auditoria)

Restriccion:
- Solo usuarios `is_admin = 1`.

---

## 10) Checklist de puesta en produccion

1. BD y usuario MySQL creados en cPanel.
2. `.env` configurado con credenciales correctas.
3. Archivos subidos a `public_html/aplicaciones`.
4. `install.php` ejecutado una vez.
5. `migrate.php` ejecutado para actualizar esquema.
6. APIs `health` respondiendo OK.
7. Datos visibles en Control Gastos, Empalmes y Zener.
8. Modulo Admin visible solo para administradores.
9. Respaldo SQL generado y guardado.
10. `install.php` y `migrate.php` protegidos/eliminados.

---

## 11) Comandos de soporte recomendados

### 11.1 Export completo MySQL
```bash
mysqldump -h HOST -u USER -p DB_NAME > backup_full.sql
```

### 11.2 Importacion de backup
```bash
mysql -h HOST -u USER -p DB_NAME < backup_full.sql
```

### 11.3 Prueba rapida de endpoint
```bash
curl -sk https://mapsig.cl/aplicaciones/control-gastos/api/health
```

---

## 12) Estado operativo actual
- Plataforma consolidada en PHP + MySQL.
- Modulos de negocio migrados y persistiendo en MySQL.
- Control de usuarios/permisos activo.
- Bitacora de accesos con georreferencia activa.
- Formato visual consolidado usando plantilla base de Empalmes.

