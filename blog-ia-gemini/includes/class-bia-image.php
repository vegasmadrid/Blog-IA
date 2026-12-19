<?php
/**
 * Generación y guardado de la imagen destacada.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea la imagen destacada con IA (Cloudflare o Gemini) o con fotos gratuitas.
 */
class BIA_Image {

	/**
	 * Genera la imagen y la asigna a la entrada.
	 *
	 * @param BIA_Gemini_Client $client  Cliente.
	 * @param int               $post_id Entrada.
	 * @param array             $article Datos generados (image_prompt, image_alt, image_title, slug).
	 * @return int|WP_Error ID del adjunto.
	 */
	public static function create_featured( BIA_Gemini_Client $client, $post_id, array $article ) {
		$settings = BIA_Settings::all();

		$prompt = trim(
			( isset( $article['image_prompt'] ) ? $article['image_prompt'] : $article['title'] ) . "\n\n" .
			$settings['image_style'] . "\n" .
			'La imagen no debe contener texto, letras, logotipos ni marcas de agua. Composición horizontal apta como imagen destacada de un artículo de blog.'
		);

		if ( 'cloudflare' === $settings['image_mode'] ) {
			$image = self::cloudflare_image( $prompt, $settings );
		} else {
			$image = $client->generate_image( $settings['image_model'], $prompt, $settings['image_aspect'] );
		}
		if ( is_wp_error( $image ) ) {
			return $image;
		}

		return self::save_attachment( $post_id, $image['data'], $image['mime'], $article );
	}

	/**
	 * Modelos de imagen de Cloudflare Workers AI.
	 *
	 * Coste aproximado en "neuronas" por imagen horizontal (la cuenta gratuita
	 * incluye 10.000 neuronas al día).
	 *
	 * @return array
	 */
	public static function cloudflare_models() {
		return array(
			'@cf/black-forest-labs/flux-1-schnell' => __( 'FLUX.1 schnell: rápido, ~100 neuronas por imagen (unas 100 imágenes gratis al día)', 'blog-ia-gemini' ),
			'@cf/leonardo/lucid-origin'            => __( 'Leonardo Lucid Origin: más realista, ~4.000 neuronas por imagen (unas 2 imágenes gratis al día)', 'blog-ia-gemini' ),
			'@cf/leonardo/phoenix-1.0'             => __( 'Leonardo Phoenix 1.0: ~3.300 neuronas por imagen (unas 3 imágenes gratis al día)', 'blog-ia-gemini' ),
		);
	}

	/**
	 * Genera una imagen con Cloudflare Workers AI.
	 *
	 * @param string $prompt   Prompt.
	 * @param array  $settings Ajustes.
	 * @return array|WP_Error Array con `data` y `mime`.
	 */
	public static function cloudflare_image( $prompt, array $settings ) {
		$account = BIA_Settings::cloudflare_account();
		$token   = BIA_Settings::cloudflare_token();
		if ( '' === $account || '' === $token ) {
			return new WP_Error( 'bia_no_cloudflare', __( 'Faltan el ID de cuenta o el token de API de Cloudflare.', 'blog-ia-gemini' ) );
		}
		$model = isset( self::cloudflare_models()[ $settings['cloudflare_model'] ] ) ? $settings['cloudflare_model'] : '@cf/black-forest-labs/flux-1-schnell';

		// Las indicaciones en inglés funcionan mejor con estos modelos; el límite es de 2.048 caracteres.
		$prompt = function_exists( 'mb_substr' ) ? mb_substr( $prompt, 0, 2000 ) : substr( $prompt, 0, 2000 );
		$body   = array( 'prompt' => $prompt );
		if ( false !== strpos( $model, 'flux-1-schnell' ) ) {
			$body['steps'] = 8; // Máximo permitido: mejor calidad.
		} else {
			list( $w, $h )  = self::size_for_aspect( $settings['image_aspect'] );
			$body['width']  = $w;
			$body['height'] = $h;
		}

		$response = wp_remote_post(
			sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s', rawurlencode( $account ), $model ),
			array(
				'timeout' => 120,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$raw  = wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 && 0 === strpos( $type, 'image/' ) ) {
			// Algunos modelos devuelven la imagen directamente.
			return array(
				'data' => $raw,
				'mime' => strtok( $type, ';' ),
			);
		}

		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 || empty( $data['success'] ) ) {
			$message = 'HTTP ' . $code;
			if ( ! empty( $data['errors'][0]['message'] ) ) {
				$message = $data['errors'][0]['message'];
			}
			if ( 429 === $code || false !== stripos( $message, 'neuron' ) || false !== stripos( $message, 'allocation' ) ) {
				$message .= ' ' . __( '(Puede que se haya agotado la cuota gratuita diaria de Cloudflare; se renueva a las 00:00 UTC.)', 'blog-ia-gemini' );
			}
			/* translators: %s: mensaje de error. */
			return new WP_Error( 'bia_cloudflare', sprintf( __( 'Error de Cloudflare Workers AI: %s', 'blog-ia-gemini' ), $message ), $code );
		}

		$b64 = isset( $data['result']['image'] ) ? $data['result']['image'] : '';
		$b64 = preg_replace( '#^data:image/[a-z]+;base64,#i', '', (string) $b64 );
		$bin = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $bin ) {
			return new WP_Error( 'bia_cloudflare_empty', __( 'Cloudflare Workers AI no devolvió ninguna imagen.', 'blog-ia-gemini' ) );
		}
		$info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bin ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return array(
			'data' => $bin,
			'mime' => ! empty( $info['mime'] ) ? $info['mime'] : 'image/jpeg',
		);
	}

	/**
	 * Tamaño en píxeles para una proporción.
	 *
	 * @param string $aspect 16:9, 3:2, 4:3 o 1:1.
	 * @return int[]
	 */
	private static function size_for_aspect( $aspect ) {
		$sizes = array(
			'16:9' => array( 1344, 768 ),
			'3:2'  => array( 1248, 832 ),
			'4:3'  => array( 1152, 864 ),
			'1:1'  => array( 1024, 1024 ),
		);
		return isset( $sizes[ $aspect ] ) ? $sizes[ $aspect ] : $sizes['16:9'];
	}

	/**
	 * Proveedores de fotos gratuitas activos, en orden de preferencia.
	 *
	 * @return string[]
	 */
	public static function stock_providers() {
		$providers = array();
		if ( '' !== BIA_Settings::pixabay_key() ) {
			$providers[] = 'pixabay';
		}
		if ( BIA_Settings::get( 'use_openverse' ) ) {
			$providers[] = 'openverse';
		}
		if ( '' !== BIA_Settings::pexels_key() ) {
			$providers[] = 'pexels';
		}
		return $providers;
	}

	/**
	 * Busca una foto gratuita (Pixabay, Openverse o Pexels, por ese orden)
	 * y la asigna como imagen destacada con el crédito correspondiente.
	 *
	 * @param int   $post_id Entrada.
	 * @param array $article Datos generados (image_search_query, image_alt, slug…).
	 * @return int|WP_Error ID del adjunto.
	 */
	public static function create_from_stock( $post_id, array $article ) {
		$providers = self::stock_providers();
		if ( ! $providers ) {
			return new WP_Error( 'bia_no_stock_provider', __( 'No hay ningún banco de fotos gratuitas configurado (añade la clave de Pixabay o activa Openverse).', 'blog-ia-gemini' ) );
		}

		$queries = array_values(
			array_unique(
				array_filter(
					array(
						isset( $article['image_search_query'] ) ? $article['image_search_query'] : '',
						isset( $article['focus_keyword'] ) ? $article['focus_keyword'] : '',
						isset( $article['category'] ) ? $article['category'] : '',
					)
				)
			)
		);

		$errors = array();
		foreach ( $providers as $provider ) {
			foreach ( $queries as $query ) {
				$photo = self::search( $provider, $query );
				if ( is_wp_error( $photo ) ) {
					$errors[] = $photo->get_error_message();
					continue 2; // Error del proveedor: pasa al siguiente.
				}
				if ( ! $photo ) {
					continue;
				}
				$attachment_id = self::save_stock_photo( $post_id, $article, $photo );
				if ( ! is_wp_error( $attachment_id ) ) {
					if ( $errors ) {
						BIA_Logger::log( 'error', implode( ' ', array_unique( $errors ) ) . ' ' . __( 'Se usó el siguiente banco de fotos.', 'blog-ia-gemini' ) );
					}
					return $attachment_id;
				}
				$errors[] = $attachment_id->get_error_message();
			}
		}

		$message = __( 'No se encontró ninguna foto gratuita adecuada.', 'blog-ia-gemini' );
		if ( $errors ) {
			$message .= ' ' . implode( ' ', array_unique( $errors ) );
		}
		return new WP_Error( 'bia_no_stock', $message );
	}

	/**
	 * Busca en un proveedor y devuelve una foto no usada, normalizada.
	 *
	 * @param string $provider pixabay|openverse|pexels.
	 * @param string $query    Búsqueda en inglés.
	 * @return array|null|WP_Error
	 */
	private static function search( $provider, $query ) {
		switch ( $provider ) {
			case 'pixabay':
				$url     = add_query_arg(
					array(
						'key'         => rawurlencode( BIA_Settings::pixabay_key() ),
						'q'           => rawurlencode( function_exists( 'mb_substr' ) ? mb_substr( $query, 0, 100 ) : substr( $query, 0, 100 ) ),
						'lang'        => 'en',
						'image_type'  => 'photo',
						'orientation' => 'horizontal',
						'safesearch'  => 'true',
						'min_width'   => 1200,
						'per_page'    => 30,
					),
					'https://pixabay.com/api/'
				);
				$headers = array();
				break;
			case 'openverse':
				$url     = add_query_arg(
					array(
						'q'            => rawurlencode( $query ),
						'license_type' => 'commercial,modification',
						'category'     => 'photograph',
						'aspect_ratio' => 'wide',
						'size'         => 'large',
						'mature'       => 'false',
						'page_size'    => 20,
					),
					'https://api.openverse.org/v1/images/'
				);
				$headers = array();
				break;
			default:
				$url     = add_query_arg(
					array(
						'query'       => rawurlencode( $query ),
						'orientation' => 'landscape',
						'per_page'    => 30,
					),
					'https://api.pexels.com/v1/search'
				);
				$headers = array( 'Authorization' => BIA_Settings::pexels_key() );
		}

		$labels   = array(
			'pixabay'   => 'Pixabay',
			'openverse' => 'Openverse',
			'pexels'    => 'Pexels',
		);
		$label    = $labels[ $provider ];
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'headers'    => $headers,
				'user-agent' => 'BlogConIA/' . BIA_VERSION . ' (WordPress plugin)',
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: 1: proveedor, 2: error. */
			return new WP_Error( 'bia_stock_http', sprintf( __( '%1$s: %2$s', 'blog-ia-gemini' ), $label, $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code || ( 'pixabay' === $provider && 400 === $code && false !== stripos( wp_remote_retrieve_body( $response ), 'key' ) ) ) {
			/* translators: %s: proveedor. */
			return new WP_Error( 'bia_stock_auth', sprintf( __( 'La clave de API de %s no es válida.', 'blog-ia-gemini' ), $label ) );
		}
		if ( 200 !== $code ) {
			/* translators: 1: proveedor, 2: código HTTP. */
			return new WP_Error( 'bia_stock_http', sprintf( __( 'Error de %1$s (HTTP %2$d).', 'blog-ia-gemini' ), $label, $code ) );
		}

		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$photos = array();
		if ( 'pixabay' === $provider && ! empty( $data['hits'] ) ) {
			foreach ( $data['hits'] as $h ) {
				if ( empty( $h['id'] ) || empty( $h['largeImageURL'] ) ) {
					continue;
				}
				$photos[] = array(
					'id'         => (string) $h['id'],
					'download'   => $h['largeImageURL'],
					'page_url'   => isset( $h['pageURL'] ) ? $h['pageURL'] : 'https://pixabay.com/',
					'author'     => isset( $h['user'] ) ? $h['user'] : '',
					'author_url' => isset( $h['user'], $h['user_id'] ) ? 'https://pixabay.com/users/' . rawurlencode( $h['user'] ) . '-' . (int) $h['user_id'] . '/' : '',
					'title'      => '',
					'license'    => '',
				);
			}
		} elseif ( 'openverse' === $provider && ! empty( $data['results'] ) ) {
			foreach ( $data['results'] as $r ) {
				if ( empty( $r['id'] ) || empty( $r['url'] ) ) {
					continue;
				}
				$license  = isset( $r['license'] ) ? strtolower( $r['license'] ) : '';
				$photos[] = array(
					'id'          => (string) $r['id'],
					'download'    => $r['url'],
					'page_url'    => ! empty( $r['foreign_landing_url'] ) ? $r['foreign_landing_url'] : 'https://openverse.org/image/' . rawurlencode( $r['id'] ),
					'author'      => isset( $r['creator'] ) ? $r['creator'] : '',
					'author_url'  => isset( $r['creator_url'] ) ? $r['creator_url'] : '',
					'title'       => isset( $r['title'] ) ? $r['title'] : '',
					'license'     => in_array( $license, array( 'cc0', 'pdm' ), true ) ? strtoupper( $license ) : trim( 'CC ' . strtoupper( $license ) . ' ' . ( isset( $r['license_version'] ) ? $r['license_version'] : '' ) ),
					'license_url' => isset( $r['license_url'] ) ? $r['license_url'] : '',
				);
			}
		} elseif ( 'pexels' === $provider && ! empty( $data['photos'] ) ) {
			foreach ( $data['photos'] as $p ) {
				if ( empty( $p['id'] ) || empty( $p['src'] ) ) {
					continue;
				}
				$photos[] = array(
					'id'         => (string) $p['id'],
					'download'   => ! empty( $p['src']['large2x'] ) ? $p['src']['large2x'] : ( ! empty( $p['src']['large'] ) ? $p['src']['large'] : $p['src']['original'] ),
					'page_url'   => isset( $p['url'] ) ? $p['url'] : 'https://www.pexels.com/',
					'author'     => isset( $p['photographer'] ) ? $p['photographer'] : '',
					'author_url' => isset( $p['photographer_url'] ) ? $p['photographer_url'] : '',
					'title'      => '',
					'license'    => '',
				);
			}
		}

		$used  = array_map( 'strval', (array) get_option( 'bia_used_stock', array() ) );
		$fresh = array();
		foreach ( $photos as $photo ) {
			$photo['provider'] = $provider;
			$photo['label']    = $label;
			if ( ! in_array( $provider . ':' . $photo['id'], $used, true ) ) {
				$fresh[] = $photo;
			}
		}
		if ( ! $fresh ) {
			return null;
		}
		// Elige al azar entre los 5 resultados más relevantes para variar.
		$top = array_slice( $fresh, 0, 5 );
		return $top[ array_rand( $top ) ];
	}

	/**
	 * Descarga la foto elegida, la guarda y añade el crédito.
	 *
	 * @param int   $post_id Entrada.
	 * @param array $article Artículo.
	 * @param array $photo   Foto normalizada.
	 * @return int|WP_Error
	 */
	private static function save_stock_photo( $post_id, array $article, array $photo ) {
		$response = wp_safe_remote_get(
			$photo['download'],
			array(
				'timeout'    => 60,
				'user-agent' => 'BlogConIA/' . BIA_VERSION . ' (WordPress plugin)',
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			/* translators: %s: proveedor. */
			return new WP_Error( 'bia_stock_download', sprintf( __( 'No se pudo descargar la foto de %s.', 'blog-ia-gemini' ), $photo['label'] ) );
		}
		$mime = strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' );

		$author = sanitize_text_field( $photo['author'] );
		$plain  = self::credit( $photo, false );

		$article['image_caption'] = $plain;
		$attachment_id            = self::save_attachment( $post_id, wp_remote_retrieve_body( $response ), $mime ? $mime : 'image/jpeg', $article );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		update_post_meta( $attachment_id, '_bia_stock_source', $photo['provider'] );
		update_post_meta( $attachment_id, '_bia_stock_id', sanitize_text_field( $photo['id'] ) );
		update_post_meta( $attachment_id, '_bia_stock_url', esc_url_raw( $photo['page_url'] ) );
		update_post_meta( $attachment_id, '_bia_stock_author', $author );
		if ( $photo['license'] ) {
			update_post_meta( $attachment_id, '_bia_stock_license', sanitize_text_field( $photo['license'] ) );
		}

		$used   = (array) get_option( 'bia_used_stock', array() );
		$used[] = $photo['provider'] . ':' . $photo['id'];
		update_option( 'bia_used_stock', array_slice( array_values( array_unique( array_map( 'strval', $used ) ) ), -300 ), false );

		// Las licencias Creative Commons (Openverse) obligan a citar autor y licencia.
		if ( BIA_Settings::get( 'stock_credit' ) || 'openverse' === $photo['provider'] ) {
			$post = get_post( $post_id );
			// Se guarda directamente para que los filtros de contenido no quiten los atributos del enlace.
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_content' => $post->post_content . "\n<p class=\"bia-photo-credit\"><small>" . self::credit( $photo, true ) . '</small></p>' ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
		}

		return $attachment_id;
	}

	/**
	 * Texto de crédito de la foto.
	 *
	 * @param array $photo Foto normalizada.
	 * @param bool  $html  Con enlaces.
	 * @return string
	 */
	private static function credit( array $photo, $html ) {
		$link = static function ( $url, $text ) use ( $html ) {
			$text = esc_html( $text );
			return $html && $url ? '<a href="' . esc_url( $url ) . '" rel="nofollow noopener" target="_blank">' . $text . '</a>' : $text;
		};

		$author = '' !== trim( (string) $photo['author'] ) ? $photo['author'] : __( 'autor desconocido', 'blog-ia-gemini' );

		if ( 'openverse' === $photo['provider'] ) {
			$title = '' !== trim( (string) $photo['title'] ) ? '«' . $photo['title'] . '»' : __( 'Foto', 'blog-ia-gemini' );
			return sprintf(
				/* translators: 1: título, 2: autor, 3: licencia. */
				__( '%1$s de %2$s, con licencia %3$s', 'blog-ia-gemini' ),
				$link( $photo['page_url'], $title ),
				$link( $photo['author_url'], $author ),
				$link( isset( $photo['license_url'] ) ? $photo['license_url'] : '', $photo['license'] )
			);
		}

		return sprintf(
			/* translators: 1: autor, 2: banco de imágenes. */
			__( 'Foto de %1$s en %2$s', 'blog-ia-gemini' ),
			$link( $photo['author_url'], $author ),
			$link( $photo['page_url'], $photo['label'] )
		);
	}

	/**
	 * Guarda una imagen en la biblioteca de medios y la pone como destacada.
	 *
	 * @param int    $post_id Entrada.
	 * @param string $bin     Datos binarios.
	 * @param string $mime    Tipo MIME.
	 * @param array  $article Datos del artículo.
	 * @return int|WP_Error
	 */
	private static function save_attachment( $post_id, $bin, $mime, array $article ) {
		$image = array(
			'data' => $bin,
			'mime' => $mime,
		);

		$extensions = array(
			'image/png'  => 'png',
			'image/jpeg' => 'jpg',
			'image/webp' => 'webp',
		);
		$ext = isset( $extensions[ $image['mime'] ] ) ? $extensions[ $image['mime'] ] : 'png';

		$slug     = ! empty( $article['slug'] ) ? sanitize_title( $article['slug'] ) : 'entrada-' . $post_id;
		$filename = $slug . '.' . $ext;

		$upload = wp_upload_bits( $filename, null, $image['data'] );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'bia_upload', $upload['error'] );
		}

		// Comprueba que realmente es una imagen.
		$check = wp_check_filetype_and_ext( $upload['file'], $filename );
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
			wp_delete_file( $upload['file'] );
			return new WP_Error( 'bia_not_image', __( 'El archivo generado no es una imagen válida.', 'blog-ia-gemini' ) );
		}

		$alt   = isset( $article['image_alt'] ) ? sanitize_text_field( $article['image_alt'] ) : '';
		$title = isset( $article['image_title'] ) ? sanitize_text_field( $article['image_title'] ) : $alt;

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $check['type'],
				'post_title'     => $title ? $title : sanitize_text_field( $article['title'] ),
				'post_content'   => '',
				'post_excerpt'   => isset( $article['image_caption'] ) ? sanitize_text_field( $article['image_caption'] ) : '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $upload['file'] );
			return $attachment_id;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $attachment_id, '_bia_generated', 1 );
		set_post_thumbnail( $post_id, $attachment_id );

		return $attachment_id;
	}
}
