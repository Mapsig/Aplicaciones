# Conexion cPanel para Claude Code

Esta configuracion permite desplegar archivos a `mapsig.cl` usando **cPanel UAPI** por HTTPS (puerto `2083`), sin depender de SSH.

## 1) Preparar credenciales

1. Copia el archivo de ejemplo:
   - `cp .cpanel.deploy.env.example .cpanel.deploy.env`
2. Edita `.cpanel.deploy.env`:
   - Opcion recomendada: `CPANEL_AUTH_TYPE=token` + `CPANEL_API_TOKEN=<token>`
   - Opcion alternativa: `CPANEL_AUTH_TYPE=basic` + `CPANEL_PASSWORD=<password>`

Recomendado:
- Crear el token en cPanel: **Security -> Manage API Tokens**.
- Dar solo los permisos necesarios.

## 2) Scripts disponibles

- Subir archivos:
  - `scripts/cpanel-upload.sh`
- Listar archivos/carpetas remotas:
  - `scripts/cpanel-list.sh`

## 3) Ejemplos de uso

Subir frontend de Zener:

```bash
scripts/cpanel-upload.sh zener-ftth-pmo \
  public/zener-ftth-pmo/index.html \
  public/zener-ftth-pmo/app.js \
  public/zener-ftth-pmo/styles.css
```

Subir API de Zener:

```bash
scripts/cpanel-upload.sh zener-ftth-pmo/api \
  public/zener-ftth-pmo/api/index.php \
  public/zener-ftth-pmo/api/helpers.php
```

Listar archivos en servidor:

```bash
scripts/cpanel-list.sh zener-ftth-pmo file
scripts/cpanel-list.sh zener-ftth-pmo/api file
```

## 4) Integracion en Claude Code

Cuando uses Claude Code en este repo, puedes pedir:

- "Sube `public/zener-ftth-pmo/app.js` a `zener-ftth-pmo` usando `scripts/cpanel-upload.sh`"
- "Verifica `zener-ftth-pmo/api` con `scripts/cpanel-list.sh`"

Con eso Claude ejecuta el deploy directamente desde terminal.

## 5) Seguridad

- No subir `.cpanel.deploy.env` al repositorio.
- Rotar token si se comparte por error.
- Preferir token sobre password.
