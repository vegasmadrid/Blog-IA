<?php
/**
 * Proveedores de IA para el texto: Gemini, Groq, Mistral, OpenRouter,
 * DeepSeek, OpenAI y Claude (Anthropic).
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envía los prompts de texto al proveedor elegido en los ajustes.
 */
class BIA_AI {

	/**
	 * Proveedores disponibles.
	 *
	 * Los modelos se pueden cambiar en los ajustes; estos son solo sugerencias
	 * comprobadas en la documentación de cada proveedor (diciembre de 2026).
	 *
	 * @return array
	 */
	public static function providers() {
		return array(
			'gemini'     => array(
				'label'   => 'Google Gemini',
				'note'    => __( 'Nivel gratuito con límites diarios. La misma clave sirve para las imágenes con IA.', 'blog-ia-gemini' ),
				'key_url' => 'https://aistudio.google.com/apikey',
				'model'   => 'gemini-3.8-flash',
				'models'  => array( 'gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-4-argon' ),
			),
			'groq'       => array(
				'label'    => 'Groq',
				'note'     => __( 'Gratis con límites por minuto y por día. Muy rápido, con modelos abiertos.', 'blog-ia-gemini' ),
				'key_url'  => 'https://console.groq.com/keys',
				'model'    => 'openai/gpt-oss-120b',
				'models'   => array( 'openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'openai/gpt-oss-20b' ),
				'endpoint' => 'https://api.groq.com/openai/v1/chat/completions',
			),
			'mistral'    => array(
				'label'    => 'Mistral AI',
				'note'     => __( 'Tiene un plan gratuito "Experiment" para pruebas con límites bajos.', 'blog-ia-gemini' ),
				'key_url'  => 'https://console.mistral.ai/api-keys',
				'model'    => 'mistral-large-latest',
				'models'   => array( 'mistral-large-latest', 'mistral-small-latest' ),
				'endpoint' => 'https://api.mistral.ai/v1/chat/completions',
			),
			'openrouter' => array(
				'label'    => 'OpenRouter',
				'note'     => __( 'Una sola clave para muchos modelos. "openrouter/free" elige un modelo gratuito.', 'blog-ia-gemini' ),
				'key_url'  => 'https://openrouter.ai/keys',
				'model'    => 'openrouter/free',
				'models'   => array( 'openrouter/free', 'deepseek/deepseek-v4-pro', 'anthropic/claude-sonnet-5-5', 'google/gemini-3.8-flash' ),
				'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
			),
			'deepseek'   => array(
				'label'    => 'DeepSeek',
				'note'     => __( 'De pago, pero muy barato (céntimos al mes con una entrada diaria).', 'blog-ia-gemini' ),
				'key_url'  => 'https://platform.deepseek.com/api_keys',
				'model'    => 'deepseek-flash',
				'models'   => array( 'deepseek-flash', 'deepseek-v4-pro' ),
				'endpoint' => 'https://api.deepseek.com/chat/completions',
			),
			'openai'     => array(
				'label'    => 'OpenAI (ChatGPT)',
				'note'     => __( 'De pago. Muy buena calidad de redacción.', 'blog-ia-gemini' ),
				'key_url'  => 'https://platform.openai.com/api-keys',
				'model'    => 'gpt-6.2-sol',
				'models'   => array( 'gpt-6.2-sol', 'gpt-6-luna', 'gpt-6.3-astra' ),
				'endpoint' => 'https://api.openai.com/v1/chat/completions',
			),
			'anthropic'  => array(
				'label'   => 'Claude (Anthropic)',
				'note'    => __( 'De pago. Muy buena calidad de redacción en español. Haiku es la opción más barata.', 'blog-ia-gemini' ),
				'key_url' => 'https://platform.claude.com/settings/keys',
				'model'   => 'claude-opus-5-5',
				'models'  => array( 'claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5' ),
			),
		);
	}

	/**
	 * Proveedor elegido.
	 *
	 * @return string
	 */
	public static function current() {
		$p = (string) BIA_Settings::get( 'text_provider' );
		return array_key_exists( $p, self::providers() ) ? $p : 'gemini';
	}

	/**
	 * Nombre legible del proveedor.
	 *
	 * @param string $provider Proveedor (vacío = el elegido).
	 * @return string
	 */
	public static function label( $provider = '' ) {
		$all = self::providers();
		$p   = $provider ? $provider : self::current();
		return isset( $all[ $p ] ) ? $all[ $p ]['label'] : $p;
	}

	/**
	 * Clave de API del proveedor. La constante BIA_{PROVEEDOR}_API_KEY tiene prioridad.
	 *
	 * @param string $provider Proveedor (vacío = el elegido).
	 * @return string
	 */
	public static function key( $provider = '' ) {
		$p = $provider ? $provider : self::current();
		if ( 'gemini' === $p ) {
			return BIA_Settings::api_key();
		}
		$const = 'BIA_' . strtoupper( $p ) . '_API_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$keys = (array) BIA_Settings::get( 'provider_keys' );
		return isset( $keys[ $p ] ) ? (string) $keys[ $p ] : '';
	}

	/**
	 * Modelo del proveedor.
	 *
	 * @param string $provider Proveedor (vacío = el elegido).
	 * @return string
	 */
	public static function model( $provider = '' ) {
		$p = $provider ? $provider : self::current();
		if ( 'gemini' === $p ) {
			return (string) BIA_Settings::get( 'text_model' );
		}
		$models = (array) BIA_Settings::get( 'provider_models' );
		$all    = self::providers();
		return ! empty( $models[ $p ] ) ? (string) $models[ $p ] : $all[ $p ]['model'];
	}

	/**
	 * Genera una respuesta JSON con el proveedor elegido.
	 *
	 * @param string $system Instrucciones de sistema.
	 * @param string $prompt Prompt.
	 * @param array  $schema Esquema JSON.
	 * @return array|WP_Error
	 */
	public static function generate_json( $system, $prompt, array $schema ) {
		$p   = self::current();
		$key = self::key( $p );
		if ( '' === $key ) {
			/* translators: %s: proveedor. */
			return new WP_Error( 'bia_no_key', sprintf( __( 'Falta la clave de API de %s en Ajustes > Blog IA Gemini.', 'blog-ia-gemini' ), self::label( $p ) ) );
		}

		if ( 'gemini' === $p ) {
			$client = new BIA_Gemini_Client( $key );
			return $client->generate_json( self::model( $p ), $system, $prompt, $schema );
		}
		if ( 'anthropic' === $p ) {
			return self::anthropic_json( $key, self::model( $p ), $system, $prompt, $schema );
		}
		return self::openai_compatible_json( $p, $key, self::model( $p ), $system, $prompt, $schema );
	}

	/**
	 * Prueba de conexión.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$result = self::generate_json(
			'Respondes solo con JSON válido.',
			'Devuelve {"ok": true}.',
			array(
				'type'       => 'object',
				'properties' => array( 'ok' => array( 'type' => 'boolean' ) ),
				'required'   => array( 'ok' ),
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Texto con el esquema para los proveedores que no lo reciben aparte.
	 *
	 * @param array $schema Esquema.
	 * @return string
	 */
	private static function schema_hint( array $schema ) {
		return "\n\nResponde únicamente con un objeto JSON válido (sin Markdown ni texto alrededor) que cumpla este esquema JSON:\n" . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Groq, Mistral, OpenRouter, DeepSeek y OpenAI (formato "chat completions").
	 *
	 * @param string $p      Proveedor.
	 * @param string $key    Clave.
	 * @param string $model  Modelo.
	 * @param string $system Sistema.
	 * @param string $prompt Prompt.
	 * @param array  $schema Esquema.
	 * @return array|WP_Error
	 */
	private static function openai_compatible_json( $p, $key, $model, $system, $prompt, array $schema ) {
		$all     = self::providers();
		$headers = array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $key,
		);
		if ( 'openrouter' === $p ) {
			$headers['HTTP-Referer'] = home_url( '/' );
			$headers['X-Title']      = 'Blog IA Gemini (WordPress)';
		}

		$base = array(
			'model'    => $model,
			'messages' => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $prompt . self::schema_hint( $schema ),
				),
			),
		);

		// Primero con modo JSON; si el modelo no lo admite (400), sin él.
		$variants   = array( array( 'response_format' => array( 'type' => 'json_object' ) ), array() );
		$last_error = null;
		foreach ( $variants as $extra ) {
			$data = self::post( $all[ $p ]['endpoint'], $headers, array_merge( $base, $extra ), $p, $model );
			if ( is_wp_error( $data ) ) {
				$last_error = $data;
				if ( 400 === (int) $data->get_error_data() ) {
					continue;
				}
				return $data;
			}
			$text = isset( $data['choices'][0]['message']['content'] ) && is_string( $data['choices'][0]['message']['content'] ) ? $data['choices'][0]['message']['content'] : '';
			// Algunos modelos razonadores devuelven el pensamiento entre etiquetas <think>.
			$text = preg_replace( '#<think>.*?</think>#s', '', $text );
			$json = BIA_Gemini_Client::decode_json( $text );
			if ( is_array( $json ) ) {
				return $json;
			}
			$finish     = isset( $data['choices'][0]['finish_reason'] ) ? $data['choices'][0]['finish_reason'] : '';
			$last_error = new WP_Error(
				'bia_bad_json',
				'length' === $finish
					/* translators: %s: proveedor. */
					? sprintf( __( 'La respuesta de %s se cortó por longitud. Prueba con menos palabras por entrada o con otro modelo.', 'blog-ia-gemini' ), self::label( $p ) )
					/* translators: %s: proveedor. */
					: sprintf( __( '%s no devolvió un JSON válido.', 'blog-ia-gemini' ), self::label( $p ) )
			);
		}
		return $last_error;
	}

	/**
	 * Claude (API de Mensajes de Anthropic).
	 *
	 * @param string $key    Clave.
	 * @param string $model  Modelo.
	 * @param string $system Sistema.
	 * @param string $prompt Prompt.
	 * @param array  $schema Esquema.
	 * @return array|WP_Error
	 */
	private static function anthropic_json( $key, $model, $system, $prompt, array $schema ) {
		$headers = array(
			'Content-Type'      => 'application/json',
			'x-api-key'         => $key,
			'anthropic-version' => '2026-10-21',
		);
		$base    = array(
			'model'      => $model,
			'max_tokens' => 16000,
			'system'     => $system,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
		);
		$format  = array(
			'output_config' => array(
				'format' => array(
					'type'   => 'json_schema',
					'schema' => self::strict_schema( $schema ),
				),
			),
		);

		// 1) Salida estructurada + modelo de respaldo si el principal rechaza la petición.
		// 2) Solo salida estructurada. 3) Solo el prompt con el esquema en el texto.
		$variants = array(
			array( array_merge( $format, array( 'fallbacks' => 'default' ) ), array( 'anthropic-beta' => 'server-side-fallback-2026-07-01' ) ),
			array( $format, array() ),
			array(
				array(
					'messages' => array(
						array(
							'role'    => 'user',
							'content' => $prompt . self::schema_hint( $schema ),
						),
					),
				),
				array(),
			),
		);

		$last_error = null;
		foreach ( $variants as $variant ) {
			list( $extra, $extra_headers ) = $variant;
			$data                          = self::post( 'https://api.anthropic.com/v1/messages', array_merge( $headers, $extra_headers ), array_merge( $base, $extra ), 'anthropic', $model );
			if ( is_wp_error( $data ) ) {
				$last_error = $data;
				if ( 400 === (int) $data->get_error_data() ) {
					continue;
				}
				return $data;
			}
			$stop = isset( $data['stop_reason'] ) ? $data['stop_reason'] : '';
			if ( 'refusal' === $stop ) {
				return new WP_Error( 'bia_refusal', __( 'Claude rechazó generar este contenido. Prueba con otro tema.', 'blog-ia-gemini' ) );
			}
			$text = '';
			foreach ( isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array() as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
			$json = BIA_Gemini_Client::decode_json( $text );
			if ( is_array( $json ) ) {
				return $json;
			}
			$last_error = new WP_Error(
				'bia_bad_json',
				'max_tokens' === $stop
					? __( 'La respuesta de Claude se cortó por longitud. Prueba con menos palabras por entrada.', 'blog-ia-gemini' )
					: __( 'Claude no devolvió un JSON válido.', 'blog-ia-gemini' )
			);
		}
		return $last_error;
	}

	/**
	 * Añade additionalProperties: false a los objetos (lo exige la salida estructurada de Claude).
	 *
	 * @param array $schema Esquema.
	 * @return array
	 */
	private static function strict_schema( array $schema ) {
		if ( isset( $schema['type'] ) && 'object' === $schema['type'] ) {
			$schema['additionalProperties'] = false;
			if ( isset( $schema['properties'] ) ) {
				foreach ( $schema['properties'] as $k => $sub ) {
					$schema['properties'][ $k ] = is_array( $sub ) ? self::strict_schema( $sub ) : $sub;
				}
			}
		}
		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = self::strict_schema( $schema['items'] );
		}
		return $schema;
	}

	/**
	 * Petición HTTP común.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Cabeceras.
	 * @param array  $body    Cuerpo.
	 * @param string $p       Proveedor.
	 * @param string $model   Modelo.
	 * @return array|WP_Error
	 */
	private static function post( $url, array $headers, array $body, $p, $model ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => (int) apply_filters( 'bia_ai_timeout', 300, $p ),
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = 'HTTP ' . $code;
			if ( isset( $data['error']['message'] ) ) {
				$message = $data['error']['message'];
			} elseif ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
				$message = $data['message'];
			}
			/* translators: 1: proveedor, 2: modelo, 3: error. */
			return new WP_Error( 'bia_http', sprintf( __( 'Error de %1$s (%2$s): %3$s', 'blog-ia-gemini' ), self::label( $p ), $model, $message ), $code );
		}
		return is_array( $data ) ? $data : new WP_Error( 'bia_bad_response', __( 'Respuesta no válida del proveedor de IA.', 'blog-ia-gemini' ) );
	}
}
