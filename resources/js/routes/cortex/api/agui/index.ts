import {
    queryParams,
    type RouteQueryOptions,
    type RouteDefinition,
} from "./../../../../wayfinder";
/**
 * @see \Cortex\Http\Controllers\AGUIController::__invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
 * @route '/api/agui'
 */
export const invoke = (
    options?: RouteQueryOptions,
): RouteDefinition<"post"> => ({
    url: invoke.url(options),
    method: "post",
});

invoke.definition = {
    methods: ["post"],
    url: "/api/agui",
} satisfies RouteDefinition<["post"]>;

/**
 * @see \Cortex\Http\Controllers\AGUIController::__invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
 * @route '/api/agui'
 */
invoke.url = (options?: RouteQueryOptions) => {
    return invoke.definition.url + queryParams(options);
};

/**
 * @see \Cortex\Http\Controllers\AGUIController::__invoke
 * @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
 * @route '/api/agui'
 */
invoke.post = (options?: RouteQueryOptions): RouteDefinition<"post"> => ({
    url: invoke.url(options),
    method: "post",
});

const agui = {
    invoke: Object.assign(invoke, invoke),
};

export default agui;
