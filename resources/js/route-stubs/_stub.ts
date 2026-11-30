/* Stub for wayfinder-generated routes unavailable because their web routes are disabled. */
const handler: ProxyHandler<any> = {
    get(_target, prop) {
        if (prop === '__esModule') return true;
        if (prop === 'then') return undefined;
        return routeStub;
    },
    apply() {
        return routeStub;
    },
};

const routeStub: any = new Proxy(function routeStub() {
    return routeStub;
}, handler);

export default routeStub;

export const login = routeStub;
export const logout = routeStub;
export const register = routeStub;
export const dashboard = routeStub;
export const home = routeStub;
export const email = routeStub;
export const password = routeStub;
export const confirm = routeStub;
export const reset = routeStub;
export const verify = routeStub;
export const send = routeStub;
export const edit = routeStub;
export const update = routeStub;
export const destroy = routeStub;
export const store = routeStub;
export const create = routeStub;
export const show = routeStub;
export const index = routeStub;
export const appearance = routeStub;
export const profile = routeStub;
export const security = routeStub;
export const enable = routeStub;
export const disable = routeStub;
export const qrCode = routeStub;
export const recoveryCodes = routeStub;
export const secretKey = routeStub;
export const regenerateRecoveryCodes = routeStub;
export const notice = routeStub;
export const request = routeStub;
export const twoFactor = routeStub;
export const challenge = routeStub;
export const toggle = routeStub;
export const authenticate = routeStub;
export const confirmPassword = routeStub;

