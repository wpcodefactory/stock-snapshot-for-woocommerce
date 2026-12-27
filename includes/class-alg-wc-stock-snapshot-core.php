<?php
/**
 * Stock Snapshot for WooCommerce - Core Class
 *
 * @version 3.0.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Core' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Core class.
	 *
	 * @version 3.0.0
	 * @since   1.0.0
	 */
	class Alg_WC_Stock_Snapshot_Core {

		/**
		 * Log (history table).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Log
		 */
		public $log;

		/**
		 * Recorder.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Recorder
		 */
		public $recorder;

		/**
		 * Reports.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Reports
		 */
		public $reports;

		/**
		 * Background jobs (import, stock check, prune). Replaces the 2.x action scheduler class.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Jobs
		 */
		public $jobs;

		/**
		 * 2.x name of the jobs object (code that read `->action_scheduler->action` keeps working).
		 *
		 * @version 1.5.0
		 * @since   1.5.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Jobs
		 */
		public $action_scheduler;

		/**
		 * Admin.
		 *
		 * @version 3.0.0
		 * @since   2.0.0
		 *
		 * @var Alg_WC_Stock_Snapshot_Admin|null
		 */
		public $admin;

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   1.0.0
		 */
		public function __construct() {
			$dir = plugin_dir_path( __FILE__ );
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-log.php';
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-recorder.php';
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-jobs.php';
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-reports.php';
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-privacy.php';
			require_once $dir . 'v3/class-alg-wc-stock-snapshot-ai.php';

			Alg_WC_Stock_Snapshot_Log::maybe_install();

			$this->log                      = new Alg_WC_Stock_Snapshot_Log();
			$this->recorder                 = new Alg_WC_Stock_Snapshot_Recorder( $this->log );
			$this->jobs                     = new Alg_WC_Stock_Snapshot_Jobs( $this->log );
			$this->reports                  = new Alg_WC_Stock_Snapshot_Reports( $this->log );
			$this->action_scheduler         = $this->jobs;
			new Alg_WC_Stock_Snapshot_Privacy();
			Alg_WC_Stock_Snapshot_AI::init();

			// Import 2.x history once (first batch on the next admin page, the rest in the background).
			if ( is_admin() && $this->jobs->import_needed() ) {
				add_action( 'admin_init', array( $this, 'start_import' ) );
			}

			// Rows saved before 3.0.2: one pass, after the import.
			if ( is_admin() && $this->jobs->repair_needed() ) {
				add_action( 'admin_init', array( $this, 'start_repair' ), 20 );
			}

			// Admin.
			if ( is_admin() ) {
				$this->admin = require_once $dir . 'class-alg-wc-stock-snapshot-admin.php';
			}

			// Shortcodes.
			require_once $dir . 'class-alg-wc-stock-snapshot-shortcodes.php';

			// Core loaded.
			do_action( 'alg_wc_stock_snapshot_core_loaded' );
		}

		/**
		 * Start the 2.x history import.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function start_import() {
			if ( current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
				$this->jobs->start_import( true );
			}
		}

		/**
		 * Start the pass over rows saved before 3.0.2.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 */
		public function start_repair() {
			if ( current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
				$this->jobs->start_repair();
			}
		}

		/**
		 * Local date.
		 *
		 * @version 2.1.0
		 * @since   2.0.1
		 *
		 * @param string    $format           Date format. Default 'Y-m-d H:i:s'.
		 * @param int|false $server_timestamp Server timestamp. Default false.
		 *
		 * @return string Local date.
		 */
		public function local_date( $format = 'Y-m-d H:i:s', $server_timestamp = false ) {
			return get_date_from_gmt(
				gmdate(
					'Y-m-d H:i:s',
					(
						false === $server_timestamp ?
						time() :
						$server_timestamp
					)
				),
				$format
			);
		}

		/**
		 * Local time.
		 *
		 * @version 2.1.0
		 * @since   2.1.0
		 *
		 * @param int|false $server_timestamp Server timestamp. Default false.
		 *
		 * @return int Local time.
		 */
		public function local_time( $server_timestamp = false ) {
			return strtotime( $this->local_date( 'Y-m-d H:i:s', $server_timestamp ) );
		}

		/**
		 * GMT date.
		 *
		 * @version 2.1.0
		 * @since   2.1.0
		 *
		 * @param int $local_timestamp Local timestamp.
		 *
		 * @return string GMT date.
		 */
		public function gmt_date( $local_timestamp ) {
			return get_gmt_from_date( date( 'Y-m-d H:i:s', $local_timestamp ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- local timestamp built with strtotime() on a local date.
		}

		/**
		 * GMT time.
		 *
		 * @version 2.1.0
		 * @since   2.1.0
		 *
		 * @param int $local_timestamp Local timestamp.
		 *
		 * @return int GMT time.
		 */
		public function gmt_time( $local_timestamp ) {
			return strtotime( $this->gmt_date( $local_timestamp ) );
		}

		/**
		 * Do variations.
		 *
		 * @version 1.3.0
		 * @since   1.3.0
		 */
		public function do_variations() {
			return Alg_WC_Stock_Snapshot_Recorder::do_variations();
		}

		/**
		 * Do count children.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function do_count_children() {
			return Alg_WC_Stock_Snapshot_Recorder::do_parent_total();
		}

		/**
		 * Do extra data.
		 *
		 * @version 2.1.0
		 * @since   2.0.0
		 */
		public function do_extra_data() {
			return Alg_WC_Stock_Snapshot_Recorder::do_details();
		}

		/**
		 * Delete the 2.x caches (they were autoloaded, see AUDIT C1). Kept as a public method for 2.x callers.
		 *
		 * @version 3.0.0
		 * @since   1.2.0
		 */
		public function delete_transients() {
			delete_transient( 'alg_wc_stock_snapshot_restocked' );
			delete_transient( 'alg_wc_stock_snapshot_history' );
			delete_transient( 'alg_wc_stock_snapshot_report_data' );
			delete_transient( 'alg_wc_stock_snapshot_report' );
		}

		/**
		 * Take a stock snapshot of one product (2.x method): records its stock when it changed.
		 *
		 * @version 3.0.2
		 * @since   1.0.0
		 *
		 * @param int  $product_id        Product ID.
		 * @param bool $do_count_children Whether to count children.
		 * @param int  $index             Index.
		 */
		public function take_product_stock_snapshot( $product_id, $do_count_children = false, $index = 0 ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				return;
			}
			$stock = ( $do_count_children && $product->is_type( 'variable' ) ) ?
				Alg_WC_Stock_Snapshot_Recorder::total_stock( $product ) :
				( $product->get_manage_stock() ? $product->get_stock_quantity() : null );
			if ( $product->is_type( 'variable' ) ) {
				$own = $product->get_manage_stock() ? $product->get_stock_quantity() : null;
				$this->log->switch_level( $product_id, $stock, $do_count_children ? $own : Alg_WC_Stock_Snapshot_Recorder::total_stock( $product ) );
			}
			$prev  = $this->log->last_stock( $product_id );
			$this->log->record(
				$product_id,
				$stock,
				array(
					'source'   => 'check_manual',
					'is_total' => ( $do_count_children && $product->is_type( 'variable' ) && $this->do_variations() && ! $product->get_manage_stock() ),
				)
			);
			do_action( 'alg_wc_stock_snapshot_take_snapshot_product', $product_id, $product, $stock, $index, ( false === $prev ? '-' : $prev ) );
		}

		/**
		 * Take stock snapshot (2.x method): starts a stock check. Returns the number of items checked when it ran here.
		 *
		 * @version 3.0.0
		 * @since   1.0.0
		 *
		 * @param bool $do_die Whether to die after starting.
		 *
		 * @return int
		 */
		public function take_stock_snapshot( $do_die = true ) {
			$this->jobs->start_check( 'manual' );
			$state = get_option( Alg_WC_Stock_Snapshot_Jobs::CHECK_OPTION, array() );
			if ( $do_die ) {
				die();
			}
			return isset( $state['items'] ) ? (int) $state['items'] : 0;
		}
	}

endif;

return new Alg_WC_Stock_Snapshot_Core();
