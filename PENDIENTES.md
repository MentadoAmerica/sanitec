# SANITEC — Estado del desarrollo y pendientes

Documento de traspaso. Última actualización: 2026-12-05 (integración de los cambios de la compañera —commit `8e4394e`— con correcciones de alumnos, QR automático de sanitarios, sanitarios de R2, mayúsculas y estados de reportes, ver §1.0). Lo descrito como «pendiente» no se implementó todavía.

> **Cómo leer este documento**
> - **Error confirmado**: se reprodujo o se comprobó en el código/BD.
> - **Limitación conocida**: comportamiento aceptado o decisión de diseño, con efectos que conviene saber.
> - **Requiere pruebas**: implementado, pero no verificado de punta a punta con la aplicación real (sesión, QR, fotos, etc.).
> - **Probado**: se indica con qué (prueba manual del equipo, pruebas automáticas, base temporal o HTML estático).

---

## 1. Funcionalidades implementadas en esta etapa

### 1.0 Integración de cambios del equipo (2026-12-05) — **2 migraciones nuevas SIN aplicar** (§6)
La compañera subió `8e4394e` (migración `m261204_130947_reconfigurar_cuestionario_simplificado`, validaciones en `AlumnosServicioSocial`/`Usuarios` y mejoras de vistas). Se **conservó** todo (cuestionario de 14 preguntas, cuenta compartida) y se corrigió lo que rompía el funcionamiento anterior. No se hizo commit ni se ejecutó ninguna migración nueva.
- **Alumnos de Servicio Social** (`models/AlumnosServicioSocial.php`): `id_usuario` vuelve a ser **opcional** (el commit lo había vuelto obligatorio y el formulario no tiene ese campo, por lo que no se podía registrar alumnos); `nombre`/`apellidos` obligatorios, seguros para `load()`, máx. 100 y en mayúsculas (antes se perdían al guardar); se restauró `regenerarPin`; PIN nuevo o modificado = **exactamente 6 dígitos**, y los PIN anteriores de 4 a 10 dígitos siguen válidos mientras no se cambien. Se conservaron los mensajes en español y la validación de matrícula (6–10 dígitos, única).
- **PIN nunca visible**: el commit había reintroducido el PIN almacenado en el listado (botón «revelar»), en el detalle (con «Copiar») y en el formulario. Ahora solo se muestra `••••••`; el PIN nuevo se sigue mostrando **una sola vez** al generarlo. El CSS `.btn-revelar-pin` de `web/css/sanitec.css` quedó sin uso (se dejó; se puede borrar).
- **QR de sanitarios** (`models/QrSanitario.php`, `Sanitarios`, `SanitariosController`, `views/sanitarios/{_form,qr}.php`): el token se genera solo (el campo ya no es editable ni `required`, por eso el navegador bloqueaba el guardado); los tokens existentes no se tocan. El QR mostrado y la descarga codifican la **URL absoluta** `…/encuestas/qr?token=…` (antes solo el token). Base de la URL: `params['urlBasePublica']` ← variable de entorno **`SANITEC_PUBLIC_BASE_URL`** (no se usa el encabezado Host; solo en `SANITEC_ENV=dev` hay respaldo con el host actual). **Error corregido:** la descarga usaba constantes inexistentes en `chillerlan/php-qrcode` 6.x (`QRCode::OUTPUT_IMAGE_PNG`), así que nunca funcionó. Ahora la pantalla muestra SVG (no requiere GD) y se ofrece PNG solo si la extensión **GD** está habilitada (en este XAMPP está comentada: `;extension=gd`); si no, se descarga SVG.
- **Sanitarios de R2** (migración `m261205_000001_agregar_sanitarios_r2`): R1 = planta baja y R2 = planta alta del edificio R. Agrega únicamente `R2-01` (Hombres) y `R2-02` (Mujeres), `PLANTA ALTA`, activos, con QR único. Idempotente; no crea edificios ni modifica R1; informa y no inserta si R2 ya tiene otros sanitarios. Resultado esperado: 18 sanitarios (hoy 16: R1 tiene 2, R2 ninguno).
- **Mayúsculas** (`models/NormalizaTexto.php` + reglas `filter` en servidor; campos con `text-uppercase` en formularios): `usuarios` y `alumnos_servicio_social` (nombre, apellidos), `edificios.nombre`, `sanitarios` (nombre, ubicación), `materiales.nombre`, `tipos_reporte.nombre`, `categorias_dano.nombre`, `tipos_dano.nombre` y `personal.identificador` (el personal de Intendencia usa el nombre del usuario). **Se conservan**: correo, contraseña, PIN/hash, `codigo_qr`, tipo Hombres/Mujeres/Mixto (valor interno; no hay lógica que lo compare), rutas, estados, claves internas, descripciones, observaciones, preguntas y opciones. La migración `m261205_000002_normalizar_mayusculas` normaliza lo existente: comprueba colisiones (si las hay, **omite la tabla y avisa**, nunca fusiona), conserva acentos y Ñ. Revisado en la BD de desarrollo (solo lectura): sin colisiones; las 52 referencias de las preguntas a tipos de reporte son por **id**; la colación es `utf8mb4_unicode_ci` (búsquedas y filtros no distinguen mayúsculas).
- **Estados de reportes** (`ServicioReportes::cambiarEstado`, `ReportesController::{actionCambiarEstado,actionDevolver,actionUpdate}`): una sola transacción para el estado y el historial (si falla cualquiera se revierte todo); fila bloqueada (`FOR UPDATE`) y actualización condicionada al estado leído (evita pisar cambios concurrentes); transiciones por `Reportes::getSiguientesEstados()` (sin cambios); **no se puede cerrar con artículos pendientes** (ya lo impedía `Reportes::validarCierre`, pero el controlador fallaba **en silencio**; ahora hay mensaje explícito); devolución con motivo obligatorio; sin cambio efectivo no se registra historial; mensajes por flash institucional; `update` rechaza cualquier cambio de estado/fecha de cierre. Solo administrador y POST (sin cambios).
- Archivos nuevos: `models/{NormalizaTexto,QrSanitario}.php`, 2 migraciones, `tests/Support/EsquemaPruebas.php` y 5 archivos de prueba en `tests/Unit` (§2).

### 1.1 Servicio Social con cuenta compartida (2026-12-03) — migraciones nuevas **ya aplicadas en la BD de desarrollo** (en otro entorno hay que aplicarlas, §6)
Una sola cuenta de rol 2 para todos los alumnos; cada alumno se identifica por su **PIN** al terminar el cuestionario general.
- **Alumnos sin cuenta**: se registran con nombre, apellidos, matrícula y PIN (sin elegir usuario). `AlumnosServicioSocial::getNombreCompleto()` centraliza el nombre (usa el usuario vinculado solo como respaldo). `id_usuario` queda opcional; los alumnos anteriores conservan id, cuenta, matrícula, PIN e historial.
- **Rondas del día** (`RondasProgramadasController::actionIndex`, `views/rondas-programadas/index.php`): la cuenta compartida ve **todas** las rondas de hoy, sin depender de alumno ni inscripción. Estados calculados por `models/EstadoRonda.php` (sin columnas nuevas): *Próxima, Disponible, En curso, Completada, Vencida, Horario inactivo* (y «No disponible» si la fecha no corresponde al día del horario). Cada ronda muestra horario, sanitario, estado y el motivo si no puede realizarse.
- **Reglas de servidor** (`VerificacionesController::create/store`): solo se abre/guarda una ronda *Disponible* (URL directa incluida). El inicio se registra en la **sesión del servidor**; una verificación iniciada puede guardarse hasta **15 min** después del fin del horario (`params['toleranciaRondaMinutos']`). Ronda completada: no se duplica (índice único + `FOR UPDATE` conservados). Fecha/hora con `America/Matamoros` (sin `CURDATE()`).
- **«En curso»** solo se muestra cuando hay una verificación con **cuestionario especial pendiente** (estado persistido). El cuestionario general aún sin guardar no tiene estado persistido y no se muestra como «En curso».
- **Identificación por PIN** (`models/LimiteIntentosPin::identificar`, `ProcesoVerificacion`): PIN de alumno activo; mensaje genérico para PIN incorrecto/inactivo; `verificaciones.id_alumno` = alumno identificado; `id_usuario_reporta`/`id_usuario_sube` = cuenta compartida. Límites de intentos: 5 por sesión/10 min, 20 por IP+cuenta/10 min y 100 globales por cuenta/5 min (caché), para que un solo dispositivo no bloquee a todos. PIN nuevo: mínimo 6 dígitos y único; se conservan ceros iniciales; el PIN no se guarda en logs, URLs ni sesión.
- **Cuestionario especial**: la misma sesión que validó el PIN continúa directo; desde otra sesión se pide el PIN **del alumno responsable** (`verificaciones/pin-especial`, acción `identificar-especial`, POST); el PIN de otro alumno se rechaza. El administrador ve en *Rondas programadas* los especiales pendientes con responsable y antigüedad.
- **Permisos** (`AccesoRol`): la cuenta compartida solo accede a verificaciones/reportes/evidencias que **registró o retomó con PIN en su sesión** (ids en sesión, máx. 50); el administrador conserva todo el historial; Intendencia/Recursos Materiales sin cambios. Se eliminaron `alumnoActual()` y `alumnoAsignadoARonda()`.
- **Inscripciones a turnos**: se retiraron del menú, de «Turnos de servicio social» (botones y columna) y del perfil del alumno (tarjeta de turnos y «Inscribir ahora»). Tablas, registros y las pantallas `alumno-horarios-ss/*` y `horarios-servicio-social/asignaciones` se conservan (acceso por URL / «Ver rondas asociadas»); **ya no son obligatorias**.
- **Menú del administrador (Servicio Social)**: Turnos de Servicio Social → Rondas del día (`rondas-programadas/index`) → Programar rondas (`rondas-programadas/create`) → Alumnos de Servicio Social.
- **Notificaciones flotantes** (`widgets/Alert.php` + estilos `.sanitec-toast*` en `sanitec.css`): los mensajes flash de **éxito** salen como toast arriba a la derecha (debajo de la barra), con icono, detalles guinda, cierre automático a los 4 s y botón de cierre; adaptable a móvil y sin desplazar el contenido. Errores, advertencias e información siguen como alertas en el contenido. «1 sanitario» (singular) corregido en *Rondas del día*; otros textos con «ronda(s)», «bloque(s)», etc. no se tocaron.
- **Editar rondas**: `actionUpdate` ahora valida que la fecha corresponda al día del horario (resuelve el error confirmado de la etapa anterior).
- **HMAC del PIN (preparado, NO activado)**: `models/PinAlumno.php`, `commands/PinController.php` (`pin/estado`, `pin/hash`). La columna `pin_hash` ya existe en desarrollo pero **ningún alumno tiene hash todavía** (comprobado 2026-12-03) y el PIN sigue en texto plano. Ver §5.1.
- **Integración física de credenciales de Intendencia: NO implementada en este repositorio y fuera del alcance de esta etapa.** No existe ruta, controlador ni método que reciba una lectura de credencial; nada actualiza reportes automáticamente a partir de un intendente. Se **conservan sin cambios** las tablas `servicios` (check-in/check-out; hoy solo el administrador las consulta/edita), `personal` (`identificador`, p. ej. `INT-001`), `atenciones_reportes` (ningún código la escribe) e `historial_reportes` (registra al usuario que cambia el estado) para una integración futura. Los reportes de Intendencia se atienden hoy con `ReportesController::actionCambiarEstado` (solo administrador). Ver §7.
- Archivos nuevos: `models/EstadoRonda.php`, `models/PinAlumno.php`, `commands/PinController.php`, `views/verificaciones/pin-especial.php`, `tests/Unit/ServicioSocialCompartidoTest.php`, 2 migraciones.

### 1.2 Etapas anteriores

### Servicio Social
- **PIN personal** (alumnos): se genera automáticamente; el detalle muestra `••••••`, botón *Generar nuevo PIN* (POST + CSRF, solo administrador), el PIN nuevo se muestra una sola vez y se puede copiar.
- **Formulario de edición/alta de alumnos**: dos tarjetas (Datos del alumno / PIN personal), sin validaciones en verde antes de interactuar.
- **Asignación de horarios** (ahora **fuera del flujo obligatorio**, ver §1.1): pantalla `horarios-servicio-social/asignaciones` (alumnos inscritos y rondas del horario).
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
- **Cuenta compartida (2026-12-03, reportado por el equipo en la BD de desarrollo):** visualización de las rondas del día desde la cuenta de Servicio Social; realización del **cuestionario general**; y **generación de seis reportes de Intendencia en BIB-01** (IDs 2 a 7, todos `Pendiente`, área `intendencia`). Más un reporte de Recursos Materiales en A-01 (ID 1, `Pendiente`).
- Datos que lo respaldan (solo lectura, 2026-12-03): 2 alumnos activos — «Alumno Prueba» (con cuenta) y «Pedro Saldivar» (**sin cuenta**, `id_usuario` NULL); 3 verificaciones (alumnos 2, 3 y 2); la verificación 3 tiene el **especial pendiente**.
- **No se registró** como probado manualmente: continuación/recuperación del especial con PIN, concurrencia entre dos dispositivos, PIN incorrecto/inactivo en navegador, notificaciones flotantes en móvil, ni el menú nuevo en los demás roles. Ver §3.0.

> Cualquier otra prueba manual debe registrarse aquí por quien la ejecute. **No se asumen** pruebas manuales no mencionadas.

### Probado con herramientas en esta etapa (no sustituye pruebas manuales)
| Qué | Cómo | Resultado |
|---|---|---|
| `EncuestaNucleo` (condiciones, exclusividad, «otro», obligatorias, opciones ajenas), filas no aplicables, ventana de límites | `tests/Unit/EncuestaNucleoTest.php` (Codeception) | 10 pruebas OK |
| Migración `m261202_000001` (up y down), guardado de encuestas, estadísticas, acciones de administración (crear, editar, versionar, quitar opciones, categorías, mover), rechazo por honeypot/tiempo/token reutilizado/límite | Base **temporal** con estructura copiada (ya eliminada); tu BD real no se tocó | OK |
| Modal institucional (Esc, foco, doble clic, móvil), cuestionario en etapas (validación, regreso conservando respuestas, errores de servidor), encuesta pública (condiciones, exclusividad, «otro», validación), paginación | HTML estático generado con las vistas reales, en el navegador integrado | OK |
| `php -l` y `git diff --check` | Todos los archivos modificados | Sin errores |
| **Cuenta compartida** (2026-12-03): `tests/Unit/ServicioSocialCompartidoTest.php` (estados, tolerancia, día/fecha, HMAC, formato de PIN, límites por sesión/IP) | Codeception, sin BD | 11 pruebas OK; suite completa 45 pruebas, solo fallan `LoginTest`/`LogoutTest` (preexistentes) |
| **Cuenta compartida, integración** (86 comprobaciones): migraciones aplicadas a una BD **temporal** clonada (ya eliminada); alumnos sin cuenta con PIN distintos y rechazo de PIN duplicado/corto; búsqueda por nombre; lista de rondas del día con todos los estados desde la cuenta compartida sin inscripciones; 403 en próxima/vencida/inactiva/inconsistente por URL y POST; PIN incorrecto/inactivo/formato inválido; general con PIN de Ana y de Beto (`id_alumno` correcto); duplicado desde dos sesiones (una sola verificación); especial inmediato y retomado (PIN de otro alumno rechazado); permisos (sesión sin PIN no ve verificaciones ajenas; admin sí); validación de día al crear/editar rondas; HMAC en la BD temporal; históricos conservados | Controladores reales invocados con sesión simulada | 86 OK, 0 fallos. Los scripts temporales se borraron; la BD de desarrollo no se modificó durante esas pruebas (las migraciones las aplicó después el responsable, §6) |

| **Integración 2026-12-05** (base SQLite de pruebas `runtime/test.db`, nunca MariaDB): `tests/Unit/AlumnosServicioSocialTest.php` (alta/edición sin cuenta, nombres en mayúsculas y seguros, PIN automático/manual/ceros iniciales/duplicado, regeneración, PIN anterior de 4–10 dígitos, matrícula inválida/duplicada, identificación por PIN) | Codeception | 13 OK |
| `tests/Unit/SanitariosQrTest.php` (token automático y único, conservación al editar, token no asignable por formulario, URL absoluta con base configurada e ignorando Host, bases inválidas, **QR decodificado de vuelta = URL**, cada QR resuelve a su sanitario, descarga SVG idéntica a la mostrada, ruta pública existente) | Codeception; decodificación con el decodificador de la librería | 12 OK. PNG solo se prueba si GD está habilitado (aquí no lo está) |
| `tests/Unit/MigracionesDatosTest.php` (R2: 2 sanitarios con QR único, idempotencia, sin R2 se detiene, R2 con otros sanitarios; mayúsculas con acentos/Ñ, colisiones sin fusionar, repetible) | Migraciones reales ejecutadas sobre SQLite | 7 OK |
| `tests/Unit/NormalizacionMayusculasTest.php` (cada modelo autorizado, campos excluidos intactos, búsquedas) y `tests/Unit/ReportesEstadoTest.php` (todas las transiciones de ambas áreas, rechazos, historial, cierre con artículos pendientes, devolución con motivo, reversión si falla el historial, estado concurrente, roles no admin → 403, GET → 405, `update` no cambia el estado) | Codeception | 8 + 13 OK |
| Suite completa de `tests/Unit` | Codeception | 98 pruebas; fallan solo `LoginTest`, `LogoutTest` (conocidos) y 4 de `AlertTest` (preexistentes: esperan `alert-success`, pero los éxitos ahora son toast). `ServicioSocialCompartidoTest` y `EncuestaNucleoTest` pasan |
| Solo lectura en MariaDB de desarrollo | `SELECT`/`SHOW` | 14 preguntas activas coherentes (3 secciones + etapa final de PIN), 0 disparadores sin tipo activo, 3 verificaciones y 72 respuestas históricas conservadas; simulación de la normalización sin colisiones |
| `php -l` y `git diff --check` | Todos los archivos modificados | Sin errores |

> **No se probó en navegador ni contra MariaDB** (las migraciones nuevas no se ejecutaron): navegación entre etapas del cuestionario, apertura del especial, rondas desde la cuenta compartida, encuesta pública renderizada por QR y concurrencia real entre dos administradores. Esas funciones solo se revisaron por código; ver la guía de §3.0.

> **Nada de lo anterior sustituye la prueba manual en navegador** (§3.0 guía de pruebas manuales).

---

## 3. Funcionalidades que requieren pruebas (con la aplicación real)

### 3.0 Guía de pruebas manuales — cuenta compartida (sin inscribir alumnos)
Requisito: haber aplicado `php yii migrate` (§6; ya aplicadas en desarrollo). Cuentas: administrador y la cuenta compartida de Servicio Social (rol 2). **Ya probados manualmente:** pasos 4 (ver rondas) y 5 (cuestionario general + reportes). El resto está pendiente.
1. **Admin → Alumnos de servicio social → Nuevo**: crear dos alumnos activos (nombre, apellidos, matrícula, PIN de 6 dígitos distinto). No hay selector de cuenta. Anotar ambos PIN (usar *Generar PIN* si se prefiere).
2. **Admin → Turnos de servicio social**: crear un horario del **día de hoy** que cubra la hora actual (ej. hoy 00:00–23:59) **sin inscribir a nadie**. Crear otro horario activo más tarde (para «Próxima») y uno inactivo.
3. **Admin → Rondas programadas → Nueva**: programar varias rondas de hoy (sanitarios distintos) con esos horarios. Probar que una fecha que no corresponde al día del horario se rechaza.
4. **Cerrar sesión y entrar con la cuenta compartida (rol 2)** → *Rondas del día*: deben verse todas, con estado y motivo (Disponible, Próxima, Horario inactivo; «Vencida» con un horario ya terminado). «Revisar» solo aparece en las disponibles. Probar pegar a mano `?r=verificaciones/create&id_ronda=N` de una ronda no disponible → 403.
5. Abrir una ronda **Disponible** → completar el cuestionario general → PIN del alumno 1 → guardar. Comprobar el reporte generado (si aplica).
6. En otra ronda: PIN del alumno 2; marcar respuestas que exijan daños especiales → debe continuar al cuestionario especial sin pedir PIN otra vez; terminarlo.
7. Repetir con un especial **sin terminar**, cerrar el navegador, volver a entrar con la cuenta compartida: la ronda aparece «En curso»; al abrir el especial pide el PIN; **el PIN del otro alumno debe rechazarse**, el del responsable permite continuar.
8. **Admin → Historial de verificaciones / detalle de cada alumno**: cada verificación aparece con su alumno; el panel de rondas muestra los especiales pendientes con responsable.
9. Una ronda completada no se puede repetir (abrirla otra vez redirige; reenviar el formulario no crea otra).
10. **Concurrencia**: dos dispositivos con la cuenta compartida abren la **misma** ronda; guardar en ambos; debe existir una sola verificación y el segundo recibe aviso.
11. **Restricciones**: PIN incorrecto (mensaje genérico), PIN de alumno inactivo (mismo mensaje), 5 fallos seguidos en un dispositivo bloquean solo ese dispositivo ~10 min; la cuenta compartida no ve verificaciones de otras sesiones ni puede entrar a alumnos/rondas (admin); Intendencia y Recursos Materiales conservan sus permisos.

### 3.1 Lista general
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
- **Corregidos el 2026-12-05 (ver §1.0):** alumnos no registrables (`id_usuario` obligatorio sin campo en el formulario) y `nombre`/`apellidos`/`regenerarPin` sin regla; PIN visible en listado/detalle/formulario; QR que no se podía guardar vacío; PNG del QR inoperante con `chillerlan/php-qrcode` 6.x y QR que codificaba solo el token; cambio de estado de reportes sin transacción ni mensaje de error.
- **`AlertTest` (4 pruebas) falla**: esperan la clase `alert-success`, pero los mensajes de éxito ahora salen como toast (`widgets/Alert.php`). Preexistente; actualizar las pruebas al nuevo marcado.
- **`LoginTest` y `LogoutTest` fallan** (`tests/Unit`): `Attempt to read property "id" on null` en `views/layouts/partials/_sidebar.php:141` (`Yii::$app->controller->id`); en esas pruebas no hay controlador activo. Existían antes de esta etapa; el resto de la suite pasa.
- **Datos de prueba inconsistentes** (no eliminados): dos rondas del 2026-12-01 pertenecen a un horario de *miércoles* (01/12 fue martes), y los horarios actuales están a las 00:05–00:50. Esas rondas se mostrarán como «No disponible»/«Vencida». `RondasProgramadasController::actionUpdate` **ya valida** el día (2026-12-03); las rondas antiguas no se modificaron.
- **`confirm()`/`alert()` nativos restantes** (aprox., confirmar con grep `confirm(|alert(`): `views/preguntas-verificacion/{editor,form,_form}.php`, `views/verificaciones/{especial,create}.php`, `views/movimientos-inventario/create-salida.php` y el editor *legacy* `views/evaluaciones-satisfaccion/editar-pregunta.php`. Se dejaron a propósito en los cuestionarios (restricción de la etapa); migrar a `SanitecModal.avisar`/`data-confirm`.
- **PIN en texto plano (sigue sin resolverse)**: `alumnos_servicio_social.pin` conserva el PIN en claro hasta activar el HMAC (§5.1). El código ya busca por hash cuando todos los PIN lo tienen.

### 4.2 Limitaciones conocidas
- **Horarios inactivos** (actualizado 2026-12-03): las rondas de un horario inactivo **siguen visibles** pero con estado «Horario inactivo» y **no pueden iniciarse** (interfaz y servidor, `EstadoRonda`). Un especial pendiente sí puede retomarse. Desactivar un horario no cancela ni borra rondas.
- **Cuenta compartida — limitaciones**: la tolerancia (15 min) depende de la sesión del servidor que abrió el cuestionario; no hay bloqueo temporal mientras se llena el general (dos alumnos pueden llenar la misma ronda a la vez; solo se guarda la primera, la otra recibe aviso). Una ronda abandonada simplemente vence. Los límites de PIN usan la caché de archivos (se pierden al limpiarla). La autorización de la cuenta compartida vive en la sesión: al cerrar sesión pierde el acceso a verificaciones propias (el admin las sigue viendo). El perfil del alumno ya no muestra turnos inscritos ni «Inscribir ahora».
- **Formularios de alumnos antes de migrar**: sin `m261203_000001` los campos nombre/apellidos no existen en BD; aplicar las migraciones antes de registrar alumnos.
- **Inscripciones duplicadas**: la regla única es (alumno, horario, fecha_inicio); un alumno puede quedar inscrito dos veces al mismo horario con fechas distintas (no rompe nada; sí confunde conteos).
- **Historial de alumnos**: `AlumnosServicioSocialController::actionDelete` intenta borrar y captura `IntegrityException`. La protección depende de las llaves foráneas (`verificaciones.id_alumno`). **No se verificó** el efecto real (RESTRICT vs. CASCADE) ni se impide el borrado de alumnos con historial desde la lógica de la aplicación; recomendado: impedirlo explícitamente y ofrecer solo «Inactivar».
- **Límites de encuestas por IP compartida**: 3 envíos por IP+sanitario cada 10 min y 30 por hora por IP (`AbusoEncuesta`). En WiFi institucional con NAT puede bloquear a usuarios legítimos. Los contadores usan la caché de archivos (`runtime/cache`) y se pierden al limpiarla; no hay límite global por sanitario.
- **Protección de preguntas condicionales** (encuesta v2): la condición apunta a ids de opción y valida orden (origen antes que dependiente); no se puede «reemplazar por cambio de significado» una pregunta de la que otras dependen. Pero: si el administrador **desactiva** la pregunta origen o la opción «No encontré ningún problema», las dependientes dejan de mostrarse/exigirse (hay aviso solo al desactivar la pregunta, no la opción). Falta un bloqueo/advertencia más fuerte y pruebas de regresión.
- **Migración v2 desactiva las 15 preguntas anteriores** (versión 1, no se borran). Los indicadores v1 y v2 no se mezclan; la encuesta anterior se consulta en *Resultados → Encuesta anterior*.
- Si la migración v2 no está aplicada en un entorno, el QR muestra el formulario anterior y la administración nueva responde con aviso (`Esquema::encuestaV2()`). En desarrollo ya está aplicada.
- **Reordenar preguntas** (encuesta v2) intercambia `orden`; no revalida que las condiciones sigan teniendo el origen antes del dependiente.
- Etapas del cuestionario general: el auto-marcado de la pregunta de control cuando una respuesta exige daños especiales es lógica previa y se conservó.
- La paginación muestra máximo 5 botones numerados.

### 4.3 Revisión pendiente: posible inconsistencia de seis horas en fechas y horas
Se reportó una posible diferencia de **6 horas** en las fechas de los reportes (y antes, una discrepancia en el detalle de verificaciones). **No está diagnosticada ni corregida.** Observaciones (solo lectura, 2026-12-03 ~00:59):
- Lo **almacenado** en BD es hora local: p. ej. los reportes 2 a 7 tienen `fecha_hora_reporte = 2026-12-03 00:50:01` y PHP (`America/Matamoros`) marcaba `00:58`; MariaDB `NOW()` también coincide (`@@system_time_zone = America/Chicago`, `time_zone = SYSTEM`). Por tanto, el guardado no parece desplazado.
- `UTC_TIMESTAMP()` era `06:58`, es decir, **exactamente 6 h de diferencia con UTC**: el síntoma sugiere que alguna pantalla o conversión muestra/compara en UTC. No se encontró `gmdate`/`CONVERT_TZ` en el código; `config/web.php` solo define `timeZone = America/Matamoros` (sin `formatter->timeZone`). **Qué pantalla exacta lo muestra mal queda por confirmar** (revisar el detalle de reportes, de verificaciones y `FechaEs`).
- Riesgo de fondo: depende de que PHP y MariaDB usen la misma zona; el servidor de la compañera podría tener otra zona. Hay consultas que usan `CURDATE()` en `SitioController` (tableros) que dependen de la zona del servidor MariaDB.
- Revisar además `views/verificaciones/view.php:35` (`asDatetime(…, 'php:d/m/Y H:i')`), que al guardar el general `fecha_hora_inicio` y `fecha_hora_fin` reciben el mismo instante, y si debe mostrarse `fecha_hora_fin`/`fecha_hora_fin_especial`.

---

## 5. Mejoras de seguridad pendientes
1. **Hash del PIN — preparado pero NO activado (el almacenamiento seguro NO está resuelto mientras existan PIN en texto plano)**. Se usa HMAC-SHA256 con clave independiente `SANITEC_PIN_KEY` (≥ 32 caracteres, **fuera del repositorio**, igual en servidor web y consola; nunca generada por el código). Para activarlo, en este orden: (a) ~~aplicar `m261203_000002_pin_hmac`~~ **ya aplicada en desarrollo** (2026-12-03 00:36; `pin_hash` + índice único; 0 alumnos con hash); (b) definir `SANITEC_PIN_KEY` en el servidor web y en la consola; (c) `php yii pin/estado` (verifica clave y conteos); (d) con respaldo previo, `php yii pin/hash` (calcula el hash de los PIN existentes); (e) `php yii pin/estado` debe indicar que todos tienen hash — desde ese momento la búsqueda usa solo el hash; (f) tras verificar el flujo, **en una migración futura** eliminar/anular la columna `pin` (no se eliminó). Mientras tanto, perder la clave impide identificar alumnos con hash; guardar la clave en un gestor seguro.
2. **Permisos por rol**: existe `models/AccesoRol.php` y todos los controladores tienen `AccessControl`, pero **no hay una matriz de pruebas**. Verificar acción por acción (especialmente `Reportes*`, `Evidencias`, `Verificaciones`, `RondasProgramadas::index` para rol 2, almacén/inventario).
3. **Protección del historial de alumnos** (ver §4.2) y de horarios/rondas con datos históricos a nivel de aplicación, no solo por llaves foráneas.
4. **Encuesta pública**: valorar CAPTCHA/Turnstile si hay abuso real, límite global por sanitario, almacenamiento de contadores fuera de la caché de archivos y registro de intentos rechazados.
5. **Evidencias**: confirmar que `/privado/` no es accesible por web y que `Evidencias/ver` valida rol y propiedad; revisar tipos MIME reales y tamaño en servidor.
6. **Credenciales**: `config/db.php` y `.env.local` no deben versionarse (`.env.local` ya está ignorado). Revisar `config/db.php` antes de cada commit; `SANITEC_COOKIE_VALIDATION_KEY` se lee del entorno.
7. Cabeceras/CSP para la encuesta pública (usa CDN de Bootstrap/Iconos; considerar SRI o recursos locales).
8. Revisar `web/uploads/.htaccess` en el servidor real (requiere Apache con `mod_headers` y expresiones `<If>`).

---

## 6. Migraciones y orden de aplicación

**Estado real (2026-12-03, `php yii migrate/new` → «No new migrations found» y `migrate/history`):** las **dos migraciones nuevas ya están aplicadas en la BD de desarrollo** (ambas el 2026-12-03 00:36:03). Orden de aplicación completo para otro entorno (Yii las ordena por nombre al ejecutar `php yii migrate`): las 4 migraciones de la etapa anterior (tabla de abajo) y después estas dos, **en este orden**:

| # | Migración | Qué hace | Estado en desarrollo |
|---|---|---|---|
| 5 | `m261203_000001_alumnos_sin_cuenta` | `alumnos_servicio_social.id_usuario` → NULL (recrea la FK `fk_alumnos_usuarios`, conserva UNIQUE); agrega `nombre` y `apellidos`; los rellena desde el usuario vinculado. Su `down` se niega si hay alumnos sin cuenta | **Aplicada** (2026-12-03 00:36:03) |
| 6 | `m261203_000002_pin_hmac` | Agrega `pin_hash char(64)` + índice único `uk_alumnos_pin_hash`. No calcula hashes ni elimina el PIN | **Aplicada** (2026-12-03 00:36:03). **El HMAC no está activado**: 0 alumnos con hash, falta `SANITEC_PIN_KEY` y `php yii pin/hash` (§5.1) |

Ambas se probaron antes sobre una BD temporal clonada (ver §2). Los archivos de las migraciones **aún no están en git** (se incluyen en el commit). Los comandos `php yii pin/*` y la activación del HMAC se describen en §5.1.

**Migraciones de la integración del 2026-12-05** (orden de aplicación; se ejecuta con `php yii migrate`, respaldando antes la BD). Estado comprobado (solo lectura) el 2026-12-05:

| # | Migración | Qué hace | Estado en desarrollo |
|---|---|---|---|
| 7 | `m261204_130947_reconfigurar_cuestionario_simplificado` (de la compañera) | Deja el cuestionario general en 14 preguntas (13 + control), reutiliza/crea tipos de reporte y **desactiva** las 24 preguntas anteriores sin borrar respuestas. No reversible | **Aplicada** (14 activas, 24 inactivas) |
| 8 | `m261205_000001_agregar_sanitarios_r2` | Inserta `R2-01` y `R2-02` (planta alta del edificio R) con QR único; idempotente; no crea edificios ni toca R1 | **Pendiente de aplicar** |
| 9 | `m261205_000002_normalizar_mayusculas` | Pasa a mayúsculas los datos autorizados (§1.0); omite y avisa si hay colisiones; no reversible | **Pendiente de aplicar** (debe ir después de la 8) |

Antes de aplicar 8 y 9 en cualquier entorno: respaldo de la BD y `SANITEC_PUBLIC_BASE_URL` definida (para los QR). Después: `php yii migrate/history` y comprobar 18 sanitarios (R1: 2, R2: 2). Se probaron únicamente sobre SQLite de pruebas (§2).

**Las cuatro migraciones de la etapa anterior** (aplicadas, verificado el 2026-12-02; ya están en el commit `0951681`):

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
1. En otro entorno: `php yii migrate/new` y luego `php yii migrate` (§6, 9 migraciones en orden; las nº 8 y 9 aún no se aplican en desarrollo). Configurar `SANITEC_PUBLIC_BASE_URL` y, si se quiere descargar el QR en PNG, habilitar `extension=gd` en `php.ini`. Después ejecutar lo que falta de la guía de §3.0 con la cuenta compartida (pasos 6 a 11) y la lista de §3.1 con un usuario por rol. Probar en navegador: registrar/editar un alumno sin cuenta, crear un sanitario sin escribir QR y escanear el QR descargado, y cambiar estados de un reporte como administrador.
2. Activar el HMAC del PIN siguiendo §5.1 y, una vez verificado, retirar el PIN en texto plano en una migración posterior.
3. Diagnosticar y corregir la posible diferencia de 6 horas en fechas/horas (§4.3).
4. Corregir `LoginTest`/`LogoutTest` (definir un controlador en el entorno de prueba o proteger `_sidebar.php`).
5. Decidir si se eliminan las pantallas `alumno-horarios-ss` cuando ya no se necesiten.
6. **Credenciales de Intendencia (fuera de esta etapa):** diseñar el endpoint de lectura (identificador de credencial + sanitario, autenticación del lector), que abra/cierre `servicios`, pase a «En atención» los reportes pendientes de Intendencia del sanitario y escriba `atenciones_reportes`/`historial_reportes`; probar en BD temporal. No borrar esas tablas.
7. Decidir la política de eliminación de alumnos (§4.2) y reflejarla en reglas y pruebas.
8. Añadir pruebas automáticas: reglas de condiciones del cuestionario especial, deduplicación de reportes, permisos por rol (Functional/Cest) y migraciones sobre una BD temporal.
9. Unificar los `confirm()/alert()` restantes con `SanitecModal` cuando se levante la restricción sobre los cuestionarios.
10. Mantener la convención de archivos: UTF-8 sin BOM y finales de línea **CRLF**; `git diff --check` antes de cada commit.
11. Limpiar datos de prueba (rondas del 01/12, horarios a las 00:05, alumnos y reportes de prueba) **manualmente y con respaldo**, no por migración.
12. Evitar `php yii migrate` en producción sin respaldo previo.

## 8. Mejoras previas a la reunión (2026-12-06)

- **Acceso**: el campo de autenticación conserva `LoginForm[username]` y el lookup actual por correo; solo cambia su etiqueta a «Correo electrónico» y el placeholder. Se retiraron los enlaces públicos de registro de Inicio y del login; `site/registro` ahora responde 404 también en acceso directo. El alta administrativa continúa en `UsuariosController::actionCreate` (solo administrador). No se modificaron recuperación de contraseña, QR ni encuesta pública.
- **Estadísticas**: nueva ruta `site/estadisticas`, protegida en el servidor para rol administrador y añadida al menú bajo Dashboard. El panel existente no se sustituyó. Usa barras HTML/CSS adaptables y colores institucionales; no agrega librerías ni migraciones.
- **Fuentes consultadas**: `sanitarios.estado`; `reportes.estado`, `area_responsable` y `fecha_hora_reporte`; `rondas_programadas`, `horarios_servicio_social` y la relación `verificaciones.id_ronda`; `evaluaciones_satisfaccion`, `preguntas_satisfaccion`, `respuestas_satisfaccion` y `opciones_satisfaccion`. Consultas agregadas, sin N+1; todos los valores de fechas se parametrizan.
- **Criterios**: «Pendientes» = reportes que aún no están cerrados; el gráfico conserva por separado los cuatro estados. Ronda completada = tiene verificación o estado completado; vencida = no completada y su fecha/hora de fin ya pasó. Cumplimiento = completadas ÷ (completadas + vencidas); futuras y rondas cuyo horario sigue vigente no se consideran vencidas, y sin denominador se muestra «—». Encuestas recibidas incluye todas las versiones; promedio/distribución usa exclusivamente respuestas aplicables y numéricas de `satisfaccion_general`, relacionando pregunta y encuesta por versión. La versión 1 no tenía ese reactivo y no se usa su agregado `calificacion_general`.
- **Periodos**: hoy, semana desde lunes, mes, todos y rango personalizado; límites locales `America/Matamoros`. Fechas inválidas o invertidas se rechazan; consultas filtran con parámetros enlazados. Sanitarios activos es un total general independiente del periodo.
- **Pruebas**: `php vendor\bin\codecept run Unit EstadisticasAdministradorTest` — 8 pruebas, 33 aserciones OK. Suite completa — 106 pruebas, 100 OK y 6 fallos ya documentados antes de este cambio: `LoginTest` y `LogoutTest` fallan al renderizar `_sidebar.php` sin controlador de aplicación; cuatro casos de `AlertTest` esperan `alert-success` aunque los éxitos actuales son toast. No hubo otros fallos. `php -l` en todos los PHP modificados y `git diff --check`: OK. Pruebas sobre SQLite separado; no se consultó ni modificó la BD real.
- **Pruebas manuales pendientes**: iniciar sesión con un correo existente; abrir `/index.php?r=site/registro` y confirmar 404; como administrador crear una cuenta desde Usuarios y probar la entrada con ella; como rol no administrador abrir directamente `/index.php?r=site/estadisticas` y confirmar acceso denegado; como administrador recorrer Hoy/Esta semana/Este mes/Todos y un rango válido, comparar tarjetas/gráficas con los registros visibles, y comprobar en móvil. Para el estado sin datos, usar únicamente la base de pruebas.
- **Limitación**: la versión histórica 1 aporta el total de encuestas, pero no se presenta satisfacción para esa versión porque no hay una respuesta equivalente al reactivo actual; no se infieren ni generan valores.
