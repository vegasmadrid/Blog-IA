<?php
/**
 * Cliente mínimo de la API REST de Gemini (generateContent).
 *
 * Documentación: https://ai.google.dev/gemini-api/docs
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Llama a los modelos de texto e imagen de Gemini.
 */
class BIA_Gemini_Client {

	/**
	 * Clave de API.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Constructor.
	 *
	 * @param string $api_key Clave de API de Google AI Studio.
	 */
	public function __construct( $api_key ) {
		$this->api_key = (string) $api_key;
	}

	/**
	 * URL base de la API. Se puede cambiar con el filtro `bia_gemini_api_base`.
	 *
	 * @return string
	 */
	private function base_url() {
		return untrailingslashit( apply_filters( 'bia_gemini_api_base', 'https://generativelanguage.googleapis.com/v1beta' ) );
	}

	/**
	 * Genera una respuesta JSON a partir de un prompt.
	 *
	 * Primero pide salida estructurada con esquema. Si la API rechaza esa
	 * configuración (cambia entre versiones), reintenta con el formato
	 * anterior y, por último, solo con el prompt.
	 *
	 * @param string $model  Modelo de texto.
	 * @param string $system Instrucciones de sistema.
	 * @param string $prompt Prompt del usuario.
	 * @param array  $schema Esquema JSON esperado.
	 * @return array|WP_Error
	 */
	public function generate_json( $model, $system, $prompt, array $schema ) {
		$base = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
			'contents'          => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $prompt ) ),
				),
			),
		);

		$variants = array(
			array(
				'responseFormat' => array(
					'text' => array(
						'mimeType' => 'APPLICATION_JSON',
						'schema'   => $schema,
					),
				),
			),
			array(
				'responseMimeType'   => 'application/json',
				'responseJsonSchema' => $schema,
			),
			array( 'responseMimeType' => 'application/json' ),
			array(),
		);

		$last_error = null;
		foreach ( $variants as $config ) {
			$body = $base;
			$body['generationConfig'] = (object) array_merge( array( 'temperature' => 0.8 ), $config );

			$response = $this->request( $model, $body );
			if ( is_wp_error( $response ) ) {
				$last_error = $response;
				// Solo reintenta con otra configuración si fue un error de petición (400).
				if ( 400 === (int) $response->get_error_data() ) {
					continue;
				}
				return $response;
			}

			$text = $this->extract_text( $response );
			$data = self::decode_json( $text );
			if ( is_array( $data ) ) {
				return $data;
			}
			$last_error = new WP_Error( 'bia_bad_json', __( 'Gemini no devolvió un JSON válido.', 'blog-ia-gemini' ) );
		}

		return $last_error ? $last_error : new WP_Error( 'bia_unknown', __( 'Error desconocido al llamar a Gemini.', 'blog-ia-gemini' ) );
	}

	/**
	 * Genera una imagen.
	 *
	 * @param string $model  Modelo de imagen (Nano Banana / Gemini image).
	 * @param string $prompt Descripción de la imagen.
	 * @param string $aspect Relación de aspecto, por ejemplo 16:9.
	 * @return array|WP_Error Array con `data` (binario) y `mime`.
	 */
	public function generate_image( $model, $prompt, $aspect = '16:9' ) {
		$base = array(
			'contents' => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $prompt ) ),
				),
			),
		);

		$variants = array(
			array(
				'responseModalities' => array( 'IMAGE' ),
				'responseFormat'     => array( 'image' => array( 'aspectRatio' => $aspect ) ),
			),
			array(
				'responseModalities' => array( 'TEXT', 'IMAGE' ),
				'imageConfig'        => array( 'aspectRatio' => $aspect ),
			),
			array( 'responseModalities' => array( 'TEXT', 'IMAGE' ) ),
		);

		$last_error = null;
		foreach ( $variants as $config ) {
			$body                     = $base;
			$body['generationConfig'] = $config;

			$response = $this->request( $model, $body );
			if ( is_wp_error( $response ) ) {
				$last_error = $response;
				if ( 400 === (int) $response->get_error_data() ) {
					continue;
				}
				return $response;
			}

			$image = $this->extract_image( $response );
			if ( $image ) {
				return $image;
			}
			$last_error = new WP_Error( 'bia_no_image', __( 'El modelo de imagen no devolvió ninguna imagen.', 'blog-ia-gemini' ) );
		}

		return $last_error;
	}

	/**
	 * Prueba rápida de conexión.
	 *
	 * @param string $model Modelo de texto.
	 * @return true|WP_Error
	 */
	public function test( $model ) {
		$response = $this->request(
			$model,
			array(
				'contents' => array(
					array(
						'role'  => 'user',
						'parts' => array( array( 'text' => 'Responde solo con la palabra OK.' ) ),
					),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return '' !== $this->extract_text( $response ) ? true : new WP_Error( 'bia_empty', __( 'Respuesta vacía.', 'blog-ia-gemini' ) );
	}

	/**
	 * Hace la petición HTTP a generateContent.
	 *
	 * @param string $model Modelo.
	 * @param array  $body  Cuerpo de la petición.
	 * @return array|WP_Error
	 */
	private function request( $model, array $body ) {
		if ( '' === $this->api_key ) {
			return new WP_Error( 'bia_no_key', __( 'Falta la clave de API de Gemini.', 'blog-ia-gemini' ) );
		}

		$url = sprintf( '%s/models/%s:generateContent', $this->base_url(), rawurlencode( $model ) );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => (int) apply_filters( 'bia_gemini_timeout', 180 ),
				'headers' => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $this->api_key,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			/* translators: 1: modelo, 2: mensaje de error. */
			return new WP_Error( 'bia_http', sprintf( __( 'Error de Gemini (%1$s): %2$s', 'blog-ia-gemini' ), $model, $message ), $code );
		}

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'bia_bad_response', __( 'Respuesta de Gemini no válida.', 'blog-ia-gemini' ) );
		}

		if ( empty( $data['candidates'] ) && isset( $data['promptFeedback']['blockReason'] ) ) {
			/* translators: %s: motivo del bloqueo. */
			return new WP_Error( 'bia_blocked', sprintf( __( 'Gemini bloqueó la petición: %s', 'blog-ia-gemini' ), $data['promptFeedback']['blockReason'] ) );
		}

		return $data;
	}

	/**
	 * Partes de la primera respuesta candidata.
	 *
	 * @param array $response Respuesta.
	 * @return array
	 */
	private function parts( array $response ) {
		return isset( $response['candidates'][0]['content']['parts'] ) && is_array( $response['candidates'][0]['content']['parts'] )
			? $response['candidates'][0]['content']['parts']
			: array();
	}

	/**
	 * Une el texto de la respuesta (ignorando los "pensamientos").
	 *
	 * @param array $response Respuesta.
	 * @return string
	 */
	private function extract_text( array $response ) {
		$text = '';
		foreach ( $this->parts( $response ) as $part ) {
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			if ( isset( $part['text'] ) ) {
				$text .= $part['text'];
			}
		}
		return trim( $text );
	}

	/**
	 * Extrae la imagen final (la última que no sea un "pensamiento").
	 *
	 * @param array $response Respuesta.
	 * @return array|null
	 */
	private function extract_image( array $response ) {
		$found = null;
		foreach ( $this->parts( $response ) as $part ) {
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			$inline = isset( $part['inlineData'] ) ? $part['inlineData'] : ( isset( $part['inline_data'] ) ? $part['inline_data'] : null );
			if ( ! $inline || empty( $inline['data'] ) ) {
				continue;
			}
			$mime = isset( $inline['mimeType'] ) ? $inline['mimeType'] : ( isset( $inline['mime_type'] ) ? $inline['mime_type'] : 'image/png' );
			$bin  = base64_decode( $inline['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false !== $bin ) {
				$found = array(
					'data' => $bin,
					'mime' => $mime,
				);
			}
		}
		return $found;
	}

	/**
	 * Decodifica JSON aunque venga envuelto en ```json ... ``` o con texto alrededor.
	 *
	 * @param string $text Texto.
	 * @return array|null
	 */
	public static function decode_json( $text ) {
		$text = trim( (string) $text );
		$data = json_decode( $text, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$text  = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false === $start || false === $end || $end <= $start ) {
			return null;
		}
		$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
		return is_array( $data ) ? $data : null;
	}
}
