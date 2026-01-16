<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\SDK\OpenAI;

use Generator;
use Cortex\SDK\OpenAI\OpenAI;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Cortex\SDK\OpenAI\Data\Responses\Meta;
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
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDelta;

describe('Non-streaming', function (): void {
    test('it can create a response', function (): void {
        $openai = OpenAI::fake(
            responses: [
                CreateResponse::class => MockResponse::fixture('openai/responses/simple'),
            ],
            baseUri: 'http://localhost:1234/v1',
        );

        /** @var \Cortex\SDK\OpenAI\Data\Responses\Response $response */
        $response = $openai->responses()->create([
            'model' => 'lmstudio/openai/gpt-oss-20b',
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
});

describe('Streaming responses', function (): void {
    test('it can create a streamed response', function (): void {
        $openai = OpenAI::fake(
            responses: [
                CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
            ],
        );

        /** @var \Cortex\SDK\OpenAI\Data\Responses\ResponseStream $response */
        $response = $openai->responses()->stream([
            'model' => 'gpt-5-nano',
            'max_output_tokens' => 1024,
            'input' => 'Hello, how are you?',
        ])->dtoOrFail();

        dump($response->getResponse()->body());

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
            ->and($events[46]->item->content[0]->text)->toBe("Hello! I’m here and ready to help. How can I assist you today? If you’re not sure, tell me what you’re working on or what you’d like to do.")

            ->and($events[47])->toBeInstanceOf(ResponseCompleted::class);
    });
});
