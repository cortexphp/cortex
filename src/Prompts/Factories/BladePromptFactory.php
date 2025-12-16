<?php

declare(strict_types=1);

namespace Cortex\Prompts\Factories;

use Throwable;
use InvalidArgumentException;
use Illuminate\Support\Collection;
use Cortex\Exceptions\PromptException;
use Cortex\Prompts\BladePromptContext;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Compilers\BladeCompiler;
use Cortex\Prompts\Contracts\PromptFactory;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class BladePromptFactory implements PromptFactory
{
    protected bool $pathAdded = false;

    /**
     * Laravel reserved variables that should be filtered out when extracting variables.
     */
    public const array LARAVEL_RESERVED_VARIABLES = [
        'this', 'app', 'request', 'response', 'view', 'errors', 'auth',
        'session', 'route', 'url', 'asset', 'config', 'env', 'old', 'csrf_token',
    ];

    public function __construct(
        protected ?string $path = null,
    ) {}

    /**
     * Ensure the custom path is added to Laravel's view finder.
     */
    protected function ensurePathAdded(): void
    {
        if ($this->pathAdded || $this->path === null) {
            return;
        }

        $finder = app('view')->getFinder();
        $finder->addLocation($this->path);

        $this->pathAdded = true;
    }

    /**
     * Make a prompt template from the given Blade view.
     *
     * @param string $name The name of the Blade view (e.g. 'prompts.chat')
     * @param array<string, mixed> $options Initial data to pass to the view
     */
    public function make(string $name, array $options = []): PromptTemplate
    {
        // Ensure the custom path is added to Laravel's view finder
        $this->ensurePathAdded();

        // Get the Blade file path
        try {
            $finder = app('view')->getFinder();
            $viewPath = $finder->find($name);
        } catch (InvalidArgumentException $e) {
            throw new PromptException('Blade view not found: ' . $name, 0, $e);
        }

        $contents = file_get_contents($viewPath);

        if ($contents === false) {
            throw new PromptException('Could not read Blade view: ' . $name);
        }

        // Start capturing configuration
        BladePromptContext::start();

        try {
            // Check if the Blade file contains conditionals
            $hasConditionals = $this->hasConditionals($contents);

            if ($hasConditionals) {
                // For files with conditionals, capture config by rendering once
                // then create a template that re-renders during format()
                $this->captureConfigFromRender($name, $contents);
                $config = BladePromptContext::getConfig();

                return $this->createConditionalTemplate($name, $config, $options);
            }

            // For non-conditional templates, render once with minimal variables to capture config
            // The PHP block will execute during compilation to capture configuration
            // We need to provide some variables to avoid Blade errors, but we'll parse messages directly
            // Extract minimal placeholder variables just for rendering (to avoid errors)
            $placeholderVars = $this->extractPlaceholderVariables($contents);
            view($name, $placeholderVars)->render();

            // Get captured configuration (from PHP block execution during Blade compilation)
            $config = BladePromptContext::getConfig();

            // Parse messages directly from file contents without rendering variables
            $messages = $this->parseMessagesFromBladeFile($contents);

            // Build the prompt using ChatPromptBuilder
            $builder = new ChatPromptBuilder();
            $builder->initialVariables($options);

            if (isset($config['inputSchema'])) {
                $builder->inputSchema($config['inputSchema']);
            }

            if (isset($config['llm']) && ! empty($config['llm']['provider'])) {
                $metadata = $this->configToMetadata($config);

                if ($metadata !== null) {
                    $builder->setMetadata($metadata);
                }
            }

            $builder->messages($messages);

            return $builder->build()->withCompiler(new BladeCompiler());
        } finally {
            // Always clear context
            BladePromptContext::clear();
        }
    }

    /**
     * Capture configuration by rendering the view (Blade will execute the PHP block).
     *
     * @param string $viewName The name of the Blade view
     * @param string $contents The contents of the Blade file
     */
    protected function captureConfigFromRender(string $viewName, string $contents): void
    {
        // Extract placeholder variables so conditionals don't fail during render
        $placeholderVars = $this->extractPlaceholderVariables($contents);

        // Render with placeholder variables to execute the PHP block
        // We don't care about the output, just need the config captured
        view($viewName, $placeholderVars)->render();
    }

    /**
     * Parse messages directly from Blade file contents without rendering variables.
     *
     * @param string $contents The Blade file contents
     *
     * @return array<int, \Cortex\LLM\Contracts\Message>
     */
    protected function parseMessagesFromBladeFile(string $contents): array
    {
        $messages = [];
        $contentWithoutPhp = preg_replace('/<\?php.*?\?>/s', '', $contents);

        if (preg_match_all('/@system\s*(.*?)@endsystem/s', (string) $contentWithoutPhp, $systemMatches, PREG_SET_ORDER)) {
            foreach ($systemMatches as $match) {
                $content = trim($match[1]);

                if ($content !== '') {
                    $messages[] = new SystemMessage($content);
                }
            }
        }

        if (preg_match_all('/@user\s*(.*?)@enduser/s', (string) $contentWithoutPhp, $userMatches, PREG_SET_ORDER)) {
            foreach ($userMatches as $match) {
                $content = trim($match[1]);

                if ($content !== '') {
                    $messages[] = new UserMessage($content);
                }
            }
        }

        if (preg_match_all('/@assistant\s*(.*?)@endassistant/s', (string) $contentWithoutPhp, $assistantMatches, PREG_SET_ORDER)) {
            foreach ($assistantMatches as $match) {
                $content = trim($match[1]);

                if ($content !== '') {
                    $messages[] = new AssistantMessage($content);
                }
            }
        }

        if (preg_match_all('/@tool\s*\(([^)]+)\)\s*(.*?)@endtool/s', (string) $contentWithoutPhp, $toolMatches, PREG_SET_ORDER)) {
            foreach ($toolMatches as $match) {
                $toolCallId = trim($match[1], ' "\'');
                $content = trim($match[2]);

                if ($content !== '') {
                    $messages[] = new ToolMessage($content, $toolCallId);
                }
            }
        }

        if ($messages === []) {
            $content = trim((string) $contentWithoutPhp);
            $content = preg_replace('/@(system|user|assistant|tool).*?@end(?:system|user|assistant|tool)/s', '', $content);
            $content = trim((string) $content);

            if ($content !== '') {
                $messages[] = new UserMessage($content);
            }
        }

        return $messages;
    }

    /**
     * Parse messages from the rendered Blade output.
     *
     * @param string $rendered The rendered Blade output
     * @param array<string, mixed> $variables The variables used for rendering
     *
     * @return array<int, \Cortex\LLM\Contracts\Message>
     */
    protected function parseMessagesFromRendered(string $rendered, array $variables): array
    {
        $messages = [];

        // Parse the rendered output for <cortex-message> tags
        preg_match_all(
            '/<cortex-message\s+role="([^"]+)"(?:\s+tool_call_id="([^"]+)")?\s*>(.*?)<\/cortex-message>/s',
            $rendered,
            $matches,
            PREG_SET_ORDER,
        );

        if ($matches === []) {
            // Fallback: treat entire rendered output as single user message
            $content = trim($rendered);

            if ($content !== '') {
                $content = $this->restoreVariablePlaceholders($content, $variables);
                $messages[] = new UserMessage($content);
            }

            return $messages;
        }

        foreach ($matches as $match) {
            $role = $match[1];
            $toolCallId = $match[2] !== '' ? $match[2] : null;
            $content = trim($match[3]);

            // Restore variable placeholders if needed
            if (str_contains($content, '__VAR_')) {
                $content = $this->restoreVariablePlaceholders($content, $variables);
            }

            $message = match ($role) {
                'system' => new SystemMessage($content),
                'user' => new UserMessage($content),
                'assistant' => new AssistantMessage($content),
                'tool' => new ToolMessage($content, $toolCallId ?? ''),
                default => throw new PromptException('Unknown message role: ' . $role),
            };

            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * Restore variable placeholders in content.
     * Replaces __VAR_variable__ with {{ $variable }} syntax (Blade format).
     *
     * @param string $content The content with placeholders
     * @param array<string, mixed> $variables The variables mapping
     */
    protected function restoreVariablePlaceholders(string $content, array $variables): string
    {
        // Restore placeholder variables to Blade syntax
        foreach ($variables as $varName => $placeholder) {
            if (is_string($placeholder)) {
                $content = str_replace($placeholder, '{{ $' . $varName . ' }}', $content);
            }
        }

        return $content;
    }

    /**
     * Check if the Blade file contains conditionals that need dynamic evaluation.
     *
     * @param string $contents The contents of the Blade file
     */
    protected function hasConditionals(string $contents): bool
    {
        // Check for common Blade conditional directives
        return (bool) preg_match('/@(if|unless|isset|empty|switch|foreach|for|while)\s*\(/', $contents);
    }

    /**
     * Create a template that re-renders the Blade view during format() to handle conditionals.
     *
     * @param string $viewName The name of the Blade view
     * @param array<string, mixed> $config The captured configuration
     * @param array<string, mixed> $options Initial variables
     */
    protected function createConditionalTemplate(string $viewName, array $config, array $options): ChatPromptTemplate
    {
        // Create a template that overrides format() to re-render the Blade view
        return new class ($viewName, $config, $options, $this) extends ChatPromptTemplate {
            /**
             * @param string $viewName The name of the Blade view
             * @param array<string, mixed> $config The captured configuration
             * @param array<string, mixed> $options Initial variables
             */
            public function __construct(
                private readonly string $viewName,
                private array $config,
                array $options,
                private readonly BladePromptFactory $factory,
            ) {
                // Create a placeholder message collection - will be replaced during format()
                parent::__construct(
                    messages: [new UserMessage('__PLACEHOLDER__')],
                    initialVariables: $options,
                    metadata: $this->buildMetadata(),
                    inputSchema: $this->buildInputSchema(),
                );

                // Set the Blade compiler for this template
                $this->compiler = new BladeCompiler();
            }

            /**
             * @param array<string, mixed>|null $variables Variables to format the template with
             */
            public function format(?array $variables = null): MessageCollection
            {
                $variables = array_merge($this->initialVariables, $variables ?? []);

                if ($this->strict && $variables !== []) {
                    $this->inputSchema->validate($variables);
                }

                // Re-render the Blade view with actual variables
                $messages = $this->factory->renderBladeView($this->viewName, $variables);

                return new MessageCollection($messages);
            }

            public function variables(): Collection
            {
                // Extract variables from the Blade file
                try {
                    $finder = app('view')->getFinder();
                    $viewPath = $finder->find($this->viewName);
                    $contents = file_get_contents($viewPath);

                    preg_match_all('/\$(\w+)/', $contents, $matches);
                    $variableNames = array_unique($matches[1]);

                    return collect($variableNames)->filter(function (string $name): bool {
                        return ! in_array($name, BladePromptFactory::LARAVEL_RESERVED_VARIABLES, true);
                    });
                } catch (Throwable) {
                    return collect();
                }
            }

            private function buildMetadata(): ?PromptMetadata
            {
                if (! isset($this->config['llm']) || empty($this->config['llm']['provider'])) {
                    return null;
                }

                $llm = $this->config['llm'];
                $structuredOutput = $this->config['structuredOutput'] ?? null;

                return new PromptMetadata(
                    provider: $llm['provider'] ?? null,
                    model: $llm['model'] ?? null,
                    parameters: $llm['parameters'] ?? [],
                    tools: $this->config['tools'] ?? [],
                    structuredOutput: $structuredOutput,
                    structuredOutputMode: $this->config['structuredOutputMode'] ?? StructuredOutputMode::Auto,
                );
            }

            private function buildInputSchema(): ?ObjectSchema
            {
                return $this->config['inputSchema'] ?? null;
            }
        };
    }

    /**
     * Extract placeholder variables from the Blade file for initial parsing.
     *
     * @param string $originalContents The contents of the Blade file
     *
     * @return array<string, mixed> Map of variable names to placeholder values
     */
    protected function extractPlaceholderVariables(string $originalContents): array
    {
        // Extract all variable names from the original Blade file
        preg_match_all('/\$(\w+)/', $originalContents, $varMatches);
        $allVariables = array_unique($varMatches[1]);

        // Remove PHP reserved variables and common Laravel variables
        $variableNames = array_filter($allVariables, function (string $name): bool {
            return ! in_array($name, BladePromptFactory::LARAVEL_RESERVED_VARIABLES, true);
        });

        // Check which variables are used in conditionals
        preg_match_all('/@(if|unless|isset|empty)\s*\(\s*\$(\w+)/', $originalContents, $conditionalMatches);
        $conditionalVariables = array_unique($conditionalMatches[2]);

        // Create placeholder variables
        $variables = [];
        foreach ($variableNames as $varName) {
            $variables[$varName] = in_array($varName, $conditionalVariables, true) ? false : '__VAR_' . $varName . '__';
        }

        return $variables;
    }

    /**
     * Render the Blade view and extract messages from the output.
     * Used by conditional templates during format().
     *
     * @param string $viewName The name of the Blade view
     * @param array<string, mixed> $variables The variables to pass to the view
     *
     * @return array<int, \Cortex\LLM\Contracts\Message>
     */
    public function renderBladeView(string $viewName, array $variables): array
    {
        // Render the Blade view with actual variables
        $rendered = view($viewName, $variables)->render();

        // Parse messages from rendered output
        return $this->parseMessagesFromRendered($rendered, $variables);
    }

    /**
     * Convert captured config to PromptMetadata.
     *
     * @param array<string, mixed> $config
     */
    protected function configToMetadata(array $config): ?PromptMetadata
    {
        if (! isset($config['llm']) || empty($config['llm']['provider'])) {
            return null;
        }

        $llm = $config['llm'];
        $structuredOutput = $config['structuredOutput'] ?? null;

        return new PromptMetadata(
            provider: $llm['provider'] ?? null,
            model: $llm['model'] ?? null,
            parameters: $llm['parameters'] ?? [],
            tools: $config['tools'] ?? [],
            structuredOutput: $structuredOutput,
            structuredOutputMode: $config['structuredOutputMode'] ?? StructuredOutputMode::Auto,
        );
    }
}
