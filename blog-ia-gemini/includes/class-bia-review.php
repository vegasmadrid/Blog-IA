<?php
/**
 * Email de revisión y enlaces seguros de aprobación.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envía cada entrada al administrador y procesa la aprobación.
 *
 * Seguridad:
 * - Cada entrada tiene un token aleatorio de un solo uso; en la base de datos
 *   solo se guarda su HMAC, nunca el token en claro.
 * - El enlace caduca a los N días configurados.
 * - Abrir el enlace (GET) solo muestra una página de confirmación; publicar o
 *   descartar exige pulsar un botón (POST con nonce). Así los antivirus y
 *   previsualizadores de correo que abren enlaces no publican nada por error.
 */
class BIA_Review {

	const ACTION = 'bia_review';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'invalidate_on_status_change' ), 10, 3 );
	}

	/**
	 * Crea un token nuevo para la entrada.
	 *
	 * @param int $post_id Entrada.
	 * @return string Token en claro.
	 */
	private static function create_token( $post_id ) {
		$token = wp_generate_password( 43, false, false );
		$days  = max( 1, (int) BIA_Settings::get( 'link_expiry_days' ) );
		update_post_meta( $post_id, '_bia_review_token', self::hash( $token ) );
		update_post_meta( $post_id, '_bia_review_expires', time() + $days * DAY_IN_SECONDS );
		return $token;
	}

	/**
	 * HMAC del token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( $token ) {
		return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) );
	}

	/**
	 * Comprueba el token.
	 *
	 * @param int    $post_id Entrada.
	 * @param string $token   Token recibido.
	 * @return true|WP_Error
	 */
	private static function verify_token( $post_id, $token ) {
		$stored  = (string) get_post_meta( $post_id, '_bia_review_token', true );
		$expires = (int) get_post_meta( $post_id, '_bia_review_expires', true );

		if ( '' === $stored || '' === (string) $token || ! hash_equals( $stored, self::hash( $token ) ) ) {
			return new WP_Error( 'bia_invalid', __( 'El enlace no es válido o ya se ha utilizado.', 'blog-ia-gemini' ) );
		}
		if ( $expires && time() > $expires ) {
			return new WP_Error( 'bia_expired', __( 'El enlace ha caducado. Revisa la entrada desde el escritorio de WordPress.', 'blog-ia-gemini' ) );
		}
		return true;
	}

	/**
	 * Borra el token.
	 *
	 * @param int $post_id Entrada.
	 */
	private static function clear_token( $post_id ) {
		delete_post_meta( $post_id, '_bia_review_token' );
		delete_post_meta( $post_id, '_bia_review_expires' );
	}

	/**
	 * Si la entrada se publica o se borra desde el escritorio, el enlace deja de valer.
	 *
	 * @param string  $new_status Estado nuevo.
	 * @param string  $old_status Estado anterior.
	 * @param WP_Post $post       Entrada.
	 */
	public static function invalidate_on_status_change( $new_status, $old_status, $post ) {
		if ( in_array( $new_status, array( 'publish', 'future', 'trash' ), true ) && get_post_meta( $post->ID, '_bia_review_token', true ) ) {
			self::clear_token( $post->ID );
		}
	}

	/**
	 * URL de revisión.
	 *
	 * @param int    $post_id  Entrada.
	 * @param string $token    Token.
	 * @param string $decision approve|reject.
	 * @return string
	 */
	private static function url( $post_id, $token, $decision ) {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'post'     => (int) $post_id,
				'decision' => $decision,
				'token'    => rawurlencode( $token ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Envía el email de revisión.
	 *
	 * @param int    $post_id Entrada.
	 * @param string $note    Aviso adicional (p. ej. error de imagen).
	 * @return bool
	 */
	public static function send_review_email( $post_id, $note = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$token       = self::create_token( $post_id );
		$approve_url = self::url( $post_id, $token, 'approve' );
		$reject_url  = self::url( $post_id, $token, 'reject' );
		$edit_url    = admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );
		$days        = (int) BIA_Settings::get( 'link_expiry_days' );

		$seo_title = get_post_meta( $post_id, '_bia_seo_title', true );
		$meta_desc = get_post_meta( $post_id, '_bia_meta_description', true );
		$keyword   = get_post_meta( $post_id, '_bia_focus_keyword', true );
		$image     = get_the_post_thumbnail_url( $post_id, 'large' );
		$thumb_id  = get_post_thumbnail_id( $post_id );
		$alt       = $thumb_id ? get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
		$tags      = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
		$cats      = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
		$words     = str_word_count( wp_strip_all_tags( $post->post_content ), 0, 'áéíóúüñÁÉÍÓÚÜÑàèìòùçÀÈÌÒÙÇ' );

		$row = static function ( $label, $value ) {
			return '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee;color:#555;white-space:nowrap;vertical-align:top"><strong>' . esc_html( $label ) . '</strong></td><td style="padding:6px 10px;border-bottom:1px solid #eee">' . esc_html( $value ) . '</td></tr>';
		};
		$button = static function ( $url, $label, $color ) {
			return '<a href="' . esc_url( $url ) . '" style="display:inline-block;margin:4px 6px 4px 0;padding:12px 20px;background:' . esc_attr( $color ) . ';color:#fff;text-decoration:none;border-radius:6px;font-weight:bold">' . esc_html( $label ) . '</a>';
		};

		$html  = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:720px;margin:0 auto;color:#222;line-height:1.55">';
		$html .= '<p style="color:#666">' . esc_html__( 'Nueva entrada generada con Gemini para revisar en', 'blog-ia-gemini' ) . ' <strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>.</p>';
		$html .= '<div>' . $button( $approve_url, __( '✔ Aprobar y publicar', 'blog-ia-gemini' ), '#1e8e3e' ) . $button( $edit_url, __( '✎ Editar en WordPress', 'blog-ia-gemini' ), '#2271b1' ) . $button( $reject_url, __( '✖ Descartar', 'blog-ia-gemini' ), '#b32d2e' ) . '</div>';
		/* translators: %d: días. */
		$html .= '<p style="font-size:12px;color:#888">' . esc_html( sprintf( __( 'Los enlaces de aprobar y descartar son de un solo uso y caducan en %d días. Al abrirlos se pide confirmación.', 'blog-ia-gemini' ), $days ) ) . '</p>';
		if ( $note ) {
			$html .= '<p style="background:#fcf0f1;border-left:4px solid #b32d2e;padding:8px 12px">' . esc_html( $note ) . '</p>';
		}
		$html .= '<h1 style="font-size:26px;margin:24px 0 12px">' . esc_html( get_the_title( $post ) ) . '</h1>';
		if ( $image ) {
			$html .= '<img src="' . esc_url( $image ) . '" alt="' . esc_attr( $alt ) . '" style="max-width:100%;height:auto;border-radius:6px" />';
		}
		$html .= '<h3 style="margin-top:24px">' . esc_html__( 'Datos SEO', 'blog-ia-gemini' ) . '</h3>';
		$html .= '<table style="border-collapse:collapse;width:100%;font-size:14px">';
		$html .= $row( __( 'Título SEO', 'blog-ia-gemini' ), $seo_title . ' (' . self::len( $seo_title ) . ' car.)' );
		$html .= $row( __( 'Meta descripción', 'blog-ia-gemini' ), $meta_desc . ' (' . self::len( $meta_desc ) . ' car.)' );
		$html .= $row( __( 'Palabra clave', 'blog-ia-gemini' ), $keyword );
		$html .= $row( __( 'Slug', 'blog-ia-gemini' ), $post->post_name );
		$html .= $row( __( 'Categoría', 'blog-ia-gemini' ), implode( ', ', (array) $cats ) );
		$html .= $row( __( 'Etiquetas', 'blog-ia-gemini' ), implode( ', ', (array) $tags ) );
		$html .= $row( __( 'Texto alternativo imagen', 'blog-ia-gemini' ), $alt );
		$html .= $row( __( 'Palabras', 'blog-ia-gemini' ), (string) $words );
		$html .= $row( __( 'Plugin SEO detectado', 'blog-ia-gemini' ), BIA_SEO::active_plugin_label() );
		$html .= '</table>';
		$html .= '<h3 style="margin-top:24px">' . esc_html__( 'Contenido', 'blog-ia-gemini' ) . '</h3>';
		$html .= '<div style="border:1px solid #ddd;border-radius:6px;padding:16px 20px">' . wp_kses_post( wpautop( $post->post_content ) ) . '</div>';
		$html .= '<div style="margin-top:24px">' . $button( $approve_url, __( '✔ Aprobar y publicar', 'blog-ia-gemini' ), '#1e8e3e' ) . $button( $edit_url, __( '✎ Editar en WordPress', 'blog-ia-gemini' ), '#2271b1' ) . $button( $reject_url, __( '✖ Descartar', 'blog-ia-gemini' ), '#b32d2e' ) . '</div>';
		$html .= '</div>';

		/* translators: 1: nombre del sitio, 2: título. */
		$subject = sprintf( __( '[%1$s] Revisa la nueva entrada: %2$s', 'blog-ia-gemini' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) );

		$sent = wp_mail( BIA_Settings::review_email(), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
		update_post_meta( $post_id, '_bia_review_sent', $sent ? time() : 0 );
		return (bool) $sent;
	}

	/**
	 * Longitud en caracteres.
	 *
	 * @param string $s Texto.
	 * @return int
	 */
	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $s ) : strlen( (string) $s );
	}

	/**
	 * Procesa el enlace del email.
	 */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification -- El token de un solo uso autentica la petición; el POST además lleva nonce.
		$post_id  = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0;
		$token    = isset( $_REQUEST['token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['token'] ) ) : '';
		$decision = isset( $_REQUEST['decision'] ) && 'reject' === $_REQUEST['decision'] ? 'reject' : 'approve';
		// phpcs:enable

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );

		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || 'post' !== $post->post_type || ! get_post_meta( $post_id, '_bia_generated', true ) ) {
			self::page( __( 'Entrada no encontrada', 'blog-ia-gemini' ), '<p>' . esc_html__( 'La entrada no existe.', 'blog-ia-gemini' ) . '</p>', 404 );
		}

		if ( 'publish' === $post->post_status ) {
			self::page( __( 'Ya publicada', 'blog-ia-gemini' ), '<p>' . esc_html__( 'Esta entrada ya está publicada.', 'blog-ia-gemini' ) . '</p><p><a class="button" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Ver entrada', 'blog-ia-gemini' ) . '</a></p>' );
		}

		$valid = self::verify_token( $post_id, $token );
		if ( is_wp_error( $valid ) ) {
			self::page( __( 'Enlace no válido', 'blog-ia-gemini' ), '<p>' . esc_html( $valid->get_error_message() ) . '</p>', 403 );
		}

		if ( ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			self::page( __( 'No disponible', 'blog-ia-gemini' ), '<p>' . esc_html__( 'Esta entrada ya no está pendiente de revisión.', 'blog-ia-gemini' ) . '</p>', 409 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		// GET: solo página de confirmación.
		if ( 'POST' !== $method ) {
			$label = 'approve' === $decision ? __( 'Sí, publicar ahora', 'blog-ia-gemini' ) : __( 'Sí, descartar (mover a la papelera)', 'blog-ia-gemini' );
			$body  = '<p>' . ( 'approve' === $decision ? esc_html__( '¿Quieres publicar esta entrada?', 'blog-ia-gemini' ) : esc_html__( '¿Quieres descartar esta entrada?', 'blog-ia-gemini' ) ) . '</p>';
			$body .= '<p><strong>' . esc_html( get_the_title( $post ) ) . '</strong></p>';
			$body .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$body .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			$body .= '<input type="hidden" name="post" value="' . (int) $post_id . '" />';
			$body .= '<input type="hidden" name="token" value="' . esc_attr( $token ) . '" />';
			$body .= '<input type="hidden" name="decision" value="' . esc_attr( $decision ) . '" />';
			$body .= wp_nonce_field( 'bia_review_' . $post_id, '_bia_nonce', false, false );
			$body .= '<p><button type="submit" class="button button-large">' . esc_html( $label ) . '</button></p>';
			$body .= '</form>';
			$body .= '<p><a href="' . esc_url( admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ) ) . '">' . esc_html__( 'Prefiero editarla antes en WordPress', 'blog-ia-gemini' ) . '</a></p>';
			self::page( __( 'Confirmar', 'blog-ia-gemini' ), $body );
		}

		// POST: comprobar nonce y ejecutar.
		if ( ! isset( $_POST['_bia_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_bia_nonce'] ) ), 'bia_review_' . $post_id ) ) {
			self::page( __( 'Sesión caducada', 'blog-ia-gemini' ), '<p>' . esc_html__( 'La página de confirmación ha caducado. Vuelve a abrir el enlace del email.', 'blog-ia-gemini' ) . '</p>', 403 );
		}

		self::clear_token( $post_id );

		if ( 'reject' === $decision ) {
			wp_trash_post( $post_id );
			BIA_Logger::log( 'info', sprintf( 'Entrada descartada desde el email: "%s" (ID %d).', get_the_title( $post ), $post_id ) );
			self::page( __( 'Entrada descartada', 'blog-ia-gemini' ), '<p>' . esc_html__( 'La entrada se ha movido a la papelera.', 'blog-ia-gemini' ) . '</p>' );
		}

		$result = self::publish( $post_id );
		if ( is_wp_error( $result ) ) {
			self::page( __( 'Error', 'blog-ia-gemini' ), '<p>' . esc_html( $result->get_error_message() ) . '</p>', 500 );
		}

		BIA_Logger::log( 'info', sprintf( 'Entrada aprobada y publicada desde el email: "%s" (ID %d).', get_the_title( $post ), $post_id ) );
		self::page(
			__( 'Entrada publicada', 'blog-ia-gemini' ),
			'<p>' . esc_html__( '¡Listo! La entrada ya está publicada.', 'blog-ia-gemini' ) . '</p><p><a class="button" href="' . esc_url( get_permalink( $post_id ) ) . '">' . esc_html__( 'Ver entrada', 'blog-ia-gemini' ) . '</a></p>'
		);
	}

	/**
	 * Publica la entrada con la fecha actual.
	 *
	 * @param int $post_id Entrada.
	 * @return int|WP_Error
	 */
	public static function publish( $post_id ) {
		$slug = get_post_field( 'post_name', $post_id );
		if ( '' === $slug ) {
			$slug = (string) get_post_meta( $post_id, '_bia_slug', true );
		}
		return wp_update_post(
			array(
				'ID'            => $post_id,
				'post_name'     => $slug,
				'post_status'   => 'publish',
				'post_date'     => current_time( 'mysql' ),
				'post_date_gmt' => current_time( 'mysql', true ),
				'edit_date'     => true,
			),
			true
		);
	}

	/**
	 * Muestra una página sencilla y termina.
	 *
	 * @param string $title  Título.
	 * @param string $body   HTML ya escapado.
	 * @param int    $status Código HTTP.
	 */
	private static function page( $title, $body, $status = 200 ) {
		wp_die(
			'<h1>' . esc_html( $title ) . '</h1>' . $body, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado al construirlo.
			esc_html( $title . ' – ' . get_bloginfo( 'name' ) ),
			array( 'response' => (int) $status )
		);
	}
}
