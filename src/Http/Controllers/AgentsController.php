<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Exception;
use Throwable;
use Cortex\Cortex;
use Illuminate\Http\Request;
use Cortex\Events\AgentStepEnd;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        try {
            $agent = Cortex::agent($agent);
            $agent->onStepStart(function (AgentStepStart $event): void {
                dump(
                    sprintf('step start: %d', $event->config?->context->getCurrentStep()->number),
                    $event->config?->context->toArray(),
                );
            });
            $agent->onStepEnd(function (AgentStepEnd $event): void {
                dump(
                    sprintf('step end: %d', $event->config?->context->getCurrentStep()->number),
                    $event->config?->context->toArray(),
                );
            });
            $agent->onStepError(function (AgentStepError $event): void {
                dump(sprintf('step error: %d', $event->config?->context->getCurrentStep()->number));
                dump($event->exception->getMessage());
                dump($event->exception->getTraceAsString());
            });
            $result = $agent->invoke(input: $request->all());
        } catch (Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }

        dd([
            'result' => $result->toArray(),
            'config' => $agent->getRuntimeConfig()?->toArray(),
        ]);

        return response()->json([
            'result' => $result,
            'config' => $agent->getRuntimeConfig()?->toArray(),
            // 'memory' => $agent->getMemory()->getMessages()->toArray(),
            // 'total_usage' => $agent->getUsage()->toArray(),
        ]);
    }

    public function stream(string $agent, Request $request): StreamedResponse
    {
        $result = Cortex::agent($agent)->stream(input: $request->all());

        try {
            // foreach ($result->flatten(1) as $chunk) {
            //     dump(sprintf('%s: %s', $chunk->type->value, $chunk->message->content));
            // }
            return $result->streamResponse();
        } catch (Exception $e) {
            dd($e);
        }
    }
}
