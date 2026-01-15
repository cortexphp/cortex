<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\SDK\OpenAI;

use Cortex\SDK\OpenAI\OpenAI;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Cortex\SDK\OpenAI\Data\Responses\Meta;
use Cortex\SDK\OpenAI\Data\Responses\Response;
use Cortex\SDK\OpenAI\Requests\CreateResponse;
use Cortex\SDK\OpenAI\Data\Responses\Message\OutputText;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;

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
            ->and($response->getMeta())->toBeInstanceOf(Meta::class);
            // ->and($response->usage)->toBeInstanceOf(Usage::class);

        MockClient::getGlobal()->assertSentCount(1, CreateResponse::class);
    });

//     test('it can create a message with thinking', function (): void {
//         $mockClient = MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $message = $anthropic->messages()->create([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 2048,
//             'thinking' => [
//                 'type' => 'enabled',
//                 'budget_tokens' => 1024,
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is the weight of the moon?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($message)->toBeInstanceOf(Message::class)
//             ->and($message->content)->toHaveCount(2)
//             ->and($message->content[0])->toBeInstanceOf(ThinkingContentBlock::class)
//             ->and($message->content[0]->thinking)->toBeString()
//             ->and($message->content[0]->signature)->toBeString()
//             ->and($message->content[1])->toBeInstanceOf(TextContentBlock::class)
//             ->and($message->content[1]->text)->toBeString()
//             ->and($message->usage)->toBeInstanceOf(Usage::class);

//         $mockClient->assertSentCount(1, CreateMessage::class);
//     });

//     test('it can create a message with redacted thinking', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/redacted-thinking'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $message = $anthropic->messages()->create([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 2048,
//             'betas' => ['interleaved-thinking-2025-05-14'],
//             'thinking' => [
//                 'type' => 'enabled',
//                 'budget_tokens' => 1024,
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'ANTHROPIC_MAGIC_STRING_TRIGGER_REDACTED_THINKING_46C9A13E193C177646C7398A98432ECCCE4C1253D5E2D82641AC0E52CC2876CB',
//                 ],
//             ],
//         ]);

//         dd($message);

//         // $response = $message->getResponse();

//         // expect($response->json())->toBeArray();
//         // expect($response->status())->toBe(200);

//         // dump($message);
//     })->todo('Does not trigger redacted thinking for some reason');

//     test('it can create a message with tool use', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $message = $anthropic->messages()->create([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'tools' => [
//                 [
//                     'name' => 'get_weather',
//                     'description' => 'Get the current weather in a given location',
//                     'input_schema' => [
//                         'type' => 'object',
//                         'properties' => [
//                             'location' => [
//                                 'type' => 'string',
//                                 'description' => 'The city and country, e.g. Manchester, UK',
//                             ],
//                             'unit' => [
//                                 'type' => 'string',
//                                 'enum' => ['celsius', 'fahrenheit'],
//                                 'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
//                             ],
//                         ],
//                         'required' => ['location'],
//                     ],
//                 ],
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is the weather in Manchester?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($message)->toBeInstanceOf(Message::class)
//             ->and($message->content)->toHaveCount(1)
//             ->and($message->content[0])->toBeInstanceOf(ToolUseContentBlock::class)
//             ->and($message->content[0]->name)->toBe('get_weather')
//             ->and($message->content[0]->input)->toBe([
//                 'location' => 'Manchester, UK',
//             ])
//             ->and($message->usage)->toBeInstanceOf(Usage::class);
//     });

//     test('it can create a message with server tool use (web search)', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use-web-search'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->create([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'tools' => [
//                 [
//                     'type' => 'web_search_20250305',
//                     'name' => 'web_search',
//                     'max_uses' => 1,
//                 ],
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is a recent positive news story? Current date is ' . date('Y-m-d'),
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(Message::class)
//             ->and($response->content)->toHaveCount(12)
//             ->and($response->content[0])->toBeInstanceOf(ServerToolUseContentBlock::class)
//             ->and($response->content[0]->name)->toBe('web_search')
//             ->and($response->content[0]->input)->toBeArray()
//             ->and($response->content[1])->toBeInstanceOf(WebSearchToolResultContentBlock::class)
//             ->and($response->content[1]->toolUseId)->toBeString()
//             ->and($response->content[1]->content)->toBeArray()
//             ->and($response->usage)->toBeInstanceOf(Usage::class);
//     });

//     test('it can create a message with structured output', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $message = $anthropic->messages()->create([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'betas' => ['structured-outputs-2025-11-13'],
//             'output_format' => [
//                 'type' => 'json_schema',
//                 'schema' => Schema::object()
//                     ->properties(
//                         Schema::string('name')->required(),
//                         Schema::string('email')->required(),
//                         Schema::string('plan_interest')->required(),
//                         Schema::boolean('demo_requested')->required(),
//                     )
//                     ->additionalProperties(false)
//                     ->toArray(),
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($message)->toBeInstanceOf(Message::class)
//             ->and($message->content)->toHaveCount(1)
//             ->and($message->content[0])->toBeInstanceOf(TextContentBlock::class)
//             ->and($message->content[0]->text)->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')
//             ->and($message->usage)->toBeInstanceOf(Usage::class);
//     });
// });

// describe('Streaming messages', function (): void {
//     test('it can create a streamed message', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->stream([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'Hello, how are you?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(MessageStream::class)
//             ->and($response->getIterator())->toBeInstanceOf(Generator::class);

//         $events = iterator_to_array($response->getIterator());

//         expect($events)->toHaveCount(10)
//             ->and($events[0])->toBeInstanceOf(MessageStart::class)
//             ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
//             ->and($events[7])->toBeInstanceOf(ContentBlockStop::class)
//             ->and($events[8])->toBeInstanceOf(MessageDelta::class)
//             ->and($events[9])->toBeInstanceOf(MessageStop::class);
//     });

//     test('it can create a streamed message with thinking', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking-streamed'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->stream([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 2048,
//             'thinking' => [
//                 'type' => 'enabled',
//                 'budget_tokens' => 1024,
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is the weight of the moon?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(MessageStream::class)
//             ->and($response->getIterator())->toBeInstanceOf(Generator::class);

//         $events = iterator_to_array($response->getIterator());

//         expect($events)->toHaveCount(112)
//             ->and($events[0])->toBeInstanceOf(MessageStart::class)
//             ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[1]->contentBlock)->toBeInstanceOf(ThinkingContentBlock::class)

//             ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
//             ->and($events[2]->delta)->toBeInstanceOf(ThinkingDelta::class)

//             ->and($events[60])->toBeInstanceOf(ContentBlockDelta::class)
//             ->and($events[60]->delta)->toBeInstanceOf(SignatureDelta::class)
//             ->and($events[60]->delta->signature)->toBeString()

//             ->and($events[62])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[62]->contentBlock)->toBeInstanceOf(TextContentBlock::class)
//             ->and($events[62]->contentBlock->text)->toBeString()

//             ->and($events[110])->toBeInstanceOf(MessageDelta::class)
//             ->and($events[110]->stopReason)->toBe('end_turn')
//             ->and($events[110]->cumulativeUsage)->toBeInstanceOf(Usage::class)

//             ->and($events[111])->toBeInstanceOf(MessageStop::class);
//     });

//     test('it can create a streamed message with tool use', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use-streamed'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->stream([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'tools' => [
//                 [
//                     'name' => 'get_weather',
//                     'description' => 'Get the current weather in a given location',
//                     'input_schema' => [
//                         'type' => 'object',
//                         'properties' => [
//                             'location' => [
//                                 'type' => 'string',
//                                 'description' => 'The city and country, e.g. Manchester, UK',
//                             ],
//                             'unit' => [
//                                 'type' => 'string',
//                                 'enum' => ['celsius', 'fahrenheit'],
//                                 'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
//                             ],
//                         ],
//                         'required' => ['location'],
//                     ],
//                 ],
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is the weather in Manchester?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(MessageStream::class)
//             ->and($response->getIterator())->toBeInstanceOf(Generator::class);

//         $events = iterator_to_array($response->getIterator());

//         expect($events)->toHaveCount(10)
//             ->and($events[0])->toBeInstanceOf(MessageStart::class)
//             ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
//             ->and($events[7])->toBeInstanceOf(ContentBlockStop::class)
//             ->and($events[8])->toBeInstanceOf(MessageDelta::class)
//             ->and($events[9])->toBeInstanceOf(MessageStop::class);
//     });

//     test('it can create a streamed message with server tool use (web search)', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use-web-search-streamed'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->stream([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'tools' => [
//                 [
//                     'type' => 'web_search_20250305',
//                     'name' => 'web_search',
//                     'max_uses' => 3,
//                 ],
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'What is a recent positive news story?',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(MessageStream::class)
//             ->and($response->getIterator())->toBeInstanceOf(Generator::class);

//         $events = iterator_to_array($response->getIterator());

//         expect($events)->toHaveCount(144)
//             ->and($events[0])->toBeInstanceOf(MessageStart::class)

//             // First search
//             ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[1]->index)->toBe(0)
//             ->and($events[1]->contentBlock)->toBeInstanceOf(ServerToolUseContentBlock::class)
//             ->and($events[1]->contentBlock->name)->toBe('web_search')
//             ->and($events[1]->contentBlock->input)->toBeArray()

//             // First search result
//             ->and($events[9])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[9]->index)->toBe(1)
//             ->and($events[9]->contentBlock)->toBeInstanceOf(WebSearchToolResultContentBlock::class)
//             ->and($events[9]->contentBlock->toolUseId)->toBeString()
//             ->and($events[9]->contentBlock->content)->toBeArray()

//             // Second search
//             ->and($events[11])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[11]->index)->toBe(2)
//             ->and($events[11]->contentBlock)->toBeInstanceOf(ServerToolUseContentBlock::class)
//             ->and($events[11]->contentBlock->name)->toBe('web_search')
//             ->and($events[11]->contentBlock->input)->toBeArray()

//             // Second search result
//             ->and($events[18])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[18]->index)->toBe(3)
//             ->and($events[18]->contentBlock)->toBeInstanceOf(WebSearchToolResultContentBlock::class)
//             ->and($events[18]->contentBlock->toolUseId)->toBeString()
//             ->and($events[18]->contentBlock->content)->toBeArray()

//             // First text block
//             ->and($events[20])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[20]->index)->toBe(4)
//             ->and($events[20]->contentBlock)->toBeInstanceOf(TextContentBlock::class)

//             // Second text block
//             ->and($events[29])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[29]->index)->toBe(5)
//             ->and($events[29]->contentBlock)->toBeInstanceOf(TextContentBlock::class)

//             // Third text block
//             ->and($events[44])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[44]->index)->toBe(6)
//             ->and($events[44]->contentBlock)->toBeInstanceOf(TextContentBlock::class)

//             // Final text block
//             ->and($events[135])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[135]->index)->toBe(13)
//             ->and($events[135]->contentBlock)->toBeInstanceOf(TextContentBlock::class)

//             // Usage
//             ->and($events[142])->toBeInstanceOf(MessageDelta::class)
//             ->and($events[142]->cumulativeUsage)->toBeInstanceOf(Usage::class)
//             ->and($events[142]->cumulativeUsage->serverToolUse)->toBeArray()
//             ->and($events[142]->cumulativeUsage->serverToolUse['web_search_requests'])->toBe(2)

//             ->and($events[143])->toBeInstanceOf(MessageStop::class);
//     });

//     test('it can create a streamed message with structured output', function (): void {
//         MockClient::global([
//             CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output-streamed'),
//         ]);

//         $anthropic = new Anthropic('test-api-key');

//         $response = $anthropic->messages()->stream([
//             'model' => 'claude-sonnet-4-5-20250929',
//             'max_tokens' => 1024,
//             'betas' => ['structured-outputs-2025-11-13'],
//             'output_format' => [
//                 'type' => 'json_schema',
//                 'schema' => Schema::object()
//                     ->properties(
//                         Schema::string('name')->required(),
//                         Schema::string('email')->required(),
//                         Schema::string('plan_interest')->required(),
//                         Schema::boolean('demo_requested')->required(),
//                     )
//                     ->additionalProperties(false)
//                     ->toArray(),
//             ],
//             'messages' => [
//                 [
//                     'role' => 'user',
//                     'content' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
//                 ],
//             ],
//         ])->dtoOrFail();

//         expect($response)->toBeInstanceOf(MessageStream::class)
//             ->and($response->getIterator())->toBeInstanceOf(Generator::class);

//         $events = iterator_to_array($response->getIterator());

//         expect($events)->toHaveCount(11)
//             ->and($events[0])->toBeInstanceOf(MessageStart::class)
//             ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
//             ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
//             ->and($events[8])->toBeInstanceOf(ContentBlockStop::class)
//             ->and($events[9])->toBeInstanceOf(MessageDelta::class)
//             ->and($events[10])->toBeInstanceOf(MessageStop::class);
//     });
});
