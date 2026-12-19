<?php
/**
 * Integración SEO: Yoast SEO, Rank Math, SEOPress o metaetiquetas propias.
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guarda los datos SEO generados en el plugin de SEO activo.
 */
class Approvia_SEO {

	/**
	 * Engancha la salida de metaetiquetas propias.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output_fallback_meta' ), 1 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'fallback_title' ), 20 );
	}

	/**
	 * Plugin SEO activo.
	 *
	 * @return string yoast|rankmath|seopress|none
	 */
	public static function active_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		return 'none';
	}

	/**
	 * Nombre legible del plugin SEO activo.
	 *
	 * @return string
	 */
	public static function active_plugin_label() {
		$labels = array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'seopress' => 'SEOPress',
			'none'     => __( 'None (the plugin will add its own meta description)', 'approvia' ),
		);
		return $labels[ self::active_plugin() ];
	}

	/**
	 * Guarda título SEO, meta descripción y palabra clave.
	 *
	 * Se guardan siempre en metadatos propios y, además, en los campos de
	 * Yoast, Rank Math y SEOPress para que funcionen si se activan después.
	 *
	 * @param int   $post_id Entrada.
	 * @param array $seo     seo_title, meta_description, focus_keyword, secondary_keywords.
	 */
	public static function save( $post_id, array $seo ) {
		$title    = isset( $seo['seo_title'] ) ? sanitize_text_field( $seo['seo_title'] ) : '';
		$desc     = isset( $seo['meta_description'] ) ? sanitize_text_field( $seo['meta_description'] ) : '';
		$keyword  = isset( $seo['focus_keyword'] ) ? sanitize_text_field( $seo['focus_keyword'] ) : '';
		$keywords = isset( $seo['secondary_keywords'] ) && is_array( $seo['secondary_keywords'] ) ? array_map( 'sanitize_text_field', $seo['secondary_keywords'] ) : array();

		update_post_meta( $post_id, '_approvia_seo_title', $title );
		update_post_meta( $post_id, '_approvia_meta_description', $desc );
		update_post_meta( $post_id, '_approvia_focus_keyword', $keyword );

		// Yoast SEO.
		update_post_meta( $post_id, '_yoast_wpseo_title', $title );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $desc );
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $keyword );

		// Rank Math (admite varias palabras clave separadas por comas; la primera es la principal).
		update_post_meta( $post_id, 'rank_math_title', $title );
		update_post_meta( $post_id, 'rank_math_description', $desc );
		update_post_meta( $post_id, 'rank_math_focus_keyword', implode( ',', array_filter( array_merge( array( $keyword ), array_slice( $keywords, 0, 4 ) ) ) ) );

		// SEOPress.
		update_post_meta( $post_id, '_seopress_titles_title', $title );
		update_post_meta( $post_id, '_seopress_titles_desc', $desc );
		update_post_meta( $post_id, '_seopress_analysis_target_kw', implode( ',', array_filter( array_merge( array( $keyword ), $keywords ) ) ) );
	}

	/**
	 * ¿Debemos imprimir nuestras propias metaetiquetas?
	 *
	 * @return int ID de la entrada o 0.
	 */
	private static function fallback_post_id() {
		if ( 'none' !== self::active_plugin() || ! is_singular( 'post' ) || ! Approvia_Settings::get( 'seo_meta_fallback' ) ) {
			return 0;
		}
		$post_id = get_queried_object_id();
		return get_post_meta( $post_id, '_approvia_generated', true ) ? $post_id : 0;
	}

	/**
	 * Meta descripción y Open Graph básicos cuando no hay plugin SEO.
	 */
	public static function output_fallback_meta() {
		$post_id = self::fallback_post_id();
		if ( ! $post_id ) {
			return;
		}
		$desc  = get_post_meta( $post_id, '_approvia_meta_description', true );
		$title = get_post_meta( $post_id, '_approvia_seo_title', true );
		$title = $title ? $title : get_the_title( $post_id );

		if ( $desc ) {
			printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $desc ) );
		}
		printf( "<meta property=\"og:type\" content=\"article\" />\n" );
		printf( "<meta property=\"og:title\" content=\"%s\" />\n", esc_attr( $title ) );
		if ( $desc ) {
			printf( "<meta property=\"og:description\" content=\"%s\" />\n", esc_attr( $desc ) );
		}
		printf( "<meta property=\"og:url\" content=\"%s\" />\n", esc_url( get_permalink( $post_id ) ) );
		$image = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $image ) {
			printf( "<meta property=\"og:image\" content=\"%s\" />\n", esc_url( $image ) );
			printf( "<meta name=\"twitter:card\" content=\"summary_large_image\" />\n" );
		}
	}

	/**
	 * Título SEO propio cuando no hay plugin SEO.
	 *
	 * @param string $title Título actual.
	 * @return string
	 */
	public static function fallback_title( $title ) {
		$post_id = self::fallback_post_id();
		if ( ! $post_id ) {
			return $title;
		}
		$seo_title = get_post_meta( $post_id, '_approvia_seo_title', true );
		return $seo_title ? $seo_title : $title;
	}
}
