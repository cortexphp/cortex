import {
    queryParams,
    type RouteQueryOptions,
    type RouteDefinition,
    applyUrlDefaults,
} from "./../../../../wayfinder";
/**
 * @see \Cortex\Http\Controllers\AgentsController::invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
 * @route '/api/agents/{agent}/invoke'
 */
export const invoke = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: invoke.url(args, options),
    method: "get",
});

invoke.definition = {
    methods: ["get", "post", "head"],
    url: "/api/agents/{agent}/invoke",
} satisfies RouteDefinition<["get", "post", "head"]>;

/**
 * @see \Cortex\Http\Controllers\AgentsController::invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
 * @route '/api/agents/{agent}/invoke'
 */
invoke.url = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
) => {
    if (typeof args === "string" || typeof args === "number") {
        args = { agent: args };
    }

    if (typeof args === "object" && !Array.isArray(args) && "string" in args) {
        args = { agent: args.string };
    }

    if (Array.isArray(args)) {
        args = {
            agent: args[0],
        };
    }

    args = applyUrlDefaults(args);

    const parsedArgs = {
        agent: typeof args.agent === "object" ? args.agent.string : args.agent,
    };

    return (
        invoke.definition.url
            .replace("{agent}", parsedArgs.agent.toString())
            .replace(/\/+$/, "") + queryParams(options)
    );
};

/**
 * @see \Cortex\Http\Controllers\AgentsController::invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
 * @route '/api/agents/{agent}/invoke'
 */
invoke.get = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: invoke.url(args, options),
    method: "get",
});

/**
 * @see \Cortex\Http\Controllers\AgentsController::invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
 * @route '/api/agents/{agent}/invoke'
 */
invoke.post = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"post"> => ({
    url: invoke.url(args, options),
    method: "post",
});

/**
 * @see \Cortex\Http\Controllers\AgentsController::invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
 * @route '/api/agents/{agent}/invoke'
 */
invoke.head = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"head"> => ({
    url: invoke.url(args, options),
    method: "head",
});

/**
 * @see \Cortex\Http\Controllers\AgentsController::stream
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
 * @route '/api/agents/{agent}/stream'
 */
export const stream = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: stream.url(args, options),
    method: "get",
});

stream.definition = {
    methods: ["get", "post", "head"],
    url: "/api/agents/{agent}/stream",
} satisfies RouteDefinition<["get", "post", "head"]>;

/**
 * @see \Cortex\Http\Controllers\AgentsController::stream
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
 * @route '/api/agents/{agent}/stream'
 */
stream.url = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
) => {
    if (typeof args === "string" || typeof args === "number") {
        args = { agent: args };
    }

    if (typeof args === "object" && !Array.isArray(args) && "string" in args) {
        args = { agent: args.string };
    }

    if (Array.isArray(args)) {
        args = {
            agent: args[0],
        };
    }

    args = applyUrlDefaults(args);

    const parsedArgs = {
        agent: typeof args.agent === "object" ? args.agent.string : args.agent,
    };

    return (
        stream.definition.url
            .replace("{agent}", parsedArgs.agent.toString())
            .replace(/\/+$/, "") + queryParams(options)
    );
};

/**
 * @see \Cortex\Http\Controllers\AgentsController::stream
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
 * @route '/api/agents/{agent}/stream'
 */
stream.get = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: stream.url(args, options),
    method: "get",
});

/**
 * @see \Cortex\Http\Controllers\AgentsController::stream
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
 * @route '/api/agents/{agent}/stream'
 */
stream.post = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"post"> => ({
    url: stream.url(args, options),
    method: "post",
});

/**
 * @see \Cortex\Http\Controllers\AgentsController::stream
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
 * @route '/api/agents/{agent}/stream'
 */
stream.head = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"head"> => ({
    url: stream.url(args, options),
    method: "head",
});

const agents = {
    invoke: Object.assign(invoke, invoke),
    stream: Object.assign(stream, stream),
};

export default agents;
