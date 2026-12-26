# Reglas de Trabajo con Subagentes en Sapius 2

## ⚠️ REGLA DE ORO: OPERACIÓN SEGURA EN PRODUCCIÓN (`wwsapi_sapius` / MySQL 8.0)
1. **Sapius v2 ya opera en producción (`https://sapius.com.mx`)** sobre `MySQL 8.0.46`. Toda migración nueva debe ser **estrictamente aditiva y retrocompatible** en vivo.
2. **Prohibido ejecutar comandos destructivos** (`migrate:fresh`, `migrate:reset`, `drop`, o renombrados/eliminaciones de columnas activas) sobre la base de datos de producción.
3. Todo modelo de Eloquent en `sapius2` debe respetar el esquema existente de tablas legacy (`cursos`, `cursos_programados`, `inscripciones`, `examenes`, `users`, etc.).

---

## 🤖 Catálogo de Subagentes y Asignación de Tareas

- **Análisis de Lógica Legacy y Consulta del Proyecto Original**:
  - Invocar `legacy-parity-analyst` para inspeccionar `../Sapius` (controladores, vistas Blade, lógica de negocio) y obtener las especificaciones de paridad sin tocar la BD.
- **Modificaciones de Backend Laravel 13**:
  - Invocar `laravel-backend-architect` para controladores, servicios, Fortify y lógica PHP.
- **Identidad de Marca, Landing Pages Públicas y Conversión UI/UX (Tailwind CSS v4 + Canva)**:
  - Invocar `public-ui-ux-architect` (apoyado en `.agents/skills/sapius-brand-design-system/SKILL.md` y `.agents/skills/tailwind-v4-landing-craft/SKILL.md`) para `LandingLayout`, `Welcome`, `pages/Public/*` y componentes comerciales.
- **Desarrollo de Vistas de Paneles Inertia / React 19 / Tailwind CSS v4**:
  - Invocar `react-inertia-frontend` para componentes internos, layouts de Alumno/Instructor/Admin, formularios y estilos.
- **Lógica de Simuladores, Exámenes, Reactivos y PDFs**:
  - Invocar `exam-eval-engine`.
- **Protección de Contenido, MAC, Strikes y App Desktop**:
  - Invocar `electron-security-sentinel`.
- **Pasarelas de Pago (Conekta, OpenPay, MercadoPago) y Cupones**:
  - Invocar `checkout-payments-specialist`.
- **Auditoría de Seguridad, Puertas Traseras y Vulnerabilidades OWASP**:
  - Invocar `app-security-auditor`.
- **Validación de Calidad, Tests Pest y Linters**:
  - Invocar `qa-lint-test-guardian`.
- **Despliegue, Sincronización y Mantenimiento en VPS (`sapius-vps`: `sapius.com.mx` y `test.sapius.com.mx`)**:
  - Invocar `devops-release-engineer`.

---

## 📝 Estándar de Documentación Ligera para Agentes
- Al iniciar trabajo en un dominio nuevo, consultar primero `AGENTS.md` en la raíz del proyecto para ubicar rutas, tablas legacy y servicios sin explorar todo el repositorio.
- **No comentar línea por línea** lo que el código y el tipado estricto (PHP 8.3 / TypeScript) ya expresan.
- Al crear archivos nuevos o tocar lógica crítica, incluir o mantener actualizado un docblock compacto (3–6 líneas) con propósito, tabla real o contrato, y comentarios breves únicamente para el **por qué** (reglas de negocio no obvias, compatibilidad legacy o candados de seguridad/antifraude).
- Actualizar `AGENTS.md` solo cuando se agregue o cambie un módulo, servicio o tabla de dominio principal.

---

## 🚦 Verificaciones Obligatorias Previas al Cierre de Tarea
Antes de dar por completada cualquier tarea que modifique código:
1. `npm run types:check` (o validación de `tsc --noEmit` sobre archivos modificados)
2. `php vendor/bin/pint --test` (o `composer lint:check`)
3. Verificar compatibilidad con la base de datos existente.
