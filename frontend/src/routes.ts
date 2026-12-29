import { index, route, type RouteConfig } from "@react-router/dev/routes";

// "react-router build" sets NODE_ENV to production, so the component page is not part of the build.
const developmentRoutes =
  process.env.NODE_ENV === "production" ? [] : [route("components", "routes/components/components.tsx")];

export default [index("routes/home/home.tsx"), ...developmentRoutes] satisfies RouteConfig;
