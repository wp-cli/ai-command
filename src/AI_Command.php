<?php

namespace WP_CLI\AI;

use WP_CLI;
use WP_CLI\Utils;
use WP_CLI_Command;
use WordPress\AiClient\Results\DTO\TokenUsage;

/**
 * Interacts with the WordPress AI Client for text and image generation.
 *
 * ## EXAMPLES
 *
 *     # Check AI capabilities status
 *     $ wp ai status
 *     +------------------+-----------+
 *     | Capability       | Supported |
 *     +------------------+-----------+
 *     | Text Generation  | Yes       |
 *     | Image Generation | No        |
 *     +------------------+-----------+
 *
 *     # Generate text from a prompt
 *     $ wp ai generate text "Write a haiku about WordPress"
 *     Success: Generated text:
 *     Open source and free
 *     Empowering creators
 *     WordPress shines bright
 *
 *     # Generate an image from a prompt
 *     $ wp ai generate image "A futuristic WordPress logo" --destination-file=logo.png
 *     Success: Image saved to logo.png
 *
 *     # Check if a prompt is supported
 *     $ wp ai check "Summarize this text"
 *     Success: Text generation is supported for this prompt.
 *
 * @when after_wp_load
 */
class AI_Command extends WP_CLI_Command {

	/**
	 * Generates AI content.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : Type of content to generate.
	 * ---
	 * options:
	 *   - text
	 *   - image
	 * ---
	 *
	 * <prompt>
	 * : The prompt to send to the AI.
	 *
	 * [--model=<models>]
	 * : Comma-separated list of models in order of preference. Each item is either "provider:model" (e.g., "openai:gpt-4") or just a model ID (e.g., "gpt-4"), which any provider offering that model can match. Example: "openai:gpt-4,anthropic:claude-3". Only the first colon separates the provider from the model, so model IDs may contain colons (e.g., "ollama:llama3.2:3b"). A warning is shown if none of the requested models is available.
	 *
	 * [--provider=<provider>]
	 * : Specific AI provider to use (e.g., "openai", "anthropic", "google").
	 *
	 * [--temperature=<temperature>]
	 * : Temperature for generation, typically between 0.0 and 1.0. Lower is more deterministic.
	 *
	 * [--top-p=<top-p>]
	 * : Top-p (nucleus sampling) parameter. Value between 0.0 and 1.0.
	 *
	 * [--top-k=<top-k>]
	 * : Top-k sampling parameter. Positive integer.
	 *
	 * [--max-tokens=<tokens>]
	 * : Maximum number of tokens to generate.
	 *
	 * [--system-instruction=<instruction>]
	 * : System instruction to guide the AI's behavior.
	 *
	 * [--image=<image>]
	 * : An image to use as input for text or image generation. Can be a local file path, a URL, a data URI, or a WordPress attachment ID.
	 *
	 * [--destination-file=<file>]
	 * : For image generation, path to save the generated image.
	 *
	 * [--stdout]
	 * : Output the whole image using standard output (incompatible with --destination-file=)
	 *
	 * [--format=<format>]
	 * : Output format for text.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate text
	 *     $ wp ai generate text "Explain WordPress in one sentence"
	 *
	 *     # Generate text with specific settings
	 *     $ wp ai generate text "List 3 WordPress features" --temperature=0.1 --max-tokens=100
	 *
	 *     # Generate with top-p and top-k sampling
	 *     $ wp ai generate text "Write a story" --top-p=0.9 --top-k=40
	 *
	 *     # Generate with model preferences
	 *     $ wp ai generate text "Write a haiku" --model=openai:gpt-4,anthropic:claude-3
	 *
	 *     # Generate with system instruction
	 *     $ wp ai generate text "Explain AI" --system-instruction="Explain as if to a 5-year-old"
	 *
	 *     # Generate text from a prompt with an image
	 *     $ wp ai generate text "Describe this image" --image=photo.jpg
	 *
	 *     # Generate alt text for an attachment
	 *     $ wp ai generate text "Generate alt text for this image" --image=42
	 *
	 *     # Generate text with an image URL
	 *     $ wp ai generate text "What is in this image?" --image=https://example.com/photo.jpg
	 *
	 *     # Generate image
	 *     $ wp ai generate image "A minimalist WordPress logo" --destination-file=wp-logo.png
	 *
	 * @param array{0: string, 1: string} $args Positional arguments.
	 * @param array{model: string, provider: string, temperature: float, 'top-p': float, 'top-k': int, 'max-tokens': int, 'system-instruction': string, image?: string, 'destination-file': string, stdout: bool, format: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function generate( $args, $assoc_args ) {
		list( $type, $prompt ) = $args;

		if ( ! wp_supports_ai() ) {
			WP_CLI::error( 'AI features are not supported in this environment.' );
		}

		try {
			$builder           = wp_ai_client_prompt( $prompt );
			$model_preferences = [];

			if ( isset( $assoc_args['provider'] ) ) {
				$builder = $builder->using_provider( $assoc_args['provider'] );
			}

			if ( isset( $assoc_args['model'] ) ) {
				$model_preferences = $this->parse_model_preferences( $assoc_args['model'] );

				$builder = $builder->using_model_preference( ...$model_preferences );
			}

			if ( isset( $assoc_args['temperature'] ) ) {
				$builder = $builder->using_temperature( (float) $assoc_args['temperature'] );
			}

			if ( isset( $assoc_args['top-p'] ) ) {
				$top_p = (float) $assoc_args['top-p'];
				if ( $top_p < 0.0 || $top_p > 1.0 ) {
					WP_CLI::error( 'Top-p must be between 0.0 and 1.0.' );
				}
				$builder = $builder->using_top_p( $top_p );
			}

			if ( isset( $assoc_args['top-k'] ) ) {
				$top_k = (int) $assoc_args['top-k'];
				if ( $top_k <= 0 ) {
					WP_CLI::error( 'Top-k must be a positive integer.' );
				}
				$builder = $builder->using_top_k( $top_k );
			}

			if ( isset( $assoc_args['max-tokens'] ) ) {
				$max_tokens = (int) $assoc_args['max-tokens'];
				if ( $max_tokens <= 0 ) {
					WP_CLI::error( 'Max tokens must be a positive integer.' );
				}
				$builder = $builder->using_max_tokens( $max_tokens );
			}

			if ( isset( $assoc_args['system-instruction'] ) ) {
				$builder = $builder->using_system_instruction( $assoc_args['system-instruction'] );
			}

			if ( 'text' === $type ) {
				if ( isset( $assoc_args['image'] ) ) {
					$builder = $this->with_image_input( $builder, $assoc_args['image'] );
				}
				$this->generate_text( $builder, $assoc_args, $model_preferences );
			} elseif ( 'image' === $type ) {
				if ( isset( $assoc_args['image'] ) ) {
					$builder = $this->with_image_input( $builder, $assoc_args['image'] );
				}
				$this->generate_image( $builder, $assoc_args, $model_preferences );
			}
		} catch ( \Exception $e ) {
			WP_CLI::error( 'AI generation failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Checks whether AI features are supported in the current environment.
	 *
	 * Exits with code 0 if AI features are supported, or code 1 if they are not.
	 *
	 * ## EXAMPLES
	 *
	 *     # Check if AI is supported
	 *     $ wp ai is-supported
	 *     Success: AI features are supported.
	 *
	 * @subcommand is-supported
	 *
	 * @param string[] $args       Positional arguments. Unused.
	 * @param string[] $assoc_args Associative arguments. Unused.
	 * @return void
	 */
	public function is_supported( $args, $assoc_args ) {
		if ( wp_supports_ai() ) {
			WP_CLI::halt( 0 );
		} else {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Checks if a prompt is supported for generation.
	 *
	 * ## OPTIONS
	 *
	 * <prompt>
	 * : The prompt to check.
	 *
	 * [--type=<type>]
	 * : Type to check.
	 * ---
	 * options:
	 *   - text
	 *   - image
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Check if text generation is supported
	 *     $ wp ai check "Write a poem"
	 *
	 *     # Check if image generation is supported
	 *     $ wp ai check "A sunset" --type=image
	 *
	 * @param array{0: string}    $args       Positional arguments.
	 * @param array{type: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function check( $args, $assoc_args ) {
		list( $prompt ) = $args;
		$type           = $assoc_args['type'] ?? 'text';

		if ( ! wp_supports_ai() ) {
			WP_CLI::error( 'AI features are not supported in this environment.' );
		}

		try {
			$builder = wp_ai_client_prompt( $prompt );

			if ( 'text' === $type ) {
				$supported = $builder->is_supported_for_text_generation();
				if ( $supported ) {
					WP_CLI::success( 'Text generation is supported for this prompt.' );
				} else {
					WP_CLI::error( 'Text generation is not supported. Make sure AI provider credentials are configured.' );
				}
			} elseif ( 'image' === $type ) {
				$supported = $builder->is_supported_for_image_generation();
				if ( $supported ) {
					WP_CLI::success( 'Image generation is supported for this prompt.' );
				} else {
					WP_CLI::error( 'Image generation is not supported. Make sure AI provider credentials are configured.' );
				}
			} else {
				WP_CLI::error( 'Invalid type. Must be "text" or "image".' );
			}
		} catch ( \Exception $e ) {
			WP_CLI::error( 'Check failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Checks which AI capabilities are currently supported.
	 *
	 * Checks the environment and credentials to determine which AI operations
	 * are available. Displays a table showing supported capabilities.
	 *
	 * ## OPTIONS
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
	 *     # Check AI status
	 *     $ wp ai status
	 *     +------------------+-----------+
	 *     | capability       | supported |
	 *     +------------------+-----------+
	 *     | Text Generation  | Yes       |
	 *     | Image Generation | No        |
	 *     +------------------+-----------+
	 *
	 * @param string[]              $args       Positional arguments. Unused.
	 * @param array{format: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		try {
			$builder = wp_ai_client_prompt();

			// Check each capability
			$capabilities = array(
				array(
					'capability' => 'Text Generation',
					'supported'  => $builder->is_supported_for_text_generation() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Image Generation',
					'supported'  => $builder->is_supported_for_image_generation() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Text to Speech Generation',
					'supported'  => $builder->is_supported_for_text_to_speech_conversion() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Video Generation',
					'supported'  => $builder->is_supported_for_video_generation() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Speech Generation',
					'supported'  => $builder->is_supported_for_speech_generation() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Music Generation',
					'supported'  => $builder->is_supported_for_music_generation() ? 'Yes' : 'No',
				),
				array(
					'capability' => 'Embedding Generation',
					'supported'  => $builder->is_supported_for_embedding_generation() ? 'Yes' : 'No',
				),
			);

			$format = $assoc_args['format'] ?? 'table';
			WP_CLI\Utils\format_items( $format, $capabilities, array( 'capability', 'supported' ) );
		} catch ( \Exception $e ) {
			WP_CLI::error( 'Status check failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Exits with the message from a generation error.
	 *
	 * When no model supports the request, a hint about provider credentials is added.
	 * Any other error is reported as is.
	 *
	 * @param \WP_Error $error       The error returned by the prompt builder.
	 * @param string    $unsupported Message to use when no model supports the request.
	 * @return never
	 */
	private function error_from_wp_error( $error, $unsupported ) {
		if ( 0 === strpos( $error->get_error_message(), 'No models found' ) ) {
			WP_CLI::error( $unsupported . ' Make sure AI provider credentials are configured.' );
		}

		WP_CLI::error( $error );
	}

	/**
	 * Parses the --model value into a list of model preferences.
	 *
	 * Each comma-separated item is either "provider:model", split at the first
	 * colon only so that model IDs may contain colons, or a bare model ID.
	 *
	 * @param string $value The --model value.
	 * @return array<int, string|array{0: string, 1: string}> List of model IDs and [provider, model] pairs.
	 */
	private function parse_model_preferences( $value ) {
		$preferences = [];

		foreach ( explode( ',', $value ) as $item ) {
			$item = trim( $item );

			if ( false === strpos( $item, ':' ) ) {
				if ( '' === $item ) {
					WP_CLI::error( 'Model must not be empty. Use "provider:model" or a model ID (e.g., "openai:gpt-4" or "gpt-4").' );
				}

				$preferences[] = $item;
				continue;
			}

			list( $provider, $model ) = explode( ':', $item, 2 );

			$provider = trim( $provider );
			$model    = trim( $model );

			if ( '' === $provider || '' === $model ) {
				WP_CLI::error( sprintf( 'Invalid model "%s". Use "provider:model" or a model ID (e.g., "openai:gpt-4" or "gpt-4").', $item ) );
			}

			$preferences[] = [ $provider, $model ];
		}

		return $preferences;
	}

	/**
	 * Warns when the result did not come from any of the requested models.
	 *
	 * @param \WordPress\AiClient\Results\DTO\GenerativeAiResult $result      The generation result.
	 * @param array<int, string|array{0: string, 1: string}>        $preferences Model preferences from --model.
	 * @return void
	 */
	private function warn_if_preference_unmatched( $result, $preferences ) {
		if ( empty( $preferences ) ) {
			return;
		}

		$provider_id = $result->getProviderMetadata()->getId();
		$model_id    = $result->getModelMetadata()->getId();

		foreach ( $preferences as $preference ) {
			if ( is_array( $preference ) ) {
				if ( $preference[0] === $provider_id && $preference[1] === $model_id ) {
					return;
				}
			} elseif ( $preference === $model_id ) {
				return;
			}
		}

		WP_CLI::warning( sprintf( 'None of the requested models are available. Used %s:%s instead.', $provider_id, $model_id ) );
	}

	/**
	 * Generates text from the prompt builder.
	 *
	 * @param \WP_AI_Client_Prompt_Builder                   $builder           The prompt builder.
	 * @param array{format: string}                          $assoc_args        Associative arguments.
	 * @param array<int, string|array{0: string, 1: string}> $model_preferences Model preferences from --model.
	 * @return void
	 */
	private function generate_text( $builder, $assoc_args, $model_preferences = [] ) {
		$format = $assoc_args['format'] ?? 'text';

		$text = $builder->generate_text_result();

		if ( is_wp_error( $text ) ) {
			$this->error_from_wp_error( $text, 'Text generation is not supported.' );
		}

		$this->warn_if_preference_unmatched( $text, $model_preferences );

		if ( 'json' === $format ) {
			$json = json_encode( array( 'text' => $text->toText() ) );
			if ( false === $json ) {
				WP_CLI::error( 'Failed to encode text as JSON: ' . json_last_error_msg() );
			}
			WP_CLI::line( $json );
		} else {
			WP_CLI::line( $text->toText() );
		}

		$token_usage = $text->getTokenUsage()->toArray();

		WP_CLI::debug(
			sprintf(
				"Summary:\nModel used: %s (%s)\nToken usage:\nInput tokens: %s\nOutput tokens: %s\nTotal: %s\n",
				$text->getModelMetadata()->getName(),
				$text->getProviderMetadata()->getName(),
				$token_usage[ TokenUsage::KEY_PROMPT_TOKENS ],
				$token_usage[ TokenUsage::KEY_COMPLETION_TOKENS ],
				$token_usage[ TokenUsage::KEY_TOTAL_TOKENS ]
			),
			'ai'
		);
	}

	/**
	 * Generates an image from the prompt builder.
	 *
	 * @param \WP_AI_Client_Prompt_Builder                    $builder           The prompt builder.
	 * @param array{'destination-file': string, stdout: bool} $assoc_args        Associative arguments.
	 * @param array<int, string|array{0: string, 1: string}>  $model_preferences Model preferences from --model.
	 * @return void
	 */
	private function generate_image( $builder, $assoc_args, $model_preferences = [] ) {
		if ( ! empty( $assoc_args['stdout'] ) && ! empty( $assoc_args['dir'] ) ) {
			WP_CLI::error( '--stdout and --destination-file cannot be used together.' );
		}

		if ( isset( $assoc_args['destination-file'] ) ) {
			$output_path = $assoc_args['destination-file'];
			$parent_dir  = dirname( $output_path );

			if ( ! is_dir( $parent_dir ) ) {
				WP_CLI::error( 'Invalid output directory. Directory does not exist: ' . $parent_dir );
			}
		}

		$image_result = $builder->generate_image_result();

		if ( is_wp_error( $image_result ) ) {
			$this->error_from_wp_error( $image_result, 'Image generation is not supported.' );
		}

		$this->warn_if_preference_unmatched( $image_result, $model_preferences );

		$image_file = $image_result->toImageFile();

		if ( isset( $assoc_args['destination-file'] ) ) {
			$output_path = $assoc_args['destination-file'];
			$output_path = realpath( dirname( $output_path ) ) . DIRECTORY_SEPARATOR . basename( $output_path );

			$data_uri = $image_file->getDataUri();

			$data_parts = $data_uri ? explode( ',', $data_uri, 2 ) : [];
			if ( count( $data_parts ) !== 2 ) {
				WP_CLI::error( 'Invalid image data received.' );
			}

			$base64_data = $data_parts[1];

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$image_data = base64_decode( $base64_data, true );
			if ( false === $image_data ) {
				WP_CLI::error( 'Invalid base64 image data format.' );
			}

			// Save to file
			$result = file_put_contents( $output_path, $image_data );
			if ( false === $result ) {
				WP_CLI::error( 'Failed to save image to ' . $output_path );
			}

			WP_CLI::success( 'Image saved to ' . $output_path );
		} elseif ( Utils\get_flag_value( $assoc_args, 'stdout', false ) ) {
			$data_uri = $image_file->getDataUri();

			$data_parts = $data_uri ? explode( ',', $data_uri, 2 ) : [];
			if ( count( $data_parts ) !== 2 ) {
				WP_CLI::error( 'Invalid image data received.' );
			}

			$base64_data = $data_parts[1];

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$image_data = base64_decode( $base64_data, true );
			if ( false === $image_data ) {
				WP_CLI::error( 'Invalid base64 image data format.' );
			}

			WP_CLI::log( $image_data );
		} else {
			WP_CLI::line( (string) $image_file->getDataUri() );
		}
	}

	/**
	 * Adds image input to the prompt builder.
	 *
	 * Accepts a local file path, a URL (http/https), a data URI, or a WordPress attachment ID.
	 *
	 * @param \WP_AI_Client_Prompt_Builder $builder     The prompt builder.
	 * @param string                       $image_input Local file path, URL, data URI, or attachment ID.
	 * @return \WP_AI_Client_Prompt_Builder The updated prompt builder.
	 */
	private function with_image_input( $builder, $image_input ) {
		// Attachment ID (positive integer string).
		if ( ctype_digit( $image_input ) && (int) $image_input > 0 ) {
			return $this->with_attachment_input( $builder, (int) $image_input );
		}

		// Data URI or remote URL — pass directly to with_file().
		if (
			0 === strpos( $image_input, 'data:' ) ||
			0 === strpos( $image_input, 'http://' ) ||
			0 === strpos( $image_input, 'https://' )
		) {
			return $builder->with_file( $image_input );
		}

		// Local file path.
		return $this->with_local_file_input( $builder, $image_input );
	}

	/**
	 * Adds a WordPress attachment as image input to the prompt builder.
	 *
	 * @param \WP_AI_Client_Prompt_Builder $builder       The prompt builder.
	 * @param int                          $attachment_id The attachment ID.
	 * @return \WP_AI_Client_Prompt_Builder The updated prompt builder.
	 */
	private function with_attachment_input( $builder, $attachment_id ) {
		$attachment = get_post( $attachment_id );

		if ( ! $attachment ) {
			WP_CLI::error( "Attachment with ID {$attachment_id} not found." );
		}

		if ( 'attachment' !== $attachment->post_type ) {
			WP_CLI::error( "Post with ID {$attachment_id} is not an attachment." );
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			WP_CLI::error( "Attachment {$attachment_id} is not an image." );
		}

		$file_path = get_attached_file( $attachment_id );

		if ( $file_path && file_exists( $file_path ) ) {
			$mime_type = get_post_mime_type( $attachment_id );
			if ( ! $mime_type ) {
				WP_CLI::error( "Could not determine MIME type for attachment {$attachment_id}." );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$contents = file_get_contents( $file_path );
			if ( false === $contents ) {
				WP_CLI::error( "Could not read image file for attachment {$attachment_id}." );
			}

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			$data_uri = 'data:' . $mime_type . ';base64,' . base64_encode( $contents );

			return $builder->with_file( $data_uri );
		}

		// Fall back to the attachment URL.
		$image_src = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( $image_src && ! empty( $image_src[0] ) ) {
			return $builder->with_file( $image_src[0] );
		}

		WP_CLI::error( "Could not retrieve image for attachment {$attachment_id}." );
	}

	/**
	 * Adds a local image file as input to the prompt builder.
	 *
	 * @param \WP_AI_Client_Prompt_Builder $builder   The prompt builder.
	 * @param string                       $file_path The local file path.
	 * @return \WP_AI_Client_Prompt_Builder The updated prompt builder.
	 */
	private function with_local_file_input( $builder, $file_path ) {
		if ( ! file_exists( $file_path ) ) {
			WP_CLI::error( "Image file not found: {$file_path}" );
		}

		$filetype  = wp_check_filetype( $file_path );
		$mime_type = $filetype['type'];
		if ( ! $mime_type || 0 !== strpos( $mime_type, 'image/' ) ) {
			WP_CLI::error( "File does not appear to be an image: {$file_path}" );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_get_contents( $file_path );
		if ( false === $contents ) {
			WP_CLI::error( "Could not read image file: {$file_path}" );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$data_uri = 'data:' . $mime_type . ';base64,' . base64_encode( $contents );

		return $builder->with_file( $data_uri );
	}
}
