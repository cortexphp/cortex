<?php

declare(strict_types=1);

namespace Cortex\Support;

use Closure;
use Cortex\Facades\LLM;
use Illuminate\Support\Str;
use Cortex\Tools\SchemaTool;
use Cortex\Tools\ClosureTool;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Contracts\Message;
use Illuminate\Support\Collection;
use Cortex\Exceptions\ContentException;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;

class Utils
{
    protected const string VARIABLE_REGEX = '/\{(\w+)\}/';

    public const string SHORTCUT_SEPARATOR = '/';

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
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Cortex\JsonSchema\Types\ObjectSchema|\Closure|string> $tools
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
                $tool instanceof ObjectSchema => new SchemaTool($tool),
                is_string($tool) && class_exists($tool) => resolve($tool), // @phpstan-ignore function.alreadyNarrowedType
                default => throw new GenericException('Invalid tool'),
            });

        return $tools->ensure(Tool::class);
    }

    /**
     * Ensure that the given messages are a MessageCollection.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|non-empty-array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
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

    /**
     * Determine if the given string is an LLM shortcut.
     */
    public static function isLLMShortcut(string $input): bool
    {
        return self::isShortcut($input, 'cortex.llm.%s');
    }

    /**
     * Split the given LLM shortcut into provider and model.
     *
     * @return array{provider: string, model: string|null}
     */
    public static function splitLLMShortcut(string $input): array
    {
        $split = Str::of($input)->explode(self::SHORTCUT_SEPARATOR, 2);

        $provider = $split->first();

        $model = $split->count() === 1
            ? null
            : $split->last();

        return [
            'provider' => $provider,
            'model' => $model,
        ];
    }

    /**
     * Determine if the given string is a prompt factory shortcut.
     */
    public static function isPromptShortcut(string $input): bool
    {
        return self::isShortcut($input, 'cortex.prompt_factory.%s');
    }

    /**
     * Split the given prompt factory shortcut into factory and driver.
     *
     * @return array{factory: string, driver: string|null}
     */
    public static function splitPromptShortcut(string $input): array
    {
        $split = Str::of($input)->explode(self::SHORTCUT_SEPARATOR, 2);

        $factory = $split->first();

        $driver = $split->count() === 1
            ? null
            : $split->last();

        return [
            'factory' => $factory,
            'driver' => $driver,
        ];
    }

    /**
     * Convert the given provider to an LLM instance.
     */
    public static function llm(LLMContract|string|null $provider): LLMContract
    {
        if (is_string($provider)) {
            ['provider' => $provider, 'model' => $model] = self::splitLLMShortcut($provider);

            $llm = LLM::provider($provider);

            if ($model !== null) {
                $llm->withModel($model);
            }

            return $llm;
        }

        return $provider instanceof LLMContract
            ? $provider
            : LLM::provider($provider);
    }

    /**
     * Determine if the given string is a URL.
     */
    public static function isUrl(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Determine if the given string is a data URL.
     */
    public static function isDataUrl(string $value): bool
    {
        if (str_starts_with($value, 'data:')) {
            return true;
        }

        $decoded = base64_decode(
            (string) preg_replace('/^data:.*;base64,/', '', $value),
            true,
        );

        if ($decoded === false) {
            return false;
        }

        return base64_encode($decoded) === $value;
    }

    /**
     * Try to resolve the mime type of the given value.
     *
     * @throws \Cortex\Exceptions\ContentException
     */
    public static function resolveMimeType(string $value): string
    {
        if (self::isUrl($value)) {
            $mimeType = mime_content_type($value);

            if ($mimeType === false) {
                throw new ContentException('Mime type could not be determined.');
            }

            return $mimeType;
        }

        if (self::isDataUrl($value)) {
            // Try to extract mime type from data URI prefix if present
            if (preg_match('/^data:(.*?);base64,/', $value, $matches)) {
                $mimeType = $matches[1];

                if ($mimeType !== '') {
                    return $mimeType;
                }
            }

            $decoded = base64_decode(
                (string) preg_replace('/^data:.*;base64,/', '', $value),
                true,
            );

            if ($decoded === false) {
                throw new ContentException('Base64 data could not be decoded for mime type detection.');
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo === false) {
                throw new ContentException('Failed to open finfo for mime type detection.');
            }

            $mimeType = finfo_buffer($finfo, $decoded);
            finfo_close($finfo);

            if ($mimeType === false) {
                throw new ContentException('Mime type could not be determined.');
            }

            return $mimeType;
        }

        throw new ContentException('Invalid content.');
    }

    /**
     * Determine if the given string is a shortcut.
     */
    protected static function isShortcut(string $input, string $configPath): bool
    {
        $values = Str::of($input)->explode(self::SHORTCUT_SEPARATOR, 2);

        return $values->count() > 1
            && config(sprintf($configPath, $values->first())) !== null;
    }
}
