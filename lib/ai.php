<?php
declare(strict_types=1);
// AI request reader: paste a client's message (text and/or screenshots), Claude turns it into jobs,
// and they go straight to the account lead for brief approval. The account lead still checks every brief.

function ai_configured(): bool { return (string)cfg('anthropic_api_key', '') !== ''; }
function ai_model(): string { return (string)cfg('ai_model', 'claude-sonnet-5-5'); }

// Ask Claude to read the message. Returns ['jobs' => [...], 'question' => string|null].
function ai_read_request(string $text, array $images, int $brandHint = 0): array {
    if (!ai_configured()) throw new RuntimeException('AI is not set up yet. Add the Anthropic API key to config.php (see Settings › App connectors).');
    $text = trim($text);
    if ($text === '' && !$images) throw new RuntimeException('Paste the client\'s message or a screenshot of it first.');

    $brands = rows('SELECT id, name FROM brands WHERE active = 1 ORDER BY name');
    $brandIds = array_map(fn($b) => (int)$b['id'], $brands);
    $brandList = implode("\n", array_map(fn($b) => '- id ' . $b['id'] . ': ' . $b['name'] . ((int)$b['id'] === internal_brand_id() ? ' (the agency itself, internal work)' : ''), $brands));
    $designP = implode(', ', array_keys(PLATFORMS['design']));
    $reelP = implode(', ', array_keys(PLATFORMS['reel']));
    $hintName = $brandHint ? (string)val('SELECT name FROM brands WHERE id = ?', [$brandHint]) : '';
    $today = date('l j F Y');

    $system = "You work for " . cfg('agency', 'a digital marketing agency') . " in Sri Lanka. A manager pastes a message from a client (copied from WhatsApp, email or a screenshot). "
        . "Turn it into design jobs for the team. Today is $today (Sri Lanka time).\n\n"
        . "Brands (clients) you can choose from:\n$brandList\n\n"
        . ($hintName ? "The manager says this message is from: $hintName (id $brandHint).\n\n" : '')
        . "Rules:\n"
        . "- One job per separate piece of work the client asks for (e.g. '3 posts for the sale' is 3 jobs). Don't merge different pieces; don't split one piece.\n"
        . "- job_type: 'design' for static posts, carousels, stories, flyers and print; 'reel' for videos and reels; 'blog' for written articles.\n"
        . "- format (design only): 'static', 'carousel' (several slides; give slide_count if stated) or 'print' (flyers, banners, brochures, anything printed; put size/paper/quantity in print_specs).\n"
        . "- platforms: choose only from this list. Design: $designP. Reels: $reelP. If the client doesn't say, leave it empty.\n"
        . "- title: short and specific, like 'Christmas offer post' or 'Poya day greeting'. Not a sentence.\n"
        . "- brief: what the client asked for, in clear plain English for the designer: the key message, offer details, prices, dates, text that must appear, colours or references they mentioned. Keep the client's exact wording for any text to put on the design. Don't invent anything the client didn't say.\n"
        . "- caption: only if the client gave caption text or clearly asked for specific caption wording.\n"
        . "- due_date: YYYY-MM-DD only if the client gave a deadline or a posting date (work out words like 'tomorrow' or 'Friday' from today's date). For a posting date, set due_date one day before it. Otherwise null.\n"
        . "- urgent: true only if the client says it's urgent, ASAP, or needed today.\n"
        . "- If the message is in Sinhala, Tamil or mixed language, still write everything in English.\n"
        . "- If you can't tell which brand it is, or the message doesn't ask for any work, return no jobs and ask one short question instead.\n"
        . "Always answer by calling the create_jobs tool.";

    $jobSchema = [
        'type' => 'object',
        'properties' => [
            'brand_id' => ['type' => 'integer', 'enum' => $brandIds, 'description' => 'Which brand this is for'],
            'title' => ['type' => 'string'],
            'brief' => ['type' => 'string'],
            'caption' => ['type' => 'string'],
            'job_type' => ['type' => 'string', 'enum' => ['design', 'reel', 'blog']],
            'format' => ['type' => 'string', 'enum' => ['static', 'carousel', 'print']],
            'slide_count' => ['type' => 'integer'],
            'print_specs' => ['type' => 'string'],
            'platforms' => ['type' => 'array', 'items' => ['type' => 'string']],
            'due_date' => ['type' => ['string', 'null']],
            'urgent' => ['type' => 'boolean'],
            'urgent_note' => ['type' => 'string'],
        ],
        'required' => ['brand_id', 'title', 'brief', 'job_type'],
    ];
    $tool = ['name' => 'create_jobs', 'description' => 'Create the jobs for the team, or ask the manager one question if the message is unclear.',
        'input_schema' => ['type' => 'object', 'properties' => [
            'jobs' => ['type' => 'array', 'items' => $jobSchema],
            'question' => ['type' => 'string', 'description' => 'Only when no jobs can be made: one short question for the manager'],
        ], 'required' => ['jobs']]];

    $content = [];
    foreach (array_slice($images, 0, 5) as $img) $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img['mime'], 'data' => base64_encode($img['data'])]];
    $content[] = ['type' => 'text', 'text' => $text !== '' ? "Client message:\n\"\"\"\n" . mb_substr($text, 0, 12000) . "\n\"\"\"" : 'The client\'s message is in the screenshot(s) above.'];

    $r = http_call('POST', rtrim((string)cfg('anthropic_base', 'https://api.anthropic.com'), '/') . '/v1/messages', [
        'x-api-key: ' . cfg('anthropic_api_key'), 'anthropic-version: 2023-06-01', 'content-type: application/json',
    ], json_encode(['model' => ai_model(), 'max_tokens' => 4000, 'system' => $system, 'tools' => [$tool],
        'tool_choice' => ['type' => 'tool', 'name' => 'create_jobs'], 'messages' => [['role' => 'user', 'content' => $content]]], JSON_UNESCAPED_UNICODE), false, 90);

    if ($r['code'] !== 200) {
        $m = (string)($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
        throw new RuntimeException(match ($r['code']) {
            401 => 'The Anthropic API key is wrong or was removed. Check config.php.',
            400 => str_contains($m, 'credit') ? 'The Anthropic account is out of credit. Add credit at console.anthropic.com.' : 'Claude could not read this: ' . $m,
            429 => 'Too many requests to Claude right now. Wait a minute and try again.',
            529, 503 => 'Claude is busy right now. Try again in a minute.',
            0 => 'Could not reach Claude: ' . $m,
            default => 'Claude: ' . $m,
        });
    }
    foreach ((array)($r['json']['content'] ?? []) as $c) if (($c['type'] ?? '') === 'tool_use' && ($c['name'] ?? '') === 'create_jobs') {
        $in = (array)($c['input'] ?? []);
        return ['jobs' => array_values(array_filter((array)($in['jobs'] ?? []), 'is_array')), 'question' => trim((string)($in['question'] ?? '')) ?: null];
    }
    throw new RuntimeException('Claude did not give an answer. Try again.');
}

// Create the jobs Claude found and send each one for brief approval.
function ai_make_jobs(array $u, array $jobs, string $original): array {
    $made = [];
    $known = array_merge(array_keys(PLATFORMS['design']), array_keys(PLATFORMS['reel']));
    foreach (array_slice($jobs, 0, 15) as $j) {
        $brandId = (int)($j['brand_id'] ?? 0);
        $brand = $brandId ? brand_get($brandId) : null;
        if (!$brand || !$brand['active']) continue;
        $type = in_array($j['job_type'] ?? '', ['reel', 'blog'], true) ? $j['job_type'] : 'design';
        $fmt = $j['format'] ?? 'static';
        $isPrint = $type === 'design' && $fmt === 'print';
        $plats = array_values(array_intersect(array_map('strval', (array)($j['platforms'] ?? [])), $known));
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($j['due_date'] ?? '')) && strtotime((string)$j['due_date']) >= strtotime('today') ? (string)$j['due_date'] : '';
        $internal = $brandId === internal_brand_id();
        $d = [
            'brand_id' => $brandId, 'title' => mb_substr(trim((string)($j['title'] ?? '')) ?: 'New request', 0, 200),
            'brief' => trim((string)($j['brief'] ?? '')), 'caption' => trim((string)($j['caption'] ?? '')),
            'platform' => $type === 'blog' ? 'Website blog' : ($isPrint ? 'Print' : implode(', ', $plats)),
            'due_date' => $due, 'designer_id' => 0, 'job_type' => $type,
            'design_format' => $fmt === 'carousel' ? 'carousel' : 'static', 'slide_count' => (int)($j['slide_count'] ?? 0),
            'is_print' => $isPrint, 'print_specs' => $isPrint ? mb_substr(trim((string)($j['print_specs'] ?? '')), 0, 255) : '',
            'internal' => $internal, 'send' => true, 'source_message_id' => null,
            'urgent' => !empty($j['urgent']), 'urgent_note' => !empty($j['urgent']) ? mb_substr(trim((string)($j['urgent_note'] ?? '')), 0, 255) : '',
        ];
        $id = create_task($u, $d);
        log_event($id, $u, 'created it with AI from a client message', 'log');
        if (trim($original) !== '') log_event($id, $u, "Client's message:\n" . mb_substr(trim($original), 0, 3000), 'note');
        $made[] = ['id' => $id, 'title' => $d['title'], 'brand' => $brand['name'], 'type' => $isPrint ? 'Print' : ($type === 'reel' ? 'Reel' : ($type === 'blog' ? 'Blog' : ($fmt === 'carousel' ? 'Carousel' : 'Post'))),
            'due' => $due ? date('j M', strtotime($due)) : null, 'urgent' => $d['urgent'], 'platforms' => $d['platform'], 'brief' => mb_strimwidth($d['brief'], 0, 220, '…'), 'url' => url('task', ['id' => $id])];
    }
    return $made;
}
