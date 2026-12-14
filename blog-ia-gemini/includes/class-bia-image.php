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
