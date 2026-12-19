<?php
/**
 * Proveedores de IA para el texto: Gemini, Groq, Mistral, OpenRouter,
 * DeepSeek, OpenAI y Claude (Anthropic).
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envía los prompts de texto al proveedor elegido en los ajustes.
 */
class Approvia_AI {

	/**
	 * Proveedores disponibles.
	 *
	 * Los modelos se pueden cambiar en los ajustes; estos son solo sugerencias
	 * comprobadas en la documentación de cada proveedor (diciembre de 2026).
	 *
	 * @return array
	 */
	public static function providers() {
		$providers = array(
			'gemini'     => array(
				'label'   => 'Google Gemini',
				'note'    => __( 'Free tier with daily limits. The same key works for AI images.', 'approvia' ),
				'key_url' => 'https://aistudio.google.com/apikey',
				'model'   => 'gemini-3.8-flash',
				'models'  => array( 'gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-4-argon' ),
			),
			'groq'       => array(
				'label'    => 'Groq',
				'note'     => __( 'Free with per-minute and per-day limits. Very fast, with open models.', 'approvia' ),
				'key_url'  => 'https://console.groq.com/keys',
				'model'    => 'openai/gpt-oss-120b',
				'models'   => array( 'openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'openai/gpt-oss-20b' ),
				'endpoint' => 'https://api.groq.com/openai/v1/chat/completions',
			),
			'mistral'    => array(
				'label'    => 'Mistral AI',
				'note'     => __( 'Has a free "Experiment" plan for testing with low limits.', 'approvia' ),
				'key_url'  => 'https://console.mistral.ai/api-keys',
				'model'    => 'mistral-large-latest',
				'models'   => array( 'mistral-large-latest', 'mistral-small-latest' ),
				'endpoint' => 'https://api.mistral.ai/v1/chat/completions',
			),
			'openrouter' => array(
				'label'    => 'OpenRouter',
				'note'     => __( 'One key for many models. "openrouter/free" picks a free model.', 'approvia' ),
				'key_url'  => 'https://openrouter.ai/keys',
				'model'    => 'openrouter/free',
				'models'   => array( 'openrouter/free', 'deepseek/deepseek-v4-pro', 'anthropic/claude-sonnet-5-5', 'google/gemini-3.8-flash' ),
				'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
			),
			'deepseek'   => array(
				'label'    => 'DeepSeek',
				'note'     => __( 'Paid, but very cheap (cents a month for one post a day).', 'approvia' ),
				'key_url'  => 'https://platform.deepseek.com/api_keys',
				'model'    => 'deepseek-flash',
				'models'   => array( 'deepseek-flash', 'deepseek-v4-pro' ),
				'endpoint' => 'https://api.deepseek.com/chat/completions',
			),
			'openai'     => array(
				'label'    => 'OpenAI (ChatGPT)',
				'note'     => __( 'Paid. Very good writing quality.', 'approvia' ),
				'key_url'  => 'https://platform.openai.com/api-keys',
				'model'    => 'gpt-6.2-sol',
				'models'   => array( 'gpt-6.2-sol', 'gpt-6-luna', 'gpt-6.3-astra' ),
				'endpoint' => 'https://api.openai.com/v1/chat/completions',
			),
			'anthropic'  => array(
				'label'   => 'Claude (Anthropic)',
				'note'    => __( 'Paid. Very good writing quality in many languages. Haiku is the cheapest option.', 'approvia' ),
				'key_url' => 'https://platform.claude.com/settings/keys',
				'model'   => 'claude-opus-5-5',
				'models'  => array( 'claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5' ),
			),
		);

		// IA integrada en WordPress 7.0+ (Ajustes > Conectores): no necesita clave aquí.
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$providers = array(
				'wordpress' => array(
					'label'   => __( 'WordPress AI (Settings > Connectors)', 'approvia' ),
					'note'    => __( 'Uses the AI service already connected to your site in Settings > Connectors (WordPress 7.0 or later). No API key is needed here.', 'approvia' ),
					'key_url' => admin_url( 'options-connectors.php' ),
					'model'   => 'auto',
					'models'  => array(),
				),
			) + $providers;
		}

		/**
		 * Filters the available text AI providers.
		 *
		 * @param array $providers Providers.
		 */
		return apply_filters( 'approvia_text_providers', $providers );
	}

	/**
	 * Proveedor elegido.
	 *
	 * @return string
	 */
	public static function current() {
		$p = (string) Approvia_Settings::get( 'text_provider' );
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
	 * Clave de API del proveedor. La constante APPROVIA_{PROVEEDOR}_API_KEY tiene prioridad.
	 *
	 * @param string $provider Proveedor (vacío = el elegido).
	 * @return string
	 */
	public static function key( $provider = '' ) {
		$p = $provider ? $provider : self::current();
		if ( 'gemini' === $p ) {
			return Approvia_Settings::api_key();
		}
		if ( 'wordpress' === $p ) {
			// Lo gestiona WordPress: valor simbólico para indicar que no falta nada.
			return function_exists( 'wp_ai_client_prompt' ) ? 'wordpress' : '';
		}
		$const = 'APPROVIA_' . strtoupper( $p ) . '_API_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$keys = (array) Approvia_Settings::get( 'provider_keys' );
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
			return (string) Approvia_Settings::get( 'text_model' );
		}
		if ( 'wordpress' === $p ) {
			return 'auto';
		}
		$models = (array) Approvia_Settings::get( 'provider_models' );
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
			return new WP_Error( 'approvia_no_key', sprintf( __( 'The %s API key is missing in Settings > Approvia.', 'approvia' ), self::label( $p ) ) );
		}

		if ( 'gemini' === $p ) {
			$client = new Approvia_Gemini_Client( $key );
			return $client->generate_json( self::model( $p ), $system, $prompt, $schema );
		}
		if ( 'wordpress' === $p ) {
			return self::wordpress_json( $system, $prompt, $schema );
		}
		if ( 'anthropic' === $p ) {
			return self::anthropic_json( $key, self::model( $p ), $system, $prompt, $schema );
		}
		return self::openai_compatible_json( $p, $key, self::model( $p ), $system, $prompt, $schema );
	}

	/**
	 * Genera JSON con el cliente de IA de WordPress (7.0+).
	 *
	 * @param string $system Instrucciones de sistema.
	 * @param string $prompt Prompt.
	 * @param array  $schema Esquema JSON.
	 * @return array|WP_Error
	 */
	private static function wordpress_json( $system, $prompt, array $schema ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error( 'approvia_no_wp_ai', __( 'WordPress AI is not available on this site (it requires WordPress 7.0 or later).', 'approvia' ) );
		}
		$builder = wp_ai_client_prompt( $prompt )
			->using_system_instruction( $system )
			->using_max_tokens( 16000 )
			->as_json_response( $schema );
		if ( ! $builder->is_supported_for_text_generation() ) {
			/* translators: %s: Connectors screen URL. */
			return new WP_Error( 'approvia_no_wp_ai', sprintf( __( 'No AI service is connected in WordPress yet. Connect one in Settings > Connectors: %s', 'approvia' ), admin_url( 'options-connectors.php' ) ) );
		}
		$text = $builder->generate_text();
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		$data = Approvia_Gemini_Client::decode_json( (string) $text );
		if ( ! is_array( $data ) ) {
			/* translators: %s: proveedor. */
			return new WP_Error( 'approvia_bad_json', sprintf( __( '%s did not return valid JSON.', 'approvia' ), self::label( 'wordpress' ) ) );
		}
		return $data;
	}

	/**
	 * Prueba de conexión.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$result = self::generate_json(
			'Reply only with valid JSON.',
			'Return {"ok": true}.',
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
			$headers['X-Title']      = 'Approvia (WordPress plugin)';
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
			$json = Approvia_Gemini_Client::decode_json( $text );
			if ( is_array( $json ) ) {
				return $json;
			}
			$finish     = isset( $data['choices'][0]['finish_reason'] ) ? $data['choices'][0]['finish_reason'] : '';
			$last_error = new WP_Error(
				'approvia_bad_json',
				'length' === $finish
					/* translators: %s: proveedor. */
					? sprintf( __( 'The %s response was cut off for length. Try fewer words per post or another model.', 'approvia' ), self::label( $p ) )
					/* translators: %s: proveedor. */
					: sprintf( __( '%s did not return valid JSON.', 'approvia' ), self::label( $p ) )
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
				return new WP_Error( 'approvia_refusal', __( 'Claude declined to generate this content. Try another subject.', 'approvia' ) );
			}
			$text = '';
			foreach ( isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array() as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
			$json = Approvia_Gemini_Client::decode_json( $text );
			if ( is_array( $json ) ) {
				return $json;
			}
			$last_error = new WP_Error(
				'approvia_bad_json',
				'max_tokens' === $stop
					? __( 'The Claude response was cut off for length. Try fewer words per post.', 'approvia' )
					: __( 'Claude did not return valid JSON.', 'approvia' )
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
				'timeout' => (int) apply_filters( 'approvia_ai_timeout', 300, $p ),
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
			return new WP_Error( 'approvia_http', sprintf( __( '%1$s error (%2$s): %3$s', 'approvia' ), self::label( $p ), $model, $message ), $code );
		}
		return is_array( $data ) ? $data : new WP_Error( 'approvia_bad_response', __( 'Invalid response from the AI provider.', 'approvia' ) );
	}
}
