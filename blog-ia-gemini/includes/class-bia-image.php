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
 * Crea la imagen con Gemini y la adjunta como imagen destacada.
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

		$image = $client->generate_image( $settings['image_model'], $prompt, $settings['image_aspect'] );
		if ( is_wp_error( $image ) ) {
			return $image;
		}

		return self::save_attachment( $post_id, $image['data'], $image['mime'], $article );
	}

	/**
	 * Busca una foto gratuita en Pexels y la asigna como imagen destacada.
	 *
	 * Pexels permite descargar y usar sus fotos gratis, también con fines
	 * comerciales; pide mencionar al autor y a Pexels.
	 *
	 * @param int   $post_id Entrada.
	 * @param array $article Datos generados (image_search_query, image_alt, slug…).
	 * @return int|WP_Error ID del adjunto.
	 */
	public static function create_from_stock( $post_id, array $article ) {
		$key = BIA_Settings::pexels_key();
		if ( '' === $key ) {
			return new WP_Error( 'bia_no_pexels', __( 'Falta la clave de API de Pexels para usar fotos gratuitas.', 'blog-ia-gemini' ) );
		}

		$queries = array_filter(
			array(
				isset( $article['image_search_query'] ) ? $article['image_search_query'] : '',
				isset( $article['focus_keyword'] ) ? $article['focus_keyword'] : '',
				isset( $article['category'] ) ? $article['category'] : '',
			)
		);

		$photo = null;
		foreach ( $queries as $query ) {
			$photo = self::pexels_pick( $key, $query );
			if ( is_wp_error( $photo ) ) {
				return $photo;
			}
			if ( $photo ) {
				break;
			}
		}
		if ( ! $photo ) {
			return new WP_Error( 'bia_no_stock', __( 'No se encontró ninguna foto adecuada en Pexels.', 'blog-ia-gemini' ) );
		}

		$src      = ! empty( $photo['src']['large2x'] ) ? $photo['src']['large2x'] : ( ! empty( $photo['src']['large'] ) ? $photo['src']['large'] : $photo['src']['original'] );
		$response = wp_safe_remote_get( $src, array( 'timeout' => 60 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'bia_stock_download', __( 'No se pudo descargar la foto de Pexels.', 'blog-ia-gemini' ) );
		}
		$mime = strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' );

		$name = isset( $photo['photographer'] ) ? sanitize_text_field( $photo['photographer'] ) : '';
		/* translators: %s: nombre del fotógrafo. */
		$article['image_caption'] = sprintf( __( 'Foto de %s en Pexels', 'blog-ia-gemini' ), $name );

		$attachment_id = self::save_attachment( $post_id, wp_remote_retrieve_body( $response ), $mime ? $mime : 'image/jpeg', $article );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		update_post_meta( $attachment_id, '_bia_stock_source', 'pexels' );
		update_post_meta( $attachment_id, '_bia_stock_id', (int) $photo['id'] );
		update_post_meta( $attachment_id, '_bia_stock_url', esc_url_raw( $photo['url'] ) );

		$used   = (array) get_option( 'bia_used_stock', array() );
		$used[] = (int) $photo['id'];
		update_option( 'bia_used_stock', array_slice( array_unique( $used ), -300 ), false );

		if ( BIA_Settings::get( 'stock_credit' ) ) {
			$credit = sprintf(
				/* translators: 1: enlace al fotógrafo, 2: enlace a Pexels. */
				__( 'Foto de %1$s en %2$s', 'blog-ia-gemini' ),
				'<a href="' . esc_url( isset( $photo['photographer_url'] ) ? $photo['photographer_url'] : $photo['url'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $name ) . '</a>',
				'<a href="' . esc_url( $photo['url'] ) . '" rel="nofollow noopener" target="_blank">Pexels</a>'
			);
			$post = get_post( $post_id );
			// Se guarda directamente para que los filtros de contenido no quiten los atributos del enlace.
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_content' => $post->post_content . "\n<p class=\"bia-photo-credit\"><small>" . $credit . '</small></p>' ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
		}

		return $attachment_id;
	}

	/**
	 * Busca en Pexels y elige una foto horizontal que no se haya usado antes.
	 *
	 * @param string $key   Clave de API.
	 * @param string $query Búsqueda.
	 * @return array|null|WP_Error
	 */
	private static function pexels_pick( $key, $query ) {
		$url      = add_query_arg(
			array(
				'query'       => rawurlencode( $query ),
				'orientation' => 'landscape',
				'per_page'    => 30,
			),
			'https://api.pexels.com/v1/search'
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => $key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'bia_pexels_auth', __( 'La clave de API de Pexels no es válida.', 'blog-ia-gemini' ) );
		}
		if ( 200 !== $code ) {
			/* translators: %d: código HTTP. */
			return new WP_Error( 'bia_pexels', sprintf( __( 'Error de Pexels (HTTP %d).', 'blog-ia-gemini' ), $code ) );
		}
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$photos = isset( $data['photos'] ) && is_array( $data['photos'] ) ? $data['photos'] : array();
		$used   = array_map( 'intval', (array) get_option( 'bia_used_stock', array() ) );
		$fresh  = array();
		foreach ( $photos as $photo ) {
			if ( isset( $photo['id'], $photo['url'], $photo['src'] ) && ! in_array( (int) $photo['id'], $used, true ) ) {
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
