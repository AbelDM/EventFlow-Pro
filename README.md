# EventFlow Pro

**EventFlow Pro** es una plataforma empresarial de gestión de eventos para WordPress diseñada con arquitectura modular (**Core + 25 Módulos activables**), PSR-4, PHP 8.2+ y experiencia visual minimalista, moderna y Mobile-First, con paridad funcional completa respecto a **EventON 5.1.3** y su ecosistema de addons.

- **Versión actual:** `1.11.0`
- **Requisitos:** WordPress `6.4+`, PHP `8.2+`
- **Autor:** Abel Daza
- **Soporte directo por WhatsApp:** [+51 994 447 715](https://wa.me/51994447715)
- **Repositorio oficial:** https://github.com/AbelDM/EventFlow-Pro

---

## Novedades de la versión 1.11.0

- **Auspiciadores / Sponsors al costado de Organizado por en el Popup:** Cuando un evento tiene organizadores y auspiciadores/sponsors, ambos bloques se muestran emparejados **lado a lado en 2 columnas** (apilándose automáticamente en móvil), evitando que los auspiciadores queden al final del popup.
- **Texto de "Eventos sucediendo ahora" editable:** Nuevo campo en **EventFlow Pro > Ajustes > General y Apariencia** para personalizar el encabezado del banner *Live Now*, con el valor por defecto **`Eventos sucediendo ahora`**.

## Novedades de la versión 1.10.1

- **Corrección real de altura en la vista de Lista estilo EventON:** Eliminado el espacio vertical vacío de `220px` causado por `flex-basis: 220px` dentro de `.efp-top-head` (columna flex) y reforzado el reseteo de estilos de temas en `article.efp-event-item`. Ahora la caja se ajusta exactamente a su contenido sin espacio vacío, restaurando la **miniatura grande (`96×96px`)** y la **fecha destacada blanca/negra grande (`28px`)**.
- **Restaurada la barra de navegación en Ver eventos pasados (comportamiento `v1.9.0`):** Se mantienen visibles las opciones de **Mes, Año, Hoy y Ver eventos pasados** para alternar libremente entre eventos actuales y pasados.

## Novedades de la versión 1.10.0

- **Vista de eventos pasados sin navegación redundante:** Al mostrar eventos pasados (`past_only="yes"` o al activar *Ver eventos pasados*), se ocultan los controles de **Mes, Año, Hoy y Ver eventos pasados**.
- **Características y protocolos traducidos al español:** Todos los chips de características muestran su etiqueta completa en español (cambiando `Livestream` por **`Transmisión en vivo`**).
- **Cabecera del Popup más limpia:** Eliminada la fecha y hora debajo del título del popup; ahora muestra únicamente el **Título** y su **descripción/subtítulo**.
- **Nota informativa junto al botón `REGISTRARSE AQUÍ`:** Se muestra el texto *"Para participar en este evento es necesario que se registre con sus datos."* al costado del botón (personalizable desde **Ajustes > General y Apariencia**).
- **Sucediendo ahora (`Live Now`) personalizable y sin fecha/hora:** Eliminada la fecha y hora del banner superior y añadido selector de **color de fondo** con contraste automático en **Ajustes > General y Apariencia**.
- **Lista de eventos ultracompacta:** Altura vertical optimizada con miniatura de `54×54px`, badge de fecha compacto y metadatos inferiores integrados en una sola línea limpia.

## Novedades de la versión 1.9.0

- **Ampliación de imagen destacada en el Popup (Lightbox):** Haz clic sobre la imagen destacada dentro del popup o su insignia **Ampliar imagen** para verla en tamaño completo (`full`) en un visor Lightbox con botón de cierre compacto externo y cierre con `Esc`.
- **Lista de eventos más compacta y minimalista:** Altura vertical optimizada en la vista de lista con paddings más ajustados, miniatura equilibrada (`78×78px`), badge de fecha compacto y subtítulo limpio a una sola línea.
- **Botón de Inscripción (`REGISTRARSE AQUÍ`) reubicado y 100% configurable:** Ahora se muestra inmediatamente **después de Fecha y Hora** dentro del popup/EventCard, con controles dedicados en **Ajustes > Tipografía y Textos** para personalizar su **color de fondo**, **color de texto**, **tamaño (px)** y **grosor (font-weight)**.
- **Título de "Próximo evento en" en peso Normal (`400`):** En la vista *Live Now Calendar*, el título del próximo evento usa grosor `400` (Normal) para una lectura más limpia y equilibrada junto al contador.
- **Countdown del Popup más grande y notorio:** Banner hero de cuenta regresiva rediseñado dentro del popup/EventCard con fondo degradado oscuro, números grandes en negrita (`28px`) y fichas de tiempo (`Días`, `Hrs`, `Min`, `Seg`) de alto impacto visual.

## Novedades de la versión 1.8.0

- **Distribución jerárquica limpia en la lista de eventos:** Cada tarjeta organiza la información en 2 niveles claros: **arriba el título y su descripción/subtítulo**, y **abajo** (separado con línea sutil) **Evento organizado por**, modalidad (**Presencial / Virtual / Híbrido**), **FINALIZADO**, **Hora (a.m./p.m.)**, **Lugar**, categorías y **Event Countdown**.
- **Fecha destacada visible en la vista Tarjetas (`Tile / Grid`):** Ahora cada tarjeta muestra un badge de fecha de alto contraste (fondo blanco y texto negro con **Día / Mes / Año**), la fecha y horario completo (`a.m.`/`p.m.`), modalidad y ubicación.
- **Live Now Calendar estilo EventON (`happening_now="yes"`):** Cabecera en vivo con indicador pulsante **SUCEDIENDO AHORA**, listado de eventos activos al instante y tarjeta inferior **"Próximo evento en `<contador>`"** con temporizador en tiempo real (días, horas, minutos y segundos) clicable para abrir los detalles del próximo evento.

## Novedades de la versión 1.7.0

- **Fecha destacada en lista (Fondo blanco y texto negro, más grande):** El bloque de fecha en la vista de lista ahora siempre tiene fondo blanco (`#ffffff`), texto negro (`#000000`) y tipografía más grande y notoria (`28px` el día).
- **Contraste 100% automático:** Si eliges un color para el evento se aplica modo oscuro (texto blanco); si el fondo es blanco o muy claro se aplica modo claro (texto oscuro), sin necesidad de selector manual.
- **Miniatura más grande en la lista:** Imagen destacada ampliada a `96×96px` (`76×76px` en móvil) con marco y sombra sutil.
- **Etiqueta de modalidad en lista:** Cada evento muestra automáticamente su insignia de modalidad (**Presencial**, **Evento Virtual** o **Híbrido**).
- **Event Countdown configurable por evento y visible en la lista:** Nuevo checkbox **Activar Event Countdown** en la pestaña *Fecha y Recurrencia* al crear/editar un evento; al activarlo, la cuenta regresiva en tiempo real se muestra directamente en la lista de eventos y en la ficha.
- **Texto "Evento organizado por" en la lista:** Muestra en texto limpio los organizadores del evento en la lista (manteniendo los logos visuales al abrir el popup/EventCard).

## Novedades de la versión 1.6.0

- **Controles de Slider compactos y fuera del contenido:** Los botones de previo y siguiente del Slider ahora miden `30×30px` (inmunes a rellenos del tema) y se posicionan fuera de las tarjetas del carrusel (`padding: 0 42px`) para no tapar imágenes ni textos.
- **Modo de contraste Light / Dark por evento:** Nuevo selector en el metabox lateral **Color del Evento** (`Automático`, `Dark — Fondo oscuro (texto blanco)` y `Light — Fondo claro (texto oscuro)`) con vista previa en vivo. Ajusta automáticamente títulos, subtítulos, metadatos, fechas, badges y cabecera del popup según el fondo elegido.
- **Tipografía independiente para encabezados de sección del Popup:** Nuevo grupo en **Ajustes > Tipografía y Textos** para configurar **color, tamaño (px) y grosor** de *Detalle del evento*, *Fecha y Hora*, *Ubicación*, *Organizado por*, *Auspiciadores / Sponsors*, *Guardar en tu calendario* y demás secciones del popup/EventCard.

## Novedades de la versión 1.5.0

- **Miniatura primero y luego la fecha:** En la vista de lista cada evento muestra primero su miniatura de imagen destacada y a continuación el badge de fecha.
- **Fechas sin redundancia + formato `a.m.` / `p.m.`:** Si un evento inicia y termina el mismo día, muestra la fecha una sola vez seguida del rango horario con `a.m.` / `p.m.` (ej. `21/11/2026 · 07:00 a.m. – 11:00 a.m.`).
- **Buscador alineado:** Corregido el posicionamiento del ícono SVG de búsqueda dentro del cuadro de búsqueda de filtros.
- **Sin logos de organizadores en la lista:** Los logos de organizadores se muestran exclusivamente al abrir el evento (EventCard / Popup / Página individual).
- **Tipografía y Textos Configurables (`Ajustes > Tipografía y Textos`):** Configura **color, tamaño (px) y grosor** para filtros, títulos de lista, metadatos de lista, botones y popups/EventCard.
- **Color del evento aplicado al fondo de la tarjeta en lista:** El color elegido para cada evento se aplica automáticamente al fondo de su tarjeta en la lista con contraste automático (texto claro en fondos oscuros).
- **Filtro de eventos pasados corregido:** En "Ver eventos pasados" se excluyen estrictamente los eventos del mes actual (en zona horaria de WordPress) y cualquier registro sin fecha, atenuando el selector del mes actual mientras navegas eventos pasados.
- **Botón de Inscripción (`REGISTRARSE AQUÍ`) configurable:** Nueva pestaña **Inscripción / Registro** en cada evento (y opción global en Ajustes) con texto configurable para abrir un modal conectado a **Boletín WP** (o cualquier shortcode de formulario), usar el formulario integrado con control de aforo o enlazar a una URL externa.
- **Obtener direcciones multimodo:** Botón desplegable **Obtener direcciones** debajo del mapa con rutas directas para **Mejor ruta**, **En auto**, **Transporte público**, **Caminando**, **En bicicleta**, **Waze** y **OpenStreetMap**.

## Novedades de la versión 1.4.0

- **Mapa Interactivo Leaflet (OpenStreetMap) directo al crear/editar cada evento:** Nueva pestaña **Ubicación (Mapa)** en el editor de eventos con buscador de direcciones Nominatim (ej. Lima, Perú), puntero arrastrable y clic directo en el mapa para fijar la **latitud y longitud exactas** de cada evento.
- **Color distintivo por evento estilo EventON:** Nuevo metabox lateral **Color del Evento** con paleta de 16 colores predefinidos, selector libre y vista previa hexadecimal en vivo.
- **Filtro mensual exacto en vista de lista:** Corregido el filtrado inicial en vista de lista (`list`) y tarjetas (`tile`) para mostrar estrictamente los eventos del mes seleccionado (por ejemplo, en Diciembre solo eventos de Diciembre).
- **Organizadores y Auspiciadores ilimitados + Tamaño de logo configurable:** Corregido el repetidor para agregar más de 2 organizadores y auspiciadores sin límite, con vista previa inmediata y tamaño de logo más grande y configurable (`36–140px`, por defecto `64px`) en **Ajustes > General y Apariencia**.
- **Popup y EventCard completos con íconos SVG:** Cada sección muestra su ícono y encabezado claro: **Detalle del evento**, **Fecha y Hora**, **Ubicación con mapa interactivo Leaflet**, **Organizado por**, **Auspiciadores / Sponsors**, **Información adicional**, **Características y Protocolos**, **Preguntas frecuentes** y **Guardar en tu calendario**.
- **Miniatura de imagen destacada en lista garantizada:** Auto-sincronización de bloques en el Diseñador Card para que todos los eventos en la lista muestren siempre su miniatura de imagen destacada (`64×64px`), incluso al actualizar desde versiones anteriores.
- **Botones de mes anterior/siguiente estilizados:** Flechas compactas (`28×28px`) resistentes a estilos de temas de WordPress.
- **Limpieza de módulos:** Eliminadas las opciones de **Mapa de Asientos (Seat Map)** y **Guardar en Favoritos (Wishlist)** del panel y frontend.

## Novedades de la versión 1.3.0

- **Logos de Organizadores y Sponsors desde Medios (Visuales, no texto):**
  - Al agregar o editar un **Organizador** o **Proveedor/Sponsor**, ahora puedes subir o elegir su logo directamente desde la **Librería de Medios de WordPress** (`wp.media`) con vista previa en tiempo real.
  - Al crear/editar un evento, nueva pestaña **"Organizadores y Sponsors"** para cargar logos de organizadores y patrocinadores específicos del evento.
  - En los detalles visuales de cada evento (EventCard y EventTop) los organizadores y sponsors se muestran como **cuadrículas visuales de logos** clicables en lugar de texto plano.
- **Eventos Sucediendo Ahora (`happening_now="yes"`):** Nueva opción en el **Generador Interactivo de Shortcodes** y en **WPBakery Page Builder** para mostrar exclusivamente los eventos activos en el día y hora actuales.
- **Filtros Estéticos estilo EventON + Visibilidad Configurable:**
  - Barra de filtros rediseñada con buscador estilizado, botón desplegable de filtros avanzados y píldoras de color por categoría.
  - Nueva sección en **EventFlow Pro > Ajustes > General y Apariencia > Filtros Visibles en el Calendario** para elegir individualmente qué filtros se muestran u ocultan (Buscador, Categoría, Ubicación, Organizador, Precio, Rango Temporal, Orden y Píldoras de color).
- **Vista de Lista con Imagen Destacada y Fondo con Contraste Automático:**
  - Muestra la imagen destacada del evento en la vista de lista (`list_show_featured_image`).
  - Permite configurar un color de fondo para las tarjetas en lista (o usar el color propio de cada evento) y calcula automáticamente la luminancia para aplicar **texto claro sobre fondos oscuros** y texto oscuro sobre fondos claros.
- **Etiqueta `FINALIZADO`:** Todo evento cuya fecha/hora configurada ya pasó muestra automáticamente la insignia roja **`FINALIZADO`** en la lista y en el popup/modal.
- **Vista más ancha:** Contenedor principal ampliado a `1380px` (`width: 100%`) y modal ampliado a `860px` para aprovechar mejor pantallas modernas.
- **Fechas en orden Día / Mes / Año (`DD/MM/YYYY`):** Unificado en el popup/modal, badges de fecha (con año visible), EventCard, vista individual, slider, mapa y botón de hora local (`Intl.DateTimeFormat`).
- **Selector de Ubicación en Mapa OpenStreetMap (Leaflet):** Mapa interactivo con **puntero arrastrable**, clic directo para fijar coordenadas, sincronización manual de latitud/longitud y buscador de direcciones integrado mediante **Nominatim (OpenStreetMap)**.
- **Opción "Ver eventos pasados" (Mes anterior hacia atrás):** Botón dedicado en la barra del calendario y parámetro `past_only="yes"` que filtra estrictamente los eventos finalizados desde el mes anterior hacia atrás (por ejemplo, en Diciembre muestra de Noviembre hacia atrás).

## Novedades de la versión 1.2.0

- **Popups y Lightboxes optimizados:** El botón de cerrar (`×`) de todos los modales (EventCard Modal, Mapa ampliado, Galería Lightbox y Quickly Editor) ahora se muestra **fuera de la ventana emergente y en formato compacto (`26px`)**, evitando tapar títulos o contenido.
- **Hub de Addons estilo EventON:** Nuevo panel **EventFlow Pro > Addons** con resumen de addons activos, estado de licencia Pro incluida, versión por addon, botones de acceso rápido y filtros instantáneos por categoría.
- **Configuración dedicada para la Página de un Solo Evento (`Ajustes > Página de Evento`):** Selección de diseño (`Dos columnas con barra lateral`, `Tarjeta moderna`, `Minimalista`), ancho máximo configurable, cabecera Hero con degradado del color del evento, botón "Volver al calendario", botones de compartir (WhatsApp, Facebook, X, LinkedIn), ocultar título del tema y soporte opcional de comentarios.
- **Integración nativa con WPBakery Page Builder (`vc_map`):** Incluye 3 elementos nativos bajo la categoría **EventFlow Pro** (*EventFlow Pro — Calendario*, *EventFlow Pro — Contadores* y *EventFlow Pro — Enviar Evento*) con selectores dinámicos de categorías, ubicaciones, organizadores, vistas y filtros.

## Novedades de la versión 1.1.0 (Paridad EventON 5.1.3)

- **Multi-AI Assist & Registro de Uso (AI Usage Data):** Conexión simultánea a **OpenAI, Google Gemini, Anthropic Claude, Groq, OpenRouter y Ollama/Custom**, con almacenamiento seguro de API Keys (nunca impresas en HTML) y tabla de consumo en `EventFlow Pro > Ajustes > Webhooks e IA`.
- **Traductor con IA en 1 clic:** Traduce todas las cadenas de un idioma (`L1`, `L2`, `L3`) automáticamente con IA, más botones para limpiar cadenas y saltar a la siguiente cadena.
- **Webhooks salientes firmados (HMAC-SHA256):** Disparadores automáticos al publicar/actualizar eventos, confirmar RSVP, emitir tickets o registrar check-in QR, con historial de entregas.
- **Campos Personalizados con Archivos Adjuntos y Visibilidad Temporal:** Agrega texto, enlaces o archivos descargables (PDF/brochures) visibles siempre, antes, durante o después del evento, o solo para usuarios conectados.
- **Ubicaciones con Picker de Mapa Interactivo + Teléfonos clicables (`tel:`):** Captura latitud y longitud haciendo clic directamente sobre OpenStreetMap (Leaflet.js) al crear/editar ubicaciones, y muestra teléfonos clicables para ubicaciones, organizadores y proveedores.
- **EventTop y EventCard mejorados:**
  - Color de texto personalizado para EventTop y miniatura dedicada (`EventTop Thumb`).
  - Duración calculada automáticamente (`2h 30m`, `3d`) en EventTop y EventCard.
  - **Check-in Time** (hora de apertura de puertas) en el bloque de horario.
  - Carga automática de la hora local del visitante (`Intl.DateTimeFormat`).
  - Botón **Ampliar mapa en pantalla completa** (Lightbox) en la tarjeta del evento.
  - Bloque **Proveedores / Sponsors (Vendors)** y etiquetas de categoría en EventCard, con íconos en EventTop.
  - Filtros de categoría con **pills codificados por color** y ordenamiento por fecha/hora de inicio o **fin** (`orderby="end_ts"`).
- **Nuevo Shortcode Dinámico `[eventflow_data]`:** Contadores en tiempo real de eventos totales, próximos, pasados, destacados, por categoría, RSVPs y tickets.
- **Buscador instantáneo en Ajustes** y **limpieza automática de eventos pasados** configurable por días.
- **Endurecimiento de seguridad:** Garantiza que borradores, privados y eventos excluidos (`exclude_ids`) nunca se expongan a invitados, manteniendo visibles los eventos cancelados con su etiqueta.

---

## Ecosistema Modular (25 Módulos Activables)

Activa o desactiva cada módulo desde **EventFlow Pro > Addons** para mantener el máximo rendimiento:

| Categoría | Módulos incluidos |
| :--- | :--- |
| **Vistas Avanzadas (8)** | `FullCal` (mensual), `Daily View`, `Weekly View`, `Yearly View`, `Tile / Grid`, `Event Lists Extended`, `Event Slider`, `Events Map` (Leaflet/OSM y Google Maps con clusters numéricos) |
| **Ticketing y Check-in (5)** | `Event Tickets` (WooCommerce), `Bookings` (franjas horarias con cupo atómico), `Dynamic Pricing` (Early Bird y descuento por rol), `PDFer & QR` (tickets PDF 1.4 nativos + email), `Check-ins App` (escáner QR con cámara y manual) |
| **RSVP y Comunidad (6)** | `RSVP Events`, `RSVP Waitlist`, `RSVP Invitees`, `RSVP Points`, `Action User` (envío frontend con moderación), `Event Polls` |
| **Contenido y Productividad (5)** | `Speakers & Schedule`, `Event Photos Plus` (galería Lightbox), `Filters Plus` (búsqueda AJAX + pills de color + visibilidad configurable), `Event Countdown`, `Quickly Editor` (modal en barra superior WP) |
| **Inteligencia Artificial (1)** | `AI Assist Multi-API` (títulos, descripciones, FAQs, copy social y traductor IA) |

---

## Shortcodes, Gutenberg y WPBakery

- **Bloque Gutenberg nativo:** `EventFlow Pro Calendar` (`eventflow-pro/calendar`).
- **WPBakery Page Builder:** 3 elementos nativos en la categoría **EventFlow Pro**.
- **Calendario principal:**
  ```text
  [eventflow_calendar view="list" lang="L1" limit="10" filters="yes" orderby="start_ts" order="ASC" hide_past="no" featured_only="no" happening_now="no" past_only="no" exclude_ids=""]
  ```
  - Vistas disponibles: `list`, `fullcal`, `weekly`, `daily`, `yearly`, `tile`, `slider`, `map`.
  - `happening_now="yes"`: muestra solo eventos sucediendo en el día y hora actuales.
  - `past_only="yes"`: muestra solo eventos pasados desde el mes anterior hacia atrás.
- **Contadores dinámicos:**
  ```text
  [eventflow_data type="upcoming_count"]
  [eventflow_data type="category_count" category="conferencias"]
  [eventflow_data type="rsvp_count"]
  ```
  Tipos: `total_events`, `upcoming_count`, `past_count`, `featured_count`, `category_count`, `rsvp_count`, `tickets_count`.
- **Envío de eventos por usuarios:** `[eventflow_submit_event require_login="yes" auto_publish="no"]`
- **Puntos de asistencia RSVP:** `[eventflow_my_points]`
- **Cuenta regresiva:** `[eventflow_countdown id="123"]`

---

## REST API v1 (Headless / Apps Móviles)

- `GET /wp-json/eventflow/v1/events` — Listado paginado y filtrable.
- `GET /wp-json/eventflow/v1/events/{id}` — Detalle completo (instancias recurrentes, ubicación, organizadores, sponsors, ponentes, agenda, FAQs).
- `POST /wp-json/eventflow/v1/events` — Creación autenticada de eventos.
- `POST /wp-json/eventflow/v1/rsvp` — Registro RSVP desde apps externas.
- `POST /wp-json/eventflow/v1/checkin` — Validación y check-in QR autenticado.

---

## Instalación y Actualizaciones Automáticas

1. Descarga el paquete instalable desde:
   https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/eventflow-pro/eventflow-pro-1.11.0.zip
2. Súbelo en **WordPress > Plugins > Añadir nuevo > Subir plugin** y actívalo.
3. El actualizador integrado (`includes/Core/Updater.php`) consulta automáticamente:
   `https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/eventflow-pro/info.json`
4. Puedes comprobar nuevas versiones manualmente en cualquier momento con el botón **"Buscar actualizaciones"** en la fila del plugin o en **EventFlow Pro > Ajustes > Actualizaciones**.

---

## Plantillas Sobreescribibles

Copia cualquier archivo de `eventflow-pro/templates/` dentro de tu tema en `tu-tema/eventflow-pro/` para personalizar el marcado sin perder cambios en futuras actualizaciones.

---

## Autor y Soporte Técnico

Desarrollado por **Abel Daza**.  
Soporte directo por WhatsApp: **+51 994 447 715** → https://wa.me/51994447715
