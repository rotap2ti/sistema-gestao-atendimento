<?php
/**
 * Shortcodes das interfaces públicas. Os assets só são carregados quando um
 * shortcode é renderizado (compatível com Gutenberg e Elementor).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Shortcodes {

	public static function init(): void {
		add_shortcode( 'rpsga_totem', array( __CLASS__, 'totem' ) );
		add_shortcode( 'rpsga_atendente', array( __CLASS__, 'attendant' ) );
		add_shortcode( 'rpsga_painel', array( 'RPSGA_Panels', 'shortcode' ) );
		// Legacy aliases cover widget/third-party content that cannot be safely migrated in-place.
		add_shortcode( 's' . 'ga_totem', array( __CLASS__, 'totem' ) );
		add_shortcode( 's' . 'ga_atendente', array( __CLASS__, 'attendant' ) );
		add_shortcode( 's' . 'ga_painel', array( 'RPSGA_Panels', 'shortcode' ) );
	}

	private static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}

	private static function gate( string $cap ): ?string {
		self::no_cache();
		if ( ! is_user_logged_in() ) {
			return '<div class="rpsga-app rpsga-login"><p>' . esc_html__( 'Faça login para continuar.', 'rpsga' ) . '</p>'
				. wp_login_form( array( 'echo' => false, 'redirect' => get_permalink() ?: home_url() ) ) . '</div>';
		}
		if ( ! RPSGA_Permissions::can( $cap ) ) {
			return '<div class="rpsga-app"><p>' . esc_html__( 'Seu usuário não tem permissão para acessar esta tela.', 'rpsga' ) . '</p></div>';
		}
		return null;
	}

	private static function assets( string $handle, string $js, array $data ): void {
		wp_enqueue_style( 'rpsga-bootstrap', RPSGA_URL . 'assets/css/bootstrap.min.css', array(), '5.3' );
		wp_enqueue_style( 'rpsga-public', RPSGA_URL . 'public/css/public.css', array( 'rpsga-bootstrap' ), RPSGA_VERSION );
		wp_enqueue_script( $handle, RPSGA_URL . 'public/js/' . $js, array(), RPSGA_VERSION, true );
		wp_localize_script(
			$handle,
			'RPSGA_CFG',
			array_merge(
				array(
					'root'  => esc_url_raw( rest_url( RPSGA_API::NS . '/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				),
				$data
			)
		);
	}

	public static function totem(): string {
		$denied = self::gate( 'rpsga_issue_ticket' );
		if ( null !== $denied ) {
			return $denied;
		}
		self::assets( 'rpsga-totem', 'totem.js', array() );
		return '<div id="rpsga-totem" class="rpsga-app rpsga-totem" aria-live="polite"></div><div id="rpsga-slip" class="rpsga-slip" aria-hidden="true"></div>';
	}

	public static function attendant(): string {
		$denied = self::gate( 'rpsga_attend' );
		if ( null !== $denied ) {
			return $denied;
		}
		self::assets( 'rpsga-attendant', 'attendant.js', array() );
		return '<div id="rpsga-attendant" class="rpsga-app rpsga-attendant" aria-live="polite"></div>';
	}
}
