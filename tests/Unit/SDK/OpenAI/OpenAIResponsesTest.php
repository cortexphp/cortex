<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\SDK\OpenAI;

use Generator;
use Cortex\SDK\OpenAI\OpenAI;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Cortex\SDK\OpenAI\Data\Responses\Meta;
use Cortex\SDK\OpenAI\Data\Responses\Usage;
use Cortex\SDK\OpenAI\Data\Responses\Response;
use Cortex\SDK\OpenAI\Requests\CreateResponse;
use Cortex\SDK\OpenAI\Data\Responses\ResponseStream;
use Cortex\SDK\OpenAI\Data\Responses\Message\OutputText;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\ReasoningOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCreated;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseInProgress;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\FunctionToolCallOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDelta;

describe('Non-streaming', function (): void {
    test('it can create a response', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/simple'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\Response $response */
        $response = $openai->responses()->create([
            'model' => 'gpt-4o-mini',
            'max_output_tokens' => 1024,
            'input' => 'Hello, how are you?',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->output)->toHaveCount(1)
            ->and($response->output[0])->toBeInstanceOf(MessageOutputItem::class)
            ->and($response->output[0]->content)->toHaveCount(1)
            ->and($response->output[0]->content[0])->toBeInstanceOf(OutputText::class)
            ->and($response->output[0]->content[0]->text)->toBe("Hello! I'm doing well, thank you. How about you?")
            ->and($response->getMeta())->toBeInstanceOf(Meta::class)
            ->and($response->usage)->toBeInstanceOf(Usage::class)
            ->and($response->usage->inputTokens)->toBe(13)
            ->and($response->usage->outputTokens)->toBe(14)
            ->and($response->usage->totalTokens)->toBe(27);

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });

    test('it can create a response with reasoning', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/reasoning'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\Response $response */
        $response = $openai->responses()->create([
            'model' => 'gpt-5-mini',
            'max_output_tokens' => 2048,
            'reasoning' => [
                'effort' => 'low',
            ],
            'input' => 'What is the weight of the moon?',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->output)->toHaveCount(2)
            ->and($response->output[0])->toBeInstanceOf(ReasoningOutputItem::class)
            ->and($response->output[0]->id)->toBe('rs_0aac962cf73a606600696ec13b527c819589b98e8125e4a263')
            ->and($response->output[0]->summary)->toBeArray()
            ->and($response->output[0]->summary)->toBeEmpty()
            ->and($response->output[0]->content)->toBeArray()
            ->and($response->output[0]->status)->toBe('completed')
            ->and($response->output[1])->toBeInstanceOf(MessageOutputItem::class)
            ->and($response->output[1]->id)->toBe('msg_0aac962cf73a606600696ec142bf6c8195bcc3b061c651d79a')
            ->and($response->output[1]->status)->toBe('completed')
            ->and($response->output[1]->content)->toHaveCount(1)
            ->and($response->output[1]->content[0])->toBeInstanceOf(OutputText::class)
            ->and($response->output[1]->content[0]->text)->toContain('Mass of the Moon')
            ->and($response->output[1]->content[0]->text)->toContain('7.3477')
            ->and($response->usage)->toBeInstanceOf(Usage::class)
            ->and($response->usage->inputTokens)->toBe(14)
            ->and($response->usage->outputTokens)->toBe(729)
            ->and($response->usage->totalTokens)->toBe(743);

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });

    test('it can create a response with function call', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/function-call'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\Response $response */
        $response = $openai->responses()->create([
            'model' => 'gpt-4o-mini',
            'max_output_tokens' => 1024,
            'tools' => [
                [
                    'type' => 'function',
                    'name' => 'get_weather',
                    'description' => 'Get the current weather in a given location',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'location' => [
                                'type' => 'string',
                                'description' => 'The city and country, e.g. Manchester, UK',
                            ],
                            'unit' => [
                                'type' => 'string',
                                'enum' => ['celsius', 'fahrenheit'],
                                'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
                            ],
                        ],
                        'required' => ['location'],
                    ],
                ],
            ],
            'input' => 'What is the weather in Manchester?',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->output)->toHaveCount(1)
            ->and($response->output[0])->toBeInstanceOf(FunctionToolCallOutputItem::class)
            ->and($response->output[0]->id)->toBe('fc_00826c2ea443aee900696ec238c1348198b92b47a1894ce3b2')
            ->and($response->output[0]->name)->toBe('get_weather')
            ->and($response->output[0]->status)->toBe('completed')
            ->and($response->output[0]->callId)->toBe('call_sXyT5eGTVisSbFWEBSjquORK')
            ->and($response->output[0]->arguments)->toBe('{"location":"Manchester, UK","unit":"celsius"}')
            ->and($response->usage)->toBeInstanceOf(Usage::class)
            ->and($response->usage->inputTokens)->toBe(86)
            ->and($response->usage->outputTokens)->toBe(22)
            ->and($response->usage->totalTokens)->toBe(108);

        // Verify the arguments can be decoded
        $arguments = json_decode((string) $response->output[0]->arguments, true);
        expect($arguments)->toBeArray()
            ->and($arguments['location'])->toBe('Manchester, UK')
            ->and($arguments['unit'])->toBe('celsius');

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });

    test('it can create a response with structured output', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/structured-output'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\Response $response */
        $response = $openai->responses()->create([
            'model' => 'gpt-4o-mini',
            'max_output_tokens' => 1024,
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'contact_info',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => [
                                'type' => 'string',
                            ],
                            'email' => [
                                'type' => 'string',
                            ],
                            'plan_interest' => [
                                'type' => 'string',
                            ],
                            'demo_requested' => [
                                'type' => 'boolean',
                            ],
                        ],
                        'required' => ['name', 'email', 'plan_interest', 'demo_requested'],
                        'additionalProperties' => false,
                    ],
                    'strict' => true,
                ],
            ],
            'input' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->output)->toHaveCount(1)
            ->and($response->output[0])->toBeInstanceOf(MessageOutputItem::class)
            ->and($response->output[0]->id)->toBe('msg_07a7b0581caf103c00696ec3bde9d48198a397d1c7de974e6e')
            ->and($response->output[0]->status)->toBe('completed')
            ->and($response->output[0]->content)->toHaveCount(1)
            ->and($response->output[0]->content[0])->toBeInstanceOf(OutputText::class)
            ->and($response->output[0]->content[0]->text)->toBeJson()
            ->and($response->output[0]->content[0]->text)->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')
            ->and($response->usage)->toBeInstanceOf(Usage::class)
            ->and($response->usage->inputTokens)->toBe(88)
            ->and($response->usage->outputTokens)->toBe(23)
            ->and($response->usage->totalTokens)->toBe(111);

        // Verify the JSON can be decoded and has expected structure
        $decoded = json_decode((string) $response->output[0]->content[0]->text, true);

        expect($decoded)->toBeArray()
            ->and($decoded['name'])->toBe('John Smith')
            ->and($decoded['email'])->toBe('john@example.com')
            ->and($decoded['plan_interest'])->toBe('Enterprise')
            ->and($decoded['demo_requested'])->toBeTrue();

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });
});

describe('Streaming responses', function (): void {
    test('it can create a streamed response', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\ResponseStream $response */
        $response = $openai->responses()->stream([
            'model' => 'gpt-5-nano',
            'max_output_tokens' => 1024,
            'input' => 'Hello, how are you?',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(ResponseStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(48)
            ->and($events[0])->toBeInstanceOf(ResponseCreated::class)
            ->and($events[1])->toBeInstanceOf(ResponseInProgress::class)

            // Reasoning (none)
            ->and($events[2])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[2]->item)->toBeInstanceOf(ReasoningOutputItem::class)
            ->and($events[3])->toBeInstanceOf(ResponseOutputItemDone::class)

            // Text
            ->and($events[4])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[4]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[5])->toBeInstanceOf(ResponseContentPartAdded::class)
            ->and($events[5]->part)->toBeInstanceOf(OutputText::class)
            ->and($events[6])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[44])->toBeInstanceOf(ResponseOutputTextDone::class)
            ->and($events[45])->toBeInstanceOf(ResponseContentPartDone::class)
            ->and($events[46])->toBeInstanceOf(ResponseOutputItemDone::class)
            ->and($events[46]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[46]->item->content)->toHaveCount(1)
            ->and($events[46]->item->content[0])->toBeInstanceOf(OutputText::class)
            ->and($events[46]->item->content[0]->text)->toBe('Hello! I’m here and ready to help. How can I assist you today? If you’re not sure, tell me what you’re working on or what you’d like to do.')

            // Finished
            ->and($events[47])->toBeInstanceOf(ResponseCompleted::class);

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });

    test('it can create a streamed response with reasoning', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/reasoning-streamed'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\ResponseStream $response */
        $response = $openai->responses()->stream([
            'model' => 'gpt-5-mini',
            'max_output_tokens' => 2048,
            'input' => 'What is the weight of the moon?',
            'reasoning' => [
                'effort' => 'low',
            ],
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(ResponseStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(216)
            ->and($events[0])->toBeInstanceOf(ResponseCreated::class)
            ->and($events[1])->toBeInstanceOf(ResponseInProgress::class)

            // Reasoning output item (empty)
            ->and($events[2])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[2]->item)->toBeInstanceOf(ReasoningOutputItem::class)
            ->and($events[2]->item->id)->toBe('rs_03487c3cf35c7c9500696ec5000dbc8199b883ee3291f29f93')
            ->and($events[2]->item->summary)->toBeEmpty()
            ->and($events[3])->toBeInstanceOf(ResponseOutputItemDone::class)

            // Message output item
            ->and($events[4])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[4]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[4]->item->id)->toBe('msg_03487c3cf35c7c9500696ec5077da08199aebd640fcd9704c1')

            // Content part added
            ->and($events[5])->toBeInstanceOf(ResponseContentPartAdded::class)
            ->and($events[5]->part)->toBeInstanceOf(OutputText::class)

            // Text deltas
            ->and($events[6])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[6]->delta)->toBe('Strict')
            ->and($events[7])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[7]->delta)->toBe('ly')

            // Text done
            ->and($events[212])->toBeInstanceOf(ResponseOutputTextDone::class)
            ->and($events[212]->text)->toContain('Mass of the Moon')
            ->and($events[212]->text)->toContain('7.35')

            // Content part done
            ->and($events[213])->toBeInstanceOf(ResponseContentPartDone::class)

            // Output item done
            ->and($events[214])->toBeInstanceOf(ResponseOutputItemDone::class)
            ->and($events[214]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[214]->item->content)->toHaveCount(1)
            ->and($events[214]->item->content[0])->toBeInstanceOf(OutputText::class)

            // Completed
            ->and($events[215])->toBeInstanceOf(ResponseCompleted::class);
    });

    test('it can create a streamed response with function call', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/function-call-streamed'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\ResponseStream $response */
        $response = $openai->responses()->stream([
            'model' => 'gpt-4o-mini',
            'max_output_tokens' => 1024,
            'tools' => [
                [
                    'type' => 'function',
                    'name' => 'get_weather',
                    'description' => 'Get the current weather in a given location',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'location' => [
                                'type' => 'string',
                                'description' => 'The city and country, e.g. Manchester, UK',
                            ],
                            'unit' => [
                                'type' => 'string',
                                'enum' => ['celsius', 'fahrenheit'],
                                'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
                            ],
                        ],
                        'required' => ['location'],
                    ],
                ],
            ],
            'input' => 'What is the weather in Manchester?',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(ResponseStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(18)
            ->and($events[0])->toBeInstanceOf(ResponseCreated::class)
            ->and($events[1])->toBeInstanceOf(ResponseInProgress::class)

            // Function call output item added (in progress with empty arguments)
            ->and($events[2])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[2]->item)->toBeInstanceOf(FunctionToolCallOutputItem::class)
            ->and($events[2]->item->id)->toBe('fc_0f51f16555c4726b00696f40ef8d6c819a9fd0c583afa621fa')
            ->and($events[2]->item->name)->toBe('get_weather')
            ->and($events[2]->item->callId)->toBe('call_mpisVwMpENDmDdyLFejlSBkS')
            ->and($events[2]->item->status)->toBe('in_progress')
            ->and($events[2]->item->arguments)->toBe('')

            // Function call arguments deltas
            ->and($events[3])->toBeInstanceOf(ResponseFunctionCallArgumentsDelta::class)
            ->and($events[3]->delta)->toBe('{"')
            ->and($events[3]->itemId)->toBe('fc_0f51f16555c4726b00696f40ef8d6c819a9fd0c583afa621fa')
            ->and($events[4])->toBeInstanceOf(ResponseFunctionCallArgumentsDelta::class)
            ->and($events[4]->delta)->toBe('location')
            ->and($events[6])->toBeInstanceOf(ResponseFunctionCallArgumentsDelta::class)
            ->and($events[6]->delta)->toBe('Manchester')

            // Function call arguments done
            ->and($events[15])->toBeInstanceOf(ResponseFunctionCallArgumentsDone::class)
            ->and($events[15]->arguments)->toBe('{"location":"Manchester, UK","unit":"celsius"}')
            ->and($events[15]->itemId)->toBe('fc_0f51f16555c4726b00696f40ef8d6c819a9fd0c583afa621fa')

            // Output item done
            ->and($events[16])->toBeInstanceOf(ResponseOutputItemDone::class)
            ->and($events[16]->item)->toBeInstanceOf(FunctionToolCallOutputItem::class)
            ->and($events[16]->item->id)->toBe('fc_0f51f16555c4726b00696f40ef8d6c819a9fd0c583afa621fa')
            ->and($events[16]->item->name)->toBe('get_weather')
            ->and($events[16]->item->callId)->toBe('call_mpisVwMpENDmDdyLFejlSBkS')
            ->and($events[16]->item->status)->toBe('completed')
            ->and($events[16]->item->arguments)->toBe('{"location":"Manchester, UK","unit":"celsius"}')

            // Completed
            ->and($events[17])->toBeInstanceOf(ResponseCompleted::class);

        // Verify the arguments can be decoded
        $arguments = json_decode((string) $events[16]->item->arguments, true);
        expect($arguments)->toBeArray()
            ->and($arguments['location'])->toBe('Manchester, UK')
            ->and($arguments['unit'])->toBe('celsius');
    });

    test('it can create a streamed response with structured output', function (): void {
        $openai = OpenAI::fake([
            CreateResponse::class => MockResponse::fixture('openai/responses/structured-output-streamed'),
        ]);

        /** @var \Cortex\SDK\OpenAI\Data\Responses\ResponseStream $response */
        $response = $openai->responses()->stream([
            'model' => 'gpt-4o-mini',
            'max_output_tokens' => 1024,
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'contact_info',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => [
                                'type' => 'string',
                            ],
                            'email' => [
                                'type' => 'string',
                            ],
                            'plan_interest' => [
                                'type' => 'string',
                            ],
                            'demo_requested' => [
                                'type' => 'boolean',
                            ],
                        ],
                        'required' => ['name', 'email', 'plan_interest', 'demo_requested'],
                        'additionalProperties' => false,
                    ],
                    'strict' => true,
                ],
            ],
            'input' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
        ])->dtoOrFail();

        expect($response)->toBeInstanceOf(ResponseStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(30)
            ->and($events[0])->toBeInstanceOf(ResponseCreated::class)
            ->and($events[1])->toBeInstanceOf(ResponseInProgress::class)

            // Message output item added
            ->and($events[2])->toBeInstanceOf(ResponseOutputItemAdded::class)
            ->and($events[2]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[2]->item->id)->toBe('msg_0f76877a6d87a6af00696f42cf11e4819b914a39fff034fd50')

            // Content part added
            ->and($events[3])->toBeInstanceOf(ResponseContentPartAdded::class)
            ->and($events[3]->part)->toBeInstanceOf(OutputText::class)

            // Text deltas building JSON
            ->and($events[4])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[4]->delta)->toBe('{"')
            ->and($events[5])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[5]->delta)->toBe('name')
            ->and($events[7])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[7]->delta)->toBe('John')
            ->and($events[19])->toBeInstanceOf(ResponseOutputTextDelta::class)
            ->and($events[19]->delta)->toBe('Enterprise')

            // Text done
            ->and($events[26])->toBeInstanceOf(ResponseOutputTextDone::class)
            ->and($events[26]->text)->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')

            // Content part done
            ->and($events[27])->toBeInstanceOf(ResponseContentPartDone::class)
            ->and($events[27]->part)->toBeArray()
            ->and($events[27]->part['text'])->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')

            // Output item done
            ->and($events[28])->toBeInstanceOf(ResponseOutputItemDone::class)
            ->and($events[28]->item)->toBeInstanceOf(MessageOutputItem::class)
            ->and($events[28]->item->id)->toBe('msg_0f76877a6d87a6af00696f42cf11e4819b914a39fff034fd50')
            ->and($events[28]->item->status)->toBe('completed')
            ->and($events[28]->item->content)->toHaveCount(1)
            ->and($events[28]->item->content[0])->toBeInstanceOf(OutputText::class)
            ->and($events[28]->item->content[0]->text)->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')

            // Completed
            ->and($events[29])->toBeInstanceOf(ResponseCompleted::class);

        // Verify the JSON can be decoded and has expected structure
        $decoded = json_decode((string) $events[28]->item->content[0]->text, true);
        expect($decoded)->toBeArray()
            ->and($decoded['name'])->toBe('John Smith')
            ->and($decoded['email'])->toBe('john@example.com')
            ->and($decoded['plan_interest'])->toBe('Enterprise')
            ->and($decoded['demo_requested'])->toBeTrue();
    });
});
