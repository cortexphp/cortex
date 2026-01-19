import {
    queryParams,
    type RouteQueryOptions,
    type RouteDefinition,
    applyUrlDefaults,
} from "./../../../wayfinder";
/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:13
 * @route '/cortex/agents'
 */
export const index = (options?: RouteQueryOptions): RouteDefinition<"get"> => ({
    url: index.url(options),
    method: "get",
});

index.definition = {
    methods: ["get", "head"],
    url: "/cortex/agents",
} satisfies RouteDefinition<["get", "head"]>;

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:13
 * @route '/cortex/agents'
 */
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options);
};

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:13
 * @route '/cortex/agents'
 */
index.get = (options?: RouteQueryOptions): RouteDefinition<"get"> => ({
    url: index.url(options),
    method: "get",
});

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:13
 * @route '/cortex/agents'
 */
index.head = (options?: RouteQueryOptions): RouteDefinition<"head"> => ({
    url: index.url(options),
    method: "head",
});

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:20
 * @route '/cortex/agents/{agent}'
 */
export const show = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: show.url(args, options),
    method: "get",
});

show.definition = {
    methods: ["get", "head"],
    url: "/cortex/agents/{agent}",
} satisfies RouteDefinition<["get", "head"]>;

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:20
 * @route '/cortex/agents/{agent}'
 */
show.url = (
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
        show.definition.url
            .replace("{agent}", parsedArgs.agent.toString())
            .replace(/\/+$/, "") + queryParams(options)
    );
};

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:20
 * @route '/cortex/agents/{agent}'
 */
show.get = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: show.url(args, options),
    method: "get",
});

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:20
 * @route '/cortex/agents/{agent}'
 */
show.head = (
    args:
        | { agent: string | number | { string: string | number } }
        | [agent: string | number | { string: string | number }]
        | string
        | number
        | { string: string | number },
    options?: RouteQueryOptions,
): RouteDefinition<"head"> => ({
    url: show.url(args, options),
    method: "head",
});

const agents = {
    index: Object.assign(index, index),
    show: Object.assign(show, show),
};

export default agents;
