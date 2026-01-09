<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Throwable;
use Cortex\Cortex;
use Cortex\Events\AgentEnd;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Cortex\Events\AgentStart;
use Cortex\Events\AgentStepEnd;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Cortex\LLM\Enums\StreamingProtocol;
use Cortex\LLM\Data\Messages\UserMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        try {
            $agent = Cortex::agent($agent);
            $agent->onStart(function (AgentStart $event): void {
                // dump('-- agent start');
            });
            $agent->onEnd(function (AgentEnd $event): void {
                // dump('-- agent end');
            });

            $agent->onStepStart(function (AgentStepStart $event): void {
                // dump(
                //     sprintf('---- step %d start', $event->config?->context?->getCurrentStepNumber()),
                //     // $event->config?->context->toArray(),
                // );
            });
            $agent->onStepEnd(function (AgentStepEnd $event): void {
                // dump(
                //     sprintf('---- step %d end', $event->config?->context?->getCurrentStepNumber()),
                //     // $event->config?->toArray(),
                // );
            });
            $agent->onStepError(function (AgentStepError $event): void {
                // dump(sprintf('step error: %d', $event->config?->context?->getCurrentStepNumber()));
                // dump($event->exception->getMessage());
                // dump($event->exception->getTraceAsString());
            });

            $result = $agent->invoke(
                messages: $request->has('message') ? [
                    new UserMessage($request->input('message')),
                ] : [],
                input: $request->all(),
            );
        } catch (Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }

        // dd([
        //     'result' => $result->toArray(),
        //     // 'config' => $agent->getRuntimeConfig()?->toArray(),
        //     'memory' => $agent->getMemory()->getMessages()->toArray(),
        //     'steps' => $agent->getSteps()->toArray(),
        //     'total_usage' => $agent->getTotalUsage()->toArray(),
        // ]);

        return response()->json([
            'result' => $result,
            'config' => $agent->getRuntimeConfig()?->toArray(),
            'steps' => $agent->getSteps()->toArray(),
            'total_usage' => $agent->getTotalUsage()->toArray(),
            // 'memory' => $agent->getMemory()->getMessages()->toArray(),
        ]);
    }

    public function stream(string $agent, Request $request): StreamedResponse
    {
        $agent = Cortex::agent($agent);

        // $agent->onStart(function (AgentStart $event): void {
        //     dump('---- AGENT START ----');
        // });
        // $agent->onEnd(function (AgentEnd $event): void {
        //     dump('---- AGENT END ----');
        // });
        // $agent->onStepStart(function (AgentStepStart $event): void {
        //     dump('-- STEP START --');
        // });
        // $agent->onStepEnd(function (AgentStepEnd $event): void {
        //     dump('-- STEP END --');
        // });
        // $agent->onStepError(function (AgentStepError $event): void {
        //     dump('-- STEP ERROR --');
        // });
        // $agent->onChunk(function (AgentStreamChunk $event): void {
        // dump($event->chunk->type->value);
        // $toolCalls = $event->chunk->message->toolCalls;

        // if ($toolCalls !== null) {
        //     dump(sprintf('chunk: %s', $event->chunk->message->toolCalls?->toJson()));
        // } else {
        //     dump(sprintf('chunk: %s', $event->chunk->message->content));
        // }
        // });

        if ($request->isMethod('post')) {
            $messages = [$request->collect('messages')
                ->map(function ($message) {
                    return new UserMessage(
                        content: Arr::get($message, 'parts.0.text', ''),
                        // id: $message['id'] ?? null,
                    );
                })
                ->last(),
            ];
        } else {
            $messages = $request->has('message') ? [
                new UserMessage($request->input('message')),
            ] : [];
        }

        try {
            $result = $agent->stream(
                messages: $messages,
                input: $request->input('input', []),
            );

            return $result->streamResponse(
                $request->enum('protocol', StreamingProtocol::class, StreamingProtocol::Vercel),
            );
        } catch (Throwable $e) {
            dd($e);
        }

        // dd([
        //     'total_usage' => $agent->getTotalUsage()->toArray(),
        //     'steps' => $agent->getSteps()->toArray(),
        //     'parsed_output' => $agent->getParsedOutput(),
        //     'memory' => $agent->getMemory()->getMessages()->toArray(),
        // ]);
    }
}
