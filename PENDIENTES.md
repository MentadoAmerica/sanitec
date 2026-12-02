# SANITEC — Estado del desarrollo y pendientes

Documento de traspaso al cierre de esta etapa (2026-12-02). Nada de lo aquí descrito como «pendiente» se implementó todavía.

> **Cómo leer este documento**
> - **Error confirmado**: se reprodujo o se comprobó en el código/BD.
> - **Limitación conocida**: comportamiento aceptado o decisión de diseño, con efectos que conviene saber.
> - **Requiere pruebas**: implementado, pero no verificado de punta a punta con la aplicación real (sesión, QR, fotos, etc.).
> - **Probado**: se indica con qué (prueba manual del equipo, pruebas automáticas, base temporal o HTML estático).

---

## 1. Funcionalidades implementadas en esta etapa

### Servicio Social
- **PIN personal** (alumnos): se genera automáticamente; el detalle muestra `••••••`, botón *Generar nuevo PIN* (POST + CSRF, solo administrador), el PIN nuevo se muestra una sola vez y se puede copiar.
- **Formulario de edición/alta de alumnos**: dos tarjetas (Datos del alumno / PIN personal), sin validaciones en verde antes de interactuar.
- **Asignación de horarios**: pantalla `horarios-servicio-social/asignaciones` (alumnos inscritos y rondas del horario), botón «Asignar alumnos», «Asignar» por fila, precarga de alumno/horario en la inscripción y retorno al origen, enlace «Inscripción a turnos» en el menú.
- **Eliminar horarios con rondas**: se conserva la protección; el modal muestra el número de rondas (y cuántas son pendientes/futuras) y ofrece *Cancelar*, *Ver rondas asociadas* y *Desactivar horario* (solo cambia `estado`, sin cascadas). Los horarios inactivos ahora se listan.
- **Rondas**: no se puede eliminar una ronda que ya tiene verificación; el estado `Programada` cuenta como pendiente en el tablero del alumno.
- **Cuestionario general en 4 etapas** (A, B, C, D): un solo formulario, navegación Anterior/Siguiente, validación por etapa, contador y barra de progreso, pasos completados/pendientes/actual, PIN solo en la etapa D. Revalida todo en servidor (`ProcesoVerificacion::validar`).
- **Cuestionario especial / reportes especiales / evidencias / atención de reportes**: infraestructura de etapas anteriores (migraciones `m261130_*`, `ProcesoDanosEspeciales`, `ServicioReportes`, `ServicioEvidencias`, `EvidenciasController`, `ReportesEspecialesController`, etc.). Aquí solo se documenta; ver §3.

### Interfaz compartida
- **Modales institucionales** (`web/js/confirm-modal.js`): sustituyen `yii.confirm` (todos los `data-confirm`), modal de bloqueo con acciones, `SanitecModal.avisar` para avisos. Prevención de doble clic, foco/Esc, adaptable a móvil.
- **Paginación global** (`widgets/LinkPager.php`, registrada en `config/web.php`, estilos `.sanitec-pager` en `sanitec.css`): botones individuales, activa en guinda, flechas, estados deshabilitados, **alineada a la izquierda** (escritorio y móvil), oculta con una sola página, conserva filtros.
- Corrección de finales de línea CRCRLF en 17 vistas.

### Encuesta pública de satisfacción (versión 2)
- Acceso sin sesión por QR (`encuestas/qr?token=…`), 5 preguntas, Q2 de selección múltiple por categorías con opción excluyente y «Otro problema» con descripción, Q3/Q4 condicionales, escalas con caritas.
- Validación en JavaScript **y** en servidor (`models/EncuestaNucleo.php`). Preguntas omitidas se guardan como `aplica = 0` (no como calificación 0).
- Medidas antiabuso (`models/AbusoEncuesta.php`): honeypot, tiempo mínimo 4 s, token de un solo uso, límites por IP.
- No genera reportes operativos.
- Administración: crear/editar/activar/ordenar preguntas, tipos escala/única/múltiple, categorías, condiciones por id de opción, vista previa, versionado cuando cambia el significado de una pregunta con respuestas.
- Resultados: encuestas recibidas, promedios, problemas más frecuentes, frecuencia, impacto, por edificio/sanitario/periodo, detalle por encuesta. La pantalla de administración de preguntas muestra solo la versión actual (las 15 preguntas anteriores ya no aparecen en la interfaz; siguen en BD).

---

## 2. Pruebas realizadas

### Probado manualmente por el equipo (según lo reportado durante la etapa)
- Detección del problema de asignación de horarios (0 inscripciones) y de ventanas de confirmación nativas.
- Observación del cuestionario general con las tres secciones y los apartados finales repetidos (motivo de la reorganización en etapas).
- Asignación automática de PIN (indicador «Asignado»).

> Cualquier otra prueba manual debe registrarse aquí por quien la ejecute. **No se asumen** pruebas manuales no mencionadas.

### Probado con herramientas en esta etapa (no sustituye pruebas manuales)
| Qué | Cómo | Resultado |
|---|---|---|
| `EncuestaNucleo` (condiciones, exclusividad, «otro», obligatorias, opciones ajenas), filas no aplicables, ventana de límites | `tests/Unit/EncuestaNucleoTest.php` (Codeception) | 10 pruebas OK |
| Migración `m261202_000001` (up y down), guardado de encuestas, estadísticas, acciones de administración (crear, editar, versionar, quitar opciones, categorías, mover), rechazo por honeypot/tiempo/token reutilizado/límite | Base **temporal** con estructura copiada (ya eliminada); tu BD real no se tocó | OK |
| Modal institucional (Esc, foco, doble clic, móvil), cuestionario en etapas (validación, regreso conservando respuestas, errores de servidor), encuesta pública (condiciones, exclusividad, «otro», validación), paginación | HTML estático generado con las vistas reales, en el navegador integrado | OK |
| `php -l` y `git diff --check` | Todos los archivos modificados | Sin errores |

---

## 3. Funcionalidades que requieren pruebas (con la aplicación real)

Prioridad alta, en este orden:

1. **Cuestionario especial** (`verificaciones/especial`): flujo completo general → especial; que la ronda quede *Completada* solo al terminar el especial; reanudar un especial pendiente; que el cuestionario general no se duplique (índice único por ronda).
2. **Agrupación de artículos afectados**: varios artículos por tipo de daño y por reporte; que los grupos se reflejen en `reportes_danos` y en el detalle del reporte.
3. **Prevención de reportes duplicados**: `ServicioReportes::activosPorTipo/idsActivos` — reportar el mismo tipo en el mismo sanitario con un reporte activo (Pendiente / En atención / Atendido) y comprobar que se vincula/actualiza en lugar de crear otro.
4. **Evidencias fotográficas**: subida (JPG/PNG/WEBP, 5 MB), almacenamiento fuera de `web/` (`/privado/`, ignorado por git), visualización solo por `evidencias/ver` con autorización, que `web/uploads/.htaccess` bloquee el acceso directo, y comportamiento con fotos inválidas.
5. **Atención y cierre de reportes**: cambios de estado, observaciones, atención por artículo (`atender-articulo`), devolución, historial.
6. **Encuesta pública por QR** (migración v2 ya aplicada en desarrollo, sin encuestas registradas aún): escanear con un teléfono real; enviar sin problemas / con problemas / con «Otro problema»; resultados y detalle; sin cookies; doble toque en «Enviar».
7. **Validación de permisos por rol** (1 admin, 2 servicio social, 3 operativo, 4 almacén): recorrer cada módulo con cada rol y confirmar 403/redirección donde corresponda (ver §5).
8. **Comportamiento de horarios inactivos** (ver §4.2).
9. **Cuestionario general en móvil real** y guardado real con/sin «Sí» en la pregunta de control (paso al especial).
10. Modales: *Quitar inscripción*, *Generar nuevo PIN*, *Desactivar horario*, *Cancelar verificación* en navegador real con sesión.
11. Paginación en pantallas reales (Tipos de reporte, Reportes, Alumnos…) incluyendo estado deshabilitado en primera/última página y móvil.
12. **Protección del historial de alumnos**: ver §4.2 (eliminar alumno con verificaciones).

---

## 4. Errores y limitaciones

### 4.1 Errores confirmados
- **`LoginTest` y `LogoutTest` fallan** (`tests/Unit`): `Attempt to read property "id" on null` en `views/layouts/partials/_sidebar.php:141` (`Yii::$app->controller->id`); en esas pruebas no hay controlador activo. Existían antes de esta etapa; el resto de la suite pasa.
- **Datos de prueba inconsistentes** (no eliminados): dos rondas del 2026-12-01 pertenecen a un horario de *miércoles* (01/12 fue martes), y los horarios actuales están a las 00:05–00:50. `RondasProgramadasController::actionCreate` valida que el día de la semana coincida con el turno, pero **`actionUpdate` no lo valida**, así que se puede editar una ronda a una fecha incompatible.
- **`confirm()`/`alert()` nativos restantes** (aprox., confirmar con grep `confirm(|alert(`): `views/preguntas-verificacion/{editor,form,_form}.php`, `views/verificaciones/{especial,create}.php`, `views/movimientos-inventario/create-salida.php` y el editor *legacy* `views/evaluaciones-satisfaccion/editar-pregunta.php`. Se dejaron a propósito en los cuestionarios (restricción de la etapa); migrar a `SanitecModal.avisar`/`data-confirm`.
- **PIN en texto plano**: `alumnos_servicio_social.pin` se guarda y compara sin hash (`LimiteIntentosPin::verificar` usa `hash_equals` sobre el valor en claro; `findByPin` consulta por valor). Ver §5.

### 4.2 Limitaciones conocidas
- **Horarios inactivos**: desactivar un horario **no** oculta ni bloquea sus rondas pendientes/futuras; siguen visibles y verificables para los alumnos inscritos (`RondasProgramadasController::actionIndex`, `VerificacionesController::rondaAutorizada` no consultan `horarios_servicio_social.estado`). El tablero del alumno sí oculta el horario inactivo en «Mis horarios». Decisión pendiente: ¿bloquear o cancelar rondas futuras al desactivar?
- **Inscripciones duplicadas**: la regla única es (alumno, horario, fecha_inicio); un alumno puede quedar inscrito dos veces al mismo horario con fechas distintas (no rompe nada; sí confunde conteos).
- **Historial de alumnos**: `AlumnosServicioSocialController::actionDelete` intenta borrar y captura `IntegrityException`. La protección depende de las llaves foráneas (`verificaciones.id_alumno`). **No se verificó** el efecto real (RESTRICT vs. CASCADE) ni se impide el borrado de alumnos con historial desde la lógica de la aplicación; recomendado: impedirlo explícitamente y ofrecer solo «Inactivar».
- **Límites de encuestas por IP compartida**: 3 envíos por IP+sanitario cada 10 min y 30 por hora por IP (`AbusoEncuesta`). En WiFi institucional con NAT puede bloquear a usuarios legítimos. Los contadores usan la caché de archivos (`runtime/cache`) y se pierden al limpiarla; no hay límite global por sanitario.
- **Protección de preguntas condicionales** (encuesta v2): la condición apunta a ids de opción y valida orden (origen antes que dependiente); no se puede «reemplazar por cambio de significado» una pregunta de la que otras dependen. Pero: si el administrador **desactiva** la pregunta origen o la opción «No encontré ningún problema», las dependientes dejan de mostrarse/exigirse (hay aviso solo al desactivar la pregunta, no la opción). Falta un bloqueo/advertencia más fuerte y pruebas de regresión.
- **Migración v2 desactiva las 15 preguntas anteriores** (versión 1, no se borran). Los indicadores v1 y v2 no se mezclan; la encuesta anterior se consulta en *Resultados → Encuesta anterior*.
- Si la migración v2 no está aplicada en un entorno, el QR muestra el formulario anterior y la administración nueva responde con aviso (`Esquema::encuestaV2()`). En desarrollo ya está aplicada.
- **Reordenar preguntas** (encuesta v2) intercambia `orden`; no revalida que las condiciones sigan teniendo el origen antes del dependiente.
- Etapas del cuestionario general: el auto-marcado de la pregunta de control cuando una respuesta exige daños especiales es lógica previa y se conservó.
- La paginación muestra máximo 5 botones numerados.

### 4.3 Revisión pendiente: fecha y hora en el detalle de verificaciones
`views/verificaciones/view.php:35` muestra `fecha_hora_inicio` con `asDatetime(…, 'php:d/m/Y H:i')`. `ProcesoVerificacion` guarda `date('Y-m-d H:i:s')` (zona `America/Matamoros`) y, al guardar el general, `fecha_hora_inicio` y `fecha_hora_fin` reciben el mismo instante. Se reportó una discrepancia de fecha/hora, **no diagnosticada**. Revisar: zona horaria del servidor MariaDB vs. PHP, `formatter->timeZone/defaultTimeZone`, y si debe mostrarse también `fecha_hora_fin`/`fecha_hora_fin_especial`.

---

## 5. Mejoras de seguridad pendientes
1. **Hash del PIN** (`password_hash`/`password_verify`) con migración de los PIN existentes (los actuales no se pueden recuperar: forzar regeneración y mostrar una sola vez). Revisar `findByPin` (login/consulta por PIN) y la vista de detalle.
2. **Permisos por rol**: existe `models/AccesoRol.php` y todos los controladores tienen `AccessControl`, pero **no hay una matriz de pruebas**. Verificar acción por acción (especialmente `Reportes*`, `Evidencias`, `Verificaciones`, `RondasProgramadas::index` para rol 2, almacén/inventario).
3. **Protección del historial de alumnos** (ver §4.2) y de horarios/rondas con datos históricos a nivel de aplicación, no solo por llaves foráneas.
4. **Encuesta pública**: valorar CAPTCHA/Turnstile si hay abuso real, límite global por sanitario, almacenamiento de contadores fuera de la caché de archivos y registro de intentos rechazados.
5. **Evidencias**: confirmar que `/privado/` no es accesible por web y que `Evidencias/ver` valida rol y propiedad; revisar tipos MIME reales y tamaño en servidor.
6. **Credenciales**: `config/db.php` y `.env.local` no deben versionarse (`.env.local` ya está ignorado). Revisar `config/db.php` antes de cada commit; `SANITEC_COOKIE_VALIDATION_KEY` se lee del entorno.
7. Cabeceras/CSP para la encuesta pública (usa CDN de Bootstrap/Iconos; considerar SRI o recursos locales).
8. Revisar `web/uploads/.htaccess` en el servidor real (requiere Apache con `mod_headers` y expresiones `<If>`).

---

## 6. Migraciones y orden de aplicación

**Verificado el 2026-12-02 con `php yii migrate/new`:** «No new migrations found. Your system is up-to-date.» (`php yii migrate/history` confirma las cuatro aplicadas en la BD de desarrollo).

Las cuatro migraciones de esta etapa **no están en git todavía** (archivos nuevos). Deben incluirse en el commit y aplicarse en un entorno nuevo **en este orden** (Yii las ordena por nombre al ejecutar `php yii migrate`):

| # | Migración | Aplicada en la BD de desarrollo |
|---|---|---|
| 1 | `m261130_000001_cuestionarios_configurables` | Sí (2026-12-01 18:14) |
| 2 | `m261130_000002_reportes_especiales` | Sí (2026-12-01 18:14) |
| 3 | `m261201_000001_configuracion_inicial_cuestionarios` | Sí (2026-12-01 19:32) |
| 4 | `m261202_000001_encuesta_satisfaccion_v2` | Sí (2026-12-02 01:36) |

Las migraciones anteriores (`m261029_*`, `m261109_*`, `m261114_*`, `m261129_*`, incluida `m261129_033845_fix_mapping_tipos_dano`) ya están versionadas y aplicadas.

Estado comprobado en la BD de desarrollo (solo lectura): esquema v2 detectado (`Esquema::encuestaV2()` verdadero), 5 preguntas v2 activas, 15 preguntas v1 conservadas e inactivas, 40 opciones, 4 categorías y **0 evaluaciones** (v1: 0, v2: 0).

Notas:
- `m261202_000001` agrega columnas a `preguntas_satisfaccion`, `respuestas_satisfaccion` y `evaluaciones_satisfaccion`; crea `opciones_satisfaccion` y `categorias_opciones_satisfaccion`; cambia el índice único de `respuestas_satisfaccion` a (evaluación, pregunta, opción); siembra las 5 preguntas y **desactiva** (no borra) las 15 anteriores. Su `down` se niega si ya hay encuestas v2.
- Para un compañero con una BD nueva o desactualizada: respaldar, ejecutar `php yii migrate/new` para ver lo pendiente y luego `php yii migrate`. Si su BD ya tiene aplicadas algunas de las cuatro, Yii solo ejecutará las que falten.
- El código detecta el esquema con `app\models\Esquema` (`encuestaV2()`, `flujoEspecial()`): si falta alguna migración la aplicación no se rompe, pero las funciones nuevas quedan deshabilitadas (el QR muestra el formulario anterior y la administración nueva avisa).
- Con la migración v2 aplicada, `evaluaciones_satisfaccion` está vacía: la primera encuesta real servirá para validar de punta a punta (§3, punto 6).

---

## 7. Recomendaciones para continuar
1. Ejecutar la lista de §3 con un usuario por rol (las cuatro migraciones ya están aplicadas en desarrollo; en otro entorno, aplicarlas en el orden de §6).
2. Corregir primero los puntos de §4.1 de menor esfuerzo: validar día/semana en `RondasProgramadas::actionUpdate`, arreglar `LoginTest`/`LogoutTest` (definir un controlador en el entorno de prueba o proteger `_sidebar.php`).
3. Resolver el hash del PIN antes de producción (§5.1).
4. Decidir la política de horarios inactivos y de eliminación de alumnos (§4.2) y reflejarla en reglas y pruebas.
5. Añadir pruebas automáticas: reglas de condiciones del cuestionario especial, deduplicación de reportes, permisos por rol (Functional/Cest) y migraciones sobre una BD temporal.
6. Unificar los `confirm()/alert()` restantes con `SanitecModal` cuando se levante la restricción sobre los cuestionarios.
7. Mantener la convención de archivos: UTF-8 sin BOM y finales de línea **CRLF** (el repositorio los usa); `git diff --check` antes de cada commit.
8. Limpiar datos de prueba (rondas del 01/12, horarios a las 00:05) **manualmente y con respaldo**, no por migración.
9. Evitar `php yii migrate` en producción sin respaldo previo.
