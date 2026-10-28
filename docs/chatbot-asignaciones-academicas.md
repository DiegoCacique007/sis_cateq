# Integración de autorización por asignación académica

Fecha: 28 de octubre de 2026. Rama: `revision-permisos-chatbot`.

## Diagnóstico y alcance

Al iniciar había cambios sin confirmar en AccessibleAlumnos, AccessibleInscripciones,
CatequesisAccess, CatequesisAccessTest y la plantilla boleta_pdf, además de dos archivos
sin seguimiento. Se conservaron. No se editaron la plantilla ni esos archivos sin seguimiento.

La eliminación del filtro residencial y el tratamiento inicial de vínculos explícitos
ya estaban parcialmente implementados. Persistían selecciones por grupo que mezclaban
asignaciones, rechazo global de grupos con varias asignaciones y validación de niveles
basada en cualquier asignación del grupo. La captura de Secretaría no reutilizaba la
autoridad académica ni restringía completamente restauraciones y borrados por periodo.

## Reglas implementadas

- `AccessibleInscripciones::forAssignment(context, assignmentId)` combina el alcance
  autorizado con la asignación seleccionada, grupo, periodo y vínculo explícito.
- Un vínculo explícito inválido, eliminado, incompatible o ajeno nunca se sustituye
  por otra asignación del grupo.
- Un vínculo NULL solo se infiere si existe exactamente una asignación válida GLOBAL
  para el grupo y periodo. Se cuentan también las asignaciones fuera del alcance.
- La selección de una asignación autorizada está permitida aunque existan otras.
  Las inscripciones NULL ambiguas quedan fuera de las listas y su acceso individual
  sigue produciendo ambigüedad; una escritura sobre ellas sigue rechazándose.
- La comunidad de residencia no limita la pertenencia académica. No se modificó el
  controlador de reportes por residencia ni sus filtros explícitos.
- Las evaluaciones deben corresponder al nivel de la asignación efectiva, con periodo
  coincidente; los valores históricos NULL heredan el periodo de la inscripción.
- Se mantienen eliminaciones lógicas y comprobaciones de relaciones existentes.

## Escrituras

El catequista mantiene selección explícita de asignación. Se bloquea la inscripción
obtenida mediante forAssignment y se valida también la relación en canCaptureEvaluacion.
No puede cambiar, borrar o restaurar notas de otra asignación, aunque ambas sean suyas
y compartan grupo. La captura por lote conserva transacción y rechazo de duplicados.

Secretaría mantiene el formulario por grupo y unidad: no se introduce un selector nuevo.
Cada inscripción debe resolver su propia asignación explícita o única, con unidad y
rubro compatibles. Un destino inválido cancela el lote completo. Las restauraciones
usan la consulta autorizada con withTrashed; esto incluye notas eliminadas, pero no
elimina los filtros sobre inscripción, asignación, nivel, rubro y periodo. El borrado
individual también comprueba la capacidad y el ámbito académico.

## Chatbot y capacidades

StudentsAgent y EvaluationsAgent usan forAssignment al seleccionar una asignación.
AssignmentOptions mantiene las opciones autorizadas sin revalidación SQL por cada fila.
La autorización individual permanece en RuleEngine/AgentGate y en las consultas.

No se cambia la matriz: Secretaría administra; catequista captura dentro de su ámbito;
coordinadores y párroco conservan lectura. El chatbot sigue sin escrituras académicas.
Ollama, Qwen, prompts, configuración, rutas y diseño no se modificaron.

## Boletas

Se mantienen las reglas específicas de forBoletas, forBoleta y canViewBoleta.
RuleEngine llama directamente a canViewBoleta al validar la pareja inscripción/asignación,
sin convertir las excepciones de Boletas en permisos de captura académica.
No se editaron BoletaController ni boleta_pdf en este trabajo.

## Archivos editados en este trabajo

- app/Queries/AccessibleInscripciones.php
- app/Queries/AccessibleEvaluaciones.php
- app/Services/Authorization/CatequesisAccess.php
- app/Http/Controllers/Catequista/MiGrupoController.php
- app/Http/Controllers/Catequista/EvaluacionController.php
- app/Http/Controllers/Secretaria/EvaluacionController.php
- app/Http/Controllers/CoordComunidad/CoordComunidadController.php
- app/Http/Controllers/CoordGeneral/CoordGeneralController.php
- app/Http/Controllers/Parroco/ParrocoController.php
- app/Services/Chatbot/Agents/StudentsAgent.php
- app/Services/Chatbot/Agents/EvaluationsAgent.php
- app/Services/Chatbot/Agents/AssignmentOptions.php
- app/Services/Chatbot/Rules/RuleEngine.php
- tests/Feature/Authorization/CatequesisAccessTest.php
- tests/Feature/Authorization/CatequesisControllersTest.php
- tests/Feature/Authorization/RemainingReadControllersTest.php
- tests/Feature/Chatbot/AgentsTest.php
- tests/Feature/Chatbot/RuleEngineScopeTest.php

AccessibleAlumnos y boleta_pdf aparecen en git diff por cambios anteriores, no por
ediciones de esta tarea. Este documento es el único archivo nuevo de la tarea.

## Cobertura y límites

Se añadieron casos de referencias explícitas válidas e inválidas, inferencia global,
asignaciones con grupo compartido, residencia diferente, nivel incompatible, roles,
aislamiento de agentes, controladores de supervisión, captura/restauración/borrado
ajeno y rollback de lotes. Las expectativas anteriores que bloqueaban la selección
completa se reemplazaron por pruebas que permiten seleccionar sin revelar inscripciones
ambiguas. No se eliminaron pruebas ni se relajaron capacidades.

Antes de ejecutar se verificó efectivamente APP_ENV=testing, driver sqlite y base
:memory:. No se ejecutaron migraciones sobre MySQL ni se corrigieron datos reales.
Las pruebas usan el esquema académico aislado existente del proyecto. No constituyen
una prueba de concurrencia MySQL ni una evaluación del modelo Ollama en vivo.

Los datos ambiguos existentes necesitan revisión administrativa: estas correcciones
no los reasignan ni inventan relaciones. Boletas conserva su criterio específico para
asignaciones múltiples, que puede ser diferente del criterio de captura general.

## Resultados finales

- Pruebas específicas de autorización, agentes y reglas: 886 aprobadas, 5851 aserciones.
- Verificación HTTP final de CatequesisControllersTest: 35 aprobadas, 252 aserciones.
- `php artisan test --compact`: 1105 aprobadas, 7729 aserciones, 49.11 segundos.
- `node --test tests/js/chatbot.test.mjs`: 6 aprobadas.
- Regresión de Boletas incluida en la suite completa: generación, residencia distinta,
  selección múltiple, coordinadores, periodos, calificaciones faltantes y PDF.
- `git diff --check`: sin errores.
- No se creó commit.
