(() => {
    const apiRoot = "../backend/public/api";
    const tokenKey = "spendwise.accessToken";
    let pendingRequests = 0;

    class ApiError extends Error {
        constructor(message, status, code = "request_failed") {
            super(message);
            this.name = "ApiError";
            this.status = status;
            this.code = code;
        }
    }

    async function request(path, options = {}) {
        const { publicRequest = false, ...fetchOptions } = options;
        const headers = new Headers(fetchOptions.headers || {});
        headers.set("Accept", "application/json");
        if (fetchOptions.body !== undefined) headers.set("Content-Type", "application/json");
        const token = localStorage.getItem(tokenKey);
        if (!publicRequest && token) headers.set("Authorization", `Bearer ${token}`);

        pendingRequests += 1;
        window.dispatchEvent(new CustomEvent("spendwise:loading", { detail: pendingRequests > 0 }));
        try {
            let response;
            try {
                response = await fetch(`${apiRoot}${path}`, { ...fetchOptions, headers });
            } catch {
                throw new ApiError("The server could not be reached. Check that Apache and the API are running.", 0, "network_error");
            }

            let payload = null;
            if (response.status !== 204) {
                try { payload = await response.json(); } catch { payload = null; }
            }
            if (response.status === 401 && !publicRequest) {
                localStorage.removeItem(tokenKey);
                window.dispatchEvent(new CustomEvent("spendwise:unauthorized"));
            }
            if (response.status === 403) {
                window.dispatchEvent(new CustomEvent("spendwise:forbidden", {
                    detail: payload?.error?.message || "You do not have permission to perform this action."
                }));
            }
            if (!response.ok) {
                throw new ApiError(payload?.error?.message || `Request failed with HTTP ${response.status}.`, response.status, payload?.error?.code || "request_failed");
            }
            return payload?.data ?? payload;
        } finally {
            pendingRequests -= 1;
            window.dispatchEvent(new CustomEvent("spendwise:loading", { detail: pendingRequests > 0 }));
        }
    }

    const send = (method, path, value, options = {}) => request(path, {
        ...options,
        method,
        ...(value === undefined ? {} : { body: JSON.stringify(value) })
    });

    window.spendWiseApi = {
        ApiError,
        tokenKey,
        request,
        get: path => request(path),
        post: (path, value, options) => send("POST", path, value, options),
        put: (path, value) => send("PUT", path, value),
        patch: (path, value) => send("PATCH", path, value),
        delete: path => send("DELETE", path)
    };
})();
