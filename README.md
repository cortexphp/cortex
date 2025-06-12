# Cortex

Cortex is an AI framework that brings advanced artificial intelligence capabilities to your Laravel projects.

## Installation

```bash
composer require cortexphp/cortex
```

## Usage

```php
$jokeGenerator = Cortex::prompt('Tell me a joke about {topic}')
    ->llm('openai', 'gpt-4o');

$joke = $jokeGenerator->invoke([
    'topic' => 'programming',
]);

```
