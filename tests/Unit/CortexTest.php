<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\Prompts\Prompt;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Builders\TextPromptBuilder;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses;
use Cortex\Embeddings\Contracts\Embeddings as EmbeddingsContract;

describe('Cortex', function (): void {
    describe('prompt()', function (): void {
        test('it can create a prompt factory with no arguments', function (): void {
            expect(Cortex::prompt())->toBeInstanceOf(Prompt::class);
        });

        test('it can create a text prompt builder with a string', function (): void {
            $builder = Cortex::prompt('Hello, world!');

            expect($builder)->toBeInstanceOf(TextPromptBuilder::class);
        });

        test('it can create a chat prompt builder with an array of messages', function (): void {
            $builder = Cortex::prompt([
                new UserMessage('Hello'),
            ]);

            expect($builder)->toBeInstanceOf(ChatPromptBuilder::class);
        });

        test('it can create a chat prompt builder with a MessageCollection', function (): void {
            $messages = new MessageCollection([
                new UserMessage('Hello'),
            ]);

            $builder = Cortex::prompt($messages);

            expect($builder)->toBeInstanceOf(ChatPromptBuilder::class);
        });
    });

    describe('llm()', function (): void {
        test('it can get an LLM instance with provider and model', function (): void {
            expect(Cortex::llm('openai', 'gpt-5'))->toBeInstanceOf(OpenAIResponses::class);
        });

        test('it can get an LLM instance via shortcut string', function (): void {
            expect(Cortex::llm('openai/gpt-5'))->toBeInstanceOf(OpenAIResponses::class);
        });

        test('it can get an LLM instance with a closure', function (): void {
            $llm = Cortex::llm('openai', function (LLM $llm): LLM {
                return $llm->withModel('gpt-5');
            });

            expect($llm)->toBeInstanceOf(OpenAIResponses::class)
                ->and($llm->getModel())->toBe('gpt-5');
        });

        test('it can get an LLM instance with a closure and model', function (): void {
            $llm = Cortex::llm('openai/gpt-5', function (LLM $llm): LLM {
                return $llm->withTemperature(0.5);
            });

            expect($llm)->toBeInstanceOf(OpenAIResponses::class)
                ->and($llm->getModel())->toBe('gpt-5')
                ->and($llm->getTemperature())->toBe(0.5);
        });

        test('it can get an LLM instance with null provider', function (): void {
            $llm = Cortex::llm(null);

            expect($llm)->toBeInstanceOf(LLM::class);
        });
    });

    describe('embeddings()', function (): void {
        beforeEach(function (): void {
            // Configure embeddings settings for tests
            config([
                'cortex.embeddings.default' => 'openai',
                'cortex.embeddings.openai' => [
                    'default_model' => 'text-embedding-3-small',
                    'default_dimensions' => 1536,
                ],
                'cortex.providers.openai' => [
                    'api_key' => env('OPENAI_API_KEY', 'test-key'),
                    'organization' => null,
                    'base_uri' => null,
                ],
            ]);
        });

        test('it can get an embeddings instance with driver', function (): void {
            $embeddings = Cortex::embeddings('openai');

            expect($embeddings)->toBeInstanceOf(EmbeddingsContract::class);
        });

        test('it can get an embeddings instance with driver and model', function (): void {
            $embeddings = Cortex::embeddings('openai', 'text-embedding-3-small');

            expect($embeddings)->toBeInstanceOf(EmbeddingsContract::class);
        });

        test('it can get an embeddings instance with a closure', function (): void {
            $embeddings = Cortex::embeddings('openai', function (EmbeddingsContract $embeddings): EmbeddingsContract {
                return $embeddings->withModel('text-embedding-3-small');
            });

            expect($embeddings)->toBeInstanceOf(EmbeddingsContract::class);
        });

        test('it can get an embeddings instance with null driver', function (): void {
            $embeddings = Cortex::embeddings(null);

            expect($embeddings)->toBeInstanceOf(EmbeddingsContract::class);
        });
    });

    describe('agent()', function (): void {
        test('it can get a GenericAgentBuilder with no name', function (): void {
            expect(Cortex::agent())->toBeInstanceOf(GenericAgentBuilder::class);
        });

        test('it can get an agent from registry by name', function (): void {
            // Register a test agent first
            $testAgent = new Agent(
                id: 'test-agent',
                prompt: 'You are a test agent.',
            );

            Cortex::registerAgent($testAgent);

            $agent = Cortex::agent('test-agent');

            expect($agent)->toBeInstanceOf(Agent::class);
            expect($agent->getId())->toBe('test-agent');
        });
    });

    describe('registerAgent()', function (): void {
        test('it can register an agent instance', function (): void {
            $agent = new Agent(
                id: 'registered-agent',
                prompt: 'You are a registered agent.',
            );

            Cortex::registerAgent($agent);

            expect(Cortex::agent('registered-agent'))->toBeInstanceOf(Agent::class);
        });

        test('it can register an agent with a name override', function (): void {
            $agent = new Agent(
                id: 'original-name',
                prompt: 'You are an agent.',
            );

            Cortex::registerAgent($agent, 'override-name');

            expect(Cortex::agent('override-name'))->toBeInstanceOf(Agent::class);
            expect(Cortex::agent('override-name')->getId())->toBe('original-name');
        });
    });
});
