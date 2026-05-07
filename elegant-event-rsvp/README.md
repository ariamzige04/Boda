# Elegant Event RSVP 1.8.3

Plugin para WordPress compatible con Divi para gestionar confirmaciones de asistencia con enfoque profesional, seguro y escalable.

## Novedades de esta versión

- Flujo de administración más simple: la captura se concentra en **Invitaciones**.
- El código del enlace se propone automáticamente, pero sigue editable antes de guardar.
- El nombre del invitado o grupo, el PDF específico y las notas internas se muestran claramente como opcionales.
- El token del enlace seguro se crea automáticamente y se conserva al editar para no romper enlaces ya compartidos.
- Se retiraron correo y teléfono de la asignación de personas para mantener la captura más simple.
- El listado de enlaces centraliza todo en un modal de **Compartir** con página, PDF, WhatsApp y versión protegida opcional.
- La pestaña **Respuestas** incluye el filtro **No ha contestado** y recuerda el último evento filtrado por usuario.
- Se conserva compatibilidad con datos existentes: eventos, respuestas, enlaces e invitados ya guardados.

## Shortcode

```txt
[elegant_event_rsvp event="boda-paola-jahziel"]
```

## Notas de actualización

Esta versión agrega una columna no destructiva para controlar si los invitados asignados se muestran en el formulario. No elimina registros existentes. Las funciones técnicas antiguas se conservan internamente para compatibilidad, pero la interfaz principal queda simplificada.
