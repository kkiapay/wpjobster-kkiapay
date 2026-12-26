<?php

/**
 * Plugin Name: WPJobster Kkiapay Gateway
 * Plugin URI: http://wpjobster.com/
 * Description: This plugin extends Jobster Theme to accept payments with kkiapay.
 * Author: Kkipay Developer Team ❤️
 * Author URI: https://app.kkiapay.me/
 * Version: 0.2.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 *
 * Copyright (c) 2016 WPJobster
 *
 */


if (!defined('ABSPATH')) {
	exit;
}


/**
 * Required minimums
 */
define('WPJOBSTER_KKIAPAY_MIN_PHP_VER', '7.4.0');


class WPJobster_Kkiapay_Loader
{

	/**
	 * @var Singleton The reference the *Singleton* instance of this class
	 */
	private static $instance;
	public $priority, $unique_slug;


	/**
	 * Returns the *Singleton* instance of this class.
	 *
	 * @return Singleton The *Singleton* instance.
	 */
	public static function get_instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}


	/**
	 * Notices (array)
	 * @var array
	 */
	public $notices = array();


	/**
	 * Protected constructor to prevent creating a new instance of the
	 * *Singleton* via the `new` operator from outside of this class.
	 */
	protected function __construct()
	{
		$this->priority = 1211;           // 100, 200, 300 [...] are reserved
		$this->unique_slug = 'kkiapay';    // this needs to be unique

		add_action('admin_init',       array($this, 'check_environment'));
		add_action('admin_notices',    array($this, 'admin_notices'), 15);
		add_action('plugins_loaded',   array($this, 'init_gateways'), 0);
		add_filter(
			'plugin_action_links_' . plugin_basename(__FILE__),
			array($this, 'plugin_action_links')
		);

		add_action(
			'wpjobster_taketo_' . $this->unique_slug . '_gateway',
			array($this, 'taketogateway_function'),
			10,
			2
		);
		add_action(
			'wpjobster_processafter_' . $this->unique_slug . '_gateway',
			array($this, 'processgateway_function'),
			10,
			2
		);
		add_filter(
			'wpj_payment_response_accepted_params',
			array($this, 'add_gateway_param_accepted_uri_params')
		);

		// use this filter if your gateway works with a specific currency only
		add_filter(
			'wpjobster_take_allowed_currency_' . $this->unique_slug,
			array($this, 'get_gateway_currency')
		);

		if (isset($_POST['wpjobster_save_' . $this->unique_slug])) {
			add_action('wpjobster_payment_methods_action', array($this, 'save_gateway'), 11);
		}

	}



	/*
	 * Define the gateways default currency if any
	 */
	function get_gateway_currency($currency)
	{
		// if the gateway requires a specific currency you can declare it there
		// currency conversions are done automatically
		$currency = 'XOF'; // delete this line if the gateway works with any currency
		return $currency;
	}

	/**
	 * Initialize the gateway. Called very early - in the context of the plugins_loaded action
	 *
	 * @since 1.0.0
	 */
	public function init_gateways()
	{
		load_plugin_textdomain('wpjobster-kkiapay', false, trailingslashit(dirname(plugin_basename(__FILE__))));
		add_filter('wpjobster_payment_gateways', array($this, 'add_gateways'));
	}

	/**
	 * Add the gateways to WPJobster
	 *
	 * 'action' is called when user resuest to send payment to gateway
	 * 'response_action' is called when any response comes from gateway after payment
	 *
	 * @since 1.0.0
	 */
	public function add_gateways($methods)
	{
		$methods[$this->priority] =
			array(
				'label'           => __('Kkiapay', 'wpjobster-kkiapay'),
				'unique_id'       => $this->unique_slug,
				'action'          => 'wpjobster_taketo_' . $this->unique_slug . '_gateway',
				'response_action' => 'wpjobster_processafter_' . $this->unique_slug . '_gateway',
			);
		add_action('wpjobster_show_paymentgateway_forms', array($this, 'show_gateways'), $this->priority, 3);

		return $methods;
	}


	/**
	 * Save the gateway settings in admin
	 *
	 * @since 1.0.0
	 */
	public function save_gateway()
	{

		if (isset($_POST['wpjobster_save_' . $this->unique_slug])) {
			if (!current_user_can('manage_options')
				|| !isset($_POST['wpjobster_kkiapay_nonce'])
				|| !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wpjobster_kkiapay_nonce'])), 'wpjobster_kkiapay_save')) {
				wp_die(esc_html__('You are not allowed to change these settings.', 'wpjobster-kkiapay'));
			}

			// _enable and _button_caption are mandatory
			update_option(
				'wpjobster_' . $this->unique_slug . '_enable',
				sanitize_text_field($_POST['wpjobster_' . $this->unique_slug . '_enable'])
			);
			update_option(
				'wpjobster_' . $this->unique_slug . '_button_caption',
				sanitize_text_field($_POST['wpjobster_' . $this->unique_slug . '_button_caption'])
			);

			global $payment_type_enable_arr;
			foreach ($payment_type_enable_arr as $payment_type_enable_key => $payment_type_enable) {
				if ($payment_type_enable_key != 'job_purchase') {
					if (isset($_POST['wpjobster_' . $this->unique_slug . '_enable_' . $payment_type_enable_key]))
						update_option('wpjobster_' . $this->unique_slug . '_enable_' . $payment_type_enable_key, sanitize_text_field($_POST['wpjobster_' . $this->unique_slug . '_enable_' . $payment_type_enable_key]));
				}
			}

			// you can add here any other information that you need from the user
			update_option('wpjobster_kkiapay_enablesandbox', sanitize_text_field($_POST['wpjobster_kkiapay_enablesandbox']));
			update_option('wpjobster_kkiapay_id',            sanitize_text_field($_POST['wpjobster_kkiapay_id']));
			update_option('wpjobster_kkiapay_public',           sanitize_text_field($_POST['wpjobster_kkiapay_public']));
			update_option('wpjobster_kkiapay_private',           sanitize_text_field($_POST['wpjobster_kkiapay_private']));
			update_option('wpjobster_kkiapay_secret',           sanitize_text_field($_POST['wpjobster_kkiapay_secret']));

			update_option('wpjobster_kkiapay_public_test',           sanitize_text_field($_POST['wpjobster_kkiapay_public_test']));
			update_option('wpjobster_kkiapay_private_test',           sanitize_text_field($_POST['wpjobster_kkiapay_private_test']));
			update_option('wpjobster_kkiapay_secret_test',           sanitize_text_field($_POST['wpjobster_kkiapay_secret_test']));
			update_option('wpjobster_kkiapay_theme',           sanitize_text_field($_POST['wpjobster_kkiapay_theme']));

			update_option('wpjobster_kkiapay_success_page',  sanitize_text_field($_POST['wpjobster_kkiapay_success_page']));
			update_option('wpjobster_kkiapay_failure_page',  sanitize_text_field($_POST['wpjobster_kkiapay_failure_page']));

			echo '<div class="updated fade"><p>' . __('Settings saved!', 'wpjobster-kkiapay') . '</p></div>';
		}
	}


	/**
	 * Display the gateway settings in admin
	 *
	 * @since 1.0.0
	 */
	public function show_gateways($wpjobster_payment_gateways, $arr, $arr_pages)
	{

		$tab_id = get_tab_id($wpjobster_payment_gateways);
		?>
		<div id="tabs<?php echo $tab_id ?>">
			<form method="post" action="<?php bloginfo('url'); ?>/wp-admin/admin.php?page=payment-methods&active_tab=tabs<?php echo $tab_id; ?>">
				<?php wp_nonce_field('wpjobster_kkiapay_save', 'wpjobster_kkiapay_nonce'); ?>
				<table width="100%" class="sitemile-table">
					<tr>
						<td style="border-bottom: none !important;" valign=top width="22"><?php wpjobster_theme_bullet(); ?></td>
						<td style="border-bottom: none !important;" valign="top"><?php _e('Kkiapay Gateway', 'wpjobster-kkiapay'); ?></td>
					</tr>

					<tr>
						<?php // _enable and _button_caption are mandatory
								?>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Activer Kkiapay', 'wpjobster-kkiapay')); ?></td>
						<td width="200"><?php _e('Activer:', 'wpjobster-kkiapay'); ?></td>
						<td><?php echo wpjobster_get_option_drop_down($arr, 'wpjobster_' . $this->unique_slug . '_enable', 'no'); ?></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Mettre Kkiapay en mode sandbox', 'wpjobster-kkiapay')); ?></td>
						<td width="200"><?php _e('Mode Test:', 'wpjobster-kkiapay'); ?></td>
						<td><?php echo wpjobster_get_option_drop_down($arr, 'wpjobster_' . $this->unique_slug . '_enablesandbox', 'no'); ?></td>
					</tr>




					<tr>
						<?php // _enable and _button_caption are mandatory
								?>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Text par defaut du button de paiement', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Texte du button de paiement:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="text" size="45" name="wpjobster_<?php echo $this->unique_slug; ?>_button_caption" value="<?php echo esc_attr(get_option('wpjobster_' . $this->unique_slug . '_button_caption')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé public lorsque vous ete en Live', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé publique:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_public" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_public')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé privé lorsque vous ete en Live', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé privé:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_private" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_private')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé secrete lorsque vous ete en Live', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé secrete:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_secret" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_secret')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé public lorsque vous ete en Sandbox', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé publique Test:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_public_test" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_public_test')); ?>" /></td>
					</tr>

					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé privé lorsque vous ete en Sandbox', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé privé Test:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_private_test" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_private_test')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Votre clé secrete lorsque vous ete en Sandbox', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Clé secrete Test:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="password" size="45" name="wpjobster_kkiapay_secret_test" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_secret_test')); ?>" /></td>
					</tr>
					<tr>
						<td valign=top width="22"><?php wpjobster_theme_bullet(__('Definissez la couleur du widget', 'wpjobster-kkiapay')); ?></td>
						<td><?php _e('Couleur du widget:', 'wpjobster-kkiapay'); ?></td>
						<td><input type="text" size="45" name="wpjobster_kkiapay_theme" value="<?php echo esc_attr(get_option('wpjobster_kkiapay_theme')); ?>" /></td>
					</tr>

					<tr>
						<td></td>
						<td></td>
						<td><input type="submit" name="wpjobster_save_<?php echo $this->unique_slug; ?>" value="<?php _e('Save Options', 'wpjobster-kkiapay'); ?>" /></td>
					</tr>
				</table>
			</form>
		</div>
	<?php
		}



		/**
		 * Keys and endpoint for the current mode.
		 *
		 * @since 1.0.0
		 */
		public function get_gateway_credentials()
		{
			$sandbox = get_option('wpjobster_kkiapay_enablesandbox') !== 'no';
			$suffix  = $sandbox ? '_test' : '';

			return array(
				'key'                 => get_option('wpjobster_kkiapay_public' . $suffix),
				'private_key'         => get_option('wpjobster_kkiapay_private' . $suffix),
				'secret'              => get_option('wpjobster_kkiapay_secret' . $suffix),
				'sandbox'             => $sandbox,
				'kkiapay_payment_url' => $sandbox
					? 'https://api-sandbox.kkiapay.me/api/v1/transactions/status'
					: 'https://api.kkiapay.me/api/v1/transactions/status',
			);
		}

		/**
		 * Collect all the info that we need and open the kkiapay widget.
		 *
		 * @since 1.0.0
		 */
		public function taketogateway_function($payment_type, $common_details)
		{
			$credentials = $this->get_gateway_credentials();

			$uid      = $common_details['uid'];
			$order_id = absint($common_details['order_id']);
			$amount   = (int) round((float) $common_details['wpjobster_final_payable_amount']);

			// Remember what this order must be paid, to check it against kkiapay on return.
			update_option('kkiapay_wpj_order_' . $order_id, array(
				'amount'       => $amount,
				'currency'     => $common_details['currency'],
				'payment_type' => sanitize_key($payment_type),
				'uid'          => (int) $uid,
			), false);

			$success_url = add_query_arg(array(
				'jb_action'        => 'process_payment',
				'payment_response' => 'kkiapay',
				'payment_type'     => sanitize_key($payment_type),
			), get_bloginfo('url') . '/');

			$widget = array(
				'key'      => (string) $credentials['key'],
				'sandbox'  => (bool) $credentials['sandbox'],
				'amount'   => $amount,
				'theme'    => (string) get_option('wpjobster_kkiapay_theme'),
				'name'     => trim(user($uid, 'first_name') . ' ' . user($uid, 'last_name')),
				'phone'    => (string) user($uid, 'cell_number'),
				'email'    => (string) user($uid, 'user_email'),
				'data'     => array('orderId' => $order_id, 'sdk' => 'wpjobster'),
				'callback' => $success_url,
			);

			// The widget script is only needed on this payment page.
			wp_enqueue_script('kkiapay', 'https://cdn.kkiapay.me/k.js', array(), null, false);
			get_header();
			?>
		<script>
			window.addEventListener('DOMContentLoaded', function() {
				var widget = <?php echo wp_json_encode($widget, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
				var redirecting = false;

				addSuccessListener(function (response) {
					if (redirecting || !response || !response.transactionId) {
						return;
					}
					redirecting = true;
					var url = new URL(widget.callback, window.location.href);
					url.searchParams.set('transaction_id', response.transactionId);
					window.location.assign(url.toString());
				});

				openKkiapayWidget(widget);
			})
		</script>
<?php
		get_footer();
		exit;
	}

	/**
	 * Calls the kkiapay status API with the merchant keys.
	 *
	 * @return object|null decoded response, null if the API could not be reached
	 */
	public function verify_transaction($transactionId)
	{
		$credentials = $this->get_gateway_credentials();

		$response = wp_remote_post($credentials['kkiapay_payment_url'], array(
			'timeout' => 30,
			'headers' => array(
				'Accept'        => 'application/json',
				'X-API-KEY'     => $credentials['key'],
				'X-PRIVATE-KEY' => $credentials['private_key'],
				'X-SECRET-KEY'  => $credentials['secret'],
			),
			'body'    => array('transactionId' => $transactionId),
		));

		if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
			return null;
		}

		$result = json_decode(wp_remote_retrieve_body($response));

		return is_object($result) ? $result : null;
	}

	/**
	 * Process the response from the gateway and mark the order as completed or failed.
	 * Only data confirmed by the kkiapay status API is trusted.
	 *
	 * @since 1.0.0
	 */
	function processgateway_function($payment_type, $details)
	{
		$transaction_id = isset($_GET['transaction_id']) ? sanitize_text_field(wp_unslash($_GET['transaction_id'])) : '';

		if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $transaction_id)) {
			wp_safe_redirect(home_url('/'));
			exit;
		}

		$response = $this->verify_transaction($transaction_id);
		if (!$response || !isset($response->status)) {
			wp_die(esc_html__('We could not verify your payment yet. If you have been charged, please contact us with your kkiapay transaction reference.', 'wpjobster-kkiapay'));
		}

		$state = isset($response->state) ? $response->state : null;
		if (is_string($state)) {
			$state = json_decode($state);
		}
		$order_id = (is_object($state) && isset($state->orderId, $state->sdk) && 'wpjobster' === $state->sdk) ? absint($state->orderId) : 0;
		$expected = $order_id ? get_option('kkiapay_wpj_order_' . $order_id) : false;

		if (!$order_id || !is_array($expected) || $expected['payment_type'] !== sanitize_key($payment_type)
			|| (isset($response->transactionId) && (string) $response->transactionId !== $transaction_id)) {
			wp_safe_redirect(home_url('/'));
			exit;
		}

		$paid_amount = (isset($response->amount) && is_numeric($response->amount)) ? (int) round((float) $response->amount) : 0;
		$is_paid     = 'SUCCESS' === $response->status && $paid_amount >= (int) $expected['amount'];

		// One kkiapay transaction can only pay one order (replay protection).
		if ($is_paid) {
			$lock = 'kkiapay_wpj_tx_' . md5($transaction_id);
			if (!add_option($lock, $order_id, '', false) && (int) get_option($lock) !== $order_id) {
				$is_paid = false;
			}
		}

		if ($is_paid) {
			delete_option('kkiapay_wpj_order_' . $order_id);
			do_action(
				"wpjobster_" . $payment_type . "_payment_success",
				$order_id,
				$this->unique_slug,
				"ID transaction kkiapay " . $transaction_id,
				maybe_serialize($response)
			);
		} else {
			do_action(
				"wpjobster_" . $payment_type . "_payment_failed",
				$order_id,
				$this->unique_slug,
				"kkiapay transaction " . $transaction_id . " refused (status " . sanitize_text_field((string) $response->status) . ", amount " . $paid_amount . ")",
				maybe_serialize($response)
			);
		}
	}

	/**
	 * Allow the theme to receive the response if the gateway sends it using the URL instead of the POST
	 */
	public function add_gateway_param_accepted_uri_params($arr = array())
	{
		$arr[] = 'transaction_id'; // replace kkiapay_param with a gateway specific parameter
		return $arr;
	}


	/**
	 * Allow this class and other classes to add slug keyed notices (to avoid duplication)
	 */
	public function add_admin_notice($slug, $class, $message)
	{
		$this->notices[$slug] = array(
			'class' => $class,
			'message' => $message
		);
	}


	/**
	 * The primary sanity check, automatically disable the plugin on activation if it doesn't
	 * meet minimum requirements.
	 *
	 * Based on http://wptavern.com/how-to-prevent-wordpress-plugins-from-activating-on-sites-with-incompatible-hosting-environments
	 */
	public static function activation_check()
	{
		$environment_warning = self::get_environment_warning(true);
		if ($environment_warning) {
			deactivate_plugins(plugin_basename(__FILE__));
			wp_die($environment_warning);
		}
	}


	/**
	 * The backup sanity check, in case the plugin is activated in a weird way,
	 * or the environment changes after activation.
	 */
	public function check_environment()
	{
		$environment_warning = self::get_environment_warning();
		if ($environment_warning && is_plugin_active(plugin_basename(__FILE__))) {
			deactivate_plugins(plugin_basename(__FILE__));
			$this->add_admin_notice('bad_environment', 'error', $environment_warning);
			if (isset($_GET['activate'])) {
				unset($_GET['activate']);
			}
		}
		if (!function_exists('wpj_get_wpjobster_plugins_list')) {
			if (is_plugin_active(plugin_basename(__FILE__))) {
				deactivate_plugins(plugin_basename(__FILE__));
				$message = __('The current theme is not compatible with the plugin WPJobster Kkiapay Gateway. Activate the WPJobster theme before installing this plugin.', 'wpjobster-kkiapay');
				$this->add_admin_notice($this->unique_slug, 'error', $message);
				if (isset($_GET['activate'])) {
					unset($_GET['activate']);
				}
			}
		}
	}


	/**
	 * Checks the environment for compatibility problems.  Returns a string with the first incompatibility
	 * found or false if the environment has no problems.
	 */
	static function get_environment_warning($during_activation = false)
	{
		if (version_compare(phpversion(), WPJOBSTER_KKIAPAY_MIN_PHP_VER, '<')) {
			if ($during_activation) {
				$message = __('The plugin could not be activated. The minimum PHP version required for this plugin is %1$s. You are running %2$s.', 'wpjobster-kkiapay');
			} else {
				$message = __('The Kkiapay Powered by wpjobster plugin has been deactivated. The minimum PHP version required for this plugin is %1$s. You are running %2$s.', 'wpjobster-kkiapay');
			}
			return sprintf($message, WPJOBSTER_KKIAPAY_MIN_PHP_VER, phpversion());
		}
		return false;
	}


	/**
	 * Adds plugin action links
	 *
	 * @since 1.0.0
	 */
	public function plugin_action_links($links)
	{
		$setting_link = $this->get_setting_link();
		$plugin_links = array(
			'<a href="' . $setting_link . '">' . __('Settings', 'wpjobster-kkiapay') . '</a>',
		);
		return array_merge($plugin_links, $links);
	}


	/**
	 * Get setting link.
	 *
	 * @return string Braintree checkout setting link
	 */
	public function get_setting_link()
	{
		$section_slug = $this->unique_slug;
		return admin_url('admin.php?page=payment-methods&active_tab=tabs' . $section_slug);
	}


	/**
	 * Display any notices we've collected thus far (e.g. for connection, disconnection)
	 */
	public function admin_notices()
	{
		foreach ((array) $this->notices as $notice_key => $notice) {
			echo "<div class='" . esc_attr($notice['class']) . "'><p>";
			echo wp_kses($notice['message'], array('a' => array('href' => array())));
			echo "</p></div>";
		}
	}
}

$GLOBALS['WPJobster_Kkiapay_Loader'] = WPJobster_Kkiapay_Loader::get_instance();
register_activation_hook(__FILE__, array('WPJobster_Kkiapay_Loader', 'activation_check'));
