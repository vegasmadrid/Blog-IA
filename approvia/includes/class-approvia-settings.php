<?php
/**
 * Acceso a los ajustes del plugin.
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajustes guardados en la opción `approvia_settings`.
 */
class Approvia_Settings {

	const OPTION = 'approvia_settings';

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		$es = 0 === strpos( determine_locale(), 'es' );
		return array(
			'enabled'            => 0,
			'text_provider'      => 'gemini',
			'provider_keys'      => array(),
			'provider_models'    => array(),
			'api_key'            => '',
			'text_model'         => 'gemini-3.8-flash',
			'image_model'        => 'gemini-3.1-flash-image',
			'site_niche'         => '',
			'topics'             => '',
			'topic_mode'         => 'rotate',
			'keywords'           => '',
			'audience'           => '',
			'tone'               => $es ? 'cercano y profesional' : 'friendly and professional',
			'language'           => $es ? 'español' : 'English',
			'word_count'         => 1200,
			'extra_instructions' => '',
			'posts_per_day'      => 1,
			'run_time'           => '08:00',
			'post_status'        => 'pending',
			'author_id'          => 0,
			'default_category'   => 0,
			'allow_new_category' => 1,
			'max_tags'           => 6,
			'image_mode'         => 'stock',
			'stock_fallback'     => 1,
			'generate_image'     => 0,
			'image_provider'     => 'gemini',
			'cloudflare_account' => '',
			'cloudflare_token'   => '',
			'cloudflare_model'   => '@cf/black-forest-labs/flux-1-schnell',
			'stock_images'       => 1,
			'pixabay_api_key'    => '',
			'use_openverse'      => 1,
			'pexels_api_key'     => '',
			'stock_credit'       => 1,
			'image_style'        => 'High-quality realistic photograph, natural light, editorial style, no text or watermarks.',
			'image_aspect'       => '16:9',
			'review_email'       => '',
			'link_expiry_days'   => 7,
			'seo_meta_fallback'  => 1,
			'add_faq'            => 1,
		);
	}

	/**
	 * Devuelve todos los ajustes mezclados con los valores por defecto.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$all = wp_parse_args( $saved, self::defaults() );

		// Migración desde versiones anteriores a la 1.5.0 (generate_image + image_provider + stock_images).
		if ( $saved && ! isset( $saved['image_mode'] ) ) {
			if ( ! empty( $saved['generate_image'] ) || ! isset( $saved['generate_image'] ) ) {
				$all['image_mode'] = isset( $saved['image_provider'] ) && 'cloudflare' === $saved['image_provider'] ? 'cloudflare' : 'gemini';
			} elseif ( ! empty( $all['stock_images'] ) ) {
				$all['image_mode'] = 'stock';
			} else {
				$all['image_mode'] = 'none';
			}
			$all['stock_fallback'] = empty( $all['stock_images'] ) ? 0 : 1;
		}
		if ( ! in_array( $all['image_mode'], self::image_mode_keys(), true ) ) {
			$all['image_mode'] = 'stock';
		}
		return $all;
	}

	/**
	 * Modos de imagen destacada válidos.
	 *
	 * @return string[]
	 */
	public static function image_mode_keys() {
		return array( 'cloudflare', 'gemini', 'stock', 'none' );
	}

	/**
	 * ¿El modo de imagen usa IA?
	 *
	 * @param array $settings Ajustes.
	 * @return bool
	 */
	public static function image_uses_ai( array $settings ) {
		return in_array( $settings['image_mode'], array( 'cloudflare', 'gemini' ), true );
	}

	/**
	 * Devuelve un ajuste.
	 *
	 * @param string $key Clave.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Clave de API: la constante APPROVIA_GEMINI_API_KEY de wp-config.php tiene prioridad.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'APPROVIA_GEMINI_API_KEY' ) && APPROVIA_GEMINI_API_KEY ) {
			return (string) APPROVIA_GEMINI_API_KEY;
		}
		return (string) self::get( 'api_key' );
	}

	/**
	 * ID de cuenta de Cloudflare (constante APPROVIA_CLOUDFLARE_ACCOUNT_ID con prioridad).
	 *
	 * @return string
	 */
	public static function cloudflare_account() {
		if ( defined( 'APPROVIA_CLOUDFLARE_ACCOUNT_ID' ) && APPROVIA_CLOUDFLARE_ACCOUNT_ID ) {
			return (string) APPROVIA_CLOUDFLARE_ACCOUNT_ID;
		}
		return (string) self::get( 'cloudflare_account' );
	}

	/**
	 * Token de API de Cloudflare (constante APPROVIA_CLOUDFLARE_API_TOKEN con prioridad).
	 *
	 * @return string
	 */
	public static function cloudflare_token() {
		if ( defined( 'APPROVIA_CLOUDFLARE_API_TOKEN' ) && APPROVIA_CLOUDFLARE_API_TOKEN ) {
			return (string) APPROVIA_CLOUDFLARE_API_TOKEN;
		}
		return (string) self::get( 'cloudflare_token' );
	}

	/**
	 * Clave de Pixabay: la constante APPROVIA_PIXABAY_API_KEY de wp-config.php tiene prioridad.
	 *
	 * @return string
	 */
	public static function pixabay_key() {
		if ( defined( 'APPROVIA_PIXABAY_API_KEY' ) && APPROVIA_PIXABAY_API_KEY ) {
			return (string) APPROVIA_PIXABAY_API_KEY;
		}
		return (string) self::get( 'pixabay_api_key' );
	}

	/**
	 * Clave de Pexels: la constante APPROVIA_PEXELS_API_KEY de wp-config.php tiene prioridad.
	 *
	 * @return string
	 */
	public static function pexels_key() {
		if ( defined( 'APPROVIA_PEXELS_API_KEY' ) && APPROVIA_PEXELS_API_KEY ) {
			return (string) APPROVIA_PEXELS_API_KEY;
		}
		return (string) self::get( 'pexels_api_key' );
	}

	/**
	 * Email que recibe las entradas para revisar.
	 *
	 * @return string
	 */
	public static function review_email() {
		$email = (string) self::get( 'review_email' );
		return is_email( $email ) ? $email : get_option( 'admin_email' );
	}

	/**
	 * Lista de temas (uno por línea).
	 *
	 * @return string[]
	 */
	public static function topics() {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( 'topics' ) );
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/**
	 * Sanea los datos enviados desde la página de ajustes.
	 *
	 * @param array $input Datos enviados.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$d   = self::defaults();
		$old = self::all();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		$out['enabled'] = empty( $in['enabled'] ) ? 0 : 1;

		// Si el campo de la clave llega vacío se conserva la clave anterior.
		// La clave de Gemini puede llegar desde el apartado de textos o desde el de imágenes.
		$key = isset( $in['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $in['api_key'] ) ) ) : '';
		if ( '' === $key && isset( $in['api_key_img'] ) ) {
			$key = trim( sanitize_text_field( wp_unslash( $in['api_key_img'] ) ) );
		}
		$out['api_key'] = '' === $key ? $old['api_key'] : $key;
		if ( ! empty( $in['api_key_clear'] ) || ! empty( $in['api_key_clear_img'] ) ) {
			$out['api_key'] = '';
		}

		$providers            = Approvia_AI::providers();
		$out['text_provider'] = isset( $in['text_provider'] ) && isset( $providers[ $in['text_provider'] ] ) ? $in['text_provider'] : 'gemini';
		$out['provider_keys'] = array();
		$out['provider_models'] = array();
		$old_keys             = is_array( $old['provider_keys'] ) ? $old['provider_keys'] : array();
		$in_keys              = isset( $in['provider_keys'] ) && is_array( $in['provider_keys'] ) ? $in['provider_keys'] : array();
		$in_clear             = isset( $in['provider_keys_clear'] ) && is_array( $in['provider_keys_clear'] ) ? $in['provider_keys_clear'] : array();
		$in_models            = isset( $in['provider_models'] ) && is_array( $in['provider_models'] ) ? $in['provider_models'] : array();
		foreach ( array_keys( $providers ) as $p ) {
			if ( 'gemini' === $p || 'wordpress' === $p ) {
				continue;
			}
			$k = isset( $in_keys[ $p ] ) ? trim( sanitize_text_field( wp_unslash( $in_keys[ $p ] ) ) ) : '';
			$k = '' === $k && isset( $old_keys[ $p ] ) ? $old_keys[ $p ] : $k;
			if ( ! empty( $in_clear[ $p ] ) ) {
				$k = '';
			}
			if ( '' !== $k ) {
				$out['provider_keys'][ $p ] = $k;
			}
			$m = isset( $in_models[ $p ] ) ? trim( sanitize_text_field( wp_unslash( $in_models[ $p ] ) ) ) : '';
			if ( '' !== $m && preg_match( '#^[A-Za-z0-9._:/@\-]+$#', $m ) ) {
				$out['provider_models'][ $p ] = $m;
			}
		}

		$model_re           = '/^[a-z0-9.\-]+$/';
		$text_model         = isset( $in['text_model'] ) ? strtolower( trim( sanitize_text_field( $in['text_model'] ) ) ) : '';
		$image_model        = isset( $in['image_model'] ) ? strtolower( trim( sanitize_text_field( $in['image_model'] ) ) ) : '';
		$out['text_model']  = preg_match( $model_re, $text_model ) ? $text_model : $d['text_model'];
		$out['image_model'] = preg_match( $model_re, $image_model ) ? $image_model : $d['image_model'];

		foreach ( array( 'site_niche', 'topics', 'keywords', 'audience', 'extra_instructions', 'image_style' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( wp_unslash( $in[ $k ] ) ) : '';
		}
		foreach ( array( 'tone', 'language' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && '' !== trim( $in[ $k ] ) ? sanitize_text_field( wp_unslash( $in[ $k ] ) ) : $d[ $k ];
		}

		$out['topic_mode']    = isset( $in['topic_mode'] ) && in_array( $in['topic_mode'], array( 'rotate', 'random', 'ai' ), true ) ? $in['topic_mode'] : 'rotate';
		$out['word_count']    = isset( $in['word_count'] ) ? min( 4000, max( 300, absint( $in['word_count'] ) ) ) : $d['word_count'];
		$out['posts_per_day'] = isset( $in['posts_per_day'] ) ? min( 5, max( 1, absint( $in['posts_per_day'] ) ) ) : 1;

		$time            = isset( $in['run_time'] ) ? sanitize_text_field( $in['run_time'] ) : '';
		$out['run_time'] = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : $d['run_time'];

		$out['post_status']        = isset( $in['post_status'] ) && 'draft' === $in['post_status'] ? 'draft' : 'pending';
		$out['author_id']          = isset( $in['author_id'] ) ? absint( $in['author_id'] ) : 0;
		$out['default_category']   = isset( $in['default_category'] ) ? absint( $in['default_category'] ) : 0;
		$out['allow_new_category'] = empty( $in['allow_new_category'] ) ? 0 : 1;
		$out['max_tags']           = isset( $in['max_tags'] ) ? min( 15, absint( $in['max_tags'] ) ) : $d['max_tags'];
		$out['image_mode']         = isset( $in['image_mode'] ) && in_array( $in['image_mode'], self::image_mode_keys(), true ) ? $in['image_mode'] : $old['image_mode'];
		$out['stock_fallback']     = empty( $in['stock_fallback'] ) ? 0 : 1;
		// Claves antiguas, derivadas, por compatibilidad.
		$out['generate_image']     = in_array( $out['image_mode'], array( 'cloudflare', 'gemini' ), true ) ? 1 : 0;
		$out['image_provider']     = 'cloudflare' === $out['image_mode'] ? 'cloudflare' : 'gemini';
		$cf_account                = isset( $in['cloudflare_account'] ) ? trim( sanitize_text_field( wp_unslash( $in['cloudflare_account'] ) ) ) : '';
		$out['cloudflare_account'] = preg_match( '/^[a-f0-9]{32}$/i', $cf_account ) ? strtolower( $cf_account ) : ( '' === $cf_account ? '' : $old['cloudflare_account'] );
		$cf_token                  = isset( $in['cloudflare_token'] ) ? trim( sanitize_text_field( wp_unslash( $in['cloudflare_token'] ) ) ) : '';
		$out['cloudflare_token']   = '' === $cf_token ? $old['cloudflare_token'] : $cf_token;
		if ( ! empty( $in['cloudflare_token_clear'] ) ) {
			$out['cloudflare_token'] = '';
		}
		$out['cloudflare_model']   = isset( $in['cloudflare_model'] ) && array_key_exists( $in['cloudflare_model'], Approvia_Image::cloudflare_models() ) ? $in['cloudflare_model'] : $d['cloudflare_model'];
		$out['stock_images']       = ( 'stock' === $out['image_mode'] || ( $out['generate_image'] && $out['stock_fallback'] ) ) ? 1 : 0;
		$out['stock_credit']       = empty( $in['stock_credit'] ) ? 0 : 1;
		$out['use_openverse']      = empty( $in['use_openverse'] ) ? 0 : 1;
		$pixabay                   = isset( $in['pixabay_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $in['pixabay_api_key'] ) ) ) : '';
		$out['pixabay_api_key']    = '' === $pixabay ? $old['pixabay_api_key'] : $pixabay;
		if ( ! empty( $in['pixabay_api_key_clear'] ) ) {
			$out['pixabay_api_key'] = '';
		}
		$pexels                    = isset( $in['pexels_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $in['pexels_api_key'] ) ) ) : '';
		$out['pexels_api_key']     = '' === $pexels ? $old['pexels_api_key'] : $pexels;
		if ( ! empty( $in['pexels_api_key_clear'] ) ) {
			$out['pexels_api_key'] = '';
		}
		$out['image_aspect']       = isset( $in['image_aspect'] ) && in_array( $in['image_aspect'], array( '16:9', '4:3', '3:2', '1:1' ), true ) ? $in['image_aspect'] : '16:9';
		$out['review_email']       = isset( $in['review_email'] ) && is_email( $in['review_email'] ) ? sanitize_email( $in['review_email'] ) : '';
		$out['link_expiry_days']   = isset( $in['link_expiry_days'] ) ? min( 60, max( 1, absint( $in['link_expiry_days'] ) ) ) : 7;
		$out['seo_meta_fallback']  = empty( $in['seo_meta_fallback'] ) ? 0 : 1;
		$out['add_faq']            = empty( $in['add_faq'] ) ? 0 : 1;

		return $out;
	}
}
