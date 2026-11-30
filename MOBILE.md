# CIS · API móvil

API REST del sistema CIS construida sobre el mismo Laravel/Livewire del panel web.
La app Flutter vive en el repositorio hermano `../cis-mobile`.

## Requisitos

- PHP 8.2+ y MySQL (la base que ya usa la web).
- Extensiones PHP habituales de Laravel.
- Laravel 12 (ya instalado en este repositorio).

## Puesta en marcha

```bash
# En la raíz de este repositorio (cis)
php artisan migrate --force       # crea la tabla api_tokens
php artisan storage:link          # sirve fotos, PDFs y mapas

# Opción 1: servidor accesible desde emulador/teléfono
php artisan serve --host=0.0.0.0 --port=8000

# Opción 2: atajo de Composer
composer serve-mobile
```

La API queda disponible en `http://<IP-del-servidor>:8000/api/v1`.

> `0.0.0.0` permite conectarse desde el emulador o desde un teléfono en la misma red.

### URL según el dispositivo

| Dónde corre la app | URL de la API |
| --- | --- |
| Emulador Android | `http://10.0.2.2:8000/api/v1` |
| Simulador iOS | `http://127.0.0.1:8000/api/v1` |
| Teléfono físico (misma red) | `http://<IP-de-tu-PC>:8000/api/v1` |
| Teléfono físico por USB | `adb reverse tcp:8000 tcp:8000` y `http://127.0.0.1:8000/api/v1` |

`127.0.0.1` dentro de un emulador Android apunta al emulador, no a la
computadora. La app incluye un diálogo de servidor con presets y un botón para
probar la conexión antes de guardar.

## Autenticación

Se usan tokens Bearer propios (sin Sanctum ni paquetes adicionales).

1. `POST /api/v1/auth/login` con `identifier` (correo o nombre) y `password`.
2. La respuesta incluye `token`.
3. Enviar en cada petición:

```http
Authorization: Bearer <token>
Accept: application/json
```

Los tokens se guardan hasheados (SHA-256) en `api_tokens` y se pueden revocar con
`POST /api/v1/auth/logout`.

### Flujo de correo pendiente

Si un usuario inicia sesión con su nombre y aún no tiene correo, la API devuelve
`requires_email_update: true` y un token limitado. La app muestra la pantalla
para registrar el correo y luego recibe un token normal.

### Personificación

Un administrador puede llamar `POST /api/v1/admin/users/{id}/impersonate`.
La respuesta trae un token del usuario objetivo. La app conserva el token del
administrador en memoria para poder volver con el banner «Volver».

## Formato de respuestas

```json
{
  "message": "Mensaje opcional",
  "data": { }
}
```

Listados paginados:

```json
{
  "data": {
    "items": [],
    "meta": {
      "current_page": 1,
      "last_page": 3,
      "per_page": 15,
      "total": 42
    }
  }
}
```

Errores de validación: HTTP 422 con `message` y `errors` por campo.
No autorizado: HTTP 401. Sin permisos: HTTP 403.

## Endpoints

### Públicos

| Método | Ruta | Descripción |
| --- | --- | --- |
| GET | `/public/meta` | Comunidades, instituciones y niveles académicos |
| POST | `/auth/login` | Iniciar sesión |
| POST | `/auth/forgot-password` | Enviar enlace de recuperación |
| POST | `/auth/reset-password` | Restablecer con token del correo |

El auto-registro está deshabilitado: no existe `/auth/register` ni pantalla pública
de registro. Las cuentas y becados los crea un administrador desde el panel.
| PUT | `/auth/email` | Completar correo (token limitado) |

### Autenticados

| Método | Ruta | Descripción |
| --- | --- | --- |
| GET | `/auth/me` | Usuario actual y habilidades del token |
| POST | `/auth/logout` | Revocar token actual |
| GET | `/profile` | Perfil actual |
| PUT | `/profile` | Cambiar nombre y/o contraseña |
| GET | `/meta/bootstrap` | Catálogos completos (solo admin) |
| GET | `/scholar/meta` | Catálogos del becado |

### Becado

| Método | Ruta | Descripción |
| --- | --- | --- |
| GET | `/scholar/project` | Proyecto, comunidades y beca del usuario |
| POST | `/scholar/project` | Crear/actualizar proyecto (multipart) |
| GET | `/scholar/reports` | 12 meses con estado (`sent`, `pending`, `overdue`, `future`, `not_required`) |
| GET | `/scholar/reports/{id}` | Detalle del reporte |
| POST | `/scholar/reports` | Enviar reporte (multipart) |
| POST | `/scholar/reports/{id}` | Editar reporte editable (multipart) |
| GET | `/scholar/grade-reports` | Papeletas del becado con notas y promedio |
| POST | `/scholar/grade-reports` | Subir papeleta (multipart: `start_month`, `end_month`, `year`, `grades`, `photo`) |
| POST | `/scholar/grade-reports/{id}` | Editar papeleta habilitada por el admin (multipart; `photo` opcional) |
| DELETE | `/scholar/grade-reports/{id}` | Eliminar papeleta propia habilitada |

### Administración

| Método | Ruta | Descripción |
| --- | --- | --- |
| GET | `/admin/dashboard` | Estadísticas y proyectos del mes |
| GET/POST | `/admin/users` | Listar/crear usuarios |
| PUT/DELETE | `/admin/users/{id}` | Editar/eliminar usuario |
| POST | `/admin/users/{id}/impersonate` | Personificar |
| PUT | `/admin/password` | Cambiar contraseña propia |
| GET/POST | `/admin/communities` | Listar/crear comunidades |
| PUT/DELETE | `/admin/communities/{id}` | Editar/eliminar comunidad |
| GET/POST | `/admin/scholarships` | Listar/crear becados |
| GET/POST/DELETE | `/admin/scholarships/{id}` | Ver/editar/eliminar becado |
| DELETE | `/admin/scholarships/bulk` | Eliminar becados en lote (`ids`) |
| GET/POST | `/admin/projects` | Listar/crear proyectos |
| GET/POST/DELETE | `/admin/projects/{id}` | Ver/editar/eliminar proyecto |
| POST | `/admin/projects/{id}/accept` | Aceptar proyecto |
| POST | `/admin/projects/{id}/scholars` | Asignar becados (`scholarship_ids`) |
| POST | `/admin/projects/{id}/non-required-months` | Meses sin reporte obligatorio (`months`) |
| GET | `/admin/projects/{id}/reports` | Reportes del proyecto |
| GET | `/admin/grade-reports` | Resumen y papeletas de becados (`search`, `study_level`, paginación) |
| POST | `/admin/grade-reports` | Crear papeleta para un becado (`scholarship_id` + datos) |
| POST | `/admin/grade-reports/{id}` | Editar cualquier papeleta (aunque esté bloqueada) |
| POST | `/admin/grade-reports/{id}/editable` | Habilitar/bloquear edición para el becado (`editable`) |
| GET | `/admin/reports/{id}` | Detalle de reporte |
| POST | `/admin/reports/{id}/editable` | Activar/desactivar edición |
| DELETE | `/admin/reports/{id}` | Eliminar reporte |
| GET | `/admin/settings` | Estado del sistema |

## Meses sin reporte obligatorio

Los proyectos incluyen `non_required_months` (array de claves en español:
`enero`, `febrero`, …, `diciembre`). El administrador los actualiza con
`POST /admin/projects/{id}/non-required-months` enviando `months`.
En `/scholar/reports` esos meses devuelven `status: "not_required"` y
`can_create: false`, y no cuentan como atrasados ni como pendientes.

## Notas de becados

La unidad es una **papeleta** (`grade_reports`): una sola foto para un rango de
meses (`start_month`, `end_month`, `year`) y una lista de notas
(`grade_notes`) con materia y calificación de 0 a 10. Las imágenes se guardan
en `storage/app/public/grades/{scholarship_id}`.

Para subir una papeleta se envía `start_month`, `end_month`, `year`, `photo`
y `grades` (JSON con `[{ "subject": "...", "grade": 8.5 }]`, también se aceptan
campos indexados `grades[0][subject]`). El endpoint de administración devuelve
un resumen global (`total_reports`, `total_notes`, `average`,
`scholars_with_reports`, `total_scholars`) y papeletas paginadas con los datos
del becado para agruparlas por `study_level`.

Cada papeleta inicia **bloqueada** (`is_editable: false`) para el becado. El
administrador puede editar cualquier papeleta directamente con
`POST /admin/grade-reports/{id}` (aunque esté bloqueada). Solo cuando el
administrador habilita la edición con
`POST /admin/grade-reports/{id}/editable` (`{"editable": true}`) el becado puede
editarla o eliminarla. El administrador también puede crear papeletas para
cualquier becado con `POST /admin/grade-reports` indicando `scholarship_id`.

## Descripciones y obstáculos

Los campos `description` y `obstacles` de los reportes son **HTML**, igual que
en el editor web (Flux/TipTap). La app móvil usa un editor enriquecido y envía
HTML compatible (`<p>`, `<strong>`, `<em>`, `<u>`, `<h1>`, `<ul>`, `<ol>`,
`<li>`, `<blockquote>`, `<a>`, alineación, etc.). El backend los guarda y el
panel web los muestra con el purificador existente.

## Modo sin conexión (app)

Los borradores son **locales del dispositivo** y no se sincronizan con el
servidor hasta que el becado pulsa **Enviar**. Se guardan en la carpeta privada
de la app junto con una copia de las fotos, por lo que no se pierden si se
cierra la aplicación. La API no necesita cambios: al enviar, la app construye
el mismo `multipart/form-data` con `description`, `obstacles`, `assists[]` e
`images[]` que usa el formulario web.

## Archivos

Las rutas que reciben archivos usan `multipart/form-data`:

- Proyectos: `document` (PDF), `map` (imagen), `schedule` (PDF).
- Becados: `photo` (imagen).
- Reportes: `images[]` al crear y `new_images[]` al editar.
- Arreglos: `specific_objectives[]`, `assists[]`, `removed_image_ids[]`.

Las URLs devueltas por la API son absolutas (`.../storage/...`).

## Estructura relevante

```
app/Http/Controllers/Api/     Controladores REST
app/Http/Middleware/          api.auth, api.role, api.scholar
app/Models/ApiToken.php       Tokens propios
app/Support/ApiPresenter.php  Serialización de modelos
routes/api.php                Rutas /api/v1
```

## Pruebas rápidas

```bash
curl -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"identifier":"correo@ejemplo.com","password":"tu-clave"}'
```

```bash
curl http://127.0.0.1:8000/api/v1/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```
