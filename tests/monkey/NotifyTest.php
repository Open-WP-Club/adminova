<?php
use Brain\Monkey\Functions;

final class NotifyTest extends MonkeyTestCase {
	private array $mails = array();
	private array $posts = array();
	private array $config = array();

	protected function setUp(): void {
		parent::setUp();
		$this->mails  = array();
		$this->posts  = array();
		$this->config = array();
		Functions\when( 'get_option' )->alias(
			fn( $k, $d = false ) => match ( $k ) {
				Adminova_Notify::OPTION => $this->config,
				'admin_email'           => 'owner@example.com',
				default                 => $d,
			}
		);
		Functions\when( 'wp_mail' )->alias(
			function ( $to, $subject, $body ) {
				$this->mails[] = array( $to, $subject, $body );
				return true;
			}
		);
		Functions\when( 'wp_remote_post' )->alias(
			function ( $url, $args ) {
				$this->posts[] = array( $url, $args );
				return array();
			}
		);
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wc_price' )->alias( fn( $v ) => '<b>' . $v . ' EUR</b>' );
	}

	private function freshOrder( $notified = '' ) {
		$o = $this->order(
			8,
			'shop_order',
			array(
				'get_meta'               => $notified,
				'get_order_number'       => '8',
				'get_billing_first_name' => 'Anna',
				'get_billing_last_name'  => '',
				'get_total'              => '9.00',
				'get_currency'           => 'EUR',
				'get_edit_order_url'     => 'http://x/o/8',
			)
		);
		Functions\when( 'wc_get_order' )->justReturn( $o );
		return $o;
	}

	public function test_emails_the_site_admin_by_default_and_marks_the_order(): void {
		$o = $this->freshOrder();
		$o->shouldReceive( 'update_meta_data' )->once()->with( '_adminova_notified', '1' );
		$o->shouldReceive( 'save' )->once();

		Adminova_Notify::send( 8 );

		$this->assertSame( 'owner@example.com', $this->mails[0][0] );
		$this->assertStringContainsString( 'New order #8 from Anna', $this->mails[0][2] );
		$this->assertStringContainsString( '9.00 EUR', $this->mails[0][2] );
		$this->assertSame( array(), $this->posts, 'no Telegram without a token' );
	}

	public function test_tells_only_once_per_order(): void {
		$o = $this->freshOrder( '1' );
		$o->shouldReceive( 'save' )->never();
		Adminova_Notify::send( 8 );
		$this->assertSame( array(), $this->mails );
	}

	public function test_uses_the_configured_address(): void {
		$this->config = array( 'email' => 'shop@example.com' );
		$this->freshOrder();
		Adminova_Notify::send( 8 );
		$this->assertSame( 'shop@example.com', $this->mails[0][0] );
	}

	public function test_sends_to_telegram_without_blocking_when_configured(): void {
		$token        = '123456789:AAEhBOweik6ad9r_QXMENQjcrOTcBdgpsAB';
		$this->config = array(
			'tg_token' => $token,
			'tg_chat'  => '-100123',
		);
		$this->freshOrder();
		Adminova_Notify::send( 8 );

		$this->assertSame( "https://api.telegram.org/bot$token/sendMessage", $this->posts[0][0] );
		$this->assertFalse( $this->posts[0][1]['blocking'] );
		$this->assertSame( '-100123', $this->posts[0][1]['body']['chat_id'] );
	}

	public function test_a_bad_token_never_reaches_the_http_layer(): void {
		$this->config = array(
			'tg_token' => 'evil.com/x@',
			'tg_chat'  => '-100123',
		);
		$this->freshOrder();
		Adminova_Notify::send( 8 );
		$this->assertSame( array(), $this->posts );
	}

	public function test_blank_token_field_keeps_the_saved_token(): void {
		$token        = '123456789:AAEhBOweik6ad9r_QXMENQjcrOTcBdgpsAB';
		$this->config = array( 'tg_token' => $token );
		$out          = Adminova_Notify::sanitize(
			array(
				'email'    => 'a@b.co',
				'tg_token' => '',
				'tg_chat'  => '12',
			)
		);
		$this->assertSame( $token, $out['tg_token'] );
		$this->assertSame( 'a@b.co', $out['email'] );
	}

	public function test_invalid_input_is_dropped_on_save(): void {
		$out = Adminova_Notify::sanitize(
			array(
				'email'    => 'not-an-email',
				'tg_token' => 'garbage',
				'tg_chat'  => 'abc',
			)
		);
		$this->assertSame( '', $out['email'] );
		$this->assertSame( '', $out['tg_token'] );
		$this->assertSame( '', $out['tg_chat'] );
		$this->assertSame( '', $out['slack_webhook'] );
	}

	public function test_slack_only_sends_to_valid_webhook_without_email(): void {
		$url = 'https://hooks.slack.com/services/T123/B123/Secret123';
		$this->config = array( 'channels' => array( 'slack' => true, 'email' => false ), 'slack_webhook' => $url );
		$this->freshOrder();
		Adminova_Notify::send( 8 );
		$this->assertSame( array(), $this->mails );
		$this->assertSame( $url, $this->posts[0][0] );
		$this->assertSame( 0, $this->posts[0][1]['redirection'] );
		$this->assertStringContainsString( 'New order #8', json_decode( $this->posts[0][1]['body'], true )['text'] );
	}

	public function test_no_channels_does_not_send_or_mark_the_order(): void {
		$this->config = array( 'channels' => array( 'email' => false, 'telegram' => false, 'slack' => false ) );
		$o = $this->freshOrder();
		$o->shouldReceive( 'save' )->never();
		Adminova_Notify::send( 8 );
		$this->assertSame( array(), $this->mails );
		$this->assertSame( array(), $this->posts );
	}

	public function test_webhook_validation_rejects_other_hosts_and_redirect_tricks(): void {
		$this->assertTrue( Adminova_Notify::valid_slack_webhook( 'https://hooks.slack.com/services/T1/B1/Secret' ) );
		foreach ( array( 'http://hooks.slack.com/services/T1/B1/Secret', 'https://hooks.slack.com.evil.test/services/T1/B1/Secret', 'https://hooks.slack.com/services/T1/B1/Secret?x=1', 'https://hooks.slack.com:443/services/T1/B1/Secret' ) as $url ) {
			$this->assertFalse( Adminova_Notify::valid_slack_webhook( $url ) );
		}
	}

	public function test_channel_choices_and_secrets_survive_sanitizing_twice(): void {
		$webhook = 'https://hooks.slack.com/services/T1/B1/Secret';
		$this->config = array( 'slack_webhook' => $webhook );
		$out = Adminova_Notify::sanitize( array( 'channels_present' => '1', 'channels' => array( 'slack' => '1' ), 'slack_webhook' => '' ) );
		$this->assertSame( $webhook, $out['slack_webhook'] );
		$this->assertSame( array( 'email' => false, 'telegram' => false, 'slack' => true ), $out['channels'] );
		$this->assertSame( $out, Adminova_Notify::sanitize( $out ) );
		$this->assertSame( '', Adminova_Notify::sanitize( array( 'slack_webhook' => '-' ) )['slack_webhook'] );
	}

	public function test_hooks_fire_on_paid_and_on_hold_orders(): void {
		Adminova_Notify::hooks();
		$this->assertTrue( has_action( 'woocommerce_order_status_processing', array( Adminova_Notify::class, 'send' ) ) !== false );
		$this->assertTrue( has_action( 'woocommerce_order_status_on-hold', array( Adminova_Notify::class, 'send' ) ) !== false );
	}
}
