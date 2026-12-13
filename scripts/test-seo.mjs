import assert from "node:assert/strict";

/** Minimal stand-in for the built index.html, with the tags the renderer replaces. */
export const seoTemplate = `<!doctype html><html lang="de"><head><meta charset="utf-8">
<title>Static</title><meta name="description" content="static"><meta name="keywords" content="x">
<link rel="canonical" href="https://mediterrano-em.de/"><meta property="og:title" content="static">
<script type="application/ld+json">{"static":true}</script></head><body><app-root></app-root></body></html>`;

function graph(html) {
  const match = html.match(/<script type="application\/ld\+json">(.*?)<\/script>/s);
  assert.ok(match, "Structured data present");
  return JSON.parse(match[1])["@graph"];
}

/**
 * Runs after the navigation test published "angebot-anfragen" and
 * "catering-anfragen" as switched off.
 */
export async function testSeo(request, base) {
  const get = async (path) => {
    const response = await fetch(base + path, { redirect: "manual" });
    return { status: response.status, text: await response.text(), headers: response.headers };
  };

  // Publish hostile page HTML and text to prove the snapshot stays inert.
  const draft = (await request("draft")).data;
  const content = structuredClone(draft.content);
  const about = content.pages.find((p) => p.id === "ueber-uns");
  about.body = '<p onclick="steal()">Familie</p><script>alert(1)</script><a href="javascript:alert(1)">x</a><img src="uploads/a.webp" onerror="x()">';
  about.description = "Familienbetrieb </script><script>alert(2)</script>";
  content.settings.hours = "Montag – Freitag 09:00 – 19:00\nSamstag 09:00 – 18:00\nSonntag geschlossen";
  const saved = await request("draft", { method: "PUT", body: { content, revision: draft.revision } });
  assert.equal(saved.status, 200);
  assert.equal((await request("publish", { method: "POST", body: { revision: saved.data.revision } })).status, 200);

  const menu = await get("/produkte");
  assert.equal(menu.status, 200);
  assert.match(menu.text, /<link rel="canonical" href="https:\/\/mediterrano-em\.de\/produkte">/);
  assert.equal((menu.text.match(/<title>/g) || []).length, 1, "Template title replaced");
  assert.ok(!menu.text.includes('name="keywords"'));
  assert.ok(!menu.text.includes('{"static":true}'));
  const menuGraph = graph(menu.text);
  const business = menuGraph.find((n) => n["@id"]?.endsWith("/#business"));
  assert.equal(business.telephone.startsWith("+49 "), true);
  assert.deepEqual(business.openingHoursSpecification[0].dayOfWeek, ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"]);
  assert.equal(business.openingHoursSpecification.length, 2, "Closed days are skipped");
  const menuNode = menuGraph.find((n) => n["@type"] === "Menu");
  assert.ok(menuNode.hasMenuSection.some((s) => s.hasMenuItem.some((i) => i.offers?.priceCurrency === "EUR")));
  assert.match(menu.text, /<app-root><div class="seo-snapshot">.*<h2 id="[a-z-]+">/s, "Menu readable without JavaScript");

  const aboutPage = await get("/ueber-uns");
  assert.equal(aboutPage.status, 200);
  const snapshot = aboutPage.text.slice(aboutPage.text.indexOf("<app-root>"));
  assert.match(snapshot, /<p>Familie<\/p>/);
  for (const bad of ["<script>alert", "onclick", "javascript:", "onerror"]) assert.ok(!snapshot.includes(bad), bad);
  assert.ok(!aboutPage.text.includes("</script><script>alert(2)"), "JSON-LD cannot close its script tag");
  assert.ok(graph(aboutPage.text).some((n) => n["@type"] === "AboutPage" && n.breadcrumb));

  const missing = await get("/gibt-es-nicht");
  assert.equal(missing.status, 404);
  assert.match(missing.text, /noindex/);
  assert.ok(!missing.text.includes('rel="canonical"'));

  assert.equal((await get("/angebot-anfragen")).status, 302, "Switched-off pages redirect");
  assert.equal((await get("/produkte/")).status, 301, "Trailing slash is normalized");
  const admin = await get("/admin");
  assert.match(admin.text, /noindex,nofollow/);
  assert.ok(!admin.text.includes('<div class="seo-snapshot">'), "No snapshot on admin");

  const sitemap = await get("/sitemap.xml");
  assert.match(sitemap.headers.get("content-type"), /xml/);
  assert.match(sitemap.text, /<loc>https:\/\/mediterrano-em\.de\/produkte<\/loc>/);
  assert.ok(!sitemap.text.includes("/angebot-anfragen"), "Switched-off pages are not listed");

  const llms = await get("/llms.txt");
  assert.match(llms.headers.get("content-type"), /text\/plain/);
  assert.match(llms.text, /^# Mediterrano/);
  assert.match(llms.text, /## Speisekarte/);
  console.log("SEO checks passed: per-page head tags, structured data, crawlable snapshot, sanitizing, 404, redirects, sitemap and llms.txt.");
}
