<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Cortex\Cortex;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Routing\Controller;
use Cortex\Events\AgentStreamChunk;
use Cortex\LLM\Enums\StreamingProtocol;
use Cortex\LLM\Data\Messages\UserMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AGUIController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        // dump('AGUI request', $request->all());

        $messages = $request->collect('messages')
            ->map(function ($message) {
                return new UserMessage($message['content']);
            });

        try {
            return Cortex::agent('generic_thinking')
                // ->onChunk(function (AgentStreamChunk $event): void {
                //     dump($event->chunk->toArray());
                //     // dump($event->chunk->type->value . ': ' . $event->chunk->content());
                // })
                ->stream(
                    messages: $messages->all(),
                    input: $request->all(),
                    config: new RuntimeConfig(
                        threadId: $request->input('thread_id'),
                        runId: $request->input('run_id'),
                    ),
                )
                ->withoutReasoning()
                ->streamResponse(StreamingProtocol::AGUI);
        } catch (\Throwable $e) {
            dd($e);
        }
    }
}
