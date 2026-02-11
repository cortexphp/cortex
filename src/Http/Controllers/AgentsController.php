<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Throwable;
use Cortex\Cortex;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Cortex\Pipeline\Metadata;
use Cortex\Tools\FrontendTool;
use Cortex\LLM\Contracts\Content;
use Illuminate\Http\JsonResponse;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Routing\Controller;
use Cortex\LLM\Enums\StreamingProtocol;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        try {
            $agent = Cortex::agent($agent);

            $result = $agent->invoke(
                messages: $request->has('message') ? [
                    new UserMessage($request->input('message')),
                ] : [],
                input: $request->input('input', []),
                config: new RuntimeConfig(
                    metadata: new Metadata($request->input('metadata', [])),
                    threadId: $request->input('id'),
                    runId: $request->input('run_id'),
                ),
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
        try {
            $agent = Cortex::agent($agent);

            if ($request->isMethod('post')) {
                $messages = $this->getMessages($request);
            } else {
                $messages = $request->has('message') ? [
                    new UserMessage($request->input('message')),
                ] : [];
            }

            /** @var array<string, array<string, mixed>> $toolsInput */
            $toolsInput = $request->input('tools', []);
            $tools = collect($toolsInput)
                ->filter(function (array $tool): bool {
                    return $tool !== [];
                })
                ->map(function (array $tool, string $toolName): FrontendTool {
                    return new FrontendTool(
                        $toolName,
                        $tool['description'] ?? null,
                        $tool['parameters'] ?? [],
                    );
                })
                ->values();

            $result = $agent->stream(
                messages: $messages,
                input: $request->input('input', []),
                config: new RuntimeConfig(
                    tools: $tools->all(),
                    // temporary hack to get a unique thread id for the session
                    threadId: $request->input('id') . '-' . Arr::get($request->collect('messages')->first(), 'id', ''),
                ),
            );

            /** @var StreamingProtocol $defaultProtocol */
            $defaultProtocol = config('cortex.default_streaming_protocol') ?? StreamingProtocol::Vercel;

            return $result->streamResponse(
                $request->enum('protocol', StreamingProtocol::class, $defaultProtocol),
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

    /**
     * @return array<int, UserMessage>
     */
    protected function getMessages(Request $request): array
    {
        return $request->collect('messages')
            ->map(function (array $message): UserMessage {
                /** @var array<int, array<string, mixed>> $parts */
                $parts = $message['parts'];
                $content = collect($parts)
                    ->map(function (array $part): ?Content {
                        return match (true) {
                            $part['type'] === 'text' => new TextContent($part['text']),
                            $part['type'] === 'file' && str_starts_with((string) $part['mediaType'], 'image/') => new ImageContent($part['url'], $part['mediaType'] ?? null),
                            $part['type'] === 'file' => new FileContent($part['url'], $part['mediaType'] ?? null, $part['filename'] ?? null),
                            default => null,
                        };
                    })
                    ->filter()
                    ->values()
                    ->all();

                return new UserMessage($content, id: $message['id'] ?? null);
            })
            ->all();
    }
}
