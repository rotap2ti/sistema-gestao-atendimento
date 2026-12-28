<?php
/**
 * Menu e páginas administrativas.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Admin {

	private static array $hooks = array();

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_rpsga_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_rpsga_purge_data', array( __CLASS__, 'handle_purge' ) );
		add_action( 'admin_post_rpsga_report_export', array( __CLASS__, 'handle_report_export' ) );
		add_action( 'admin_post_rpsga_crud_save', array( __CLASS__, 'handle_crud_save' ) );
		add_action( 'admin_post_rpsga_crud_action', array( __CLASS__, 'handle_crud_action' ) );
		add_action( 'admin_post_rpsga_ticket_issue', array( __CLASS__, 'handle_ticket_issue' ) );
		add_action( 'admin_post_rpsga_ticket_cancel', array( __CLASS__, 'handle_ticket_cancel' ) );
		add_action( 'admin_post_rpsga_ticket_readd', array( __CLASS__, 'handle_ticket_readd' ) );
		add_action( 'admin_post_rpsga_ticket_reprint', array( __CLASS__, 'handle_ticket_reprint' ) );
		add_action( 'admin_post_rpsga_user_save', array( __CLASS__, 'handle_user_save' ) );
		add_action( 'admin_post_rpsga_user_remove', array( __CLASS__, 'handle_user_remove' ) );
		add_action( 'admin_post_rpsga_appointment_save', array( __CLASS__, 'handle_appointment_save' ) );
		add_action( 'admin_post_rpsga_appointment_action', array( __CLASS__, 'handle_appointment_action' ) );
		add_action( 'admin_post_rpsga_mytelegram', array( __CLASS__, 'handle_mytelegram' ) );
		add_action( 'admin_post_rpsga_member_save', array( __CLASS__, 'handle_member_save' ) );
		add_action( 'admin_post_rpsga_member_action', array( __CLASS__, 'handle_member_action' ) );
		add_action( 'admin_post_rpsga_member_attendance', array( __CLASS__, 'handle_member_attendance' ) );
		add_action( 'admin_post_rpsga_queue_rules_save', array( __CLASS__, 'handle_queue_rules_save' ) );
		add_action( 'admin_post_rpsga_telegram_webhook', array( __CLASS__, 'handle_telegram_webhook' ) );
		add_action( 'admin_post_rpsga_telegram_webhook_remove', array( __CLASS__, 'handle_telegram_webhook_remove' ) );
		add_action( 'admin_post_rpsga_panel_settings_export', array( __CLASS__, 'handle_panel_settings_export' ) );
		add_action( 'admin_post_rpsga_panel_settings_import', array( __CLASS__, 'handle_panel_settings_import' ) );
		add_action( 'admin_post_rpsga_backup_create', array( __CLASS__, 'handle_backup_create' ) );
		add_action( 'admin_post_rpsga_backup_download', array( __CLASS__, 'handle_backup_download' ) );
		add_action( 'admin_post_rpsga_backup_delete', array( __CLASS__, 'handle_backup_delete' ) );
		add_action( 'admin_post_rpsga_backup_restore', array( __CLASS__, 'handle_backup_restore' ) );
	}

	/**
	 * Entidades CRUD: slug => [classe, capability].
	 */
	public static function entities(): array {
		return array(
			'units'       => array( 'RPSGA_Units', 'rpsga_manage_all' ),
			'departments' => array( 'RPSGA_Departments', 'rpsga_manage_unit' ),
			'counters'    => array( 'RPSGA_Counters', 'rpsga_manage_unit' ),
			'categories'  => array( 'RPSGA_Categories', 'rpsga_manage_unit' ),
			'panels'      => array( 'RPSGA_Panels', 'rpsga_manage_unit' ),
			'media'       => array( 'RPSGA_Media', 'rpsga_manage_unit' ),
			'messages'    => array( 'RPSGA_Messages', 'rpsga_manage_unit' ),
		);
	}

	/**
	 * Itens do menu: slug => [título, capability, callback].
	 * Os módulos das próximas etapas entram aqui sem alterar a estrutura.
	 */
	private static function pages(): array {
		return array(
			'rpsga'             => array( __( 'Dashboard', 'rpsga' ), 'rpsga_view_dashboard', 'page_dashboard' ),
			'rpsga-configuration' => array( __( 'Estrutura e painel', 'rpsga' ), 'rpsga_manage_unit', 'page_configuration' ),
			'rpsga-tickets'     => array( __( 'Senhas', 'rpsga' ), 'rpsga_issue_ticket', 'page_tickets' ),
			'rpsga-queues'      => array( __( 'Filas', 'rpsga' ), 'rpsga_manage_queue', 'page_queues' ),
			'rpsga-categories'  => array( __( 'Categorias', 'rpsga' ), 'rpsga_manage_unit', 'page_categories' ),
			'rpsga-reports'     => array( __( 'Relatórios', 'rpsga' ), 'rpsga_view_reports', 'page_reports' ),
			'rpsga-audit'       => array( __( 'Auditoria', 'rpsga' ), 'rpsga_view_audit', 'page_audit' ),
			'rpsga-appointments' => array( __( 'Agendamentos', 'rpsga' ), 'rpsga_issue_ticket', 'page_appointments' ),
			'rpsga-mytelegram'  => array( __( 'Meu Telegram', 'rpsga' ), 'rpsga_attend', 'page_mytelegram' ),
			'rpsga-members'     => array( __( 'Associados', 'rpsga' ), 'rpsga_manage_queue', 'page_members' ),
			'rpsga-backup'      => array( __( 'Backup e restauração', 'rpsga' ), 'rpsga_manage_all', 'page_backup' ),
			'rpsga-settings' => array( __( 'Configurações', 'rpsga' ), 'rpsga_manage_settings', 'page_settings' ),
		);
	}

	public static function page_configuration(): void {
		$tabs = array( 'units' => __( 'Unidades', 'rpsga' ), 'departments' => __( 'Departamentos', 'rpsga' ), 'counters' => __( 'Guichês', 'rpsga' ), 'attendants' => __( 'Atendentes', 'rpsga' ), 'panels' => __( 'Painéis eletrônicos', 'rpsga' ), 'media' => __( 'Mídias', 'rpsga' ), 'messages' => __( 'Mensagens', 'rpsga' ) );
		$legacy_entities = array( 'rpsga-units' => 'units', 'rpsga-departments' => 'departments', 'rpsga-counters' => 'counters', 'rpsga-attendants' => 'attendants', 'rpsga-panels' => 'panels', 'rpsga-media' => 'media', 'rpsga-messages' => 'messages' );
		$page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$entity = isset( $_GET['entity'] ) ? sanitize_key( wp_unslash( $_GET['entity'] ) ) : ( $legacy_entities[ $page_slug ] ?? 'units' );
		if ( ! isset( $tabs[ $entity ] ) ) { $entity = 'units'; }
		self::guard( 'attendants' === $entity ? 'rpsga_manage_all' : self::entities()[ $entity ][1] );
		?>
		<div class="wrap rpsga-wrap"><h1><?php esc_html_e( 'Estrutura e painel', 'rpsga' ); ?></h1><nav class="nav-tab-wrapper">
		<?php foreach ( $tabs as $key => $label ) : ?><a class="nav-tab <?php echo $entity === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'rpsga-configuration', 'entity' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?></nav></div>
		<?php
		if ( 'attendants' === $entity ) { include RPSGA_PATH . 'admin/views/attendants.php'; return; }
		self::render_crud( $entity );
	}

	public static function menu(): void {
		add_menu_page(
			__( 'Gestão de Atendimento', 'rpsga' ),
			__( 'Gestão de Atendimento', 'rpsga' ),
			'rpsga_view_dashboard',
			'rpsga',
			array( __CLASS__, 'page_dashboard' ),
			'dashicons-tickets-alt',
			30
		);

		foreach ( self::pages() as $slug => $page ) {
			self::$hooks[ $slug ] = add_submenu_page(
				'rpsga',
				$page[0],
				$page[0],
				$page[1],
				$slug,
				array( __CLASS__, $page[2] )
			);
		}
		foreach ( array_keys( array( 'rpsga-units' => 1, 'rpsga-departments' => 1, 'rpsga-counters' => 1, 'rpsga-attendants' => 1, 'rpsga-panels' => 1, 'rpsga-media' => 1, 'rpsga-messages' => 1 ) ) as $legacy ) {
			self::$hooks[ $legacy ] = add_submenu_page( null, '', '', 'read', $legacy, array( __CLASS__, 'page_configuration' ) );
		}
	}

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			if ( ! isset( self::$hooks['rpsga-configuration'] ) || self::$hooks['rpsga-configuration'] !== $hook ) { return; }
		}

		wp_enqueue_style( 'rpsga-admin', RPSGA_URL . 'admin/css/admin.css', array(), RPSGA_VERSION );

		if ( self::$hooks['rpsga'] === $hook ) {
			RPSGA_Dashboard::enqueue();
		}

		if ( self::$hooks['rpsga-reports'] === $hook ) {
			wp_enqueue_style( 'rpsga-dashboard', RPSGA_URL . 'assets/css/dashboard.css', array(), RPSGA_VERSION );
		}

		if ( $hook === ( self::$hooks['rpsga-configuration'] ?? '' ) || in_array( $hook, array( self::$hooks['rpsga-units'], self::$hooks['rpsga-departments'], self::$hooks['rpsga-counters'], self::$hooks['rpsga-categories'], self::$hooks['rpsga-panels'], self::$hooks['rpsga-media'], self::$hooks['rpsga-messages'] ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'rpsga-settings', RPSGA_URL . 'admin/js/settings.js', array( 'jquery' ), RPSGA_VERSION, true );
		}

		if ( $hook === ( self::$hooks['rpsga-configuration'] ?? '' ) || in_array( $hook, array( self::$hooks['rpsga-panels'], self::$hooks['rpsga-messages'] ), true ) ) {
			wp_enqueue_editor();
		}

		if ( self::$hooks['rpsga-settings'] === $hook ) {
			wp_enqueue_media();
			wp_enqueue_editor();
			wp_enqueue_script( 'rpsga-settings', RPSGA_URL . 'admin/js/settings.js', array( 'jquery' ), RPSGA_VERSION, true );
		}
	}

	/* ---------- Páginas ---------- */

	public static function page_dashboard(): void {
		self::guard( 'rpsga_view_dashboard' );
		include RPSGA_PATH . 'admin/views/dashboard.php';
	}

	public static function page_units(): void {
		self::render_crud( 'units' );
	}

	public static function page_departments(): void {
		self::render_crud( 'departments' );
	}

	public static function page_counters(): void {
		self::render_crud( 'counters' );
	}

	public static function page_panels(): void {
		self::render_crud( 'panels' );
	}

	public static function page_media(): void {
		self::render_crud( 'media' );
	}

	public static function page_messages(): void {
		self::render_crud( 'messages' );
	}

	public static function page_categories(): void {
		self::render_crud( 'categories' );
	}

	private static function render_crud( string $entity ): void {
		$map = self::entities();
		self::guard( $map[ $entity ][1] );
		$crud  = $map[ $entity ][0];
		// CRUD links always retain the selected tab, including legacy submenu URLs.
		$slug  = 'rpsga-configuration';
		// phpcs:disable WordPress.Security.NonceVerification
		$mode  = isset( $_GET['rpsga_mode'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_mode'] ) ) : 'list';
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
		$error  = self::consume_error();
		// phpcs:enable
		$row = ( 'edit' === $mode && $id ) ? $crud::find( $id ) : null;
		if ( $row && ! $crud::can_manage( $row ) ) {
			$row = null;
		}
		include RPSGA_PATH . 'admin/views/crud.php';
	}

	public static function page_attendants(): void {
		self::guard( 'rpsga_manage_all' );
		include RPSGA_PATH . 'admin/views/attendants.php';
	}

	public static function page_tickets(): void {
		self::guard( 'rpsga_issue_ticket' );
		include RPSGA_PATH . 'admin/views/tickets.php';
	}

	public static function page_queues(): void {
		self::guard( 'rpsga_manage_queue' );
		include RPSGA_PATH . 'admin/views/queues.php';
	}

	public static function page_audit(): void {
		self::guard( 'rpsga_view_audit' );
		// phpcs:disable WordPress.Security.NonceVerification
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$filters = array(
			'unit_id'     => isset( $_GET['f_unit'] ) ? absint( $_GET['f_unit'] ) : 0,
			'user_id'     => isset( $_GET['f_user'] ) ? absint( $_GET['f_user'] ) : 0,
			'action'      => isset( $_GET['f_action'] ) ? sanitize_key( wp_unslash( $_GET['f_action'] ) ) : '',
			'object_type' => isset( $_GET['f_object'] ) ? sanitize_key( wp_unslash( $_GET['f_object'] ) ) : '',
			'from'        => isset( $_GET['f_from'] ) ? sanitize_text_field( wp_unslash( $_GET['f_from'] ) ) : '',
			'to'          => isset( $_GET['f_to'] ) ? sanitize_text_field( wp_unslash( $_GET['f_to'] ) ) : '',
		);
		// phpcs:enable
		// Unidade pedida fora do escopo: nada é exibido.
		$visible = RPSGA_Auth::visible_unit_ids();
		if ( $filters['unit_id'] && null !== $visible && ! in_array( $filters['unit_id'], $visible, true ) ) {
			$filters['unit_id'] = -1;
		}
		list( $rows, $total ) = RPSGA_Audit::query( $page, 30, $filters );
		$pages = (int) ceil( $total / 30 );
		include RPSGA_PATH . 'admin/views/audit.php';
	}

	public static function page_reports(): void {
		self::guard( 'rpsga_view_reports' );
		include RPSGA_PATH . 'admin/views/reports.php';
	}

	public static function handle_telegram_webhook(): void {
		self::guard( 'rpsga_manage_settings' );
		check_admin_referer( 'rpsga_telegram_webhook' );
		list( $ok, $msg ) = RPSGA_Telegram::register_webhook();
		wp_safe_redirect( add_query_arg( array( 'page' => 'rpsga-settings', 'tab' => 'technical', 'tg' => $ok ? 'ok' : 'err', 'tg_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_telegram_webhook_remove(): void {
		self::guard( 'rpsga_manage_settings' ); check_admin_referer( 'rpsga_telegram_webhook_remove' );
		list( $ok, $msg ) = RPSGA_Telegram::remove_webhook();
		wp_safe_redirect( add_query_arg( array( 'page'=>'rpsga-settings','tab'=>'technical','tg'=>$ok?'ok':'err','tg_msg'=>rawurlencode($msg) ), admin_url('admin.php') ) ); exit;
	}

	public static function handle_panel_settings_export(): void {
		self::guard( 'rpsga_manage_settings' ); check_admin_referer( 'rpsga_panel_settings_export' );
		$out = array(); foreach ( RPSGA_Settings::definitions() as $key => $def ) { if ( 'panel' === $def[2] ) { $out[$key] = RPSGA_Settings::get($key); } }
		nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename=rpsga-panel-settings.json' ); echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); exit;
	}

	public static function handle_panel_settings_import(): void {
		self::guard( 'rpsga_manage_settings' ); check_admin_referer( 'rpsga_panel_settings_import' );
		$file = $_FILES['settings_file'] ?? array(); $data = ( ! empty($file['tmp_name']) && UPLOAD_ERR_OK === (int) $file['error'] ) ? json_decode( (string) file_get_contents( $file['tmp_name'] ), true ) : null;
		if ( ! is_array($data) ) { self::back('rpsga-settings', array('tab'=>'panel','rpsga_error'=>rawurlencode( __( 'Arquivo JSON inválido.', 'rpsga' ) ))); }
		foreach ( RPSGA_Settings::definitions() as $key => $def ) { if ( 'panel' === $def[2] && array_key_exists($key,$data) && ( is_scalar($data[$key]) || null === $data[$key] ) ) { $value = RPSGA_Settings::sanitize( $key, $data[$key] ); if ( null !== $value ) { RPSGA_Settings::set($key,$value); } } }
		self::back('rpsga-settings', array('tab'=>'panel','updated'=>'1'));
	}

	/**
	 * Regras de fila por departamento: política da unidade, exige rpsga_manage_unit e escopo.
	 */
	public static function handle_queue_rules_save(): void {
		self::guard( 'rpsga_manage_unit' );
		$dept = isset( $_POST['department_id'] ) ? absint( $_POST['department_id'] ) : 0;
		check_admin_referer( 'rpsga_queue_rules_' . $dept );
		$d = RPSGA_Departments::find( $dept );
		if ( ! $d || ! self::appointment_scope_ok( (int) $d->unit_id, (int) $d->id ) ) {
			self::back( 'rpsga-queues', array( 'rpsga_error' => rawurlencode( __( 'Departamento não encontrado ou sem acesso.', 'rpsga' ) ) ) );
		}
		$rules = array(
			'mode'          => isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '',
			'ratio'         => isset( $_POST['ratio'] ) ? absint( $_POST['ratio'] ) : 3,
			'aging_minutes' => isset( $_POST['aging_minutes'] ) ? absint( $_POST['aging_minutes'] ) : 0,
		);
		$err = RPSGA_Queue_Rules::save( (int) $d->unit_id, $dept, $rules, ! empty( $_POST['active'] ), get_current_user_id() );
		self::back( 'rpsga-queues', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'rules_saved', 'f_unit' => (int) $d->unit_id ) );
	}

	public static function page_appointments(): void {
		self::guard( 'rpsga_issue_ticket' );
		include RPSGA_PATH . 'admin/views/appointments.php';
	}

	private static function appointment_scope_ok( int $unit, int $dept ): bool {
		$uid = get_current_user_id();
		return RPSGA_Auth::can_unit( $uid, $unit ) && RPSGA_Auth::can_department( $uid, $dept );
	}

	public static function handle_appointment_save(): void {
		self::guard( 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_appointment_save' );
		$unit = isset( $_POST['unit_id'] ) ? absint( $_POST['unit_id'] ) : 0;
		$dept = isset( $_POST['department_id'] ) ? absint( $_POST['department_id'] ) : 0;
		$cat  = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$date = isset( $_POST['scheduled_date'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_date'] ) ) : '';
		$time = isset( $_POST['scheduled_time'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_time'] ) ) : '';
		$name = isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '';
		$note = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		if ( ! self::appointment_scope_ok( $unit, $dept ) ) {
			self::back( 'rpsga-appointments', array( 'rpsga_error' => rawurlencode( __( 'Você não tem acesso a esta unidade ou departamento.', 'rpsga' ) ) ) );
		}
		list( $a, $err ) = RPSGA_Appointments::create( $unit, $dept, $cat, $date, $time, $name ?: null, $note ?: null, get_current_user_id() );
		self::back( 'rpsga-appointments', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'created', 'rpsga_code' => $a->booking_code, 'f_date' => $date ) );
	}

	public static function handle_appointment_action(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$op = isset( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : '';
		if ( ! in_array( $op, array( 'cancel', 'noshow', 'checkin' ), true ) ) {
			wp_die( esc_html__( 'Ação inválida.', 'rpsga' ), '', array( 'response' => 400 ) );
		}
		self::guard( 'checkin' === $op ? 'rpsga_issue_ticket' : 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_appt_' . $op . '_' . $id );

		$a = RPSGA_Appointments::find( $id );
		if ( ! $a || ! self::appointment_scope_ok( (int) $a->unit_id, (int) $a->department_id ) ) {
			self::back( 'rpsga-appointments', array( 'rpsga_error' => rawurlencode( __( 'Agendamento não encontrado ou sem acesso.', 'rpsga' ) ) ) );
		}
		$args = array( 'f_date' => $a->scheduled_date );
		if ( 'cancel' === $op ) {
			$err = RPSGA_Appointments::cancel( $id );
			$args += $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'cancelled' );
		} elseif ( 'noshow' === $op ) {
			$err = RPSGA_Appointments::mark_no_show( $id );
			$args += $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'no_show' );
		} else {
			$force = ! empty( $_GET['force'] ) && RPSGA_Permissions::can( 'rpsga_manage_queue' );
			list( $ticket, $err ) = RPSGA_Appointments::check_in( $a, $force );
			$args += $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'checked_in', 'rpsga_code' => $ticket->code );
		}
		self::back( 'rpsga-appointments', $args );
	}

	public static function page_mytelegram(): void {
		self::guard( 'rpsga_attend' );
		include RPSGA_PATH . 'admin/views/mytelegram.php';
	}

	public static function handle_mytelegram(): void {
		self::guard( 'rpsga_attend' );
		check_admin_referer( 'rpsga_mytelegram' );
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$uid = get_current_user_id();
		if ( 'code' === $op ) {
			if ( ! RPSGA_Telegram::enabled() ) {
				self::back( 'rpsga-mytelegram', array( 'rpsga_error' => rawurlencode( __( 'O bot do Telegram ainda não foi configurado pelo administrador.', 'rpsga' ) ) ) );
			}
			$code = RPSGA_Telegram_Staff::make_code( $uid );
			self::back( 'rpsga-mytelegram', array( 'rpsga_notice' => 'code', 'rpsga_code' => $code ) );
		}
		if ( 'unlink' === $op ) {
			RPSGA_Telegram_Staff::unlink( $uid );
			self::back( 'rpsga-mytelegram', array( 'rpsga_notice' => 'unlinked' ) );
		}
		if ( 'chat_id' === $op ) {
			$error = RPSGA_Telegram_Staff::set_chat_id( $uid, isset( $_POST['chat_id'] ) ? sanitize_text_field( wp_unslash( $_POST['chat_id'] ) ) : '' );
			self::back( 'rpsga-mytelegram', $error ? array( 'rpsga_error' => rawurlencode( $error ) ) : array( 'rpsga_notice' => 'chat_saved' ) );
		}
		wp_die( esc_html__( 'Ação inválida.', 'rpsga' ), '', array( 'response' => 400 ) );
	}

	public static function page_members(): void {
		self::guard( 'rpsga_manage_queue' );
		include RPSGA_PATH . 'admin/views/members.php';
	}

	public static function handle_member_save(): void {
		self::guard( 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_member_save' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$data = array(
			'member_number' => isset( $_POST['member_number'] ) ? sanitize_text_field( wp_unslash( $_POST['member_number'] ) ) : '',
			'category_id'   => isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0,
			'full_name'     => isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '',
			'address'       => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
			'cpf'           => isset( $_POST['cpf'] ) ? sanitize_text_field( wp_unslash( $_POST['cpf'] ) ) : '',
			'phone'         => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'telegram_id'   => isset( $_POST['telegram_id'] ) ? sanitize_text_field( wp_unslash( $_POST['telegram_id'] ) ) : '',
			'show_name'     => ! empty( $_POST['show_name'] ) ? 1 : 0,
			'status'        => ! empty( $_POST['inactive'] ) ? 'inactive' : 'active',
		);
		list( $new_id, $err ) = RPSGA_Members::save( $data, $id, get_current_user_id() );
		if ( $err ) {
			self::back( 'rpsga-members', array( 'rpsga_error' => rawurlencode( $err ), 'edit' => $id ) );
		}
		self::back( 'rpsga-members', array( 'rpsga_notice' => $id ? 'updated' : 'created' ) );
	}

	public static function handle_member_action(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$op = isset( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : '';
		if ( ! in_array( $op, array( 'activate', 'deactivate', 'unlink_tg', 'delete' ), true ) ) {
			wp_die( esc_html__( 'Ação inválida.', 'rpsga' ), '', array( 'response' => 400 ) );
		}
		self::guard( 'delete' === $op ? 'rpsga_manage_all' : 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_member_' . $op . '_' . $id );
		if ( 'delete' === $op ) {
			$err = RPSGA_Members::delete( $id );
		} elseif ( 'unlink_tg' === $op ) {
			RPSGA_Members::unlink_telegram( $id );
			$err = null;
		} else {
			$err = RPSGA_Members::set_status( $id, 'activate' === $op ? 'active' : 'inactive' );
		}
		self::back( 'rpsga-members', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => $op ) );
	}

	public static function handle_member_attendance(): void {
		self::guard( 'rpsga_manage_queue' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$present = isset( $_POST['present'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['present'] ) );
		check_admin_referer( 'rpsga_member_attendance_' . $id );
		$err = RPSGA_Members::set_attendance( $id, current_time( 'Y-m-d' ), $present, get_current_user_id() );
		if ( $present && ! $err ) {
			$ticket = RPSGA_Members::active_ticket( $id );
			if ( ! $ticket ) {
				self::back( 'rpsga-members', array( 'rpsga_error' => rawurlencode( __( 'Presença registrada, mas este associado não tem uma senha ativa hoje para imprimir.', 'rpsga' ) ) ) );
			}
			if ( ! RPSGA_Auth::can_unit( get_current_user_id(), (int) $ticket->unit_id ) || ! RPSGA_Auth::can_department( get_current_user_id(), (int) $ticket->department_id ) ) {
				self::back( 'rpsga-members', array( 'rpsga_error' => rawurlencode( __( 'Presença registrada, mas você não tem acesso à unidade ou ao departamento desta senha.', 'rpsga' ) ) ) );
			}
			$r = RPSGA_Receipt::build( $ticket, false );
			RPSGA_Audit::log( 'ticket_reprinted', 'ticket', (int) $ticket->id, null, array( 'format' => 'html', 'source' => 'member_presence' ), (int) $ticket->unit_id );
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Type: text/html; charset=utf-8' );
			include RPSGA_PATH . 'admin/views/receipt.php';
			exit;
		}
		self::back( 'rpsga-members', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => $present ? 'present' : 'absent' ) );
	}

	public static function page_backup(): void {
		self::guard( 'rpsga_manage_all' );
		include RPSGA_PATH . 'admin/views/backup.php';
	}

	public static function handle_backup_create(): void {
		self::guard( 'rpsga_manage_all' );
		check_admin_referer( 'rpsga_backup_create' );
		list( $name, $err ) = RPSGA_Backup::create( 'manual' );
		self::back( 'rpsga-backup', $name ? array( 'rpsga_notice' => 'created' ) : array( 'rpsga_error' => rawurlencode( (string) $err ) ) );
	}

	public static function handle_backup_download(): void {
		self::guard( 'rpsga_manage_all' );
		$name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		$path = RPSGA_Backup::path_for( $name );
		if ( ! $path ) {
			wp_die( esc_html__( 'Arquivo não encontrado.', 'rpsga' ), '', array( 'response' => 404 ) );
		}
		RPSGA_Audit::log( 'backup_downloaded', 'backup', 0, null, array( 'file' => $name ) );
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function handle_backup_delete(): void {
		self::guard( 'rpsga_manage_all' );
		$name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'rpsga_backup_delete_' . $name );
		self::back( 'rpsga-backup', RPSGA_Backup::delete( $name ) ? array( 'rpsga_notice' => 'deleted' ) : array( 'rpsga_error' => rawurlencode( __( 'Arquivo não encontrado.', 'rpsga' ) ) ) );
	}

	public static function handle_backup_restore(): void {
		self::guard( 'rpsga_manage_all' );
		check_admin_referer( 'rpsga_backup_restore' );
		$confirm_raw = isset( $_POST['confirm_text'] ) && is_string( $_POST['confirm_text'] ) ? wp_unslash( $_POST['confirm_text'] ) : '';
		$confirm = trim( sanitize_text_field( $confirm_raw ) );
		if ( RPSGA_Backup::CONFIRM_TEXT !== $confirm ) {
			self::back( 'rpsga-backup', array( 'rpsga_error' => rawurlencode( __( 'Digite RESTAURAR para confirmar.', 'rpsga' ) ) ) );
		}
		$path = null;
		$name = isset( $_POST['stored_file'] ) && is_string( $_POST['stored_file'] ) ? sanitize_file_name( wp_unslash( $_POST['stored_file'] ) ) : '';
		if ( '' !== $name ) {
			$available = array_column( RPSGA_Backup::files(), 'name' );
			$path = in_array( $name, $available, true ) ? RPSGA_Backup::path_for( $name ) : null;
		} elseif ( ! empty( $_FILES['backup_file']['tmp_name'] ) && is_uploaded_file( $_FILES['backup_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$path = $_FILES['backup_file']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		if ( ! $path ) {
			self::back( 'rpsga-backup', array( 'rpsga_error' => rawurlencode( __( 'Selecione um backup da lista ou envie um arquivo.', 'rpsga' ) ) ) );
		}
		list( $counts, $err ) = RPSGA_Backup::restore( $path );
		self::back( 'rpsga-backup', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'restored' ) );
	}

	public static function page_settings(): void {
		self::guard( 'rpsga_manage_settings' );
		include RPSGA_PATH . 'admin/views/settings.php';
	}

	public static function page_panel_customization(): void {
		self::guard( 'rpsga_manage_settings' );
		$_GET['tab'] = 'panel'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		include RPSGA_PATH . 'admin/views/settings.php';
	}

	private static function guard( string $cap ): void {
		if ( ! RPSGA_Permissions::can( $cap ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'rpsga' ), '', array( 'response' => 403 ) );
		}
	}

	/* ---------- Ações ---------- */

	public static function handle_save_settings(): void {
		self::guard( 'rpsga_manage_settings' );
		check_admin_referer( 'rpsga_save_settings' );

		$group  = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		$groups = array( 'institutional', 'service', 'panel', 'audio', 'technical' );
		if ( ! in_array( $group, $groups, true ) ) {
			wp_die( esc_html__( 'Grupo de configurações inválido.', 'rpsga' ), '', array( 'response' => 400 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		list( $before, $after ) = RPSGA_Settings::save_group( $group, (array) $_POST );

		RPSGA_Audit::log( 'settings_updated', 'settings', 0, $before, $after );

		wp_safe_redirect( add_query_arg( array( 'page' => 'rpsga-settings', 'tab' => $group, 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function entity_or_die( string $entity ): array {
		$map = self::entities();
		if ( ! isset( $map[ $entity ] ) ) {
			wp_die( esc_html__( 'Entidade inválida.', 'rpsga' ), '', array( 'response' => 400 ) );
		}
		self::guard( $map[ $entity ][1] );
		return $map[ $entity ];
	}

	/**
	 * Tentativa de alterar registro fora do escopo: registra na auditoria e volta com erro.
	 */
	private static function deny_scope( string $entity, int $id, string $op ): void {
		RPSGA_Audit::log( 'scope_denied', $entity, $id, null, array( 'operation' => $op ) );
		self::back( 'rpsga-' . $entity, array( 'rpsga_error' => rawurlencode( __( 'Você não tem permissão para gerenciar este registro ou esta unidade.', 'rpsga' ) ) ) );
	}

	private static function back( string $page, array $args ): void {
		if ( isset( $args['rpsga_error'] ) ) {
			$message = rawurldecode( (string) $args['rpsga_error'] );
			set_transient( 'rpsga_error_' . get_current_user_id(), sanitize_text_field( $message ), MINUTE_IN_SECONDS );
			$args['rpsga_error'] = 'notice';
		}
		$unified = array( 'units', 'departments', 'counters', 'panels', 'media', 'messages' );
		foreach ( $unified as $entity ) {
			if ( 'rpsga-' . $entity === $page ) {
				$page = 'rpsga-configuration';
				$args['entity'] = $entity;
				break;
			}
		}
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Consome uma mensagem transitória de erro; o texto não trafega na URL. */
	public static function consume_error(): string {
		if ( empty( $_GET['rpsga_error'] ) ) { return ''; }
		$key = 'rpsga_error_' . get_current_user_id();
		$message = (string) get_transient( $key );
		delete_transient( $key );
		return sanitize_text_field( $message );
	}

	public static function handle_crud_save(): void {
		$entity = isset( $_POST['entity'] ) ? sanitize_key( wp_unslash( $_POST['entity'] ) ) : '';
		list( $crud ) = self::entity_or_die( $entity );
		check_admin_referer( 'rpsga_crud_save_' . $entity );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// Escopo: o registro atual e os valores novos precisam estar nas unidades do usuário.
		$current = $id ? $crud::find( $id ) : null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ( $id && ! $current ) || ! $crud::can_manage( $current, $crud::sanitize( (array) $_POST ) ) ) {
			self::deny_scope( $entity, $id, 'save' );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		list( $saved_id, $errors ) = $crud::save( (array) $_POST, $id );

		if ( $errors ) {
			self::back( 'rpsga-' . $entity, array( 'rpsga_mode' => $id ? 'edit' : 'new', 'id' => $id, 'rpsga_error' => rawurlencode( implode( ' ', $errors ) ) ) );
		}
		self::back( 'rpsga-' . $entity, array( 'rpsga_notice' => 'saved' ) );
	}

	/**
	 * Bloquear, ativar ou excluir um registro (GET com nonce por registro).
	 */
	public static function handle_crud_action(): void {
		$entity = isset( $_GET['entity'] ) ? sanitize_key( wp_unslash( $_GET['entity'] ) ) : '';
		$op     = isset( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		list( $crud ) = self::entity_or_die( $entity );
		check_admin_referer( 'rpsga_crud_action_' . $entity . '_' . $id );

		$current = $crud::find( $id );
		if ( ! $current || ! $crud::can_manage( $current ) ) {
			self::deny_scope( $entity, $id, $op );
		}

		if ( 'delete' === $op ) {
			$error = $crud::delete( $id );
			if ( $error ) {
				self::back( 'rpsga-' . $entity, array( 'rpsga_error' => rawurlencode( $error ) ) );
			}
			self::back( 'rpsga-' . $entity, array( 'rpsga_notice' => 'deleted' ) );
		}
		if ( in_array( $op, array( 'block', 'activate' ), true ) ) {
			$crud::set_status( $id, 'block' === $op ? 'blocked' : 'active' );
			self::back( 'rpsga-' . $entity, array( 'rpsga_notice' => 'saved' ) );
		}
		self::back( 'rpsga-' . $entity, array() );
	}

	public static function handle_user_save(): void {
		self::guard( 'rpsga_manage_all' );
		check_admin_referer( 'rpsga_user_save' );

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$user    = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			self::back( 'rpsga-attendants', array( 'rpsga_error' => rawurlencode( __( 'Usuário inválido.', 'rpsga' ) ) ) );
		}
		if ( RPSGA_Auth::is_global( $user_id ) ) {
			self::back( 'rpsga-attendants', array( 'rpsga_error' => rawurlencode( __( 'Administradores gerais já têm acesso a tudo; não há o que restringir.', 'rpsga' ) ) ) );
		}

		$roles = array_keys( RPSGA_Permissions::roles() );
		$role  = isset( $_POST['rpsga_role'] ) ? sanitize_key( wp_unslash( $_POST['rpsga_role'] ) ) : '';
		if ( ! in_array( $role, $roles, true ) ) {
			self::back( 'rpsga-attendants', array( 'rpsga_error' => rawurlencode( __( 'Perfil inválido.', 'rpsga' ) ) ) );
		}

		$before_roles = array_values( array_intersect( $roles, (array) $user->roles ) );
		foreach ( $roles as $r ) {
			if ( $r !== $role ) {
				$user->remove_role( $r );
			}
		}
		$user->add_role( $role );
		RPSGA_Audit::log( 'user_role_updated', 'user', $user_id, array( 'roles' => $before_roles ), array( 'roles' => array( $role ) ) );

		// Só aceita IDs que existem; valores de $_POST são normalizados por absint em save_scope.
		$units    = isset( $_POST['units'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['units'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$depts    = isset( $_POST['departments'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['departments'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$counters = isset( $_POST['counters'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['counters'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		RPSGA_Auth::save_scope( $user_id, $units, $depts, $counters );
		$tg_error = RPSGA_Telegram_Staff::set_chat_id( $user_id, isset( $_POST['chat_id'] ) ? sanitize_text_field( wp_unslash( $_POST['chat_id'] ) ) : '' );
		if ( $tg_error ) { self::back( 'rpsga-attendants', array( 'rpsga_mode' => 'edit', 'user_id' => $user_id, 'rpsga_error' => rawurlencode( $tg_error ) ) ); }

		self::back( 'rpsga-attendants', array( 'rpsga_notice' => 'saved' ) );
	}

	public static function handle_user_remove(): void {
		self::guard( 'rpsga_manage_all' );
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
		check_admin_referer( 'rpsga_user_remove_' . $user_id );

		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( $user && ! RPSGA_Auth::is_global( $user_id ) ) {
			$before = array_values( array_intersect( array_keys( RPSGA_Permissions::roles() ), (array) $user->roles ) );
			foreach ( array_keys( RPSGA_Permissions::roles() ) as $r ) {
				$user->remove_role( $r );
			}
			RPSGA_Auth::save_scope( $user_id, array(), array(), array() );
			RPSGA_Audit::log( 'user_access_removed', 'user', $user_id, array( 'roles' => $before ), null );
		}
		self::back( 'rpsga-attendants', array( 'rpsga_notice' => 'saved' ) );
	}

	public static function handle_ticket_issue(): void {
		self::guard( 'rpsga_issue_ticket' );
		check_admin_referer( 'rpsga_ticket_issue' );

		$unit = isset( $_POST['unit_id'] ) ? absint( $_POST['unit_id'] ) : 0;
		$dept = isset( $_POST['department_id'] ) ? absint( $_POST['department_id'] ) : 0;
		$cat  = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$name = isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '';

		// Escopo: o usuário só emite senhas nas unidades/departamentos que lhe foram atribuídos.
		if ( ! RPSGA_Auth::can_unit( get_current_user_id(), $unit ) || ! RPSGA_Auth::can_department( get_current_user_id(), $dept ) ) {
			self::back( 'rpsga-tickets', array( 'rpsga_error' => rawurlencode( __( 'Você não tem acesso a esta unidade ou departamento.', 'rpsga' ) ) ) );
		}

		list( $ticket, $error ) = RPSGA_Tickets::issue( $unit, $dept, $cat, $name ?: null );
		if ( $error ) {
			self::back( 'rpsga-tickets', array( 'rpsga_error' => rawurlencode( $error ) ) );
		}
		self::back( 'rpsga-tickets', array( 'rpsga_issued' => rawurlencode( $ticket->code ) ) );
	}

	/**
	 * Reimpressão do comprovante: página 80 mm (impressão do navegador) ou arquivo ESC/POS (.bin) para agentes locais.
	 */
	public static function handle_ticket_reprint(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		self::guard( 'rpsga_issue_ticket' );
		check_admin_referer( 'rpsga_ticket_reprint_' . $id );

		$t = RPSGA_Tickets::find( $id );
		if ( ! $t || ! RPSGA_Auth::can_unit( get_current_user_id(), (int) $t->unit_id ) || ! RPSGA_Auth::can_department( get_current_user_id(), (int) $t->department_id ) ) {
			wp_die( esc_html__( 'Senha não encontrada ou sem acesso.', 'rpsga' ), '', array( 'response' => 404 ) );
		}
		$r      = RPSGA_Receipt::build( $t, false );
		$format = isset( $_GET['format'] ) && 'bin' === sanitize_key( wp_unslash( $_GET['format'] ) ) ? 'bin' : 'html';
		RPSGA_Audit::log( 'ticket_reprinted', 'ticket', $id, null, array( 'format' => $format ), (int) $t->unit_id );

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		if ( 'bin' === $format ) {
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="senha-' . preg_replace( '/[^A-Za-z0-9\-]/', '', $r['code'] ) . '.bin"' );
			echo RPSGA_Receipt::escpos( $r ); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		include RPSGA_PATH . 'admin/views/receipt.php';
		exit;
	}

	public static function handle_ticket_readd(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		self::guard( 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_ticket_readd_' . $id );
		$t = RPSGA_Tickets::find( $id );
		if ( ! $t || ! RPSGA_Auth::can_unit( get_current_user_id(), (int) $t->unit_id ) || ! RPSGA_Auth::can_department( get_current_user_id(), (int) $t->queue_department_id ) ) {
			wp_die( esc_html__( 'Senha não encontrada ou sem acesso.', 'rpsga' ), '', array( 'response' => 404 ) );
		}
		$err = RPSGA_Tickets::readd( $id );
		self::back( 'rpsga-tickets', $err ? array( 'rpsga_error' => rawurlencode( $err ) ) : array( 'rpsga_notice' => 'readded' ) );
	}

	public static function handle_ticket_cancel(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		self::guard( 'rpsga_manage_queue' );
		check_admin_referer( 'rpsga_ticket_cancel_' . $id );

		$target = RPSGA_Tickets::find( $id );
		if ( $target && ! RPSGA_Auth::can_unit( get_current_user_id(), (int) $target->unit_id ) ) {
			self::back( 'rpsga-tickets', array( 'rpsga_error' => rawurlencode( __( 'Você não tem acesso a esta unidade.', 'rpsga' ) ) ) );
		}

		$error = RPSGA_Tickets::cancel( $id );
		self::back( 'rpsga-tickets', $error ? array( 'rpsga_error' => rawurlencode( $error ) ) : array( 'rpsga_notice' => 'cancelled' ) );
	}

	/**
	 * Remoção completa dos dados: exige capability, nonce e digitação da palavra de confirmação.
	 */
	public static function handle_purge(): void {
		self::guard( 'rpsga_manage_all' );
		check_admin_referer( 'rpsga_purge_data' );

		$confirm = isset( $_POST['confirm_text'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_text'] ) ) : '';
		if ( 'EXCLUIR' !== $confirm ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'rpsga-settings', 'tab' => 'technical', 'purge_error' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		RPSGA_Audit::log( 'data_purged', 'plugin', 0 );
		self::purge_all();

		deactivate_plugins( RPSGA_BASENAME );
		wp_safe_redirect( admin_url( 'plugins.php?deactivate=true' ) );
		exit;
	}

	/**
	 * Apaga tabelas, opções e roles do plugin.
	 */
	public static function purge_all(): void {
		global $wpdb;
		foreach ( RPSGA_Database::table_names() as $name ) {
			$table = RPSGA_Database::table( $name );
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
		}
		delete_option( 'rpsga_db_version' );
		delete_option( 'rpsga_version' );
		RPSGA_Permissions::remove_roles();
		foreach ( array( RPSGA_Auth::META_UNITS, RPSGA_Auth::META_DEPARTMENTS, RPSGA_Auth::META_COUNTERS ) as $meta_key ) {
			delete_metadata( 'user', 0, $meta_key, '', true );
		}
	}

	/**
	 * Exportação de relatório (CSV, Excel, PDF): GET com nonce, capability e escopo do usuário.
	 */
	public static function handle_report_export(): void {
		self::guard( 'rpsga_view_reports' );
		check_admin_referer( 'rpsga_report_export' );

		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$raw     = array(
			'from'          => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'            => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
			'unit_id'       => isset( $_GET['unit_id'] ) ? absint( $_GET['unit_id'] ) : 0,
			'department_id' => isset( $_GET['department_id'] ) ? absint( $_GET['department_id'] ) : 0,
			'user_id'       => isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0,
			'counter_id'    => isset( $_GET['counter_id'] ) ? absint( $_GET['counter_id'] ) : 0,
			'category_id'   => isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0,
			'status'        => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
		);
		$format  = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'detail';
		// phpcs:enable

		$filters = RPSGA_Reports::normalize_filters( $raw );
		$path    = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'rpsga-export' ) : tempnam( sys_get_temp_dir(), 'rpsga' );
		$rows    = 0;
		$error   = RPSGA_Export::generate( $format, $filters, $section, $path, $rows );

		if ( $error ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			self::back( 'rpsga-reports', array_merge( array_filter( $raw ), array( 'rpsga_error' => rawurlencode( $error ) ) ) );
		}

		RPSGA_Audit::log(
			'report_exported',
			'report',
			0,
			null,
			array(
				'format'  => $format,
				'section' => 'csv' === $format ? $section : 'all',
				'from'    => $filters['from'],
				'to'      => $filters['to'],
				'filters' => array_diff_key( $raw, array( 'from' => 1, 'to' => 1 ) ),
				'rows'    => $rows,
			),
			$filters['unit_id'] ?: null
		);

		$name = RPSGA_Export::filename( $format );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . RPSGA_Export::mime( $format ) );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		exit;
	}
}
