# ADR-0002: Multiempresa con base compartida, `tenant_id` y RLS

- **Estado:** aceptada (paso 3 del plano técnico)
- **Fecha:** 2026-12-04

## Contexto

AgroCo va a atender a empresas (molinos, distribuidores, cooperativas). Cada una necesita ver solo a sus productores y sus datos. Hoy hay una sola base de datos y un solo despliegue, y el equipo es pequeño.

## Decisión

Usar una base de datos compartida. Cada registro de negocio lleva la columna `tenant_id` y queda aislado por **dos barreras independientes**:

1. **Aplicación.** El *trait* `App\Tenancy\BelongsToTenant` agrega un *scope* global que filtra por la empresa activa (`TenantContext`). El middleware `tenant` fija esa empresa en cada petición autenticada, a partir de las membresías del usuario. Si el usuario pertenece a varias empresas, la cabecera `X-Tenant` (con el uuid de la empresa) elige cuál.
2. **Base de datos.** Seguridad a nivel de fila (RLS) de PostgreSQL. La política `tenant_isolation` solo deja ver y escribir filas cuya `tenant_id` coincide con `app.tenant_id`. Si la sesión no fijó empresa, no se ve ninguna fila: falla cerrado.

Invariantes que garantiza la base de datos, no solo el código:

- Un hijo siempre está en la misma empresa que su padre. Lo exigen claves foráneas compuestas, `(lot_id, tenant_id) → lots(id, tenant_id)`, y lo mismo para análisis → plan y lote → informe.
- `tenant_id` es obligatorio (`NOT NULL`) y un registro nunca cambia de empresa (lo impide el *trait*).

Cada registro también tiene un **`uuid` público**: UUIDv7 en los registros nuevos y UUIDv4 en los migrados. El `id` bigint sigue siendo la clave interna.

### Tablas

| Aisladas por empresa (RLS) | Globales |
|---|---|
| `lots`, `soil_analyses`, `fertilizer_plans`, `soil_reports`, `chat_messages` | `users` (la identidad es una sola), `tenants`, `memberships`, tokens, colas |

Los datos existentes y quien se registra solo en la app quedan en la empresa por defecto, **AgroCo directo** (`config/tenancy.php`).

### Accesos sin empresa activa, siempre explícitos

- **Operador de plataforma** (`/api/v1/admin/*`): usa el middleware `tenancy.bypass`, que corre siempre después de `admin`.
- **Descarga de PDF por enlace firmado:** la firma es la autorización. El plan se carga con `TenantContext::runWithoutTenancy()` solo después de validar la firma.
- **Consola y trabajos en cola:** usar `runAs($tenant, ...)` o `runWithoutTenancy(...)`.
- **Migraciones de datos:** con FORCE, RLS también limita al rol dueño de las tablas. Una migración que lea o escriba datos de negocio debe fijar `app.bypass_tenancy = 'on'` y restaurarlo al terminar. Ejemplo: `2026_12_04_000400_move_plan_pdfs_to_private_disk.php`.

## Requisito de operación

Los superusuarios y los roles con `BYPASSRLS` **ignoran RLS**. En producción:

- Las **migraciones** corren con el rol dueño del esquema.
- La **aplicación** se conecta con otro rol sin `SUPERUSER` ni `BYPASSRLS` y con permisos solo de lectura y escritura sobre las tablas:

  ```sql
  create role agroco_app login password '…' nosuperuser nobypassrls;
  grant usage on schema public to agroco_app;
  grant select, insert, update, delete on all tables in schema public to agroco_app;
  grant usage, select on all sequences in schema public to agroco_app;
  alter default privileges in schema public grant select, insert, update, delete on tables to agroco_app;
  alter default privileges in schema public grant usage, select on sequences to agroco_app;
  ```

El Docker local usa un superusuario por comodidad, así que ahí solo actúa la barrera de la aplicación. La prueba `TenantIsolationTest::row_level_security_isolates_tenants_even_without_application_filters` verifica RLS con un rol sin privilegios. El recorrido completo de la app también se validó con ese tipo de rol.

## Consecuencias

- Toda tabla de negocio nueva debe usar `BelongsToTenant`, tener `tenant_id` con clave foránea (compuesta si tiene padre) y tener su política RLS.
- Cada petición autenticada hace una consulta más (membresías) y fija dos variables de sesión.
- La API sigue aceptando `id` numéricos. El paso a `uuid` en las URL llega con el cliente generado desde OpenAPI. Mientras tanto, las respuestas ya incluyen `uuid`.
- Pendiente: roles y permisos por empresa, y administración por empresa (paso 4, autenticación).
