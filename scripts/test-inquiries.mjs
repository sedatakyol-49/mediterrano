import assert from "node:assert/strict";
import { randomBytes } from "node:crypto";

export async function testInquiries(request, base) {
  assert.equal(
    (await request("inquiries", { authenticated: false })).status,
    401,
  );
  assert.equal(
    (await request("request-offer", { method: "POST", body: {}, token: "" }))
      .status,
    403,
  );
  const catalog = (await request("content")).data.content;
  const product = catalog.products.find((p) => p.priceCents !== null);
  const body = {
    requestKey: randomBytes(16).toString("hex"),
    name: "PRIVATE INQUIRY",
    email: "customer@example.test",
    phone: "",
    eventDate: "2026-12-20",
    address: "Private address",
    message: "Private wishes",
    guests: 10,
    consent: true,
    website: "",
    items: [
      {
        productId: product.id,
        quantity: 3,
        priceCents: 1,
        name: "Forged name",
      },
    ],
  };
  // Public submission also requires the session CSRF token.
  const sessionResponse = await fetch(base + "/api/index.php?action=session");
  const csrf = (await sessionResponse.json()).csrf;
  const cookie = sessionResponse.headers.get("set-cookie").split(";")[0];
  const anonymous = await fetch(base + "/api/index.php?action=request-offer", {
    method: "POST",
    headers: {
      Cookie: cookie,
      "X-CSRF-Token": csrf,
      "Content-Type": "application/json",
    },
    body: JSON.stringify(body),
  });
  let created = { status: anonymous.status, data: await anonymous.json() };
  assert.equal(created.status, 201);
  assert.match(created.data.id, /^inq-[a-f0-9]{16}$/);
  assert.deepEqual(
    (await request("request-offer", { method: "POST", body })).data,
    created.data,
    "Retries are idempotent",
  );
  let rows = (await request("inquiries")).data.items;
  assert.equal(rows.length, 1);
  let row = rows[0];
  assert.equal(row.content.items[0].name, product.name);
  assert.equal(row.content.items[0].priceCents, product.priceCents);
  assert.equal(row.content.emailStatus, "not_configured");
  assert.ok(
    !JSON.stringify((await request("content")).data).includes(
      "PRIVATE INQUIRY",
    ),
  );
  const update = {
    id: created.data.id,
    revision: row.revision,
    status: "contacted",
    notes: "Internal note",
  };
  assert.equal(
    (await request("inquiries", { method: "PUT", body: update, token: "" }))
      .status,
    403,
  );
  assert.equal(
    (await request("inquiries", { method: "PUT", body: update })).status,
    200,
  );
  assert.equal(
    (await request("inquiries", { method: "PUT", body: update })).status,
    409,
  );
  row = (
    await request("inquiry-email", {
      method: "POST",
      body: { id: created.data.id },
    })
  ).data;
  assert.equal(row.content.status, "contacted");
  assert.equal(row.content.notes, "Internal note");
  for (const change of [
    { items: [{ productId: "missing", quantity: 1 }] },
    { items: [{ productId: product.id, quantity: 0 }] },
    { eventDate: "2026-02-30" },
    { items: [body.items[0], body.items[0]] },
  ]) {
    assert.equal(
      (
        await request("request-offer", {
          method: "POST",
          body: {
            ...body,
            ...change,
            requestKey: randomBytes(16).toString("hex"),
          },
        })
      ).status,
      422,
    );
  }
  assert.equal(
    (
      await request("request-offer", {
        method: "POST",
        body: { ...body, requestKey: randomBytes(16).toString("hex") },
      })
    ).status,
    429,
  );
  await testCatering(request);
  console.log(
    "Inquiry checks passed: CSRF, private access, trusted catalog, idempotency, durable storage without SMTP, revisions, validation and throttling.",
  );
}

async function testCatering(request) {
  const menu = (await request("content")).data.content.catering;
  assert.ok(menu.groups.length > 0 && menu.items.length > 0, "Seeded catering menu is public");
  const limited = menu.groups.find((g) => g.maxChoices > 0);
  const inGroup = (g) => menu.items.filter((i) => i.groupId === g.id).map((i) => i.id);
  const warm = menu.items.find((i) => i.groupId === "warm");
  const future = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
  const body = {
    requestKey: randomBytes(16).toString("hex"),
    name: "PRIVATE CATERING",
    email: "catering@example.test",
    phone: "0123",
    eventDate: future,
    eventTime: "18:30",
    eventType: "Firmenfeier",
    guests: 40,
    service: "delivery",
    address: "Firmenweg 1",
    dietary: "5 vegetarisch",
    message: "",
    consent: true,
    website: "",
    dishes: [warm.id, ...inGroup(limited).slice(0, limited.maxChoices)],
    name_forged: "ignored",
  };
  const created = await request("request-catering", { method: "POST", body });
  assert.equal(created.status, 201);
  assert.deepEqual(
    (await request("request-catering", { method: "POST", body })).data,
    created.data,
    "Catering retries are idempotent",
  );
  const row = (await request("inquiries")).data.items.find(
    (r) => r.content.id === created.data.id,
  );
  assert.equal(row.content.type, "catering");
  assert.equal(row.content.guests, 40);
  assert.equal(row.content.catering.service, "delivery");
  const names = row.content.catering.selections.flatMap((g) => g.items.map((i) => i.name));
  assert.ok(names.includes(warm.name), "Dish names come from the published menu");
  assert.ok(!JSON.stringify((await request("content")).data).includes("PRIVATE CATERING"));
  for (const change of [
    { dishes: inGroup(limited).slice(0, limited.maxChoices + 1) },
    { dishes: ["missing"] },
    { service: "delivery", address: "" },
    { eventDate: "2020-01-01" },
  ]) {
    const response = await request("request-catering", {
      method: "POST",
      body: { ...body, ...change, requestKey: randomBytes(16).toString("hex") },
    });
    assert.equal(response.status, 422, JSON.stringify(change));
  }
  assert.equal(
    (
      await request("request-catering", {
        method: "POST",
        body: { ...body, requestKey: randomBytes(16).toString("hex") },
      })
    ).status,
    429,
  );
}
