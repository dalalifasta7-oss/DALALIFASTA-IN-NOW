<?php
// webhook-chat.php - Webhook kamili ya Chat (POST tukio + GET hali LIVE + Supabase REST API)

date_default_timezone_set('Africa/Dar_es_Salaam');
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Webhook-Source');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$logFile = __DIR__ . '/webhook_chat_events.jsonl';

// 1. Njia ya GET: Inarudisha matukio ya hivi karibuni ya Webhook kwa ajili ya kuonyesha LIVE kwenye UI
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $limit = isset($_GET['limit']) ? max(1, min(30, (int)$_GET['limit'])) : 10;
    $events = [];

    if (file_exists($logFile)) {
        $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines) && count($lines) > 0) {
            $slice = array_slice($lines, -$limit);
            foreach (array_reverse($slice) as $line) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $events[] = $decoded;
                }
            }
        }
    }

    echo json_encode([
        'status' => 'live',
        'server_time' => date('Y-m-d H:i:s'),
        'count' => count($events),
        'events' => $events
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Njia ya POST: Inapokea tukio la Webhook kutoka chat.html au mfumo mwingine
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Tumia POST kutuma tukio la Webhook au GET kupata hali LIVE.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Muundo wa JSON si sahihi.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : $payload;
$eventName = isset($payload['event']) ? (string)$payload['event'] : 'chat.message.created';
$receivedAt = date('Y-m-d H:i:s');

$record = [
    'id' => uniqid('wh_', true),
    'event' => $eventName,
    'received_at' => $receivedAt,
    'agent_id' => $data['agent_id'] ?? 'general',
    'session_id' => $data['session_id'] ?? null,
    'property_title' => $data['property_title'] ?? 'Mali Yote',
    'sender_type' => $data['sender_type'] ?? ($data['sender'] ?? 'client'),
    'message_text' => $data['message_text'] ?? ($data['message'] ?? ''),
    'webhook_status' => 'delivered'
];

// Hifadhi tukio kwenye faili la JSONL kwa ufuatiliaji wa LIVE
file_put_contents(
    $logFile,
    json_encode($record, JSON_UNESCAPED_UNICODE) . PHP_EOL,
    FILE_APPEND | LOCK_EX
);

// Hiari: Tuma uthibitisho wa kiotomatiki wa dalali kwenye Supabase kama ujumbe umetoka kwa mteja
// (Badilisha $enableAutoReply = true ukitaka majibu ya kiotomatiki yaingie kwenye chat)
$enableAutoReply = false;
$supabaseReplySent = false;

if ($enableAutoReply && $record['sender_type'] === 'client' && !empty($record['message_text'])) {
    $supabaseUrl = 'https://fwpzpihwxylnyejthnxq.supabase.co';
    $supabaseKey = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6ImZ3cHpwaWh3eHlsbnllanRobnhxIiwicm9sZSI6ImFub24iLCJpYXQiOjE3OTE0ODE2ODAsImV4cCI6MjEwNzA1NzY4MH0.SMaJxy35YVHs4_Lj1C4v72V069CJEypvxsBhjC65h6I';

    $replyPayload = json_encode([
        'agent_id' => $record['agent_id'],
        'session_id' => $record['session_id'],
        'client_name' => 'Mteja wa DalaliFasta',
        'client_phone' => 'Haijawekwa',
        'property_title' => $record['property_title'],
        'message_text' => 'Asante kwa ujumbe wako! Dalali ameupokea kupitia Webhook na atakujibu hivi punde.',
        'sender_type' => 'agent'
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($supabaseUrl . '/rest/v1/messages');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $replyPayload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . $supabaseKey,
        'Authorization: Bearer ' . $supabaseKey,
        'Content-Type: application/json',
        'Prefer: return=minimal'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($result !== false && $httpCode >= 200 && $httpCode < 300) {
        $supabaseReplySent = true;
    }
}

http_response_code(200);
echo json_encode([
    'status' => 'ok',
    'live' => true,
    'webhook_event' => $record,
    'auto_reply_sent' => $supabaseReplySent
], JSON_UNESCAPED_UNICODE);