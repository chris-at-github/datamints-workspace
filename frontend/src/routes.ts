import { index, layout, route, type RouteConfig } from "@react-router/dev/routes";

// "react-router build" sets NODE_ENV to production, so the component page is not part of the build.
const developmentRoutes =
  process.env.NODE_ENV === "production" ? [] : [route("components", "routes/components/components.tsx")];

export default [
  route("login", "routes/login/login.tsx"),
  // Every page that needs a login belongs in here.
  layout("routes/protected/protected.tsx", [
    index("routes/home/home.tsx"),
    route("tickets", "routes/tickets/tickets.tsx"),
    route("tickets/archive", "routes/tickets/archive.tsx"),
    route("tickets/drafts/:id", "routes/tickets/draft.tsx"),
    route("tickets/:type/:id", "routes/tickets/ticket.tsx"),
    route("tickets/:type/:id/edit", "routes/tickets/edit.tsx"),
    route("settings", "routes/settings/settings.tsx"),
  ]),
  ...developmentRoutes,
] satisfies RouteConfig;
