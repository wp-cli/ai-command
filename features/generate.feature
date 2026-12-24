Feature: Generate AI content

  Background:
    Given a WP install
    And a wp-content/mu-plugins/mock-provider.php file:
      """
      <?php

      use WordPress\AiClient\AiClient;
      use WordPress\AiClient\Files\DTO\File;
      use WordPress\AiClient\Files\Enums\FileTypeEnum;
      use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
      use WordPress\AiClient\Messages\DTO\MessagePart;
      use WordPress\AiClient\Messages\DTO\ModelMessage;
      use WordPress\AiClient\Messages\Enums\ModalityEnum;
      use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
      use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
      use WordPress\AiClient\Providers\Contracts\ProviderInterface;
      use WordPress\AiClient\Providers\DTO\ProviderMetadata;
      use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
      use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
      use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
      use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;
      use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
      use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
      use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
      use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
      use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
      use WordPress\AiClient\Results\DTO\Candidate;
      use WordPress\AiClient\Results\DTO\GenerativeAiResult;
      use WordPress\AiClient\Results\DTO\TokenUsage;
      use WordPress\AiClient\Results\Enums\FinishReasonEnum;

      if ( ! interface_exists( 'WordPress\AiClient\Providers\Models\Contracts\ModelInterface' ) ) {
          return;
      }

      class WP_CLI_Mock_Model implements ModelInterface, TextGenerationModelInterface, ImageGenerationModelInterface {
          private $id;
          private $config;

          public function __construct( $id ) {
              $this->id     = $id;
              $this->config = new ModelConfig();
          }

          public function metadata(): ModelMetadata {
              return new ModelMetadata(
                  $this->id,
                  $this->id,
                  // Supported capabilities.
                  [
                      CapabilityEnum::textGeneration(),
                      CapabilityEnum::imageGeneration(),
                  ],
                  // Supported options.
                  [
                      new SupportedOption( OptionEnum::candidateCount() ),
                      new SupportedOption( OptionEnum::outputMimeType(), [ 'image/png' ] ),
                      new SupportedOption( OptionEnum::outputFileType(), [ FileTypeEnum::inline() ] ),
                      new SupportedOption(
                          OptionEnum::inputModalities(),
                          [
                              [ ModalityEnum::text() ],
                              [ ModalityEnum::image() ],
                              [ ModalityEnum::text(), ModalityEnum::image() ],
                          ]
                      ),
                      new SupportedOption(
                          OptionEnum::outputModalities(),
                          [
                              [ ModalityEnum::text() ],
                              [ ModalityEnum::image() ],
                              [ ModalityEnum::text(), ModalityEnum::image() ],
                          ]
                      ),
                      new SupportedOption( OptionEnum::candidateCount() ),
                      new SupportedOption( OptionEnum::outputMimeType(), [ 'image/png' ] ),
                      new SupportedOption( OptionEnum::outputFileType(), [ FileTypeEnum::inline(), FileTypeEnum::remote() ] ),
                      new SupportedOption(
                          OptionEnum::outputMediaOrientation(),
                          [
                              MediaOrientationEnum::square(),
                              MediaOrientationEnum::landscape(),
                              MediaOrientationEnum::portrait(),
                          ]
                      ),
                      new SupportedOption( OptionEnum::outputMediaAspectRatio(), [ '1:1', '7:4', '4:7' ] ),
                      new SupportedOption( OptionEnum::customOptions() ),
                  ]
              );
          }

          public function providerMetadata(): ProviderMetadata {
              return WP_CLI_Mock_Provider::metadata();
          }

          public function setConfig( ModelConfig $config ): void {
              $this->config = $config;
          }

          public function getConfig(): ModelConfig {
              return $this->config;
          }

          public function generateTextResult( array $prompt ): GenerativeAiResult {
              // throw new RuntimeException('No candidates were generated');

              $model_message = new ModelMessage(
                  [
                      new MessagePart( 'This is mock-generated text' ),
                  ]
              );
              $candidate     = new Candidate(
                  $model_message,
                  FinishReasonEnum::stop()
              );
              $token_usage   = new TokenUsage( 10, 42, 52 );
              return new GenerativeAiResult(
                  'result_123',
                  [ $candidate ],
                  $token_usage,
                  $this->providerMetadata(),
                  $this->metadata(),
                  [ 'provider' => 'wp-cli-mock-provider' ]
              );
          }

          public function streamGenerateTextResult( array $prompt ): Generator {
              yield from [];
          }

          public function generateImageResult( array $prompt ): GenerativeAiResult {
              // throw new RuntimeException('No candidates were generated');

              $model_message = new ModelMessage(
                  [
                      new MessagePart(
                         // A base64-encoded 1x1 black PNG.
                          new File(
                              'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
                              'image/png'
                          )
                      ),
                  ]
              );
              $candidate     = new Candidate(
                  $model_message,
                  FinishReasonEnum::stop()
              );
              $token_usage   = new TokenUsage( 10, 42, 52 );
              return new GenerativeAiResult(
                  'result_123',
                  [ $candidate ],
                  $token_usage,
                  $this->providerMetadata(),
                  $this->metadata(),
                  [ 'provider' => 'wp-cli-mock-provider' ]
              );
          }
      }

      class WP_CLI_Mock_Provider implements ProviderInterface {
          public static function metadata(): ProviderMetadata {
              return new ProviderMetadata( 'wp-cli-mock-provider', 'WP-CLI Mock Provider', ProviderTypeEnum::cloud() );
          }

          public static function model( string $model_id, ?ModelConfig $model_config = null ): ModelInterface {
              return new WP_CLI_Mock_Model( $model_id );
          }

          public static function availability(): ProviderAvailabilityInterface {
              return new class() implements ProviderAvailabilityInterface {
                  public function isConfigured(): bool {
                      return ! defined( 'WP_CLI_MOCK_PROVIDER_UNCONFIGURED' );
                  }
              };
          }

          public static function modelMetadataDirectory(): ModelMetadataDirectoryInterface {
              return new class() implements ModelMetadataDirectoryInterface {
                  public function listModelMetadata(): array {
                      return [
                          ( new WP_CLI_Mock_Model( 'wp-cli-mock-model' ) )->metadata(),
                          ( new WP_CLI_Mock_Model( 'wp-cli-mock-model-2' ) )->metadata(),
                          ( new WP_CLI_Mock_Model( 'wp-cli-mock-model:3b' ) )->metadata(),
                      ];
                  }

                  public function hasModelMetadata( string $model_id ): bool {
                      return true;
                  }

                  public function getModelMetadata( string $model_id ): ModelMetadata {
                      return WP_CLI_Mock_Provider::model( $model_id )->metadata();
                  }
              };
          }
      }

      WP_CLI::add_wp_hook(
          'init',
          static function () {
              AiClient::defaultRegistry()->registerProvider( WP_CLI_Mock_Provider::class );
          }
      );
      """

  @less-than-wp-7.0
  Scenario: Command not available on WP < 7.0
    Given a WP install

    When I try `wp ai generate text "Test prompt" --model=invalidformat`
    Then STDERR should contain:
      """
      Requires WordPress 7.0 or greater.
      """
    And the return code should be 1

  @require-wp-7.0
  Scenario Outline: Generate command rejects malformed model preferences
    When I try `wp ai generate text "Test prompt" --model=<model>`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: <message>
      """

    Examples:
      | model                                  | message                                                                                          |
      | :wp-cli-mock-model                     | Invalid model ":wp-cli-mock-model". Use "provider:model" or a model ID                           |
      | wp-cli-mock-provider:                  | Invalid model "wp-cli-mock-provider:". Use "provider:model" or a model ID                        |
      | wp-cli-mock-model,,wp-cli-mock-model-2 | Model must not be empty. Use "provider:model" or a model ID                                      |

  @require-wp-7.0
  Scenario: Generate command uses the first model by default
    When I try `wp ai generate text "Test prompt" --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model (WP-CLI Mock Provider)
      """

  @require-wp-7.0
  Scenario: Generate command uses the model given as provider:model
    When I try `wp ai generate text "Test prompt" --model=wp-cli-mock-provider:wp-cli-mock-model-2 --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model-2 (WP-CLI Mock Provider)
      """

  @require-wp-7.0
  Scenario: Generate command skips an unavailable model preference
    When I try `wp ai generate text "Test prompt" --model=wp-cli-mock-provider:missing-model,wp-cli-mock-provider:wp-cli-mock-model-2 --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model-2 (WP-CLI Mock Provider)
      """
    And STDERR should not contain:
      """
      None of the requested models
      """

  @require-wp-7.0
  Scenario: Generate command accepts a model ID that contains a colon
    When I try `wp ai generate text "Test prompt" --model=wp-cli-mock-provider:wp-cli-mock-model:3b --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model:3b (WP-CLI Mock Provider)
      """
    And STDERR should not contain:
      """
      None of the requested models
      """

  @require-wp-7.0
  Scenario: Generate command accepts a bare model ID
    When I try `wp ai generate text "Test prompt" --model=wp-cli-mock-model-2 --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model-2 (WP-CLI Mock Provider)
      """
    And STDERR should not contain:
      """
      None of the requested models
      """

  @require-wp-7.0
  Scenario: Generate command accepts bare model IDs mixed with provider:model
    When I try `wp ai generate text "Test prompt" --model=other-provider:missing-model,wp-cli-mock-model-2 --debug=ai`
    Then the return code should be 0
    And STDERR should contain:
      """
      Model used: wp-cli-mock-model-2 (WP-CLI Mock Provider)
      """
    And STDERR should not contain:
      """
      None of the requested models
      """

  @require-wp-7.0
  Scenario: Generate text warns when no model preference matched
    When I try `wp ai generate text "Test prompt" --model=wp-cli-mock-provider:missing-model`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: None of the requested models are available. Used wp-cli-mock-provider:wp-cli-mock-model instead.
      """
    And STDOUT should contain:
      """
      This is mock-generated text
      """

  @require-wp-7.0
  Scenario: Generate text warns when a bare model ID is not available
    When I try `wp ai generate text "Test prompt" --model=invalidformat`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: None of the requested models are available. Used wp-cli-mock-provider:wp-cli-mock-model instead.
      """

  @require-wp-7.0
  Scenario: Generate image warns when no model preference matched
    When I try `wp ai generate image "Test prompt" --model=wp-cli-mock-provider:missing-model`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: None of the requested models are available. Used wp-cli-mock-provider:wp-cli-mock-model instead.
      """

  @require-wp-7.0
  Scenario: Generate text reports the credentials hint when no provider is configured
    Given a wp-content/mu-plugins/unconfigure-provider.php file:
      """
      <?php
      define( 'WP_CLI_MOCK_PROVIDER_UNCONFIGURED', true );
      """

    When I try `wp ai generate text "Test prompt"`
    Then the return code should be 1
    And STDERR should contain:
      """
      No models found
      """
    And STDERR should contain:
      """
      Make sure AI provider credentials are configured.
      """

  @require-wp-7.0
  Scenario: Generate image reports the credentials hint when no provider is configured
    Given a wp-content/mu-plugins/unconfigure-provider.php file:
      """
      <?php
      define( 'WP_CLI_MOCK_PROVIDER_UNCONFIGURED', true );
      """

    When I try `wp ai generate image "Test prompt"`
    Then the return code should be 1
    And STDERR should contain:
      """
      No models found
      """
    And STDERR should contain:
      """
      Make sure AI provider credentials are configured.
      """

  @require-wp-7.0
  Scenario: Generate text reports an invalid image data URI
    When I try `wp ai generate text "Test prompt" --image="data:image/png;base64,@@@"`
    Then the return code should be 1
    And STDERR should contain:
      """
      Invalid data URI
      """
    And STDERR should not contain:
      """
      credentials
      """

  @require-wp-7.0
  Scenario: Generate command validates max-tokens
    When I try `wp ai generate text "Test prompt" --max-tokens=-5`
    Then the return code should be 1
    And STDERR should contain:
      """
      Max tokens must be a positive integer
      """

  @require-wp-7.0
  Scenario: Generate command validates top-p range
    When I try `wp ai generate text "Test prompt" --top-p=1.5`
    Then the return code should be 1
    And STDERR should contain:
      """
      Top-p must be between 0.0 and 1.0
      """

  @require-wp-7.0
  Scenario: Generate command validates top-k positive
    When I try `wp ai generate text "Test prompt" --top-k=-10`
    Then the return code should be 1
    And STDERR should contain:
      """
      Top-k must be a positive integer
      """

  @require-wp-7.0
  Scenario: Generate fails when AI is disabled
    Given a wp-content/mu-plugins/disable-ai.php file:
      """
      <?php
      add_filter( 'wp_supports_ai', '__return_false' );
      """

    When I try `wp ai generate text "Test prompt"`
    Then the return code should be 1
    And STDERR should contain:
      """
      AI features are not supported in this environment.
      """

  @require-wp-7.0
  Scenario: Generates text using mock provider
    When I run `wp ai status`
    Then STDOUT should be a table containing rows:
      | capability       | supported |
      | Text Generation  | Yes       |
      | Image Generation | Yes       |

  @require-wp-7.0
  Scenario: Generates text using mock provider
    When I run `wp ai generate text "Test prompt"`
    Then STDOUT should be:
      """
      This is mock-generated text
      """

  @require-wp-7.0
  Scenario: Generates image using mock provider
    When I run `wp ai generate image "Test prompt"`
    Then STDOUT should be:
      """
      data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=
      """

  @require-wp-7.0
  Scenario: Generates image to STDOUT without extra bytes
    When I run `wp ai generate image "Test prompt" --stdout | wc -c | tr -d ' '`
    Then STDOUT should be:
      """
      68
      """

  @require-wp-7.0
  Scenario: Generates image to STDOUT with --quiet
    When I run `wp ai generate image "Test prompt" --stdout --quiet | wc -c | tr -d ' '`
    Then STDOUT should be:
      """
      68
      """

  @require-wp-7.0
  Scenario: Generates image to STDOUT when called through runcommand
    Given a check-stdout.php file:
      """
      <?php
      $output = WP_CLI::runcommand(
          'ai generate image prompt --stdout',
          array(
              'launch' => false,
              'return' => true,
          )
      );
      echo 'length:' . strlen( $output ) . "\n";
      echo 'png:' . ( 0 === strpos( $output, "\x89PNG" ) ? 'yes' : 'no' );
      """

    When I run `wp eval-file check-stdout.php`
    Then STDOUT should be:
      """
      length:68
      png:yes
      """

  @require-wp-7.0
  Scenario: Generate image rejects --stdout with --destination-file
    When I try `wp ai generate image "Test prompt" --stdout --destination-file=out.png`
    Then the return code should be 1
    And STDERR should contain:
      """
      --stdout and --destination-file cannot be used together.
      """
    And the out.png file should not exist

  @require-wp-7.0
  Scenario: Generates image with a local image file
    Given a test-image.png file:
      """
      fake-png-data
      """

    When I run `wp ai generate image "Edit this image" --image=test-image.png`
    Then STDOUT should be:
      """
      data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=
      """

  @require-wp-7.0
  Scenario: Generates text with a local image file
    Given a test-image.png file:
      """
      fake-png-data
      """

    When I run `wp ai generate text "Describe this image" --image=test-image.png`
    Then STDOUT should be:
      """
      This is mock-generated text
      """

  @require-wp-7.0
  Scenario: Generate text with image input fails for non-existent local file
    When I try `wp ai generate text "Describe this" --image=/tmp/nonexistent-image-12345.png`
    Then the return code should be 1
    And STDERR should contain:
      """
      Image file not found
      """

  @require-wp-7.0
  Scenario: Generate text with image input fails for non-existent attachment
    When I try `wp ai generate text "Describe this" --image=99999`
    Then the return code should be 1
    And STDERR should contain:
      """
      Attachment with ID 99999 not found
      """

  @require-wp-7.0
  Scenario: Generate text with image input fails for non-image local file
    Given a test-document.txt file:
      """
      hello world
      """

    When I try `wp ai generate text "Describe this" --image=test-document.txt`
    Then the return code should be 1
    And STDERR should contain:
      """
      File does not appear to be an image
      """

  @require-wp-7.0
  Scenario: Generate text with image input fails for non-attachment post
    When I run `wp post create --post_title="Test Post" --post_type=post --post_status=publish --porcelain`
    Then save STDOUT as {POST_ID}

    When I try `wp ai generate text "Describe this" --image={POST_ID}`
    Then the return code should be 1
    And STDERR should contain:
      """
      is not an attachment
      """

  @require-wp-7.0
  Scenario: Generate text with image input treats 0 as a file path
    When I try `wp ai generate text "Describe this image" --image=0`
    Then the return code should be 1
    And STDERR should contain:
      """
      Image file not found: 0
      """
