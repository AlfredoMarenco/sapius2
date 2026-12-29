# AGENTS.md — Mapa de Arquitectura de Sapius 2

Guía compacta de referencia para agentes y subagentes. Leer aquí primero antes de recorrer el repositorio.

## 1. Stack y Entornos
- **Stack**: Laravel 13, PHP 8.3, Inertia.js v3, React 19, TypeScript, Tailwind CSS v4, MySQL 8.0.46 (`wwsapi_sapius`).
- **Producción**: `sapius-vps` (`https://sapius.com.mx`), ruta `/home/wwsapi/v2.sapius.com.mx` (`ea-php83`).
- **Staging**: `https://test.sapius.com.mx`, ruta `/home/wwsapi/sapius2`.
- **Automatización / IA local**: `n8n` en Docker (`n8n.sapius.com.mx`) y bot de soporte alumno en Docker `sapius-ollama` (`127.0.0.1:11434`, modelo `sapius-soporte:v1`).

## 2. Reglas Inviolables
- **BD en producción viva**: toda migración nueva debe ser **aditiva y retrocompatible**. Prohibido `migrate:fresh`, `migrate:reset`, `drop` o renombrar/eliminar columnas activas.
- **Layouts Inertia (`resources/js/app.tsx`)**: `AppLayout`, `AuthLayout` y `SettingsLayout` se inyectan automáticamente (`Welcome` y `Public/*` tienen `layout = null` y usan `LandingLayout`). **Nunca** envuelvas una página interna con `<AppLayout>`; usa `Page.layout = { breadcrumbs: [...] }`.
- **Wayfinder autogenerado**: `resources/js/actions/` y `resources/js/routes/` se generan automáticamente; no editarlos a mano.
- **Symlinks críticos en producción**: `v2.sapius.com.mx/storage/app/*` y `public/updates/detector` son enlaces simbólicos compartidos; nunca borrarlos ni reemplazarlos.
- **Paridad Tri-Plataforma del Panel de Alumno**: Todo cambio o corrección en rutas/vistas de alumno (`routes/user.php`, `resources/js/pages/User/*`) debe evaluarse y sincronizarse a la par en el puente API (`ElectronPanelController` / `MobileAppController` / `AuthController`) y en los clientes nativos `F:\laragon\www\sapiusmacdetecter` (Electron/JSX) y `F:\laragon\www\sapiusmobile` (Expo/RN/TSX), manteniendo contratos JSON aditivos y retrocompatibles.
- **Verificaciones obligatorias antes de cerrar cambios de código**:
  1. `php vendor/bin/pint --test` (o `composer lint:check`)
  2. `npm run types:check` (`tsc --noEmit`)
  3. Confirmar compatibilidad con el esquema MySQL existente.

## 3. Mapa de Rutas y Middlewares
Configurado en `bootstrap/app.php`. Aliases registrados: `api_token_auth`, `auth.media`, `invoicing.enabled`, `role`, `restrict.mobile`.

| Archivo | Prefijo / Alcance | Middlewares clave |
|---|---|---|
| `routes/web.php` | Landings públicas (`/`, `/cursos`, `/productos`, `/egel-plus-*`, `/exani-*`, `/guias-*`, `/simuladores-*`), `/checkout/{curso_id?}`, streaming público solo imágenes (`/media/stream/*`, `/cursos/image/*`), redirect `/dashboard` por rol | `web`, `auth`/`role:alumno`/`CheckStrikes` en checkout |
| `routes/user.php` | Panel `/alumno/*`: cursos, lecciones, exámenes, PDFs interactivos, Zoom, tareas, envíos, licencias/dispositivos, soporte bot/tickets, facturación SAT (`/facturacion`) | `auth`, `verified`, `role:alumno`, `CheckStrikes`, `auth.media`, `restrict.mobile`, `invoicing.enabled` |
| `routes/admin.php` | Panel `/admin/*`: usuarios, cursos, builder, cohortes, envíos, descuentos, certificados, PDFs interactivos, landing/mini-test, reportes, Zoom, updater Electron, QA bot, facturación SAT | `auth`, `verified`, `role:admin` |
| `routes/instructor.php` | Panel `/instructor/*`: cursos asignados, builder (autorizado vía `CoursePolicy`), PDFs interactivos, Zoom y soporte | `auth`, `verified`, `role:instructor` (admin tiene bypass en `CheckRole`), `restrict.mobile` |
| `routes/api.php` | Webhooks (`openpay`, `shipping/{provider}`), `/api/login`, `/api/electron/*`, `/api/mobile/*`, `/api/sort/*` (admin web), `/api/electron/qa-report` | `api_token_auth` para Electron/Mobile; `web+auth+role:admin` para `sort/*` |
| `routes/settings.php` | Perfil, seguridad/2FA, apariencia y perfil fiscal | `auth` |

## 4. Trampas Críticas del Esquema Legacy y Modelos Duales (`app/Models/`)
- **11 modelos modernos con `App\Concerns\MapsLegacyAttributes`**: traducen atributos en inglés ↔ columnas MySQL en español y convierten `activo` (`'si'`/`'no'`) a booleano:
  `User`, `Course`, `Module`, `Lesson`, `Media`, `Quiz`, `Question`, `Answer`, `ScheduledCourse`, `Enrollment`, `Exam`.
  - Ejemplo `User`: `name`/`first_name` ↔ `nombre`, `last_name` ↔ `apellido`, `phone` ↔ `telefono`, `photo` ↔ `foto`, `is_active` ↔ `activo`.
- **Tabla compartida `lecciones`**:
  - `Module` aplica global scope `leccion_id = 0` o `NULL`.
  - `Lesson` aplica global scope `leccion_id > 0`.
  - Usar `withoutGlobalScopes()` solo si necesitas cruzar ambos tipos deliberadamente.
- **Matrículas activas (`inscripciones`)**: el estado aprobado es `aceptado = 'si'`.
- **Modelos espejo legacy**: `app/Models/Cursos/*`, `app/Models/Evaluacion/*`, `app/Models/Registro/*` y `app/Models/Landing/*` apuntan a las **mismas tablas MySQL** que los modelos modernos y siguen activos en `ElectronPanelController` y flujos heredados.
- **Roles y permisos**: se manejan mediante `App\Concerns\HasShinobiRoles` (`roles`, `permissions`, `special = 'all-access'|'no-access'`), no con Spatie Permission.
- **PHP 8 Attributes en modelos**: varios modelos usan `#[Fillable(...)]` y `#[Hidden(...)]`; en ellos cualquier docblock de clase debe ir **encima** del primer atributo.

## 5. Mapa de Servicios por Dominio (`app/Services/`)
| Dominio | Servicios principales |
|---|---|
| Licencias, MAC y Seguridad | `DeviceLicenseService`, `StrikeService`, `EnrollmentAccessService` |
| Pagos y Matrículas | `OpenPayInstallmentService`, `EnrollmentFulfillmentService` |
| Envíos y Material Didáctico | `MaterialDeliveryProvisionService`, `Shipping/ShippingManagerService`, `Shipping/SkydropxProvider`, `Shipping/SoloEnviosProvider`, `Shipping/ShippingOriginService` |
| Facturación SAT (CFDI 4.0) | `Invoicing/SatInvoicingManager`, `Invoicing/FacturapiService`, `Invoicing/BillablePurchasesService`, `Invoicing/ConstanciaFiscalParserService` |
| Exámenes y Certificados | `ExamCriteriaService`, `CertificatePdfService` |
| Bot de Soporte Alumnos | `SupportBot/SupportBotOrchestrator`, `AcademicGuardrail`, `StudentSupportContextBuilder`, `SupportKnowledgeBaseService`, `DefaultSupportKnowledgeBase` (Ollama local `sapius-soporte:v1` + fallback `local_kb`; Gemini opcional) |
| Sitio Público / Catálogo / Otros | `PublicCatalogService`, `PublicFaqService`, `PublicSiteSettingsService`, `MiniTestConfigService`, `CourseCategoryService`, `ZoomService`, `UserPermanentDeletionService` |

## 6. Controladores y Clases Clave de Alto Tamaño
- **Electron API**: `app/Http/Controllers/Api/ElectronPanelController.php` (dashboard, lecciones, exámenes, PDFs interactivos, streaming, perfil, notificaciones, opiniones, calendario, calificaciones).
- **Aprendizaje Web y Streaming**: `app/Http/Controllers/User/CourseLearningController.php`.
- **Constructor de Cursos**: `app/Http/Controllers/Admin/CourseBuilderController.php` (y `resources/js/pages/Admin/Courses/Builder.tsx`).
- **Motor de Exámenes Web**: `app/Http/Controllers/User/ExamController.php` (y `resources/js/pages/User/Exams/Take.tsx`).
- **Checkout / OpenPay**: `app/Http/Controllers/User/CheckoutController.php`.
- **Envíos / Logística**: `app/Http/Controllers/Admin/MaterialDeliveryController.php` (y `resources/js/pages/Admin/MaterialDelivery/Index.tsx`).
- **Usuarios y Dispositivos**: `app/Http/Controllers/Admin/UserController.php` + `app/Services/DeviceLicenseService.php`.
- **Landing Pública**: `app/Http/Controllers/Public/LandingController.php`.

## 7. Mapa Frontend (`resources/js/`)
- `pages/Public/*` y `pages/Welcome.tsx`: sitio comercial (usa `LandingLayout` y tokens de `.agents/skills/sapius-brand-design-system/SKILL.md`).
- `pages/Admin/*`, `pages/User/*`, `pages/Instructor/*`, `pages/settings/*`, `pages/auth/*`: paneles internos (tokens de `resources/css/app.css` y componentes Radix en `components/ui/`).
- `hooks/useAntiCheat.tsx`: motor antifraude Web/Electron (atajos, foco, strikes, política de dispositivos táctiles/móviles).
- `lib/strike-details.ts`, `lib/utils.ts`: utilidades compartidas.

## 8. Estándar de Documentación Ligera
Ver `.agents/rules/subagents-guidance.md` para la regla permanente: docblocks compactos en modelos/contratos y comentarios breves solo para explicar el **por qué** de reglas no obvias o candados de seguridad.
