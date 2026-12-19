# Blog con IA (plugin de WordPress)

Plugin que genera cada día entradas de blog optimizadas para SEO con la **IA que elijas** (Gemini, Groq, Mistral, OpenRouter, DeepSeek, OpenAI o Claude), añade una **imagen destacada** (generada con IA gratis en Cloudflare, con Gemini de pago o una foto gratuita) y te envía cada entrada por **email** para revisarla. Al pulsar **Aprobar y publicar** en el email, la entrada se publica sola.

## Qué hace

1. **WP-Cron** lanza la generación cada día a la hora que elijas (zona horaria de tu WordPress), de 1 a 5 entradas al día.
2. **La IA que elijas** escribe el artículo según tu temática, temas, palabras clave, público, tono, idioma y extensión. No repite temas ya tratados y añade enlaces internos a entradas publicadas.
3. **SEO**: título SEO (≤60 car.), meta descripción (140-155 car.), slug corto, palabra clave principal y secundarias, estructura H2/H3, sección de preguntas frecuentes opcional, categoría y etiquetas, imagen con texto alternativo.
   - Se guarda en **Yoast SEO**, **Rank Math** y **SEOPress** (el que tengas activo).
   - Si no tienes ninguno, el plugin añade su propio `<title>`, meta descripción y etiquetas Open Graph.
4. **Imagen con IA** (Cloudflare Workers AI gratis o Gemini de pago; ver abajo): fotografía realista generada con IA, guardada en la Biblioteca de medios, con nombre de archivo SEO, título, pie y `alt`, y asignada como imagen destacada.
   - **Sin coste**: si eliges "Foto gratuita" como origen de la imagen (o la IA falla y está marcada la opción de reserva), el plugin busca una **foto gratuita** con una búsqueda que propone la IA y no repite fotos ya usadas. Orden de búsqueda (solo los configurados; si uno falla o no encuentra nada, prueba el siguiente):
     1. **[Pixabay](https://pixabay.com/api/docs/)** (recomendado): clave gratuita, fotos sin obligación de atribución. Constante opcional `BIA_PIXABAY_API_KEY`.
     2. **[Openverse](https://openverse.org/)**: sin clave. Solo licencias Creative Commons que permiten uso comercial y modificación; añade siempre el crédito con autor y licencia.
     3. **Pexels**: solo si ya tienes clave (Pexels ha pausado la emisión de claves nuevas). Constante opcional `BIA_PEXELS_API_KEY`.
   - No se usa Unsplash porque sus normas de API obligan a enlazar las imágenes desde sus servidores en vez de guardarlas en la Biblioteca de medios.
5. La entrada se guarda como **Pendiente** (o Borrador) y se envía un **email HTML** al administrador con la vista previa completa, los datos SEO y tres botones: **Aprobar y publicar**, **Editar en WordPress** y **Descartar**.

## IA para las imágenes

| Proveedor | Coste | Notas |
|---|---|---|
| **Cloudflare Workers AI** | Gratis: 10.000 neuronas al día (se renuevan a las 00:00 UTC) | FLUX.1 schnell ≈ 100 imágenes/día; Leonardo Lucid Origin ≈ 2/día; Phoenix ≈ 3/día. Cuenta gratuita de Cloudflare + ID de cuenta + token de Workers AI (o constantes `BIA_CLOUDFLARE_ACCOUNT_ID` / `BIA_CLOUDFLARE_API_TOKEN`). |
| Google Gemini | De pago (facturación activada) | Nano Banana 2 (`gemini-3.1-flash-image`). |

Si la imagen con IA falla (por ejemplo, cuota agotada), el plugin usa una foto gratuita de Pixabay/Openverse. Hay un botón **Probar generación de imagen** en los ajustes.

Revisados en diciembre de 2026 y descartados: **Hugging Face** (las cuentas gratuitas ya no tienen créditos de inferencia) y **Pollinations** (exige clave y saldo de pago; eliminó la recarga gratuita en julio de 2026).

## IA para escribir

En *Ajustes > Blog con IA > 1. IA para escribir los textos* eliges el proveedor y pegas su clave (o la defines en `wp-config.php` como `BIA_GROQ_API_KEY`, `BIA_MISTRAL_API_KEY`, `BIA_OPENROUTER_API_KEY`, `BIA_DEEPSEEK_API_KEY`, `BIA_OPENAI_API_KEY`, `BIA_ANTHROPIC_API_KEY`). El modelo se puede cambiar en cada uno.

| Proveedor | Coste | Modelo por defecto |
|---|---|---|
| Google Gemini | Nivel gratuito con límites diarios | `gemini-3.8-flash` |
| Groq | Gratis con límites | `openai/gpt-oss-120b` |
| Mistral AI | Plan gratuito de pruebas | `mistral-large-latest` |
| OpenRouter | `openrouter/free` usa modelos gratuitos | `openrouter/free` |
| DeepSeek | De pago, muy barato | `deepseek-flash` |
| OpenAI | De pago | `gpt-6.2-sol` |
| Claude (Anthropic) | De pago (Haiku es el más barato) | `claude-opus-5-5` |

Las imágenes se configuran aparte en el apartado 2, "Imagen destacada" (Cloudflare, Gemini, foto gratuita o ninguna); las fotos gratuitas (Pixabay/Openverse) no dependen del proveedor de texto. Precios y límites cambian a menudo: revísalos al crear la clave.

## Seguridad del enlace de aprobación

- Token aleatorio de un solo uso por entrada; en la base de datos solo se guarda su HMAC.
- Caduca a los N días (configurable, 7 por defecto).
- Abrir el enlace solo muestra una página de confirmación; publicar exige pulsar un botón (POST con nonce). Así los antivirus del correo que abren enlaces no pueden publicar nada.
- Si publicas o borras la entrada desde el escritorio, el enlace deja de funcionar.

## Instalación

1. Copia la carpeta `blog-ia-gemini` en `wp-content/plugins/` (o comprímela en un `.zip` y súbela en *Plugins > Añadir nuevo > Subir plugin*).
2. Activa el plugin.
3. Ve a **Ajustes > Blog con IA**:
   - Pega tu clave de API de [Google AI Studio](https://aistudio.google.com/apikey). (Opcional y más seguro: ponla en `wp-config.php` con `define( 'BIA_GEMINI_API_KEY', 'tu-clave' );`.)
   - Pulsa **Probar conexión**.
   - Pulsa **Leer la web y rellenar**: la IA elegida lee la portada y las páginas principales (y las páginas de este WordPress) y rellena temática, público, temas, palabras clave, tono, idioma, instrucciones y estilo de imagen. Revisa y cambia lo que quieras (hay un enlace para deshacer).
   - Marca **Activar generación diaria** y guarda.
4. Pulsa **Generar una entrada ahora** para probarlo sin esperar al día siguiente.

### Recomendaciones

- **Correo**: muchos hostings no entregan bien los emails de WordPress. Instala un plugin SMTP (WP Mail SMTP, FluentSMTP…) para que lleguen los emails de revisión.
- **Cron real**: WP-Cron solo se ejecuta cuando alguien visita la web. Para que la hora sea exacta, añade en tu hosting un cron cada 5-15 minutos a `https://tuweb.com/wp-cron.php?doing_wp_cron` y define `DISABLE_WP_CRON` a `true`.
- **Modelos**: por defecto `gemini-3.8-flash` para texto y `gemini-3.1-flash-image` (Nano Banana 2) para imagen. Puedes cambiarlos en los ajustes; consulta la [lista de modelos](https://ai.google.dev/gemini-api/docs/models). Generar imágenes con IA requiere una clave con facturación activada en Google AI Studio; el texto funciona con el nivel gratuito.

## Para desarrolladores

- Filtro `bia_gemini_api_base` para cambiar la URL base de la API (por defecto `https://generativelanguage.googleapis.com/v1beta`).
- Filtro `bia_gemini_timeout` (segundos, 180 por defecto).
- El cliente prueba primero la salida estructurada actual (`generationConfig.responseFormat`) y, si la API la rechaza con un 400, reintenta con `responseMimeType`/`responseJsonSchema` y, por último, con el prompt solo.

## Nombre del plugin

Desde la versión 1.5.0 el plugin se llama **Blog con IA**. La carpeta sigue siendo `blog-ia-gemini` para que al actualizar se conserven los ajustes: súbelo encima del anterior (*Plugins > Añadir nuevo > Subir plugin > Reemplazar el actual*). No lo borres antes, porque al borrar un plugin se eliminan sus ajustes.
