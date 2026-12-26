import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

export default defineConfig({
  plugins: [react()],
  server: {
    // During `npm run dev`, proxy API calls to the PHP API.
    proxy: {
      "/api": "http://localhost:3138",
    },
  },
});
