<?php
defined( 'ABSPATH' ) || exit;

// Send new-order notifications to the channels selected by the site administrator.
class Adminova_Notify {
	const OPTION = 'adminova_notify';

	public static function hooks(): void {
		add_action( 'woocommerce_order_status_processing', array( self::class, 'send' ) );
		add_action( 'woocommerce_order_status_on-hold', array( self::class, 'send' ) );
	}

	public static function valid_token( $v ): bool {
		return is_string( $v ) && 1 === preg_match( '/^\d{6,12}:[A-Za-z0-9_-]{30,50}$/', $v );
	}

	public static function valid_chat( $v ): bool {
		return is_string( $v ) && 1 === preg_match( '/^-?\d{1,20}$/', $v );
	}

	public static function valid_slack_webhook( $v ): bool {
		return is_string( $v ) && 1 === preg_match( '~^https://hooks\.slack\.com/services/[A-Za-z0-9]+/[A-Za-z0-9]+/[A-Za-z0-9]+$~D', $v );
	}

	// Existing installations sent email by default and Telegram when configured.
	public static function config(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$cfg   = wp_parse_args(
			$saved,
			array(
				'email'         => '',
				'tg_token'      => '',
				'tg_chat'       => '',
				'slack_webhook' => '',
			)
		);
		if ( ! isset( $saved['channels'] ) || ! is_array( $saved['channels'] ) ) {
			$cfg['channels'] = array(
				'email'    => true,
				'telegram' => self::valid_token( $cfg['tg_token'] ) && self::valid_chat( $cfg['tg_chat'] ),
				'slack'    => false,
			);
		}
		return $cfg;
	}

	public static function message( string $number, string $name, string $total, string $url ): string {
		return sprintf( "New order #%s from %s\nTotal: %s\n%s", $number, $name, $total, $url );
	}

	public static function send( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_adminova_notified' ) ) {
			return; // status can flip back and forth; tell once per order
		}
		$cfg      = self::config();
		$channels = $cfg['channels'];
		$email    = ! empty( $channels['email'] );
		$telegram = ! empty( $channels['telegram'] ) && self::valid_token( $cfg['tg_token'] ) && self::valid_chat( $cfg['tg_chat'] );
		$slack    = ! empty( $channels['slack'] ) && self::valid_slack_webhook( $cfg['slack_webhook'] );
		if ( ! $email && ! $telegram && ! $slack ) {
			return;
		}
		$order->update_meta_data( '_adminova_notified', '1' );
		$order->save();

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$msg  = self::message(
			$order->get_order_number(),
			$name ? $name : __( 'Guest', 'adminova' ),
			html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ) ),
			$order->get_edit_order_url()
		);
		if ( $email ) {
			wp_mail( $cfg['email'] ? $cfg['email'] : get_option( 'admin_email' ), 'New order #' . $order->get_order_number(), $msg );
		}
		if ( $telegram ) {
			// fixed host; the token is validated above so it can't redirect the request elsewhere
			wp_remote_post(
				'https://api.telegram.org/bot' . $cfg['tg_token'] . '/sendMessage',
				array(
					'body'     => array(
						'chat_id' => $cfg['tg_chat'],
						'text'    => $msg,
					),
					'timeout'  => 5,
					'blocking' => false,
				)
			);
		}
		if ( $slack ) {
			wp_remote_post(
				$cfg['slack_webhook'],
				array(
					'headers'     => array( 'Content-Type' => 'application/json' ),
					'body'        => wp_json_encode(
						array(
							'text'   => $msg,
							'mrkdwn' => false,
						)
					),
					'timeout'     => 5,
					'blocking'    => false,
					'redirection' => 0,
				)
			);
		}
	}

	public static function register_settings(): void {
		register_setting(
			'adminova',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
		add_action( 'adminova_settings_fields', array( self::class, 'fields' ) );
	}

	public static function sanitize( $in ): array {
		$in       = is_array( $in ) ? $in : array();
		$old      = self::config();
		$tok      = isset( $in['tg_token'] ) && is_string( $in['tg_token'] ) ? trim( $in['tg_token'] ) : '';
		$webhook  = isset( $in['slack_webhook'] ) && is_string( $in['slack_webhook'] ) ? trim( $in['slack_webhook'] ) : '';
		$channels = isset( $in['channels_present'] ) || isset( $in['channels'] ) ? ( $in['channels'] ?? array() ) : $old['channels'];
		$channels = is_array( $channels ) ? $channels : array();
		return array(
			'email'         => sanitize_email( $in['email'] ?? '' ),
			'tg_token'      => '' === $tok ? $old['tg_token'] : ( self::valid_token( $tok ) ? $tok : '' ),
			'tg_chat'       => self::valid_chat( $in['tg_chat'] ?? '' ) ? $in['tg_chat'] : '',
			'slack_webhook' => '' === $webhook ? $old['slack_webhook'] : ( self::valid_slack_webhook( $webhook ) ? $webhook : '' ),
			'channels'      => array(
				'email'    => ! empty( $channels['email'] ),
				'telegram' => ! empty( $channels['telegram'] ),
				'slack'    => ! empty( $channels['slack'] ),
			),
		);
	}

	public static function fields(): void {
		$cfg = self::config();
		echo '<tr><th scope="row">' . esc_html__( 'Delivery channels', 'adminova' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Delivery channels', 'adminova' ) . '</legend>';
		echo '<input type="hidden" name="adminova_notify[channels_present]" value="1">';
		foreach ( array(
			'email'    => __( 'Email', 'adminova' ),
			'telegram' => __( 'Telegram', 'adminova' ),
			'slack'    => __( 'Slack', 'adminova' ),
		) as $slug => $label ) {
			printf( '<label class="adminova-notify-channel"><input type="checkbox" name="adminova_notify[channels][%1$s]" value="1" %2$s> %3$s</label>', esc_attr( $slug ), checked( ! empty( $cfg['channels'][ $slug ] ), true, false ), esc_html( $label ) );
		}
		echo '<p class="description">' . esc_html__( 'Choose where new-order notifications are sent. Enable the notification feature above and configure each selected channel below.', 'adminova' ) . '</p></fieldset></td></tr>';
		printf(
			'<tr><th scope="row"><label for="adminova-notify-email">%1$s</label></th><td><input id="adminova-notify-email" type="email" name="adminova_notify[email]" value="%2$s" class="regular-text" placeholder="%3$s"><p class="description">%4$s</p></td></tr>'
			. '<tr><th scope="row"><label for="adminova-notify-token">%5$s</label></th><td><input id="adminova-notify-token" type="password" name="adminova_notify[tg_token]" class="regular-text" autocomplete="off" placeholder="%6$s"><p class="description">%7$s</p></td></tr>'
			. '<tr><th scope="row"><label for="adminova-notify-chat">%8$s</label></th><td><input id="adminova-notify-chat" type="text" name="adminova_notify[tg_chat]" value="%9$s" class="regular-text"></td></tr>'
			. '<tr><th scope="row"><label for="adminova-notify-slack">%10$s</label></th><td><input id="adminova-notify-slack" type="password" name="adminova_notify[slack_webhook]" class="regular-text" autocomplete="off" placeholder="%11$s"><p class="description">%12$s</p></td></tr>',
			esc_html__( 'New-order email to', 'adminova' ),
			esc_attr( $cfg['email'] ),
			esc_attr( get_option( 'admin_email' ) ),
			esc_html__( 'Leave blank to use the site administrator email.', 'adminova' ),
			esc_html__( 'Telegram bot token', 'adminova' ),
			esc_attr( $cfg['tg_token'] ? __( 'Saved (leave blank to keep)', 'adminova' ) : '' ),
			esc_html__( 'Leave blank to keep the saved token; enter - to clear it.', 'adminova' ),
			esc_html__( 'Telegram chat ID', 'adminova' ),
			esc_attr( $cfg['tg_chat'] ),
			esc_html__( 'Slack incoming webhook URL', 'adminova' ),
			esc_attr( $cfg['slack_webhook'] ? __( 'Saved (leave blank to keep)', 'adminova' ) : 'https://hooks.slack.com/services/…' ),
			esc_html__( 'Create an incoming webhook for your Slack channel. Leave blank to keep it; enter - to clear it.', 'adminova' )
		);
	}
}
