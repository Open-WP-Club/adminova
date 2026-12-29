<?php
defined( 'ABSPATH' ) || exit;

// Settings > Adminova: one checkbox per extra.
class Adminova_Settings {
	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_filter( 'plugin_action_links_adminova/adminova.php', array( self::class, 'links' ) );
	}

	private static function labels(): array {
		return array(
			'skin'      => array( __( 'Modern look (dark mode, accent colour)', 'adminova' ), __( 'Restyles the whole admin.', 'adminova' ) ),
			'palette'   => array( __( 'Quick search (Ctrl/Cmd+K)', 'adminova' ), __( 'Jump to pages, search orders and products.', 'adminova' ) ),
			'dashboard' => array( __( 'Dashboard overview', 'adminova' ), __( 'Sales, chart, latest orders, status links.', 'adminova' ) ),
			'shortcuts' => array( __( 'Orders menu in the top bar', 'adminova' ), __( 'Counts per status with links.', 'adminova' ) ),
			'alerts'    => array( __( 'New-order pop-up with sound', 'adminova' ), __( 'While an admin page is open.', 'adminova' ) ),
			'print'     => array( __( 'Print order slips (bulk action)', 'adminova' ), '' ),
			'export'    => array( __( 'Export orders to CSV (bulk action)', 'adminova' ), '' ),
			'filters'   => array( __( 'Saved order filters', 'adminova' ), __( 'Per user, shown above the orders list.', 'adminova' ) ),
			'notes'     => array( __( 'Quick order note on the dashboard', 'adminova' ), '' ),
			'restock'   => array( __( 'Restock button for low-stock products', 'adminova' ), '' ),
			'profit'    => array( __( 'Profit (needs cost prices on products)', 'adminova' ), __( 'Adds a Cost price field to products and a Profit tile.', 'adminova' ) ),
			'customers' => array( __( 'Customer history on the order screen', 'adminova' ), '' ),
			'notify'    => array( __( 'New-order notifications', 'adminova' ), __( 'Send new-order updates to the channels selected below.', 'adminova' ) ),
			'undo'      => array( __( 'Log and undo order status changes', 'adminova' ), '' ),
		);
	}

	public static function menu(): void {
		add_options_page( 'Adminova', 'Adminova', 'manage_options', 'adminova', array( self::class, 'render' ) );
	}

	public static function links( $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=adminova' ) ) . '">' . esc_html__( 'Settings', 'adminova' ) . '</a>' );
		return $links;
	}

	public static function register(): void {
		register_setting(
			'adminova',
			Adminova_Features::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Adminova_Features', 'sanitize' ),
				'default'           => Adminova_Features::DEFAULTS,
			)
		);
		Adminova_Notify::register_settings();
		register_setting(
			'adminova',
			'adminova_keep_data',
			array(
				'type'              => 'string',
				'sanitize_callback' => static fn( $value ): string => 'yes' === $value ? 'yes' : 'no',
				'default'           => 'no',
			)
		);
	}

	public static function render(): void {
		$labels = self::labels();
		$groups = array(
			array( __( 'Appearance and navigation', 'adminova' ), __( 'Choose how the admin looks and how you move around it.', 'adminova' ), array( 'skin', 'palette' ) ),
			array( __( 'Dashboard and store overview', 'adminova' ), __( 'Keep useful store information and actions close at hand.', 'adminova' ), array( 'dashboard', 'shortcuts', 'alerts', 'notes', 'restock', 'profit' ) ),
			array( __( 'Orders and customers', 'adminova' ), __( 'Tools for managing orders and customer information.', 'adminova' ), array( 'print', 'export', 'filters', 'customers', 'undo' ) ),
			array( __( 'Notifications', 'adminova' ), __( 'Choose whether to send messages when a new order arrives.', 'adminova' ), array( 'notify' ) ),
		);

		echo '<div class="wrap adminova-settings"><h1>' . esc_html__( 'Adminova settings', 'adminova' ) . '</h1>';
		echo '<p class="adminova-settings-intro">' . esc_html__( 'Choose the tools you want to use in your WordPress dashboard. Changes apply after you save.', 'adminova' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'adminova' );
		echo '<input type="hidden" name="adminova_features[_present]" value="1">';
		foreach ( $groups as $group ) {
			echo '<section class="adminova-settings-section">';
			printf( '<h2>%s</h2><p class="description">%s</p>', esc_html( $group[0] ), esc_html( $group[1] ) );
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $group[2] as $slug ) {
				$l = $labels[ $slug ];
				printf(
					'<tr><th scope="row">%1$s</th><td><label for="adminova-feature-%2$s"><input id="adminova-feature-%2$s" type="checkbox" name="%3$s[%2$s]" value="1" aria-label="%7$s" %4$s> <span>%5$s</span></label>%6$s</td></tr>',
					esc_html( $l[0] ),
					esc_attr( $slug ),
					esc_attr( Adminova_Features::OPTION ),
					checked( Adminova_Features::enabled( $slug ), true, false ),
					esc_html__( 'Enabled', 'adminova' ),
					$l[1] ? '<p class="description">' . esc_html( $l[1] ) . '</p>' : '',
					esc_attr( $l[0] )
				);
			}
			if ( in_array( 'notify', $group[2], true ) ) {
				do_action( 'adminova_settings_fields' );
			}
			echo '</tbody></table></section>';
		}
		echo '<section class="adminova-settings-section">';
		printf( '<h2>%s</h2>', esc_html__( 'Uninstall', 'adminova' ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row">%1$s</th><td><label for="adminova-keep-data"><input id="adminova-keep-data" type="checkbox" name="adminova_keep_data" value="yes" %2$s> <span>%3$s</span></label><p class="description">%4$s</p></td></tr>',
			esc_html__( 'Data', 'adminova' ),
			checked( 'yes', get_option( 'adminova_keep_data' ), false ),
			esc_html__( 'Keep data when the plugin is deleted', 'adminova' ),
			esc_html__( 'When unticked, deleting the plugin from the Plugins screen also removes its settings and data.', 'adminova' )
		);
		echo '</tbody></table></section>';
		submit_button();
		echo '</form>';
		do_action( 'adminova_settings_page' );
		echo '</div>';
	}
}
