<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Throwable;
use Cortex\Cortex;
use Cortex\Pipeline\State;
use Illuminate\Http\Request;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Routing\Controller;
use Cortex\LLM\Enums\StreamingProtocol;
use Cortex\LLM\Data\Messages\UserMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AGUIController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        // dump('AGUI request', $request->all());

        $messages = $request->collect('messages')
            ->map(function (array $message): UserMessage {
                return new UserMessage(
                    content: $message['content'],
                    id: $message['id'] ?? null,
                );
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
                        state: new State($request->input('state', [])),
                        threadId: $request->input('thread_id'),
                        runId: $request->input('run_id'),
                    ),
                )
                ->streamResponse(StreamingProtocol::AGUI);
        } catch (Throwable $e) {
            dd($e);
        }
    }
}
