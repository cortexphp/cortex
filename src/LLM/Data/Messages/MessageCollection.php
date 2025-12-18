<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages;

use InvalidArgumentException;
use Cortex\LLM\Contracts\Content;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Illuminate\Support\Collection;
use Cortex\Prompts\Compilers\TextCompiler;
use Cortex\Prompts\Contracts\PromptCompiler;

/**
 * @extends \Illuminate\Support\Collection<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>
 */
class MessageCollection extends Collection
{
    /**
     * @param array<string, mixed> $variables
     */
    public function replaceVariables(array $variables, ?PromptCompiler $compiler = null): self
    {
        $compiler ??= new TextCompiler();

        /** @var self<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder> */
        $messages = $this->map(function (Message|MessagePlaceholder $message) use ($variables, $compiler): MessagePlaceholder|Message {
            if ($message instanceof MessagePlaceholder) {
                return $message;
            }

            return match (true) {
                // If the content is an array, map over it and replace the variables in each item
                is_array($message->content()) => $message->cloneWithContent(
                    array_map(
                        fn(Content $item): Content => $item->withCompiler($compiler)->replaceVariables($variables),
                        $message->content(),
                    ),
                ),
                // If the content is a string, replace the variables in it
                $message->text() !== null => $message->cloneWithContent(
                    $compiler->compile($message->text(), $variables),
                ),
                // If the content is null, return the message as is
                default => $message,
            };
        })
            ->values();

        return $messages;
    }

    /**
     * Iterate over the given variables and replace any placeholders with the actual messages.
     *
     * @param array<string, mixed> $variables
     */
    public function replacePlaceholders(array $variables): self
    {
        $messages = $this;

        foreach ($variables as $name => $value) {
            if ($this->hasPlaceholder($name)) {
                if (! is_array($value) && ! $value instanceof self) {
                    throw new InvalidArgumentException('Expected a MessageCollection or array for placeholder: ' . $name);
                }

                $messages = $this->replacePlaceholder($name, $value);
            }
        }

        return $messages;
    }

    /**
     * Get all the message placeholder variables in the collection.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function placeholderVariables(): Collection
    {
        return $this->getPlaceholders()
            ->map(fn(MessagePlaceholder $placeholder): string => $placeholder->name)
            ->unique()
            ->values();
    }

    /**
     * Get all the message variables in the collection.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function variables(?PromptCompiler $compiler = null): Collection
    {
        $compiler ??= new TextCompiler();

        return $this->flatMap(fn(Message|MessagePlaceholder $message) => match (true) {
            $message instanceof MessagePlaceholder => [$message->name],
            is_array($message->content()) => collect($message->content())
                ->flatMap(fn(Content $item): array => $item->withCompiler($compiler)->variables())
                ->all(),
            default => $message->text() !== null
                ? $compiler->variables($message->text())
                : [],
        })
            ->unique()
            ->values();
    }

    /**
     * Format the messages as a multiline string
     */
    public function format(): string
    {
        return $this->withoutPlaceholders()
            ->map(fn(Message $message): string => $message->format())
            ->implode("\n");
    }

    /**
     * Determine if the collection has a message with the given role.
     */
    public function hasMessageByRole(MessageRole $role): bool
    {
        return $this->first(fn(Message $message): bool => $message->role() === $role) !== null;
    }

    /**
     * Get all the message placeholders in the collection.
     *
     * @return \Illuminate\Support\Collection<int, \Cortex\LLM\Data\Messages\MessagePlaceholder>
     */
    public function getPlaceholders(): Collection
    {
        return $this->filter(
            fn(Message|MessagePlaceholder $message): bool => $message instanceof MessagePlaceholder,
        )->collect();
    }

    /**
     * Get all the messages without placeholders in the collection.
     *
     * @return self<int, \Cortex\LLM\Contracts\Message>
     */
    public function withoutPlaceholders(): self
    {
        return $this->reject(
            fn(Message|MessagePlaceholder $message): bool => $message instanceof MessagePlaceholder,
        );
    }

    /**
     * Get only the message placeholders in the collection.
     *
     * @return self<int, \Cortex\LLM\Data\Messages\MessagePlaceholder>
     */
    public function onlyPlaceholders(): self
    {
        return $this->filter(
            fn(Message|MessagePlaceholder $message): bool => $message instanceof MessagePlaceholder,
        );
    }

    /**
     * Determine if the collection has a message placeholder with the given name.
     */
    public function hasPlaceholder(string $name): bool
    {
        return $this->getPlaceholders()
            ->contains(fn(MessagePlaceholder $placeholder): bool => $placeholder->name === $name);
    }

    /**
     * Replace a message placeholder with the given name with the given messages.
     *
     * @param self|array<int, \Cortex\LLM\Contracts\Message> $replacementMessages
     */
    public function replacePlaceholder(string $name, self|array $replacementMessages): self
    {
        $collection = new self();

        $this->each(function (Message|MessagePlaceholder $message) use ($name, $replacementMessages, $collection): void {
            if ($message instanceof MessagePlaceholder && $message->name === $name) {
                foreach ($replacementMessages as $replacementMessage) {
                    $collection->push($replacementMessage);
                }
            } else {
                $collection->push($message);
            }
        });

        return $collection;
    }
}
