<?php
declare(strict_types=1);

/*
 * Server-side SEO layer. Search engines and AI crawlers that do not run
 * JavaScript receive complete HTML: per-page head tags, a schema.org graph and
 * a readable snapshot of the page inside <app-root>, all from the published
 * content. Angular replaces the snapshot when it starts.
 */

const SEO_ROUTES = [
    '/' => 'home',
    '/produkte' => 'produkte',
    '/catering-anfragen' => 'catering-anfragen',
    '/angebot-anfragen' => 'angebot-anfragen',
    '/ueber-uns' => 'ueber-uns',
    '/kontakt' => 'kontakt',
    '/impressum' => 'impressum',
    '/datenschutz' => 'datenschutz',
    '/agb' => 'agb',
];
const SEO_NAV = ['/' => 'Start', '/produkte' => 'Speisekarte', '/catering-anfragen' => 'Catering', '/angebot-anfragen' => 'Angebot anfragen', '/ueber-uns' => 'Über uns', '/kontakt' => 'Kontakt'];
const SEO_DAYS = ['mo' => 'Monday', 'di' => 'Tuesday', 'mi' => 'Wednesday', 'do' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'so' => 'Sunday'];
const SEO_DAY_ORDER = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function seoBase(): string
{
    return rtrim(config()['site_url'] ?? 'https://mediterrano-em.de', '/');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function seoAbsolute(string $path): string
{
    if ($path === '') return '';
    return preg_match('~^https?://~', $path) ? $path : seoBase() . '/' . ltrim($path, '/');
}

/** Route id for a path, or null when the page does not exist or is switched off. */
function seoRoute(string $path, array $content): ?string
{
    $id = SEO_ROUTES[$path] ?? null;
    if ($id === null) return null;
    if (in_array($id, NAVIGATION_PAGES, true) && ($content['navigation'][$id] ?? true) === false) return null;
    return $id;
}

function seoEnabled(array $content, string $path): bool
{
    $id = SEO_ROUTES[$path];
    return !in_array($id, NAVIGATION_PAGES, true) || ($content['navigation'][$id] ?? true) !== false;
}

function seoPage(array $content, string $id): array
{
    foreach ($content['pages'] as $page) if ($page['id'] === $id) return $page;
    return ['id' => $id, 'title' => $content['settings']['businessName'], 'description' => '', 'body' => ''];
}

/** "07641 9621359" → "+49 7641 9621359" (German numbers only). */
function seoPhone(string $phone): string
{
    $phone = trim($phone);
    if (preg_match('/^0(?!0)/', $phone)) return '+49 ' . substr($phone, 1);
    return $phone;
}

function seoPrice(array $product): string
{
    if ($product['priceMode'] === 'weight') return 'Preis nach Gewicht';
    if ($product['priceMode'] === 'request' || $product['priceCents'] === null) return '';
    $price = number_format($product['priceCents'] / 100, 2, ',', '.') . ' €';
    return $product['priceMode'] === 'person' ? $price . ' / Person' : $price;
}

/** Parses lines like "Montag – Freitag 09:00 – 19:00" into schema.org opening hours. */
function seoOpeningHours(string $hours): array
{
    $specs = [];
    foreach (preg_split('/\R/u', $hours) as $line) {
        if (!preg_match('/^\s*(\p{L}{2})\p{L}*\.?\s*(?:[–-]\s*(\p{L}{2})\p{L}*\.?)?\s*:?\s*(\d{1,2})[:.](\d{2})\s*(?:Uhr)?\s*[–-]\s*(\d{1,2})[:.](\d{2})/u', $line, $m)) continue;
        $from = SEO_DAYS[strtolower($m[1])] ?? null;
        $to = $m[2] !== '' ? (SEO_DAYS[strtolower($m[2])] ?? null) : $from;
        if (!$from || !$to) continue;
        $a = array_search($from, SEO_DAY_ORDER, true);
        $b = array_search($to, SEO_DAY_ORDER, true);
        if ($b < $a) continue;
        $specs[] = [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => array_slice(SEO_DAY_ORDER, $a, $b - $a + 1),
            'opens' => sprintf('%02d:%s', $m[3], $m[4]),
            'closes' => sprintf('%02d:%s', $m[5], $m[6]),
        ];
    }
    return $specs;
}

/** Allows simple formatting only: admin page HTML is shown to crawlers before Angular sanitizes it. */
function seoSafeHtml(string $html): string
{
    if (trim($html) === '') return '';
    if (!class_exists(DOMDocument::class)) return '<p>' . nl2br(e(trim(strip_tags($html)))) . '</p>';
    $allowed = ['p' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'ul' => [], 'ol' => [], 'li' => [], 'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'br' => [], 'blockquote' => [], 'figure' => [], 'figcaption' => [], 'a' => ['href'], 'img' => ['src', 'alt']];
    $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'noscript', 'link', 'meta'];
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $root = null;
    foreach ($doc->childNodes as $node) if ($node instanceof DOMElement) { $root = $node; break; }
    if (!$root) return '';
    $clean = function (DOMNode $node) use (&$clean, $allowed, $drop): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) { $node->removeChild($child); continue; }
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (in_array($tag, $drop, true)) { $node->removeChild($child); continue; }
            $clean($child);
            if (!isset($allowed[$tag])) {
                while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);
                $ok = in_array($name, $allowed[$tag], true)
                    && ($name === 'alt' || preg_match('~^(https?://|mailto:|tel:|/|#|(assets|uploads)/)~i', $value));
                if (!$ok) $child->removeAttribute($attribute->name);
            }
        }
    };
    $clean($root);
    $out = '';
    foreach ($root->childNodes as $child) $out .= $doc->saveHTML($child);
    return $out;
}

function seoBusiness(array $content): array
{
    $s = $content['settings'];
    $home = seoPage($content, 'home');
    $business = [
        '@type' => ['Restaurant', 'CafeOrCoffeeShop'],
        '@id' => seoBase() . '/#business',
        'name' => $s['businessName'],
        'alternateName' => $s['businessName'] . ' Genusswelt',
        'slogan' => $s['tagline'],
        'description' => $home['description'],
        'url' => seoBase() . '/',
        'logo' => seoAbsolute($s['logoImage']),
        'image' => array_values(array_filter([seoAbsolute($s['heroImage']), seoAbsolute($s['menuImage']), seoAbsolute($s['logoImage'])])),
        'telephone' => seoPhone($s['phone']),
        'email' => $s['email'],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $s['street'],
            'postalCode' => $s['postalCode'],
            'addressLocality' => $s['city'],
            'addressRegion' => 'Baden-Württemberg',
            'addressCountry' => 'DE',
        ],
        'hasMap' => 'https://maps.google.com/?q=' . rawurlencode("{$s['street']}, {$s['postalCode']} {$s['city']}"),
        'areaServed' => ['@type' => 'City', 'name' => $s['city']],
        'servesCuisine' => ['Mediterran', 'Türkisch', 'Frühstück', 'Feinkost'],
        'openingHoursSpecification' => seoOpeningHours($s['hours']),
        'sameAs' => array_values(array_filter([$s['facebookUrl'], $s['instagramUrl'], $s['tiktokUrl']])),
    ];
    if (seoEnabled($content, '/produkte')) $business['hasMenu'] = ['@id' => seoBase() . '/produkte#menu'];
    if (seoEnabled($content, '/catering-anfragen')) $business['makesOffer'] = ['@type' => 'Offer', 'itemOffered' => ['@id' => seoBase() . '/catering-anfragen#service']];
    return array_filter($business, fn($v) => $v !== '' && $v !== []);
}

function seoMenu(array $content): array
{
    $sections = [];
    foreach ($content['categories'] as $category) {
        $items = [];
        foreach ($content['products'] as $p) {
            if ($p['categoryId'] !== $category['id']) continue;
            $item = ['@type' => 'MenuItem', 'name' => $p['name']];
            if ($p['description'] !== '') $item['description'] = $p['description'];
            if ($p['image'] !== '') $item['image'] = seoAbsolute($p['image']);
            if (in_array($p['priceMode'], ['fixed', 'person'], true) && $p['priceCents'] !== null)
                $item['offers'] = ['@type' => 'Offer', 'price' => number_format($p['priceCents'] / 100, 2, '.', ''), 'priceCurrency' => 'EUR'];
            $items[] = $item;
        }
        if ($items) $sections[] = array_filter(['@type' => 'MenuSection', 'name' => $category['title'], 'description' => $category['description'], 'hasMenuItem' => $items]);
    }
    return ['@type' => 'Menu', '@id' => seoBase() . '/produkte#menu', 'name' => 'Speisekarte', 'inLanguage' => 'de-DE', 'url' => seoBase() . '/produkte', 'hasMenuSection' => $sections];
}

function seoCateringService(array $content): array
{
    $catalog = [];
    foreach ($content['catering']['groups'] as $group) {
        $offers = [];
        foreach ($content['catering']['items'] as $item)
            if ($item['groupId'] === $group['id'])
                $offers[] = ['@type' => 'Offer', 'itemOffered' => array_filter(['@type' => 'MenuItem', 'name' => $item['name'], 'description' => $item['description']])];
        if ($offers) $catalog[] = ['@type' => 'OfferCatalog', 'name' => $group['title'], 'itemListElement' => $offers];
    }
    return [
        '@type' => 'Service',
        '@id' => seoBase() . '/catering-anfragen#service',
        'serviceType' => 'Catering',
        'name' => 'Mediterranes Catering in ' . $content['settings']['city'],
        'description' => $content['catering']['intro'],
        'url' => seoBase() . '/catering-anfragen',
        'image' => seoAbsolute('assets/catering/catering-broschuere-innen.jpg'),
        'provider' => ['@id' => seoBase() . '/#business'],
        'areaServed' => ['@type' => 'City', 'name' => $content['settings']['city']],
        'hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => 'Catering-Menü', 'itemListElement' => $catalog],
    ];
}

function seoImage(array $content, string $id): string
{
    $s = $content['settings'];
    return seoAbsolute(match ($id) {
        'produkte' => $s['menuImage'] ?: $s['heroImage'],
        'catering-anfragen' => 'assets/catering/catering-broschuere-aussen.jpg',
        default => $s['heroImage'] ?: $s['logoImage'],
    });
}

function seoGraph(array $content, string $id, string $path, array $page): array
{
    $url = seoBase() . ($path === '/' ? '/' : $path);
    $graph = [
        seoBusiness($content),
        ['@type' => 'WebSite', '@id' => seoBase() . '/#website', 'url' => seoBase() . '/', 'name' => $content['settings']['businessName'] . ' ' . $content['settings']['city'], 'inLanguage' => 'de-DE', 'publisher' => ['@id' => seoBase() . '/#business']],
    ];
    $webPage = [
        '@type' => match ($id) { 'kontakt' => 'ContactPage', 'ueber-uns' => 'AboutPage', default => 'WebPage' },
        '@id' => $url . '#webpage',
        'url' => $url,
        'name' => $page['title'],
        'description' => $page['description'],
        'inLanguage' => 'de-DE',
        'isPartOf' => ['@id' => seoBase() . '/#website'],
        'about' => ['@id' => seoBase() . '/#business'],
        'primaryImageOfPage' => seoImage($content, $id),
    ];
    if ($id !== 'home') {
        $webPage['breadcrumb'] = ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Start', 'item' => seoBase() . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => SEO_NAV[$path] ?? $page['title'], 'item' => $url],
        ]];
    }
    $graph[] = array_filter($webPage, fn($v) => $v !== '');
    if ($id === 'produkte') $graph[] = seoMenu($content);
    if ($id === 'catering-anfragen') $graph[] = seoCateringService($content);
    return ['@context' => 'https://schema.org', '@graph' => $graph];
}

function seoHead(array $content, ?string $id, string $path, int $status, bool $private): string
{
    $s = $content['settings'];
    $page = $id ? seoPage($content, $id) : ['title' => 'Seite nicht gefunden | ' . $s['businessName'], 'description' => ''];
    $index = $status === 200 && !$private;
    $url = seoBase() . ($path === '/' ? '/' : $path);
    $image = $id ? seoImage($content, $id) : '';
    $tags = ['<title>' . e($private ? 'Verwaltung | ' . $s['businessName'] : $page['title']) . '</title>'];
    if ($page['description'] !== '') $tags[] = '<meta name="description" content="' . e($page['description']) . '">';
    $tags[] = '<meta name="robots" content="' . ($index ? 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' : 'noindex,nofollow') . '">';
    if ($index) {
        $tags[] = '<link rel="canonical" href="' . e($url) . '">';
        foreach (['og:locale' => 'de_DE', 'og:site_name' => $s['businessName'] . ' ' . $s['city'], 'og:type' => 'website', 'og:url' => $url, 'og:title' => $page['title'], 'og:description' => $page['description'], 'og:image' => $image] as $property => $value)
            if ($value !== '') $tags[] = '<meta property="' . $property . '" content="' . e($value) . '">';
        foreach (['twitter:card' => 'summary_large_image', 'twitter:title' => $page['title'], 'twitter:description' => $page['description'], 'twitter:image' => $image] as $name => $value)
            if ($value !== '') $tags[] = '<meta name="' . $name . '" content="' . e($value) . '">';
        $json = json_encode(seoGraph($content, $id, $path, $page), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        $tags[] = '<script type="application/ld+json">' . $json . '</script>';
    }
    // Hidden only while JavaScript boots; crawlers read the HTML, visitors without JS still see it.
    if (!$private) $tags[] = '<style>.seo-snapshot{display:block;max-width:1100px;margin:0 auto;padding:32px 24px;line-height:1.6;opacity:0;animation:seo-reveal 0s 2.5s forwards}.seo-snapshot img{max-width:100%;height:auto}.seo-snapshot nav a{margin-right:18px}@keyframes seo-reveal{to{opacity:1}}</style>';
    return '  ' . implode("\n  ", $tags) . "\n";
}

function seoProductList(array $products): string
{
    $html = '<ul>';
    foreach ($products as $p) {
        $price = seoPrice($p);
        $html .= '<li><strong>' . e($p['name']) . '</strong>' . ($price !== '' ? ' – ' . e($price) : '') . ($p['description'] !== '' ? '<br>' . e($p['description']) : '') . '</li>';
    }
    return $html . '</ul>';
}

function seoMain(array $content, ?string $id): string
{
    $s = $content['settings'];
    $page = $id ? seoPage($content, $id) : null;
    switch ($id) {
        case null:
            return '<h1>Seite nicht gefunden</h1><p>Diese Seite gibt es nicht (mehr). <a href="/">Zur Startseite</a></p>';
        case 'home':
            $html = '<h1>' . e($s['heroTitle']) . ' ' . e($s['heroAccent']) . '</h1><p>' . e($s['heroText']) . '</p>';
            $lines = array_filter(array_map('trim', preg_split('/\R/u', $s['welcomeText'])));
            if ($lines) $html .= '<ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $lines)) . '</ul>';
            $featured = array_filter($content['products'], fn($p) => $p['featured']);
            if ($featured) $html .= '<h2>' . e($s['featuredTitle']) . '</h2>' . seoProductList($featured);
            $breakfast = array_filter($content['products'], fn($p) => $p['breakfast']);
            if ($breakfast) $html .= '<h2>' . e($s['breakfastTitle']) . '</h2><p>' . e($s['breakfastText']) . '</p>' . seoProductList($breakfast);
            $deli = array_filter($content['products'], fn($p) => $p['deli']);
            if ($deli) $html .= '<h2>' . e($s['deliTitle']) . '</h2><p>' . e($s['deliText']) . '</p>' . seoProductList($deli);
            $html .= '<h2>' . e($s['storyTitle']) . '</h2><p>' . nl2br(e($s['storyText'])) . '</p>';
            if (seoEnabled($content, '/catering-anfragen')) $html .= '<h2>Catering für Ihre Feier</h2><p>' . e($content['catering']['intro']) . ' <a href="/catering-anfragen">Catering anfragen</a></p>';
            return $html;
        case 'produkte':
            $html = '<h1>' . e($s['menuTitle']) . ' ' . e($s['menuAccent']) . '</h1><p>' . e($s['menuText']) . '</p>';
            foreach ($content['categories'] as $category) {
                $items = array_filter($content['products'], fn($p) => $p['categoryId'] === $category['id']);
                if ($items) $html .= '<h2 id="' . e($category['id']) . '">' . e($category['title']) . '</h2>' . ($category['description'] !== '' ? '<p>' . e($category['description']) . '</p>' : '') . seoProductList($items);
            }
            return $html;
        case 'catering-anfragen':
            $html = '<h1>Catering in ' . e($s['city']) . ' – rustikal &amp; familiär</h1><p>' . e($content['catering']['intro']) . '</p>'
                . '<p>Hausgemacht mit Liebe · Frische Zutaten · Mediterraner Genuss · Für jeden Anlass: Geburtstag, Hochzeit, Firmenfeier oder Familienfeier. Abholung, Lieferung oder Lieferung mit Buffet-Aufbau.</p>'
                . '<figure><img src="assets/catering/catering-broschuere-innen.jpg" alt="Catering-Menü von ' . e($s['businessName']) . '" width="1600" height="1035"><figcaption>Unsere Catering-Broschüre</figcaption></figure>';
            foreach ($content['catering']['groups'] as $group) {
                $items = array_filter($content['catering']['items'], fn($i) => $i['groupId'] === $group['id']);
                if (!$items) continue;
                $html .= '<h2>' . e($group['title']) . '</h2>' . ($group['description'] !== '' ? '<p>' . e($group['description']) . '</p>' : '') . '<ul>';
                foreach ($items as $i) $html .= '<li><strong>' . e($i['name']) . '</strong>' . ($i['description'] !== '' ? ' – ' . e($i['description']) : '') . '</li>';
                $html .= '</ul>';
            }
            return $html . '<h2>So funktioniert die Anfrage</h2><ol><li>Gerichte auswählen</li><li>Anlass, Datum und Personenzahl angeben</li><li>Persönliches, unverbindliches Angebot erhalten</li></ol><p>Telefon: <a href="tel:' . e(preg_replace('/[^+\d]/', '', seoPhone($s['phone']))) . '">' . e($s['phone']) . '</a></p>';
        case 'angebot-anfragen':
            return '<h1>Angebot anfragen</h1><p>' . e($page['description']) . '</p><p>Wählen Sie Produkte aus unserer <a href="/produkte">Speisekarte</a>, beschreiben Sie Ihren Anlass und erhalten Sie ein persönliches, unverbindliches Angebot.</p>';
        case 'kontakt':
            return '<h1>Kontakt &amp; Anfahrt</h1>' . seoContact($s);
        default:
            return '<h1>' . e(explode(' | ', $page['title'])[0]) . '</h1>' . ($page['description'] !== '' ? '<p>' . e($page['description']) . '</p>' : '') . seoSafeHtml($page['body']);
    }
}

function seoContact(array $s): string
{
    return '<address><strong>' . e($s['businessName']) . '</strong><br>' . e($s['street']) . '<br>' . e($s['postalCode'] . ' ' . $s['city']) . '<br>Telefon: <a href="tel:' . e(preg_replace('/[^+\d]/', '', seoPhone($s['phone']))) . '">' . e($s['phone']) . '</a><br>E-Mail: <a href="mailto:' . e($s['email']) . '">' . e($s['email']) . '</a></address><p><strong>Öffnungszeiten</strong><br>' . nl2br(e($s['hours'])) . '</p>';
}

function seoSnapshot(array $content, ?string $id): string
{
    $s = $content['settings'];
    $nav = '';
    foreach (SEO_NAV as $path => $label) if (seoEnabled($content, $path)) $nav .= '<a href="' . e($path) . '">' . e($label) . '</a>';
    $legal = '<a href="/impressum">Impressum</a> · <a href="/datenschutz">Datenschutz</a> · <a href="/agb">AGB</a>';
    return '<div class="seo-snapshot"><header><a href="/"><strong>' . e($s['businessName']) . '</strong></a> – ' . e($s['tagline']) . '<nav aria-label="Hauptmenü">' . $nav . '</nav></header><main>'
        . seoMain($content, $id) . '</main><footer>' . ($id !== 'kontakt' ? seoContact($s) : '') . '<p>' . $legal . '</p></footer></div>';
}

/** Full HTML response for a page path. Returns [status, html]. */
function seoRender(string $template, array $content, string $path, bool $preview): array
{
    $private = $preview || $path === '/admin' || str_starts_with($path, '/admin/');
    $id = $private ? null : seoRoute($path, $content);
    if (!$private && $id === null && isset(SEO_ROUTES[$path])) return [302, ''];
    $status = $private || $id !== null ? 200 : 404;
    $html = preg_replace([
        '#<title>.*?</title>\s*#s',
        '#<meta\s+(?:name|property)="(?:description|keywords|robots|author|geo\.[^"]*|ICBM|og:[^"]*|twitter:[^"]*)"[^>]*>\s*#i',
        '#<link\s+rel="canonical"[^>]*>\s*#i',
        '#<script type="application/ld\+json">.*?</script>\s*#s',
    ], '', $template);
    $html = str_replace('</head>', seoHead($content, $id, $path, $status, $private) . '</head>', $html);
    if (!$private) $html = str_replace('<app-root></app-root>', '<app-root>' . seoSnapshot($content, $id) . '</app-root>', $html);
    return [$status, $html];
}

function seoLastModified(): string
{
    $query = database()->prepare('SELECT updated_at FROM cms_documents WHERE scope = ?');
    $query->execute(['published']);
    $date = $query->fetchColumn();
    return $date ? substr((string) $date, 0, 10) : gmdate('Y-m-d');
}

function seoSitemap(array $content): string
{
    $lastmod = seoLastModified();
    $priority = ['home' => '1.0', 'produkte' => '0.9', 'catering-anfragen' => '0.9', 'angebot-anfragen' => '0.7', 'ueber-uns' => '0.7', 'kontakt' => '0.8'];
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
    foreach (SEO_ROUTES as $path => $id) {
        if (seoRoute($path, $content) === null) continue;
        $images = match ($id) {
            'produkte' => array_values(array_unique(array_filter(array_column($content['products'], 'image')))),
            'catering-anfragen' => ['assets/catering/catering-broschuere-aussen.jpg', 'assets/catering/catering-broschuere-innen.jpg'],
            'home' => array_filter([$content['settings']['heroImage']]),
            default => [],
        };
        $xml .= '  <url><loc>' . e(seoBase() . ($path === '/' ? '/' : $path)) . '</loc><lastmod>' . $lastmod . '</lastmod><priority>' . ($priority[$id] ?? '0.3') . '</priority>';
        foreach ($images as $image) $xml .= '<image:image><image:loc>' . e(seoAbsolute($image)) . '</image:loc></image:image>';
        $xml .= "</url>\n";
    }
    return $xml . "</urlset>\n";
}

/** Plain-language summary for AI assistants (llmstxt.org). */
function seoLlms(array $content): string
{
    $s = $content['settings'];
    $base = seoBase();
    $out = "# {$s['businessName']} {$s['city']}\n\n> " . seoPage($content, 'home')['description'] . ' ' . $s['tagline'] . "\n\n";
    $out .= "{$s['businessName']} ist ein Familienbetrieb mit Feinkost, Café, Frühstück und mediterraner, türkisch geprägter Küche in der {$s['street']}, {$s['postalCode']} {$s['city']}."
        . (seoEnabled($content, '/catering-anfragen') ? ' Zusätzlich bietet ' . $s['businessName'] . ' Catering für Feiern und Firmenveranstaltungen an.' : '') . "\n\n";
    $out .= "## Kontakt\n\n- Adresse: {$s['street']}, {$s['postalCode']} {$s['city']}, Deutschland\n- Telefon: {$s['phone']}\n- E-Mail: {$s['email']}\n- Öffnungszeiten: " . str_replace("\n", '; ', $s['hours']) . "\n";
    foreach (['Instagram' => 'instagramUrl', 'Facebook' => 'facebookUrl', 'TikTok' => 'tiktokUrl'] as $label => $key) if ($s[$key] !== '') $out .= "- {$label}: {$s[$key]}\n";
    $out .= "\n## Seiten\n\n";
    foreach (SEO_ROUTES as $path => $id) {
        if (seoRoute($path, $content) === null || in_array($id, ['impressum', 'datenschutz', 'agb'], true)) continue;
        $page = seoPage($content, $id);
        $out .= '- [' . explode(' | ', $page['title'])[0] . "]({$base}" . ($path === '/' ? '/' : $path) . ')' . ($page['description'] !== '' ? ': ' . $page['description'] : '') . "\n";
    }
    if (seoEnabled($content, '/produkte')) {
        $out .= "\n## Speisekarte\n";
        foreach ($content['categories'] as $category) {
            $items = array_filter($content['products'], fn($p) => $p['categoryId'] === $category['id']);
            if (!$items) continue;
            $out .= "\n### {$category['title']}\n\n";
            foreach ($items as $p) {
                $price = seoPrice($p);
                $out .= "- {$p['name']}" . ($price !== '' ? " ({$price})" : '') . ($p['description'] !== '' ? ': ' . str_replace("\n", ' ', $p['description']) : '') . "\n";
            }
        }
    }
    if (seoEnabled($content, '/catering-anfragen')) {
        $out .= "\n## Catering\n\n{$content['catering']['intro']}\n\nAnfrage online: {$base}/catering-anfragen (Abholung, Lieferung oder Lieferung mit Buffet-Aufbau; Preise als persönliches Angebot).\n";
        foreach ($content['catering']['groups'] as $group) {
            $names = array_column(array_filter($content['catering']['items'], fn($i) => $i['groupId'] === $group['id']), 'name');
            if ($names) $out .= "\n- {$group['title']}: " . implode(', ', $names);
        }
        $out .= "\n";
    }
    return $out;
}
