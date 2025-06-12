<?php

declare(strict_types=1);

namespace Cortex\Support;

use Closure;
use Cortex\Tools\SchemaTool;
use Cortex\Tools\ClosureTool;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Contracts\Message;
use Illuminate\Support\Collection;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Contracts\Schema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;

class Utils
{
    protected const string VARIABLE_REGEX = '/\{(\w+)\}/';

    /**
     * @param array<string, mixed> $variables
     */
    public static function replaceVariables(string $input, array $variables): string
    {
        return preg_replace_callback(
            self::VARIABLE_REGEX,
            fn(array $matches) => $variables[$matches[1]] ?? $matches[0],
            $input,
        );
    }

    /**
     * @return array<int, string>
     */
    public static function findVariables(string $input): array
    {
        preg_match_all(self::VARIABLE_REGEX, $input, $matches);

        // @phpstan-ignore nullCoalesce.offset
        return $matches[1] ?? [];
    }

    /**
     * Resolve tool instances from the given array.
     *
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Cortex\JsonSchema\Contracts\Schema|\Closure|string> $tools
     *
     * @return \Illuminate\Support\Collection<int, \Cortex\LLM\Contracts\Tool>
     */
    public static function toToolCollection(array $tools): Collection
    {
        /** @var \Illuminate\Support\Collection<int, \Cortex\LLM\Contracts\Tool> $tools */
        $tools = collect($tools)
            ->map(fn(mixed $tool): object => match (true) {
                $tool instanceof Tool => $tool,
                $tool instanceof Closure => new ClosureTool($tool),
                $tool instanceof Schema => new SchemaTool($tool),
                is_string($tool) && class_exists($tool) => resolve($tool), // @phpstan-ignore function.alreadyNarrowedType
                default => throw new GenericException('Invalid tool'),
            });

        return $tools->ensure(Tool::class);
    }

    /**
     * Ensure that the given messages are a MessageCollection.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|array<int, \Cortex\LLM\Contracts\Message>|string $messages
     *
     * @return \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>
     */
    public static function toMessageCollection(MessageCollection|Message|array|string $messages): MessageCollection
    {
        $messages = match (true) {
            is_string($messages) => new MessageCollection([new UserMessage($messages)]),
            $messages instanceof MessageCollection => $messages,
            $messages instanceof Message => new MessageCollection([$messages]),
            default => new MessageCollection($messages),
        };

        return $messages->ensure([Message::class, MessagePlaceholder::class]);
    }
}
