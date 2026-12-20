<?php

namespace WP_CLI\AI;

use WP_CLI;
use WP_CLI_Command;
use WordPress\AiClient\AiClient;

/**
 * Lists and retrieves information about AI connectors.
 *
 * ## EXAMPLES
 *
 *     # List all available connectors
 *     $ wp connectors list
 *
 *     # Get details about a specific connector
 *     $ wp connectors get openai
 */
class Connectors_Command extends WP_CLI_Command {
	/**
	 * Default fields for list output.
	 *
	 * @var string[]
	 */
	protected $default_fields = [
		'id',
		'name',
		'description',
		'status',
	];

	/**
	 * Lists all available AI connectors.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Filter connectors by status.
	 * ---
	 * options:
	 *   - connected
	 *   - active
	 *   - installed
	 *   - uninstalled
	 * ---
	 *
	 * [--fields=<fields>]
	 * : Comma-separated list of fields to include in the output.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # List all connectors
	 *     $ wp connectors list
	 *     +-----------+-----------+-----------------------------------------------+-------------+
	 *     | id        | name      | description                                   | status      |
	 *     +-----------+-----------+-----------------------------------------------+-------------+
	 *     | anthropic | Anthropic | Text generation with Claude.                  | uninstalled |
	 *     | google    | Google    | Text and image generation with Gemini...      | uninstalled |
	 *     | openai    | OpenAI    | Text and image generation with GPT and Dall-E | connected   |
	 *     +-----------+-----------+-----------------------------------------------+-------------+
	 *
	 *     # List only connected connectors
	 *     $ wp connectors list --status=connected
	 *
	 * @subcommand list
	 * @when after_wp_load
	 *
	 * @param string[]                                             $args       Positional arguments. Unused.
	 * @param array{status: string, fields: string, format: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$connectors = wp_get_connectors();

		$items = array();
		foreach ( $connectors as $connector_id => $connector ) {
			if ( ! is_array( $connector ) ) {
				continue;
			}

			$items[] = $this->build_connector_item( $connector_id, $connector );
		}

		if ( isset( $assoc_args['status'] ) ) {
			$status_filter = $assoc_args['status'];
			$items         = array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $status_filter ) {
						return $item['status'] === $status_filter;
					}
				)
			);
		}

		$format = $assoc_args['format'] ?? 'table';
		$fields = isset( $assoc_args['fields'] )
			? explode( ',', $assoc_args['fields'] )
			: $this->default_fields;

		WP_CLI\Utils\format_items( $format, $items, $fields );
	}

	/**
	 * Gets details about a specific AI connector.
	 *
	 * ## OPTIONS
	 *
	 * <connector>
	 * : The connector ID (e.g., openai, anthropic, google).
	 *
	 * [--fields=<fields>]
	 * : Comma-separated list of fields to include in the output.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Get details for the OpenAI connector
	 *     $ wp connectors get openai
	 *     +-----------------+-----------------------------------------------+
	 *     | Field           | Value                                         |
	 *     +-----------------+-----------------------------------------------+
	 *     | id              | openai                                        |
	 *     | name            | OpenAI                                        |
	 *     | description     | Text and image generation with GPT and Dall-E |
	 *     | status          | connected                                     |
	 *     | credentials_url | https://platform.openai.com/api-keys          |
	 *     | api_key         | ••••••••••••6789                              |
	 *     +-----------------+-----------------------------------------------+
	 *
	 * @when after_wp_load
	 *
	 * @param array{0: string}                      $args       Positional arguments.
	 * @param array{fields: string, format: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function get( $args, $assoc_args ) {
		list( $connector_id ) = $args;

		$connector = wp_get_connector( $connector_id );

		if ( ! $connector ) {
			WP_CLI::error( sprintf( 'Connector "%s" not found.', $connector_id ) );
		}

		$item = $this->build_connector_item( $connector_id, $connector );

		// Retrieve and append the masked API key.
		$auth    = is_array( $connector['authentication'] ) ? $connector['authentication'] : array();
		$method  = isset( $auth['method'] ) && is_string( $auth['method'] ) ? $auth['method'] : '';
		$setting = isset( $auth['setting_name'] ) && is_string( $auth['setting_name'] ) ? $auth['setting_name'] : '';

		$api_key = '';
		if ( 'api_key' === $method && '' !== $setting ) {
			$api_key = $this->mask_api_key( $this->get_api_key( $auth ) );
		}

		$item['api_key'] = $api_key;

		$default_fields = array( 'id', 'name', 'description', 'status', 'credentials_url', 'api_key' );
		$formatter      = new \WP_CLI\Formatter( $assoc_args, $default_fields );
		$formatter->display_item( $item );
	}

	/**
	 * Builds a flat item array from a connector settings array.
	 *
	 * @param string  $connector_id The connector ID.
	 * @param mixed[] $connector    Connector settings from wp_get_connectors().
	 * @return array{id: string, name: string, description: string, status: string, type: string, auth_method: string, credentials_url: string, plugin_file: string}
	 */
	private function build_connector_item( string $connector_id, array $connector ): array {
		$auth        = is_array( $connector['authentication'] ) ? $connector['authentication'] : array();
		$plugin      = isset( $connector['plugin'] ) && is_array( $connector['plugin'] ) ? $connector['plugin'] : array();
		$plugin_file = isset( $plugin['file'] ) && is_string( $plugin['file'] ) ? $plugin['file'] : '';

		return array(
			'id'              => $connector_id,
			'name'            => $this->scalar_to_string( $connector['name'] ?? '' ),
			'description'     => $this->scalar_to_string( $connector['description'] ?? '' ),
			'status'          => $this->get_connector_status( $connector_id, $connector ),
			'type'            => $this->scalar_to_string( $connector['type'] ?? '' ),
			'auth_method'     => isset( $auth['method'] ) && is_string( $auth['method'] ) ? $auth['method'] : '',
			'credentials_url' => isset( $auth['credentials_url'] ) && is_string( $auth['credentials_url'] ) ? $auth['credentials_url'] : '',
			'plugin_file'     => $plugin_file,
		);
	}

	/**
	 * Returns the status of a connector.
	 *
	 * Possible values: 'connected', 'active', 'installed', 'uninstalled'.
	 * An AI provider is 'connected' when it is registered and configured, as on the Connectors screen.
	 *
	 * @param string  $connector_id The connector ID.
	 * @param mixed[] $connector    Connector settings from wp_get_connectors().
	 * @return string
	 */
	private function get_connector_status( string $connector_id, array $connector ): string {
		$auth        = is_array( $connector['authentication'] ) ? $connector['authentication'] : array();
		$plugin      = isset( $connector['plugin'] ) && is_array( $connector['plugin'] ) ? $connector['plugin'] : array();
		$plugin_file = isset( $plugin['file'] ) && is_string( $plugin['file'] ) ? $plugin['file'] : '';
		$method      = isset( $auth['method'] ) && is_string( $auth['method'] ) ? $auth['method'] : '';
		$setting     = isset( $auth['setting_name'] ) && is_string( $auth['setting_name'] ) ? $auth['setting_name'] : '';

		if ( 'api_key' === $method && '' !== $setting && $this->is_connected( $connector_id, $connector, $auth ) ) {
			return 'connected';
		}

		if ( ! $plugin_file || is_plugin_active( $plugin_file ) ) {
			return 'active';
		}

		$is_installed = file_exists( wp_normalize_path( WP_PLUGIN_DIR . '/' . $plugin_file ) );

		if ( $is_installed ) {
			return 'installed';
		}

		return 'uninstalled';
	}

	/**
	 * Checks whether a connector counts as connected, the way the Connectors screen does.
	 *
	 * AI providers are connected when the provider is registered and configured.
	 * Other connector types are connected when an API key is set.
	 *
	 * @param string  $connector_id The connector ID.
	 * @param mixed[] $connector    Connector settings from wp_get_connectors().
	 * @param mixed[] $auth         The connector authentication settings.
	 * @return bool
	 */
	private function is_connected( string $connector_id, array $connector, array $auth ): bool {
		if ( isset( $connector['type'] ) && 'ai_provider' === $connector['type'] ) {
			if ( ! class_exists( AiClient::class ) ) {
				return false;
			}

			try {
				$registry = AiClient::defaultRegistry();
				return $registry->hasProvider( $connector_id ) && $registry->isProviderConfigured( $connector_id );
			} catch ( \Exception $e ) {
				return false;
			}
		}

		return '' !== $this->get_api_key( $auth );
	}

	/**
	 * Returns the raw API key for a connector, from the environment, a constant or the database.
	 *
	 * Follows the same order as WordPress core: environment variable, PHP constant, option.
	 *
	 * @param mixed[] $auth The connector authentication settings.
	 * @return string The key, or an empty string when none is set.
	 */
	private function get_api_key( array $auth ): string {
		$setting       = isset( $auth['setting_name'] ) && is_string( $auth['setting_name'] ) ? $auth['setting_name'] : '';
		$env_var_name  = isset( $auth['env_var_name'] ) && is_string( $auth['env_var_name'] ) ? $auth['env_var_name'] : '';
		$constant_name = isset( $auth['constant_name'] ) && is_string( $auth['constant_name'] ) ? $auth['constant_name'] : '';

		if ( '' !== $env_var_name ) {
			$env_value = getenv( $env_var_name );
			if ( false !== $env_value && '' !== $env_value ) {
				return $env_value;
			}
		}

		if ( '' !== $constant_name && defined( $constant_name ) ) {
			$const_value = constant( $constant_name );
			if ( is_string( $const_value ) && '' !== $const_value ) {
				return $const_value;
			}
		}

		if ( '' === $setting ) {
			return '';
		}

		$raw = get_option( $setting, '' );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Masks an API key, showing only the last 4 characters, like the REST API does.
	 *
	 * @param string $key The raw API key.
	 * @return string The masked key.
	 */
	private function mask_api_key( string $key ): string {
		if ( function_exists( '_wp_connectors_mask_api_key' ) ) {
			return _wp_connectors_mask_api_key( $key );
		}

		if ( strlen( $key ) <= 4 ) {
			return $key;
		}

		return str_repeat( "\u{2022}", min( strlen( $key ) - 4, 16 ) ) . substr( $key, -4 );
	}

	/**
	 * Casts a scalar value to string, returning an empty string for non-scalars.
	 *
	 * @param mixed $value The value to cast.
	 * @return string
	 */
	private function scalar_to_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
