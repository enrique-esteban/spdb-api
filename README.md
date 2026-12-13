# Save Point DB — API

API REST y panel de administración de **Save Point DB**, un catálogo de videojuegos que se nutre de [IGDB](https://www.igdb.com/) y permite a los usuarios valorar y reseñar juegos.

- **API pública** (`/api/...`): listado y búsqueda de juegos, fichas, taxonomías (plataformas, géneros, franquicias, temas y modos de juego) y reseñas.
- **Panel de administración** (`/admin`): hecho con Filament, para gestionar el catálogo.
- **Sincronización con IGDB**: comandos Artisan que descargan juegos y datos de referencia.

El frontend (Nuxt) vive en un repositorio aparte (`spdb-web`).

## Stack

| Componente | Versión |
| --- | --- |
| PHP | 8.5 (contenedor de Sail) |
| Laravel | 13 |
| Filament | 5 |
| Laravel Sanctum | 4 |
| PostgreSQL | 18 |
| PHPUnit | 12 |

Todo se ejecuta dentro de Docker mediante [Laravel Sail](https://laravel.com/docs/sail): **no hace falta tener PHP, Composer, Node ni PostgreSQL instalados en tu máquina**.

---

## Requisitos previos

- **Git**
- **Docker** con el plugin **Docker Compose v2** (`docker compose version` debe funcionar).
  - En Linux, tu usuario debe poder usar Docker sin `sudo` (estar en el grupo `docker`).
- Los puertos **8000** (app), **5173** (Vite), **5432** (PostgreSQL) y **5050** (pgAdmin) libres. Todos se pueden cambiar en `.env`.
- Opcional, para sincronizar juegos: una aplicación de **Twitch Developers** (ver [Credenciales de IGDB](#4-credenciales-de-igdb-opcional)).

---

## Instalación

### 1. Clonar el repositorio

```bash
git clone https://github.com/enrique-esteban/spdb-api.git
cd spdb-api
```

### 2. Instalar las dependencias de PHP

La carpeta `vendor/` no está en el repositorio y Sail vive dentro de ella, así que la primera instalación se hace con un contenedor temporal de Composer:

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php85-composer:latest \
    composer install --ignore-platform-reqs
```

> Si usas **fish** como shell, sustituye `$(...)` por `(...)`.

A partir de aquí, todos los comandos se lanzan con `vendor/bin/sail`. Para escribir menos puedes crear un alias:

```bash
alias sail='sh $([ -f sail ] && echo sail || echo vendor/bin/sail)'
```

### 3. Crear el fichero de entorno

```bash
cp .env.example .env
```

Los valores por defecto ya funcionan con Sail. Los más relevantes:

| Variable | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| `APP_PORT` | `8000` | Puerto de la aplicación en tu máquina |
| `APP_URL` | `http://localhost:8000` | URL base (debe coincidir con `APP_PORT`) |
| `DB_HOST` | `pgsql` | Nombre del servicio de PostgreSQL en Docker (no lo cambies) |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `spdb` / `sail` / `password` | Credenciales de la base de datos |
| `FORWARD_PGADMIN_PORT` | `5050` | Puerto de pgAdmin |
| `SANCTUM_STATEFUL_DOMAINS` | *(localhost, localhost:3000, 127.0.0.1…)* | Dominios del frontend que reciben sesión con cookie |
| `TRUSTED_PROXIES` | `172.16.0.0/12` | IPs o rangos de los proxies de confianza (el de Nuxt), para limitar peticiones por la IP real del visitante |
| `ADMIN_EMAIL` | `admin@example.com` | Email del usuario administrador creado por el seeder |
| `ADMIN_PASSWORD` | *(vacío → `password`)* | Contraseña del usuario administrador creado por el seeder |
| `TWITCH_CLIENT_ID` / `TWITCH_CLIENT_SECRET` | *(vacío)* | Credenciales de IGDB |

> ⚠️ Las credenciales de la base de datos se fijan **la primera vez** que se crea el volumen de PostgreSQL. Si las cambias después, tendrás que borrar el volumen (`vendor/bin/sail down -v`) y volver a migrar.

### 4. Credenciales de IGDB (opcional)

Solo hacen falta para los comandos de sincronización y para el endpoint de búsqueda en IGDB (`/api/games/search`).

1. Entra en [dev.twitch.tv/console](https://dev.twitch.tv/console) con una cuenta de Twitch (necesita la verificación en dos pasos activada).
2. **Register Your Application** → nombre cualquiera, *OAuth Redirect URL* `http://localhost`, categoría *Application Integration*, tipo de cliente *Confidential*.
3. Copia el **Client ID** y genera un **Client Secret**.
4. Añádelos a `.env`:

```dotenv
TWITCH_CLIENT_ID=tu_client_id
TWITCH_CLIENT_SECRET=tu_client_secret
```

### 5. Arrancar los contenedores

```bash
vendor/bin/sail up -d
```

La primera vez se construye la imagen de PHP 8.5 y tarda unos minutos. Se levantan tres servicios:

- `laravel.test` — la aplicación.
- `pgsql` — PostgreSQL 18 (crea también la base de datos `testing` para los tests).
- `pgadmin` — pgAdmin 4, accesible en <http://localhost:5050> con el servidor «SPDB (Sail)» ya configurado.

Comprueba que todo está en marcha con `vendor/bin/sail ps`.

### 6. Generar la clave y preparar la base de datos

```bash
vendor/bin/sail artisan key:generate
vendor/bin/sail artisan migrate --seed
```

El seeder crea:

- Un **usuario administrador** (con acceso a `/admin`) con el email `ADMIN_EMAIL` (por defecto `admin@example.com`) y la contraseña `ADMIN_PASSWORD` (por defecto `password`).
- Un usuario de prueba `test@example.com` / `password` (sin acceso al panel).

### 7. Compilar los assets del panel

```bash
vendor/bin/sail npm install
vendor/bin/sail npm run build
```

### 8. Cargar el catálogo desde IGDB (opcional)

Requiere las credenciales del paso 4. Primero los datos de referencia y después los juegos:

```bash
vendor/bin/sail artisan igdb:sync-reference
vendor/bin/sail artisan igdb:sync-games
```

`igdb:sync-games` descarga **todo** el catálogo de IGDB y puede tardar bastante. Opciones útiles:

| Comando | Qué hace |
| --- | --- |
| `igdb:sync-reference genres platforms` | Sincroniza solo los endpoints indicados |
| `igdb:sync-games --resume` | Continúa una sincronización interrumpida |
| `igdb:sync-games --changed` | Solo los juegos modificados desde la última sincronización completa |
| `igdb:sync-games --since=2026-11-01` | Solo los juegos modificados en IGDB desde esa fecha |
| `igdb:sync-games --catalog` | Refresca únicamente los juegos que ya están en el catálogo |

Con juegos ya cargados, puedes generar valoraciones de prueba (40 jugadores ficticios, `jugadorN@example.com` / `password`):

```bash
vendor/bin/sail artisan db:seed --class=ReviewSeeder
```

### 9. ¡Listo!

- Panel de administración: <http://localhost:8000/admin> (la raíz `/` redirige aquí).
- API: <http://localhost:8000/api/games>

---

## Uso diario

```bash
vendor/bin/sail up -d          # arrancar
vendor/bin/sail stop           # parar (conserva los datos)
vendor/bin/sail down -v        # parar y BORRAR los volúmenes (base de datos incluida)
vendor/bin/sail artisan ...    # cualquier comando Artisan
vendor/bin/sail npm run dev    # Vite en modo desarrollo
vendor/bin/sail shell          # terminal dentro del contenedor
```

### Tests

Los tests usan la base de datos `testing` de PostgreSQL, que se crea automáticamente al levantar el contenedor.

```bash
vendor/bin/sail artisan test --compact
vendor/bin/sail artisan test --compact --filter=NombreDelTest
```

### Estilo de código

```bash
vendor/bin/sail bin pint
```

---

## Autenticación

La API usa **Laravel Sanctum en modo SPA**: el usuario inicia sesión y Laravel le da una **cookie de sesión** (`HttpOnly`) protegida con un **token CSRF**. No hay tokens que guardar en el navegador.

Solo reciben sesión las peticiones que llegan desde un dominio de `SANCTUM_STATEFUL_DOMAINS` (Sanctum lo comprueba con las cabeceras `Referer` u `Origin`). Por defecto incluye `localhost:3000`, donde corre el frontend Nuxt. Las peticiones de otros orígenes no tienen sesión: `/register` y `/login` responden `400` y las rutas protegidas, `401`.

El frontend Nuxt hace de proxy de `/api/*` hacia Laravel, así que para el navegador todo es el mismo origen y **no hace falta CORS**. Por eso la ruta de la cookie CSRF está bajo `/api` (`config/sanctum.php` → `prefix`).

### Flujo desde el frontend

1. `GET /api/sanctum/csrf-cookie` → Laravel devuelve la cookie `XSRF-TOKEN`.
2. En cada petición `POST`, `PUT` o `DELETE`, envía el valor de esa cookie (decodificado con `decodeURIComponent`) en la cabecera `X-XSRF-TOKEN`, junto con las cookies (`credentials: 'include'`).
3. `POST /api/login` con `email`, `password` y, opcionalmente, `remember` → devuelve el usuario y deja la sesión abierta.
4. A partir de ahí, las rutas protegidas funcionan con la cookie. `GET /api/user` devuelve el usuario actual (`401` si no hay sesión).
5. `POST /api/logout` cierra la sesión y renueva el token CSRF.

Si el frontend hace peticiones desde el servidor (SSR), debe reenviar la cabecera `Cookie` del navegador y un `Referer` del frontend, o Laravel las tratará como anónimas.

### Límites de peticiones

| Límite | Valor | Clave |
| --- | --- | --- |
| API en general | 120 peticiones/minuto | usuario o IP |
| `GET /games/search` (consulta IGDB) | 20 peticiones/minuto | usuario o IP |
| `POST /login` | 5 intentos/minuto | email + IP |
| `POST /register` | 10 registros/hora | IP |

Al superar un límite la API responde `429 Too Many Requests`. Como las peticiones llegan a través del proxy de Nuxt, para que la IP sea la del visitante y no la del contenedor de Nuxt, el proxy debe enviar `X-Forwarded-For` y su IP debe estar en `TRUSTED_PROXIES`.

## Endpoints de la API

Todas las rutas llevan el prefijo `/api`.

| Método | Ruta | Auth | Descripción |
| --- | --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | — | Inicializa la cookie CSRF |
| POST | `/register` | — | Crea una cuenta (`name`, `email`, `password`, `password_confirmation`) e inicia sesión |
| POST | `/login` | — | Inicia sesión (`email`, `password`, `remember`) |
| POST | `/logout` | Sesión | Cierra la sesión |
| GET | `/user` | Sesión | Usuario autenticado |
| GET | `/games` | — | Listado paginado de juegos |
| GET | `/games/{slug}` | — | Ficha de un juego |
| GET | `/games/search?q=...` | — | Búsqueda directa en IGDB |
| GET | `/games/{slug}/reviews` | — | Reseñas de un juego |
| GET | `/games/{slug}/review` | Sesión | Reseña del usuario autenticado |
| PUT | `/games/{slug}/review` | Sesión | Crear o actualizar la reseña propia |
| DELETE | `/games/{slug}/review` | Sesión | Borrar la reseña propia |
| GET | `/{taxonomia}` | — | Listado de una taxonomía |
| GET | `/{taxonomia}/{slug}` | — | Detalle de un elemento de la taxonomía |

Taxonomías disponibles: `platforms`, `genres`, `franchises`, `themes`, `game-modes`.

Parámetros de `GET /games`:

| Parámetro | Ejemplo | Descripción |
| --- | --- | --- |
| `q` | `zelda` | Texto a buscar (2–100 caracteres) |
| `platform`, `genre`, `franchise`, `theme`, `mode` | `nintendo-switch` | Filtrar por el slug de la taxonomía |
| `year_from`, `year_to` | `2017` | Rango de años de lanzamiento |
| `type` | `0` | Tipo de juego (código de IGDB: `0` juego principal, `1` DLC, `2` expansión, `8` remake, `9` remaster…) |
| `min_votes` | `50` | Mínimo de votos en IGDB |
| `sort` | `-rating` | `rating`, `release`, `name` o `votes`; con `-` delante, orden descendente |
| `per_page` | `24` | Resultados por página (1–48) |

---

## Subir el proyecto a GitHub

Estos pasos explican cómo publicar este código en un repositorio de GitHub (por ejemplo, la primera vez o si lo subes a un repositorio nuevo).

### 1. Configurar tu identidad en Git (solo una vez por máquina)

```bash
git config --global user.name "Tu Nombre"
git config --global user.email "tu@email.com"
```

### 2. Autenticarte en GitHub

La forma más sencilla es la CLI de GitHub:

```bash
gh auth login
```

Elige *GitHub.com* → *HTTPS* → *Login with a web browser* y sigue las instrucciones. Esto configura también las credenciales de Git.

Como alternativa, puedes [crear una clave SSH y añadirla a tu cuenta](https://docs.github.com/es/authentication/connecting-to-github-with-ssh) y usar la URL `git@github.com:usuario/repo.git`.

### 3. Crear el repositorio en GitHub

En <https://github.com/new> crea un repositorio **vacío** (sin README, `.gitignore` ni licencia, para evitar conflictos en el primer push). O desde la terminal:

```bash
gh repo create usuario/spdb-api --private --source=. --remote=origin
```

### 4. Inicializar Git y hacer el primer commit

Desde la raíz del proyecto:

```bash
git init -b main
git add -A
git status          # revisa la lista antes de confirmar
git commit -m "Initial commit"
```

Antes de confirmar, comprueba en `git status` que **no** aparecen:

- `.env` (contiene la `APP_KEY`, contraseñas y credenciales de Twitch).
- `vendor/` ni `node_modules/`.
- `.claude/settings.local.json`.

Todos están en `.gitignore`; si alguno aparece, quítalo con `git rm --cached <ruta>` y añádelo a `.gitignore`.

### 5. Conectar con GitHub y subir

```bash
git remote add origin https://github.com/usuario/spdb-api.git
git push -u origin main
```

Si el repositorio de GitHub no estaba vacío (por ejemplo, lo creaste con un README), integra primero su contenido:

```bash
git pull --rebase origin main
git push -u origin main
```

### 6. Subir cambios posteriores

```bash
git add -A
git commit -m "Descripción del cambio"
git push
```

---

## Solución de problemas

| Problema | Solución |
| --- | --- |
| `vendor/bin/sail: No such file or directory` | Falta el paso 2 (instalar dependencias con el contenedor de Composer). |
| `Bind for 0.0.0.0:8000 failed: port is already allocated` | Cambia `APP_PORT` (y `APP_URL`) en `.env`, o `FORWARD_DB_PORT` / `FORWARD_PGADMIN_PORT` si choca otro puerto. |
| `SQLSTATE[08006] ... password authentication failed` | Cambiaste las credenciales de la BD tras crear el volumen: `vendor/bin/sail down -v` y vuelve a ejecutar `up -d` y `migrate --seed`. |
| `Unable to locate file in Vite manifest` | Ejecuta `vendor/bin/sail npm run build` (o `npm run dev`). |
| `419` (CSRF token mismatch) en `POST`/`PUT`/`DELETE` | Llama antes a `/api/sanctum/csrf-cookie` y envía la cookie `XSRF-TOKEN` en la cabecera `X-XSRF-TOKEN`. |
| `401` en rutas protegidas aun habiendo iniciado sesión | La petición no llega desde un dominio de `SANCTUM_STATEFUL_DOMAINS` (revisa `Referer`/`Origin`) o no lleva las cookies. |
| `403 Forbidden` al entrar en `/admin` | El usuario no es administrador. Solo los usuarios con `is_admin = true` pueden acceder. |
| Errores 401 al sincronizar con IGDB | Revisa `TWITCH_CLIENT_ID` y `TWITCH_CLIENT_SECRET` y ejecuta `vendor/bin/sail artisan config:clear`. |
| Permisos en `storage/` o `bootstrap/cache/` | `vendor/bin/sail shell` y dentro `chmod -R ug+rw storage bootstrap/cache`. |

## Licencia

MIT.
