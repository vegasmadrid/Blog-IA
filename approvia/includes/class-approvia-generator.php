<?php
/**
 * Generación de entradas con IA.
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea una entrada completa: texto, SEO, imagen y envío para revisión.
 */
class Approvia_Generator {

	/**
	 * Genera una entrada y la envía a revisión.
	 *
	 * @param string $forced_topic Tema concreto (opcional).
	 * @return int|WP_Error ID de la entrada.
	 */
	public static function run( $forced_topic = '' ) {
		if ( get_transient( 'approvia_lock' ) ) {
			return new WP_Error( 'approvia_locked', __( 'A post is already being generated. Try again in a few minutes.', 'approvia' ) );
		}
		set_transient( 'approvia_lock', 1, 10 * MINUTE_IN_SECONDS );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		try {
			$result = self::generate( $forced_topic );
		} finally {
			delete_transient( 'approvia_lock' );
		}

		if ( is_wp_error( $result ) ) {
			Approvia_Logger::log( 'error', $result->get_error_message() );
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
		$settings = Approvia_Settings::all();
		if ( '' === Approvia_AI::key() ) {
			/* translators: %s: proveedor de IA. */
			return new WP_Error( 'approvia_no_key', sprintf( __( 'Set up the %s API key in Settings > Approvia.', 'approvia' ), Approvia_AI::label() ) );
		}

		// El cliente de Gemini se usa para las imágenes con IA (aunque el texto lo genere otro proveedor).
		$client = new Approvia_Gemini_Client( Approvia_Settings::api_key() );
		$topic  = '' !== trim( $forced_topic ) ? sanitize_text_field( $forced_topic ) : self::pick_topic( $settings );

		/**
		 * Filters the prompts sent to the AI to write the article.
		 *
		 * @param string $prompt   Prompt.
		 * @param array  $settings Settings.
		 * @param string $topic    Topic (empty if the AI chooses).
		 */
		$system = apply_filters( 'approvia_system_prompt', self::system_prompt( $settings ), $settings, $topic );
		$user   = apply_filters( 'approvia_article_prompt', self::user_prompt( $settings, $topic ), $settings, $topic );

		$article = Approvia_AI::generate_json( $system, $user, self::schema() );
		if ( is_wp_error( $article ) ) {
			return $article;
		}

		/**
		 * Filters the article returned by the AI before the post is created.
		 *
		 * @param array $article  Article data (title, content_html, seo_title, ...).
		 * @param array $settings Settings.
		 */
		$article = self::normalize( apply_filters( 'approvia_article_data', $article, $settings ) );
		if ( '' === $article['title'] || '' === $article['content_html'] ) {
			return new WP_Error( 'approvia_incomplete', __( 'The AI returned an incomplete article (no title or no content).', 'approvia' ) );
		}

		$post_id = self::insert_post( $article, $settings );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		Approvia_SEO::save( $post_id, $article );
		update_post_meta( $post_id, '_approvia_topic', $topic );

		$image_note = self::featured_image( $client, $post_id, $article, $settings );

		/**
		 * Fires after a post has been generated, before the review email is sent.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $article Article data.
		 */
		do_action( 'approvia_post_generated', $post_id, $article );

		$sent = Approvia_Review::send_review_email( $post_id, $image_note );

		Approvia_Logger::log(
			$sent ? 'info' : 'error',
			sprintf(
				/* translators: 1: título, 2: ID, 3: estado del email. */
				__( 'Post generated: "%1$s" (ID %2$d). %3$s', 'approvia' ),
				$article['title'],
				$post_id,
				$sent ? __( 'Review email sent.', 'approvia' ) : __( 'ERROR: the review email could not be sent (check the server\'s email settings).', 'approvia' )
			)
		);

		return $post_id;
	}

	/**
	 * Imagen destacada según el modo elegido: IA (Cloudflare o Gemini), con foto gratuita
	 * de reserva si la IA falla; solo fotos gratuitas; o ninguna.
	 *
	 * @param Approvia_Gemini_Client $client   Cliente.
	 * @param int               $post_id  Entrada.
	 * @param array             $article  Artículo.
	 * @param array             $settings Ajustes.
	 * @return string Aviso para el email (vacío si todo fue bien).
	 */
	private static function featured_image( Approvia_Gemini_Client $client, $post_id, array $article, array $settings ) {
		$mode = $settings['image_mode'];
		if ( 'none' === $mode ) {
			return '';
		}
		$notes     = array();
		$is_ai     = Approvia_Settings::image_uses_ai( $settings );
		$try_stock = 'stock' === $mode || ( $is_ai && $settings['stock_fallback'] );

		if ( $is_ai ) {
			$image = Approvia_Image::create_featured( $client, $post_id, $article );
			if ( ! is_wp_error( $image ) ) {
				return '';
			}
			/* translators: %s: mensaje de error. */
			$notes[] = sprintf( __( 'The AI image could not be generated: %s', 'approvia' ), rtrim( $image->get_error_message(), '.' ) . '.' );
		}

		if ( $try_stock && Approvia_Image::stock_providers() ) {
			$image = Approvia_Image::create_from_stock( $post_id, $article );
			if ( ! is_wp_error( $image ) ) {
				if ( $notes ) {
					$notes[] = __( 'A free stock photo was used instead.', 'approvia' );
					Approvia_Logger::log( 'error', implode( ' ', $notes ) );
				}
				return implode( ' ', $notes );
			}
			/* translators: %s: mensaje de error. */
			$notes[] = sprintf( __( 'A free stock photo could not be found: %s', 'approvia' ), rtrim( $image->get_error_message(), '.' ) . '.' );
		} elseif ( $try_stock ) {
			$notes[] = __( 'No free photo library is set up (add a Pixabay key or turn on Openverse).', 'approvia' );
		}

		if ( $notes ) {
			$notes[] = __( 'Add the featured image manually before publishing.', 'approvia' );
			Approvia_Logger::log( 'error', implode( ' ', $notes ) );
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
		$topics = Approvia_Settings::topics();
		if ( empty( $topics ) || 'ai' === $settings['topic_mode'] ) {
			return '';
		}
		if ( 'random' === $settings['topic_mode'] ) {
			return $topics[ array_rand( $topics ) ];
		}
		$index = (int) get_option( 'approvia_topic_index', 0 );
		$topic = $topics[ $index % count( $topics ) ];
		update_option( 'approvia_topic_index', ( $index + 1 ) % count( $topics ), false );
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
				'You are an expert content marketing and on-page SEO writer who writes for the blog of a WordPress website.',
				'You write original, useful, accurate, people-first content (Google E-E-A-T guidelines), never filler.',
				'All content MUST be written in this language: ' . $s['language'] . '.',
				'Tone: ' . $s['tone'] . '.',
				'Do not make up facts, statistics, quotes, studies or external URLs. Any figures must be cautious general knowledge.',
				'Reply only with a valid JSON object that follows the given schema, with no extra text.',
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
		$lines[] = 'Website: ' . get_bloginfo( 'name' ) . ' (' . home_url( '/' ) . ').';
		if ( $s['site_niche'] ) {
			$lines[] = 'What the website is about: ' . $s['site_niche'];
		}
		if ( $s['audience'] ) {
			$lines[] = 'Target audience: ' . $s['audience'];
		}
		if ( '' !== $topic ) {
			$lines[] = 'Subject of today\'s article: ' . $topic;
		} else {
			$topics  = Approvia_Settings::topics();
			$lines[] = 'Choose a specific subject with real search intent within the website\'s field' . ( $topics ? ' (areas of interest: ' . implode( '; ', $topics ) . ')' : '' ) . '.';
		}
		if ( $s['keywords'] ) {
			$lines[] = 'Keywords of interest for the website (use them only where they fit naturally): ' . preg_replace( '/\s*\n\s*/', ', ', $s['keywords'] );
		}

		$recent = self::recent_titles();
		if ( $recent ) {
			$lines[] = "Do not repeat or closely vary these existing articles:\n- " . implode( "\n- ", $recent );
		}

		$links = self::internal_link_candidates();
		if ( $links ) {
			$list = array();
			foreach ( $links as $link ) {
				$list[] = $link['title'] . ' -> ' . $link['url'];
			}
			$lines[] = "If relevant, include 1 to 3 internal links (<a> tag) with descriptive anchor text to these published posts. Use only these exact URLs:\n- " . implode( "\n- ", $list );
		}

		$lines[] = '';
		$lines[] = 'SEO and writing requirements:';
		$lines[] = '- Approximate body length: ' . (int) $s['word_count'] . ' words.';
		$lines[] = '- Define one mid- or long-tail focus keyword (focus_keyword) and 3-6 secondary or semantic keywords.';
		$lines[] = '- title: compelling H1 title for the post, including the focus keyword.';
		$lines[] = '- seo_title: at most 60 characters, with the focus keyword near the start if possible.';
		$lines[] = '- meta_description: 140-155 characters, persuasive, with the focus keyword and a call to action.';
		$lines[] = '- slug: short (3-6 words), lowercase, no accents, hyphen-separated, with the focus keyword and no stop words.';
		$lines[] = '- excerpt: 1-2 sentence summary.';
		$lines[] = '- content_html: clean HTML WITHOUT an <h1> tag (the title is already the H1). An introduction with the focus keyword in the first 100 words. Hierarchical, descriptive <h2> and <h3> headings (keyword or synonyms in some of them), short paragraphs (<p>), lists (<ul>/<ol>) where helpful, <strong> for key ideas and a conclusion. Allowed tags only: p, h2, h3, h4, ul, ol, li, strong, em, a, blockquote, table, thead, tbody, tr, th, td.';
		if ( $s['add_faq'] ) {
			$lines[] = '- At the end, include a <h2>Frequently asked questions</h2> section (heading translated into the article language) with 3-4 questions in <h3> and answers in <p>.';
		}
		$lines[] = '- category: one short, general category for the article.';
		$lines[] = '- tags: between 3 and ' . max( 3, (int) $s['max_tags'] ) . ' short, relevant tags.';
		$lines[] = '- image_prompt: detailed description IN ENGLISH of a realistic photograph that illustrates the article (scene, subject, framing, light, lens). No text in the image.';
		$lines[] = '- image_search_query: 2-4 words IN ENGLISH to search a stock photo that illustrates the article (concrete visual concepts, e.g. "children reading classroom").';
		$lines[] = '- image_alt: descriptive alt text (max. 125 characters) in the article language, naturally including the focus keyword.';
		$lines[] = '- image_title and image_caption: short image title and caption in the article language.';
		if ( $s['extra_instructions'] ) {
			$lines[] = '';
			$lines[] = 'Extra instructions from the website owner: ' . $s['extra_instructions'];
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
				'meta_input'    => array( '_approvia_generated' => 1 ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// WordPress vacía el slug de las entradas "pendientes" creadas sin un usuario con
		// permiso de publicación (como ocurre en WP-Cron), así que lo fijamos directamente.
		update_post_meta( $post_id, '_approvia_slug', $a['slug'] );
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
				'meta_key'       => '_approvia_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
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
