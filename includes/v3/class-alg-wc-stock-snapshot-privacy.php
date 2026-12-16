<?php
/**
 * Stock History & Reports for WooCommerce - Privacy (personal data export and erase)
 *
 * The history keeps the user ID of whoever changed stock (staff, or a logged-in customer). Export lists those rows;
 * erase keeps the stock rows but removes the user ID.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Privacy' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Privacy class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Privacy {

		/**
		 * Rows per page.
		 */
		const PAGE = 200;

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function __construct() {
			add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
			add_action( 'admin_init', array( $this, 'policy' ) );
		}

		/**
		 * Register the exporter.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $list Exporters.
		 *
		 * @return array
		 */
		public function exporters( $list ) {
			$list['alg-wc-stock-history'] = array(
				'exporter_friendly_name' => __( 'Stock history changes', 'stock-snapshot-for-woocommerce' ),
				'callback'               => array( $this, 'export' ),
			);
			return $list;
		}

		/**
		 * Register the eraser.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $list Erasers.
		 *
		 * @return array
		 */
		public function erasers( $list ) {
			$list['alg-wc-stock-history'] = array(
				'eraser_friendly_name' => __( 'Stock history changes', 'stock-snapshot-for-woocommerce' ),
				'callback'             => array( $this, 'erase' ),
			);
			return $list;
		}

		/**
		 * User ID of an email address.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $email Email.
		 *
		 * @return int
		 */
		protected function user_id( $email ) {
			$user = get_user_by( 'email', $email );
			return ( $user && Alg_WC_Stock_Snapshot_Log::exists() ) ? (int) $user->ID : 0;
		}

		/**
		 * Export.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $email Email.
		 * @param int    $page  Page.
		 *
		 * @return array
		 */
		public function export( $email, $page = 1 ) {
			$uid = $this->user_id( $email );
			if ( ! $uid ) {
				return array(
					'data' => array(),
					'done' => true,
				);
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$off   = ( max( 1, (int) $page ) - 1 ) * self::PAGE;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d, %d", $uid, $off, self::PAGE ), ARRAY_A );
			$data = array();
			foreach ( (array) $rows as $r ) {
				$data[] = array(
					'group_id'    => 'alg-wc-stock-history',
					'group_label' => __( 'Stock history changes', 'stock-snapshot-for-woocommerce' ),
					'item_id'     => 'alg-wc-stock-history-' . $r['id'],
					'data'        => array(
						array(
							'name'  => __( 'Date', 'stock-snapshot-for-woocommerce' ),
							'value' => $r['created_gmt'] . ' UTC',
						),
						array(
							'name'  => __( 'Product', 'stock-snapshot-for-woocommerce' ),
							'value' => Alg_WC_Stock_Snapshot_Reports::product_info( (int) $r['product_id'] )['name'],
						),
						array(
							'name'  => __( 'Change', 'stock-snapshot-for-woocommerce' ),
							'value' => null === $r['change_qty'] ? '' : wc_stock_amount( $r['change_qty'] ),
						),
						array(
							'name'  => __( 'Reason', 'stock-snapshot-for-woocommerce' ),
							'value' => Alg_WC_Stock_Snapshot_Reports::source_label( $r['source'] ),
						),
					),
				);
			}
			return array(
				'data' => $data,
				'done' => count( (array) $rows ) < self::PAGE,
			);
		}

		/**
		 * Erase: keep the stock rows, remove the user.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $email Email.
		 * @param int    $page  Page.
		 *
		 * @return array
		 */
		public function erase( $email, $page = 1 ) {
			$uid = $this->user_id( $email );
			$n   = 0;
			if ( $uid ) {
				global $wpdb;
				$n = (int) $wpdb->update( Alg_WC_Stock_Snapshot_Log::table(), array( 'user_id' => 0 ), array( 'user_id' => $uid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			}
			return array(
				'items_removed'  => $n > 0,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		/**
		 * Privacy policy text suggestion.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function policy() {
			if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
				wp_add_privacy_policy_content(
					__( 'Stock History & Reports for WooCommerce', 'stock-snapshot-for-woocommerce' ),
					'<p>' . esc_html__( 'When stock changes, we keep a record with the date, the product, the amount, the reason, the order number when there is one, and the user account that made the change if someone was logged in. These records stay on this site and are used for stock reports.', 'stock-snapshot-for-woocommerce' ) . '</p>'
				);
			}
		}
	}

endif;
