# XEA members in Captación, Instagram link and contact button (1.121.0)

Base: origin/main bf72cb7 (1.120.1 stable). Branch feature/1.121.0-xea-instagram, worktree wt/anpa-1120m.
Production load of the XEA list happens only after release and with the user's go.

## Specs

- S1 (user): "Engade en captación da web en producción os datos dos socios de xea: https://www.xuntanzadeempresariosdeames.gal/asociados/"
  - Decision (user): add an «Importar CSV» button in Captación (preview + duplicate warning); the parent prepares the CSV; the user uploads it in production.
  - Decision (user): store all public data: name, category, phone, email, web, Instagram, and in the notes the activity, the short description and «Fonte: XEA» with the link.
- S1b (user, L4): "impedir que se incorporen filas duplicadas e que de un erro se intentan dar de alta un establecemento co mesmo correo dun colaborador xa dado de alta. Se está en captación editase os datos anteriores tras confirmación da xunta directiva."
  - Parent reading: in the import, a row matching an existing shop (email or name) or a verified application is an error and can never be imported; a row repeated inside the file is an error (the first one counts); a row matching an existing captación contact is never created again: the preview offers «Actualizar o contacto existente» (unticked, showing what changes) and only when the junta ticks it and confirms is that contact updated (non-empty incoming values replace, estado and history kept).
  - Creating a shop or a contact with the email of an existing shop gives a clear Galician error and stores nothing (admin direct registration, pasar a colaborador, approving an application, manual contact form).
- S2 (user): "engade para as empresas poder incluir ademáis un enlace a instagram opcional."
  - Optional Instagram link for shops: in the public «Quero colaborar» form, the shop panel profile (moderated proposal like the other fields) and the contact/captación record. Accept a full https URL on instagram.com or an @handle, stored normalised as https://www.instagram.com/<handle>/.
- S3 (user): "Modifica as ofertas para que teña un botón, que sexa un icono, no que ver os datos de contacto así como o enlace de instagram."
  - Decision (user): the icon button reveals phone, address, email, web and Instagram.
  - Parent decision: phone, address and email were made private in 1.120.0 at the user's request, so each is shown only if the shop marks it public in its panel (new options, off by default; the admin can set them too). Web and Instagram are always shown when present.
  - Accessible: a real <button> with aria-label and aria-expanded, revealing a panel (no JS: details/summary or always-visible fallback).

## Tasks

- T1 S2, S3 — schema 1.7.0: comercios.instagram + publicar_telefono/enderezo/email flags; solicitudes.instagram; contactos.instagram + web; backup/purge; validation (limpar_*), proposal fields, admin, panel, form. Route: worker A. Commit: db8cdd5 (done)
- T2 S3 — public card contact icon button (directory page, REST publicas, member-area card if feasible) honouring the flags; tests. Route: worker A (same unit as T1, depends on it). Commit: db8cdd5 (done)
- T3 S1 — «Importar CSV» in Captación: upload, preview with category mapping and duplicates, confirm import; tests. Route: worker B. Commit: db8cdd5 (done)
- T4 S1 — prepare xea-socios CSV mapped to plugin categories. Route: parent. Commit: n/a — done: Nextcloud output/xea/XEA-socios-captacion.csv, 104 rows
- T5 — merge, version 1.121.0, CHANGELOG/help, PHPUnit, LXC 103 batteries + screenshots, release beta. Route: parent. Commit: db8cdd5 + metadata (done: v1.121.0 beta)
- T6 S1 — load CSV in production (user, or parent with access). Route: user.

## Log

- L1 (user, 2026-12-02): "Engade en captación da web en producción os datos dos socios de xea: https://www.xuntanzadeempresariosdeames.gal/asociados/ engade para as empresas poder incluir ademáis un enlace a instagram opcional. Modifica as ofertas para que teña un botón, que sexa un icono, no que ver os datos de contacto así como o enlace de instagram. Planificao e cando o teñas claro aplicao."
- L2 (user answers): import = «Botón Importar CSV na Captación»; contact icon shows Teléfono, Enderezo, Correo, Web e Instagram; XEA data = «Todo o público».
- L4 (user, 2026-12-02): "impedir que se incorporen filas duplicadas e que de un erro se intentan dar de alta un establecemento co mesmo correo dun colaborador xa dado de alta. Se está en captación editase os datos anteriores tras confirmación da xunta directiva." → S1b added; T3 reopened; shop-email uniqueness check added.
- L3 (evidence): XEA site uses the TeamPress plugin; full list via admin-ajax action extp_loadmore, 11 pages → 104 members (102 phone, 68 email, 97 Instagram, 95 Facebook, 48 web, 76 distinct activity texts).

- L5 (evidence, 2026-12-02): suite 2328 green. LXC 103 (rolled back to 1.109.0 by the user) upgraded to 1.121.0: schema 1.7.0 with all new columns; backup-v9 115/0, menu 41, modulos 92, gardar 27, asistente 108, paso1 57, paso2 27, colab-proba 77, acceso 88, acordo-fabrica 15, captacion 105, curso 52, difusion 43; paso3 33/3 and acordo-papel 23/1 are the known outdated checks. Real XEA import through the plugin path: 1st pass 104 created (0 errors), 2nd pass 104 «sen cambios», 0 created. Browser: contact button desktop and 375 px, import preview. First CSV had Instagram links shifted between members (parser bug) — regenerated and verified.
- L6: v1.121.0 published as beta (zip sha256 215e25db…); details-prerelease → 1.121.0; stable stays 1.120.1.
