import {
  LabelRecord,
  Offer,
  basePrice,
  offerTotals,
} from '../../models/operations';

const escape = (value: unknown) =>
  String(value ?? '').replace(
    /[&<>"']/g,
    (c) =>
      ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[
        c
      ]!,
  );
export const euros = (cents: number | null) =>
  cents === null
    ? '—'
    : new Intl.NumberFormat('de-DE', {
        style: 'currency',
        currency: 'EUR',
      }).format(cents / 100);
export const germanDate = (date: string) =>
  date ? date.split('-').reverse().join('.') : '';
function safeImage(path: string): string {
  if (
    !/^(assets|uploads)\/[^<>"'\\]+\.(jpe?g|png|webp|gif)$/i.test(path) ||
    path.includes('..')
  )
    return '';
  return escape(new URL(path, location.origin + '/').href);
}
function image(path: string, className = ''): string {
  const src = safeImage(path);
  return src ? `<img class="${className}" src="${src}" alt="">` : '';
}
export function printShell(
  title: string,
  content: string,
  css = '',
  pageSize = 'A4',
  margin = 12,
): string {
  return `<!doctype html><html lang="de"><head><meta charset="utf-8"><title>${escape(title)}</title><style>
  *{box-sizing:border-box}body{margin:0;background:#e9ece7;color:#20372c;font:14px Arial,sans-serif}h1,h2,p{margin:0 0 12px}img{object-fit:contain} .controls{padding:18px;background:#20372c;color:white;position:sticky;top:0;z-index:2;display:flex;gap:20px;align-items:center;flex-wrap:wrap}button{padding:12px 20px;background:white;border:0;border-radius:4px;cursor:pointer;font-weight:bold}button:disabled{opacity:.5}.paper{background:white;width:210mm;min-height:297mm;margin:20px auto;padding:12mm;box-shadow:0 2px 12px #0002}.multiline{white-space:pre-line;overflow-wrap:anywhere}.print-warning{color:#ffdba1}.muted{color:#58675f}table{width:100%;border-collapse:collapse}th,td{text-align:left;vertical-align:top;padding:10px 6px;border-bottom:1px solid #dce1da}thead{display:table-header-group}tr{break-inside:avoid}.right{text-align:right;white-space:nowrap}footer{margin-top:22px;border-top:1px solid #dce1da;padding-top:12px;font-size:11px}
  ${css}
  @page{size:${pageSize};margin:${margin}mm}@media print{body{background:white}.controls{display:none}.paper{box-shadow:none;margin:0;padding:0;width:auto;min-height:0}.paper+.paper{break-before:page}h1,h2{break-after:avoid}a{color:inherit;text-decoration:none}}
  </style></head><body><div class="controls"><button id="print" disabled>Drucken / als PDF speichern</button><span id="print-status">Druckvorschau wird vorbereitet …</span></div>${content}</body></html>`;
}
/** Smallest text scale used to fit a label before it counts as overflowing. */
const MIN_LABEL_FIT = 0.6;
/** Compact labels use smaller base sizes, so their floor is higher (7pt × 0.72 ≈ 5pt minimum print size). */
const MIN_COMPACT_FIT = 0.72;
/**
 * Shrinks each label's text (via the --fit CSS variable) to the largest scale
 * that fits its fixed size. Returns how many labels still overflow at the minimum.
 */
export function fitLabels(doc: Document): number {
  const overflows = (el: HTMLElement) =>
    el.scrollHeight > el.clientHeight + 1 ||
    el.scrollWidth > el.clientWidth + 1;
  let failed = 0;
  for (const el of doc.querySelectorAll<HTMLElement>('.label')) {
    el.style.setProperty('--fit', '1');
    if (!overflows(el)) continue;
    // Binary search the largest scale in [MIN_LABEL_FIT, 1] that fits.
    let lo = el.classList.contains('compact') ? MIN_COMPACT_FIT : MIN_LABEL_FIT;
    let hi = 1;
    el.style.setProperty('--fit', String(lo));
    if (overflows(el)) {
      el.classList.add('too-long');
      failed++;
      continue;
    }
    while (hi - lo > 0.01) {
      const mid = (lo + hi) / 2;
      el.style.setProperty('--fit', String(mid));
      if (overflows(el)) hi = mid;
      else lo = mid;
    }
    el.style.setProperty('--fit', lo.toFixed(3));
  }
  return failed;
}
export function openPrintPreview(html: string): void {
  const preview = window.open('', '_blank');
  if (!preview)
    throw new Error('Bitte Pop-ups für die Druckvorschau erlauben.');
  preview.opener = null;
  preview.document.open();
  preview.document.write(html);
  preview.document.close();
  const ready = async () => {
    await Promise.all(
      [...preview.document.images].map((img) =>
        img.complete
          ? Promise.resolve()
          : new Promise<void>((resolve) => {
              img.onload = () => resolve();
              img.onerror = () => resolve();
            }),
      ),
    );
    await preview.document.fonts.ready;
    const overflow = fitLabels(preview.document);
    const failedImage = [...preview.document.images].some(
      (img) => !img.naturalWidth,
    );
    const button = preview.document.getElementById(
      'print',
    ) as HTMLButtonElement;
    const status = preview.document.getElementById('print-status')!;
    button.disabled = overflow > 0 || failedImage;
    status.textContent = overflow
      ? `${overflow} Etikett(en) zu klein – rot markiert. Bitte Maße vergrößern oder Text kürzen.`
      : failedImage
        ? 'Ein Bild konnte nicht geladen werden. Bitte die Vorschau erneut öffnen.'
        : 'Maßstab 100 % · Kopf- und Fußzeilen ausschalten · Papierformat wie in der Vorschau wählen';
    if (button.disabled) status.className = 'print-warning';
    button.addEventListener('click', () => {
      preview.focus();
      preview.print();
    });
  };
  if (preview.document.readyState === 'complete') void ready();
  else preview.addEventListener('load', () => void ready(), { once: true });
}
export interface LabelPrintSettings {
  width: number;
  height: number;
  margin: number;
  gap: number;
  paper: 'a4' | 'single';
}
export function labelsDocument(
  labels: LabelRecord[],
  settings: LabelPrintSettings,
  company: Record<string, string>,
): string {
  const { width: w, height: h, margin: m, gap: g } = settings;
  if (
    ![w, h, m, g].every(Number.isFinite) ||
    w < 40 ||
    w > 190 ||
    h < 25 ||
    h > 277 ||
    m < 0 ||
    m > 25 ||
    g < 0 ||
    g > 15
  )
    throw new Error('Bitte gültige Etikettenmaße eingeben.');
  const cols =
    settings.paper === 'single' ? 1 : Math.floor((210 - 2 * m + g) / (w + g));
  const rows =
    settings.paper === 'single' ? 1 : Math.floor((297 - 2 * m + g) / (h + g));
  if (cols < 1 || rows < 1 || !labels.length || labels.length > 200)
    throw new Error(
      'Die Etiketten passen nicht auf die Seite oder die Auswahl ist leer (maximal 200).',
    );
  // Larger sheets get proportionally larger type; fitLabels() still shrinks overfull labels.
  const scale = Math.min(1.5, Math.max(1, Math.min(w / 70, h / 45))).toFixed(3);
  // Small counter/package labels (e.g. 70 × 37 mm) use a denser two-column layout.
  const compact = h < 45 || w < 60;
  const labelHtml = (l: LabelRecord) => {
    const basis =
      l.priceBasis === '100g'
        ? '/ 100 g'
        : l.priceBasis === '100ml'
          ? '/ 100 ml'
          : l.priceBasis === 'piece'
            ? '/ Stück'
            : '';
    const base = basePrice(l);
    const baseUnit =
      l.priceBasis === '100ml' ||
      (l.priceBasis === 'package' && l.unit === 'ml')
        ? 'l'
        : 'kg';
    return `<article class="label ${escape(l.layout)}${compact ? ' compact' : ''}"><header>${image(company['logoImage'] || '', 'logo')}<div><h2>${escape(l.name)}</h2>${l.subtitle ? `<p>${escape(l.subtitle)}</p>` : ''}</div></header>${l.layout === 'detail' ? image(l.image, 'product-photo') : ''}<div class="facts"><div class="price">${escape(euros(l.priceCents))}<small> ${basis}</small></div><div class="keys">${l.quantity !== null && l.priceBasis === 'package' ? `<p class="key"><b>Inhalt:</b> ${escape(l.quantity)} ${escape(l.unit)}</p>` : ''}${base !== null ? `<p class="key"><b>Grundpreis:</b> ${escape(euros(base))} / ${baseUnit}</p>` : ''}${l.origin ? `<p class="key"><b>Herkunft:</b> ${escape(l.origin)}</p>` : ''}${l.bestBefore ? `<p>Mindestens haltbar bis: ${germanDate(l.bestBefore)}</p>` : ''}${l.batch ? `<p>Charge: ${escape(l.batch)}</p>` : ''}</div></div><div class="details">${(['ingredients', 'allergens', 'storage', 'nutrition'] as const).map((key, i) => (l[key] ? `<p class="detail-text"><b>${['Zutaten', 'Allergene', 'Lagerung', 'Nährwerte'][i]}:</b> ${escape(l[key])}</p>` : '')).join('')}${l.layout === 'package' ? `<p class="producer">${escape(company['businessName'])} · ${escape(company['street'])} · ${escape(company['postalCode'])} ${escape(company['city'])}</p>` : ''}</div></article>`;
  };
  const pages = [];
  for (let i = 0; i < labels.length; i += cols * rows)
    pages.push(
      `<section class="paper"><div class="label-sheet">${labels
        .slice(i, i + cols * rows)
        .map(labelHtml)
        .join('')}</div></section>`,
    );
  return printShell(
    'Mediterrano · Etiketten',
    pages.join(''),
    `
    .paper{padding:${m}mm;${settings.paper === 'single' ? `width:${w}mm;min-height:${h}mm;` : ''}}
    .label-sheet{display:grid;grid-template-columns:repeat(${cols},${w}mm);gap:${g}mm;align-content:start}
    .label{--fit:1;--s:${scale};--k:calc(var(--s)*var(--fit));width:${w}mm;height:${h}mm;border:.2mm solid #929d94;padding:calc(3mm*var(--k));color:#17291e;font-size:calc(9pt*var(--k));line-height:1.2;overflow:hidden;break-inside:avoid;overflow-wrap:anywhere}
    .label header{display:flex;gap:2mm;align-items:center;margin-bottom:calc(2mm*var(--k))}.label header>div{min-width:0}.label h2{font-size:calc(16pt*var(--k));line-height:1.15;margin:0 0 calc(1mm*var(--k))}.label p{margin:0 0 calc(1mm*var(--k))}.logo{flex:none;width:calc(13mm*var(--k));height:calc(10mm*var(--k))}.price{font-size:calc(20pt*var(--k));font-weight:700;line-height:1.1;margin:calc(1mm*var(--k)) 0}.price small{font-size:calc(9pt*var(--k));font-weight:400}.key{font-size:calc(10.5pt*var(--k))}.key b{font-weight:700}.detail-text,.producer{font-size:calc(8pt*var(--k))}.product-photo{float:left;width:calc(24mm*var(--k));height:calc(25mm*var(--k));margin:0 3mm 2mm 0}.counter h2{font-size:calc(14pt*var(--k))}.counter .price{font-size:calc(24pt*var(--k))}.detail header{border-bottom:.5mm solid #334e3c;padding-bottom:calc(2mm*var(--k))}.producer{margin-top:calc(2mm*var(--k))!important;color:#58675f}
    .package header{margin-bottom:calc(1mm*var(--k))}.package .producer{margin-top:calc(1mm*var(--k))!important}
    .compact{padding:calc(1.8mm*var(--k)) calc(2.2mm*var(--k));line-height:1.12}.compact header{gap:1.5mm;margin-bottom:calc(.8mm*var(--k))!important}.compact .logo{width:calc(9mm*var(--k));height:calc(7mm*var(--k))}.compact h2,.counter.compact h2{font-size:calc(12.5pt*var(--k));margin:0}.compact header p{font-size:calc(7.5pt*var(--k));margin:0}
    .compact .facts{display:flex;gap:calc(2.5mm*var(--k));align-items:flex-start;margin-bottom:calc(.6mm*var(--k))}.compact .price,.counter.compact .price{flex:none;font-size:calc(17pt*var(--k));margin:0;line-height:1}.compact .price small{display:block;font-size:calc(7pt*var(--k))}.compact .keys{min-width:0}.compact .keys p{margin:0;font-size:calc(8.5pt*var(--k))}
    .compact .details{font-size:calc(7pt*var(--k))}.compact .detail-text{display:inline;margin:0;font-size:inherit}.compact .detail-text+.detail-text::before{content:' · '}.compact .producer{display:block;margin:calc(.5mm*var(--k)) 0 0!important;font-size:inherit}
    .label.too-long{outline:.6mm solid #c0392b;outline-offset:-.6mm}
    @media print{.paper{padding:0;min-height:0}.label{border-color:#bbb}.label.too-long{outline:none}}
  `,
    settings.paper === 'single' ? `${w}mm ${h}mm` : 'A4',
    settings.paper === 'single' ? 0 : m,
  );
}
export function offerDocument(offer: Offer, logo: string): string {
  const totals = offerTotals(offer);
  if (
    !offer.number ||
    !offer.customer.trim() ||
    !offer.lines.length ||
    !totals.complete
  )
    throw new Error(
      'Bitte zuerst speichern sowie Kunde, Positionen und Steuersätze ergänzen.',
    );
  const body = `<section class="paper"><header class="brand">${image(logo, 'logo')}<div><h2>${escape(offer.company)}</h2><p class="multiline muted">${escape(offer.companyAddress)}</p><p class="multiline muted">${escape(offer.companyContact)}</p></div></header><div class="addresses"><div><small>ANGEBOT FÜR</small><h2>${escape(offer.customer)}</h2><p class="multiline">${escape(offer.address)}</p>${escape(offer.email)}</div><dl><dt>Angebotsnummer</dt><dd>${escape(offer.number)}</dd><dt>Datum</dt><dd>${germanDate(offer.date)}</dd>${offer.validUntil ? `<dt>Gültig bis</dt><dd>${germanDate(offer.validUntil)}</dd>` : ''}${offer.eventDate ? `<dt>Veranstaltung</dt><dd>${germanDate(offer.eventDate)}</dd>` : ''}${offer.guests ? `<dt>Personen</dt><dd>${offer.guests}</dd>` : ''}</dl></div><h1>${escape(offer.title)}</h1><p class="multiline intro">${escape(offer.introduction)}</p><table><thead><tr><th>Pos.</th><th>Beschreibung</th><th class="right">Menge</th><th class="right">Einzelpreis</th><th class="right">MwSt.</th><th class="right">Gesamt</th></tr></thead><tbody>${offer.lines.map((line, i) => `<tr><td>${i + 1}</td><td>${offer.showImages !== false && line.image ? image(line.image, 'offer-photo') : ''}<strong>${escape(line.name)}</strong>${line.description ? `<div class="multiline line-description">${escape(line.description)}</div>` : ''}</td><td class="right">${escape(line.quantity)} ${escape(line.unit)}</td><td class="right">${euros(line.unitCents)}</td><td class="right">${line.taxRate} %</td><td class="right">${euros(Math.round(line.quantity * line.unitCents))}</td></tr>`).join('')}</tbody></table><p class="muted pricing">Positionspreise ${offer.priceMode === 'gross' ? 'inklusive' : 'zuzüglich'} Mehrwertsteuer.</p><div class="totals"><p><span>Netto</span><b>${euros(totals.net)}</b></p>${totals.taxes.map(([rate, tax]) => `<p><span>MwSt. ${rate} %</span><span>${euros(tax)}</span></p>`).join('')}<p class="grand"><span>Gesamtbetrag</span><b>${euros(totals.gross)}</b></p></div><section class="conditions"><h2>Konditionen</h2><p class="multiline">${escape(offer.terms)}</p></section><footer>${escape(offer.company)} · ${escape(offer.companyContact)}</footer></section>`;
  return printShell(
    offer.number,
    body,
    `.brand{display:flex;align-items:center;justify-content:space-between;gap:25px;padding-bottom:22px;border-bottom:3px solid #304c38}.brand .logo{width:100px;height:85px}.brand div{text-align:right}.brand h2{font:24px Georgia,serif}.addresses{display:flex;justify-content:space-between;gap:30px;margin:35px 0}.addresses>div{max-width:55%}small{letter-spacing:2px;font-size:10px}dl{margin:0;display:grid;grid-template-columns:auto auto;gap:8px 20px;font-size:12px}dd{margin:0;font-weight:bold}h1{font:32px Georgia,serif}.intro{margin:18px 0 25px}.pricing{font-size:11px;margin-top:8px}.totals{margin:20px 0 30px auto;max-width:320px;break-inside:avoid}.totals p{display:flex;justify-content:space-between;gap:25px}.grand{border-top:2px solid #304c38;padding-top:12px;font-size:19px}.conditions h2{font-size:14px}.conditions{margin-top:30px;font-size:12px}td:nth-child(2){overflow-wrap:anywhere}table{font-size:12px}.offer-photo{display:block;width:30mm;height:22mm;object-fit:cover;margin-bottom:8px}.line-description{margin-top:5px;font-size:11px;color:#58675f}`,
  );
}
