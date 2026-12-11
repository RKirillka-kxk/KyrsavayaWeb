import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

export default defineConfig({
  plugins: [react()],
  server: {
    host: "0.0.0.0",
    port: 5173,
    strictPort: true,
    watch: {
      usePolling: true,
      interval: 300,
    },
    proxy: {
      "/api": {
        target: "http://127.0.0.1",
        changeOrigin: true,
      },
      "/img": {
        target: "http://127.0.0.1",
        changeOrigin: true,
      },
    },
  },
});
