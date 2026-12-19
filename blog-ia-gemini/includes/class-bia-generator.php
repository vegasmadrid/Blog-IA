<?php
/**
 * Generación de entradas con IA.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea una entrada completa: texto, SEO, imagen y envío para revisión.
 */
class BIA_Generator {

	/**
	 * Genera una entrada y la envía a revisión.
	 *
	 * @param string $forced_topic Tema concreto (opcional).
	 * @return int|WP_Error ID de la entrada.
	 */
	public static function run( $forced_topic = '' ) {
		if ( get_transient( 'bia_lock' ) ) {
			return new WP_Error( 'bia_locked', __( 'Ya se está generando una entrada. Inténtalo de nuevo en unos minutos.', 'blog-ia-gemini' ) );
		}
		set_transient( 'bia_lock', 1, 10 * MINUTE_IN_SECONDS );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		try {
			$result = self::generate( $forced_topic );
		} finally {
			delete_transient( 'bia_lock' );
		}

		if ( is_wp_error( $result ) ) {
			BIA_Logger::log( 'error', $result->get_error_message() );
		}
		return $result;
	}

	/**
	 * Lógica principal.
	 *
	 * @param string $forced_topic Tema concreto (opcional).
	 * @return int|WP_Error
	 */
	private static function generate( $forced_topic ) {
		$settings = BIA_Settings::all();
		if ( '' === BIA_AI::key() ) {
			/* translators: %s: proveedor de IA. */
			return new WP_Error( 'bia_no_key', sprintf( __( 'Configura la clave de API de %s en Ajustes > Blog con IA.', 'blog-ia-gemini' ), BIA_AI::label() ) );
		}

		// El cliente de Gemini se usa para las imágenes con IA (aunque el texto lo genere otro proveedor).
		$client = new BIA_Gemini_Client( BIA_Settings::api_key() );
		$topic  = '' !== trim( $forced_topic ) ? sanitize_text_field( $forced_topic ) : self::pick_topic( $settings );

		$article = BIA_AI::generate_json(
			self::system_prompt( $settings ),
			self::user_prompt( $settings, $topic ),
			self::schema()
		);
		if ( is_wp_error( $article ) ) {
			return $article;
		}

		$article = self::normalize( $article );
		if ( '' === $article['title'] || '' === $article['content_html'] ) {
			return new WP_Error( 'bia_incomplete', __( 'La IA devolvió un artículo incompleto (sin título o sin contenido).', 'blog-ia-gemini' ) );
		}

		$post_id = self::insert_post( $article, $settings );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		BIA_SEO::save( $post_id, $article );
		update_post_meta( $post_id, '_bia_topic', $topic );

		$image_note = self::featured_image( $client, $post_id, $article, $settings );

		$sent = BIA_Review::send_review_email( $post_id, $image_note );

		BIA_Logger::log(
			$sent ? 'info' : 'error',
			sprintf(
				/* translators: 1: título, 2: ID, 3: estado del email. */
				__( 'Entrada generada: "%1$s" (ID %2$d). %3$s', 'blog-ia-gemini' ),
				$article['title'],
				$post_id,
				$sent ? __( 'Email de revisión enviado.', 'blog-ia-gemini' ) : __( 'ERROR: no se pudo enviar el email de revisión (revisa la configuración de correo del servidor).', 'blog-ia-gemini' )
			)
		);

		return $post_id;
	}

	/**
	 * Imagen destacada según el modo elegido: IA (Cloudflare o Gemini), con foto gratuita
	 * de reserva si la IA falla; solo fotos gratuitas; o ninguna.
	 *
	 * @param BIA_Gemini_Client $client   Cliente.
	 * @param int               $post_id  Entrada.
	 * @param array             $article  Artículo.
	 * @param array             $settings Ajustes.
	 * @return string Aviso para el email (vacío si todo fue bien).
	 */
	private static function featured_image( BIA_Gemini_Client $client, $post_id, array $article, array $settings ) {
		$mode = $settings['image_mode'];
		if ( 'none' === $mode ) {
			return '';
		}
		$notes     = array();
		$is_ai     = BIA_Settings::image_uses_ai( $settings );
		$try_stock = 'stock' === $mode || ( $is_ai && $settings['stock_fallback'] );

		if ( $is_ai ) {
			$image = BIA_Image::create_featured( $client, $post_id, $article );
			if ( ! is_wp_error( $image ) ) {
				return '';
			}
			/* translators: %s: mensaje de error. */
			$notes[] = sprintf( __( 'No se pudo generar la imagen con IA: %s', 'blog-ia-gemini' ), rtrim( $image->get_error_message(), '.' ) . '.' );
		}

		if ( $try_stock && BIA_Image::stock_providers() ) {
			$image = BIA_Image::create_from_stock( $post_id, $article );
			if ( ! is_wp_error( $image ) ) {
				if ( $notes ) {
					$notes[] = __( 'Se ha usado una foto gratuita en su lugar.', 'blog-ia-gemini' );
					BIA_Logger::log( 'error', implode( ' ', $notes ) );
				}
				return implode( ' ', $notes );
			}
			/* translators: %s: mensaje de error. */
			$notes[] = sprintf( __( 'No se pudo obtener una foto gratuita: %s', 'blog-ia-gemini' ), rtrim( $image->get_error_message(), '.' ) . '.' );
		} elseif ( $try_stock ) {
			$notes[] = __( 'No hay ningún banco de fotos gratuitas configurado (añade la clave de Pixabay o activa Openverse).', 'blog-ia-gemini' );
		}

		if ( $notes ) {
			$notes[] = __( 'Añade la imagen destacada a mano antes de publicar.', 'blog-ia-gemini' );
			BIA_Logger::log( 'error', implode( ' ', $notes ) );
		}
		return implode( ' ', $notes );
	}

	/**
	 * Elige el tema del día.
	 *
	 * @param array $settings Ajustes.
	 * @return string Tema o cadena vacía si lo decide la IA.
	 */
	private static function pick_topic( array $settings ) {
		$topics = BIA_Settings::topics();
		if ( empty( $topics ) || 'ai' === $settings['topic_mode'] ) {
			return '';
		}
		if ( 'random' === $settings['topic_mode'] ) {
			return $topics[ array_rand( $topics ) ];
		}
		$index = (int) get_option( 'bia_topic_index', 0 );
		$topic = $topics[ $index % count( $topics ) ];
		update_option( 'bia_topic_index', ( $index + 1 ) % count( $topics ), false );
		return $topic;
	}

	/**
	 * Instrucciones de sistema.
	 *
	 * @param array $s Ajustes.
	 * @return string
	 */
	private static function system_prompt( array $s ) {
		return implode(
			"\n",
			array(
				'Eres un redactor experto en marketing de contenidos y SEO on-page que escribe para el blog de una web en WordPress.',
				'Escribes contenido original, útil, preciso y centrado en las personas (criterios E-E-A-T de Google), nunca relleno.',
				'Idioma obligatorio de todo el contenido: ' . $s['language'] . '.',
				'Tono: ' . $s['tone'] . '.',
				'No inventes datos, estadísticas, citas, estudios ni URLs externas. Si das cifras, que sean conocimiento general y prudente.',
				'Respondes exclusivamente con un objeto JSON válido que siga el esquema indicado, sin texto adicional.',
			)
		);
	}

	/**
	 * Prompt del artículo.
	 *
	 * @param array  $s     Ajustes.
	 * @param string $topic Tema.
	 * @return string
	 */
	private static function user_prompt( array $s, $topic ) {
		$lines   = array();
		$lines[] = 'Web: ' . get_bloginfo( 'name' ) . ' (' . home_url( '/' ) . ').';
		if ( $s['site_niche'] ) {
			$lines[] = 'Temática / nicho de la web: ' . $s['site_niche'];
		}
		if ( $s['audience'] ) {
			$lines[] = 'Público objetivo: ' . $s['audience'];
		}
		if ( '' !== $topic ) {
			$lines[] = 'Tema del artículo de hoy: ' . $topic;
		} else {
			$topics  = BIA_Settings::topics();
			$lines[] = 'Elige tú un tema concreto y con intención de búsqueda real dentro de la temática de la web' . ( $topics ? ' (áreas de interés: ' . implode( '; ', $topics ) . ')' : '' ) . '.';
		}
		if ( $s['keywords'] ) {
			$lines[] = 'Palabras clave de interés para la web (úsalas solo si encajan de forma natural): ' . preg_replace( '/\s*\n\s*/', ', ', $s['keywords'] );
		}

		$recent = self::recent_titles();
		if ( $recent ) {
			$lines[] = "No repitas ni hagas variaciones muy parecidas de estos artículos ya creados:\n- " . implode( "\n- ", $recent );
		}

		$links = self::internal_link_candidates();
		if ( $links ) {
			$list = array();
			foreach ( $links as $link ) {
				$list[] = $link['title'] . ' -> ' . $link['url'];
			}
			$lines[] = "Si alguno es relevante, incluye entre 1 y 3 enlaces internos (etiqueta <a>) con texto ancla descriptivo a estas entradas publicadas. Usa solo estas URL exactas:\n- " . implode( "\n- ", $list );
		}

		$lines[] = '';
		$lines[] = 'Requisitos SEO y de redacción:';
		$lines[] = '- Extensión aproximada del cuerpo: ' . (int) $s['word_count'] . ' palabras.';
		$lines[] = '- Define una palabra clave principal (focus_keyword) de cola media o larga y 3-6 palabras clave secundarias o semánticas.';
		$lines[] = '- title: título atractivo para el H1 de la entrada, con la palabra clave principal.';
		$lines[] = '- seo_title: máximo 60 caracteres, con la palabra clave principal al principio si es posible.';
		$lines[] = '- meta_description: entre 140 y 155 caracteres, persuasiva, con la palabra clave principal y una llamada a la acción.';
		$lines[] = '- slug: corto (3-6 palabras), en minúsculas, sin tildes, separado por guiones, con la palabra clave principal y sin palabras vacías.';
		$lines[] = '- excerpt: resumen de 1-2 frases.';
		$lines[] = '- content_html: HTML limpio SIN etiqueta <h1> (el título ya es el H1). Primer párrafo de introducción con la palabra clave principal en las primeras 100 palabras. Estructura con <h2> y <h3> jerárquicos y descriptivos (palabra clave o sinónimos en alguno de ellos), párrafos cortos (<p>), listas (<ul>/<ol>) cuando ayuden, <strong> para ideas clave y una conclusión final. Permitidas solo: p, h2, h3, h4, ul, ol, li, strong, em, a, blockquote, table, thead, tbody, tr, th, td.';
		if ( $s['add_faq'] ) {
			$lines[] = '- Incluye al final una sección <h2>Preguntas frecuentes</h2> (traducida al idioma del artículo) con 3-4 preguntas en <h3> y su respuesta en <p>.';
		}
		$lines[] = '- category: una categoría general y breve para el artículo.';
		$lines[] = '- tags: entre 3 y ' . max( 3, (int) $s['max_tags'] ) . ' etiquetas relevantes y breves.';
		$lines[] = '- image_prompt: descripción detallada EN INGLÉS de una fotografía realista que ilustre el artículo (escena, sujeto, encuadre, luz, objetivo de cámara). Sin texto en la imagen.';
		$lines[] = '- image_search_query: 2-4 palabras EN INGLÉS para buscar una foto de stock que ilustre el artículo (conceptos visuales concretos, por ejemplo "children reading classroom").';
		$lines[] = '- image_alt: texto alternativo descriptivo (máx. 125 caracteres) en el idioma del artículo, incluyendo la palabra clave principal de forma natural.';
		$lines[] = '- image_title y image_caption: título y pie de foto breves en el idioma del artículo.';
		if ( $s['extra_instructions'] ) {
			$lines[] = '';
			$lines[] = 'Instrucciones adicionales del propietario de la web: ' . $s['extra_instructions'];
		}

		return implode( "\n", $lines );
	}

	/**
	 * Esquema JSON del artículo.
	 *
	 * @return array
	 */
	public static function schema() {
		$string = array( 'type' => 'string' );
		$list   = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		return array(
			'type'       => 'object',
			'properties' => array(
				'title'              => $string,
				'seo_title'          => $string,
				'meta_description'   => $string,
				'slug'               => $string,
				'focus_keyword'      => $string,
				'secondary_keywords' => $list,
				'excerpt'            => $string,
				'content_html'       => $string,
				'category'           => $string,
				'tags'               => $list,
				'image_prompt'       => $string,
				'image_search_query' => $string,
				'image_alt'          => $string,
				'image_title'        => $string,
				'image_caption'      => $string,
			),
			'required'   => array( 'title', 'seo_title', 'meta_description', 'slug', 'focus_keyword', 'secondary_keywords', 'excerpt', 'content_html', 'category', 'tags', 'image_prompt', 'image_search_query', 'image_alt', 'image_title', 'image_caption' ),
		);
	}

	/**
	 * Limpia y completa los datos devueltos.
	 *
	 * @param array $a Artículo.
	 * @return array
	 */
	public static function normalize( array $a ) {
		$keys = array( 'title', 'seo_title', 'meta_description', 'slug', 'focus_keyword', 'excerpt', 'content_html', 'category', 'image_prompt', 'image_search_query', 'image_alt', 'image_title', 'image_caption' );
		foreach ( $keys as $k ) {
			$a[ $k ] = isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? trim( (string) $a[ $k ] ) : '';
		}
		foreach ( array( 'tags', 'secondary_keywords' ) as $k ) {
			$a[ $k ] = isset( $a[ $k ] ) && is_array( $a[ $k ] ) ? array_values( array_filter( array_map( 'sanitize_text_field', array_filter( $a[ $k ], 'is_scalar' ) ) ) ) : array();
		}

		$a['title'] = sanitize_text_field( $a['title'] );

		// El título ya es el H1: convierte cualquier <h1> del cuerpo en <h2>.
		$content = preg_replace( '#<(/?)h1(\s[^>]*)?>#i', '<$1h2>', $a['content_html'] );
		// Si el modelo devolvió Markdown en lugar de HTML, haz una conversión básica.
		if ( false === strpos( $content, '<' ) ) {
			$content = self::markdown_to_html( $content );
		}
		$a['content_html'] = wp_kses_post( $content );

		if ( '' === $a['seo_title'] ) {
			$a['seo_title'] = $a['title'];
		}
		if ( '' === $a['meta_description'] ) {
			$a['meta_description'] = $a['excerpt'];
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $a['meta_description'] ) > 160 ) {
			$a['meta_description'] = rtrim( mb_substr( $a['meta_description'], 0, 157 ) ) . '…';
		}
		$a['slug'] = sanitize_title( remove_accents( '' !== $a['slug'] ? $a['slug'] : $a['title'] ) );
		if ( '' === $a['image_alt'] ) {
			$a['image_alt'] = $a['title'];
		}
		return $a;
	}

	/**
	 * Conversión mínima de Markdown a HTML (encabezados, listas, negritas y párrafos).
	 *
	 * @param string $md Markdown.
	 * @return string
	 */
	private static function markdown_to_html( $md ) {
		$md   = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $md );
		$html = '';
		$list = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $md ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^[-*]\s+(.*)$/', $line, $m ) ) {
				if ( ! $list ) {
					$html .= '<ul>';
					$list  = true;
				}
				$html .= '<li>' . $m[1] . '</li>';
				continue;
			}
			if ( $list ) {
				$html .= '</ul>';
				$list  = false;
			}
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(#{1,4})\s+(.*)$/', $line, $m ) ) {
				$level = max( 2, strlen( $m[1] ) );
				$html .= "<h{$level}>{$m[2]}</h{$level}>";
			} else {
				$html .= '<p>' . $line . '</p>';
			}
		}
		return $list ? $html . '</ul>' : $html;
	}

	/**
	 * Inserta la entrada en WordPress (sin publicar).
	 *
	 * @param array $a        Artículo.
	 * @param array $settings Ajustes.
	 * @return int|WP_Error
	 */
	private static function insert_post( array $a, array $settings ) {
		$post_id = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => $settings['post_status'],
				'post_title'    => $a['title'],
				'post_name'     => $a['slug'],
				'post_content'  => $a['content_html'],
				'post_excerpt'  => sanitize_text_field( $a['excerpt'] ),
				'post_author'   => self::author_id( $settings ),
				'post_category' => self::category_ids( $a['category'], $settings ),
				'meta_input'    => array( '_bia_generated' => 1 ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// WordPress vacía el slug de las entradas "pendientes" creadas sin un usuario con
		// permiso de publicación (como ocurre en WP-Cron), así que lo fijamos directamente.
		update_post_meta( $post_id, '_bia_slug', $a['slug'] );
		if ( '' === get_post_field( 'post_name', $post_id ) && '' !== $a['slug'] ) {
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_name' => $a['slug'] ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
		}

		$tags = array_slice( $a['tags'], 0, max( 0, (int) $settings['max_tags'] ) );
		if ( $tags ) {
			wp_set_post_tags( $post_id, $tags, false );
		}
		return $post_id;
	}

	/**
	 * Autor de las entradas.
	 *
	 * @param array $settings Ajustes.
	 * @return int
	 */
	private static function author_id( array $settings ) {
		if ( $settings['author_id'] && get_userdata( $settings['author_id'] ) ) {
			return (int) $settings['author_id'];
		}
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 1;
	}

	/**
	 * Categorías de la entrada.
	 *
	 * @param string $name     Categoría propuesta por la IA.
	 * @param array  $settings Ajustes.
	 * @return int[]
	 */
	private static function category_ids( $name, array $settings ) {
		$name = sanitize_text_field( $name );
		if ( '' !== $name ) {
			$term = get_term_by( 'name', $name, 'category' );
			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $name ), 'category' );
			}
			if ( $term ) {
				return array( (int) $term->term_id );
			}
			if ( $settings['allow_new_category'] ) {
				$new = wp_insert_term( $name, 'category' );
				if ( ! is_wp_error( $new ) ) {
					return array( (int) $new['term_id'] );
				}
			}
		}
		if ( $settings['default_category'] ) {
			return array( (int) $settings['default_category'] );
		}
		return array( (int) get_option( 'default_category' ) );
	}

	/**
	 * Títulos de las últimas entradas generadas para no repetir temas.
	 *
	 * @return string[]
	 */
	private static function recent_titles() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
				'posts_per_page' => 40,
				'meta_key'       => '_bia_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
			)
		);
		return array_map( 'get_the_title', $posts );
	}

	/**
	 * Entradas publicadas para enlazado interno.
	 *
	 * @return array
	 */
	private static function internal_link_candidates() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'fields'         => 'ids',
			)
		);
		$out = array();
		foreach ( $posts as $id ) {
			$out[] = array(
				'title' => get_the_title( $id ),
				'url'   => get_permalink( $id ),
			);
		}
		return $out;
	}
}
