<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Throwable;
use Cortex\Cortex;
use Cortex\Events\AgentEnd;
use Illuminate\Http\Request;
use Cortex\Events\AgentStart;
use Cortex\Events\AgentStepEnd;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Illuminate\Http\JsonResponse;
use Cortex\Events\ChatModelStream;
use Illuminate\Routing\Controller;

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
            $result = $agent->invoke(input: $request->all());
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
            // 'config' => $agent->getRuntimeConfig()?->toArray(),
            // 'memory' => $agent->getMemory()->getMessages()->toArray(),
            'steps' => $agent->getSteps()->toArray(),
            'total_usage' => $agent->getTotalUsage()->toArray(),
        ]);
    }

    public function stream(string $agent, Request $request): void// : StreamedResponse
    {
        $agent = Cortex::agent($agent);
        $agent->onStart(function (AgentStart $event): void {
            dump('---- agent start ----');
        });
        $agent->onEnd(function (AgentEnd $event): void {
            dump('---- agent end ----');
        });
        $agent->onStepStart(function (AgentStepStart $event): void {
            dump('-- step start --');
        });
        $agent->onStepEnd(function (AgentStepEnd $event): void {
            dump('-- step end --');
        });
        $agent->onStepError(function (AgentStepError $event): void {
            dump('-- step error --');
        });
        $agent->onChunk(function (ChatModelStream $event): void {
            // dump($event->chunk->type->value);
            // $toolCalls = $event->chunk->message->toolCalls;

            // if ($toolCalls !== null) {
            //     dump(sprintf('chunk: %s', $event->chunk->message->toolCalls?->toJson()));
            // } else {
            //     dump(sprintf('chunk: %s', $event->chunk->message->content));
            // }

        });
        $result = $agent->stream(input: $request->all());

        // dd(iterator_to_array($result->flatten(1)));

        try {
            foreach ($result->flatten(1) as $chunk) {
                dump($chunk->type->value);
                // dump(sprintf('%s: %s', $chunk->type->value, $chunk->message->content));
            }

            // return $result->streamResponse();
        } catch (Throwable $e) {
            dd($e);
        }

        dd([
            'total_usage' => $agent->getTotalUsage()->toArray(),
            'steps' => $agent->getSteps()->toArray(),
            'memory' => $agent->getMemory()->getMessages()->toArray(),
        ]);
    }
}
