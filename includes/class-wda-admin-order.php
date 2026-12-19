<?php
/**
 * Admin order screen: design preview, version history, review actions.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Admin_Order {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ) );
		add_action( 'admin_post_wda_review_action', array( __CLASS__, 'handle_review_action' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function enqueue_assets( $hook ) {
		$screen = get_current_screen();
		if ( $screen && ( false !== strpos( $screen->id, 'shop_order' ) || false !== strpos( $screen->id, 'wc-orders' ) ) ) {
			wp_enqueue_style( 'wda-admin', WDA_PLUGIN_URL . 'assets/css/admin.css', array(), WDA_VERSION );
		}
	}

	/**
	 * Register the metabox on both legacy and HPOS order screens.
	 */
	public static function add_metabox() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'wda-design-review',
				__( 'Design approval', 'woocommerce-design-approval' ),
				array( __CLASS__, 'render_metabox' ),
				$screen,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Resolve the order from the metabox context (post or HPOS order object).
	 *
	 * @param mixed $object Post or order object passed by WordPress.
	 * @return WC_Order|null
	 */
	private static function order_from_context( $object ) {
		if ( is_a( $object, 'WC_Order' ) ) {
			return $object;
		}
		if ( is_a( $object, 'WP_Post' ) ) {
			$order = wc_get_order( $object->ID );
			return $order ? $order : null;
		}
		return null;
	}

	/**
	 * Render designs, history, and review actions.
	 *
	 * @param mixed $object Post or order object.
	 */
	public static function render_metabox( $object ) {
		$order = self::order_from_context( $object );
		if ( ! $order ) {
			return;
		}
		$items    = WDA_Helpers::items_requiring_approval( $order );
		$versions = WDA_Helpers::get_design_versions( $order );
		if ( ! $items && ! $versions ) {
			echo '<p>' . esc_html__( 'No items in this order require design approval.', 'woocommerce-design-approval' ) . '</p>';
			return;
		}

		echo '<div class="wda-review">';
		foreach ( $items as $item ) {
			echo '<h4>' . esc_html( $item->get_name() ) . '</h4>';
			$item_versions = array_filter(
				$versions,
				function ( $version ) use ( $item ) {
					return (int) $version['item_id'] === (int) $item->get_id();
				}
			);
			if ( ! $item_versions ) {
				echo '<p><em>' . esc_html__( 'No design uploaded yet. The customer was emailed a secure upload link.', 'woocommerce-design-approval' ) . '</em></p>';
				continue;
			}
			echo '<ul class="wda-versions">';
			foreach ( $item_versions as $version ) {
				$url = wp_get_attachment_url( $version['attachment_id'] );
				echo '<li>';
				if ( wp_attachment_is_image( $version['attachment_id'] ) ) {
					echo wp_get_attachment_image( $version['attachment_id'], array( 120, 120 ), false, array( 'class' => 'wda-thumb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated img tag.
				}
				echo '<div>';
				/* translators: %d: design version number */
				echo '<strong>' . esc_html( sprintf( __( 'Version %d', 'woocommerce-design-approval' ), $version['version'] ) ) . '</strong> ';
				echo esc_html( $version['filename'] ) . '<br />';
				echo '<span class="wda-meta">' . esc_html( $version['uploaded_at'] ) . ' · ' . esc_html( $version['uploaded_by'] ) . '</span><br />';
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View full design', 'woocommerce-design-approval' ) . '</a>';
				}
				echo '</div></li>';
			}
			echo '</ul>';
		}

		$history = $order->get_meta( WDA_Helpers::META_HISTORY );
		if ( is_array( $history ) && $history ) {
			echo '<h4>' . esc_html__( 'Review history', 'woocommerce-design-approval' ) . '</h4><ul class="wda-history">';
			foreach ( array_reverse( $history ) as $entry ) {
				echo '<li><strong>' . esc_html( self::action_label( $entry['action'] ) ) . '</strong>';
				if ( ! empty( $entry['version'] ) ) {
					/* translators: %d: design version number */
					echo ' ' . esc_html( sprintf( __( '(version %d)', 'woocommerce-design-approval' ), $entry['version'] ) );
				}
				echo ' — ' . esc_html( $entry['user'] ) . ', ' . esc_html( $entry['at'] );
				if ( ! empty( $entry['note'] ) ) {
					echo '<br /><span class="wda-note">' . esc_html( $entry['note'] ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		if ( current_user_can( 'edit_shop_orders' ) && $versions ) {
			echo '<h4>' . esc_html__( 'Review decision', 'woocommerce-design-approval' ) . '</h4>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wda-actions">';
			wp_nonce_field( 'wda_review_' . $order->get_id() );
			echo '<input type="hidden" name="action" value="wda_review_action" />';
			echo '<input type="hidden" name="order_id" value="' . esc_attr( $order->get_id() ) . '" />';
			echo '<p><label for="wda-note">' . esc_html__( 'Note to customer (for revision request or rejection)', 'woocommerce-design-approval' ) . '</label><br />';
			echo '<textarea id="wda-note" name="wda_note" rows="3" class="widefat"></textarea></p>';
			echo '<p class="wda-buttons">';
			echo '<button type="submit" name="wda_decision" value="approve" class="button button-primary">' . esc_html__( 'Approve design', 'woocommerce-design-approval' ) . '</button> ';
			echo '<button type="submit" name="wda_decision" value="revision" class="button">' . esc_html__( 'Request revision', 'woocommerce-design-approval' ) . '</button> ';
			echo '<button type="submit" name="wda_decision" value="reject" class="button wda-reject">' . esc_html__( 'Reject & cancel order', 'woocommerce-design-approval' ) . '</button>';
			echo '</p></form>';
		}
		echo '</div>';
	}

	/**
	 * Human label for a history action key.
	 *
	 * @param string $action Action key.
	 * @return string
	 */
	private static function action_label( $action ) {
		$labels = array(
			'uploaded'           => __( 'Design uploaded', 'woocommerce-design-approval' ),
			'approved'           => __( 'Design approved', 'woocommerce-design-approval' ),
			'revision_requested' => __( 'Revision requested', 'woocommerce-design-approval' ),
			'rejected'           => __( 'Design rejected', 'woocommerce-design-approval' ),
			'upload_link_sent'   => __( 'Upload link emailed to customer', 'woocommerce-design-approval' ),
		);
		return $labels[ $action ] ?? $action;
	}

	/**
	 * Handle Approve / Request revision / Reject from the metabox.
	 */
	public static function handle_review_action() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( ! $order_id || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to review designs.', 'woocommerce-design-approval' ) );
		}
		check_admin_referer( 'wda_review_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'woocommerce-design-approval' ) );
		}
		$decision = isset( $_POST['wda_decision'] ) ? sanitize_key( wp_unslash( $_POST['wda_decision'] ) ) : '';
		$note     = isset( $_POST['wda_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wda_note'] ) ) : '';
		$versions = WDA_Helpers::get_design_versions( $order );
		$latest   = $versions ? (int) end( $versions )['version'] : 0;

		switch ( $decision ) {
			case 'approve':
				WDA_Helpers::clear_revision_token( $order );
				$order->update_meta_data( '_wda_review_completed', 1 );
				$order->save();
				$order->update_status( WDA_Helpers::STATUS_APPROVED, __( 'Design approved by store.', 'woocommerce-design-approval' ) );
				WDA_Helpers::add_history( $order, 'approved', $note, $latest );
				WDA_Emails::design_approved( $order );
				break;
			case 'revision':
				$order->delete_meta_data( '_wda_review_completed' );
				$order->save();
				$order->update_status( WDA_Helpers::STATUS_REVISION, __( 'Design revision requested.', 'woocommerce-design-approval' ) );
				WDA_Helpers::add_history( $order, 'revision_requested', $note, $latest );
				$link = WDA_Helpers::create_revision_link( $order );
				WDA_Emails::revision_requested( $order, $note, $link );
				break;
			case 'reject':
				WDA_Helpers::clear_revision_token( $order );
				$order->update_meta_data( '_wda_review_completed', 1 );
				$order->save();
				$order->update_status( 'cancelled', __( 'Design rejected by store.', 'woocommerce-design-approval' ) );
				WDA_Helpers::add_history( $order, 'rejected', $note, $latest );
				WDA_Emails::design_rejected( $order, $note );
				break;
			default:
				wp_die( esc_html__( 'Unknown review decision.', 'woocommerce-design-approval' ) );
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}
}
