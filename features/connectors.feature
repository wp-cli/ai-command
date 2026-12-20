Feature: List and get AI connectors

  Background:
    Given a WP install
    # The OpenAI provider checks the key with a request to its models endpoint. Answer it locally.
    And a wp-content/mu-plugins/mock-openai-models.php file:
      """
      <?php
      add_filter(
        'pre_http_request',
        function ( $pre, $args, $url ) {
          if ( false === strpos( $url, 'api.openai.com/v1/models' ) ) {
            return $pre;
          }
          return array(
            'headers'  => array( 'content-type' => 'application/json' ),
            'body'     => '{"object":"list","data":[{"id":"gpt-4o","object":"model"}]}',
            'response' => array( 'code' => 200, 'message' => 'OK' ),
            'cookies'  => array(),
            'filename' => null,
          );
        },
        10,
        3
      );
      """

  @less-than-wp-7.0
  Scenario: Command not available on WP < 7.0
    When I try `wp connectors list`
    Then STDERR should contain:
      """
      Requires WordPress 7.0 or greater.
      """
    And the return code should be 1

  @require-wp-7.0
  Scenario: List connectors returns built-in providers with descriptions
    When I run `wp connectors list --format=json`
    Then STDOUT should contain:
      """
      "id":"openai"
      """
    And STDOUT should contain:
      """
      "name":"OpenAI"
      """
    And STDOUT should contain:
      """
      "description":"Text and image generation with GPT and Dall-E."
      """
    And STDOUT should contain:
      """
      "name":"Anthropic"
      """
    And STDOUT should contain:
      """
      "description":"Text generation with Claude."
      """
    And STDOUT should contain:
      """
      "name":"Google"
      """

  @require-wp-7.0
  Scenario: List connectors shows uninstalled status when plugins are absent
    When I run `wp connectors list --format=json`
    Then STDOUT should contain:
      """
      "name":"OpenAI"
      """
    And STDOUT should contain:
      """
      "status":"uninstalled"
      """

  @require-wp-7.0
  Scenario: List connectors in table format shows id, name, description and status columns
    When I run `wp connectors list`
    Then STDOUT should match /^id\tname\tdescription\tstatus$/m
    And STDOUT should match /^anthropic\tAnthropic\t/m
    And STDOUT should match /^google\tGoogle\t/m
    And STDOUT should match /^openai\tOpenAI\t/m

  @require-wp-7.0
  Scenario: List connectors supports --status filter
    When I run `wp connectors list --status=uninstalled --format=json`
    Then STDOUT should contain:
      """
      "name":"OpenAI"
      """
    And STDOUT should contain:
      """
      "name":"Anthropic"
      """

  @require-wp-7.0
  Scenario: Get a specific connector shows key-value layout
    When I run `wp connectors get openai`
    Then STDOUT should match /^Field\tValue$/m
    And STDOUT should match /^id\topenai$/m
    And STDOUT should match /^name\tOpenAI$/m
    And STDOUT should match /^status\t/m

  @require-wp-7.0
  Scenario: Get a specific connector in JSON format
    When I run `wp connectors get openai --format=json`
    Then STDOUT should be JSON containing:
      """
      {"id":"openai","name":"OpenAI","description":"Text and image generation with GPT and Dall-E.","status":"uninstalled","credentials_url":"https://platform.openai.com/api-keys","api_key":""}
      """

  @require-wp-7.0
  Scenario: Get a connector shows masked API key and connected status when set
    Given these installed and active plugins:
      """
      ai-provider-for-openai
      """

    When I run `wp option update connectors_ai_openai_api_key sk-test123456789`
    Then STDOUT should contain:
      """
      Success
      """

    When I run `wp connectors get openai --format=json`
    Then STDOUT should contain:
      """
      "status":"connected"
      """
    And STDOUT should contain:
      """
      "api_key":"\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u20226789"
      """
    And STDOUT should not contain:
      """
      sk-test123456789
      """

  @require-wp-7.0
  Scenario: Get a connector shows masked API key and connected status when set by a constant
    Given these installed and active plugins:
      """
      ai-provider-for-openai
      """
    And a wp-content/mu-plugins/openai-key.php file:
      """
      <?php
      define( 'OPENAI_API_KEY', 'sk-const-abcdef123456' );
      """

    When I run `wp connectors get openai --format=json`
    Then STDOUT should contain:
      """
      "status":"connected"
      """
    And STDOUT should contain:
      """
      "api_key":"\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u20223456"
      """
    And STDOUT should not contain:
      """
      sk-const-abcdef123456
      """

  @require-wp-7.0
  Scenario: Get a connector shows masked API key and connected status when set by an environment variable
    Given these installed and active plugins:
      """
      ai-provider-for-openai
      """

    When I run `env OPENAI_API_KEY=sk-env-zzzzzzzzwxyz wp connectors get openai --format=json`
    Then STDOUT should contain:
      """
      "status":"connected"
      """
    And STDOUT should contain:
      """
      "api_key":"\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022wxyz"
      """
    And STDOUT should not contain:
      """
      sk-env-zzzzzzzzwxyz
      """

  @require-wp-7.0
  Scenario: A key without the provider plugin does not make the connector connected
    When I run `env OPENAI_API_KEY=sk-env-zzzzzzzzwxyz wp connectors get openai --format=json`
    Then STDOUT should contain:
      """
      "status":"uninstalled"
      """
    And STDOUT should contain:
      """
      "api_key":"\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022wxyz"
      """

    When I run `env OPENAI_API_KEY=sk-env-zzzzzzzzwxyz wp connectors list --status=connected --format=json`
    Then STDOUT should not contain:
      """
      "id":"openai"
      """

  @require-wp-7.0
  Scenario: Get connector with fields filter including hidden fields
    When I run `wp connectors get openai --fields=name,auth_method,type,plugin_file --format=json`
    Then STDOUT should be JSON containing:
      """
      {"name":"OpenAI","auth_method":"api_key","type":"ai_provider","plugin_file":"ai-provider-for-openai/plugin.php"}
      """

  @require-wp-7.0
  Scenario: Connector ID from list can be passed to get
    When I run `wp connectors list --fields=id --format=json`
    Then STDOUT should contain:
      """
      {"id":"openai"}
      """
    And STDOUT should contain:
      """
      {"id":"anthropic"}
      """
    And STDOUT should contain:
      """
      {"id":"google"}
      """
    And save STDOUT '"id":"([a-z0-9_-]+)"' as {CONNECTOR_ID}

    When I run `wp connectors get {CONNECTOR_ID} --fields=id --format=json`
    Then STDOUT should be JSON containing:
      """
      {"id":"{CONNECTOR_ID}"}
      """

  @require-wp-7.0
  Scenario: Error on non-existent connector
    When I try `wp connectors get nonexistent`
    Then STDERR should contain:
      """
      Error: Connector "nonexistent" not found.
      """
    And the return code should be 1

  @require-wp-7.0
  Scenario: Install OpenAI provider plugin and verify active status
    Given these installed and active plugins:
      """
      ai-provider-for-openai
      """

    When I run `wp connectors list --format=json`
    Then STDOUT should contain:
      """
      "name":"OpenAI"
      """
    And STDOUT should contain:
      """
      "status":"active"
      """

    When I run `wp connectors get openai --format=json`
    Then STDOUT should be JSON containing:
      """
      {"name":"OpenAI","status":"active"}
      """

  @require-wp-7.0
  Scenario: Filter by active status returns only active connectors
    Given these installed and active plugins:
      """
      ai-provider-for-openai
      """

    When I run `wp connectors list --status=active --format=json`
    Then STDOUT should contain:
      """
      "name":"OpenAI"
      """
    And STDOUT should not contain:
      """
      "name":"Anthropic"
      """

  # Plugin requires PHP 7.4.
  @require-wp-7.0 @require-php-7.4
  Scenario: Community plugin shows up in connectors list
    When I run `wp plugin install https://github.com/aslamdoctor/ai-provider-for-grok/archive/refs/heads/master.zip --activate`
    And I run `wp connectors list --format=json`
    Then STDOUT should contain:
      """
      "status":"active"
      """
    And STDOUT should contain:
      """
      Grok
      """

