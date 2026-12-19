<?php
/**
 * Programación diaria con WP-Cron.
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Programa la generación diaria a la hora configurada (zona horaria del sitio).
 */
class Approvia_Cron {

	const DAILY  = 'approvia_daily_generation';
	const SINGLE = 'approvia_generate_single';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::DAILY, array( __CLASS__, 'daily' ) );
		add_action( self::SINGLE, array( __CLASS__, 'single' ) );
		add_action( 'update_option_' . Approvia_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'add_option_' . Approvia_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/**
	 * Activación del plugin.
	 */
	public static function activate() {
		if ( false === get_option( Approvia_Settings::OPTION ) ) {
			add_option( Approvia_Settings::OPTION, Approvia_Settings::defaults() );
		}
		self::reschedule();
	}

	/**
	 * Desactivación del plugin.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::DAILY );
		wp_clear_scheduled_hook( self::SINGLE );
	}

	/**
	 * Vuelve a programar el evento diario según los ajustes.
	 */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::DAILY );
		if ( ! Approvia_Settings::get( 'enabled' ) ) {
			return;
		}
		wp_schedule_event( self::next_run_timestamp(), 'daily', self::DAILY );
	}

	/**
	 * Próxima ejecución a la hora HH:MM de la zona horaria del sitio.
	 *
	 * @return int
	 */
	public static function next_run_timestamp() {
		$tz             = wp_timezone();
		list( $h, $m ) = array_map( 'intval', explode( ':', (string) Approvia_Settings::get( 'run_time' ) ) );
		$now            = new DateTimeImmutable( 'now', $tz );
		$run            = $now->setTime( $h, $m, 0 );
		if ( $run <= $now ) {
			$run = $run->modify( '+1 day' );
		}
		return $run->getTimestamp();
	}

	/**
	 * Evento diario: programa una generación por cada entrada del día,
	 * separadas unos minutos para no superar los tiempos de ejecución.
	 */
	public static function daily() {
		if ( ! Approvia_Settings::get( 'enabled' ) ) {
			return;
		}
		$count = max( 1, (int) Approvia_Settings::get( 'posts_per_day' ) );
		for ( $i = 0; $i < $count; $i++ ) {
			wp_schedule_single_event( time() + $i * 12 * MINUTE_IN_SECONDS, self::SINGLE, array( wp_generate_password( 8, false ) ) );
		}
	}

	/**
	 * Genera una entrada.
	 */
	public static function single() {
		$result = Approvia_Generator::run();
		if ( is_wp_error( $result ) && 'approvia_locked' === $result->get_error_code() ) {
			// Otra generación en curso: reintentar en 10 minutos.
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::SINGLE, array( wp_generate_password( 8, false ) ) );
		}
	}
}
