import { writeFile } from "node:fs/promises";

const hostname = "shishka.shop";
const worker = "shishka-site";
const account = process.env.CLOUDFLARE_ACCOUNT_ID;
const token = process.env.CLOUDFLARE_API_TOKEN;
if (!account || !token) throw new Error("Cloudflare deployment credentials are missing.");

async function api(path, method = "GET", body) {
  const response = await fetch("https://api.cloudflare.com/client/v4" + path, {
    method,
    redirect: "error",
    headers: { Authorization: "Bearer " + token, "Content-Type": "application/json" },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const data = await response.json();
  if (!response.ok || !data.success) {
    const errors = (data.errors ?? []).map(error => error.code + " " + error.message);
    throw new Error(method + " " + path.split("?")[0] + " returned " + response.status + ": " + errors.join(", "));
  }
  return data.result;
}

const filters = new URLSearchParams({ name: hostname, "account.id": account });
const matches = await api("/zones?" + filters);
const zone = matches.find(item => item.name === hostname && item.account?.id === account)
  ?? await api("/zones", "POST", { name: hostname, account: { id: account }, type: "full" });
if (zone.name !== hostname || zone.account?.id !== account) throw new Error("Unexpected zone.");

const report = { hostname, status: zone.status, nameservers: zone.name_servers };
console.log(JSON.stringify(report, null, 2));
await writeFile("domain-status.json", JSON.stringify(report, null, 2) + "\n");

if (zone.status === "active") {
  const endpoint = "/accounts/" + account + "/workers/domains";
  const domains = await api(endpoint + "?" + new URLSearchParams({ hostname, zone_id: zone.id }));
  const binding = domains.find(item => item.hostname === hostname);
  if (binding && binding.service !== worker) throw new Error("Another Worker already serves this domain.");
  if (!binding) {
    const records = await api("/zones/" + zone.id + "/dns_records?" + new URLSearchParams({ name: hostname }));
    if (records.some(record => ["A", "AAAA", "CNAME"].includes(record.type))) {
      throw new Error("Review the existing apex address records before connecting this Worker.");
    }
    await api(endpoint, "PUT", { hostname, service: worker, environment: "production", zone_id: zone.id });
  }
  console.log("Custom domain assigned to " + worker);
} else {
  console.log("After the registrar updates delegation and the zone becomes active, rerun this workflow.");
}
