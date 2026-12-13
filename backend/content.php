<?php
declare(strict_types=1);

function textField(array $data, string $key, int $max, bool $required = false): string
{
    $value = $data[$key] ?? '';
    if (!is_string($value) || strlen($value) > $max || ($required && trim($value) === '')) {
        throw new InvalidArgumentException('Ungültiges Feld: ' . $key);
    }
    return trim($value);
}

function identifier(array $data, string $key = 'id'): string
{
    $value = textField($data, $key, 100, true);
    if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $value)) {
        throw new InvalidArgumentException('Ungültige Kennung: ' . $key);
    }
    return $value;
}

function mediaPath(string $path): string
{
    if ($path === '') {
        return '';
    }
    if (!preg_match('~^(assets/|uploads/)[^\\\\\x00-\x1f]+\.(jpe?g|png|webp|gif)$~iu', $path) || str_contains($path, '..')) {
        throw new InvalidArgumentException('Ungültiger Bildpfad.');
    }
    $full = realpath(config()['public_dir'] . '/' . $path);
    $root = realpath(config()['public_dir']);
    if (!$full || !$root || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
        throw new InvalidArgumentException('Das ausgewählte Bild ist nicht vorhanden.');
    }
    return $path;
}

function validateContent(array $content): array
{
    foreach (['categories', 'products', 'pages', 'settings'] as $key) {
        if (!isset($content[$key]) || !is_array($content[$key])) {
            throw new InvalidArgumentException('Fehlender Bereich: ' . $key);
        }
    }
    if (count($content['products']) > 1000 || count($content['categories']) > 100 || count($content['pages']) > 30) {
        throw new InvalidArgumentException('Zu viele Einträge.');
    }
    $categories = [];
    foreach ($content['categories'] as $row) {
        if (!is_array($row)) { throw new InvalidArgumentException('Ungültige Kategorie.'); }
        $id = identifier($row);
        if (isset($categories[$id])) { throw new InvalidArgumentException('Doppelte Kategorie.'); }
        $categories[$id] = [
            'id' => $id,
            'title' => textField($row, 'title', 200, true),
            'description' => textField($row, 'description', 2000),
            'visible' => ($row['visible'] ?? true) === true,
        ];
    }
    $products = [];
    foreach ($content['products'] as $row) {
        if (!is_array($row)) { throw new InvalidArgumentException('Ungültiges Produkt.'); }
        $id = identifier($row);
        $categoryId = identifier($row, 'categoryId');
        if (!isset($categories[$categoryId]) || isset($products[$id])) {
            throw new InvalidArgumentException('Produktkennung oder Kategorie ungültig.');
        }
        $priceMode = $row['priceMode'] ?? 'request';
        if (!in_array($priceMode, ['fixed', 'person', 'weight', 'request'], true)) {
            throw new InvalidArgumentException('Ungültiger Preistyp.');
        }
        $cents = $row['priceCents'] ?? null;
        if (in_array($priceMode, ['fixed', 'person'], true) && (!is_int($cents) || $cents < 0 || $cents > 10000000)) {
            throw new InvalidArgumentException('Ungültiger Preis.');
        }
        $products[$id] = [
            'id' => $id, 'categoryId' => $categoryId,
            'name' => textField($row, 'name', 200, true),
            'description' => textField($row, 'description', 4000),
            'priceMode' => $priceMode,
            'priceCents' => in_array($priceMode, ['fixed', 'person'], true) ? $cents : null,
            'image' => mediaPath(textField($row, 'image', 500)),
            'imageAlt' => textField($row, 'imageAlt', 500),
            'visible' => ($row['visible'] ?? true) === true,
            'featured' => ($row['featured'] ?? false) === true,
            'deli' => ($row['deli'] ?? false) === true,
            'breakfast' => ($row['breakfast'] ?? false) === true,
        ];
    }
    $pages = [];
    foreach ($content['pages'] as $row) {
        if (!is_array($row)) { throw new InvalidArgumentException('Ungültige Seite.'); }
        $id = identifier($row);
        if (isset($pages[$id])) { throw new InvalidArgumentException('Doppelte Seite.'); }
        $pages[$id] = [
            'id' => $id, 'title' => textField($row, 'title', 200, true),
            'description' => textField($row, 'description', 1000),
            'body' => textField($row, 'body', 100000),
        ];
    }
    // Pages added in later releases start with their seeded SEO texts.
    foreach (defaultPages() as $id => $page) $pages[$id] ??= $page;
    // Fixed site routes always need a content record, even if their body is empty.
    foreach (['home', 'produkte', 'ueber-uns', 'kontakt', 'impressum', 'datenschutz', 'agb'] as $id) {
        if (!isset($pages[$id])) { throw new InvalidArgumentException('Fehlende Seite: ' . $id); }
    }
    $settings = [];
    $defaults = json_decode(file_get_contents(__DIR__ . '/seed.json'), true, 64, JSON_THROW_ON_ERROR)['settings'];
    $content['settings']['whatsappNumber'] ??= $defaults['whatsappNumber'];
    foreach ($defaults as $key => $default) {
        $settings[$key] = textField($content['settings'], $key, 10000);
        if (str_ends_with($key, 'Image')) {
            $settings[$key] = mediaPath($settings[$key]);
        }
        if (str_ends_with($key, 'Url') && $settings[$key] !== '' && !preg_match('~^https://[^\s]+$~', $settings[$key])) {
            throw new InvalidArgumentException('Bitte eine HTTPS-Adresse eingeben: ' . $key);
        }
    }
    if ($settings['whatsappNumber'] !== '' && !preg_match('/^\+?[1-9][0-9]{7,14}$/D', $settings['whatsappNumber'])) {
        throw new InvalidArgumentException('WhatsApp-Nummer bitte mit Landesvorwahl ohne Leerzeichen eingeben.');
    }
    if (!filter_var($settings['email'], FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Ungültige E-Mail-Adresse.');
    }
    return ['categories' => array_values($categories), 'products' => array_values($products), 'pages' => array_values($pages), 'settings' => $settings, 'catering' => validateCatering($content['catering'] ?? null), 'navigation' => validateNavigation($content['navigation'] ?? null)];
}

/** Pages an administrator can switch off. The start page always stays reachable. */
const NAVIGATION_PAGES = ['angebot-anfragen', 'catering-anfragen', 'produkte', 'ueber-uns', 'kontakt'];

/** Returns on/off for every switchable page; missing entries (older content) count as on. */
function validateNavigation(mixed $navigation): array
{
    $navigation ??= [];
    if (!is_array($navigation)) { throw new InvalidArgumentException('Ungültige Menüeinstellungen.'); }
    $result = [];
    foreach (NAVIGATION_PAGES as $id) {
        $value = $navigation[$id] ?? true;
        if (!is_bool($value)) { throw new InvalidArgumentException('Ungültige Menüeinstellung: ' . $id); }
        $result[$id] = $value;
    }
    return $result;
}

function pageEnabled(string $id): bool
{
    return validateNavigation(document('published')['content']['navigation'] ?? null)[$id];
}

/** Seeded records of pages added after the first release, keyed by id. */
function defaultPages(): array
{
    $seed = json_decode(file_get_contents(__DIR__ . '/seed.json'), true, 64, JSON_THROW_ON_ERROR)['pages'];
    return array_column(array_filter($seed, fn($p) => in_array($p['id'], ['angebot-anfragen', 'catering-anfragen'], true)), null, 'id');
}

function withDefaultPages(array $pages): array
{
    $ids = array_column($pages, 'id');
    foreach (defaultPages() as $id => $page) if (!in_array($id, $ids, true)) $pages[] = $page;
    return $pages;
}

/** The seeded catering menu, used for installations saved before catering existed. */
function defaultCatering(): array
{
    return json_decode(file_get_contents(__DIR__ . '/seed.json'), true, 64, JSON_THROW_ON_ERROR)['catering'];
}

function validateCatering(mixed $catering): array
{
    $catering ??= defaultCatering();
    if (!is_array($catering) || !is_array($catering['groups'] ?? null) || !is_array($catering['items'] ?? null)
        || count($catering['groups']) > 50 || count($catering['items']) > 500) {
        throw new InvalidArgumentException('Ungültiges Catering-Menü.');
    }
    $groups = [];
    foreach ($catering['groups'] as $row) {
        if (!is_array($row)) { throw new InvalidArgumentException('Ungültige Catering-Gruppe.'); }
        $id = identifier($row);
        $max = $row['maxChoices'] ?? 0;
        if (isset($groups[$id]) || !is_int($max) || $max < 0 || $max > 50) {
            throw new InvalidArgumentException('Catering-Gruppe oder Auswahlgrenze ungültig.');
        }
        $groups[$id] = [
            'id' => $id,
            'title' => textField($row, 'title', 200, true),
            'description' => textField($row, 'description', 2000),
            'image' => mediaPath(textField($row, 'image', 500)),
            'maxChoices' => $max,
            'visible' => ($row['visible'] ?? true) === true,
        ];
    }
    $items = [];
    foreach ($catering['items'] as $row) {
        if (!is_array($row)) { throw new InvalidArgumentException('Ungültiges Catering-Gericht.'); }
        $id = identifier($row);
        $groupId = identifier($row, 'groupId');
        if (isset($items[$id]) || !isset($groups[$groupId])) {
            throw new InvalidArgumentException('Catering-Gericht oder Gruppe ungültig.');
        }
        $items[$id] = [
            'id' => $id, 'groupId' => $groupId,
            'name' => textField($row, 'name', 200, true),
            'description' => textField($row, 'description', 2000),
            'image' => mediaPath(textField($row, 'image', 500)),
            'imageAlt' => textField($row, 'imageAlt', 500),
            'visible' => ($row['visible'] ?? true) === true,
        ];
    }
    return ['intro' => textField($catering, 'intro', 4000), 'groups' => array_values($groups), 'items' => array_values($items)];
}

/** Visible catering groups and dishes only; older documents fall back to the seeded menu. */
function publicCatering(array $content): array
{
    $catering = $content['catering'] ?? defaultCatering();
    $catering['groups'] = array_values(array_filter($catering['groups'], fn($row) => $row['visible']));
    $ids = array_column($catering['groups'], 'id');
    $catering['items'] = array_values(array_filter($catering['items'], fn($row) => $row['visible'] && in_array($row['groupId'], $ids, true)));
    return $catering;
}

function publicContent(array $content): array
{
    $content['catering'] = publicCatering($content);
    $content['pages'] = withDefaultPages($content['pages']);
    $content['navigation'] = validateNavigation($content['navigation'] ?? null);
    $content['categories'] = array_values(array_filter($content['categories'], fn($row) => $row['visible']));
    $ids = array_column($content['categories'], 'id');
    $content['products'] = array_values(array_filter($content['products'], fn($row) => $row['visible'] && in_array($row['categoryId'], $ids, true)));
    return $content;
}
