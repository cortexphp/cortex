import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../wayfinder'
import agents from './agents'
import agui from './agui'
/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:6
* @route '/cortex'
*/
export const dashboard = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: dashboard.url(options),
    method: 'get',
})

dashboard.definition = {
    methods: ["get","head"],
    url: '/cortex',
} satisfies RouteDefinition<["get","head"]>

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:6
* @route '/cortex'
*/
dashboard.url = (options?: RouteQueryOptions) => {
    return dashboard.definition.url + queryParams(options)
}

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:6
* @route '/cortex'
*/
dashboard.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: dashboard.url(options),
    method: 'get',
})

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:6
* @route '/cortex'
*/
dashboard.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: dashboard.url(options),
    method: 'head',
})

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:10
* @route '/cortex/playground'
*/
export const playground = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: playground.url(options),
    method: 'get',
})

playground.definition = {
    methods: ["get","head"],
    url: '/cortex/playground',
} satisfies RouteDefinition<["get","head"]>

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:10
* @route '/cortex/playground'
*/
playground.url = (options?: RouteQueryOptions) => {
    return playground.definition.url + queryParams(options)
}

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:10
* @route '/cortex/playground'
*/
playground.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: playground.url(options),
    method: 'get',
})

/**
* @see Users/sean/Code/cortexphp/cortex/routes/web.php:10
* @route '/cortex/playground'
*/
playground.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: playground.url(options),
    method: 'head',
})

const cortex = {
    agents: Object.assign(agents, agents),
    agui: Object.assign(agui, agui),
    dashboard: Object.assign(dashboard, dashboard),
    playground: Object.assign(playground, playground),
}

export default cortex