<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Exception;
use Throwable;
use Cortex\Cortex;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        try {
            $agent = Cortex::agent($agent);
            $result = $agent->invoke(input: $request->all());
        } catch (Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }

        dd([
            'result' => $result->toArray(),
            'memory' => $agent->getMemory()->getMessages()->toArray(),
            'total_usage' => $agent->getUsage()->toArray(),
        ]);

        return response()->json([
            'result' => $result,
            'memory' => $agent->getMemory()->getMessages()->toArray(),
            'total_usage' => $agent->getUsage()->toArray(),
        ]);
    }

    public function stream(string $agent, Request $request): StreamedResponse
    {
        $result = Cortex::agent($agent)->stream(input: $request->all());

        try {
            return $result->streamResponse();
        } catch (Exception $e) {
            dd($e);
        }
    }
}
