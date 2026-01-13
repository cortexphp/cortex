import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../wayfinder'
/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
export const invoke = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: invoke.url(args, options),
    method: 'get',
})

invoke.definition = {
    methods: ["get","head","post","put","patch","delete","options"],
    url: '/cortex/agents/{agent}/invoke',
} satisfies RouteDefinition<["get","head","post","put","patch","delete","options"]>

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.url = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { agent: args }
    }

    if (Array.isArray(args)) {
        args = {
            agent: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        agent: args.agent,
    }

    return invoke.definition.url
            .replace('{agent}', parsedArgs.agent.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.get = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: invoke.url(args, options),
    method: 'get',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.head = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: invoke.url(args, options),
    method: 'head',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.post = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: invoke.url(args, options),
    method: 'post',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.put = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: invoke.url(args, options),
    method: 'put',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.patch = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: invoke.url(args, options),
    method: 'patch',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.delete = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: invoke.url(args, options),
    method: 'delete',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:22
* @route '/cortex/agents/{agent}/invoke'
*/
invoke.options = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'options'> => ({
    url: invoke.url(args, options),
    method: 'options',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
export const stream = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: stream.url(args, options),
    method: 'get',
})

stream.definition = {
    methods: ["get","head","post","put","patch","delete","options"],
    url: '/cortex/agents/{agent}/stream',
} satisfies RouteDefinition<["get","head","post","put","patch","delete","options"]>

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.url = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { agent: args }
    }

    if (Array.isArray(args)) {
        args = {
            agent: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        agent: args.agent,
    }

    return stream.definition.url
            .replace('{agent}', parsedArgs.agent.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.get = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: stream.url(args, options),
    method: 'get',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.head = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: stream.url(args, options),
    method: 'head',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.post = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: stream.url(args, options),
    method: 'post',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.put = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: stream.url(args, options),
    method: 'put',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.patch = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: stream.url(args, options),
    method: 'patch',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.delete = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: stream.url(args, options),
    method: 'delete',
})

/**
* @see \Cortex\Http\Controllers\AgentsController::stream
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AgentsController.php:62
* @route '/cortex/agents/{agent}/stream'
*/
stream.options = (args: { agent: string | number } | [agent: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'options'> => ({
    url: stream.url(args, options),
    method: 'options',
})

const agents = {
    invoke: Object.assign(invoke, invoke),
    stream: Object.assign(stream, stream),
}

export default agents