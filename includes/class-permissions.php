<?php
/**
 * Roles e capabilities do plugin, integrados aos usuários nativos do WordPress.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Permissions {

	public const CAPS = array(
		'rpsga_manage_all',
		'rpsga_manage_unit',
		'rpsga_manage_queue',
		'rpsga_attend',
		'rpsga_issue_ticket',
		'rpsga_view_dashboard',
		'rpsga_view_reports',
		'rpsga_view_audit',
		'rpsga_manage_settings',
	);

	public static function init(): void {
		// Reservado: filtros de escopo por unidade serão registrados nas próximas etapas.
	}

	/**
	 * Mapa perfil => [nome exibido, capabilities].
	 */
	public static function roles(): array {
		return array(
			'rpsga_unit_admin' => array(
				__( 'RPSGA — Administrador de unidade', 'rpsga' ),
				array( 'rpsga_manage_unit', 'rpsga_manage_queue', 'rpsga_view_dashboard', 'rpsga_view_reports', 'rpsga_view_audit', 'rpsga_issue_ticket', 'rpsga_attend' ),
			),
			'rpsga_manager'    => array(
				__( 'RPSGA — Gerente', 'rpsga' ),
				array( 'rpsga_manage_queue', 'rpsga_view_dashboard', 'rpsga_view_reports' ),
			),
			'rpsga_supervisor' => array(
				__( 'RPSGA — Supervisor', 'rpsga' ),
				array( 'rpsga_manage_queue', 'rpsga_view_dashboard', 'rpsga_attend' ),
			),
			'rpsga_attendant'  => array(
				__( 'RPSGA — Atendente', 'rpsga' ),
				array( 'rpsga_attend' ),
			),
			'rpsga_kiosk'      => array(
				__( 'RPSGA — Operador de totem', 'rpsga' ),
				array( 'rpsga_issue_ticket' ),
			),
			'rpsga_viewer'     => array(
				__( 'RPSGA — Visualizador', 'rpsga' ),
				array( 'rpsga_view_dashboard' ),
			),
		);
	}

	/**
	 * Registra roles e concede todas as capabilities ao administrador do WordPress.
	 * "Administrador geral" do RPSGA corresponde ao role administrator (rpsga_manage_all).
	 */
	public static function register_roles(): void {
		global $wp_roles;
		if ( $wp_roles instanceof WP_Roles ) {
			foreach ( $wp_roles->role_objects as $role ) {
				foreach ( self::CAPS as $cap ) {
					$old_cap = 's' . 'ga_' . substr( $cap, 6 );
					if ( $role->has_cap( $old_cap ) ) {
						$role->add_cap( $cap, true );
						$role->remove_cap( $old_cap );
					}
				}
			}
		}
		foreach ( self::roles() as $slug => $def ) {
			$caps = array( 'read' => true );
			foreach ( $def[1] as $cap ) {
				$caps[ $cap ] = true;
			}
			// add_role não altera um role existente; remove e recria para refletir atualizações.
			remove_role( $slug );
			add_role( $slug, $def[0], $caps );
			$legacy_slug = 's' . 'ga_' . substr( $slug, 6 );
			if ( get_role( $legacy_slug ) ) {
				$users = get_users( array( 'role' => $legacy_slug, 'fields' => 'ID', 'number' => -1 ) );
				foreach ( $users as $user_id ) {
					$user = new WP_User( (int) $user_id );
					$user->add_role( $slug );
					$user->remove_role( $legacy_slug );
				}
				remove_role( $legacy_slug );
			}
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::CAPS as $cap ) {
				$admin->remove_cap( 's' . 'ga_' . substr( $cap, 6 ) );
			}
			foreach ( self::CAPS as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove roles e capabilities (somente usado na remoção completa).
	 */
	public static function remove_roles(): void {
		foreach ( array_keys( self::roles() ) as $slug ) {
			remove_role( $slug );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::CAPS as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}

	/**
	 * Verifica capability; rpsga_manage_all libera qualquer operação.
	 */
	public static function can( string $cap, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		return user_can( $user_id, 'rpsga_manage_all' ) || user_can( $user_id, $cap );
	}
}
