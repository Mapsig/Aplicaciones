# App Unificada (PHP + MySQL)

Base para agrupar varias apps en una sola interfaz, con autenticacion, panel unico y gestion de modulos internos/externos.

## Manual completo del proyecto

- Ver manual operativo: `MANUAL_PHPMYSQL_MAPSIG.md`

## Que incluye

- Login de administrador.
- Panel principal con accesos a modulos activos.
- Modulo de usuarios y permisos por modulo.
- CRUD de modulos:
  - `internal`: modulo interno dentro de esta app.
  - `external`: link a una app previa (otro dominio/subdominio).
- Instalador web (`public/install.php`) que crea tablas y usuario admin.
- Estructura simple para hosting compartido con PHP + MySQL.

## Estructura

```text
config/
database/
public/
src/
templates/
.env.example
README.md
```

## Configuracion local/hosting

1. Copia `.env.example` a `.env`.
2. Ajusta credenciales MySQL:
   - `DB_HOST`
   - `DB_PORT`
   - `DB_NAME`
   - `DB_USER`
   - `DB_PASSWORD`
3. (Opcional, Construccion diaria con fotos) Ajusta Google Drive:
   - `GDRIVE_ENABLED=1`
   - `GDRIVE_SERVICE_ACCOUNT_JSON_PATH=/ruta/a/service-account.json`
   - `GDRIVE_CONSTRUCTION_ROOT_FOLDER_ID=<id_carpeta_raiz>`
   - `GDRIVE_SHARED_DRIVE_ID=<id_shared_drive>` (opcional)
   - `GDRIVE_TIMEOUT_SECONDS=35` (opcional)
4. (Recomendado en produccion) Mantener Zener solo en MySQL:
   - `ZENER_ALLOW_FILE_FALLBACK=0`
   - `ZENER_HISTORY_KEEP_ROWS=40` (retencion de snapshots)
   - `ZENER_HISTORY_MIN_INTERVAL_SECONDS=180` (evita snapshots excesivos)
   - `ZENER_HISTORY_FORCE_SOURCES=` (opcional CSV de fuentes criticas)
5. (Opcional, Bot Telegram Construccion diaria):
   - `TELEGRAM_ENABLED=1`
   - `TELEGRAM_BOT_TOKEN=<token_del_bot>`
   - `TELEGRAM_WEBHOOK_SECRET=<secreto_webhook>`
   - `TELEGRAM_CONSTRUCTION_LINK_CODE=<codigo_vinculacion>` (opcional, recomendado)
   - `TELEGRAM_CONSTRUCTION_MINIAPP_URL=https://mapsig.cl/aplicaciones/construction-miniapp.php` (opcional)
   - `TELEGRAM_API_BASE_URL=https://api.telegram.org` (default)
6. Sube todo el proyecto al servidor.
7. Define `public/` como document root (si tu hosting lo permite).
8. Abre en navegador: `/install.php`.
9. Crea el usuario admin en el formulario.
10. Ingresa a `/index.php`.

## Migracion para instancia existente

Si ya tenias la app funcionando y actualizaste codigo:

1. Abre `/migrate.php`.
2. Ejecuta la migracion de `usuarios y permisos`.
3. Protege o elimina `migrate.php` al terminar.

## Publicacion en hosting PHPMySQL (cPanel tipico)

1. Crea base de datos MySQL y usuario desde cPanel.
2. Asigna permisos del usuario a la BD.
3. Sube archivos por File Manager o FTP.
4. Si no puedes apuntar el dominio directo a `public/`:
   - Mueve el contenido de `public/` al directorio publico (`public_html`).
   - Ajusta rutas `require` en `index.php` e `install.php` para apuntar a carpetas `src/`, `config/`, etc.
5. Ejecuta `install.php`.
6. Elimina o protege `install.php` luego de instalar.

## Deploy por cPanel API (Claude Code / Codex)

Se incluye un flujo de despliegue remoto por cPanel UAPI (HTTPS `:2083`) para subir archivos desde terminal:

- Guia: `CLAUDE_CODE_CPANEL_DEPLOY.md`
- Script de upload: `scripts/cpanel-upload.sh`
- Script de verificacion: `scripts/cpanel-list.sh`
- Variables ejemplo: `.cpanel.deploy.env.example`

## Como unificar tus apps anteriores

1. Crea un modulo por cada app existente.
2. Si la app antigua sigue separada, crea modulo `external` con su URL.
3. Migra de forma gradual logica y tablas hacia modulos `internal`.
4. Centraliza autenticacion y menu en esta app.

## Siguiente paso recomendado

Cuando me compartas los nombres/rutas de tus apps actuales, te hago la migracion concreta a modulos internos dentro de esta base.

## Modulo importado: Control Gastos

- Ruta publica: `/aplicaciones/control-gastos/index.html`
- API integrada en PHP/MySQL:
  - `/aplicaciones/control-gastos/api/health`
  - `/aplicaciones/control-gastos/api/state` (GET/PUT)
- Estado migrado desde el sistema anterior hacia MySQL en tabla `control_gastos_state`.

## Modulo importado: Gestion de Empalmes Electricos

- Ruta publica: `/aplicaciones/empalmes-electricos/index.html`
- API integrada en PHP/MySQL:
  - `/aplicaciones/empalmes-electricos/api/health`
  - `/aplicaciones/empalmes-electricos/api/state` (GET)
  - `/aplicaciones/empalmes-electricos/api/state/cases` (PUT)
  - `/aplicaciones/empalmes-electricos/api/state/workflow` (PUT)
  - `/aplicaciones/empalmes-electricos/api/state/reset` (POST)
  - `/aplicaciones/empalmes-electricos/api/report/executive` (POST, PDF)
- Estado migrado desde PostgreSQL local hacia MySQL con semilla en `public/empalmes-electricos/api/seed-state.json`.

## Modulo importado: Zener FTTH PMO

- Ruta publica: `/aplicaciones/zener-ftth-pmo/index.html`
- API integrada en PHP/MySQL:
  - `/aplicaciones/zener-ftth-pmo/api/health`
  - `/aplicaciones/zener-ftth-pmo/api/db/status`
  - `/aplicaciones/zener-ftth-pmo/api/db/maintenance` (GET/POST, solo admin/super user)
- Estado persistido en MySQL en tablas `zener_ftth_state` y `zener_ftth_state_history`.

## Bot Telegram: Construccion diaria

- Webhook endpoint:
  - `/aplicaciones/construction-daily-bot.php`
- Mini App endpoint:
  - `/aplicaciones/construction-miniapp.php`
- Tablas MySQL usadas por el bot:
  - `construction_telegram_users`
  - `construction_telegram_sessions`
- Flujo de uso (chat privado con el bot):
  - `/vincular correo@mapsig.cl` (y codigo si configuraste `TELEGRAM_CONSTRUCTION_LINK_CODE`)
  - `/nuevo`
  - elegir `project_id`
  - ingresar fecha `YYYY-MM-DD` (o `hoy` / `ayer`)
  - enviar filas: `Grupo;Actividad1,Actividad2;Material1,Material2;Cantidad;Observacion`
  - `/continuar`
  - observaciones del dia
  - compartir ubicacion (requisito obligatorio)
  - confirmar guardar
- Comandos disponibles:
  - `/ayuda`
  - `/estado`
  - `/proyectos`
  - `/miniapp`
  - `/nuevo`
  - `/continuar`
  - `/cancelar`
  - `/desvincular`

### Mini App (botones de seleccion)

- En Telegram, usar comando `/miniapp`.
- El bot envia un boton `Abrir Mini App`.
- La mini app valida `init_data` de Telegram y solo permite guardar para usuarios vinculados.
- Respeta permisos y asignaciones:
  - si el tecnico solo tiene proyectos asignados por supervisor, solo ve esos proyectos.
- Requisito de negocio activo:
  - georreferencia obligatoria (lat/lng) para guardar trabajo diario.
- Guarda directamente en MySQL usando las mismas tablas del modulo `construccion-diaria`.

### Registrar webhook en Telegram

Ejemplo (reemplaza variables):

```bash
curl -s \"https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/setWebhook?url=https://mapsig.cl/aplicaciones/construction-daily-bot.php%3Fk%3D${TELEGRAM_WEBHOOK_SECRET}\"
```
