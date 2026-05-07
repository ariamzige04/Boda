
=== Elegant Event RSVP ===
Contributors: customdevelopment
Tags: event, rsvp, wedding, invitation, pdf
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.8.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Elegant Event RSVP helps site owners manage event confirmations, invitation links, guest lists, protected PDFs and admin notifications.

== Description ==

Features included in this package:

* Multi-event RSVP administration.
* Invitation links by event.
* Guest list administration.
* Protected PDF serving.
* Admin notifications.
* reCAPTCHA v3 support.
* Restricted event-manager users for couples or wedding owners.
* Improved validation for CSV and PDF uploads.
* Cleaner uninstall and privacy integration.

== Installation ==

1. Upload the plugin ZIP from Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Create an event and configure invitation links.
4. Place the `[elegant_event_rsvp]` shortcode on the target page.

== Changelog ==

= 1.8.3 =
- Mejora responsive del panel administrativo en móviles.
- Renombre visual de “Enlaces e invitaciones” a “Invitaciones”.

= 1.8.2 =
* Added a per-invite option to show or hide assigned guests on the public RSVP form.
* Simplified assigned-person fields by removing email and phone inputs from the invite roster.
* Centralized page/PDF/secure/WhatsApp sharing actions into a modal with close controls.
* Added a safer fixed-position share modal so it is not clipped by admin containers.
* Added optional companion name fields in the public form for unnamed companion slots.
* Added a clearer PDF base event block explaining the embedded confirmation link.
* Remembered the last selected event filter in Responses per admin user.

= 1.6.3 =
* Restaurada la incrustación del enlace importante dentro del PDF usando un estampado incremental en PHP puro, compatible con hosting compartido.
* Se genera un PDF clicable en caché sin depender de Python ni de binarios externos del servidor.
* Se mantienen encabezados y depuración controlada para diagnosticar fallos más rápido en IONOS y servidores similares.

= 1.6.1 =
* Fixed shared reusable invite logic so general links can be edited without erroneous per-device blocking.
* Moved per-device shared-link lock feedback to client-side to avoid cached false positives across devices.
* Kept server-side duplicate protection for shared single-use links.

= 1.6.0 =
* Added CSV export for invites and guests.
* Added downloadable example CSVs inside the admin importer.
* Expanded admin layout for desktop tables.
* Reduced Plugin Check issues and aligned more queries with identifier placeholders.

= 1.5.0 =
* Hardened admin and file upload validation.
* Added restricted event-manager users for couples.
* Added uninstall handling and privacy support.
* Improved permissions and event scoping.
* Removed server-dependent PDF stamping runtime.
