import { defineConfig } from "vitest/config";

// Own file without the React Router plugin: it expects a running application and not single components.
export default defineConfig({
  resolve: {
    tsconfigPaths: true,
  },
  test: {
    environment: "jsdom",
    include: ["src/**/*.test.{ts,tsx}"],
    setupFiles: ["./src/test/setup.ts"],
    // Class names of CSS Modules stay readable, e.g. "button--primary".
    css: { modules: { classNameStrategy: "non-scoped" } },
  },
});
