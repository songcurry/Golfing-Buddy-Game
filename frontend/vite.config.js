import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";

const proxy = {
    "^/admin(?:/|$)": { target: "http://127.0.0.1:8110", changeOrigin: true, ws: true },
    "/api": { target: "http://127.0.0.1:8089", changeOrigin: true },
    "/up": { target: "http://127.0.0.1:8089", changeOrigin: true },
};

export default defineConfig({
    plugins: [vue()],
    server: { proxy },
    preview: { proxy },
});
