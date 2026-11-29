export default {
  fetch(request) {
    const headers = { "Cache-Control": "no-store", "X-Robots-Tag": "noindex" };
    if (new URL(request.url).pathname !== "/health") {
      return new Response(null, { status: 404, headers });
    }
    if (request.method !== "GET" && request.method !== "HEAD") {
      return new Response(null, { status: 405, headers: { ...headers, Allow: "GET, HEAD" } });
    }
    const health = Response.json({ service: "shishka-site", status: "ok" }, { headers });
    return request.method === "HEAD" ? new Response(null, health) : health;
  },
};
