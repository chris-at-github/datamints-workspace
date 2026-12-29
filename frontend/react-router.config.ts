import type { Config } from "@react-router/dev/config";

export default {
  appDirectory: "src",
  // The build consists of static files only, the data comes from the REST API.
  ssr: false,
} satisfies Config;
