import { reactRouter } from "@react-router/dev/vite";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [reactRouter()],
  resolve: {
    tsconfigPaths: true,
  },
  // Finds the dependencies of all pages at the start. Otherwise the first visit of a page bundles
  // them again and reloads the page.
  optimizeDeps: {
    entries: ["src/root.tsx", "src/routes/**/!(*.test).tsx"],
  },
  server: {
    host: "0.0.0.0",
    port: 5173,
    strictPort: true,
    allowedHosts: [".ddev.site"],
    // Same origin as in production: the browser only talks to the frontend, so no CORS is needed.
    proxy: {
      "/api": "http://localhost",
    },
  },
});
