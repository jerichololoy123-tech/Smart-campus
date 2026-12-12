<?php
/** Shared Campus Security collection availability rules. DATETIME values are campus-local Asia/Manila. */
function collection_settings(PDO $pdo, bool $lock = false): array {
    $stmt = $pdo->query('SELECT * FROM collection_settings WHERE settings_id=1' . ($lock ? ' FOR UPDATE' : ''));
    $settings = $stmt->fetch();
    if (!$settings) throw new RuntimeException('Collection scheduling is not configured.');
    return $settings;
}

function collection_parse_slot(string $value): ?DateTimeImmutable {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) return null;
    $timezone = new DateTimeZone('Asia/Manila');
    $slot = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $value, $timezone);
    return $slot && $slot->format('Y-m-d\\TH:i') === $value ? $slot : null;
}

function collection_slot_check(PDO $pdo, string $dateTime, ?int $excludeClaimId = null, bool $sameDayOnly = false, bool $lock = false, ?string $location = null): array {
    $settings = collection_settings($pdo, $lock);
    $settings['collection_location']='Lost & Found Office';
    return [true, '', $settings];
}

function collection_available_slots(PDO $pdo, string $date, bool $sameDayOnly = false, ?int $excludeClaimId = null): array {
    return [];
}

function collection_walkin_available(PDO $pdo, ?int $excludeRequestId = null): array {
    $settings=collection_settings($pdo);
    $settings['collection_location']='Lost & Found Office';
    return [true, '', $settings];
}
