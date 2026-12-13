<?php
declare(strict_types=1);

const CATERING_SERVICES = ['pickup' => 'Selbstabholung', 'delivery' => 'Lieferung', 'buffet' => 'Lieferung mit Buffet-Aufbau'];
const CATERING_EVENTS = ['Geburtstag', 'Hochzeit', 'Firmenfeier', 'Familienfeier', 'Taufe / Beschneidung', 'Trauerfeier', 'Sonstiges'];

function inquiryId(array $data): string {
    $id = textField($data, 'id', 20, true);
    if (!preg_match('/^inq-[a-f0-9]{16}$/D', $id)) throw new InvalidArgumentException('Ungültige Anfrage.');
    return $id;
}

/** Validates consent and the idempotency key; returns the record id, or null if it was already stored. */
function inquiryKey(array $data): array {
    if (($data['consent'] ?? false) !== true || textField($data, 'website', 200) !== '') throw new InvalidArgumentException('Bitte bestätigen Sie den Datenschutzhinweis.');
    $key = textField($data, 'requestKey', 64, true);
    if (!preg_match('/^[a-f0-9]{32}$/D', $key)) throw new InvalidArgumentException('Bitte die Seite neu laden.');
    $id = 'inq-' . substr(hash('sha256', $key), 0, 16);
    $existing = database()->prepare('SELECT payload FROM cms_documents WHERE scope = ?');
    $existing->execute([$id]);
    return [$id, (bool)$existing->fetchColumn()];
}

function inquiryCustomer(array $data, bool $dateRequired = false): array {
    $customer = [];
    foreach (['name'=>200, 'email'=>190, 'phone'=>80, 'eventDate'=>10, 'address'=>1000, 'message'=>5000] as $field=>$limit) $customer[$field] = textField($data, $field, $limit, in_array($field, ['name','email'], true));
    if (!filter_var($customer['email'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $customer['email'])) throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse eingeben.');
    $date = $customer['eventDate'];
    if ($dateRequired && $date === '') throw new InvalidArgumentException('Bitte das Veranstaltungsdatum angeben.');
    if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !($parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date)) || $parsed->format('Y-m-d') !== $date)) throw new InvalidArgumentException('Ungültiges Veranstaltungsdatum.');
    return $customer;
}

function inquiryGuests(array $data, bool $required = false): ?int {
    $guests = $data['guests'] ?? null;
    if ($required && $guests === null) throw new InvalidArgumentException('Bitte die Personenzahl angeben.');
    if ($guests !== null && (!is_int($guests) || $guests < 1 || $guests > 10000)) throw new InvalidArgumentException('Bitte die Personenzahl prüfen.');
    return $guests;
}

function storeInquiry(string $id, array $record): array {
    $insert = database()->prepare('INSERT INTO cms_documents (scope,revision,payload,updated_at) VALUES (?,1,?,?)');
    try { $insert->execute([$id,json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),gmdate('c')]); }
    catch (PDOException $exception) {
        $existing = database()->prepare('SELECT payload FROM cms_documents WHERE scope = ?');
        $existing->execute([$id]);
        if (!$existing->fetchColumn()) throw $exception;
        return ['id'=>$id, 'success'=>true];
    }
    notifyInquiry($id);
    return ['id'=>$id, 'success'=>true];
}

function createInquiry(array $data): array {
    if (!pageEnabled('angebot-anfragen')) throw new InvalidArgumentException('Angebotsanfragen sind derzeit nicht möglich. Bitte kontaktieren Sie uns direkt.');
    [$id, $exists] = inquiryKey($data);
    if ($exists) return ['id' => $id, 'success' => true];
    rateLimit('inquiry:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 5, 3600);
    $customer = inquiryCustomer($data);
    $guests = inquiryGuests($data);
    $rows = $data['items'] ?? null;
    if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1 || count($rows) > 100) throw new InvalidArgumentException('Bitte mindestens ein Produkt auswählen.');
    $published = publicContent(document('published')['content']);
    $catalog = array_column($published['products'], null, 'id');
    $items = []; $seen = [];
    foreach ($rows as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Ungültige Position.');
        $productId = textField($row, 'productId', 80, true);
        $quantity = $row['quantity'] ?? null;
        if (!isset($catalog[$productId]) || isset($seen[$productId]) || !is_int($quantity) || $quantity < 1 || $quantity > 1000) throw new InvalidArgumentException('Ein Produkt ist nicht mehr verfügbar oder die Menge ist ungültig. Bitte die Auswahl prüfen.');
        $seen[$productId] = true; $product = $catalog[$productId];
        $items[] = ['productId'=>$productId, 'name'=>$product['name'], 'image'=>$product['image'], 'description'=>$product['description'], 'quantity'=>$quantity, 'priceMode'=>$product['priceMode'], 'priceCents'=>$product['priceCents']];
    }
    return storeInquiry($id, ['id'=>$id, 'type'=>'offer', 'createdAt'=>gmdate('c'), 'status'=>'new', 'customer'=>$customer, 'guests'=>$guests, 'items'=>$items, 'consentAt'=>gmdate('c'), 'notes'=>'', 'emailStatus'=>'pending']);
}

function createCateringInquiry(array $data): array {
    if (!pageEnabled('catering-anfragen')) throw new InvalidArgumentException('Cateringanfragen sind derzeit nicht möglich. Bitte kontaktieren Sie uns direkt.');
    [$id, $exists] = inquiryKey($data);
    if ($exists) return ['id' => $id, 'success' => true];
    rateLimit('catering:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 5, 3600);
    $customer = inquiryCustomer($data, true);
    if ($customer['eventDate'] < (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d')) throw new InvalidArgumentException('Das Veranstaltungsdatum liegt in der Vergangenheit.');
    $guests = inquiryGuests($data, true);
    $service = $data['service'] ?? null;
    if (!is_string($service) || !isset(CATERING_SERVICES[$service])) throw new InvalidArgumentException('Bitte Abholung oder Lieferung auswählen.');
    if ($service !== 'pickup' && $customer['address'] === '') throw new InvalidArgumentException('Bitte die Lieferadresse angeben.');
    $eventType = textField($data, 'eventType', 60);
    if ($eventType !== '' && !in_array($eventType, CATERING_EVENTS, true)) throw new InvalidArgumentException('Ungültiger Anlass.');
    $eventTime = textField($data, 'eventTime', 5);
    if ($eventTime !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $eventTime)) throw new InvalidArgumentException('Ungültige Uhrzeit.');
    $chosen = $data['dishes'] ?? null;
    if (!is_array($chosen) || !array_is_list($chosen) || count($chosen) < 1 || count($chosen) > 200) throw new InvalidArgumentException('Bitte mindestens ein Gericht auswählen.');
    // Names, descriptions and limits come from the published menu, never from the request.
    $menu = publicContent(document('published')['content'])['catering'];
    $dishes = array_column($menu['items'], null, 'id');
    $picked = [];
    foreach ($chosen as $dishId) {
        if (!is_string($dishId) || !isset($dishes[$dishId]) || isset($picked[$dishId])) throw new InvalidArgumentException('Ein Gericht ist nicht mehr verfügbar. Bitte die Auswahl prüfen.');
        $picked[$dishId] = true;
    }
    $selections = [];
    foreach ($menu['groups'] as $group) {
        $items = [];
        foreach ($menu['items'] as $dish) if ($dish['groupId'] === $group['id'] && isset($picked[$dish['id']])) $items[] = ['id'=>$dish['id'], 'name'=>$dish['name'], 'description'=>$dish['description'], 'image'=>$dish['image']];
        if ($group['maxChoices'] > 0 && count($items) > $group['maxChoices']) throw new InvalidArgumentException("„{$group['title']}“: bitte höchstens {$group['maxChoices']} auswählen.");
        if ($items) $selections[] = ['groupId'=>$group['id'], 'title'=>$group['title'], 'items'=>$items];
    }
    $catering = ['eventType'=>$eventType, 'eventTime'=>$eventTime, 'service'=>$service, 'dietary'=>textField($data, 'dietary', 2000), 'selections'=>$selections];
    return storeInquiry($id, ['id'=>$id, 'type'=>'catering', 'createdAt'=>gmdate('c'), 'status'=>'new', 'customer'=>$customer, 'guests'=>$guests, 'items'=>[], 'catering'=>$catering, 'consentAt'=>gmdate('c'), 'notes'=>'', 'emailStatus'=>'pending']);
}

function inquiryMailBody(string $id, array $record): string {
    $catering = ($record['type'] ?? 'offer') === 'catering';
    $customer = $record['customer'];
    $labels = ['name'=>'Name', 'email'=>'E-Mail', 'phone'=>'Telefon', 'eventDate'=>'Datum', 'address'=>$catering ? 'Lieferadresse' : 'Ort / Adresse', 'message'=>'Wünsche'];
    $body = ($catering ? 'Neue Cateringanfrage: ' : 'Neue Angebotsanfrage: ') . $id . "\n\n";
    foreach ($labels as $key=>$label) $body .= "$label: " . ($customer[$key] ?? '') . "\n";
    $body .= 'Personen: ' . ($record['guests'] ?? 'offen') . "\n";
    if ($catering) {
        $c = $record['catering'];
        $body .= 'Anlass: ' . ($c['eventType'] ?: 'offen') . "\nUhrzeit: " . ($c['eventTime'] ?: 'offen') . "\nService: " . (CATERING_SERVICES[$c['service']] ?? $c['service']) . "\nErnährung / Allergien: " . ($c['dietary'] ?: '-') . "\n";
        foreach ($c['selections'] as $group) $body .= "\n" . $group['title'] . ":\n" . implode('', array_map(fn($item) => '  · ' . $item['name'] . "\n", $group['items']));
    } else {
        $body .= "\n";
        foreach ($record['items'] as $item) $body .= $item['quantity'] . ' × ' . $item['name'] . "\n";
    }
    return $body . "\nBearbeiten: https://mediterrano-em.de/admin\nBereich: Kundenanfragen\n";
}

function notifyInquiry(string $id): void {
    $record = document($id)['content'];
    $smtp = config()['smtp'] ?? [];
    $status = 'not_configured';
    if (!empty($smtp['password']) && !empty($smtp['to'])) {
        try {
            require_once __DIR__ . '/mail.php';
            $subject = (($record['type'] ?? 'offer') === 'catering' ? 'Neue Cateringanfrage ' : 'Neue Angebotsanfrage ') . $id;
            sendSmtpMail($smtp['host'], (int)$smtp['port'], $smtp['user'], $smtp['password'], $smtp['from'], $smtp['to'], $subject, inquiryMailBody($id, $record), 'Website-Kunde', $record['customer']['email']);
            $status = 'accepted';
        } catch (Throwable $exception) { $status = 'failed'; }
    }
    // Lock before merging so an administrator's concurrent status edit is preserved.
    $db = database(); $db->beginTransaction();
    try {
        $db->prepare('UPDATE cms_documents SET revision = revision + 1 WHERE scope = ?')->execute([$id]);
        $current = document($id); $current['content']['emailStatus'] = $status;
        $current['content']['emailAttemptAt'] = gmdate('c');
        saveDocument($id, $current['content'], $current['revision']);
        $db->commit();
    } catch (Throwable $exception) { if ($db->inTransaction()) $db->rollBack(); throw $exception; }
}

function listInquiries(): array {
    $query = database()->query("SELECT revision,payload FROM cms_documents WHERE scope LIKE 'inq-%' ORDER BY scope");
    $items = [];
    foreach ($query as $row) $items[] = ['revision'=>(int)$row['revision'], 'content'=>json_decode($row['payload'], true, 64, JSON_THROW_ON_ERROR)];
    usort($items, fn($a,$b)=>strcmp($b['content']['createdAt'],$a['content']['createdAt']));
    return ['items'=>$items];
}
