---
estado: implementada
actualizado: 2026-12-14
---

# Spec 006 — Idioma en la API REST

Estado: implementada (2026-12-14). Validación en staging pendiente.

## 1. Contexto y objetivo

El CMS es bilingüe con Polylang: francés en `/` y español en `/es/`. La API REST
de WordPress devuelve la colección de contenidos **sin atender al idioma**: una
petición con `lang=fr` devuelve también los contenidos españoles, y la respuesta
no incluye el idioma de cada elemento, así que el consumidor tampoco puede
separarlos por su cuenta.

Comprobado en un WordPress limpio con Polylang 3.9.3: `?lang=fr`, `?lang=es` y
sin parámetro devuelven los mismos IDs. Polylang sí respeta `lang` en un
`WP_Query` normal, pero no en las consultas de la API REST.

Consecuencia observada en staging: el front pide «los artículos franceses» y
recibe la mezcla; la web española publica un artículo francés sin ningún error
visible, ni en la web ni en el log.

El objetivo es que la API conteste a la pregunta «¿qué contenido hay en este
idioma?» con la verdad, y que un idioma mal pedido sea un error explícito en vez
de una lista completa.

## 2. Usuarios

- **Front (consumidor máquina):** pide contenido por idioma en cada render.
- **Editor:** comprueba que cada contenido aparece en el idioma que le toca.
- **QA:** verifica el contrato de la API sin leer la base de datos.

## 3. Historias de usuario

- **HU-1.** Como front, quiero pedir el contenido de un idioma y recibir solo ese,
  para no publicar textos en otro idioma.
- **HU-2.** Como consumidor, quiero que un idioma inexistente devuelva error, para
  detectar una configuración mal puesta en vez de mostrar una lista equivocada.
- **HU-3.** Como QA, quiero que la API declare el parámetro y los idiomas
  admitidos, para verificarlo sin adivinar.

## 4. Definiciones

- **Idioma soportado:** slug que Polylang tiene configurado, por ejemplo `fr` o
  `es`.
- **Contenido sin idioma:** entrada publicada sin idioma asignado.
- **Colección:** ruta REST que devuelve una lista de un tipo de contenido.

## 5. Requisitos funcionales

- **RF-1.** CUANDO una petición a una colección incluye `lang` con un idioma
  soportado, EL SISTEMA devuelve solo el contenido de ese idioma.
- **RF-2.** SI `lang` está presente y no es un idioma soportado, ENTONCES EL
  SISTEMA responde 400 y no devuelve contenido.
- **RF-3.** SI `lang` está presente y vacío, ENTONCES EL SISTEMA responde 400.
- **RF-4.** EL SISTEMA declara `lang` en los parámetros de la colección, con los
  idiomas soportados como valores admitidos.
- **RF-5.** CUANDO la petición no incluye `lang`, EL SISTEMA mantiene el
  comportamiento actual: sin filtro.
- **RF-6.** SI Polylang no está activo, ENTONCES EL SISTEMA no declara `lang` ni
  altera la consulta.
- **RF-7.** EL SISTEMA aplica el filtro a todos los tipos de contenido públicos
  expuestos en REST, no solo a las entradas.
- **RF-8.** EL SISTEMA publica en `capabilities` si el filtro está activo y qué
  idiomas admite.
- **RF-9.** CUANDO una colección se filtra por idioma, EL SISTEMA omite el
  contenido sin idioma.
- **RF-10.** EL SISTEMA no altera permisos ni control de acceso: el filtro actúa
  solo sobre la consulta.

## 6. Requisitos no funcionales

- **RNF-1.** Compatibilidad: sin `lang`, la respuesta es idéntica a la anterior.
- **RNF-2.** Rendimiento: ninguna consulta adicional; una sola consulta por
  petición, como hasta ahora.
- **RNF-3.** i18n: cadenas en inglés con `__()`.
- **RNF-4.** Tests: idiomas soportados, 400, colección filtrada, sin filtro, tipos
  de contenido y `capabilities`.

## 7. Casos límite

- Contenido sin idioma («Hello world!»): no aparece en ninguna lista filtrada.
- Polylang activo sin idiomas configurados: no hay idiomas admitidos y cualquier
  `lang` es 400.
- Cliente que manda `lang` vacío por una variable sin definir: 400, que es justo
  lo que se quiere detectar.
- Idioma soportado sin contenido: 200 con lista vacía; no es un error.
- Petición sin autenticar en modo protegido: la rechaza el control de acceso de la
  004 antes de llegar a este filtro.

## 8. Fuera de alcance

- Exponer el idioma de cada elemento en la respuesta.
- Filtrar términos, usuarios o medios.
- Endpoint de traducciones de un contenido.
- Filtro por idioma en la web pública.
- Caché de respuestas y multisite.

## 9. Criterios de finalización

- `?lang=fr` devuelve solo contenidos franceses y `?lang=es` solo españoles.
- Sin `lang`, la respuesta no cambia.
- `?lang=xx` y `?lang=` devuelven 400.
- `capabilities` informa del filtro y de los idiomas admitidos.
- La suite del kit pasa.
- En staging, `/` y `/es/` dejan de mezclar idiomas.

## 10. Decisiones

- **D1.** El filtro vive en el kit, no en el front: la API no debe responder con
  datos de otro idioma, y cualquier consumidor hereda el mismo engaño.
- **D2.** Un idioma no soportado es 400: el fallo silencioso es la causa del
  problema, no la solución.
- **D3.** Se delega en Polylang pasando `lang` a la consulta, en vez de filtrar
  por su taxonomía interna `language`. Verificado: `WP_Query` con `lang` filtra
  correctamente.
- **D4.** Sin `lang`, sin filtro: el kit no adivina el idioma del consumidor.
- **D5.** Sin Polylang no se declara el parámetro: un 400 por idioma en un sitio
  monolingüe rompería consumidores.
- **D6.** Se cubren todos los tipos públicos en REST, no solo `post`.
- **D7.** El contenido sin idioma queda fuera de las listas filtradas: es el
  comportamiento de Polylang y evita mezclas.
