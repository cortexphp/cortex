import {
    queryParams,
    type RouteQueryOptions,
    type RouteDefinition,
} from "./../../wayfinder";
import api from "./api";
import agents from "./agents";
/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:8
 * @route '/cortex'
 */
export const dashboard = (
    options?: RouteQueryOptions,
): RouteDefinition<"get"> => ({
    url: dashboard.url(options),
    method: "get",
});

dashboard.definition = {
    methods: ["get", "head"],
    url: "/cortex",
} satisfies RouteDefinition<["get", "head"]>;

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:8
 * @route '/cortex'
 */
dashboard.url = (options?: RouteQueryOptions) => {
    return dashboard.definition.url + queryParams(options);
};

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:8
 * @route '/cortex'
 */
dashboard.get = (options?: RouteQueryOptions): RouteDefinition<"get"> => ({
    url: dashboard.url(options),
    method: "get",
});

/**
 * @see Users/sean/Code/cortexphp/cortex/routes/web.php:8
 * @route '/cortex'
 */
dashboard.head = (options?: RouteQueryOptions): RouteDefinition<"head"> => ({
    url: dashboard.url(options),
    method: "head",
});

const cortex = {
    api: Object.assign(api, api),
    dashboard: Object.assign(dashboard, dashboard),
    agents: Object.assign(agents, agents),
};

export default cortex;
