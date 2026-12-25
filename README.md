# EventFlow Pro

Plugin empresarial de gestión de eventos para WordPress con arquitectura modular **Core + 27 Módulos activables**, vistas avanzadas, ticketing WooCommerce, reservas por franjas horarias, mapa de asientos, tickets PDF + QR, escáner Check-in en vivo, sistema RSVP + lista de espera, comunidad, REST API v1, SEO Schema.org JSON-LD, asistente IA y auto-actualizaciones desde GitHub.

- **Versión:** 1.0.0
- **Requisitos:** WordPress 6.4+, PHP 8.2+
- **Autor:** Abel Daza
- **Soporte por WhatsApp:** [+51 994 447 715](https://wa.me/51994447715)

## Shortcodes Principales

- `[eventflow_calendar view="list" lang="L1" limit="10" filters="yes"]` — Calendario principal (vistas: `list`, `fullcal`, `weekly`, `daily`, `yearly`, `tile`, `slider`, `map`).
- `[eventflow_submit_event]` — Formulario frontend de envío de eventos con moderación (*Action User*).
- `[eventflow_wishlist]` — Eventos guardados por el usuario.
- `[eventflow_my_points]` — Historial y saldo de puntos de asistencia RSVP.
- `[eventflow_countdown id="123"]` — Cuenta regresiva en tiempo real para un evento.

## REST API v1

- `GET /wp-json/eventflow/v1/events`
- `GET /wp-json/eventflow/v1/events/{id}`
- `POST /wp-json/eventflow/v1/events`
- `POST /wp-json/eventflow/v1/rsvp`
- `POST /wp-json/eventflow/v1/checkin`

## Actualizaciones Automáticas

El plugin verifica automáticamente nuevas versiones desde:
`https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/eventflow-pro/info.json`
