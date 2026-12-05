# Modo sin conexión (Offline First)

Rincón Ganadero funciona en potreros sin señal. Se descarga cada finca al dispositivo, se registra sin internet y todo se sincroniza solo al volver la conexión.

## Cómo se usa

1. Con internet, abre el indicador de conexión (barra superior) y pulsa **Descargar** en la finca. Se guardan en el teléfono:
   - los animales, potreros, puntos del mapa y el historial de 400 días;
   - las pantallas de registro;
   - el mapa satelital de la finca;
   - las fotos de los animales.
2. Abre **Modo campo (sin conexión)** en el menú. Desde ahí, sin internet, puedes:
   - consultar animales;
   - registrar animales, pesajes, vacunas, tratamientos y desparasitaciones, eventos reproductivos, cambios de potrero y fotos;
   - editar fichas;
   - usar el mapa con GPS.
3. También funcionan sin conexión, si se abrieron antes con internet, estos formularios del sitio:
   - bitácora, pesajes y leche;
   - alta y edición de animales;
   - reproducción y movimientos;
   - gastos e ingresos.
4. El indicador muestra el estado: **En línea**, **Sin conexión**, **Sincronizando**, **Pendiente** o **Revisar** (errores y conflictos). El panel muestra:
   - pendientes, fotos por subir y errores;
   - la última sincronización;
   - el espacio usado.

## Cómo funciona

| Pieza | Archivo |
| --- | --- |
| Base local (Dexie / IndexedDB) | `resources/js/offline/db.js` |
| Cola, envío, descarga, panel | `resources/js/offline-sync.js` |
| Modo campo (vistas locales) | `resources/js/offline/field-app.js` |
| Mapa sin conexión, GPS y dibujo | `resources/js/offline/field-map.js` |
| Service worker (caché, Background Sync) | `public/service-worker.js` |
| Reenvío seguro en el servidor | `app/Http/Middleware/ReplayOfflineOperation.php` |
| Descarga por finca | `app/Services/OfflineSnapshotService.php` (`GET /offline/snapshot`) |
| Historial y conflictos | tabla `offline_sync_operations`, `GET /offline/operations` |

### Sincronización

- **Reenvío del formulario.** Cada registro sin conexión es el formulario tal cual, con las fotos comprimidas a un máximo de 1600 px en JPEG. Al volver la conexión se envía a **la misma ruta de siempre** con estas cabeceras:
  - `X-Offline-Operation` (UUID);
  - `X-Offline-Device`;
  - `X-Offline-Farm`;
  - `X-Offline-Captured-At`.

  Así se reutilizan los controladores, validaciones y permisos existentes; no hay una segunda lógica de negocio.
- **Sin duplicados.** El UUID es la llave de `offline_sync_operations` y la operación corre en una transacción junto con ese registro, así que un reintento nunca se aplica dos veces. Si el servidor falla (error 5xx), se deshace y se reintenta.
- **Aislamiento por finca.** El servidor revisa que el usuario siga teniendo acceso a la finca y que el animal, el potrero o la finca del registro sean los mismos con que se capturó. Si no, lo rechaza con el estado `denied`.
- **Rutas permitidas.** Solo las rutas de `ReplayOfflineOperation::ROUTES` aceptan operaciones sin conexión. Las acciones de borrado, por ejemplo, se rechazan.
- **Registros que dependen de un animal nuevo.** Un animal creado sin conexión recibe un id temporal `tmp-…`. Sus pesajes y vacunas esperan a que el animal exista en el servidor y luego usan el id real.
- **Cuándo se sincroniza:**
  - al abrir la app;
  - al volver a la pestaña;
  - al recuperar la conexión;
  - con el botón manual;
  - con un latido cada 2 minutos (20 s sin conexión), con reintentos con espera creciente;
  - con Background Sync donde el navegador lo soporte (Chrome y Android), aunque la app esté cerrada.

### Conflictos

- **Registros nuevos** (pesajes, vacunas, eventos, movimientos, fotos, puntos del mapa): nunca chocan, porque cada uno tiene su UUID.
- **Ediciones de la ficha del animal:**
  - el dispositivo envía el valor original de cada campo que cambió;
  - si otro dispositivo cambió **el mismo campo**, la operación queda en **conflicto**. En el panel se ven el valor del servidor y el del dispositivo, con dos opciones: **Conservar servidor** o **Aplicar mis cambios**;
  - aplicar los cambios del dispositivo pasa por los mismos permisos del usuario;
  - los campos que el dispositivo no tocó conservan el valor actual del servidor (fusión);
  - la versión descartada queda guardada en `offline_sync_operations`.
- **Historial de cambios:** el registro de actividad (spatie/activitylog) sigue anotando cada cambio.

### Descarga incremental

- **Primera descarga:** se baja la finca completa. Después se descarga completa una vez al día.
- **Descargas siguientes:** solo lo que cambió desde la última (`since`), más la lista de ids vigentes.
- **Borrados:** con esa lista el dispositivo borra animales vendidos, trasladados o eliminados. Si el usuario pierde acceso a una finca, su copia local se borra.

### Mapa sin conexión

- **Fondo:** teselas Sentinel-2 2016 (EOX, licencia **CC BY 4.0**, que permite guardarlas). Se descarga solo el recuadro de la finca, de zoom 12 a 15 (máximo 1500 teselas).
- **Elementos sobre el mapa:** linderos, potreros y puntos viajan como vectores y se ven nítidos a cualquier zoom.
- **Herramientas:**
  - ubicación GPS;
  - medir distancias, áreas y perímetros;
  - marcar bebederos, corrales, cercas o caminos;
  - redibujar potreros.

  Los cambios del mapa quedan en la cola como cualquier otro registro.
- **Fondo nítido en línea:** la capa Esri World Imagery (`ESRI_API_KEY`) solo se usa con conexión. Su licencia no permite guardarla para uso sin conexión.

### Seguridad y privacidad

- **Datos que se guardan en IndexedDB:**
  - solo datos del hato que el usuario ya puede ver;
  - nunca contraseñas, tokens ni la sesión;
  - nunca el token CSRF (se pide fresco a `/offline/status` antes de enviar).
- **Identificador del dispositivo:** es anónimo (`dev-<uuid>`).
- **Varios usuarios en el mismo dispositivo:** la cola es por usuario. Cada usuario solo envía sus propios registros, y el servidor valida que la operación sea suya.
- **Cierre de sesión:** se borra la caché de páginas. Los registros pendientes se conservan para enviarlos con ese mismo usuario.

### Rendimiento

- **Carga bajo demanda:** el modo campo (7 KB) y su mapa (4 KB, gzip) se cargan solo al abrirlos.
- **Descargas livianas:** la descarga por finca solo trae los campos necesarios.
- **Archivos de la app:** el service worker precarga el build de Vite y borra los archivos de builds anteriores.
- **Navegación con mala señal:** si la página no responde en 6 s y hay copia guardada, se muestra la copia.
- **Almacenamiento:** se pide almacenamiento persistente y se avisa cuando el navegador supera el 80 % de su cuota.

## Pruebas

Las pruebas automáticas están en `tests/Feature/OfflineReplayTest.php`. Cubren:

- sin duplicados;
- finca equivocada;
- usuario sin acceso;
- datos inválidos;
- rutas no permitidas;
- animal nuevo con su id;
- fusión y conflicto con resolución;
- descarga completa e incremental;
- potrero dibujado sin conexión.

La versión anterior del modo offline (`OfflineSyncControllerTest`) se conserva por compatibilidad.

Verificado en navegador de escritorio (Chromium), con el servidor apagado:

- se registraron un animal nuevo, un pesaje sobre ese animal, un pesaje, una vacuna, un cambio de potrero y una edición;
- al volver el servidor se sincronizaron solos, sin duplicados;
- el conflicto entre dos equipos se mostró y se resolvió.

Pendiente de probar en un teléfono Android real:

- el service worker;
- cerrar y reabrir la app sin conexión;
- Background Sync;
- la cámara.
