<?php
/**
 * Lee la web y propone los ajustes de contenido con Gemini.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analiza la portada y algunas páginas internas para rellenar temática,
 * público, temas, palabras clave, tono, idioma e instrucciones.
 */
class BIA_Site_Analyzer {

	const MAX_PAGES      = 8;
	const MAX_PAGE_CHARS = 5000;
	const MAX_CHARS      = 30000;

	/**
	 * Analiza la web y devuelve los ajustes propuestos.
	 *
	 * @param string $url URL a analizar (por defecto la portada de este WordPress).
	 * @return array|WP_Error
	 */
	public static function suggest( $url = '' ) {
		$api_key = BIA_Settings::api_key();
		if ( '' === $api_key ) {
			return new WP_Error( 'bia_no_key', __( 'Guarda primero la clave de API de Gemini.', 'blog-ia-gemini' ) );
		}

		$url  = '' !== trim( $url ) ? esc_url_raw( trim( $url ) ) : home_url( '/' );
		$text = self::collect( $url );
		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$client = new BIA_Gemini_Client( $api_key );
		$data   = $client->generate_json(
			BIA_Settings::get( 'text_model' ),
			'Eres un consultor experto en marketing de contenidos y SEO. Analizas el contenido de una web y defines la estrategia editorial de su blog. Respondes solo con JSON válido según el esquema.',
			self::prompt( $url, $text ),
			self::schema()
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return self::to_settings( $data );
	}

	/**
	 * Aplica las sugerencias a los ajustes guardados.
	 *
	 * @param array $suggested Ajustes propuestos.
	 */
	public static function apply( array $suggested ) {
		// Pasa por el mismo saneado que el formulario de ajustes.
		update_option( BIA_Settings::OPTION, array_merge( BIA_Settings::all(), $suggested ) );
	}

	/**
	 * Descarga la portada y varias páginas internas y extrae su texto.
	 *
	 * @param string $url URL inicial.
	 * @return string|WP_Error
	 */
	private static function collect( $url ) {
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$is_own = $host && wp_parse_url( home_url(), PHP_URL_HOST ) === $host;

		$home = self::fetch( $url );
		$out  = '';
		$seen = array( untrailingslashit( $url ) => true );

		if ( ! is_wp_error( $home ) ) {
			$out .= self::page_text( $url, $home );
			foreach ( self::internal_links( $home, $url ) as $link ) {
				if ( count( $seen ) >= self::MAX_PAGES || strlen( $out ) >= self::MAX_CHARS ) {
					break;
				}
				$key = untrailingslashit( $link );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$html         = self::fetch( $link );
				if ( ! is_wp_error( $html ) ) {
					$out .= self::page_text( $link, $html );
				}
			}
		}

		// Si es este mismo WordPress, añade también sus páginas y entradas desde la base de datos
		// (útil si el servidor no puede llamarse a sí mismo por HTTP).
		if ( $is_own ) {
			$out .= self::local_content();
		}

		$out = trim( $out );
		if ( '' === $out ) {
			return is_wp_error( $home ) ? $home : new WP_Error( 'bia_empty_site', __( 'No se ha podido leer contenido de la web.', 'blog-ia-gemini' ) );
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $out, 0, self::MAX_CHARS ) : substr( $out, 0, self::MAX_CHARS );
	}

	/**
	 * Descarga una URL.
	 *
	 * @param string $url URL.
	 * @return string|WP_Error HTML.
	 */
	private static function fetch( $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (compatible; BlogIAGemini/' . BIA_VERSION . '; +' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( $code < 200 || $code >= 300 || ( $type && false === stripos( $type, 'html' ) ) ) {
			/* translators: 1: URL, 2: código HTTP. */
			return new WP_Error( 'bia_fetch', sprintf( __( 'No se pudo leer %1$s (HTTP %2$d).', 'blog-ia-gemini' ), $url, $code ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Extrae título, descripción, encabezados y texto visible de una página.
	 *
	 * @param string $url  URL.
	 * @param string $html HTML.
	 * @return string
	 */
	public static function page_text( $url, $html ) {
		$title = preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ? self::clean( $m[1] ) : '';
		$desc  = preg_match( '#<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)#i', $html, $m ) ? self::clean( $m[1] ) : '';

		$body = preg_replace( '#<(head|script|style|noscript|svg|iframe|template)\b[^>]*>.*?</\1>#is', ' ', $html );
		$body = preg_replace( '#<!--.*?-->#s', ' ', $body );
		// Saltos de línea en bloques para que el texto no quede pegado.
		$body = preg_replace( '#</?(p|div|li|h[1-6]|br|section|article|header|footer|nav|tr|a|button|td|th)\b[^>]*>#i', "\n", $body );
		$body = self::clean( $body );
		$body = preg_replace( "/\n\s*\n+/", "\n", $body );
		$body = function_exists( 'mb_substr' ) ? mb_substr( $body, 0, self::MAX_PAGE_CHARS ) : substr( $body, 0, self::MAX_PAGE_CHARS );

		return "\n=== PÁGINA: {$url}\nTítulo: {$title}\nDescripción: {$desc}\nTexto:\n{$body}\n";
	}

	/**
	 * Quita etiquetas y decodifica entidades.
	 *
	 * @param string $s Texto.
	 * @return string
	 */
	private static function clean( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$s = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $s );
		return trim( preg_replace( "/ *\n */", "\n", $s ) );
	}

	/**
	 * Enlaces internos de la página, priorizando los del menú.
	 *
	 * @param string $html HTML.
	 * @param string $base URL base.
	 * @return string[]
	 */
	public static function internal_links( $html, $base ) {
		$host = wp_parse_url( $base, PHP_URL_HOST );
		$nav  = '';
		if ( preg_match_all( '#<(nav|header)\b.*?</\1>#is', $html, $m ) ) {
			$nav = implode( ' ', $m[0] );
		}
		$links = array();
		foreach ( array( $nav, $html ) as $chunk ) {
			if ( ! preg_match_all( '#<a\s[^>]*href=["\']([^"\'\#]+)#i', $chunk, $m ) ) {
				continue;
			}
			foreach ( $m[1] as $href ) {
				$href = html_entity_decode( trim( $href ) );
				if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
					$port = wp_parse_url( $base, PHP_URL_PORT );
					$href = wp_parse_url( $base, PHP_URL_SCHEME ) . '://' . $host . ( $port ? ':' . $port : '' ) . $href;
				}
				if ( wp_parse_url( $href, PHP_URL_HOST ) !== $host ) {
					continue;
				}
				if ( preg_match( '#/(wp-admin|wp-login|wp-json|feed|xmlrpc|wp-content|cart|carrito|checkout|my-account|mi-cuenta)\b|\.(jpe?g|png|gif|webp|svg|pdf|zip|docx?|xlsx?|mp4|mp3)(\?|$)|[?&](replytocom|add-to-cart)=#i', $href ) ) {
					continue;
				}
				$links[ untrailingslashit( strtok( $href, '?' ) ) ] = strtok( $href, '?' );
			}
		}
		return array_values( $links );
	}

	/**
	 * Páginas y entradas publicadas de este WordPress.
	 *
	 * @return string
	 */
	private static function local_content() {
		$out   = "\n=== CONTENIDO DE ESTE WORDPRESS\nNombre: " . get_bloginfo( 'name' ) . "\nDescripción corta: " . get_bloginfo( 'description' ) . "\n";
		$pages = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => 15,
				'orderby'        => 'menu_order date',
			)
		);
		foreach ( $pages as $p ) {
			$text = self::clean( strip_shortcodes( $p->post_content ) );
			$out .= '- ' . get_the_title( $p ) . ': ' . ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 600 ) : substr( $text, 0, 600 ) ) . "\n";
		}
		$cats = get_categories( array( 'hide_empty' => false ) );
		if ( $cats ) {
			$out .= 'Categorías: ' . implode( ', ', wp_list_pluck( $cats, 'name' ) ) . "\n";
		}
		return $out;
	}

	/**
	 * Prompt de análisis.
	 *
	 * @param string $url  URL.
	 * @param string $text Texto recogido.
	 * @return string
	 */
	private static function prompt( $url, $text ) {
		return implode(
			"\n",
			array(
				'Analiza esta web (' . $url . ') y prepara la configuración de un blog que publicará un artículo al día para atraer tráfico orgánico de su público y reforzar su marca.',
				'Usa solo información que aparezca en el contenido; no inventes datos de la organización.',
				'',
				'Devuelve:',
				'- site_niche: 2-4 frases que describan la organización o negocio: qué es, dónde está (si consta), qué ofrece, rasgos diferenciales y lema si lo hay.',
				'- audience: a quién se dirige el blog (1-2 frases).',
				'- topics: entre 12 y 18 áreas temáticas para artículos de blog útiles para ese público (no noticias de la organización), cada una de 3-10 palabras.',
				'- keywords: entre 6 y 12 palabras clave SEO de cola media/larga, incluidas variantes locales si la web tiene ubicación.',
				'- tone: tono recomendado en pocas palabras, coherente con el estilo de la web.',
				'- language: idioma principal de la web, con variante (por ejemplo "español de España").',
				'- extra_instructions: instrucciones para el redactor: qué datos reales de la organización puede mencionar, qué no debe inventar, cómo cerrar los artículos (llamada a la acción) y cualquier sensibilidad del sector.',
				'- image_style: estilo de fotografía realista adecuado para las imágenes destacadas (si el público o la temática implica menores, pide que no aparezcan rostros reconocibles de niños).',
				'',
				'CONTENIDO DE LA WEB:',
				$text,
			)
		);
	}

	/**
	 * Esquema de la respuesta.
	 *
	 * @return array
	 */
	private static function schema() {
		$s = array( 'type' => 'string' );
		$l = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_niche'         => $s,
				'audience'           => $s,
				'topics'             => $l,
				'keywords'           => $l,
				'tone'               => $s,
				'language'           => $s,
				'extra_instructions' => $s,
				'image_style'        => $s,
			),
			'required'   => array( 'site_niche', 'audience', 'topics', 'keywords', 'tone', 'language', 'extra_instructions', 'image_style' ),
		);
	}

	/**
	 * Convierte la respuesta en ajustes saneados.
	 *
	 * @param array $d Respuesta.
	 * @return array
	 */
	public static function to_settings( array $d ) {
		$str  = static function ( $k ) use ( $d ) {
			return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? trim( (string) $d[ $k ] ) : '';
		};
		$list = static function ( $k ) use ( $d ) {
			if ( ! isset( $d[ $k ] ) ) {
				return array();
			}
			$v = is_array( $d[ $k ] ) ? $d[ $k ] : preg_split( '/\r\n|\n|,/', (string) $d[ $k ] );
			return array_values( array_filter( array_map( 'sanitize_text_field', array_filter( $v, 'is_scalar' ) ) ) );
		};

		$out = array();
		foreach ( array( 'site_niche', 'audience', 'extra_instructions', 'image_style' ) as $k ) {
			if ( '' !== $str( $k ) ) {
				$out[ $k ] = sanitize_textarea_field( $str( $k ) );
			}
		}
		foreach ( array( 'tone', 'language' ) as $k ) {
			if ( '' !== $str( $k ) ) {
				$out[ $k ] = sanitize_text_field( $str( $k ) );
			}
		}
		if ( $list( 'topics' ) ) {
			$out['topics']     = implode( "\n", $list( 'topics' ) );
			$out['topic_mode'] = 'ai';
		}
		if ( $list( 'keywords' ) ) {
			$out['keywords'] = implode( ', ', $list( 'keywords' ) );
		}
		return $out;
	}
}
