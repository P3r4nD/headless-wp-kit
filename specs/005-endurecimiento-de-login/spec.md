---
estado: propuesta
actualizado: 2026-12-13
---

# Spec 005 — Endurecimiento del login

Estado: propuesta (2026-12-13). Pendiente de aprobación del propietario.

## 1. Contexto y objetivo

Con el control de acceso de la spec 004, `wp-login.php` queda como la única
puerta anónima del CMS. WordPress, por defecto:

- distingue entre «usuario no registrado» y «contraseña incorrecta», lo que
  permite enumerar cuentas;
- no limita los intentos fallidos;
- expone `wp-signup.php` aunque el registro esté cerrado;
- permite enumerar autores con `?author=N`.

El objetivo es reducir el riesgo de fuerza bruta y de enumeración en el login
sin depender de servicios externos, sin captcha y sin doble factor.

## 2. Usuarios

- **Administrador del sitio:** activa el endurecimiento y ajusta los umbrales.
- **Editor:** inicia sesión con un mensaje claro aunque genérico.
- **Auditor:** comprueba bloqueos y umbrales sin ver credenciales.
- **Atacante:** escenario de amenaza que motiva la spec.

## 3. Historias de usuario

- **HU-1.** Como administrador, quiero que un intento fallido no revele si el
  usuario existe.
- **HU-2.** Como administrador, quiero que los intentos repetidos se frenen
  durante un tiempo.
- **HU-3.** Como administrador, quiero que el registro y la inscripción estén
  cerrados.
- **HU-4.** Como editor, quiero un mensaje comprensible cuando me bloqueo, no un
  error técnico.
- **HU-5.** Como auditor, quiero ver cuándo y desde dónde hubo bloqueos, sin
  contraseñas ni nombres de usuario intentados.

## 4. Definiciones

- **Intento fallido:** autenticación por el formulario de login que no prospera.
- **Umbral:** número de intentos fallidos permitidos en una ventana.
- **Bloqueo:** periodo durante el cual se rechaza el login aunque la contraseña
  sea correcta.
- **Contador:** registro temporal por IP y por nombre de usuario.
- **Application password:** credencial de máquina que no pasa por el formulario;
  queda fuera del límite.

## 5. Requisitos funcionales

- **RF-1.** El kit expone la feature `login_hardening`, activa en el perfil
  `core`, con un ajuste `login_hardening` por defecto `off`.
- **RF-2.** Con el endurecimiento activo, un usuario inexistente y una
  contraseña incorrecta producen **el mismo mensaje**.
- **RF-3.** Los mensajes de campo vacío o de formulario incompleto se mantienen:
  no son enumeración.
- **RF-4.** Tras superar el umbral de intentos fallidos, el login se rechaza
  durante el tiempo de bloqueo configurado, incluso con la contraseña correcta.
- **RF-5.** El umbral se evalúa por IP y por nombre de usuario; se bloquea si
  cualquiera de los dos contadores lo supera.
- **RF-6.** Un login correcto limpia los contadores de esa IP y de ese usuario.
- **RF-7.** El bloqueo devuelve un mensaje genérico con el tiempo restante, sin
  indicar qué contador lo disparó.
- **RF-8.** Las application passwords y las sesiones por cookie no cuentan como
  intentos ni quedan bloqueadas.
- **RF-9.** No se guardan contraseñas ni el nombre de usuario intentado; solo
  contadores con clave derivada.
- **RF-10.** Con el endurecimiento activo, `?author=N` en la web pública
  devuelve 404.
- **RF-11.** `wp-signup.php` y `wp-registration.php` devuelven 404.
- **RF-12.** Si `users_can_register` está activo, el panel muestra un aviso; el
  kit no cambia esa opción.
- **RF-13.** El panel permite ajustar intentos, ventana y duración del bloqueo,
  y muestra la IP de cliente detectada para diagnosticar proxys.
- **RF-14.** Los bloqueos se registran en auditoría con IP, contador y duración,
  sin credenciales.
- **RF-15.** Con el endurecimiento desactivado, el comportamiento es el de la
  versión anterior.
- **RF-16.** `uninstall.php` no deja contadores permanentes.

## 6. Requisitos no funcionales

- **RNF-1.** Seguridad: mensajes genéricos, sin enumeración, sin credenciales en
  logs ni en base de datos.
- **RNF-2.** Compatibilidad: desactivado por defecto; el login, el restablecer
  contraseña y las application passwords no cambian cuando está apagado.
- **RNF-3.** Rendimiento: como máximo dos lecturas de transitorios por intento.
- **RNF-4.** i18n: cadenas en inglés con `__()` y traducción al español.
- **RNF-5.** Tests: mensajes, umbral, bloqueo, limpieza y exclusión de
  application passwords.

## 7. Casos límite

- Varios usuarios detrás de la misma IP (oficina, NAT, proxy inverso).
- Proxy que no reenvía la IP real: todos comparten `127.0.0.1` y el límite por
  IP bloquea a todo el mundo. El panel debe avisarlo.
- Usuario inexistente repetido: cuenta para el contador de IP y para el de ese
  nombre.
- Ataque distribuido a una sola cuenta: lo frena el contador por usuario.
- Login correcto justo al expirar la ventana.
- Restablecer contraseña y registro: fuera del contador en v1.
- XML-RPC: no depende de esta spec; lo cierra la 004.
- Aplicación con application password que falla repetidamente: no se bloquea.
- Caché de objetos que pierde transitorios: el contador se reinicia.

## 8. Fuera de alcance

- Doble factor, captcha y servicios externos.
- Restablecer contraseña y registro dentro del contador.
- Listas de IP, allowlists y geoip.
- Política de contraseñas y caducidad.
- Protección de `wp-admin` más allá del login.
- Multisite.

## 9. Criterios de finalización

- Un usuario inexistente y una contraseña incorrecta devuelven el mismo texto.
- Superado el umbral, la contraseña correcta también se rechaza hasta que
  expire el bloqueo.
- Un login correcto reinicia los contadores.
- Una application password válida funciona aunque el login esté bloqueado.
- `?author=1` devuelve 404 y `wp-signup.php` también.
- El panel avisa si la IP detectada es de loopback.
- La suite del kit pasa.

## 10. Dudas abiertas

Ninguna. Resueltas en las decisiones D1–D9.

## 11. Decisiones

- **D1.** Mensajes genéricos para usuario inexistente y contraseña incorrecta.
- **D2.** Contador doble, por IP y por usuario.
- **D3.** Las application passwords quedan fuera del límite: son credenciales de
  máquina y bloquearlas rompería el front y el recolector.
- **D4.** Desactivado por defecto: un proxy mal configurado puede bloquear a
  todos los usuarios a la vez.
- **D5.** Nunca se registra el nombre de usuario intentado, porque a veces se
  escribe la contraseña en ese campo.
- **D6.** El kit no cambia `users_can_register`; avisa y cierra las pantallas de
  inscripción.
- **D7.** Transitorios, no tabla propia.
- **D8.** Restablecer contraseña queda fuera del contador en v1.
- **D9.** `?author=N` se cierra porque es enumeración gratuita y no aporta nada
  al frontend headless.
