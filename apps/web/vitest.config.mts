import { fileURLToPath } from "node:url";
import { defineConfig } from "vitest/config";

export default defineConfig({
  resolve: {
    alias: { "@": fileURLToPath(new URL("./src", import.meta.url)) },
  },
  test: {
    environment: "node",
    include: ["src/**/*.test.ts"],
    env: {
      BACKEND_INTERNAL_URL: "http://backend.internal",
      BFF_SERVICE_SECRET: "test-bff-secret-0123456789abcdef0123",
      NEXT_PUBLIC_SITE_URL: "https://portal.test",
    },
  },
});
