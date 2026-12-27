<?php
/**
 * Stock History - Screens.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Screens' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Screens class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Screens {

		/**
		 * Admin.
		 *
		 * @var Alg_WC_Stock_Snapshot_Admin
		 */
		public $admin;

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param Alg_WC_Stock_Snapshot_Admin $admin Admin.
		 */
		public function __construct( $admin ) {
			$this->admin = $admin;
		}

		/**
		 * Core.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return Alg_WC_Stock_Snapshot_Core
		 */
		protected function core() {
			return alg_wc_stock_snapshot()->core;
		}

		/**
		 * Read a GET parameter (screens only read, never save from GET).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $key     Key.
		 * @param string $default Default.
		 *
		 * @return string
		 */
		public static function get( $key, $default = '' ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen filters.
		}

		/**
		 * Tabs (Pro adds its own through the filter).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public function tabs() {
			return apply_filters(
				'alg_wc_stock_snapshot_tabs',
				array(
					'overview' => __( 'Overview', 'stock-snapshot-for-woocommerce' ),
					'history'  => __( 'History', 'stock-snapshot-for-woocommerce' ),
					'dates'    => __( 'Stock on dates', 'stock-snapshot-for-woocommerce' ),
					'low'      => __( 'Low stock', 'stock-snapshot-for-woocommerce' ),
					'adjust'   => __( 'Adjust stock', 'stock-snapshot-for-woocommerce' ),
					'settings' => __( 'Settings', 'stock-snapshot-for-woocommerce' ),
					'tools'    => __( 'Tools', 'stock-snapshot-for-woocommerce' ),
				)
			);
		}

		/**
		 * Current tab.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return string
		 */
		public function tab() {
			$tab = sanitize_key( self::get( 'tab', 'overview' ) );
			return isset( $this->tabs()[ $tab ] ) ? $tab : 'overview';
		}

		/**
		 * Render.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function render() {
			if ( ! current_user_can( Alg_WC_Stock_Snapshot_Admin::cap() ) ) {
				wp_die( esc_html__( 'You cannot use this screen.', 'stock-snapshot-for-woocommerce' ) );
			}
			$tab = $this->tab();
			echo '<div class="wrap wpf-shr">';
			echo '<header class="wpf-shr-top"><div class="wpf-shr-brand">';
			echo '<img class="brand-mark" src="' . esc_url( plugin_dir_url( ALG_WC_STOCK_SNAPSHOT_FILE ) . 'assets/icon.svg' ) . '" width="32" height="32" alt="">';
			echo '<div><strong>' . esc_html__( 'Stock History & Reports', 'stock-snapshot-for-woocommerce' ) . '</strong><span>' . esc_html( apply_filters( 'alg_wc_stock_snapshot_edition', __( 'for WooCommerce', 'stock-snapshot-for-woocommerce' ) ) ) . '</span></div></div>';
			do_action( 'alg_wc_stock_snapshot_header_right', $this );
			echo '</header>';
			echo '<nav class="wpf-shr-tabs" aria-label="' . esc_attr__( 'Stock History sections', 'stock-snapshot-for-woocommerce' ) . '">';
			foreach ( $this->tabs() as $key => $label ) {
				printf(
					'<a href="%s" class="%s"%s>%s</a>',
					esc_url( $this->admin->url( array( 'tab' => $key ) ) ),
					esc_attr( $key === $tab ? 'on' : '' ),
					( $key === $tab ? ' aria-current="page"' : '' ),
					esc_html( $label )
				);
			}
			echo '</nav><hr class="wp-header-end">';
			$this->flash();
			$this->import_banner();
			echo '<main>';
			$method = 'view_' . $tab;
			if ( method_exists( $this, $method ) ) {
				$this->$method();
			} else {
				do_action( 'alg_wc_stock_snapshot_tab_' . $tab, $this );
			}
			echo '</main></div>';
		}

		/**
		 * Flash notice.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function flash() {
			$key = 'alg_wc_stock_snapshot_notice_' . get_current_user_id();
			$n   = get_transient( $key );
			if ( $n ) {
				delete_transient( $key );
				$this->banner( $n[0], esc_html( $n[1] ) );
			}
		}

		/**
		 * Banner.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $type Type.
		 * @param string $html HTML.
		 */
		public function banner( $type, $html ) {
			echo '<div class="wpf-shr-banner ' . esc_attr( $type ) . '" role="' . ( 'bad' === $type ? 'alert' : 'status' ) . '">' . wp_kses_post( $html ) . '</div>';
		}

		/**
		 * Import progress banner (2.x history).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function import_banner() {
			$state = get_option( Alg_WC_Stock_Snapshot_Jobs::IMPORT_OPTION, array() );
			if ( empty( $state['status'] ) || 'running' !== $state['status'] ) {
				return;
			}
			$pct = $state['total'] ? min( 99, (int) floor( 100 * $state['items'] / $state['total'] ) ) : 0;
			echo '<div class="wpf-shr-banner info wpf-shr-import" data-progress="import">';
			echo esc_html(
				sprintf(
					/* translators: %s: percent done. */
					__( 'Bringing your earlier stock history into the new reports: %s%% done. You can keep working; this page updates by itself.', 'stock-snapshot-for-woocommerce' ),
					$pct
				)
			);
			echo '</div>';
		}

		/**
		 * Page head.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $title Title.
		 * @param string $lead  Lead (HTML allowed).
		 */
		public function head( $title, $lead = '' ) {
			echo '<div class="wpf-shr-head"><h1>' . esc_html( $title ) . '</h1>';
			if ( $lead ) {
				echo '<p>' . wp_kses_post( $lead ) . '</p>';
			}
			echo '</div>';
		}

		/**
		 * Product cell.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int    $product_id Product.
		 * @param bool   $link_hist  Link to the product's history (else to the product).
		 * @param string $name       Name to show ('': the product name).
		 *
		 * @return string HTML.
		 */
		public function product_cell( $product_id, $link_hist = true, $name = '' ) {
			$info = Alg_WC_Stock_Snapshot_Reports::product_info( $product_id );
			$url  = $link_hist ? $this->admin->url( array( 'tab' => 'history', 'product' => $product_id ) ) : $info['edit_url'];
			$name = ( '' === $name ? $info['name'] : $name );
			$html = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
			if ( '' !== $info['sku'] ) {
				/* translators: %s: SKU. */
				$html .= '<span class="wpf-shr-sub">' . esc_html( sprintf( __( 'SKU %s', 'stock-snapshot-for-woocommerce' ), $info['sku'] ) ) . '</span>';
			}
			return $html;
		}

		/*
		 * Overview.
		 */

		/**
		 * Overview.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_overview() {
			$reports = $this->core()->reports;
			$to      = Alg_WC_Stock_Snapshot_Reports::day( 0 );
			$from7   = Alg_WC_Stock_Snapshot_Reports::day( 6 );
			$sum     = $reports->summary( $from7, $to );
			$out     = $reports->out_of_stock();
			$low     = $reports->low_stock();
			$stats   = $this->core()->log->stats();

			$this->head(
				__( 'Overview', 'stock-snapshot-for-woocommerce' ),
				__( 'What happened to your stock in the last 7 days, and what needs attention now.', 'stock-snapshot-for-woocommerce' )
			);

			if ( ! $stats['rows'] ) {
				$this->first_run();
				return;
			}

			echo '<div class="wpf-shr-tiles">';
			$this->tile( wc_stock_amount( $sum['sold'] ), __( 'Units sold, 7 days', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'history', 'reason' => 'sales', 'from' => $from7, 'to' => $to ) ), '' );
			$this->tile( wc_stock_amount( $sum['added'] ), __( 'Units added, 7 days', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'history', 'dir' => 'in', 'from' => $from7, 'to' => $to ) ), 'ok' );
			$this->tile( number_format_i18n( count( $out ) ), __( 'Out of stock now', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'low' ) ), count( $out ) ? 'bad' : '' );
			$this->tile( number_format_i18n( count( $low ) ), __( 'Low stock now', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'low', 'list' => 'low' ) ), count( $low ) ? 'warn' : '' );
			echo '</div>';

			do_action( 'alg_wc_stock_snapshot_overview_top', $this );

			echo '<div class="wpf-shr-grid"><div>';

			// Chart.
			$daily = $reports->daily( Alg_WC_Stock_Snapshot_Reports::day( 29 ), $to );
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Units in and out, last 30 days', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			echo Alg_WC_Stock_Snapshot_Admin::bars_kses( Alg_WC_Stock_Snapshot_Admin::bars_svg( $daily ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered by bars_kses().
			echo '<p class="wpf-shr-legend"><span><i style="background:#6BBFFF"></i>' . esc_html__( 'Added (deliveries, returns, edits)', 'stock-snapshot-for-woocommerce' ) . '</span><span><i style="background:#E8B53A"></i>' . esc_html__( 'Removed (sales, corrections)', 'stock-snapshot-for-woocommerce' ) . '</span></p>';
			echo '</div></section>';

			// Recent changes.
			$recent = $this->core()->log->query(
				array(
					'per_page'     => 8,
					'changes_only' => true,
				),
				false
			)['rows'];
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Latest changes', 'stock-snapshot-for-woocommerce' ) . '</h2><a class="wpf-shr-btn text" href="' . esc_url( $this->admin->url( array( 'tab' => 'history' ) ) ) . '">' . esc_html__( 'All history', 'stock-snapshot-for-woocommerce' ) . '</a></div>';
			$this->history_table( $recent, false );
			echo '</section>';

			echo '</div><div>';

			/**
			 * Fires at the top of the Overview side column.
			 *
			 * @param Alg_WC_Stock_Snapshot_Screens $screens Screens.
			 */
			do_action( 'alg_wc_stock_snapshot_overview_side_top', $this );

			// Running out soon.
			$days    = (int) get_option( 'alg_wc_stock_snapshot_low_days', 30 );
			$running = $reports->running_out( $days, 6 );
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Running out soon', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			if ( ! $running ) {
				echo '<p class="wpf-shr-mute">' . esc_html__( 'No sales recorded yet to estimate from.', 'stock-snapshot-for-woocommerce' ) . '</p>';
			} else {
				echo '<ul class="wpf-shr-list">';
				foreach ( $running as $r ) {
					echo '<li><span>' . wp_kses_post( $this->product_cell( $r['product_id'] ) ) . '</span><span class="wpf-shr-chip ' . esc_attr( $r['days_left'] < 7 ? 'bad' : ( $r['days_left'] < 21 ? 'warn' : 'ok' ) ) . '">' . esc_html( $this->days_left_text( $r['days_left'] ) ) . '</span></li>';
				}
				echo '</ul>';
			}
			echo '</div></section>';

			// Restocked.
			$rest = $reports->restocked( $from7, $to, 6 );
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Restocked this week', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			if ( ! $rest ) {
				echo '<p class="wpf-shr-mute">' . esc_html__( 'Nothing restocked in the last 7 days.', 'stock-snapshot-for-woocommerce' ) . '</p>';
			} else {
				echo '<ul class="wpf-shr-list">';
				foreach ( $rest as $r ) {
					echo '<li><span>' . wp_kses_post( $this->product_cell( (int) $r['product_id'] ) ) . '</span><span class="plus">+' . esc_html( wc_stock_amount( $r['added'] ) ) . '</span></li>';
				}
				echo '</ul>';
			}
			echo '</div></section>';

			do_action( 'alg_wc_stock_snapshot_overview_side', $this );

			echo '</div></div>';
		}

		/**
		 * First run: nothing recorded yet.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function first_run() {
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Start your stock history', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			echo '<p>' . esc_html__( 'From now on every sale, refund, cancelled order, edit, import and app update is recorded with its reason. Take a first stock check so you have a starting level for every product.', 'stock-snapshot-for-woocommerce' ) . '</p>';
			echo '<div class="wpf-shr-actions"><a class="wpf-shr-btn primary" href="' . esc_url( $this->admin->post_url( 'check' ) ) . '">' . esc_html__( 'Take the first stock check', 'stock-snapshot-for-woocommerce' ) . '</a>';
			echo '<a class="wpf-shr-btn secondary" href="' . esc_url( $this->admin->url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'stock-snapshot-for-woocommerce' ) . '</a></div>';
			echo '</div></section>';
		}

		/**
		 * Stat tile.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $value Value.
		 * @param string $label Label.
		 * @param string $url   URL.
		 * @param string $type  ok, warn, bad.
		 */
		protected function tile( $value, $label, $url, $type ) {
			echo '<a class="wpf-shr-tile ' . esc_attr( $type ) . '" href="' . esc_url( $url ) . '"><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></a>';
		}

		/**
		 * "About N days left".
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param float $days Days.
		 *
		 * @return string
		 */
		public function days_left_text( $days ) {
			if ( $days <= 0 ) {
				return __( 'Out now', 'stock-snapshot-for-woocommerce' );
			}
			if ( $days < 1 ) {
				return __( 'Less than a day', 'stock-snapshot-for-woocommerce' );
			}
			$n = (int) floor( $days );
			/* translators: %s: number of days. */
			return sprintf( _n( 'About %s day left', 'About %s days left', $n, 'stock-snapshot-for-woocommerce' ), number_format_i18n( $n ) );
		}

		/*
		 * History.
		 */

		/**
		 * Reason filter choices.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array key => array( label, sources )
		 */
		public static function reason_filters() {
			return array(
				'sales'   => array( __( 'Sales', 'stock-snapshot-for-woocommerce' ), array( 'order', 'order_edit' ) ),
				'returns' => array( __( 'Cancellations and refunds', 'stock-snapshot-for-woocommerce' ), array( 'order_cancel', 'refund' ) ),
				'edits'   => array( __( 'Edits by staff', 'stock-snapshot-for-woocommerce' ), array( 'edit', 'quick_edit', 'bulk_edit' ) ),
				'adjust'  => array( __( 'Adjustments with a reason', 'stock-snapshot-for-woocommerce' ), array( 'adjust' ) ),
				'import'  => array( __( 'Imports, apps and API', 'stock-snapshot-for-woocommerce' ), array( 'import', 'rest' ) ),
				'checks'  => array( __( 'Stock checks', 'stock-snapshot-for-woocommerce' ), array( 'check', 'check_link', 'check_manual', 'start' ) ),
				'outside' => array( __( 'Changed outside WooCommerce', 'stock-snapshot-for-woocommerce' ), array( 'outside', 'other' ) ),
			);
		}

		/**
		 * Query from the History filters (also used by the export).
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public function history_query() {
			$src = isset( $_REQUEST['reason'] ) ? sanitize_key( wp_unslash( $_REQUEST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
			$q   = array(
				'per_page' => 50,
				'page'     => max( 1, absint( self::req( 'paged', 1 ) ) ),
			);
			$f   = self::reason_filters();
			if ( isset( $f[ $src ] ) ) {
				$q['source'] = $f[ $src ][1];
			}
			$from = self::req( 'from' );
			$to   = self::req( 'to' );
			if ( $from && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
				$q['from'] = get_gmt_from_date( $from . ' 00:00:00' );
			}
			if ( $to && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
				$q['to'] = get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' );
			}
			$dir = self::req( 'dir' );
			if ( in_array( $dir, array( 'in', 'out' ), true ) ) {
				$q['direction'] = $dir;
			}
			$user = absint( self::req( 'user' ) );
			if ( $user ) {
				$q['user_id'] = $user;
			}
			$product = absint( self::req( 'product' ) );
			if ( $product ) {
				$q['product_id']       = $product;
				$q['include_children'] = true;
			}
			$search = self::req( 's' );
			if ( '' !== $search ) {
				if ( preg_match( '/^#?(\d+)$/', $search, $m ) && wc_get_order( (int) $m[1] ) ) {
					$q['order_id'] = (int) $m[1];
				} else {
					$ids                   = $this->find_products( $search );
					$q['product_ids']      = $ids ? $ids : array( 0 );
					$q['include_children'] = (bool) $ids; // Main products have parent 0: with no match, "children of 0" would be all of them.
				}
			}
			return $q;
		}

		/**
		 * Request parameter (GET or POST, for the export form).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $key     Key.
		 * @param string $default Default.
		 *
		 * @return string
		 */
		public static function req( $key, $default = '' ) {
			return isset( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters; the export checks its nonce first.
		}

		/**
		 * Product ids by name or SKU (parents and variations, up to 200).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $search Text.
		 *
		 * @return int[]
		 */
		public function find_products( $search ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin search.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status <> 'trash' AND post_title LIKE %s LIMIT 200", $like ) );
			$sku = $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup WHERE sku LIKE %s LIMIT 200", $like ) );
			// phpcs:enable
			return array_values( array_unique( array_map( 'intval', array_merge( $ids, $sku ) ) ) );
		}

		/**
		 * History screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_history() {
			$q      = $this->history_query();
			$result = $this->core()->log->query( $q );
			$prod   = absint( self::req( 'product' ) );

			if ( $prod ) {
				$info = Alg_WC_Stock_Snapshot_Reports::product_info( $prod );
				/* translators: %s: product name. */
				$this->head( sprintf( __( 'History of %s', 'stock-snapshot-for-woocommerce' ), $info['name'] ), $info['edit_url'] ? '<a href="' . esc_url( $info['edit_url'] ) . '">' . esc_html__( 'Edit product', 'stock-snapshot-for-woocommerce' ) . '</a>' : '' );
				$product = wc_get_product( $prod );
				if ( $product && ! $product->is_type( 'variable' ) ) {
					$pts = $this->admin->product_points( $prod );
					if ( count( $pts['points'] ) > 1 ) {
						echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Stock level, last 90 days', 'stock-snapshot-for-woocommerce' ) . '</h2>';
						$days_out = $this->core()->reports->days_out( $prod, Alg_WC_Stock_Snapshot_Reports::day( 89 ), Alg_WC_Stock_Snapshot_Reports::day( 0 ) );
						if ( $days_out > 0 ) {
							$n = (int) ceil( $days_out );
							/* translators: %s: number of days. */
							echo '<span class="wpf-shr-chip bad">' . esc_html( sprintf( _n( 'Out of stock %s day', 'Out of stock %s days', $n, 'stock-snapshot-for-woocommerce' ), number_format_i18n( $n ) ) ) . '</span>';
						}
						echo '</div><div class="wpf-shr-card-body">' . Alg_WC_Stock_Snapshot_Admin::bars_kses( Alg_WC_Stock_Snapshot_Admin::line_svg( $pts['points'], $pts['from'], $pts['to'] ) ) . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered by bars_kses().
					}
				}

				/**
				 * Fires under the title of one product's history.
				 *
				 * @param int                           $prod    Product ID.
				 * @param Alg_WC_Stock_Snapshot_Screens $screens Screens.
				 */
				do_action( 'alg_wc_stock_snapshot_history_product', $prod, $this );
			} else {
				$this->head( __( 'History', 'stock-snapshot-for-woocommerce' ), __( 'Every stock change with its reason. Search by product, SKU or order number.', 'stock-snapshot-for-woocommerce' ) );
			}

			// Filters (GET form, works without JavaScript).
			echo '<form class="wpf-shr-filters" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
			echo '<input type="hidden" name="page" value="' . esc_attr( Alg_WC_Stock_Snapshot_Admin::PAGE ) . '"><input type="hidden" name="tab" value="history">';
			if ( $prod ) {
				echo '<input type="hidden" name="product" value="' . esc_attr( $prod ) . '">';
			} else {
				echo '<label>' . esc_html__( 'Product, SKU or order', 'stock-snapshot-for-woocommerce' ) . '<input type="search" name="s" value="' . esc_attr( self::req( 's' ) ) . '"></label>';
			}
			echo '<label>' . esc_html__( 'Reason', 'stock-snapshot-for-woocommerce' ) . '<select name="reason"><option value="">' . esc_html__( 'All reasons', 'stock-snapshot-for-woocommerce' ) . '</option>';
			foreach ( self::reason_filters() as $k => $f ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( self::req( 'reason' ), $k, false ) . '>' . esc_html( $f[0] ) . '</option>';
			}
			echo '</select></label>';
			echo '<label>' . esc_html__( 'From', 'stock-snapshot-for-woocommerce' ) . '<input type="date" name="from" value="' . esc_attr( self::req( 'from' ) ) . '"></label>';
			echo '<label>' . esc_html__( 'To', 'stock-snapshot-for-woocommerce' ) . '<input type="date" name="to" value="' . esc_attr( self::req( 'to' ) ) . '"></label>';
			$users = $this->log_users();
			if ( $users ) {
				echo '<label>' . esc_html__( 'By', 'stock-snapshot-for-woocommerce' ) . '<select name="user"><option value="">' . esc_html__( 'Anyone', 'stock-snapshot-for-woocommerce' ) . '</option>';
				foreach ( $users as $uid => $name ) {
					echo '<option value="' . esc_attr( $uid ) . '"' . selected( absint( self::req( 'user' ) ), $uid, false ) . '>' . esc_html( $name ) . '</option>';
				}
				echo '</select></label>';
			}
			if ( '' !== self::req( 'dir' ) ) {
				echo '<input type="hidden" name="dir" value="' . esc_attr( self::req( 'dir' ) ) . '">';
			}
			echo '<button class="wpf-shr-btn secondary" type="submit">' . esc_html__( 'Show', 'stock-snapshot-for-woocommerce' ) . '</button>';
			echo '</form>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html(
				sprintf(
					/* translators: %s: number of changes. */
					_n( '%s change', '%s changes', $result['total'], 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $result['total'] )
				)
			) . '</h2>';
			if ( $result['total'] ) {
				$export = $this->admin->post_url( 'export', array_filter( array( 's' => self::req( 's' ), 'reason' => self::req( 'reason' ), 'from' => self::req( 'from' ), 'to' => self::req( 'to' ), 'user' => self::req( 'user' ), 'product' => self::req( 'product' ), 'dir' => self::req( 'dir' ) ) ) );
				echo '<a class="wpf-shr-btn secondary" href="' . esc_url( $export ) . '">' . esc_html__( 'Download CSV', 'stock-snapshot-for-woocommerce' ) . '</a>';
			}
			echo '</div>';
			$this->history_table( $result['rows'], ! $prod );
			$this->pages( $result['total'], 50, (int) $q['page'] );
			echo '</section>';
		}

		/**
		 * Users who appear in the history (for the filter), up to 100.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array id => name
		 */
		protected function log_users() {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$ids   = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$table} WHERE user_id > 0 LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$out   = array();
			foreach ( $ids as $id ) {
				$out[ (int) $id ] = $this->admin->user_name( (int) $id );
			}
			asort( $out );
			return $out;
		}

		/**
		 * History table.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param array $rows         Rows.
		 * @param bool  $show_product Product column.
		 */
		public function history_table( $rows, $show_product = true ) {
			if ( ! $rows ) {
				echo '<p class="wpf-shr-empty">' . esc_html__( 'No stock changes match these filters.', 'stock-snapshot-for-woocommerce' ) . '</p>';
				return;
			}
			echo '<div class="wpf-shr-table-wrap"><table class="wpf-shr-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Date', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '<th>' . esc_html__( 'Product', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '<th class="num">' . esc_html__( 'Change', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '<th class="num">' . esc_html__( 'Stock', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '<th>' . esc_html__( 'Reason', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '<th>' . esc_html__( 'By', 'stock-snapshot-for-woocommerce' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$name = Alg_WC_Stock_Snapshot_Reports::report_name( (int) $r['product_id'] );
				echo '<tr>';
				echo '<td>' . esc_html( Alg_WC_Stock_Snapshot_Admin::when( $r['created_gmt'] ) ) . '</td>';
				echo '<td>' . wp_kses_post( $show_product ? $this->product_cell( (int) $r['product_id'], true, $name ) : esc_html( $name ) ) . '</td>';
				echo '<td class="num">' . wp_kses_post( Alg_WC_Stock_Snapshot_Admin::change_html( null === $r['change_qty'] ? null : $r['change_qty'] ) ) . '</td>';
				echo '<td class="num">' . esc_html( Alg_WC_Stock_Snapshot_Admin::amount( $r['stock_after'] ) ) . '</td>';
				echo '<td>' . wp_kses_post( Alg_WC_Stock_Snapshot_Admin::reason_html( $r ) ) . '</td>';
				echo '<td>' . esc_html( $this->admin->user_name( (int) $r['user_id'], $r['source'], $r['context'] ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		/**
		 * Pagination.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $total    Total.
		 * @param int $per_page Per page.
		 * @param int $page     Page.
		 */
		public function pages( $total, $per_page, $page ) {
			$pages = (int) ceil( $total / $per_page );
			if ( $pages < 2 ) {
				return;
			}
			echo '<nav class="wpf-shr-pages" aria-label="' . esc_attr__( 'Pages', 'stock-snapshot-for-woocommerce' ) . '">';
			$show = array_unique( array_filter( array( 1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages ), function ( $p ) use ( $pages ) {
				return $p >= 1 && $p <= $pages;
			} ) );
			sort( $show );
			$last = 0;
			foreach ( $show as $p ) {
				if ( $p - $last > 1 ) {
					echo '<span>&hellip;</span>';
				}
				printf( '<a href="%s" class="%s"%s>%s</a>', esc_url( add_query_arg( 'paged', $p ) ), esc_attr( $p === $page ? 'on' : '' ), ( $p === $page ? ' aria-current="page"' : '' ), esc_html( number_format_i18n( $p ) ) );
				$last = $p;
			}
			echo '</nav>';
		}

		/*
		 * Stock on dates.
		 */

		/**
		 * Dates chosen (up to 4, local Y-m-d, oldest first) and the stock of each product at the end of each date.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $page Page (0: all rows, for the export).
		 *
		 * @return array dates, rows (product_id, stock[]), total
		 */
		public function dates_data( $page = 1 ) {
			$dates = array();
			foreach ( array( 'd1', 'd2', 'd3', 'd4' ) as $k ) {
				$v = self::req( $k );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) {
					$dates[] = $v;
				}
			}
			if ( ! $dates ) {
				$dates = array( Alg_WC_Stock_Snapshot_Reports::day( 30 ), Alg_WC_Stock_Snapshot_Reports::day( 7 ), Alg_WC_Stock_Snapshot_Reports::day( 1 ), Alg_WC_Stock_Snapshot_Reports::day( 0 ) );
			}
			$dates = array_values( array_unique( $dates ) );
			sort( $dates );

			// Products with history (parents and variations), optionally by category, by name.
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$cat   = absint( self::req( 'cat' ) );
			$join  = '';
			if ( $cat ) {
				$join = $wpdb->prepare( " JOIN {$wpdb->term_relationships} tr ON tr.object_id = IF(p.post_parent > 0, p.post_parent, p.ID) JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat' AND tt.term_id = %d", $cat );
			}
			$search = self::req( 's' );
			$where  = '';
			if ( '' !== $search ) {
				$ids   = $this->find_products( $search );
				$where = ' AND p.ID IN (' . ( $ids ? implode( ',', $ids ) : '0' ) . ')';
			}
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table joined with posts; parts prepared above.
			$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$table} l JOIN {$wpdb->posts} p ON p.ID = l.product_id{$join} WHERE 1=1{$where}" );
			$limit = $page ? $wpdb->prepare( ' LIMIT %d, 50', ( $page - 1 ) * 50 ) : '';
			$ids   = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$table} l JOIN {$wpdb->posts} p ON p.ID = l.product_id{$join} WHERE 1=1{$where} ORDER BY p.post_title ASC, p.ID ASC{$limit}" ) );
			// phpcs:enable

			$cols = array();
			foreach ( $dates as $d ) {
				$cols[ $d ] = $ids ? $this->core()->log->stock_at( get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) . ' 00:00:00' ), $ids ) : array();
			}
			$rows = array();
			foreach ( $ids as $id ) {
				$stock = array();
				foreach ( $dates as $d ) {
					$stock[] = array_key_exists( $id, $cols[ $d ] ) ? $cols[ $d ][ $id ] : false;
				}
				$rows[] = array(
					'product_id' => $id,
					'stock'      => $stock,
				);
			}
			return array(
				'dates' => $dates,
				'rows'  => $rows,
				'total' => $total,
			);
		}

		/**
		 * Stock on dates screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_dates() {
			$page = max( 1, absint( self::req( 'paged', 1 ) ) );
			$data = $this->dates_data( $page );
			$this->head( __( 'Stock on dates', 'stock-snapshot-for-woocommerce' ), __( 'How many you had of each product at the end of the days you pick. Handy for month-end counts and tax reports.', 'stock-snapshot-for-woocommerce' ) );

			echo '<form class="wpf-shr-filters wpf-shr-dates" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
			echo '<input type="hidden" name="page" value="' . esc_attr( Alg_WC_Stock_Snapshot_Admin::PAGE ) . '"><input type="hidden" name="tab" value="dates">';
			foreach ( array( 'd1', 'd2', 'd3', 'd4' ) as $i => $k ) {
				$v = isset( $data['dates'][ $i ] ) ? $data['dates'][ $i ] : '';
				/* translators: %d: date number. */
				echo '<label>' . esc_html( sprintf( __( 'Date %d', 'stock-snapshot-for-woocommerce' ), $i + 1 ) ) . '<input type="date" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" max="' . esc_attr( Alg_WC_Stock_Snapshot_Reports::day( 0 ) ) . '"></label>';
			}
			echo '<label>' . esc_html__( 'Category', 'stock-snapshot-for-woocommerce' ) . '<select name="cat"><option value="">' . esc_html__( 'All categories', 'stock-snapshot-for-woocommerce' ) . '</option>';
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'number'     => 300,
				)
			);
			foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
				echo '<option value="' . esc_attr( $t->term_id ) . '"' . selected( absint( self::req( 'cat' ) ), $t->term_id, false ) . '>' . esc_html( $t->name ) . '</option>';
			}
			echo '</select></label>';
			echo '<label>' . esc_html__( 'Product or SKU', 'stock-snapshot-for-woocommerce' ) . '<input type="search" name="s" value="' . esc_attr( self::req( 's' ) ) . '"></label>';
			echo '<button class="wpf-shr-btn secondary" type="submit">' . esc_html__( 'Show', 'stock-snapshot-for-woocommerce' ) . '</button></form>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html(
				sprintf(
					/* translators: %s: number of products. */
					_n( '%s product', '%s products', $data['total'], 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $data['total'] )
				)
			) . '</h2>';
			if ( $data['total'] ) {
				$args = array( 'cat' => self::req( 'cat' ), 's' => self::req( 's' ) );
				foreach ( $data['dates'] as $i => $d ) {
					$args[ 'd' . ( $i + 1 ) ] = $d;
				}
				echo '<a class="wpf-shr-btn secondary" href="' . esc_url( $this->admin->post_url( 'export_dates', array_filter( $args ) ) ) . '">' . esc_html__( 'Download CSV', 'stock-snapshot-for-woocommerce' ) . '</a>';
			}
			echo '</div>';
			if ( ! $data['rows'] ) {
				echo '<p class="wpf-shr-empty">' . esc_html__( 'No products with stock history match.', 'stock-snapshot-for-woocommerce' ) . '</p></section>';
				$this->pro_card( 'reports' );
				return;
			}
			echo '<div class="wpf-shr-table-wrap"><table class="wpf-shr-table"><thead><tr><th>' . esc_html__( 'Product', 'stock-snapshot-for-woocommerce' ) . '</th>';
			foreach ( $data['dates'] as $d ) {
				echo '<th class="num">' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $d . ' 12:00:00' ) ) ) . '</th>';
			}
			if ( count( $data['dates'] ) > 1 ) {
				echo '<th class="num">' . esc_html__( 'Difference', 'stock-snapshot-for-woocommerce' ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				echo '<tr><td>' . wp_kses_post( $this->product_cell( $row['product_id'] ) ) . '</td>';
				foreach ( $row['stock'] as $v ) {
					echo '<td class="num">' . ( false === $v ? '<span class="wpf-shr-mute">-</span>' : esc_html( Alg_WC_Stock_Snapshot_Admin::amount( $v ) ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup or escaped value.
				}
				if ( count( $row['stock'] ) > 1 ) {
					$first = reset( $row['stock'] );
					$last  = end( $row['stock'] );
					$diff  = ( is_numeric( $first ) && is_numeric( $last ) ) ? $last - $first : null;
					echo '<td class="num">' . ( null === $diff ? '' : wp_kses_post( Alg_WC_Stock_Snapshot_Admin::change_html( $diff ) ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_kses_post().
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
			$this->pages( $data['total'], 50, $page );
			echo '<p class="wpf-shr-foot-note">' . esc_html__( 'A dash means the product had no recorded stock yet on that date.', 'stock-snapshot-for-woocommerce' ) . '</p>';
			echo '</section>';
			$this->pro_card( 'reports' );
		}

		/*
		 * Low stock.
		 */

		/**
		 * Low stock screen: out of stock, low stock, running out.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_low() {
			$reports = $this->core()->reports;
			$list    = self::req( 'list', 'out' );
			$days    = (int) get_option( 'alg_wc_stock_snapshot_low_days', 30 );
			$out     = $reports->out_of_stock();
			$low     = $reports->low_stock();
			$running = $reports->running_out( $days );

			$this->head(
				__( 'Low stock', 'stock-snapshot-for-woocommerce' ),
				sprintf(
					/* translators: %s: number of days. */
					_n( 'What to reorder: out of stock now, at or under the low stock amount, and how long stock lasts at the pace of the last %s day.', 'What to reorder: out of stock now, at or under the low stock amount, and how long stock lasts at the pace of the last %s days.', $days, 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $days )
				)
			);

			echo '<div class="wpf-shr-tiles">';
			$this->tile( number_format_i18n( count( $out ) ), __( 'Out of stock', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'low', 'list' => 'out' ) ), 'bad' . ( 'out' === $list ? ' on' : '' ) );
			$this->tile( number_format_i18n( count( $low ) ), __( 'Low stock', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'low', 'list' => 'low' ) ), 'warn' . ( 'low' === $list ? ' on' : '' ) );
			$soon = count(
				array_filter(
					$running,
					function ( $r ) {
						return $r['days_left'] > 0 && $r['days_left'] < 14;
					}
				)
			);
			$this->tile( number_format_i18n( $soon ), __( 'Out within 2 weeks', 'stock-snapshot-for-woocommerce' ), $this->admin->url( array( 'tab' => 'low', 'list' => 'running' ) ), ( 'running' === $list ? 'on' : '' ) );
			echo '</div>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>';
			if ( 'low' === $list ) {
				esc_html_e( 'Low stock', 'stock-snapshot-for-woocommerce' );
			} elseif ( 'running' === $list ) {
				esc_html_e( 'Days of stock left', 'stock-snapshot-for-woocommerce' );
			} else {
				esc_html_e( 'Out of stock', 'stock-snapshot-for-woocommerce' );
			}
			echo '</h2><a class="wpf-shr-btn secondary" href="' . esc_url( $this->admin->post_url( 'export_low' ) ) . '">' . esc_html__( 'Download CSV', 'stock-snapshot-for-woocommerce' ) . '</a></div>';

			$rows = ( 'low' === $list ) ? $low : ( 'running' === $list ? $running : $out );
			if ( ! $rows ) {
				echo '<p class="wpf-shr-empty">' . esc_html( 'running' === $list ? __( 'No sales recorded in this period yet.', 'stock-snapshot-for-woocommerce' ) : __( 'Nothing here. Well stocked!', 'stock-snapshot-for-woocommerce' ) ) . '</p></section>';
				$this->pro_card( 'reorder' );
				return;
			}
			$page  = max( 1, absint( self::req( 'paged', 1 ) ) );
			$total = count( $rows );
			$rows  = array_slice( $rows, ( $page - 1 ) * 50, 50 );
			echo '<div class="wpf-shr-table-wrap"><table class="wpf-shr-table"><thead><tr><th>' . esc_html__( 'Product', 'stock-snapshot-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Stock', 'stock-snapshot-for-woocommerce' ) . '</th>';
			if ( 'out' === $list ) {
				echo '<th>' . esc_html__( 'Out since', 'stock-snapshot-for-woocommerce' ) . '</th>';
			} elseif ( 'low' === $list ) {
				echo '<th class="num">' . esc_html__( 'Low stock at', 'stock-snapshot-for-woocommerce' ) . '</th>';
			} else {
				echo '<th class="num">' . esc_html__( 'Sold per day', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'Lasts', 'stock-snapshot-for-woocommerce' ) . '</th>';
			}
			echo '<th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$cls = ( 'out' === $list ) ? 'out' : ( 'low' === $list ? 'low' : '' );
				echo '<tr class="' . esc_attr( $cls ) . '"><td>' . wp_kses_post( $this->product_cell( $r['product_id'] ) ) . '</td><td class="num">' . esc_html( wc_stock_amount( $r['stock'] ) ) . '</td>';
				if ( 'out' === $list ) {
					echo '<td>' . esc_html( $r['since_gmt'] ? Alg_WC_Stock_Snapshot_Admin::when( $r['since_gmt'] ) : __( 'Before the history started', 'stock-snapshot-for-woocommerce' ) ) . '</td>';
				} elseif ( 'low' === $list ) {
					echo '<td class="num">' . esc_html( wc_stock_amount( $r['threshold'] ) ) . '</td>';
				} else {
					echo '<td class="num">' . esc_html( number_format_i18n( $r['per_day'], 1 ) ) . '</td><td><span class="wpf-shr-chip ' . esc_attr( $r['days_left'] < 7 ? 'bad' : ( $r['days_left'] < 21 ? 'warn' : 'ok' ) ) . '">' . esc_html( $this->days_left_text( $r['days_left'] ) ) . '</span></td>';
				}
				echo '<td class="wpf-shr-row-actions"><a class="wpf-shr-btn text" href="' . esc_url( $this->admin->url( array( 'tab' => 'adjust', 'product_id' => $r['product_id'] ) ) ) . '">' . esc_html__( 'Adjust', 'stock-snapshot-for-woocommerce' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
			$this->pages( $total, 50, $page );
			do_action( 'alg_wc_stock_snapshot_low_after', $list, $this );
			echo '</section>';
			$this->pro_card( 'reorder' );
		}

		/*
		 * Adjust stock.
		 */

		/**
		 * Adjust stock screen.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 */
		protected function view_adjust() {
			$this->head( __( 'Adjust stock', 'stock-snapshot-for-woocommerce' ), __( 'Record a delivery, a count correction or a loss with its reason, so the history explains every change.', 'stock-snapshot-for-woocommerce' ) );
			$pid     = absint( self::req( 'product_id' ) );
			$product = $pid ? wc_get_product( $pid ) : null;

			echo '<section class="wpf-shr-card"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><div class="wpf-shr-card-body">';
			wp_nonce_field( 'alg_wc_stock_snapshot_adjust' );
			echo '<input type="hidden" name="action" value="alg_wc_stock_snapshot_adjust"><div class="wpf-shr-adjust">';
			echo '<label class="wide">' . esc_html__( 'Product', 'stock-snapshot-for-woocommerce' ) . '<select name="product_id" class="wc-product-search" data-action="woocommerce_json_search_products_and_variations" data-placeholder="' . esc_attr__( 'Search by name or SKU', 'stock-snapshot-for-woocommerce' ) . '" data-allow_clear="true" required>';
			if ( $product ) {
				/* translators: 1: product name, 2: stock. */
				echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( sprintf( __( '%1$s (in stock: %2$s)', 'stock-snapshot-for-woocommerce' ), wp_strip_all_tags( $product->get_formatted_name() ), Alg_WC_Stock_Snapshot_Admin::amount( $product->managing_stock() ? $product->get_stock_quantity() : null ) ) ) . '</option>';
			}
			echo '</select></label>';
			echo '<label>' . esc_html__( 'Change', 'stock-snapshot-for-woocommerce' ) . '<select name="mode"><option value="add">' . esc_html__( 'Add to stock', 'stock-snapshot-for-woocommerce' ) . '</option><option value="remove">' . esc_html__( 'Remove from stock', 'stock-snapshot-for-woocommerce' ) . '</option><option value="set">' . esc_html__( 'Set stock to', 'stock-snapshot-for-woocommerce' ) . '</option></select></label>';
			echo '<label>' . esc_html__( 'Quantity', 'stock-snapshot-for-woocommerce' ) . '<input type="number" name="qty" min="0" step="any" required></label>';
			echo '<label>' . esc_html__( 'Reason', 'stock-snapshot-for-woocommerce' ) . '<select name="reason">';
			foreach ( Alg_WC_Stock_Snapshot_Admin::reasons() as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select></label>';
			echo '<label class="wide">' . esc_html__( 'Note (optional)', 'stock-snapshot-for-woocommerce' ) . '<input type="text" name="note" maxlength="200" placeholder="' . esc_attr__( 'For example: supplier invoice number', 'stock-snapshot-for-woocommerce' ) . '"></label>';
			echo '</div></div><div class="wpf-shr-card-foot"><button class="wpf-shr-btn primary" type="submit">' . esc_html__( 'Save adjustment', 'stock-snapshot-for-woocommerce' ) . '</button></div></form></section>';

			// Recent adjustments with Undo.
			$rows = $this->core()->log->query(
				array(
					'source'   => 'adjust',
					'per_page' => 15,
				),
				false
			)['rows'];
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Recent adjustments', 'stock-snapshot-for-woocommerce' ) . '</h2></div>';
			if ( ! $rows ) {
				echo '<p class="wpf-shr-empty">' . esc_html__( 'No adjustments yet.', 'stock-snapshot-for-woocommerce' ) . '</p></section>';
				return;
			}
			echo '<div class="wpf-shr-table-wrap"><table class="wpf-shr-table"><thead><tr><th>' . esc_html__( 'Date', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'Product', 'stock-snapshot-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Change', 'stock-snapshot-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Stock', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'Reason', 'stock-snapshot-for-woocommerce' ) . '</th><th>' . esc_html__( 'By', 'stock-snapshot-for-woocommerce' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$undone = ( false !== strpos( $r['context'], 'undone' ) );
				echo '<tr><td>' . esc_html( Alg_WC_Stock_Snapshot_Admin::when( $r['created_gmt'] ) ) . '</td><td>' . wp_kses_post( $this->product_cell( (int) $r['product_id'] ) ) . '</td><td class="num">' . wp_kses_post( Alg_WC_Stock_Snapshot_Admin::change_html( $r['change_qty'] ) ) . '</td><td class="num">' . esc_html( Alg_WC_Stock_Snapshot_Admin::amount( $r['stock_after'] ) ) . '</td><td>' . wp_kses_post( Alg_WC_Stock_Snapshot_Admin::reason_html( $r ) ) . '</td><td>' . esc_html( $this->admin->user_name( (int) $r['user_id'], $r['source'], $r['context'] ) ) . '</td><td class="wpf-shr-row-actions">';
				if ( $undone ) {
					echo '<span class="wpf-shr-chip">' . esc_html__( 'Undone', 'stock-snapshot-for-woocommerce' ) . '</span>';
				} elseif ( $this->admin->can_undo( $r ) ) {
					echo '<a class="wpf-shr-btn text" href="' . esc_url( $this->admin->post_url( 'undo', array( 'row' => $r['id'] ) ) ) . '">' . esc_html__( 'Undo', 'stock-snapshot-for-woocommerce' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div></section>';
		}

		/*
		 * Settings.
		 */

		/**
		 * Switch row.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $key   Option.
		 * @param string $title Title.
		 * @param string $help  Help.
		 * @param string $extra Extra control HTML (escaped by caller).
		 */
		public function switch_row( $key, $title, $help, $extra = '' ) {
			$defaults = Alg_WC_Stock_Snapshot_Admin::switches();
			$on       = ( 'yes' === get_option( $key, isset( $defaults[ $key ] ) ? $defaults[ $key ] : 'no' ) );
			echo '<div class="wpf-shr-row"><div class="wpf-shr-label"><label for="' . esc_attr( $key ) . '">' . esc_html( $title ) . '</label><span>' . wp_kses_post( $help ) . '</span></div><div class="wpf-shr-control">' . $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built from escaped parts by the caller.
			echo '<label class="wpf-shr-switch"><input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="yes"' . checked( $on, true, false ) . '><span class="track"></span><span class="state">' . esc_html( $on ? __( 'On', 'stock-snapshot-for-woocommerce' ) : __( 'Off', 'stock-snapshot-for-woocommerce' ) ) . '</span></label>';
			echo '</div></div>';
		}

		/**
		 * Select HTML.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $name    Name.
		 * @param array  $options Options.
		 * @param mixed  $current Current.
		 * @param string $label   Accessible label.
		 *
		 * @return string
		 */
		public static function select( $name, $options, $current, $label ) {
			$html = '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '">';
			foreach ( $options as $v => $text ) {
				$html .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $current, (string) $v, false ) . '>' . esc_html( $text ) . '</option>';
			}
			return $html . '</select>';
		}

		/*
		 * Pro previews.
		 */

		/**
		 * Show Pro previews: only in the free edition, and only when nothing (like Pro) turns them off.
		 *
		 * Pro returns an empty value on the `alg_wc_stock_snapshot_settings` filter.
		 *
		 * @version 3.0.1
		 * @since   3.0.1
		 *
		 * @return bool
		 */
		public static function show_pro_previews() {
			return (
				'stock-snapshot-for-woocommerce.php' === basename( ALG_WC_STOCK_SNAPSHOT_FILE ) &&
				(bool) apply_filters( 'alg_wc_stock_snapshot_settings', true )
			);
		}

		/**
		 * "You will need Pro" note.
		 *
		 * @version 3.0.1
		 * @since   3.0.1
		 *
		 * @return string
		 */
		public static function pro_note() {
			return '<span class="wpf-shr-pro-note">' . sprintf(
				/* translators: %s: Pro plugin name with a link. */
				esc_html__( 'You will need %s.', 'stock-snapshot-for-woocommerce' ),
				'<a target="_blank" rel="noopener" href="https://wpfactory.com/item/stock-snapshot-for-woocommerce/">' . esc_html__( 'Stock History & Reports Manager for WooCommerce Pro', 'stock-snapshot-for-woocommerce' ) . '</a>'
			) . '</span>';
		}

		/**
		 * Pro preview row: a disabled control with no name (nothing is saved) and the Pro note.
		 *
		 * @version 3.0.1
		 * @since   3.0.1
		 *
		 * @param string $type  Control: switch, number or button.
		 * @param string $title Title.
		 * @param string $help  Help.
		 * @param string $value Number value or button text.
		 */
		public function pro_field( $type, $title, $help, $value = '' ) {
			if ( ! self::show_pro_previews() ) {
				return;
			}
			if ( 'switch' === $type ) {
				$control = '<label class="wpf-shr-switch"><input type="checkbox" disabled aria-label="' . esc_attr( $title ) . '"><span class="track"></span><span class="state">' . esc_html__( 'Off', 'stock-snapshot-for-woocommerce' ) . '</span></label>';
			} elseif ( 'number' === $type ) {
				$control = '<input type="number" value="' . esc_attr( $value ) . '" disabled aria-label="' . esc_attr( $title ) . '">';
			} else {
				$control = '<button type="button" class="wpf-shr-btn secondary" disabled>' . esc_html( $value ) . '</button>';
			}
			echo '<div class="wpf-shr-row wpf-shr-pro"><div class="wpf-shr-label">' . esc_html( $title ) . '<span>' . esc_html( $help ) . '</span>' . self::pro_note() . '</div><div class="wpf-shr-control">' . $control . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}

		/**
		 * Pro preview card.
		 *
		 * @version 3.0.1
		 * @since   3.0.1
		 *
		 * @param string $which emails, reorder or reports.
		 */
		public function pro_card( $which ) {
			if ( ! self::show_pro_previews() ) {
				return;
			}
			$titles = array(
				'emails'  => __( 'Emails', 'stock-snapshot-for-woocommerce' ),
				'reorder' => __( 'Reorder planner', 'stock-snapshot-for-woocommerce' ),
				'reports' => __( 'More reports', 'stock-snapshot-for-woocommerce' ),
			);
			if ( ! isset( $titles[ $which ] ) ) {
				return;
			}
			echo '<section class="wpf-shr-card wpf-shr-pro-card"><div class="wpf-shr-card-head"><h2>' . esc_html( $titles[ $which ] ) . '</h2></div><div class="wpf-shr-card-body">';
			if ( 'emails' === $which ) {
				$this->pro_field( 'switch', __( 'Email after each stock check', 'stock-snapshot-for-woocommerce' ), __( 'What changed since the previous check, and what is out of stock or running low.', 'stock-snapshot-for-woocommerce' ) );
				$this->pro_field( 'switch', __( 'Report emails', 'stock-snapshot-for-woocommerce' ), __( 'Daily or weekly reports: sales, deliveries, best sellers, out of stock and running out.', 'stock-snapshot-for-woocommerce' ) );
			} elseif ( 'reorder' === $which ) {
				$this->pro_field( 'number', __( 'Delivery takes (days)', 'stock-snapshot-for-woocommerce' ), __( 'See what to order and by when, from your sales pace, with days out of stock left out.', 'stock-snapshot-for-woocommerce' ), '14' );
				$this->pro_field( 'number', __( 'Order should last (days)', 'stock-snapshot-for-woocommerce' ), __( 'How many to order so the delivery lasts this long.', 'stock-snapshot-for-woocommerce' ), '30' );
				$this->pro_field( 'button', __( 'Order list', 'stock-snapshot-for-woocommerce' ), __( 'Download the order list as a CSV file for your supplier.', 'stock-snapshot-for-woocommerce' ), __( 'Download CSV', 'stock-snapshot-for-woocommerce' ) );
			} else {
				$this->pro_field( 'button', __( 'Stock value, end of each month', 'stock-snapshot-for-woocommerce' ), __( 'Units and value of your stock at the end of each month.', 'stock-snapshot-for-woocommerce' ), __( 'Open', 'stock-snapshot-for-woocommerce' ) );
				$this->pro_field( 'button', __( 'Stock lost without a sale', 'stock-snapshot-for-woocommerce' ), __( 'Units and value removed by losses, damage and count corrections.', 'stock-snapshot-for-woocommerce' ), __( 'Open', 'stock-snapshot-for-woocommerce' ) );
				$this->pro_field( 'button', __( 'Changes worth a look', 'stock-snapshot-for-woocommerce' ), __( 'Unusual stock changes, also shown on the Overview.', 'stock-snapshot-for-woocommerce' ), __( 'Open', 'stock-snapshot-for-woocommerce' ) );
			}
			echo '</div></section>';
		}

		/**
		 * Settings screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_settings() {
			$this->head( __( 'Settings', 'stock-snapshot-for-woocommerce' ) );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'alg_wc_stock_snapshot_settings' );
			echo '<input type="hidden" name="action" value="alg_wc_stock_snapshot_settings"><input type="hidden" name="tab" value="settings">';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'What to record', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			$this->switch_row( 'alg_wc_stock_snapshot_product_update', __( 'Record changes as they happen', 'stock-snapshot-for-woocommerce' ), __( 'Sales, refunds, cancelled orders, edits, imports and app updates, each with its reason.', 'stock-snapshot-for-woocommerce' ) );
			$this->switch_row( 'alg_wc_stock_snapshot_extra_data', __( 'Record who made the change', 'stock-snapshot-for-woocommerce' ), __( 'The staff member or customer account, and where the change came from.', 'stock-snapshot-for-woocommerce' ) );
			$this->switch_row( 'alg_wc_stock_snapshot_include_variations', __( 'Variations', 'stock-snapshot-for-woocommerce' ), __( 'Record each variation on its own.', 'stock-snapshot-for-woocommerce' ) );
			$this->switch_row( 'alg_wc_stock_snapshot_count_children', __( 'Total of variable products', 'stock-snapshot-for-woocommerce' ), __( 'Also record the total of all variations on the main product.', 'stock-snapshot-for-woocommerce' ) );
			echo '</div></section>';

			$interval  = (int) get_option( 'alg_wc_stock_snapshot_action_scheduler_interval', DAY_IN_SECONDS );
			$intervals = array(
				HOUR_IN_SECONDS      => __( 'Every hour', 'stock-snapshot-for-woocommerce' ),
				6 * HOUR_IN_SECONDS  => __( 'Every 6 hours', 'stock-snapshot-for-woocommerce' ),
				12 * HOUR_IN_SECONDS => __( 'Twice a day', 'stock-snapshot-for-woocommerce' ),
				DAY_IN_SECONDS       => __( 'Once a day', 'stock-snapshot-for-woocommerce' ),
				WEEK_IN_SECONDS      => __( 'Once a week', 'stock-snapshot-for-woocommerce' ),
			);
			if ( ! isset( $intervals[ max( HOUR_IN_SECONDS, $interval ) ] ) ) {
				$h = round( max( HOUR_IN_SECONDS, $interval ) / HOUR_IN_SECONDS, 1 );
				/* translators: %s: number of hours. */
				$intervals[ max( HOUR_IN_SECONDS, $interval ) ] = sprintf( _n( 'Every %s hour (your setting)', 'Every %s hours (your setting)', (int) ceil( $h ), 'stock-snapshot-for-woocommerce' ), number_format_i18n( $h, 1 ) );
			}
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Stock check', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			$last = get_option( 'alg_wc_stock_snapshot_last_check', array() );
			$help = __( 'Compares every product with its last recorded stock and records any difference (for example a change made directly in the database or by a tool that skips WooCommerce).', 'stock-snapshot-for-woocommerce' );
			if ( ! empty( $last['time'] ) ) {
				/* translators: 1: date, 2: number of changes. */
				$help .= ' ' . sprintf( _n( 'Last check: %1$s, %2$s change found.', 'Last check: %1$s, %2$s changes found.', (int) $last['changes'], 'stock-snapshot-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ), number_format_i18n( (int) $last['changes'] ) );
			}
			$this->switch_row( 'alg_wc_stock_snapshot_action_scheduler', __( 'Regular stock check', 'stock-snapshot-for-woocommerce' ), esc_html( $help ), self::select( 'alg_wc_stock_snapshot_action_scheduler_interval', $intervals, max( HOUR_IN_SECONDS, $interval ), __( 'How often', 'stock-snapshot-for-woocommerce' ) ) );
			$link = '';
			if ( 'yes' === get_option( 'alg_wc_stock_snapshot_url', 'no' ) ) {
				$link = '<br><code>' . esc_html( add_query_arg( 'alg_wc_stock_snapshot', get_option( 'alg_wc_stock_snapshot_url_secret', '' ), site_url( '/' ) ) ) . '</code> <a href="' . esc_url( $this->admin->post_url( 'new_key' ) ) . '">' . esc_html__( 'Make a new link', 'stock-snapshot-for-woocommerce' ) . '</a>';
			}
			$this->switch_row( 'alg_wc_stock_snapshot_url', __( 'Check by link', 'stock-snapshot-for-woocommerce' ), esc_html__( 'A private link that starts a stock check, for a server cron job. Keep it secret.', 'stock-snapshot-for-woocommerce' ) . $link );
			echo '</div></section>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Reports and storage', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			echo '<div class="wpf-shr-row"><div class="wpf-shr-label"><label for="alg_wc_stock_snapshot_low_days">' . esc_html__( 'Sales period for "days left"', 'stock-snapshot-for-woocommerce' ) . '</label><span>' . esc_html__( 'Low stock estimates how long stock lasts from the sales of this many days.', 'stock-snapshot-for-woocommerce' ) . '</span></div><div class="wpf-shr-control">';
			echo self::select( 'alg_wc_stock_snapshot_low_days', array( 7 => __( '7 days', 'stock-snapshot-for-woocommerce' ), 14 => __( '14 days', 'stock-snapshot-for-woocommerce' ), 30 => __( '30 days', 'stock-snapshot-for-woocommerce' ), 60 => __( '60 days', 'stock-snapshot-for-woocommerce' ), 90 => __( '90 days', 'stock-snapshot-for-woocommerce' ) ), (int) get_option( 'alg_wc_stock_snapshot_low_days', 30 ), __( 'Sales period', 'stock-snapshot-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* in select().
			echo '</div></div>';
			echo '<div class="wpf-shr-row"><div class="wpf-shr-label"><label>' . esc_html__( 'Keep history', 'stock-snapshot-for-woocommerce' ) . '</label><span>' . esc_html__( 'Older changes are removed every day. Each product keeps its stock level from that date as a starting point.', 'stock-snapshot-for-woocommerce' ) . '</span></div><div class="wpf-shr-control">';
			echo self::select( 'alg_wc_stock_snapshot_keep_days', array( 0 => __( 'Forever', 'stock-snapshot-for-woocommerce' ), 90 => __( '3 months', 'stock-snapshot-for-woocommerce' ), 180 => __( '6 months', 'stock-snapshot-for-woocommerce' ), 365 => __( '1 year', 'stock-snapshot-for-woocommerce' ), 730 => __( '2 years', 'stock-snapshot-for-woocommerce' ), 1825 => __( '5 years', 'stock-snapshot-for-woocommerce' ) ), Alg_WC_Stock_Snapshot_Jobs::keep_days(), __( 'Keep history', 'stock-snapshot-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* in select().
			echo '</div></div>';
			$this->switch_row( 'alg_wc_stock_snapshot_delete_on_uninstall', __( 'Remove all data when the plugin is deleted', 'stock-snapshot-for-woocommerce' ), __( 'Off keeps your history if you delete the plugin and install it again later.', 'stock-snapshot-for-woocommerce' ) );
			echo '</div><div class="wpf-shr-card-foot"><button class="wpf-shr-btn primary" type="submit">' . esc_html__( 'Save settings', 'stock-snapshot-for-woocommerce' ) . '</button></div></section>';

			do_action( 'alg_wc_stock_snapshot_settings_after', $this );
			echo '</form>';

			// Pro preview (free only).
			$this->pro_card( 'emails' );

			// Shortcode help.
			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Show restocked products in your shop', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			echo '<p>' . esc_html__( 'Add this shortcode to a page to list products that came back in stock:', 'stock-snapshot-for-woocommerce' ) . ' <code>[alg_wc_stock_snapshot_restocked days="7"]</code></p>';
			echo '<p class="wpf-shr-mute">' . esc_html__( 'Options: days (restocked in the last N days), min_stock_diff (smallest restock to show), columns, limit, orderby (name, date, last_restocked), order (ASC or DESC), new_stock="yes" (include products that are new in stock).', 'stock-snapshot-for-woocommerce' ) . '</p>';
			echo '</div></section>';
		}

		/*
		 * Tools.
		 */

		/**
		 * Tools screen.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		protected function view_tools() {
			$this->head( __( 'Tools', 'stock-snapshot-for-woocommerce' ) );
			$jobs  = $this->core()->jobs;
			$state = get_option( Alg_WC_Stock_Snapshot_Jobs::CHECK_OPTION, array() );
			$stats = $this->core()->log->stats();

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Stock check', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			if ( $jobs->check_running() ) {
				echo '<p data-progress="check">' . esc_html(
					sprintf(
						/* translators: %s: number of products checked. */
						_n( 'Checking now: %s product done.', 'Checking now: %s products done.', (int) $state['items'], 'stock-snapshot-for-woocommerce' ),
						number_format_i18n( (int) $state['items'] )
					)
				) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'Compare every product with its last recorded stock now, and record what changed.', 'stock-snapshot-for-woocommerce' ) . '</p>';
				echo '<a class="wpf-shr-btn primary" href="' . esc_url( $this->admin->post_url( 'check' ) ) . '">' . esc_html__( 'Run a stock check now', 'stock-snapshot-for-woocommerce' ) . '</a>';
			}
			echo '</div></section>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Storage', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: number of rows. */
					_n( '%s change recorded.', '%s changes recorded.', $stats['rows'], 'stock-snapshot-for-woocommerce' ),
					number_format_i18n( $stats['rows'] )
				)
			);
			if ( $stats['oldest'] ) {
				/* translators: %s: date. */
				echo ' ' . esc_html( sprintf( __( 'Oldest: %s.', 'stock-snapshot-for-woocommerce' ), Alg_WC_Stock_Snapshot_Admin::when( $stats['oldest'] ) ) );
			}
			echo '</p>';
			global $wpdb;
			$legacy = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_alg_wc_stock_snapshot'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tools screen count.
			if ( $legacy && ! $jobs->import_needed() ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: number of products. */
						_n( 'The old copy of your history (version 2) is still stored on %s product. It is already in the new history; remove it to free space. Keep it if you might go back to version 2.', 'The old copy of your history (version 2) is still stored on %s products. It is already in the new history; remove it to free space. Keep it if you might go back to version 2.', $legacy, 'stock-snapshot-for-woocommerce' ),
						number_format_i18n( $legacy )
					)
				) . '</p>';
				echo '<a class="wpf-shr-btn secondary" href="' . esc_url( $this->admin->post_url( 'delete_legacy' ) ) . '">' . esc_html__( 'Remove the old copy', 'stock-snapshot-for-woocommerce' ) . '</a>';
			}
			echo '</div></section>';

			echo '<section class="wpf-shr-card"><div class="wpf-shr-card-head"><h2>' . esc_html__( 'Delete all history', 'stock-snapshot-for-woocommerce' ) . '</h2></div>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><div class="wpf-shr-card-body">';
			wp_nonce_field( 'alg_wc_stock_snapshot_delete' );
			echo '<input type="hidden" name="action" value="alg_wc_stock_snapshot_delete">';
			echo '<p>' . esc_html__( 'Removes every recorded change. Your products and their stock are not touched. Download a CSV from History first if you may need it.', 'stock-snapshot-for-woocommerce' ) . '</p>';
			echo '<label class="wpf-shr-inline-field">' . esc_html__( 'Type DELETE to confirm', 'stock-snapshot-for-woocommerce' ) . ' <input type="text" name="confirm" autocomplete="off"></label>';
			echo '</div><div class="wpf-shr-card-foot"><button class="wpf-shr-btn danger" type="submit">' . esc_html__( 'Delete all history', 'stock-snapshot-for-woocommerce' ) . '</button></div></form></section>';
		}
	}

endif;
