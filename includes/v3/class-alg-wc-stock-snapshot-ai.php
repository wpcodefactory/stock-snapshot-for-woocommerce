<?php
/**
 * Stock History & Reports for WooCommerce - AI on WPFactory AI credits (free and Pro alike)
 *
 * - "Ask about your stock" on Overview: a question answered from the store's stock numbers.
 * - "Explain with AI" on one product's history: what happened, and how many to reorder.
 * Nothing is sent until an administrator connects the site on WPFactory > AI Credits. Answers are suggestions; AI never
 * changes stock.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_AI' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_AI class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_AI {

		/**
		 * Product id on the WPFactory AI server.
		 */
		const PRODUCT = 'stock-history';

		/**
		 * Hooks.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'register_product' ), 5 );
			add_action( 'alg_wc_stock_snapshot_header_right', array( __CLASS__, 'pill' ) );
			add_action( 'alg_wc_stock_snapshot_overview_side_top', array( __CLASS__, 'ask_card' ) );
			add_action( 'alg_wc_stock_snapshot_history_product', array( __CLASS__, 'product_card' ), 10, 2 );
			add_action( 'admin_post_alg_wc_stock_snapshot_ai_ask', array( __CLASS__, 'handle_ask' ) );
			add_action( 'admin_post_alg_wc_stock_snapshot_ai_product', array( __CLASS__, 'handle_product' ) );
		}

		/**
		 * The library, when loaded.
		 *
		 * @return object|null
		 */
		public static function lib() {
			return function_exists( 'wpfactory_ai' ) ? wpfactory_ai() : null;
		}

		/**
		 * Show on the AI Credits screen.
		 */
		public static function register_product() {
			if ( self::lib() ) {
				self::lib()->register_product( self::PRODUCT, array( 'name' => __( 'Stock History', 'stock-snapshot-for-woocommerce' ) ) );
			}
		}

		/**
		 * Whether AI can answer now.
		 *
		 * @return bool
		 */
		public static function ready() {
			return has_filter( 'alg_wc_stock_snapshot_ai_response' ) || ( self::lib() && self::lib()->is_connected() );
		}

		/**
		 * Credits pill in the header.
		 */
		public static function pill() {
			if ( self::lib() && self::lib()->is_connected() ) {
				echo '<div class="wpf-shr-pill">' . wp_kses_post( self::lib()->pill( self::PRODUCT ) ) . '</div>';
			}
		}

		/**
		 * Sparkle icon.
		 *
		 * @return string
		 */
		protected static function icon() {
			return '<svg class="wpf-shr-spark" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2l1.9 5.6L19.5 9.5l-5.6 1.9L12 17l-1.9-5.6L4.5 9.5l5.6-1.9L12 2zm7 12l.9 2.6 2.6.9-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9L19 14z"/></svg>';
		}

		/**
		 * Tags allowed in the icon.
		 *
		 * @return array
		 */
		protected static function icon_html() {
			return array(
				'svg'  => array(
					'class'       => true,
					'width'       => true,
					'height'      => true,
					'viewbox'     => true,
					'aria-hidden' => true,
				),
				'path' => array(
					'fill' => true,
					'd'    => true,
				),
			);
		}

		/**
		 * Submit button with the cost, or a "Turn on AI" link.
		 *
		 * @param string $label   Label.
		 * @param int    $credits Estimated credits.
		 */
		protected static function submit( $label, $credits ) {
			/* translators: %s: number of credits. */
			$cost = sprintf( _n( 'about %s credit', 'about %s credits', $credits, 'stock-snapshot-for-woocommerce' ), number_format_i18n( $credits ) );
			echo '<button class="wpf-shr-btn secondary wpf-shr-ai" type="submit">' . wp_kses( self::icon(), self::icon_html() ) . esc_html( $label ) . '<span class="wpf-shr-sub-inline">' . esc_html( $cost ) . '</span></button>';
		}

		/**
		 * "Turn on AI" link (not connected).
		 *
		 * @param string $label Label.
		 */
		protected static function turn_on( $label ) {
			$url = self::lib() ? self::lib()->admin_url() : '';
			if ( $url ) {
				echo '<a class="wpf-shr-btn secondary wpf-shr-ai" href="' . esc_url( $url ) . '">' . wp_kses( self::icon(), self::icon_html() ) . esc_html( $label ) . '<span class="wpf-shr-sub-inline">' . esc_html__( 'Turn on AI', 'stock-snapshot-for-woocommerce' ) . '</span></a>';
			}
		}

		/*
		 * Calls.
		 */

		/**
		 * One call with one tool. Returns array( input, request_id ) or WP_Error.
		 *
		 * @param string $task       Task (shows in usage).
		 * @param int    $max_tokens Most output tokens.
		 * @param string $system     System prompt.
		 * @param string $user       User message.
		 * @param string $tool       Tool name.
		 * @param array  $schema     Tool input schema.
		 *
		 * @return array|WP_Error
		 */
		public static function ask( $task, $max_tokens, $system, $user, $tool, $schema ) {
			/**
			 * Model for a task (Haiku by default; Sonnet takes no forced tool, see below).
			 *
			 * @param string $model Model.
			 * @param string $task  Task.
			 */
			$model = (string) apply_filters( 'alg_wc_stock_snapshot_ai_model', 'claude-haiku-5-5', $task );
			$body  = array(
				'model'       => $model,
				'max_tokens'  => (int) $max_tokens,
				'system'      => $system . ' Answer only by calling the ' . $tool . ' tool, exactly once, with no other text.',
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => $user,
					),
				),
				'tools'       => array(
					array(
						'name'         => $tool,
						'description'  => 'Save the answer.',
						'input_schema' => $schema,
					),
				),
				'tool_choice' => array(
					'type' => 'tool',
					'name' => $tool,
				),
			);
			if ( false === strpos( $model, 'haiku' ) ) {
				// Sonnet 5.5 refuses a forced tool and "thinking disabled" (AI server README): let it choose, strict tool.
				$body['tool_choice']        = array( 'type' => 'auto' );
				$body['tools'][0]['strict'] = true;
				$body['thinking']           = array( 'type' => 'between_tools' );
			}
			/**
			 * Answer an AI call instead of WPFactory AI (tests, own key). Return null to use credits, an Anthropic
			 * message array (with `content`), or WP_Error.
			 *
			 * @param null|array|WP_Error $answer Answer.
			 * @param array               $body   Anthropic Messages body.
			 * @param string              $task   Task.
			 */
			$pre = apply_filters( 'alg_wc_stock_snapshot_ai_response', null, $body, $task );
			if ( null !== $pre ) {
				if ( is_wp_error( $pre ) ) {
					return $pre;
				}
				$r = array(
					'message'    => isset( $pre['message'] ) ? $pre['message'] : $pre,
					'request_id' => '',
				);
			} else {
				$ai = self::lib();
				if ( ! $ai || ! $ai->is_connected() ) {
					return new WP_Error( 'alg_wc_ss_ai_off', __( 'Turn on AI first: connect this site on WPFactory > AI Credits.', 'stock-snapshot-for-woocommerce' ) );
				}
				$r = $ai->call( self::PRODUCT, $body, array( 'task' => $task ) );
				if ( is_wp_error( $r ) ) {
					if ( false !== stripos( $r->get_error_message(), 'X-WPFactory-Product' ) ) {
						return new WP_Error( 'alg_wc_ss_ai_unknown', __( 'WPFactory AI does not run Stock History tasks yet. Nothing was charged. Please try again later.', 'stock-snapshot-for-woocommerce' ) );
					}
					return $r; // Plain message from the library; nothing charged.
				}
			}
			$blocks = (array) ( isset( $r['message']['content'] ) ? $r['message']['content'] : array() );
			foreach ( $blocks as $block ) {
				if ( isset( $block['type'], $block['name'], $block['input'] ) && 'tool_use' === $block['type'] && $tool === $block['name'] ) {
					return array(
						'input'      => (array) $block['input'],
						'request_id' => (string) $r['request_id'],
					);
				}
			}
			self::refund( (string) $r['request_id'] );
			$stop = isset( $r['message']['stop_reason'] ) ? (string) $r['message']['stop_reason'] : '';
			if ( 'max_tokens' === $stop ) {
				return new WP_Error( 'alg_wc_ss_ai_long', __( 'The AI needed more room than this request allows, so nothing was charged. Try a shorter question.', 'stock-snapshot-for-woocommerce' ) );
			}
			return new WP_Error( 'alg_wc_ss_ai_empty', __( 'The AI answer was empty, so nothing was charged. Try again.', 'stock-snapshot-for-woocommerce' ) );
		}

		/**
		 * Refund a call that gave nothing usable.
		 *
		 * @param string $request_id Request id.
		 */
		public static function refund( $request_id ) {
			if ( $request_id && self::lib() ) {
				self::lib()->refund( $request_id );
			}
		}

		/**
		 * Guard for handlers.
		 *
		 * @param string $action Action.
		 */
		protected static function guard( $action ) {
			if ( ! current_user_can( Alg_WC_Stock_Snapshot_Reports::cap() ) ) {
				wp_die( esc_html__( 'You cannot use this screen.', 'stock-snapshot-for-woocommerce' ), 403 );
			}
			check_admin_referer( 'alg_wc_stock_snapshot_ai_' . $action );
		}

		/**
		 * Back to a screen.
		 *
		 * @param array  $args Query args.
		 * @param string $type Notice type ('' for none).
		 * @param string $text Notice.
		 */
		protected static function back( $args, $type = '', $text = '' ) {
			if ( $text ) {
				Alg_WC_Stock_Snapshot_Admin::flash( $type, $text );
			}
			wp_safe_redirect( add_query_arg( array_merge( array( 'page' => Alg_WC_Stock_Snapshot_Admin::PAGE ), $args ), admin_url( 'admin.php' ) ) );
			exit;
		}

		/**
		 * Saved answer of the current user.
		 *
		 * @param string $key Key.
		 *
		 * @return array|false
		 */
		protected static function saved( $key ) {
			return get_transient( 'alg_wc_stock_snapshot_ai_' . $key . '_' . get_current_user_id() );
		}

		/**
		 * Save an answer for the current user (one hour).
		 *
		 * @param string $key  Key.
		 * @param array  $data Data.
		 */
		protected static function save( $key, $data ) {
			set_transient( 'alg_wc_stock_snapshot_ai_' . $key . '_' . get_current_user_id(), $data, HOUR_IN_SECONDS );
		}

		/*
		 * Store numbers sent to the AI (stock data only, no customer data).
		 */

		/**
		 * Short product label.
		 *
		 * @param int $id Product.
		 *
		 * @return string
		 */
		protected static function label( $id ) {
			$i = Alg_WC_Stock_Snapshot_Reports::product_info( $id );
			return mb_substr( $i['name'], 0, 70 ) . ( '' !== $i['sku'] ? ' (SKU ' . mb_substr( $i['sku'], 0, 30 ) . ')' : '' );
		}

		/**
		 * Stock numbers of the store for a question.
		 *
		 * @return array
		 */
		public static function store_numbers() {
			$core    = alg_wc_stock_snapshot()->core;
			$rep     = $core->reports;
			$from    = Alg_WC_Stock_Snapshot_Reports::day( 29 );
			$to      = Alg_WC_Stock_Snapshot_Reports::day( 0 );
			$prev    = $rep->summary( Alg_WC_Stock_Snapshot_Reports::day( 59 ), Alg_WC_Stock_Snapshot_Reports::day( 30 ) );
			$sum     = $rep->summary( $from, $to );
			$labels  = Alg_WC_Stock_Snapshot_Reports::source_labels();
			$sources = array();
			foreach ( $sum['by_source'] as $src => $t ) {
				$sources[ isset( $labels[ $src ] ) ? $labels[ $src ] : $src ] = array(
					'units_in'  => $t['in'],
					'units_out' => $t['out'],
					'changes'   => $t['rows'],
				);
			}
			$daily = array();
			foreach ( $rep->daily( $from, $to ) as $d => $v ) {
				$daily[] = array( $d, (float) $v['in'], (float) $v['out'] );
			}
			$top = array();
			foreach ( $rep->top_out( $from, $to, 15 ) as $r ) {
				$top[] = array(
					'product'      => self::label( (int) $r['product_id'] ),
					'units_sold'   => (float) $r['sold'],
					'units_out'    => (float) $r['removed'],
				);
			}
			$out = array();
			foreach ( $rep->out_of_stock( 20 ) as $r ) {
				$out[] = array(
					'product'   => self::label( (int) $r['product_id'] ),
					'out_since' => $r['since_gmt'] ? get_date_from_gmt( $r['since_gmt'], 'Y-m-d' ) : 'unknown',
				);
			}
			$running = array();
			foreach ( $rep->running_out( (int) get_option( 'alg_wc_stock_snapshot_low_days', 30 ), 20 ) as $r ) {
				$running[] = array(
					'product'      => self::label( (int) $r['product_id'] ),
					'stock'        => (float) $r['stock'],
					'sold_per_day' => round( (float) $r['per_day'], 2 ),
					'days_left'    => round( (float) $r['days_left'], 1 ),
				);
			}
			$restocked = array();
			foreach ( $rep->restocked( $from, $to, 15 ) as $r ) {
				$restocked[] = array(
					'product'     => self::label( (int) $r['product_id'] ),
					'units_added' => (float) $r['added'],
					'last'        => get_date_from_gmt( $r['last_gmt'], 'Y-m-d' ),
				);
			}
			return array(
				'store'                     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'today'                     => $to,
				'last_30_days'              => array(
					'units_sold'              => $sum['sold'],
					'units_back_from_returns' => $sum['returned'],
					'units_added'             => $sum['added'],
					'units_removed_by_hand'   => $sum['removed'],
					'products_changed'        => $sum['products'],
				),
				'previous_30_days'          => array(
					'units_sold'  => $prev['sold'],
					'units_added' => $prev['added'],
				),
				'by_reason_last_30_days'    => $sources,
				'daily_in_out'              => $daily,
				'best_sellers_last_30_days' => $top,
				'out_of_stock_now'          => $out,
				'running_out'               => $running,
				'restocked_last_30_days'    => $restocked,
			);
		}

		/**
		 * Numbers of one product.
		 *
		 * @param int $product_id Product.
		 *
		 * @return array
		 */
		public static function product_numbers( $product_id ) {
			$core    = alg_wc_stock_snapshot()->core;
			$rep     = $core->reports;
			$product = wc_get_product( $product_id );
			$weeks   = array();
			for ( $w = 15; $w >= 0; $w-- ) {
				$from  = Alg_WC_Stock_Snapshot_Reports::day( $w * 7 + 6 );
				$to    = Alg_WC_Stock_Snapshot_Reports::day( $w * 7 );
				$b     = Alg_WC_Stock_Snapshot_Reports::bounds( $from, $to );
				$by    = $core->log->totals_by_source( array_merge( $b, array( 'product_id' => $product_id ) ) );
				$sold  = 0;
				$added = 0;
				$other = 0;
				foreach ( $by as $src => $t ) {
					if ( in_array( $src, array( 'order', 'order_edit' ), true ) ) {
						$sold += $t['out'] - $t['in'];
					} elseif ( in_array( $src, Alg_WC_Stock_Snapshot_Reports::RESTOCK_SOURCES, true ) ) {
						$added += $t['in'];
						$other += $t['out'];
					} else {
						$added += $t['in'];
					}
				}
				$weeks[] = array(
					'week_ending'        => $to,
					'units_sold'         => $sold,
					'units_added'        => $added,
					'units_removed_else' => $other,
				);
			}
			$recent = $core->log->query(
				array(
					'product_id' => $product_id,
					'per_page'   => 25,
				),
				false
			);
			$labels = Alg_WC_Stock_Snapshot_Reports::source_labels();
			$rows   = array();
			foreach ( array_reverse( $recent['rows'] ) as $r ) {
				$rows[] = array(
					get_date_from_gmt( $r['created_gmt'], 'Y-m-d' ),
					null === $r['change_qty'] ? null : (float) $r['change_qty'],
					null === $r['stock_after'] ? null : (float) $r['stock_after'],
					isset( $labels[ $r['source'] ] ) ? $labels[ $r['source'] ] : $r['source'],
					mb_substr( (string) $r['note'], 0, 60 ),
				);
			}
			return array(
				'product'                => self::label( $product_id ),
				'today'                  => Alg_WC_Stock_Snapshot_Reports::day( 0 ),
				'stock_now'              => ( $product && $product->managing_stock() ) ? (float) $product->get_stock_quantity() : null,
				'low_stock_level'        => $product ? (int) wc_get_low_stock_amount( $product ) : null,
				'days_out_of_stock_90'   => round( $rep->days_out( $product_id, Alg_WC_Stock_Snapshot_Reports::day( 89 ), Alg_WC_Stock_Snapshot_Reports::day( 0 ) ), 1 ),
				'weeks_oldest_first'     => $weeks,
				'last_changes'           => $rows,
				'last_changes_columns'   => array( 'date', 'change', 'stock_after', 'reason', 'note' ),
			);
		}

		/*
		 * 1. Ask about your stock.
		 */

		/**
		 * Card on Overview.
		 */
		public static function ask_card() {
			$saved = self::saved( 'ask' );
			echo '<section class="wpf-shr-card wpf-shr-ai-card"><div class="wpf-shr-card-head"><h2>' . wp_kses( self::icon(), self::icon_html() ) . ' ' . esc_html__( 'Ask about your stock', 'stock-snapshot-for-woocommerce' ) . '</h2></div><div class="wpf-shr-card-body">';
			if ( $saved ) {
				echo '<div class="wpf-shr-answer"><p class="q">' . esc_html( $saved['question'] ) . '</p><p>' . esc_html( $saved['answer'] ) . '</p>';
				if ( ! empty( $saved['points'] ) ) {
					echo '<ul>';
					foreach ( $saved['points'] as $p ) {
						echo '<li>' . esc_html( $p ) . '</li>';
					}
					echo '</ul>';
				}
				echo '<p class="wpf-shr-mute">' . esc_html__( 'Written by AI from your stock numbers. Check before you act on it.', 'stock-snapshot-for-woocommerce' ) . '</p></div>';
			}
			if ( ! self::ready() ) {
				echo '<p>' . esc_html__( 'Ask a question in your own words, for example what to reorder this week, and get an answer from your stock history.', 'stock-snapshot-for-woocommerce' ) . '</p>';
				self::turn_on( __( 'Ask AI', 'stock-snapshot-for-woocommerce' ) );
				echo '</div></section>';
				return;
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'alg_wc_stock_snapshot_ai_ask' );
			echo '<input type="hidden" name="action" value="alg_wc_stock_snapshot_ai_ask">';
			echo '<label class="screen-reader-text" for="alg-wc-ss-ai-q">' . esc_html__( 'Your question', 'stock-snapshot-for-woocommerce' ) . '</label>';
			echo '<textarea id="alg-wc-ss-ai-q" name="question" rows="3" maxlength="300" class="wpf-shr-ai-q" placeholder="' . esc_attr__( 'For example: What should I reorder this week?', 'stock-snapshot-for-woocommerce' ) . '"></textarea>';
			echo '<div class="wpf-shr-ai-row">';
			self::submit( __( 'Ask AI', 'stock-snapshot-for-woocommerce' ), 2 );
			echo '</div></form></div></section>';
		}

		/**
		 * Answer a question.
		 */
		public static function handle_ask() {
			self::guard( 'ask' );
			$q = isset( $_POST['question'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['question'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
			$q = mb_substr( $q, 0, 300 );
			if ( '' === $q ) {
				self::back( array( 'tab' => 'overview' ), 'warn', __( 'Type a question first.', 'stock-snapshot-for-woocommerce' ) );
			}
			$res = self::ask(
				'ask',
				900,
				'You answer questions from the owner of a small online shop about their stock, using only the stock numbers given (units, not money). Answer in plain words, at most 120 words, in the language of the question. Name products and numbers from the data. If the data cannot answer the question, say so and say which screen of the plugin shows more (History, Stock on dates, Low stock). Never invent products, prices, suppliers, dates or reasons that are not in the data. Give up to 5 short points the owner can act on.',
				wp_json_encode(
					array(
						'question' => $q,
						'data'     => self::store_numbers(),
					)
				),
				'save_answer',
				array(
					'type'       => 'object',
					'properties' => array(
						'answer' => array( 'type' => 'string' ),
						'points' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'answer', 'points' ),
				)
			);
			if ( is_wp_error( $res ) ) {
				self::back( array( 'tab' => 'overview' ), 'bad', $res->get_error_message() );
			}
			$answer = isset( $res['input']['answer'] ) ? sanitize_textarea_field( (string) $res['input']['answer'] ) : '';
			if ( '' === trim( $answer ) ) {
				self::refund( $res['request_id'] );
				self::back( array( 'tab' => 'overview' ), 'bad', __( 'The AI answer was empty, so nothing was charged. Try again.', 'stock-snapshot-for-woocommerce' ) );
			}
			$points = array();
			foreach ( array_slice( (array) ( isset( $res['input']['points'] ) ? $res['input']['points'] : array() ), 0, 5 ) as $p ) {
				if ( is_string( $p ) && '' !== trim( $p ) ) {
					$points[] = sanitize_text_field( $p );
				}
			}
			self::save(
				'ask',
				array(
					'question' => $q,
					'answer'   => $answer,
					'points'   => $points,
				)
			);
			self::back( array( 'tab' => 'overview' ) );
		}

		/*
		 * 2. Explain one product.
		 */

		/**
		 * Card on one product's history.
		 *
		 * @param int                           $product_id Product.
		 * @param Alg_WC_Stock_Snapshot_Screens $screens    Screens.
		 */
		public static function product_card( $product_id, $screens = null ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || $product->is_type( 'variable' ) ) {
				return;
			}
			$saved = self::saved( 'product_' . $product_id );
			echo '<section class="wpf-shr-card wpf-shr-ai-card"><div class="wpf-shr-card-body">';
			if ( $saved ) {
				echo '<div class="wpf-shr-answer"><p><strong>' . esc_html( $saved['summary'] ) . '</strong></p>';
				if ( ! empty( $saved['findings'] ) ) {
					echo '<ul>';
					foreach ( $saved['findings'] as $f ) {
						echo '<li>' . esc_html( $f ) . '</li>';
					}
					echo '</ul>';
				}
				if ( $saved['reorder'] > 0 ) {
					/* translators: 1: quantity, 2: reason. */
					echo '<p>' . esc_html( sprintf( _n( 'Suggested reorder: %1$s unit. %2$s', 'Suggested reorder: %1$s units. %2$s', $saved['reorder'], 'stock-snapshot-for-woocommerce' ), number_format_i18n( $saved['reorder'] ), $saved['reason'] ) ) . '</p>';
				} elseif ( '' !== $saved['reason'] ) {
					/* translators: %s: reason. */
					echo '<p>' . esc_html( sprintf( __( 'No reorder needed now. %s', 'stock-snapshot-for-woocommerce' ), $saved['reason'] ) ) . '</p>';
				}
				echo '<p class="wpf-shr-mute">' . esc_html__( 'Written by AI from this product\'s history. Check before you act on it.', 'stock-snapshot-for-woocommerce' ) . '</p></div>';
			}
			if ( ! self::ready() ) {
				self::turn_on( __( 'Explain with AI', 'stock-snapshot-for-woocommerce' ) );
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'alg_wc_stock_snapshot_ai_product' );
				echo '<input type="hidden" name="action" value="alg_wc_stock_snapshot_ai_product"><input type="hidden" name="product" value="' . esc_attr( $product_id ) . '">';
				echo '<span class="wpf-shr-mute">' . esc_html__( 'What happened to this product, and how many to reorder.', 'stock-snapshot-for-woocommerce' ) . '</span> ';
				self::submit( $saved ? __( 'Explain again', 'stock-snapshot-for-woocommerce' ) : __( 'Explain with AI', 'stock-snapshot-for-woocommerce' ), 1 );
				echo '</form>';
			}
			echo '</div></section>';
		}

		/**
		 * Explain one product.
		 */
		public static function handle_product() {
			self::guard( 'product' );
			$id   = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
			$back = array(
				'tab'     => 'history',
				'product' => $id,
			);
			if ( ! $id || ! wc_get_product( $id ) ) {
				self::back( array( 'tab' => 'history' ), 'bad', __( 'Product not found.', 'stock-snapshot-for-woocommerce' ) );
			}
			$res = self::ask(
				'explain-product',
				600,
				'You explain the stock history of one product to the owner of a small online shop, using only the numbers given: units sold, added and removed per week for 16 weeks (oldest first), the last changes, days out of stock in the last 90 days, the stock now and the low stock level. Write a one-sentence summary, up to 4 short findings (sales trend, stock-outs, unusual removals or corrections), and a reorder quantity: what about 4 weeks of recent sales need, minus the stock now, as a whole number, 0 when no reorder is needed, with a reason of at most 20 words naming the numbers used. Use plain words in English. Never invent prices, suppliers, dates or causes that are not in the data.',
				wp_json_encode( self::product_numbers( $id ) ),
				'save_explanation',
				array(
					'type'       => 'object',
					'properties' => array(
						'summary'        => array( 'type' => 'string' ),
						'findings'       => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'reorder'        => array( 'type' => 'integer' ),
						'reorder_reason' => array( 'type' => 'string' ),
					),
					'required'   => array( 'summary', 'findings', 'reorder', 'reorder_reason' ),
				)
			);
			if ( is_wp_error( $res ) ) {
				self::back( $back, 'bad', $res->get_error_message() );
			}
			$summary = isset( $res['input']['summary'] ) ? sanitize_text_field( (string) $res['input']['summary'] ) : '';
			if ( '' === trim( $summary ) ) {
				self::refund( $res['request_id'] );
				self::back( $back, 'bad', __( 'The AI answer was empty, so nothing was charged. Try again.', 'stock-snapshot-for-woocommerce' ) );
			}
			$findings = array();
			foreach ( array_slice( (array) ( isset( $res['input']['findings'] ) ? $res['input']['findings'] : array() ), 0, 4 ) as $f ) {
				if ( is_string( $f ) && '' !== trim( $f ) ) {
					$findings[] = sanitize_text_field( $f );
				}
			}
			self::save(
				'product_' . $id,
				array(
					'summary'  => $summary,
					'findings' => $findings,
					'reorder'  => max( 0, (int) ( isset( $res['input']['reorder'] ) ? $res['input']['reorder'] : 0 ) ),
					'reason'   => isset( $res['input']['reorder_reason'] ) ? sanitize_text_field( (string) $res['input']['reorder_reason'] ) : '',
				)
			);
			self::back( $back );
		}
	}

endif;
