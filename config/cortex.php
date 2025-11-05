<?php

declare(strict_types=1);

use Cortex\ModelInfo\Providers\OllamaModelInfoProvider;
use Cortex\ModelInfo\Providers\LiteLLMModelInfoProvider;
use Cortex\ModelInfo\Providers\LMStudioModelInfoProvider;

return [
    /*
    |--------------------------------------------------------------------------
    | LLM Providers
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the LLM "providers" for your application.
    | Feel free to add/remove providers as needed.
    |
    | Supported drivers: "openai", "anthropic"
    */
    'llm' => [
        'default' => env('CORTEX_DEFAULT_LLM', 'openai'),

        'openai' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('OPENAI_API_KEY', ''),
                'base_uri' => env('OPENAI_BASE_URI'),
                'organization' => env('OPENAI_ORGANIZATION'),
            ],
            'default_model' => 'gpt-4o',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'anthropic' => [
            'driver' => 'anthropic',
            'options' => [
                'api_key' => env('ANTHROPIC_API_KEY', ''),
                'headers' => [],
            ],
            'default_model' => 'claude-3-7-sonnet-20250219',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => 1024,
                'top_p' => null,
            ],
        ],

        'groq' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('GROQ_API_KEY', ''),
                'base_uri' => env('GROQ_BASE_URI', 'https://api.groq.com/openai/v1'),
            ],
            'default_model' => 'llama-3.1-8b-instant',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'ollama' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => 'ollama',
                'base_uri' => env('OLLAMA_BASE_URI', 'http://localhost:11434/v1'),
            ],
            'default_model' => 'gemma3:12b',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'lmstudio' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => 'lmstudio',
                'base_uri' => env('LMSTUDIO_BASE_URI', 'http://localhost:1234/v1'),
            ],
            'default_model' => 'qwen2.5-14b-instruct-mlx',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'xai' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('XAI_API_KEY', ''),
                'base_uri' => env('XAI_BASE_URI', 'https://api.x.ai/v1'),
            ],
            'default_model' => 'grok-2-1212',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'gemini' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('GEMINI_API_KEY', ''),
                'base_uri' => env('GEMINI_BASE_URI', 'https://generativelanguage.googleapis.com/v1beta/openai'),
            ],
            'default_model' => 'gemini-1.5-flash',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'mistral' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('MISTRAL_API_KEY', ''),
                'base_uri' => env('MISTRAL_BASE_URI', 'https://api.mistral.ai/v1'),
            ],
            'default_model' => 'mistral-large-latest',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'together' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('TOGETHER_API_KEY', ''),
                'base_uri' => env('TOGETHER_BASE_URI', 'https://api.together.xyz/v1'),
            ],
            'default_model' => 'meta-llama/Meta-Llama-3.1-8B-Instruct-Turbo',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'openrouter' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('OPENROUTER_API_KEY', ''),
                'base_uri' => env('OPENROUTER_BASE_URI', 'https://openrouter.ai/api/v1'),
            ],
            'default_model' => 'anthropic/claude-3.5-sonnet',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'deepseek' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('DEEPSEEK_API_KEY', ''),
                'base_uri' => env('DEEPSEEK_BASE_URI', 'https://api.deepseek.com/v1'),
            ],
            'default_model' => 'deepseek-chat',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],

        'github' => [
            'driver' => 'openai',
            'options' => [
                // 'api_key' => env('GITHUB_API_KEY', ''),
                'base_uri' => env('GITHUB_BASE_URI', 'https://models.github.ai/inference'),
                'headers' => [
                    'api-key' => env('GITHUB_API_KEY', ''),
                ],
            ],
            'default_model' => 'openai/gpt-4.1-mini',
            'default_parameters' => [
                'temperature' => null,
                'max_tokens' => null,
                'top_p' => null,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Servers
    |--------------------------------------------------------------------------
    |
    | Specify any MCP servers that you wish to use.
    |
    */
    'mcp_servers' => [
        'default' => env('CORTEX_DEFAULT_MCP_SERVER', 'local_http'),

        /*
         * Example from https://github.com/modelcontextprotocol/servers/tree/main/src/everything
         * Feel free to remove this and add something actually useful!
         */
        'local_http' => [
            'transport' => 'http',
            'url' => 'http://localhost:3001/sse',
        ],

        // 'tavily' => [
        //     'transport' => 'http',
        //     'url' => 'https://mcp.tavily.com/mcp/?tavilyApiKey=' . env('TAVILY_API_KEY'),
        // ],

        // 'tavily' => [
        //     'transport' => 'stdio',
        //     'command' => 'npx',
        //     'args' => [
        //         '-y',
        //         'mcp-remote',
        //         'https://mcp.tavily.com/mcp/?tavilyApiKey=' . env('TAVILY_API_KEY'),
        //     ],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Prompt Factories
    |--------------------------------------------------------------------------
    |
    | Here you may define the prompt factories.
    |
    | Supported drivers: "langfuse", "mcp"
    |
    */
    'prompt_factory' => [
        'default' => env('CORTEX_DEFAULT_PROMPT_FACTORY', 'langfuse'),

        'langfuse' => [
            'username' => env('LANGFUSE_USERNAME', ''),
            'password' => env('LANGFUSE_PASSWORD', ''),
            'base_uri' => env('LANGFUSE_BASE_URI', 'https://cloud.langfuse.com'),

            'cache' => [
                'enabled' => env('CORTEX_PROMPT_CACHE_ENABLED', false),
                'store' => env('CORTEX_PROMPT_CACHE_STORE', null),
                'ttl' => env('CORTEX_PROMPT_CACHE_TTL', 3600),
            ],
        ],

        'mcp' => [
            /** References an MCP server defined above. */
            'server' => env('CORTEX_MCP_PROMPT_SERVER', 'local_http'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Embedding Providers
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the embedding "providers" for your application.
    |
    | Supported drivers: "openai", "ollama"
    |
    */
    'embedding' => [
        'default' => env('CORTEX_DEFAULT_EMBEDDING_DRIVER', 'openai'),

        'openai' => [
            'driver' => 'openai',
            'options' => [
                'api_key' => env('OPENAI_API_KEY', ''),
                'base_uri' => env('OPENAI_BASE_URI'),
                'organization' => env('OPENAI_ORGANIZATION'),
            ],
            'default_model' => 'text-embedding-3-small',
            'default_dimensions' => 1536,
        ],

        'ollama' => [
            'driver' => 'ollama',
            'options' => [
                'base_url' => env('OLLAMA_BASE_URI', 'http://localhost:1234'),
            ],
            'default_model' => 'nomic-embed-text',
            'default_dimensions' => 768,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Info
    |--------------------------------------------------------------------------
    |
    | Configuration for how model info/capabilities are retrieved.
    |
    | @see https://github.com/cortexphp/model-info
    |
    */
    'model_info' => [

        /**
         * Whether to check a models features before attempting to use it.
         * Set to false by default, to ensure a given model feature is available.
         */
        'ignore_features' => env('CORTEX_MODEL_INFO_IGNORE_FEATURES', false),

        'providers' => [
            OllamaModelInfoProvider::class => [
                'host' => env('OLLAMA_BASE_URI', 'http://localhost:11434'),
            ],
            LMStudioModelInfoProvider::class => [
                'host' => env('LMSTUDIO_BASE_URI', 'http://localhost:1234'),
            ],
            LiteLLMModelInfoProvider::class => [
                'host' => env('LITELLM_BASE_URI'),
                'apiKey' => env('LITELLM_API_KEY'),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Agents
    |--------------------------------------------------------------------------
    |
    | Configure agent auto-discovery from your Laravel application.
    | All agents must extend the AbstractAgent class.
    |
    | Agents can be registered in two ways:
    |
    | 1. Auto-discovery: Automatically discover agents from the configured path
    | 2. Manual registration: Use Agent::register() or AgentRegistry::register()
    |
    | Example manual registration in service provider:
    | use Cortex\Facades\Agent;
    |
    | public function boot(): void
    | {
    |     Agent::register('weather', App\Agents\WeatherAgent::class);
    |     // Or with an instance:
    |     Agent::register('custom', new Agent(...));
    | }
    |
    | Usage:
    | $agent = Cortex::agent('weather-agent');
    | $result = $agent->invoke([], ['location' => 'New York']);
    |
    */
    'agents' => [
        /*
         * Enable automatic discovery of agents from the configured path.
         */
        'auto_discover' => env('CORTEX_AGENTS_AUTO_DISCOVER', true),

        /*
         * The directory path where agents are located.
         * Defaults to app_path('Agents').
         * Agents will be discovered from this directory and its subdirectories.
         */
        'path' => env('CORTEX_AGENTS_PATH', null),
    ],

    /*
     * Configure the cache settings.
     */
    'cache' => [
        'enabled' => env('CORTEX_CACHE_ENABLED', false),
        'store' => env('CORTEX_CACHE_STORE', null),
        'ttl' => env('CORTEX_CACHE_TTL', 3600),
    ],
];
