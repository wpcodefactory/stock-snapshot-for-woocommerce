<?php
/**
 * Stock Snapshot for WooCommerce - Admin Class (screens under WPFactory > Stock History, product box, exports)
 *
 * @version 3.0.0
 * @since   1.2.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Admin' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Admin class.
	 *
	 * @version 3.0.0
	 * @since   1.2.0
	 */
	class Alg_WC_Stock_Snapshot_Admin {

		/**
		 * Page slug.
		 *
		 * @var string
		 */
		const PAGE = 'alg-wc-stock-history';

		/**
		 * Screens.
		 *
		 * @var Alg_WC_Stock_Snapshot_Screens
		 */
		public $screens;

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   1.2.0
		 */
		public function __construct() {
			require_once plugin_dir_path( __FILE__ ) . 'v3/class-alg-wc-stock-snapshot-screens.php';
			$this->screens = new Alg_WC_Stock_Snapshot_Screens( $this );

			add_action( 'admin_menu', array( $this, 'menu' ), 20 );
			add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
			add_action( 'current_screen', array( $this, 'quiet_notices' ) );
			add_filter( 'admin_body_class', array( $this, 'body_class' ) );
			add_action( 'admin_init', array( $this, 'redirect_old_screens' ), 1 );
			add_action( 'admin_notices', array( $this, 'moved_notice' ) );

			// Product box and the 2.x per-product CSV link.
			add_action( 'add_meta_boxes', array( $this, 'add_stock_snapshot_meta_box' ) );
			add_action( 'admin_init', array( $this, 'export_csv' ) );

			foreach ( array( 'settings', 'adjust', 'undo', 'check', 'delete', 'delete_legacy', 'export', 'export_dates', 'export_low', 'new_key' ) as $a ) {
				add_action( 'admin_post_alg_wc_stock_snapshot_' . $a, array( $this, 'handle_' . $a ) );
			}
			add_action( 'wp_ajax_alg_wc_stock_snapshot_progress', array( $this, 'ajax_progress' ) );

			// 2.x background report AJAX: now answers only for staff, with a nonce (nothing to prepare any more).
			add_action( 'wp_ajax_alg_wc_stock_snapshot_report', array( $this, 'report_ajax' ) );
		}

		/**
		 * Who can use the screens (shop managers included).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return string
		 */
		public static function cap() {
			return Alg_WC_Stock_Snapshot_Reports::cap();
		}

		/**
		 * Core.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return Alg_WC_Stock_Snapshot_Core
		 */
		public function get_core() {
			return alg_wc_stock_snapshot()->core;
		}

		/**
		 * Screen URL.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $args Args.
		 *
		 * @return string Raw URL.
		 */
		public function url( $args = array() ) {
			return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
		}

		/**
		 * admin-post URL with a nonce (raw).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $action Action without prefix.
		 * @param array  $args   Args.
		 *
		 * @return string
		 */
		public function post_url( $action, $args = array() ) {
			return add_query_arg(
				array_merge(
					array( 'action' => 'alg_wc_stock_snapshot_' . $action ),
					$args,
					array( '_wpnonce' => wp_create_nonce( 'alg_wc_stock_snapshot_' . $action ) )
				),
				admin_url( 'admin-post.php' )
			);
		}

		/**
		 * Menu: WPFactory > Stock History (WooCommerce menu when the WPFactory menu library is missing).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function menu() {
			$title = __( 'Stock History', 'stock-snapshot-for-woocommerce' );
			$page  = __( 'Stock History & Reports Manager', 'stock-snapshot-for-woocommerce' );
			if ( class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
				$menu = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();
				if ( method_exists( $menu, 'add_submenu_page' ) ) {
					$menu->add_submenu_page( $page, $title, self::cap(), self::PAGE, array( $this->screens, 'render' ) );
					return;
				}
			}
			add_submenu_page( 'woocommerce', $page, $title, self::cap(), self::PAGE, array( $this->screens, 'render' ) );
		}

		/**
		 * Is this our screen?
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public function is_screen() {
			return ( isset( $_GET['page'] ) && self::PAGE === $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen check only.
		}

		/**
		 * Body class.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $c Classes.
		 *
		 * @return string
		 */
		public function body_class( $c ) {
			return $this->is_screen() ? $c . ' wpf-shr-screen' : $c;
		}

		/**
		 * Only our notices on our screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function quiet_notices() {
			if ( $this->is_screen() ) {
				remove_all_actions( 'admin_notices' );
				remove_all_actions( 'all_admin_notices' );
			}
		}

		/**
		 * Assets: our screen and the product edit screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $hook Hook suffix.
		 */
		public function assets( $hook ) {
			$is_product = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && 'product' === get_post_type();
			if ( ! $this->is_screen() && ! $is_product ) {
				return;
			}
			$file = ALG_WC_STOCK_SNAPSHOT_FILE;
			$dir  = plugin_dir_path( $file ) . 'assets/';
			$base = plugin_dir_url( $file ) . 'assets/';
			$ver  = function ( $f ) use ( $dir ) {
				return ALG_WC_STOCK_SNAPSHOT_VERSION . '.' . ( file_exists( $dir . $f ) ? filemtime( $dir . $f ) : 0 );
			};
			wp_enqueue_style( 'alg-wc-stock-snapshot-admin', $base . 'admin.css', array(), $ver( 'admin.css' ) );
			if ( ! $this->is_screen() ) {
				return;
			}
			wp_enqueue_script( 'alg-wc-stock-snapshot-admin', $base . 'admin.js', array( 'jquery' ), $ver( 'admin.js' ), true );
			wp_localize_script(
				'alg-wc-stock-snapshot-admin',
				'algWcStockSnapshot',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'alg_wc_stock_snapshot_progress' ),
					'text'  => array(
						'confirmDelete' => __( 'Delete all stock history? This cannot be undone.', 'stock-snapshot-for-woocommerce' ),
						'working'       => __( 'Working...', 'stock-snapshot-for-woocommerce' ),
						'on'            => __( 'On', 'stock-snapshot-for-woocommerce' ),
						'off'           => __( 'Off', 'stock-snapshot-for-woocommerce' ),
					),
				)
			);
			// WooCommerce product search (Adjust stock).
			if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
				wp_enqueue_script( 'wc-enhanced-select' );
				wp_enqueue_style( 'woocommerce_admin_styles' );
			}
		}

		/**
		 * Old 2.x screens (WooCommerce > Settings > Stock Snapshot) open the new screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function redirect_old_screens() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only redirect of an old screen address.
			if ( ! isset( $_GET['page'], $_GET['tab'] ) || 'wc-settings' !== $_GET['page'] || 'alg_wc_stock_snapshot' !== $_GET['tab'] || wp_doing_ajax() || 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
				return;
			}
			$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$map = array(
				''        => 'settings',
				'report'  => 'history',
				'history' => 'dates',
				'emails'  => 'emails',
				'tools'   => 'tools',
			);
			$tab = isset( $map[ $section ] ) ? $map[ $section ] : 'overview';
			wp_safe_redirect( $this->url( array( 'tab' => $tab ) ) );
			exit;
		}

		/**
		 * One-time notice after the update: where the plugin moved.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 */
		public function moved_notice() {
			if ( ! current_user_can( self::cap() ) || get_user_meta( get_current_user_id(), 'alg_wc_stock_snapshot_moved_seen', true ) || ! get_option( 'alg_wc_stock_snapshot_upgraded_from_2' ) ) {
				return;
			}
			// 3.0.1 also left this mark on stores that started with 3.0.0: those have no imported 2.x history.
			$import = get_option( Alg_WC_Stock_Snapshot_Jobs::IMPORT_OPTION, array() );
			if ( (int) get_option( 'alg_wc_stock_snapshot_upgraded_from_2' ) >= 3 && empty( $import['total'] ) ) {
				return;
			}
			$screen = get_current_screen();
			if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'edit-product' ), true ) ) {
				return;
			}
			update_user_meta( get_current_user_id(), 'alg_wc_stock_snapshot_moved_seen', 1 );
			echo '<div class="notice notice-info is-dismissible"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link to the Stock History screen. */
					__( 'Stock History has a new home with faster reports, order numbers on every sale and stock adjustments: %s', 'stock-snapshot-for-woocommerce' ),
					'<a href="' . esc_url( $this->url() ) . '">' . esc_html__( 'WPFactory > Stock History', 'stock-snapshot-for-woocommerce' ) . '</a>'
				)
			) . '</p></div>';
		}

		/*
		 * Requests.
		 */

		/**
		 * Check nonce and capability of an admin-post request.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $action Action without prefix.
		 */
		protected function guard( $action ) {
			if ( ! current_user_can( self::cap() ) ) {
				wp_die( esc_html__( 'You cannot use this screen.', 'stock-snapshot-for-woocommerce' ), 403 );
			}
			check_admin_referer( 'alg_wc_stock_snapshot_' . $action );
		}

		/**
		 * Flash a notice for the next screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $type ok, warn, bad, info.
		 * @param string $text Text.
		 */
		public static function flash( $type, $text ) {
			set_transient( 'alg_wc_stock_snapshot_notice_' . get_current_user_id(), array( $type, $text ), 120 );
		}

		/**
		 * Redirect to a tab with a notice.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $tab  Tab.
		 * @param string $type Type.
		 * @param string $text Text.
		 * @param array  $args More args.
		 */
		protected function back( $tab, $type = '', $text = '', $args = array() ) {
			if ( $text ) {
				self::flash( $type, $text );
			}
			wp_safe_redirect( $this->url( array_merge( array( 'tab' => $tab ), $args ) ) );
			exit;
		}

		/**
		 * Settings fields: option => default (all 2.x keys kept).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public static function switches() {
			return array(
				'alg_wc_stock_snapshot_product_update'       => 'yes',
				'alg_wc_stock_snapshot_extra_data'           => 'yes',
				'alg_wc_stock_snapshot_include_variations'   => 'yes',
				'alg_wc_stock_snapshot_count_children'       => 'no',
				'alg_wc_stock_snapshot_action_scheduler'     => 'yes',
				'alg_wc_stock_snapshot_url'                  => 'no',
				'alg_wc_stock_snapshot_delete_on_uninstall' => 'no',
			);
		}

		/**
		 * Save settings.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_settings() {
			$this->guard( 'settings' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
			foreach ( self::switches() as $key => $default ) {
				update_option( $key, ( isset( $_POST[ $key ] ) && 'yes' === $_POST[ $key ] ) ? 'yes' : 'no' );
			}
			if ( isset( $_POST['alg_wc_stock_snapshot_action_scheduler_interval'] ) ) {
				$interval = max( HOUR_IN_SECONDS, absint( $_POST['alg_wc_stock_snapshot_action_scheduler_interval'] ) );
				update_option( 'alg_wc_stock_snapshot_action_scheduler_interval', $interval );
			}
			if ( isset( $_POST['alg_wc_stock_snapshot_keep_days'] ) ) {
				update_option( 'alg_wc_stock_snapshot_keep_days', absint( $_POST['alg_wc_stock_snapshot_keep_days'] ), false );
			}
			if ( isset( $_POST['alg_wc_stock_snapshot_low_days'] ) ) {
				update_option( 'alg_wc_stock_snapshot_low_days', max( 7, min( 365, absint( $_POST['alg_wc_stock_snapshot_low_days'] ) ) ), false );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( 'yes' === get_option( 'alg_wc_stock_snapshot_url' ) && strlen( (string) get_option( 'alg_wc_stock_snapshot_url_secret', '' ) ) < 8 ) {
				update_option( 'alg_wc_stock_snapshot_url_secret', wp_generate_password( 32, false ) );
			}

			// Apply schedules now.
			$jobs = $this->get_core()->jobs;
			if ( 'yes' === get_option( 'alg_wc_stock_snapshot_action_scheduler' ) ) {
				$jobs->schedule_periodic();
			} else {
				$jobs->unschedule_periodic();
			}
			$jobs->schedule_prune();

			do_action( 'alg_wc_stock_snapshot_settings_saved' );
			do_action( 'alg_wc_stock_snapshot_after_settings_saved' );
			$this->back( isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'settings', 'ok', __( 'Settings saved.', 'stock-snapshot-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		}

		/**
		 * New key for the check link.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_new_key() {
			$this->guard( 'new_key' );
			update_option( 'alg_wc_stock_snapshot_url_secret', wp_generate_password( 32, false ) );
			$this->back( 'settings', 'ok', __( 'New link created. Update it wherever you used the old one.', 'stock-snapshot-for-woocommerce' ) );
		}

		/**
		 * Reasons for a manual adjustment.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public static function reasons() {
			return Alg_WC_Stock_Snapshot_Reports::adjust_reasons();
		}

		/**
		 * Change stock with a reason (the row gets source "adjust", the reason and the note).
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param WC_Product $product Product.
		 * @param float      $qty     Quantity (positive).
		 * @param string     $mode    add|remove|set.
		 * @param string     $reason  Reason key.
		 * @param string     $note    Note.
		 * @param int        $undo_of History row that this change undoes.
		 *
		 * @return float|WP_Error New stock.
		 */
		public function adjust( $product, $qty, $mode, $reason, $note = '', $undo_of = 0 ) {
			if ( ! $product->managing_stock() ) {
				return new WP_Error( 'not_tracked', __( 'This product does not track stock. Turn on "Track stock quantity" in its Inventory tab first.', 'stock-snapshot-for-woocommerce' ) );
			}
			$reasons = self::reasons();
			$label   = isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : $reasons['other'];
			$text    = trim( $label . ( '' !== $note ? ': ' . $note : '' ) );
			$force   = function ( $ctx ) use ( $text, $reason, $undo_of ) {
				$ctx['source']  = 'adjust';
				$ctx['note']    = $text;
				$ctx['context'] = 'reason:' . $reason . ( $undo_of ? ' undo:' . (int) $undo_of : '' );
				return $ctx;
			};
			add_filter( 'alg_wc_stock_snapshot_change_context', $force );
			$target = $product->get_stock_managed_by_id();
			if ( 'set' === $mode ) {
				$new = wc_update_product_stock( $target, $qty, 'set' );
			} else {
				$new = wc_update_product_stock( $target, $qty, ( 'add' === $mode ? 'increase' : 'decrease' ) );
			}
			remove_filter( 'alg_wc_stock_snapshot_change_context', $force );
			return ( false === $new || null === $new ) ? new WP_Error( 'failed', __( 'WooCommerce did not change the stock.', 'stock-snapshot-for-woocommerce' ) ) : (float) $new;
		}

		/**
		 * Adjust stock form.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_adjust() {
			$this->guard( 'adjust' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
			$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$qty        = isset( $_POST['qty'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['qty'] ) ) ) : 0;
			$mode       = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'add';
			$reason     = isset( $_POST['reason'] ) ? sanitize_key( $_POST['reason'] ) : 'other';
			$note       = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$product = $product_id ? wc_get_product( $product_id ) : null;
			if ( ! $product ) {
				$this->back( 'adjust', 'bad', __( 'Pick a product first.', 'stock-snapshot-for-woocommerce' ) );
			}
			if ( ! in_array( $mode, array( 'add', 'remove', 'set' ), true ) || ( $qty <= 0 && 'set' !== $mode ) || $qty < 0 ) {
				$this->back( 'adjust', 'bad', __( 'Enter a quantity above zero (or choose "Set stock to" for zero).', 'stock-snapshot-for-woocommerce' ), array( 'product_id' => $product_id ) );
			}
			$new = $this->adjust( $product, $qty, $mode, $reason, $note );
			if ( is_wp_error( $new ) ) {
				$this->back( 'adjust', 'bad', $new->get_error_message(), array( 'product_id' => $product_id ) );
			}
			$this->back(
				'adjust',
				'ok',
				sprintf(
					/* translators: 1: product name, 2: new stock. */
					__( 'Stock of %1$s is now %2$s.', 'stock-snapshot-for-woocommerce' ),
					wp_strip_all_tags( $product->get_name() ),
					wc_stock_amount( $new )
				)
			);
		}

		/**
		 * Can this row be undone? Not a starting level, not undone already, not an undo itself, not the total of a main
		 * product (the row of the variation is the one to undo).
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param array $row Row.
		 *
		 * @return bool
		 */
		public function can_undo( $row ) {
			if ( 'adjust' !== $row['source'] || null === $row['change_qty'] || preg_match( '/undone| of:\d/', $row['context'] ) || false !== strpos( $row['context'], Alg_WC_Stock_Snapshot_Log::TOTAL_MARK ) || $this->get_core()->log->undo_of( $row ) ) {
				return false;
			}
			$product = wc_get_product( (int) $row['product_id'] );
			return ( ! $product || ! $product->is_type( 'variable' ) || $product->managing_stock() );
		}

		/**
		 * Undo an adjustment (writes the reverse change; history keeps both rows).
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 */
		public function handle_undo() {
			$this->guard( 'undo' );
			$id  = isset( $_GET['row'] ) ? absint( $_GET['row'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			if ( ! $row || ! $this->can_undo( $row ) ) {
				$this->back( 'adjust', 'bad', __( 'This change cannot be undone.', 'stock-snapshot-for-woocommerce' ) );
			}
			$product = wc_get_product( (int) $row['product_id'] );
			if ( ! $product ) {
				$this->back( 'adjust', 'bad', __( 'The product no longer exists.', 'stock-snapshot-for-woocommerce' ) );
			}
			$change = (float) $row['change_qty'];
			/* translators: %d: history row number. */
			$new = $this->adjust( $product, abs( $change ), $change > 0 ? 'remove' : 'add', 'other', sprintf( __( 'undo of change #%d', 'stock-snapshot-for-woocommerce' ), $id ), $id );
			if ( is_wp_error( $new ) ) {
				$this->back( 'adjust', 'bad', $new->get_error_message() );
			}
			$this->get_core()->log->update( $id, array( 'context' => substr( $row['context'] . ' undone', 0, 191 ) ) );
			$this->back( 'adjust', 'ok', __( 'Change undone.', 'stock-snapshot-for-woocommerce' ) );
		}

		/**
		 * Run a stock check now.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_check() {
			$this->guard( 'check' );
			$started = $this->get_core()->jobs->start_check( 'manual', true );
			$this->back(
				'tools',
				$started ? 'ok' : 'warn',
				$started ?
					__( 'Stock check started. Changes it finds show in the history with the reason "Check run by hand".', 'stock-snapshot-for-woocommerce' ) :
					__( 'A stock check is already running.', 'stock-snapshot-for-woocommerce' )
			);
		}

		/**
		 * Delete all history (typed confirmation).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_delete() {
			$this->guard( 'delete' );
			$word = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
			if ( 'DELETE' !== strtoupper( trim( $word ) ) ) {
				$this->back( 'tools', 'bad', __( 'Type DELETE to confirm. Nothing was deleted.', 'stock-snapshot-for-woocommerce' ) );
			}
			$n = $this->get_core()->log->truncate();
			$this->back(
				'tools',
				'ok',
				sprintf(
					/* translators: %s: number of rows. */
					_n( '%s history row deleted.', '%s history rows deleted.', $n, 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $n )
				)
			);
		}

		/**
		 * Delete the 2.x copy of the history (post meta), once it was imported.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_delete_legacy() {
			$this->guard( 'delete_legacy' );
			if ( $this->get_core()->jobs->import_needed() ) {
				$this->back( 'tools', 'bad', __( 'The old history is still being imported. Try again when the import is done.', 'stock-snapshot-for-woocommerce' ) );
			}
			$n = 0;
			do {
				global $wpdb;
				$deleted = (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_alg_wc_stock_snapshot' LIMIT 1000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- merchant asked to remove the old copy.
				$n      += $deleted;
			} while ( 1000 === $deleted );
			if ( function_exists( 'wp_cache_flush_group' ) ) {
				wp_cache_flush_group( 'post_meta' );
			}
			$this->back(
				'tools',
				'ok',
				sprintf(
					/* translators: %s: number of products. */
					_n( 'Old copy removed from %s product.', 'Old copy removed from %s products.', $n, 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $n )
				)
			);
		}

		/**
		 * Progress of the import and the check (JSON).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function ajax_progress() {
			check_ajax_referer( 'alg_wc_stock_snapshot_progress' );
			if ( ! current_user_can( self::cap() ) ) {
				wp_send_json_error( null, 403 );
			}
			$jobs = $this->get_core()->jobs;
			// Move the import on from the screen too (sites where the background runner is slow).
			if ( $jobs->import_needed() ) {
				$jobs->import_batch();
			}
			wp_send_json_success(
				array(
					'import' => get_option( Alg_WC_Stock_Snapshot_Jobs::IMPORT_OPTION, array() ),
					'check'  => get_option( Alg_WC_Stock_Snapshot_Jobs::CHECK_OPTION, array() ),
				)
			);
		}

		/**
		 * 2.x report AJAX (polling for a background report): always "ready" now, staff only.
		 *
		 * @version 3.0.0
		 * @since   2.1.1
		 */
		public function report_ajax() {
			if ( ! current_user_can( self::cap() ) ) {
				wp_die( '0', '', 403 );
			}
			echo '1';
			die();
		}

		/*
		 * CSV.
		 */

		/**
		 * Value safe for spreadsheets (no formulas).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param mixed $v Value.
		 *
		 * @return string
		 */
		public static function csv_safe( $v ) {
			$v = (string) $v;
			if ( '' !== $v && in_array( $v[0], array( '=', '+', '@', "\t", "\r" ), true ) ) {
				return "'" . $v;
			}
			if ( '' !== $v && '-' === $v[0] && ! is_numeric( $v ) ) {
				return "'" . $v;
			}
			return $v;
		}

		/**
		 * Prepare CSV value (2.x public method, now formula safe).
		 *
		 * @version 3.0.0
		 * @since   2.3.1
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public static function prepare_csv_value( $value ) {
			return '"' . str_replace( '"', '""', self::csv_safe( $value ) ) . '"';
		}

		/**
		 * Start a CSV download.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $name File name.
		 *
		 * @return resource
		 */
		protected function csv_start( $name ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $name ) );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark for spreadsheets.
			return $out;
		}

		/**
		 * Write a CSV line.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param resource $out  Handle.
		 * @param array    $cols Columns.
		 */
		protected function csv_line( $out, $cols ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $cols ), ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- streaming a download.
		}

		/**
		 * CSV header of history exports.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		protected function history_head() {
			return array(
				__( 'Date', 'stock-snapshot-for-woocommerce' ),
				__( 'Product', 'stock-snapshot-for-woocommerce' ),
				__( 'SKU', 'stock-snapshot-for-woocommerce' ),
				__( 'Product ID', 'stock-snapshot-for-woocommerce' ),
				__( 'Parent ID', 'stock-snapshot-for-woocommerce' ),
				__( 'Change', 'stock-snapshot-for-woocommerce' ),
				__( 'Stock before', 'stock-snapshot-for-woocommerce' ),
				__( 'Stock after', 'stock-snapshot-for-woocommerce' ),
				__( 'Reason', 'stock-snapshot-for-woocommerce' ),
				__( 'Order', 'stock-snapshot-for-woocommerce' ),
				__( 'By', 'stock-snapshot-for-woocommerce' ),
				__( 'Note', 'stock-snapshot-for-woocommerce' ),
			);
		}

		/**
		 * CSV line of a history row.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param array $r Row.
		 *
		 * @return array
		 */
		protected function history_cols( $r ) {
			$info = Alg_WC_Stock_Snapshot_Reports::product_info( (int) $r['product_id'] );
			return array(
				get_date_from_gmt( $r['created_gmt'], 'Y-m-d H:i:s' ),
				Alg_WC_Stock_Snapshot_Reports::report_name( (int) $r['product_id'] ),
				$info['sku'],
				$r['product_id'],
				$r['parent_id'] ? $r['parent_id'] : '',
				null === $r['change_qty'] ? '' : wc_stock_amount( $r['change_qty'] ),
				null === $r['stock_before'] ? '' : wc_stock_amount( $r['stock_before'] ),
				null === $r['stock_after'] ? '' : wc_stock_amount( $r['stock_after'] ),
				Alg_WC_Stock_Snapshot_Reports::source_label( $r['source'] ),
				$r['order_id'] ? $r['order_id'] : '',
				$this->user_name( (int) $r['user_id'], $r['source'], $r['context'] ),
				$r['note'],
			);
		}

		/**
		 * Export the filtered history.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_export() {
			$this->guard( 'export' );
			$q   = $this->screens->history_query();
			$out = $this->csv_start( 'stock-history-' . wp_date( 'Y-m-d' ) . '.csv' );
			$this->csv_line( $out, $this->history_head() );
			$this->get_core()->log->each(
				$q,
				function ( $r ) use ( $out ) {
					$this->csv_line( $out, $this->history_cols( $r ) );
				}
			);
			exit;
		}

		/**
		 * Export stock on dates.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_export_dates() {
			$this->guard( 'export_dates' );
			$data = $this->screens->dates_data( 0 );
			$out  = $this->csv_start( 'stock-on-dates-' . wp_date( 'Y-m-d' ) . '.csv' );
			$head = array( __( 'Product', 'stock-snapshot-for-woocommerce' ), __( 'SKU', 'stock-snapshot-for-woocommerce' ), __( 'Product ID', 'stock-snapshot-for-woocommerce' ) );
			foreach ( $data['dates'] as $d ) {
				$head[] = $d;
			}
			$this->csv_line( $out, $head );
			foreach ( $data['rows'] as $row ) {
				$info = Alg_WC_Stock_Snapshot_Reports::product_info( $row['product_id'] );
				$cols = array( $info['name'], $info['sku'], $row['product_id'] );
				foreach ( $row['stock'] as $v ) {
					$cols[] = ( null === $v || false === $v ) ? '' : wc_stock_amount( $v );
				}
				$this->csv_line( $out, $cols );
			}
			exit;
		}

		/**
		 * Export the low stock lists.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function handle_export_low() {
			$this->guard( 'export_low' );
			$reports = $this->get_core()->reports;
			$days    = (int) get_option( 'alg_wc_stock_snapshot_low_days', 30 );
			$out     = $this->csv_start( 'low-stock-' . wp_date( 'Y-m-d' ) . '.csv' );
			$this->csv_line( $out, array( __( 'List', 'stock-snapshot-for-woocommerce' ), __( 'Product', 'stock-snapshot-for-woocommerce' ), __( 'SKU', 'stock-snapshot-for-woocommerce' ), __( 'Product ID', 'stock-snapshot-for-woocommerce' ), __( 'Stock', 'stock-snapshot-for-woocommerce' ), __( 'Out of stock since', 'stock-snapshot-for-woocommerce' ), __( 'Low stock at', 'stock-snapshot-for-woocommerce' ), __( 'Sold per day', 'stock-snapshot-for-woocommerce' ), __( 'Days left', 'stock-snapshot-for-woocommerce' ) ) );
			foreach ( $reports->out_of_stock() as $r ) {
				$i = Alg_WC_Stock_Snapshot_Reports::product_info( $r['product_id'] );
				$this->csv_line( $out, array( __( 'Out of stock', 'stock-snapshot-for-woocommerce' ), $i['name'], $i['sku'], $r['product_id'], wc_stock_amount( $r['stock'] ), $r['since_gmt'] ? get_date_from_gmt( $r['since_gmt'], 'Y-m-d H:i' ) : '', '', '', '' ) );
			}
			foreach ( $reports->low_stock() as $r ) {
				$i = Alg_WC_Stock_Snapshot_Reports::product_info( $r['product_id'] );
				$this->csv_line( $out, array( __( 'Low stock', 'stock-snapshot-for-woocommerce' ), $i['name'], $i['sku'], $r['product_id'], wc_stock_amount( $r['stock'] ), '', wc_stock_amount( $r['threshold'] ), '', '' ) );
			}
			foreach ( $reports->running_out( $days ) as $r ) {
				$i = Alg_WC_Stock_Snapshot_Reports::product_info( $r['product_id'] );
				$this->csv_line( $out, array( __( 'Running out', 'stock-snapshot-for-woocommerce' ), $i['name'], $i['sku'], $r['product_id'], wc_stock_amount( $r['stock'] ), '', '', round( $r['per_day'], 2 ), round( $r['days_left'], 1 ) ) );
			}
			exit;
		}

		/**
		 * 2.x per-product CSV link (`alg_wc_stock_snapshot_export_csv=<id>` with its nonce): the product's history.
		 *
		 * @version 3.0.0
		 * @since   1.5.0
		 */
		public function export_csv() {
			if ( empty( $_GET['alg_wc_stock_snapshot_export_csv'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
				return;
			}
			$product_id = absint( $_GET['alg_wc_stock_snapshot_export_csv'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
			if ( ! current_user_can( self::cap() ) ) {
				wp_die( esc_html__( 'You cannot use this screen.', 'stock-snapshot-for-woocommerce' ), 403 );
			}
			if ( ! isset( $_GET['_alg_wc_stock_snapshot_export_csv_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_alg_wc_stock_snapshot_export_csv_nonce'] ) ), "alg_wc_stock_snapshot_export_csv_{$product_id}" ) ) {
				wp_die( esc_html__( 'This link has expired. Reload the product page and try again.', 'stock-snapshot-for-woocommerce' ), 403 );
			}
			$out = $this->csv_start( "stock-snapshot-product-{$product_id}.csv" );
			$this->csv_line( $out, $this->history_head() );
			$this->get_core()->log->each(
				array(
					'product_id'       => $product_id,
					'include_children' => true,
				),
				function ( $r ) use ( $out ) {
					$this->csv_line( $out, $this->history_cols( $r ) );
				}
			);
			exit;
		}

		/*
		 * Display helpers.
		 */

		/**
		 * Who made a change.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int    $user_id User.
		 * @param string $source  Source.
		 * @param string $context Context of the row.
		 *
		 * @return string
		 */
		public function user_name( $user_id, $source = '', $context = '' ) {
			if ( ! $user_id ) {
				if ( in_array( $source, array( 'order', 'order_cancel', 'refund' ), true ) ) {
					return __( 'Customer or checkout', 'stock-snapshot-for-woocommerce' );
				}
				if ( 0 === strpos( $source, 'check' ) ) {
					return __( 'Automatic', 'stock-snapshot-for-woocommerce' );
				}
				if ( '' === $source ) {
					return __( 'Guest', 'stock-snapshot-for-woocommerce' );
				}
				$context = trim( str_replace( Alg_WC_Stock_Snapshot_Log::TOTAL_MARK, '', $context ) );
				if ( in_array( $context, array( 'cron', 'ajax:as_async_request_queue_runner' ), true ) ) {
					return __( 'Automatic', 'stock-snapshot-for-woocommerce' );
				}
				// A guest only when the request is known: a page, AJAX or API request without a login, or a 2.x row with details.
				$is_guest = ( 0 === strpos( $context, 'v2:' ) ) ?
					'' !== trim( preg_replace( '/^v2:(#\d+)?/', '', $context ) ) :
					( in_array( $source, array( 'other', 'rest' ), true ) && '' !== $context && 'cli' !== $context );
				return $is_guest ? __( 'Guest', 'stock-snapshot-for-woocommerce' ) : __( 'Not recorded', 'stock-snapshot-for-woocommerce' );
			}
			$user = get_user_by( 'ID', $user_id );
			/* translators: %d: user ID. */
			return $user ? $user->display_name : sprintf( __( 'User #%d', 'stock-snapshot-for-woocommerce' ), $user_id );
		}

		/**
		 * 2.x method kept for add-ons.
		 *
		 * @version 3.0.0
		 * @since   2.0.0
		 *
		 * @param int $user_id User ID.
		 *
		 * @return string
		 */
		public function get_user_desc( $user_id ) {
			return ( false === $user_id ) ? '' : $this->user_name( (int) $user_id );
		}

		/**
		 * Signed change HTML.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param mixed $change Change (null: starting level).
		 *
		 * @return string
		 */
		public static function change_html( $change ) {
			if ( null === $change ) {
				return '<span class="wpf-shr-mute">' . esc_html__( 'start', 'stock-snapshot-for-woocommerce' ) . '</span>';
			}
			$v = wc_stock_amount( $change );
			if ( $v > 0 ) {
				return '<span class="plus">+' . esc_html( $v ) . '</span>';
			}
			if ( $v < 0 ) {
				return '<span class="minus">&minus;' . esc_html( abs( $v ) ) . '</span>';
			}
			return '0';
		}

		/**
		 * Stock amount text (empty: not tracked).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param mixed $v Value.
		 *
		 * @return string
		 */
		public static function amount( $v ) {
			return ( null === $v || '' === $v ) ? __( 'not tracked', 'stock-snapshot-for-woocommerce' ) : (string) wc_stock_amount( $v );
		}

		/**
		 * Local date and time text.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $gmt GMT date.
		 *
		 * @return string
		 */
		public static function when( $gmt ) {
			return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $gmt . ' UTC' ) );
		}

		/**
		 * Reason cell: label, order link, note.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $r Row.
		 *
		 * @return string HTML.
		 */
		public static function reason_html( $r ) {
			$html = esc_html( Alg_WC_Stock_Snapshot_Reports::source_label( $r['source'] ) );
			if ( ! empty( $r['order_id'] ) ) {
				$order = wc_get_order( (int) $r['order_id'] );
				$url   = $order ? $order->get_edit_order_url() : '';
				/* translators: %s: order number. */
				$label = sprintf( _x( '#%s', 'order number', 'stock-snapshot-for-woocommerce' ), $order ? $order->get_order_number() : (int) $r['order_id'] );
				$html .= ' ' . ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) );
			}
			if ( '' !== $r['note'] ) {
				$html .= '<span class="wpf-shr-note">' . esc_html( $r['note'] ) . '</span>';
			}
			return $html;
		}

		/**
		 * Bar chart of daily units in and out (inline SVG).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $daily Y-m-d => in, out.
		 *
		 * @return string
		 */
		public static function bars_svg( $daily ) {
			$w   = 720;
			$h   = 160;
			$n   = max( 1, count( $daily ) );
			$max = 1;
			foreach ( $daily as $d ) {
				$max = max( $max, $d['in'], $d['out'] );
			}
			$bw   = $w / $n;
			$mid  = $h / 2;
			$svg  = '<svg class="wpf-shr-chart wpf-shr-line" viewBox="0 0 ' . $w . ' ' . ( $h + 18 ) . '" role="img" aria-label="' . esc_attr__( 'Units added and removed per day', 'stock-snapshot-for-woocommerce' ) . '">';
			$svg .= '<line class="zero" x1="0" x2="' . $w . '" y1="' . $mid . '" y2="' . $mid . '"/>';
			$i    = 0;
			foreach ( $daily as $day => $d ) {
				$x  = $i * $bw + $bw * 0.15;
				$bwi = max( 1, $bw * 0.7 );
				$hi = ( $d['in'] / $max ) * ( $mid - 4 );
				$ho = ( $d['out'] / $max ) * ( $mid - 4 );
				/* translators: 1: date, 2: units in, 3: units out. */
				$title = sprintf( __( '%1$s: +%2$s, -%3$s', 'stock-snapshot-for-woocommerce' ), $day, wc_stock_amount( $d['in'] ), wc_stock_amount( $d['out'] ) );
				$svg  .= '<g><title>' . esc_html( $title ) . '</title>';
				if ( $hi > 0 ) {
					$svg .= '<rect class="in" x="' . round( $x, 1 ) . '" y="' . round( $mid - $hi, 1 ) . '" width="' . round( $bwi, 1 ) . '" height="' . round( $hi, 1 ) . '" rx="2"/>';
				}
				if ( $ho > 0 ) {
					$svg .= '<rect class="out" x="' . round( $x, 1 ) . '" y="' . $mid . '" width="' . round( $bwi, 1 ) . '" height="' . round( $ho, 1 ) . '" rx="2"/>';
				}
				$svg .= '</g>';
				++$i;
			}
			$days = array_keys( $daily );
			if ( $days ) {
				$svg .= '<text x="0" y="' . ( $h + 14 ) . '">' . esc_html( wp_date( 'M j', strtotime( $days[0] ) ) ) . '</text>';
				$svg .= '<text x="' . $w . '" y="' . ( $h + 14 ) . '" text-anchor="end">' . esc_html( wp_date( 'M j', strtotime( end( $days ) ) ) ) . '</text>';
			}
			return $svg . '</svg>';
		}

		/**
		 * Step line of a product's stock (inline SVG).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $points Ordered list of array( unix time, stock ).
		 * @param int   $from   Start (unix).
		 * @param int   $to     End (unix).
		 *
		 * @return string
		 */
		public static function line_svg( $points, $from, $to ) {
			$w = 720;
			$h = 120;
			if ( ! $points ) {
				return '';
			}
			$max = 1;
			$min = 0;
			foreach ( $points as $p ) {
				$max = max( $max, $p[1] );
				$min = min( $min, $p[1] );
			}
			$span = max( 1, $to - $from );
			$y    = function ( $v ) use ( $max, $min, $h ) {
				return round( 24 + ( $h - 30 ) * ( 1 - ( $v - $min ) / max( 1, $max - $min ) ), 1 );
			};
			$d    = '';
			$prev = null;
			foreach ( $points as $p ) {
				$x = round( max( 0, $p[0] - $from ) / $span * $w, 1 );
				if ( null === $prev ) {
					$d .= 'M' . $x . ' ' . $y( $p[1] );
				} else {
					$d .= ' H' . $x . ' V' . $y( $p[1] );
				}
				$prev = $p;
			}
			$d   .= ' H' . $w;
			$svg  = '<svg class="wpf-shr-chart wpf-shr-line" viewBox="0 0 ' . $w . ' ' . ( $h + 18 ) . '" role="img" aria-label="' . esc_attr__( 'Stock level over time', 'stock-snapshot-for-woocommerce' ) . '">';
			if ( $min < 0 ) {
				$svg .= '<line class="zero" x1="0" x2="' . $w . '" y1="' . $y( 0 ) . '" y2="' . $y( 0 ) . '"/>';
			}
			$svg .= '<path class="line" d="' . esc_attr( $d ) . '"/>';
			$svg .= '<text x="0" y="' . ( $h + 14 ) . '">' . esc_html( wp_date( 'M j', $from ) ) . '</text>';
			$svg .= '<text x="' . $w . '" y="' . ( $h + 14 ) . '" text-anchor="end">' . esc_html( wp_date( 'M j', $to ) ) . '</text>';
			/* translators: %s: highest stock in the chart. */
			$svg .= '<text x="4" y="14">' . esc_html( sprintf( __( 'max %s', 'stock-snapshot-for-woocommerce' ), number_format_i18n( $max ) ) ) . '</text>';
			return $svg . '</svg>';
		}

		/**
		 * Points for a product's line chart over the last N days.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $product_id Product.
		 * @param int $days       Days.
		 *
		 * @return array points, from, to
		 */
		public function product_points( $product_id, $days = 90 ) {
			$log   = $this->get_core()->log;
			$from  = time() - $days * DAY_IN_SECONDS;
			$start = $log->stock_at( gmdate( 'Y-m-d H:i:s', $from ), array( $product_id ) );
			$pts   = array();
			if ( isset( $start[ $product_id ] ) && null !== $start[ $product_id ] ) {
				$pts[] = array( $from, $start[ $product_id ] );
			}
			$rows = $log->query(
				array(
					'product_id' => $product_id,
					'from'       => gmdate( 'Y-m-d H:i:s', $from ),
					'per_page'   => 2000,
					'order'      => 'ASC',
				),
				false
			)['rows'];
			foreach ( $rows as $r ) {
				if ( null !== $r['stock_after'] ) {
					$pts[] = array( strtotime( $r['created_gmt'] . ' UTC' ), (float) $r['stock_after'] );
				}
			}
			return array(
				'points' => $pts,
				'from'   => $from,
				'to'     => time(),
			);
		}

		/*
		 * Product box.
		 */

		/**
		 * Add the product box (ids kept from 2.x, so saved box positions stay).
		 *
		 * @version 3.0.0
		 * @since   1.0.0
		 */
		public function add_stock_snapshot_meta_box() {
			if ( ! current_user_can( self::cap() ) ) {
				return;
			}
			add_meta_box(
				$this->get_core()->do_extra_data() ? 'alg-wc-stock-snapshot-extra-data' : 'alg-wc-stock-snapshot',
				__( 'Stock history', 'stock-snapshot-for-woocommerce' ),
				array( $this, 'create_stock_snapshot_meta_box' ),
				'product',
				'advanced',
				'low'
			);
		}

		/**
		 * Product box: chart of 90 days, the last 10 changes (variations included), links.
		 *
		 * @version 3.0.2
		 * @since   1.0.0
		 */
		public function create_stock_snapshot_meta_box() {
			$product_id = (int) get_the_ID();
			$product    = wc_get_product( $product_id );
			$log        = $this->get_core()->log;
			$rows       = $log->query(
				array(
					'product_id'       => $product_id,
					'include_children' => true,
					'per_page'         => 10,
				)
			);
			echo '<div class="wpf-shr wpf-shr-box">';
			if ( ! $rows['rows'] ) {
				echo '<p class="wpf-shr-empty">' . esc_html__( 'No stock changes recorded yet. Changes appear here from the next sale, refund or edit.', 'stock-snapshot-for-woocommerce' ) . '</p></div>';
				return;
			}
			if ( $product && ! $product->is_type( 'variable' ) ) {
				$pts = $this->product_points( $product_id );
				if ( count( $pts['points'] ) > 1 ) {
					echo '<div class="wpf-shr-box-chart">' . self::bars_kses( self::line_svg( $pts['points'], $pts['from'], $pts['to'] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from numbers and escaped text, filtered by bars_kses().
				}
			}
			echo '<div class="wpf-shr-table-wrap"><table class="wpf-shr-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Date', 'stock-snapshot-for-woocommerce' ) . '</th>';
			if ( $product && $product->is_type( 'variable' ) ) {
				echo '<th>' . esc_html__( 'Variation', 'stock-snapshot-for-woocommerce' ) . '</th>';
			}
			echo '<th class="num">' . esc_html__( 'Change', 'stock-snapshot-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Stock', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'Reason', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'By', 'stock-snapshot-for-woocommerce' ) . '</th></tr></thead><tbody>';
			foreach ( $rows['rows'] as $r ) {
				echo '<tr><td>' . esc_html( self::when( $r['created_gmt'] ) ) . '</td>';
				if ( $product && $product->is_type( 'variable' ) ) {
					$v = ( (int) $r['product_id'] === $product_id ) ? __( 'All variations', 'stock-snapshot-for-woocommerce' ) : Alg_WC_Stock_Snapshot_Reports::product_info( (int) $r['product_id'] )['name'];
					echo '<td>' . esc_html( $v ) . '</td>';
				}
				echo '<td class="num">' . wp_kses_post( self::change_html( null === $r['change_qty'] ? null : $r['change_qty'] ) ) . '</td>';
				echo '<td class="num">' . esc_html( self::amount( $r['stock_after'] ) ) . '</td>';
				echo '<td>' . wp_kses_post( self::reason_html( $r ) ) . '</td>';
				echo '<td>' . esc_html( $this->user_name( (int) $r['user_id'], $r['source'], $r['context'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div><div class="wpf-shr-box-foot">';
			echo '<a href="' . esc_url( $this->url( array( 'tab' => 'history', 'product' => $product_id ) ) ) . '">';
			echo esc_html(
				sprintf(
					/* translators: %s: number of changes. */
					_n( 'See all %s change', 'See all %s changes', $rows['total'], 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $rows['total'] )
				)
			) . '</a>';
			echo '<a href="' . esc_url( $this->url( array( 'tab' => 'adjust', 'product_id' => $product_id ) ) ) . '">' . esc_html__( 'Adjust stock with a reason', 'stock-snapshot-for-woocommerce' ) . '</a>';
			$csv = wp_nonce_url( add_query_arg( 'alg_wc_stock_snapshot_export_csv', $product_id, admin_url( 'post.php?post=' . $product_id . '&action=edit' ) ), "alg_wc_stock_snapshot_export_csv_{$product_id}", '_alg_wc_stock_snapshot_export_csv_nonce' );
			echo '<a href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV', 'stock-snapshot-for-woocommerce' ) . '</a>';
			echo '</div></div>';
		}

		/**
		 * Allowed SVG markup for charts.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $svg SVG.
		 *
		 * @return string
		 */
		public static function bars_kses( $svg ) {
			$a = array(
				'class'       => true,
				'x'           => true,
				'y'           => true,
				'width'       => true,
				'height'      => true,
				'rx'          => true,
				'x1'          => true,
				'x2'          => true,
				'y1'          => true,
				'y2'          => true,
				'd'           => true,
				'text-anchor' => true,
			);
			return wp_kses(
				$svg,
				array(
					'svg'   => array(
						'class'      => true,
						'viewbox'    => true,
						'role'       => true,
						'aria-label' => true,
					),
					'g'     => array(),
					'title' => array(),
					'rect'  => $a,
					'line'  => $a,
					'path'  => $a,
					'text'  => $a,
				)
			);
		}
	}

endif;

return new Alg_WC_Stock_Snapshot_Admin();
