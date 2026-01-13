import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../wayfinder'
/**
* @see \Cortex\Http\Controllers\AGUIController::__invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
* @route '/cortex/agui'
*/
const AGUIController = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: AGUIController.url(options),
    method: 'post',
})

AGUIController.definition = {
    methods: ["post"],
    url: '/cortex/agui',
} satisfies RouteDefinition<["post"]>

/**
* @see \Cortex\Http\Controllers\AGUIController::__invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
* @route '/cortex/agui'
*/
AGUIController.url = (options?: RouteQueryOptions) => {
    return AGUIController.definition.url + queryParams(options)
}

/**
* @see \Cortex\Http\Controllers\AGUIController::__invoke
* @see Users/sean/Code/cortexphp/cortex/src/Http/Controllers/AGUIController.php:19
* @route '/cortex/agui'
*/
AGUIController.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: AGUIController.url(options),
    method: 'post',
})

export default AGUIController