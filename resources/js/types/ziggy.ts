import { Config, RouteParams } from 'ziggy-js';

declare global {
    function route(): Config;
    // Ziggy's runtime accepts the fully typed params object as well as a
    // scalar id (e.g. route('bookings.show', item.code)) or an array of
    // parameters, so the ambient declaration mirrors that contract instead
    // of the object-only RouteParams shape.
    function route(
        name: string,
        params?: RouteParams<typeof name> | string | number | readonly (string | number)[] | undefined,
        absolute?: boolean,
    ): string;
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        route: typeof route;
    }
}
