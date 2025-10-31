<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Cortex\Agents\Prebuilt\WeatherAgent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        $agent = WeatherAgent::make();
        $result = $agent->invoke(input: [
            'location' => $request->input('location'),
        ]);

        return response()->json([
            'result' => $result,
            'memory' => $agent->getMemory()->getMessages()->toArray(),
            'total_usage' => $agent->getUsage()->toArray(),
        ]);
    }

    public function stream(string $agent, Request $request): StreamedResponse
    {
        $result = WeatherAgent::stream(input: [
            'location' => $request->input('location'),
        ]);

        try {
            return $result->streamResponse();
        } catch (\Exception $e) {
            dd($e);
        }
    }
}
