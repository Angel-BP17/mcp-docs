# Servidor MCP Remoto SSOT (Single Source of Truth) en Laravel

Servidor **Model Context Protocol (MCP)** remoto sobre **HTTP Streamable / SSE**, construido con **Laravel**, el paquete oficial **`laravel/mcp`** y autenticación Bearer mediante **`laravel/sanctum`**.

Su propósito es centralizar archivos Markdown (`.md`) como **Fuente Única de la Verdad (Single Source of Truth - SSOT)** para proyectos compuestos por múltiples repositorios independientes (**Backend API**, **Frontend Web**, **App Móvil** y **Cliente de Escritorio**), versionando automáticamente cada cambio en un repositorio Git privado.

---

## Tabla de Contenidos

1. [Arquitectura y Estructura de Carpetas](#1-arquitectura-y-estructura-de-carpetas)
2. [Componentes MCP Expuestos (`/mcp/ssot`)](#2-componentes-mcp-expuestos-mcpssot)
3. [Instalación y Uso en Entorno Local](#3-instalación-y-uso-en-entorno-local)
4. [Guía Paso a Paso: Despliegue en Dokploy](#4-guía-paso-a-paso-despliegue-en-dokploy)
5. [Configuración de Clientes IA (Cursor y Claude Code)](#5-configuración-de-clientes-ia-cursor-y-claude-code)
6. [Pruebas Automatizadas y Calidad de Código](#6-pruebas-automatizadas-y-calidad-de-código)

---

## 1. Arquitectura y Estructura de Carpetas

```text
.
├── app/
│   ├── Console/Commands/
│   │   └── CreateMcpTokenCommand.php        # Comando: php artisan mcp:create-token {name}
│   ├── Enums/
│   │   ├── AccionDocumento.php              # creado | reemplazado | anexado | eliminado
│   │   └── ModoGuardado.php                 # reemplazar | anexar
│   ├── Exceptions/
│   │   ├── SsotDocumentNotFoundException.php
│   │   └── SsotPathException.php            # Bloqueo estricto de Path Traversal
│   ├── Mcp/
│   │   ├── Prompts/
│   │   │   ├── InicializarProyectoSsotPrompt.php
│   │   │   └── SincronizarContratoApiPrompt.php
│   │   ├── Resources/
│   │   │   └── DocumentoMarkdownResource.php # Plantilla URI: ssot://{proyecto}/{archivo}
│   │   ├── Servers/
│   │   │   └── SsotDocsServer.php            # Servidor MCP principal
│   │   └── Tools/
│   │       ├── BuscarEnDocsTool.php
│   │       ├── EliminarDocumentoTool.php
│   │       ├── GuardarDocumentoTool.php
│   │       ├── LeerDocumentoTool.php
│   │       └── ListarProyectosYDocsTool.php
│   └── Services/
│       ├── GitSyncService.php               # git init/add/commit/push automático con lock atómico
│       └── SsotStorageService.php           # Gestión segura de archivos en storage/app/ssot
├── config/
│   ├── filesystems.php                      # Disco dedicado "ssot" -> storage/app/ssot
│   └── ssot.php                             # Configuración centralizada de límites y Git
├── docker/
│   ├── entrypoint.sh                        # Permisos, llaves SSH, clone inicial y migraciones
│   ├── nginx/default.conf                   # fastcgi_buffering off en /mcp/* para streaming SSE
│   ├── php/php-production.ini               # output_buffering = Off e implicit_flush = On
│   ├── php/www.conf                         # Pool PHP-FPM con clear_env = no
│   └── supervisor/supervisord.conf          # Orquestación Nginx + PHP-FPM
├── routes/
│   └── ai.php                               # Endpoint /mcp/ssot protegido con auth:sanctum
├── storage/app/ssot/                        # Raíz persistente: {proyecto}/{archivo}.md
├── Dockerfile
└── docker-compose.yml
```

---

## 2. Componentes MCP Expuestos (`/mcp/ssot`)

### Recurso (Resource Template)
| Nombre | URI Template | MIME Type | Descripción |
| :--- | :--- | :--- | :--- |
| `documento-markdown-ssot` | `ssot://{proyecto}/{archivo}` | `text/markdown` | Lee directamente el contenido completo de un documento Markdown específico. |

### Herramientas (Tools)
| Herramienta | Parámetros Principales | Descripción |
| :--- | :--- | :--- |
| `listar-proyectos-y-docs` | `proyecto?` | Lista proyectos en `storage/app/ssot/` y sus archivos `.md` con tamaño, fecha ISO-8601 y URI `ssot://`. |
| `leer-documento` | `proyecto`, `archivo` | Devuelve el contenido íntegro y metadata (`tamano_bytes`, `total_lineas`, `ultima_modificacion`). |
| `buscar-en-docs` | `consulta`, `proyecto?`, `es_regex?`, `sensible_mayusculas?`, `limite?` | Busca texto literal o regex PCRE línea por línea, retornando solo fragmentos coincidentes con número de línea y contexto. |
| `guardar-documento` | `proyecto`, `archivo`, `contenido`, `modo` (`reemplazar` \| `anexar`), `mensaje_commit?` | Sanitiza nombres, previene Path Traversal, escribe el `.md` y dispara `GitSyncService`. |
| `eliminar-documento` | `proyecto`, `archivo`, `motivo?` | Elimina un `.md` obsoleto y registra el commit/push de baja en Git. |

### Plantillas de Prompts
| Prompt | Argumentos | Propósito |
| :--- | :--- | :--- |
| `sincronizar-contrato-api` | `proyecto`, `rol_repositorio` (`backend-api`, `frontend-web`, `app-movil`, `cliente-escritorio`), `archivo_contrato?` | Audita rutas/controladores del backend o servicios HTTP del cliente frente a `api-contratos.md` y sincroniza cambios. |
| `inicializar-proyecto-ssot` | `proyecto`, `descripcion?`, `aplicaciones?` | Crea la base documental estándar (`arquitectura.md`, `api-contratos.md`, `modelos-datos.md`, `reglas-negocio.md`). |

---

## 3. Instalación y Uso en Entorno Local

```bash
# 1. Instalar dependencias PHP
composer install

# 2. Preparar archivo de entorno y llave de aplicación
cp .env.example .env
php artisan key:generate

# 3. Crear base de datos SQLite local y ejecutar migraciones (incluye Sanctum)
touch database/database.sqlite
php artisan migrate

# 4. Generar un Bearer Token para tus agentes de IA
php artisan mcp:create-token cursor-local
```

Para levantar el entorno containerizado localmente con Docker Compose:

```bash
APP_KEY=$(php artisan key:generate --show) docker compose up -d --build
docker exec -it ssot-mcp-server php artisan mcp:create-token cursor-local
```

---

## 4. Guía Paso a Paso: Despliegue en Dokploy

### Paso 1: Crear la Aplicación en Dokploy
1. En tu panel de **Dokploy**, entra a tu proyecto y crea un servicio de tipo **Application**.
2. Conecta el repositorio Git de esta aplicación Laravel.
3. En la pestaña **General -> Build Type**, selecciona **`Dockerfile`**:
   - **Dockerfile Path:** `Dockerfile`
   - **Docker Context Path:** `.`
4. En la pestaña **Domains**, asigna tu dominio con HTTPS habilitado (ej. `https://ssot.tudominio.com`) apuntando al **Container Port `80`**.
   - El contenedor expone un healthcheck nativo en `GET /up` y ya tiene `fastcgi_buffering off`, `gzip off` y `X-Accel-Buffering: no` configurados para `/mcp/*`, por lo que Traefik en Dokploy mantendrá las conexiones HTTP/SSE sin cortes ni almacenamiento en búfer.

### Paso 2: Configurar Volúmenes Persistentes (Mounts)
Para garantizar **cero pérdida de documentos Markdown ni tokens de acceso** entre redespliegues, ve a la pestaña **Advanced -> Mounts (Volumes)** en Dokploy y agrega:

1. **Volumen de Documentos Markdown y Repositorio Git SSOT (Obligatorio):**
   - **Type:** `Volume`
   - **Volume Name:** `ssot-markdown-storage`
   - **Mount Path (dentro del contenedor):** `/var/www/html/storage/app/ssot`

2. **Persistencia de Base de Datos (Tokens Sanctum):**
   - **Opción A (Recomendada en producción):** Crea una base de datos **PostgreSQL** o **MySQL** en Dokploy y configura `DB_CONNECTION=pgsql` (o `mysql`) con sus credenciales internas.
   - **Opción B (SQLite persistente sin servidor externo):** Agrega un segundo volumen `Volume`:
     - **Volume Name:** `ssot-sqlite-storage`
     - **Mount Path:** `/var/www/html/storage/database`
     - Y define `DB_CONNECTION=sqlite` y `DB_DATABASE=/var/www/html/storage/database/database.sqlite`.

### Paso 3: Configurar Llave SSH para Sincronización Git (`GitSyncService`)
Si deseas que cada cambio en `storage/app/ssot` haga `git commit` y `git push` automático hacia un repositorio privado de respaldo en **GitHub** o **GitLab** (por ejemplo `git@github.com:tu-org/ssot-docs-vault.git`):

1. Genera un par de llaves SSH dedicado sin passphrase en tu máquina:
   ```bash
   ssh-keygen -t ed25519 -C "ssot-mcp-dokploy" -f ./ssot_deploy_key -N ""
   ```
2. Copia el contenido público (`ssot_deploy_key.pub`) y agrégalo en tu repositorio privado de documentos:
   - **GitHub:** *Settings -> Deploy keys -> Add deploy key* (**marca la casilla "Allow write access"**).
   - **GitLab:** *Settings -> Repository -> Deploy keys* (**habilita "Grant write permissions to this key"**).
3. Entrega la llave privada (`ssot_deploy_key`) al contenedor en Dokploy usando **cualquiera de estos dos métodos** soportados automáticamente por `docker/entrypoint.sh`:
   - **Método A (File Mount en Dokploy):** En **Advanced -> Mounts -> File Mount**, pega el contenido de `ssot_deploy_key` y móntalo en:
     ```text
     /etc/ssot-ssh/id_ed25519
     ```
   - **Método B (Variable de Entorno):** Pega el contenido completo de la llave privada en la variable `SSOT_GIT_SSH_PRIVATE_KEY`. El `entrypoint.sh` la instalará en `/var/www/.ssh/id_ed25519` con permisos `0600` y `StrictHostKeyChecking accept-new`.

### Paso 4: Variables de Entorno en Dokploy
En la pestaña **Environment** de Dokploy, configura:

```dotenv
APP_NAME="SSOT MCP Docs Server"
APP_ENV=production
APP_KEY=base64:GENERA_UNA_LLAVE_CON_ARTISAN_KEY_GENERATE
APP_DEBUG=false
APP_URL=https://ssot.tudominio.com

LOG_CHANNEL=stderr
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync

# Base de datos (SQLite persistente o PostgreSQL de Dokploy)
DB_CONNECTION=sqlite
DB_DATABASE=/var/www/html/storage/database/database.sqlite

# Configuración SSOT y GitSyncService
SSOT_DISK=ssot
SSOT_MAX_FILE_SIZE_KB=2048
SSOT_GIT_ENABLED=true
SSOT_GIT_REMOTE_URL=git@github.com:tu-organizacion/ssot-markdown-repo.git
SSOT_GIT_BRANCH=main
SSOT_GIT_USER_NAME="SSOT MCP Bot"
SSOT_GIT_USER_EMAIL="ssot-bot@tudominio.com"
SSOT_GIT_TIMEOUT=30
```

### Paso 5: Desplegar y Emitir Tokens para cada Equipo / Repositorio
1. Haz clic en **Deploy** en Dokploy.
2. Abre la pestaña **Terminal** del contenedor en Dokploy y genera tokens independientes por repositorio o desarrollador para mantener trazabilidad y revocación granular:

```bash
php artisan mcp:create-token backend-api
php artisan mcp:create-token frontend-web
php artisan mcp:create-token mobile-app
php artisan mcp:create-token desktop-client
```

---

## 5. Configuración de Clientes IA (Cursor, Claude Code, Antigravity y Codex)

Conecta cada repositorio de tu ecosistema (**Backend API**, **Frontend Web**, **App Móvil**, **Cliente de Escritorio**) apuntando al endpoint remoto `https://ssot.tudominio.com/mcp/ssot`.

> **Recomendación de seguridad:** Nunca subas tokens en texto plano al control de versiones. Define una variable de entorno local en tu estación de trabajo (`export SSOT_MCP_TOKEN="1|tu_token_sanctum..."`) o agrega el archivo de configuración local a `.gitignore` si tu cliente requiere el valor literal.

### A. Configuración para Cursor (`.cursor/mcp.json`)

Crea el archivo `.cursor/mcp.json` en la raíz de cada uno de tus repositorios (Frontend, Backend API, Móvil o Escritorio):

```json
{
  "mcpServers": {
    "ssot-docs": {
      "url": "https://ssot.tudominio.com/mcp/ssot",
      "headers": {
        "Authorization": "Bearer ${env:SSOT_MCP_TOKEN}"
      }
    }
  }
}
```

*(Si prefieres definir el token directamente en tu configuración global `~/.cursor/mcp.json`, reemplaza `${env:SSOT_MCP_TOKEN}` por el token devuelto por `php artisan mcp:create-token`).*

### B. Configuración para Claude Code (`.mcp.json` o CLI)

En la raíz de tus repositorios de **Frontend**, **Backend API** o **Móvil**, crea el archivo `.mcp.json`:

```json
{
  "mcpServers": {
    "ssot-docs": {
      "type": "http",
      "url": "https://ssot.tudominio.com/mcp/ssot",
      "headers": {
        "Authorization": "Bearer ${SSOT_MCP_TOKEN}"
      }
    }
  }
}
```

O regístralo directamente desde la terminal de cada repositorio con el CLI de **Claude Code**:

```bash
claude mcp add --transport http ssot-docs https://ssot.tudominio.com/mcp/ssot \
  --header "Authorization: Bearer ${SSOT_MCP_TOKEN}"
```

### C. Configuración para Google Antigravity (`.agents/mcp_config.json`)

Antigravity utiliza la clave `serverUrl` para servidores MCP remotos. Puedes configurarlo por proyecto en `.agents/mcp_config.json` o de forma global en `~/.gemini/config/mcp_config.json`:

```json
{
  "mcpServers": {
    "ssot-docs": {
      "serverUrl": "https://ssot.tudominio.com/mcp/ssot",
      "headers": {
        "Authorization": "Bearer TU_TOKEN_SANCTUM"
      }
    }
  }
}
```

### D. Configuración para OpenAI Codex (`.codex/config.toml`)

En Codex CLI (`~/.codex/config.toml` o `.codex/config.toml`), `bearer_token_env_var` recibe el **nombre de la variable de entorno** que contiene tu Bearer Token:

```toml
[mcp_servers.ssot_docs]
url = "https://ssot.tudominio.com/mcp/ssot"
bearer_token_env_var = "SSOT_MCP_TOKEN"
```

### Ejemplo de Flujo de Trabajo Multi-Repositorio

1. **Inicialización del proyecto (una sola vez):**
   Invoca el prompt `inicializar-proyecto-ssot` con `proyecto: "mi-plataforma"` para crear `arquitectura.md`, `api-contratos.md`, `modelos-datos.md` y `reglas-negocio.md`.
2. **En el repositorio `Backend API`:**
   Tras crear o modificar endpoints, ejecuta el prompt `sincronizar-contrato-api` con `proyecto: "mi-plataforma"` y `rol_repositorio: "backend-api"`. El agente actualizará `api-contratos.md` y `GitSyncService` hará commit + push automático.
3. **En los repositorios `Frontend Web` / `App Móvil` / `Cliente de Escritorio`:**
   Ejecuta `sincronizar-contrato-api` con `proyecto: "mi-plataforma"` y `rol_repositorio: "frontend-web"` (o `app-movil`). El agente leerá `ssot://mi-plataforma/api-contratos.md` y adaptará los servicios HTTP, DTOs y tipos locales sin romper el contrato.

---

## 6. Pruebas Automatizadas y Calidad de Código

Ejecutar la suite de pruebas con **Pest**:

```bash
php artisan test --compact
```

Formatear el código siguiendo el estándar de Laravel con **Pint**:

```bash
vendor/bin/pint
```
